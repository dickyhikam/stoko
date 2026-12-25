<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Models\User;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Shift kasir: uang awal → penjualan tunai yang diterima kasir ini → uang yang seharusnya ada di laci.
 * Dihitung dari sales.paid_by/paid_at (siapa yang menerima uang, kapan), jadi tagihan "bayar nanti"
 * masuk ke shift kasir yang menerima pembayarannya. Pelunasan hutang (customer_payments.cashier_shift_id) dan
 * uang yang dikembalikan saat batal (sales.refund_shift_id) dicatat ke laci yang dipilih.
 */
class ShiftService
{
    public function current(User $user): ?CashierShift
    {
        return CashierShift::open()->where('user_id', $user->id)->latest('opened_at')->first();
    }

    /** Shift orang ini yang masih buka di toko lain (kasir yang berpindah-pindah toko). */
    public function openElsewhere(User $user): ?CashierShift
    {
        return CashierShift::withoutGlobalScope('tenant')
            ->with('tenant:id,name')
            ->whereNull('closed_at')
            ->where('user_id', $user->id)
            ->where('tenant_id', '!=', TenantContext::id())
            ->latest('opened_at')
            ->first();
    }

    public function open(User $user, int $openingCash): CashierShift
    {
        if ($openingCash < 0) {
            throw new RuntimeException('Uang awal tidak valid');
        }
        if ($openingCash > SaleService::MAX_AMOUNT) {
            throw new RuntimeException('Uang awal terlalu besar. Periksa lagi angkanya.');
        }
        // Satu orang satu shift: uang laci toko lain belum dicocokkan
        if ($other = $this->openElsewhere($user)) {
            throw new RuntimeException('Shift kamu di '.($other->tenant?->name ?? 'toko lain').' masih buka. Tutup dulu di sana sebelum buka shift di sini.');
        }

        return DB::transaction(function () use ($user, $openingCash) {
            if (CashierShift::open()->where('user_id', $user->id)->lockForUpdate()->exists()) {
                throw new RuntimeException('Shift kamu masih terbuka. Tutup dulu sebelum buka baru.');
            }

            return CashierShift::create(['user_id' => $user->id, 'opened_at' => now(), 'opening_cash' => $openingCash]);
        });
    }

    /** Shift yang masih buka di toko ini, untuk memilih laci siapa yang menerima / mengeluarkan uang. */
    public function openShifts(): Collection
    {
        return CashierShift::open()->with('user:id,name')->orderBy('id')->get();
    }

    /** Laci yang paling mungkin dipakai orang ini: shift-nya sendiri, atau satu-satunya shift yang buka. */
    public function suggestedDrawer(User $user, ?Collection $open = null): ?CashierShift
    {
        $open ??= $this->openShifts();

        return $open->firstWhere('user_id', $user->id) ?? ($open->count() === 1 ? $open->first() : null);
    }

    /** Shift orang ini yang mencakup waktu tersebut (berjalan atau sudah tutup). */
    public function shiftAt(?int $userId, CarbonInterface $at): ?CashierShift
    {
        return CashierShift::where('user_id', $userId)
            ->where('opened_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>=', $at))
            ->latest('opened_at')->first();
    }

    /**
     * Transaksi offline baru terkirim. Kalau jatuh di shift yang masih buka, tidak perlu apa-apa. Di shift yang sudah tutup,
     * uangnya ditambahkan ke hitungan shift itu. Di luar shift mana pun, dihitung ke shift yang sedang berjalan,
     * supaya tidak ada penjualan tunai yang lolos dari hitungan laci.
     */
    public function placeOfflineSale(Sale $sale): void
    {
        $shift = $this->shiftAt($sale->paid_by, $sale->paid_at);
        if (! $shift) {
            if (CashierShift::open()->where('user_id', $sale->paid_by)->exists()) {
                $sale->forceFill(['drawer_at' => now()])->save();
            }
            return;
        }
        if (! $shift->isOpen() && ($cash = $sale->cashAtCheckout()) > 0) {
            CashierShift::whereKey($shift->id)->incrementEach(['expected_cash' => $cash, 'late_cash' => $cash]);
        }
    }

    /**
     * Uang tunai yang perlu dikembalikan kalau transaksi ini dibatalkan.
     *
     * @return array{cash:int, source:?CashierShift}  source = shift tempat uangnya dihitung dulu (null = tidak ada)
     */
    public function refundFor(Sale $sale): array
    {
        if ($sale->status !== Sale::STATUS_COMPLETED || ! $sale->paid_at) {
            return ['cash' => 0, 'source' => null];
        }

        return [
            'cash'   => $sale->cashAtCheckout() + (int) $sale->payments()->whereNotNull('cashier_shift_id')->sum('amount'),
            'source' => $this->shiftAt($sale->paid_by, $sale->drawer_at ?? $sale->paid_at),
        ];
    }

    /**
     * Ringkasan shift (berjalan atau sudah tutup).
     *
     * @return array{cash:int, repaid:int, refund:int, qris:int, transfer:int, kartu:int, ojol:int, debt:int, count:int, expected:int}
     */
    public function summary(CashierShift $shift): array
    {
        $range = [$shift->opened_at, $shift->closed_at ?? now()];
        // Transaksi batal ikut dihitung kalau uang keluarnya tercatat (refund_cash), supaya masuk & keluarnya sama-sama kelihatan
        $all = Sale::where('paid_by', $shift->user_id)
            ->where(fn ($q) => $q->completed()->orWhere(fn ($w) => $w->where('status', Sale::STATUS_VOID)->whereNotNull('refund_cash')))
            ->where(fn ($q) => $q->whereBetween('drawer_at', $range)
                ->orWhere(fn ($w) => $w->whereNull('drawer_at')->whereBetween('paid_at', $range)))
            ->withSum('payments', 'amount')
            ->get(['id', 'status', 'payment_method', 'total_amount', 'paid_amount', 'change_amount']);
        $sales = $all->where('status', Sale::STATUS_COMPLETED);

        $cash = (int) $all->sum(fn ($s) => $s->cashAtCheckout());
        $repaid = (int) CustomerPayment::where('cashier_shift_id', $shift->id)->sum('amount');
        $refund = (int) Sale::where('refund_shift_id', $shift->id)->sum('refund_cash');

        return [
            'cash'     => $cash,
            'repaid'   => $repaid,
            'refund'   => $refund,
            'qris'     => (int) $sales->where('payment_method', 'qris')->sum('total_amount'),
            'transfer' => (int) $sales->where('payment_method', 'transfer')->sum('total_amount'),
            'kartu'    => (int) $sales->where('payment_method', 'kartu')->sum('total_amount'),
            'ojol'     => (int) $sales->whereIn('payment_method', array_keys(\App\Models\SalesChannel::CODES))->sum('total_amount'),
            'debt'     => (int) $sales->where('payment_method', 'hutang')->sum(fn ($s) => $s->total_amount - $s->cashAtCheckout()),
            'count'    => $sales->count(),
            'expected' => (int) $shift->opening_cash + $cash + $repaid - $refund,
        ];
    }

    /** @param  ?User  $by  yang menutup. Bukan pemilik shift-nya (kasir lupa menutup) → namanya ikut dicatat. */
    public function close(CashierShift $shift, int $countedCash, ?string $note = null, ?User $by = null): CashierShift
    {
        if ($countedCash < 0) {
            throw new RuntimeException('Uang dihitung tidak valid');
        }
        if ($countedCash > SaleService::MAX_AMOUNT) {
            throw new RuntimeException('Uang dihitung terlalu besar. Periksa lagi angkanya.');
        }
        $note = trim((string) $note);
        if ($by && $by->id !== $shift->user_id) {
            $note = 'Ditutup '.$by->name.($note !== '' ? ': '.$note : '');
        }

        return DB::transaction(function () use ($shift, $countedCash, $note) {
            // Dikunci: kasir dan pemilik bisa menutup shift yang sama bersamaan
            $shift = CashierShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if (! $shift->isOpen()) {
                throw new RuntimeException('Shift ini sudah ditutup');
            }
            $shift->closed_at = now();
            $summary = $this->summary($shift);
            $shift->forceFill([
                'expected_cash' => $summary['expected'],
                'closing_cash'  => $countedCash,
                'note'          => mb_substr($note, 0, 200) ?: null,
            ])->save();

            return $shift;
        });
    }
}

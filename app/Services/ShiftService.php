<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\Sale;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Shift kasir: uang awal → penjualan tunai yang diterima kasir ini → uang yang seharusnya ada di laci.
 * Dihitung dari sales.paid_by/paid_at (siapa yang menerima uang, kapan), jadi tagihan "bayar nanti"
 * masuk ke shift kasir yang menerima pembayarannya.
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

    /**
     * Ringkasan shift (berjalan atau sudah tutup).
     *
     * @return array{cash:int, qris:int, ojol:int, debt:int, count:int, expected:int}
     */
    public function summary(CashierShift $shift): array
    {
        $sales = Sale::completed()
            ->where('paid_by', $shift->user_id)
            ->whereBetween('paid_at', [$shift->opened_at, $shift->closed_at ?? now()])
            ->get(['payment_method', 'total_amount', 'paid_amount', 'change_amount']);

        // Uang tunai yang benar-benar masuk laci: dibayar − kembalian (termasuk DP transaksi hutang)
        $cash = (int) $sales->whereIn('payment_method', ['tunai', 'hutang'])->sum(fn ($s) => $s->paid_amount - $s->change_amount);

        return [
            'cash'     => $cash,
            'qris'     => (int) $sales->where('payment_method', 'qris')->sum('total_amount'),
            'transfer' => (int) $sales->where('payment_method', 'transfer')->sum('total_amount'),
            'kartu'    => (int) $sales->where('payment_method', 'kartu')->sum('total_amount'),
            'ojol'     => (int) $sales->whereIn('payment_method', array_keys(\App\Models\SalesChannel::CODES))->sum('total_amount'),
            'debt'     => (int) $sales->where('payment_method', 'hutang')->sum(fn ($s) => $s->total_amount - $s->paid_amount),
            'count'    => $sales->count(),
            'expected' => (int) $shift->opening_cash + $cash,
        ];
    }

    public function close(CashierShift $shift, int $countedCash, ?string $note = null): CashierShift
    {
        if (! $shift->isOpen()) {
            throw new RuntimeException('Shift ini sudah ditutup');
        }
        if ($countedCash < 0) {
            throw new RuntimeException('Uang dihitung tidak valid');
        }
        $shift->closed_at = now();
        $summary = $this->summary($shift);
        $shift->forceFill([
            'expected_cash' => $summary['expected'],
            'closing_cash'  => $countedCash,
            'note'          => mb_substr(trim((string) $note), 0, 200) ?: null,
        ])->save();

        return $shift;
    }
}

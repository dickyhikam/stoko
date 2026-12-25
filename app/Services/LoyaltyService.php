<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerPointLog;
use App\Models\LoyaltyProgram;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Poin member: dapat poin dari belanja yang sudah dibayar, tukar poin jadi potongan.
 * Dipanggil dari SaleService di dalam transaksi DB yang sama.
 */
class LoyaltyService
{
    /**
     * Potongan dari tukar poin, sudah dibatasi supaya tidak melebihi sisa total.
     *
     * @return array{0:int,1:int}  [poin dipakai, potongan rupiah]
     */
    public function quote(Customer $customer, int $points, int $maxDiscount): array
    {
        $program = LoyaltyProgram::active();
        if ($points <= 0) {
            return [0, 0];
        }
        if (! $program) {
            throw new RuntimeException('Program poin sedang tidak aktif');
        }
        if ($points > $customer->points) {
            throw new RuntimeException('Poin '.$customer->name.' tidak cukup');
        }
        if ($points < $program->min_redeem) {
            throw new RuntimeException('Minimal tukar '.$program->min_redeem.' poin');
        }
        // Jangan sampai potongan melebihi total: poin yang tidak terpakai tetap milik pelanggan
        $points = min($points, intdiv(max(0, $maxDiscount), max(1, $program->point_value)));

        return [$points, $points * $program->point_value];
    }

    /** Catat poin ditukar & poin didapat untuk transaksi yang baru dibuat/dibayar. */
    public function applySale(Sale $sale, int $redeemed): void
    {
        if (! $sale->customer_id) {
            return;
        }
        $customer = Customer::whereKey($sale->customer_id)->lockForUpdate()->firstOrFail();

        if ($redeemed > 0) {
            $customer->decrement('points', $redeemed);
            $this->log($customer, $sale, -$redeemed, 'redeem', 'Tukar poin '.$sale->invoice_number);
            $sale->forceFill(['points_redeemed' => $redeemed])->save();
        }

        $this->earn($sale, $customer);
    }

    /** Poin dari belanja — hanya untuk transaksi yang sudah lunas (bukan tagihan terbuka; hutang dapat poin saat dilunasi). */
    public function earn(Sale $sale, ?Customer $customer = null): void
    {
        $program = LoyaltyProgram::active();
        if (! $program || ! $sale->customer_id || $sale->status !== Sale::STATUS_COMPLETED || ! $sale->is_paid_off || $sale->points_earned > 0) {
            return;
        }
        $points = $program->pointsFor((int) $sale->total_amount);
        if ($points <= 0) {
            return;
        }
        $customer ??= Customer::whereKey($sale->customer_id)->lockForUpdate()->firstOrFail();
        $customer->increment('points', $points);
        $this->log($customer, $sale, $points, 'earn', 'Belanja '.$sale->invoice_number);
        $sale->forceFill(['points_earned' => $points])->save();
    }

    /** Transaksi dibatalkan: poin yang didapat ditarik, poin yang ditukar dikembalikan. */
    public function reverse(Sale $sale): void
    {
        if (! $sale->customer_id || ($sale->points_earned === 0 && $sale->points_redeemed === 0)) {
            return;
        }
        $customer = Customer::whereKey($sale->customer_id)->lockForUpdate()->first();
        if (! $customer) {
            return;
        }
        // Poin hasil transaksi ini mungkin sudah terpakai: saldo tidak dibuat minus
        $this->change($customer, $sale, (int) $sale->points_redeemed - (int) $sale->points_earned, 'reverse', 'Batal '.$sale->invoice_number);
    }

    /** @return int poin yang benar-benar ditambah/dikurangi */
    public function adjust(Customer $customer, int $points, string $note): int
    {
        return DB::transaction(function () use ($customer, $points, $note) {
            $customer = Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();   // poin bisa baru berubah dari kasir

            return $this->change($customer, null, $points, 'adjust', $note);
        });
    }

    /** Saldo berhenti di 0, dan riwayatnya mencatat yang benar-benar berubah: jumlah riwayat selalu sama dengan saldo. */
    private function change(Customer $customer, ?Sale $sale, int $points, string $type, string $note): int
    {
        $points = max(-(int) $customer->points, $points);
        if ($points !== 0) {
            $customer->forceFill(['points' => $customer->points + $points])->save();
            $this->log($customer, $sale, $points, $type, $note);
        }

        return $points;
    }

    private function log(Customer $customer, ?Sale $sale, int $points, string $type, string $note): void
    {
        CustomerPointLog::create([
            'customer_id' => $customer->id, 'sale_id' => $sale?->id,
            'points' => $points, 'type' => $type, 'note' => mb_substr($note, 0, 150),
        ]);
    }
}

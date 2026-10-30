<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Console\Command;

/**
 * Cadangan kalau webhook/callback terlewat (server down, salah URL):
 * tanya status pembayaran yang masih pending, dan tutup yang sudah terlalu lama.
 * Duitku melarang cek status berulang otomatis, jadi Duitku hanya dicek sekali saat tagihan kedaluwarsa.
 */
class SyncPendingPayments extends Command
{
    protected $signature = 'payments:sync';

    protected $description = 'Cek status pembayaran Midtrans/Duitku yang masih pending';

    public function handle(PaymentService $service): int
    {
        $gateways = array_values(array_filter(['midtrans', 'duitku'], fn ($g) => config("services.$g.enabled")));
        if (! $gateways) {
            $this->info('Midtrans/Duitku tidak aktif.');
            return self::SUCCESS;
        }

        $checked = 0;
        Payment::whereIn('gateway', $gateways)->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->each(function (Payment $p) use ($service, &$checked) {
                if ($p->gateway === 'duitku' && $p->expiresAt()->isFuture()) {
                    return;
                }
                $p = $service->syncStatus($p);
                // Halaman Snap kedaluwarsa setelah Payment::EXPIRES_HOURS; yang tidak pernah dibayar ditutup
                if ($p->status === 'pending' && ! $p->expiresAt()->isFuture()) {
                    $service->markFailed($p);
                }
                $checked++;
            });

        $this->info("$checked pembayaran dicek.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Console\Command;

/**
 * Cadangan kalau webhook Midtrans terlewat (server down, salah URL):
 * tanya status pembayaran yang masih pending, dan tutup yang sudah terlalu lama.
 */
class SyncPendingPayments extends Command
{
    protected $signature = 'payments:sync';

    protected $description = 'Cek status pembayaran Midtrans yang masih pending';

    public function handle(PaymentService $service): int
    {
        if (! config('services.midtrans.enabled')) {
            $this->info('Midtrans tidak aktif.');
            return self::SUCCESS;
        }

        $checked = 0;
        Payment::where('gateway', 'midtrans')->where('status', 'pending')
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->each(function (Payment $p) use ($service, &$checked) {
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

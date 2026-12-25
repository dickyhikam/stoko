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
    /** Gateway tidak menjawab: tagihan dibiarkan menunggu paling lama sekian jam setelah kedaluwarsa. */
    private const GIVE_UP_HOURS = 48;

    protected $signature = 'payments:sync';

    protected $description = 'Cek status pembayaran QiosPay/Midtrans/Duitku yang masih pending';

    public function handle(PaymentService $service): int
    {
        $gateways = array_values(array_filter(['qiospay', 'midtrans', 'duitku'], $service->accepts(...)));
        if (! $gateways) {
            $this->info('Belum ada kunci QiosPay/Midtrans/Duitku yang terisi.');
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
                // (kalau gateway tidak menjawab, dicoba lagi nanti: bisa jadi sebenarnya sudah dibayar)
                $known = $service->gatewayAnswered || $p->expiresAt()->addHours(self::GIVE_UP_HOURS)->isPast();
                if ($p->status === 'pending' && ! $p->expiresAt()->isFuture() && $known) {
                    $service->markFailed($p);
                }
                $checked++;
            });

        // Order yang "diganti" (voucher dipasang/dilepas) tapi ternyata tetap dibayar, sementara webhook terlewat.
        // Midtrans & QiosPay: dicek sampai 1 jam setelah kedaluwarsa. Duitku: sekali saja setelah kedaluwarsa
        // (updated_at belum berubah sejak kedaluwarsa = belum pernah dicek).
        Payment::whereIn('gateway', $gateways)->where('status', 'cancelled')
            ->where('created_at', '>=', now()->subHours(Payment::EXPIRES_HOURS + 48))
            ->where('created_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->each(function (Payment $p) use ($service, &$checked) {
                $expiry = $p->expiresAt();
                $due = $p->gateway === 'duitku'
                    ? $expiry->isPast() && $p->updated_at?->lt($expiry)
                    : now()->lt($expiry->copy()->addHour());
                if (! $due) {
                    return;
                }
                $service->syncStatus($p);
                if ($service->gatewayAnswered) {
                    $p->touch();   // tanda sudah dicek (Duitku tidak dicek lagi)
                }
                $checked++;
            });

        $this->info("$checked pembayaran dicek.");

        return self::SUCCESS;
    }
}

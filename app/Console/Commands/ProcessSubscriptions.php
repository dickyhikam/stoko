<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Command;

/**
 * Cron harian untuk:
 * - Update status tenant yang trial / langganan-nya sudah lewat → expired
 * - Kirim reminder email trial mau habis (3 & 1 hari sebelum)
 * - Kirim notifikasi sekali saat baru saja expired
 *
 * Jadwal: every day at 06:00 (lihat routes/console.php).
 */
class ProcessSubscriptions extends Command
{
    protected $signature = 'subscriptions:process {--no-mail : Lewati pengiriman email}';
    protected $description = 'Update status langganan & kirim reminder ke owner toko';

    public function handle(): int
    {
        $sendMail = ! $this->option('no-mail');

        $expired = 0;
        $reminders = 0;

        // Loop tanpa global scope (cron harus jalan lintas-tenant)
        Tenant::query()->chunkById(100, function ($tenants) use ($sendMail, &$expired, &$reminders) {
            foreach ($tenants as $tenant) {
                // 1. Trial / langganan habis → mark expired + kirim email
                if ($tenant->subscription_status !== 'expired') {
                    $isExpired =
                        ($tenant->isOnTrial()    && $tenant->trial_ends_at        && $tenant->trial_ends_at->isPast()) ||
                        (! $tenant->isOnTrial() && $tenant->subscription_ends_at && $tenant->subscription_ends_at->isPast());

                    if ($isExpired) {
                        $tenant->forceFill(['subscription_status' => 'expired'])->save();
                        $expired++;

                        if ($sendMail && $tenant->owner) {
                            $tenant->owner->notify(new SubscriptionExpired($tenant));
                        }
                        continue;
                    }
                }

                // 2. Reminder trial mau habis (H-3 & H-1)
                if ($tenant->isOnTrial() && $tenant->trial_ends_at) {
                    $daysLeft = (int) now()->startOfDay()->diffInDays($tenant->trial_ends_at->startOfDay(), false);
                    if (in_array($daysLeft, [3, 1], true) && $sendMail && $tenant->owner) {
                        $tenant->owner->notify(new TrialEndingSoon($tenant, $daysLeft));
                        $reminders++;
                    }
                }
            }
        });

        $this->info("Tandai expired: {$expired} toko.");
        $this->info("Kirim reminder trial: {$reminders} toko.");

        return self::SUCCESS;
    }
}

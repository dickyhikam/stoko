<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Notifications\MovedToFreePlan;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Command;

/**
 * Cron harian untuk:
 * - Trial / langganan lewat: usaha pertama owner turun ke Paket Gratis, cabang & usaha lain expired
 * - Kirim reminder email trial mau habis (3 & 1 hari sebelum)
 * - Kirim reminder email paket berbayar mau habis (7, 3 & 1 hari sebelum)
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
        $free = 0;
        $reminders = 0;
        $renewals = 0;

        // Loop tanpa global scope (cron harus jalan lintas-tenant)
        Tenant::query()->chunkById(100, function ($tenants) use ($sendMail, &$expired, &$free, &$reminders, &$renewals) {
            foreach ($tenants as $tenant) {
                // 1. Trial / langganan habis: usaha pertama turun ke Gratis, lainnya terkunci
                $result = $tenant->lapse();
                if ($result) {
                    $result === 'free' ? $free++ : $expired++;
                    if ($sendMail && $tenant->owner) {
                        $tenant->owner->notify($result === 'free' ? new MovedToFreePlan($tenant) : new SubscriptionExpired($tenant));
                    }
                    continue;
                }

                // 2. Reminder trial mau habis (H-3 & H-1)
                if ($tenant->isOnTrial() && $tenant->trial_ends_at) {
                    $daysLeft = (int) now()->startOfDay()->diffInDays($tenant->trial_ends_at->startOfDay(), false);
                    if (in_array($daysLeft, [3, 1], true) && $sendMail && $tenant->owner) {
                        $tenant->owner->notify(new TrialEndingSoon($tenant, $daysLeft));
                        $reminders++;
                    }
                }

                // 3. Reminder paket berbayar mau habis (H-7, H-3, H-1)
                $daysLeft = $tenant->subscriptionDaysLeft();
                if (in_array($daysLeft, [7, 3, 1], true) && $sendMail && $tenant->owner) {
                    $tenant->owner->notify(new SubscriptionEndingSoon($tenant, $daysLeft));
                    $renewals++;
                }
            }
        });

        $this->info("Turun ke Gratis: {$free} toko.");
        $this->info("Tandai expired: {$expired} toko.");
        $this->info("Kirim reminder trial: {$reminders} toko.");
        $this->info("Kirim reminder perpanjang: {$renewals} toko.");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Notifications\MovedToFreePlan;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use Illuminate\Console\Command;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Cron harian untuk:
 * - Trial / langganan lewat: usaha pertama owner turun ke Paket Gratis, cabang & usaha lain expired
 * - Email sekali setelah paket habis, juga kalau paketnya sudah diturunkan duluan saat toko dibuka
 * - Pengingat trial mau habis (3 & 1 hari sebelum) dan paket berbayar mau habis (7, 3 & 1 hari sebelum)
 *
 * Aman dijalankan ulang di hari yang sama. Email yang gagal tidak menghentikan toko lain dan dicoba lagi
 * di jadwal berikutnya. Jadwal: every day at 06:00 (lihat routes/console.php).
 */
class ProcessSubscriptions extends Command
{
    /** Email "paket habis" yang terus gagal tidak dicoba lagi setelah sekian hari. */
    private const NOTICE_DAYS = 7;

    /** Mulai mencatat pemeriksaan sekian hari sebelum paket habis: lebih awal dari pengingat pertama (H-7). */
    private const WATCH_DAYS = 14;

    protected $signature = 'subscriptions:process {--no-mail : Lewati pengiriman email}';
    protected $description = 'Update status langganan & kirim reminder ke owner toko';

    /** @var array<string, int> */
    private array $count;

    public function handle(): int
    {
        $this->count = ['free' => 0, 'expired' => 0, 'trial' => 0, 'renewal' => 0, 'failed' => 0];

        // Loop tanpa global scope (cron harus jalan lintas-tenant)
        Tenant::query()->with('owner')->chunkById(100, function ($tenants) {
            foreach ($tenants as $tenant) {
                try {
                    $this->process($tenant, ! $this->option('no-mail'));
                } catch (\Throwable $e) {
                    // Satu toko bermasalah (mis. alamat email ditolak) tidak boleh menahan toko lain
                    report($e);
                    $this->count['failed']++;
                    $this->error("Gagal untuk toko #{$tenant->id}: ".$e->getMessage());
                }
            }
        });

        $this->info("Turun ke Gratis: {$this->count['free']} toko.");
        $this->info("Tandai expired: {$this->count['expired']} toko.");
        $this->info("Kirim reminder trial: {$this->count['trial']} toko.");
        $this->info("Kirim reminder perpanjang: {$this->count['renewal']} toko.");
        if ($this->count['failed']) {
            $this->warn("Gagal: {$this->count['failed']} toko, dicoba lagi di jadwal berikutnya.");
        }

        return self::SUCCESS;
    }

    private function process(Tenant $tenant, bool $sendMail): void
    {
        // 1. Trial / langganan habis: usaha pertama turun ke Gratis, lainnya terkunci
        if ($result = $tenant->lapse()) {
            $this->count[$result]++;
        }

        if (! $sendMail) {
            // --no-mail: yang habis di proses ini memang tidak diberi tahu
            if ($result) {
                $tenant->forceFill(['lapse_notice' => null])->save();
            }

            return;
        }

        if ($tenant->lapse_notice) {
            $this->sendLapseNotice($tenant);
        }
        if (! $result) {
            $this->sendReminder($tenant);
        }
    }

    /** 2. Email "paket habis" yang belum terkirim. */
    private function sendLapseNotice(Tenant $tenant): void
    {
        $mail = match (true) {
            (bool) $tenant->lapsed_at?->lt(now()->subDays(self::NOTICE_DAYS)) => null,
            // Sudah berlangganan lagi atau disuspend sebelum emailnya sempat dikirim: isinya tidak benar lagi
            $tenant->lapse_notice === 'free' && $tenant->isFree() && $tenant->isActive() => new MovedToFreePlan($tenant),
            $tenant->lapse_notice === 'expired' && $tenant->subscription_status === 'expired' => new SubscriptionExpired($tenant),
            default => null,
        };

        if ($mail) {
            $tenant->owner?->notify($mail);
        }
        $tenant->forceFill(['lapse_notice' => null])->save();
    }

    /** 3. Pengingat trial (H-3 & H-1) dan paket berbayar (H-7, H-3 & H-1), termasuk yang terlewat. */
    private function sendReminder(Tenant $tenant): void
    {
        [$ends, $steps, $kind] = $tenant->isOnTrial()
            ? [$tenant->trial_ends_at, [1, 3], 'trial']
            : [$tenant->subscription_ends_at, [1, 3, 7], 'renewal'];
        if (! $ends || $tenant->isFree() || ! $tenant->isActive()) {
            return;
        }

        $today = now()->startOfDay();
        $left = (int) $today->diffInDays($ends->copy()->startOfDay(), false);
        if ($left > self::WATCH_DAYS || $tenant->reminders_checked_on?->gte($today)) {
            return;
        }

        // Belum pernah diperiksa = anggap kemarin sudah, supaya hanya jadwal hari ini yang dikirim
        $since = $tenant->reminders_checked_on ?? $today->copy()->subDay();
        if ($left > 0 && $tenant->owner && $this->isDue($ends, $steps, $since, $today)) {
            // Dicatat dulu: kalau pengiriman gagal, jadwal berikutnya tahu pengingat ini belum terkirim
            $tenant->forceFill(['reminders_checked_on' => $since])->save();
            $tenant->owner->notify($this->reminder($kind, $tenant, $left));
            $this->count[$kind]++;
        }
        $tenant->forceFill(['reminders_checked_on' => $today])->save();
    }

    /** Ada jadwal pengingat yang jatuh sesudah $since sampai hari ini? Beberapa yang terlewat cukup satu email. */
    private function isDue(Carbon $ends, array $steps, Carbon $since, Carbon $today): bool
    {
        foreach ($steps as $days) {
            if ($ends->copy()->startOfDay()->subDays($days)->betweenExcluded($since, $today->copy()->addSecond())) {
                return true;
            }
        }

        return false;
    }

    private function reminder(string $kind, Tenant $tenant, int $left): Notification
    {
        return $kind === 'trial' ? new TrialEndingSoon($tenant, $left) : new SubscriptionEndingSoon($tenant, $left);
    }
}

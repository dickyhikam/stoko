<?php

namespace App\Support;

use App\Models\Tenant;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Kapan pemilik usaha diminta menilai Tosellba dari dalam aplikasi.
 * Pertama muncul setelah N hari pemakaian, lalu (kalau ditunda) muncul lagi tiap M hari
 * sampai pemilik benar-benar mengirim penilaian. Diatur dari panel admin › Testimoni.
 */
class ReviewPrompt
{
    /** @return array{enabled:bool, first_after_days:int, repeat_days:int} */
    public static function settings(): array
    {
        $s = Site::get('review_prompt');

        return [
            'enabled'          => (bool) ($s['enabled'] ?? true),
            'first_after_days' => max(0, (int) ($s['first_after_days'] ?? 30)),
            'repeat_days'      => max(1, (int) ($s['repeat_days'] ?? 7)),
        ];
    }

    /** Mulai memakai Tosellba = usaha pertama milik pemilik dibuat (cadangan: tanggal daftar). */
    public static function startedAt(User $user): Carbon
    {
        $first = Tenant::where('owner_user_id', $user->id)->min('created_at');

        return $first ? Carbon::parse($first) : $user->created_at;
    }

    public static function hasReviewed(User $user): bool
    {
        return Testimonial::where('user_id', $user->id)->whereNotNull('submitted_at')->exists();
    }

    public static function shouldShow(?User $user, ?string $role): bool
    {
        $s = self::settings();
        if (! $s['enabled'] || ! $user || $role !== 'owner') {
            return false;
        }
        if (self::startedAt($user)->addDays($s['first_after_days'])->isFuture()) {
            return false;
        }
        // Tur sambutan tampil di halaman yang sama: jangan sampai dua jendela bertumpuk, dan beri jeda sehari setelah tur
        $tourSeenAt = Guide::seenAt($user, 'home');
        if (! $tourSeenAt || $tourSeenAt->addDay()->isFuture()) {
            return false;
        }
        if ($user->review_snoozed_at && $user->review_snoozed_at->copy()->addDays($s['repeat_days'])->isFuture()) {
            return false;
        }

        return ! self::hasReviewed($user);
    }

    /** "Nanti saja": tunda sampai jeda ulang berikutnya. */
    public static function snooze(User $user): void
    {
        $user->forceFill(['review_snoozed_at' => now()])->save();
    }

    /** Lama pakai untuk ditampilkan di testimoni, mis. "3 bulan pakai". */
    public static function usingSince(User $user): string
    {
        $start = self::startedAt($user);
        $months = (int) $start->diffInMonths(now());
        if ($months >= 1) {
            return $months.' bulan pakai';
        }

        return max(1, (int) $start->diffInWeeks(now())).' minggu pakai';
    }
}

<?php

namespace App\Support;

use App\Models\SiteSetting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Pengumuman gangguan dari tim Tosellba (mis. "QRIS sedang gangguan dari bank"), tampil sebagai banner
 * di semua toko sampai waktunya habis. Disimpan di site_settings, dibaca lewat cache 1 menit.
 */
class Announcement
{
    public const LEVELS = ['info' => 'Info', 'warning' => 'Gangguan'];

    /** Pilihan lama tampil (tanpa kalender bawaan browser). */
    public const DURATIONS = ['1h' => '1 jam', '3h' => '3 jam', 'today' => 'Sampai akhir hari ini', 'forever' => 'Sampai dihapus'];

    /** Ubah isi pengumuman yang sedang tampil tanpa mengubah sampai kapan tampilnya. */
    public const KEEP = 'keep';

    private const CACHE_KEY = 'site.announcement';

    /** @return array{text: string, level: string, until: ?string}|null  null = tidak ada pengumuman aktif */
    public static function current(): ?array
    {
        $a = Cache::remember(self::CACHE_KEY, 60, fn () => SiteSetting::where('key', 'announcement')->value('value'));
        if (! is_array($a) || trim((string) ($a['text'] ?? '')) === '') {
            return null;
        }
        if (! empty($a['until']) && Carbon::parse($a['until'])->isPast()) {
            return null;
        }

        return $a;
    }

    public static function set(string $text, string $level, string $duration, ?int $adminId = null): void
    {
        $until = match ($duration) {
            '1h'    => now()->addHour(),
            '3h'    => now()->addHours(3),
            'today' => now()->endOfDay(),
            self::KEEP => ($now = self::current()) && $now['until'] ? Carbon::parse($now['until']) : null,
            default => null,
        };
        SiteSetting::updateOrCreate(['key' => 'announcement'], [
            'value'      => ['text' => trim($text), 'level' => $level, 'until' => $until?->toIso8601String()],
            'updated_by' => $adminId,
        ]);
        self::forget();
    }

    public static function clear(?int $adminId = null): void
    {
        SiteSetting::updateOrCreate(['key' => 'announcement'], ['value' => ['text' => '', 'level' => 'info', 'until' => null], 'updated_by' => $adminId]);
        self::forget();
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}

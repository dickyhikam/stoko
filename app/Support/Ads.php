<?php

namespace App\Support;

use App\Models\Ad;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;

/**
 * Slot iklan untuk toko Paket Gratis. Urutan isi: iklan sendiri (dikelola Super Admin),
 * lalu Google AdSense kalau sudah dipasang, terakhir promo Paket Lengkap.
 * Slot hanya ada di halaman ringkasan (bukan kasir, form, struk) supaya tidak ada klik tak sengaja.
 */
class Ads
{
    public const PLACEMENTS = [
        'dashboard' => 'Beranda (di bawah ringkasan)',
        'reports'   => 'Laporan',
        'more'      => 'Menu Lainnya (HP)',
    ];

    public const AUDIENCES = ['all' => 'Semua usaha', 'retail' => 'Toko / kelontong', 'fnb' => 'Warung makan & minuman'];

    public static function shouldShow(?Tenant $tenant): bool
    {
        return $tenant !== null && ! PlanLimits::can($tenant, 'no_ads');
    }

    /** Paket yang menampilkan iklan: fitur "Tanpa iklan"-nya mati di Paket & Akses. @return array<string, string> key => "Paket Gratis" */
    public static function plans(): array
    {
        return collect(PlanLimits::plans())->reject(fn ($p) => $p['features']['no_ads'] ?? false)->map(fn ($p) => 'Paket '.$p['name'])->all();
    }

    /** Toko yang melihat iklan: shouldShow() sebagai query, hanya yang tidak terkunci. */
    public static function audience(): Builder
    {
        return Tenant::whereActive()->whereIn('subscription_plan', array_keys(self::plans()));
    }

    /** Pilih satu iklan aktif untuk slot ini (acak, sesuai bobot) dan hitung tayangannya. */
    public static function pick(string $placement, Tenant $tenant): ?Ad
    {
        $type = BusinessType::of($tenant);
        $ads = Ad::live()->whereIn('audience', ['all', $type])->get(['id', 'placements', 'weight'])
            ->filter(fn (Ad $a) => in_array($placement, (array) $a->placements, true))->values();
        if ($ads->isEmpty()) {
            return null;
        }

        $r = mt_rand(1, max(1, (int) $ads->sum(fn ($a) => max(1, $a->weight))));
        $chosen = $ads->first(function ($a) use (&$r) {
            $r -= max(1, $a->weight);
            return $r <= 0;
        }) ?? $ads->last();

        Ad::whereKey($chosen->id)->increment('impressions');

        return Ad::find($chosen->id);
    }

    /** Kode AdSense untuk slot ini, atau null kalau belum dipasang di .env. */
    public static function adsense(string $placement): ?array
    {
        $client = config('services.adsense.client');
        $slot = config("services.adsense.slots.$placement");

        return $client && $slot ? ['client' => $client, 'slot' => $slot] : null;
    }
}

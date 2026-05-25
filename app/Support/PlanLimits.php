<?php

namespace App\Support;

use App\Models\Tenant;

class PlanLimits
{
    /** Definisi paket dari config. */
    public static function plans(): array
    {
        return config('plans.plans', []);
    }

    /** Detail paket spesifik. */
    public static function plan(string $key): ?array
    {
        return config("plans.plans.$key");
    }

    /** Limit numerik untuk kategori tertentu pada paket toko. null = unlimited atau no-tenant. */
    public static function limit(?Tenant $tenant, string $key): ?int
    {
        if (! $tenant) return null;
        $plan = $tenant->subscription_plan ?: 'trial';
        $value = config("plans.plans.$plan.limits.$key");
        return $value === null ? null : (int) $value;
    }

    /** Apakah jumlah saat ini sudah mencapai/melampaui limit? */
    public static function isLimitReached(?Tenant $tenant, string $key, int $currentCount): bool
    {
        if (! $tenant) return false;
        $limit = self::limit($tenant, $key);
        if ($limit === null) return false; // unlimited
        return $currentCount >= $limit;
    }

    /** Apakah tenant boleh pakai fitur tertentu? Aman saat tenant null (return false). */
    public static function can(?Tenant $tenant, string $feature): bool
    {
        if (! $tenant) return false;
        $plan = $tenant->subscription_plan ?: 'trial';
        return (bool) config("plans.plans.$plan.features.$feature", false);
    }

    /** Pesan saat user coba pakai fitur yang tidak tersedia di paket. */
    public static function featureMessage(?Tenant $tenant, string $feature): string
    {
        $planKey = $tenant?->subscription_plan ?: 'trial';
        $plan = self::plan($planKey);
        $label = config("plans.features.$feature", $feature);
        $planName = $plan['name'] ?? ucfirst($planKey);
        return "Fitur \"$label\" tidak tersedia di paket {$planName}. Naikkan paket untuk membukanya.";
    }

    /** Pesan limit untuk ditampilkan ke user (ramah). */
    public static function limitMessage(?Tenant $tenant, string $key): string
    {
        $limit = self::limit($tenant, $key);
        $planKey = $tenant?->subscription_plan ?: 'trial';
        $plan = self::plan($planKey);
        $planName = $plan['name'] ?? ucfirst($planKey);
        $label = match ($key) {
            'kasir'    => 'kasir',
            'admin'    => 'admin',
            'products' => 'barang',
            default    => $key,
        };

        return "Batas $label paket {$planName} adalah $limit. Naikkan paket untuk menambah lagi.";
    }
}

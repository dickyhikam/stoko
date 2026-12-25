<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Mode gudang & dapur (warung): stok bahan dipisah dua tempat.
 * Belanja masuk gudang (`storeroom_stock`), dikeluarkan ke dapur (`stock`), resep memotong stok dapur.
 * Mati (bawaan): satu stok seperti biasa. Halamannya fitur berbayar, jadi modenya ikut mati kalau paketnya tidak memuatnya:
 * stok baru tidak boleh masuk gudang yang halamannya terkunci.
 */
class Storeroom
{
    public static function enabled(?Tenant $tenant = null): bool
    {
        $tenant ??= TenantContext::current();

        return self::switchedOn($tenant) && PlanLimits::can($tenant, 'ingredient_purchases');
    }

    /** Masih tersetel menyala padahal paketnya tidak lagi memuat gudang: isinya perlu digabung ke dapur (StockControlService). */
    public static function lockedOut(?Tenant $tenant): bool
    {
        return self::switchedOn($tenant) && ! PlanLimits::can($tenant, 'ingredient_purchases');
    }

    private static function switchedOn(?Tenant $tenant): bool
    {
        return (bool) (($tenant?->fnb_settings ?? [])['storeroom'] ?? false);
    }
}

<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Mode gudang & dapur (warung): stok bahan dipisah dua tempat.
 * Belanja masuk gudang (`storeroom_stock`), dikeluarkan ke dapur (`stock`), resep memotong stok dapur.
 * Mati (bawaan): satu stok seperti biasa.
 */
class Storeroom
{
    public static function enabled(?Tenant $tenant = null): bool
    {
        $tenant ??= TenantContext::current();

        return (bool) (($tenant?->fnb_settings ?? [])['storeroom'] ?? false);
    }
}

<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Mode kasir: tampilan layar penuh yang fokus ke transaksi (rail menu kasir, tanpa sidebar & info paket).
 * Akun kasir selalu memakainya; owner/admin bisa menyalakannya sendiri saat sedang jaga toko.
 */
class CashierMode
{
    private const SESSION_KEY = 'cashier_mode';

    public static function active(): bool
    {
        $role = TenantContext::role();

        return $role === 'kasir' || (self::canToggle() && session(self::SESSION_KEY, false));
    }

    public static function canToggle(): bool
    {
        return in_array(TenantContext::role(), ['owner', 'admin'], true);
    }

    public static function set(bool $on): void
    {
        session([self::SESSION_KEY => $on]);
    }

    /** Halaman jual sesuai jenis usaha: warung pakai kasir menu, toko pakai POS barang. */
    public static function sellRoute(?Tenant $tenant = null): string
    {
        return BusinessType::allows('fnb_cashier', $tenant) ? 'fnb.cashier' : 'pos';
    }
}

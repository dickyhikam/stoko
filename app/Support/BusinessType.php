<?php

namespace App\Support;

use App\Models\Tenant;

class BusinessType
{
    public const RETAIL = 'retail';
    public const FNB = 'fnb';

    /** @return array<string, array> */
    public static function all(): array
    {
        return config('business_types.types', []);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** Jenis usaha tenant (default tenant aktif). Nilai tak dikenal dianggap retail. */
    public static function of(?Tenant $tenant = null): string
    {
        $type = ($tenant ?? TenantContext::current())?->business_type;

        return array_key_exists((string) $type, self::all())
            ? $type
            : config('business_types.default', self::RETAIL);
    }

    public static function isFnb(?Tenant $tenant = null): bool
    {
        return self::of($tenant) === self::FNB;
    }

    public static function label(?string $type = null): string
    {
        $type ??= self::of();
        return self::all()[$type]['label'] ?? ucfirst($type);
    }

    /** Istilah sesuai jenis usaha, mis. term('product') → "Barang" / "Menu". */
    public static function term(string $key, ?Tenant $tenant = null): string
    {
        $type = self::of($tenant);
        return self::all()[$type]['terms'][$key]
            ?? self::all()[self::RETAIL]['terms'][$key]
            ?? $key;
    }

    /** Modul yang tidak tercantum dianggap tersedia. */
    public static function allows(string $module, ?Tenant $tenant = null): bool
    {
        return (bool) (self::all()[self::of($tenant)]['modules'][$module] ?? true);
    }
}

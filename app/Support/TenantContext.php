<?php

namespace App\Support;

use App\Models\Tenant;

class TenantContext
{
    protected static ?Tenant $current = null;
    protected static ?string $role = null;

    public static function set(Tenant $tenant, ?string $role = null): void
    {
        self::$current = $tenant;
        self::$role = $role;
        if (TimeZone::apply($tenant->timezone) && $tenant->exists) {
            // Keduanya dibaca sebelum jamnya berganti
            $tenant->refresh();
            auth()->user()?->refresh();
        }
    }

    public static function clear(): void
    {
        self::$current = null;
        self::$role = null;
        TimeZone::apply(null);
    }

    public static function current(): ?Tenant
    {
        return self::$current;
    }

    public static function id(): ?int
    {
        return self::$current?->id;
    }

    public static function role(): ?string
    {
        return self::$role;
    }

    public static function hasRole(string|array $roles): bool
    {
        $roles = (array) $roles;
        return in_array(self::$role, $roles, true);
    }
}

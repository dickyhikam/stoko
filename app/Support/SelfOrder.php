<?php

namespace App\Support;

use App\Models\DiningTable;
use App\Models\Sale;
use App\Models\Tenant;

/**
 * Pesan dari meja (scan QR): sakelar buka/tutup, dan pesanan barunya untuk angka di menu + bunyi (resources/js/order-alert.js).
 * Sakelarnya ada di Meja & Tagihan, disimpan di `tenants.fnb_settings`; bawaannya buka.
 */
class SelfOrder
{
    public const CLOSED = 'Pesan dari meja sedang ditutup. Silakan pesan langsung ke kasir.';

    public static function isOpen(?Tenant $tenant = null): bool
    {
        $tenant ??= TenantContext::current();

        return ! (($tenant?->fnb_settings ?? [])['self_order_closed'] ?? false);
    }

    public static function setOpen(bool $open): void
    {
        $tenant = TenantContext::current();
        $tenant->forceFill(['fnb_settings' => array_merge((array) $tenant->fnb_settings, ['self_order_closed' => ! $open])])->save();
    }

    /** Warung ini memakai pesan dari meja: paketnya memuat, dan ada meja yang QR-nya aktif. */
    public static function enabled(?Tenant $tenant = null): bool
    {
        $tenant ??= TenantContext::current();

        return $tenant && BusinessType::isFnb($tenant) && BusinessType::allows('tables', $tenant)
            && PlanLimits::can($tenant, 'self_order') && DiningTable::active()->exists();
    }

    /**
     * Angka di menu: pesanan dari meja yang belum mulai dimasak & tagihan yang belum dibayar.
     * Pesanan dari kasir tidak dihitung: warung yang tidak memakai papan tidak perlu angka yang terus naik.
     *
     * @return array{waiting:int, bills:int, latest:int, fresh:list<string>}  fresh = tempat pesanan yang lebih baru dari $since
     */
    public static function pulse(?int $since = null): array
    {
        $waiting = Sale::onBoard()->where('source', Sale::SOURCE_SELF_ORDER)->where('fulfillment_status', 'waiting')
            ->with('diningTable:id,name')->orderBy('id')->get(['id', 'dining_table_id', 'customer_label']);

        return [
            'waiting' => $waiting->count(),
            'bills'   => Sale::open()->count(),
            'latest'  => (int) $waiting->max('id'),
            'fresh'   => $since === null ? [] : $waiting->where('id', '>', $since)
                ->map(fn ($s) => $s->diningTable?->name ?? $s->customer_label ?? 'meja')->values()->all(),
        ];
    }
}

<?php

namespace App\Support;

/**
 * Menu aplikasi toko (sidebar desktop & drawer HP), berupa grup bertingkat.
 * Peran & modul di sini harus sama dengan middleware di routes/web.php —
 * menu hanya menyembunyikan, pengamanannya tetap di route.
 */
class AppNav
{
    /**
     * @param  array<string, int>  $badges  angka kecil di samping menu, per nama route
     * @return array<int, array{key:string, title:string, icon:string, route:?string, items: array<int, array{route:string, label:string, active:array<int,string>, badge:?int}>}>
     */
    public static function groups(?string $role, int $groupSize = 1, array $badges = []): array
    {
        $manage = in_array($role, ['owner', 'admin'], true);
        $owner = $role === 'owner';
        $fnb = BusinessType::allows('fnb_cashier');

        // `locked`: fitur tidak ada di paket toko — menu tetap tampil (dengan gembok) supaya ketahuan bisa dibuka
        $item = fn (string $route, string $label, array $active = [], ?string $feature = null) => [
            'route' => $route, 'label' => $label, 'active' => $active ?: [$route], 'badge' => $badges[$route] ?? null,
            'locked' => $feature !== null && ! PlanLimits::can(TenantContext::current(), $feature),
        ];
        $only = fn (array $items) => array_values(array_filter($items));

        $groups = [
            ['key' => 'home', 'title' => 'Beranda', 'icon' => 'dashboard', 'route' => 'dashboard', 'items' => []],
            ['key' => 'sales', 'title' => 'Penjualan', 'icon' => 'cart', 'route' => null, 'items' => $only([
                $item($fnb ? 'fnb.cashier' : 'pos', $fnb ? 'Kasir' : 'Jual', ['pos', 'fnb.cashier', 'sales.detail']),
                BusinessType::allows('order_board') ? $item('fnb.orders', 'Papan pesanan') : null,
                BusinessType::allows('tables') ? $item('fnb.tables', 'Meja & tagihan', ['fnb.tables', 'fnb.tables.manage']) : null,
                BusinessType::allows('tables') ? $item('fnb.reservations', 'Reservasi', [], 'reservations') : null,
                $item('shifts', 'Shift kasir'),
                $manage ? $item('more.payments', 'Metode pembayaran') : null,
            ])],
        ];

        if ($manage) {
            // Grup sendiri (bukan di bawah Penjualan) supaya laporan langsung kelihatan
            $groups[] = ['key' => 'reports', 'title' => 'Laporan', 'icon' => 'chart', 'route' => null, 'items' => $only([
                $item('reports', 'Penjualan & laba'),
                $owner ? $item('reports.analysis', 'Analisa usaha', [], 'business_analysis') : null,
                $owner && $groupSize > 1 ? $item('reports.branches', 'Semua cabang') : null,
            ])];

            $groups[] = ['key' => 'catalog', 'title' => 'Katalog', 'icon' => 'package', 'route' => null, 'items' => $only([
                $item('products', BusinessType::term('product'), ['products', 'products.import', 'products.create', 'products.edit']),
                BusinessType::allows('menu_options') ? $item('menu.options', 'Pilihan menu') : $item('products.categories', 'Kategori'),
                BusinessType::allows('channel_prices') ? $item('menu.channels', 'Harga ojol') : null,
                $item('customers', 'Pelanggan', ['customers', 'customers.detail']),
            ])];

            // Warung: bahan dari belanja/pesanan supplier → gudang → dapur → hitung sisa saat tutup
            $recipes = BusinessType::allows('recipes');
            $stock = $only([
                $recipes ? $item('fnb.ingredients', 'Bahan & resep') : null,
                $recipes ? $item('fnb.purchases', 'Belanja & pesanan', ['fnb.purchases', 'fnb.purchases.create', 'fnb.purchases.receive'], 'ingredient_purchases') : null,
                $recipes ? $item('fnb.storeroom', 'Gudang & dapur', [], 'ingredient_purchases') : null,
                $recipes ? $item('fnb.counts', 'Hitung sisa', ['fnb.counts', 'fnb.counts.create'], 'ingredient_purchases') : null,
                BusinessType::allows('suppliers') ? $item('suppliers', 'Supplier', [], 'stock_tools') : null,
                BusinessType::allows('purchases') ? $item('purchases', 'Pembelian', ['purchases', 'purchases.create', 'purchases.show'], 'stock_tools') : null,
                BusinessType::allows('opname') ? $item('opname', 'Stok opname', ['opname', 'opname.create', 'opname.show'], 'stock_tools') : null,
                BusinessType::allows('stock_movements') ? $item('reports.stock', 'Riwayat stok') : null,
            ]);
            if ($stock) {
                $groups[] = ['key' => 'stock', 'title' => 'Stok', 'icon' => 'clipboard', 'route' => null, 'items' => $stock];
            }
        }

        if ($owner) {
            $groups[] = ['key' => 'settings', 'title' => 'Pengaturan', 'icon' => 'settings', 'route' => null, 'items' => [
                $item('more.settings', 'Pengaturan '.strtolower(BusinessType::term('store'))),
                $item('more.receipt', 'Tampilan struk & invoice', [], 'custom_receipt'),
                $item('more.users', 'Kasir & admin'),
                $item('more.plan', 'Paket langganan'),
                $item('billing.history', 'Riwayat pembayaran'),
            ]];
        }

        $groups[] = ['key' => 'guide', 'title' => 'Panduan', 'icon' => 'compass', 'route' => 'guide', 'items' => []];

        return $groups;
    }

    /** Route aktif cocok dengan item menu? */
    public static function isActive(array $item): bool
    {
        return in_array(request()->route()?->getName(), $item['active'], true);
    }

    /** Grup yang berisi halaman aktif. */
    public static function activeGroup(array $groups): ?array
    {
        foreach ($groups as $g) {
            if (($g['route'] && request()->routeIs($g['route'], $g['route'].'.*')) || collect($g['items'])->contains(fn ($i) => self::isActive($i))) {
                return $g;
            }
        }
        return null;
    }
}

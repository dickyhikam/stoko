<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Landing
Route::view('/', 'welcome')->name('welcome');

// Guest
Route::middleware('guest')->group(function () {
    Route::livewire('/masuk',  'auth.login')->name('login');
    Route::livewire('/daftar', 'auth.register')->name('register');
});

// Super-admin panel (tim Stoko internal — bukan owner toko)
Route::middleware(['auth', 'super_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/',              'admin.dashboard')->name('dashboard');
        Route::livewire('/tenants',       'admin.tenants')->name('tenants');
        Route::livewire('/tenants/{id}',  'admin.tenant-detail')->name('tenant.detail');
    });

// Logged in
Route::middleware('auth')->group(function () {
    Route::livewire('/onboarding', 'onboarding.create-store')->name('onboarding.create');

    // Halaman billing tetap boleh diakses meski paket habis (perlu user upgrade)
    Route::middleware('tenant')->group(function () {
        Route::livewire('/paket-habis',           'billing.expired')->name('billing.expired');
        Route::livewire('/billing/checkout',      'billing.checkout')->name('billing.checkout');
        Route::livewire('/lainnya/riwayat-bayar', 'billing.history')->name('billing.history');
    });

    // App utama — paket harus aktif
    Route::middleware(['tenant', 'subscription'])->group(function () {
        Route::livewire('/beranda',         'dashboard.index')->name('dashboard');

        Route::livewire('/barang',          'products.index')->name('products');
        Route::livewire('/barang/import',   'products.import')->name('products.import');

        Route::livewire('/jual',            'sales.pos')->name('pos');
        Route::livewire('/jual/{id}',       'sales.detail')->name('sales.detail');
        Route::get('/jual/{id}/struk', [\App\Http\Controllers\ReceiptController::class, 'show'])->name('sales.receipt');

        // Pelanggan (Pro+)
        Route::livewire('/pelanggan',       'customers.index')->name('customers');
        Route::livewire('/pelanggan/{id}',  'customers.detail')->name('customers.detail');

        // Supplier & Pembelian
        Route::livewire('/supplier',        'suppliers.index')->name('suppliers');
        Route::livewire('/pembelian',       'purchases.index')->name('purchases');
        Route::livewire('/pembelian/baru',  'purchases.create')->name('purchases.create');
        Route::livewire('/pembelian/{id}',  'purchases.show')->name('purchases.show');

        // Stok Opname
        Route::livewire('/opname',          'opname.index')->name('opname');
        Route::livewire('/opname/baru',     'opname.create')->name('opname.create');
        Route::livewire('/opname/{id}',     'opname.show')->name('opname.show');

        // Laporan
        Route::livewire('/laporan',                'reports.index')->name('reports');
        Route::livewire('/laporan/riwayat-stok',   'reports.stock-movements')->name('reports.stock');

        Route::livewire('/lainnya',         'more.index')->name('more');

        // Owner only
        Route::middleware('role:owner')->group(function () {
            Route::livewire('/lainnya/pengaturan', 'more.settings')->name('more.settings');
            Route::livewire('/lainnya/pengguna',   'more.users')->name('more.users');
            Route::livewire('/lainnya/paket',      'more.plan')->name('more.plan');
            Route::livewire('/lainnya/outlet-baru','outlets.create')->name('outlets.create');
        });
    });

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
        return redirect()->route('welcome');
    })->name('logout');
});

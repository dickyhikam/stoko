<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// Alamat dengan id bukan angka (salah ketik, tautan terpotong) = tidak ditemukan, bukan galat server.
// 18 digit: lebih panjang dari itu tidak muat di bilangan bulat PHP.
Route::pattern('id', '[0-9]{1,18}');

// Landing
Route::view('/', 'welcome')->name('welcome');

// Guest
Route::middleware('guest')->group(function () {
    Route::livewire('/masuk',                 'auth.login')->name('login');
    Route::livewire('/daftar',                'auth.register')->name('register');
    Route::livewire('/lupa-password',         'auth.forgot-password')->name('password.request');
    Route::livewire('/reset-password/{token}','auth.reset-password')->name('password.reset');
});

// Super-admin panel (tim Tosellba internal — bukan owner toko).
// Produksi: ADMIN_DOMAIN=admin.tosellba.com → panel hanya ada di subdomain itu
// (tosellba.com/admin jadi 404). Kosong (dev/test) → tetap di /admin.
// Akun admin terpisah dari user toko (guard `admin`, tabel admins). Non-admin dapat 404.
$adminRoutes = function () {
    Route::livewire('/masuk', 'admin.login')->name('login')->middleware('guest:admin');

    Route::middleware('super_admin')->group(function () {
        Route::livewire('/',              'admin.dashboard')->name('dashboard');
        Route::livewire('/tenants',       'admin.tenants')->name('tenants');
        Route::livewire('/tenants/{id}',  'admin.tenant-detail')->name('tenant.detail');
        Route::livewire('/landing',       'admin.landing')->name('landing');
        Route::livewire('/faq',           'admin.faqs')->name('faqs');
        Route::livewire('/testimoni',     'admin.testimonials')->name('testimonials');
        Route::livewire('/log',           'admin.activity')->name('activity');
        Route::livewire('/pendaftar',      'admin.owners')->name('owners');
        Route::livewire('/pendaftar/{id}', 'admin.owner-detail')->name('owner.detail');
        Route::livewire('/paket',          'admin.plans')->name('plans');
        Route::livewire('/iklan',          'admin.ads')->name('ads');
        Route::livewire('/voucher',        'admin.vouchers')->name('vouchers');
        Route::livewire('/bantuan',        'admin.support')->name('support');

        Route::post('/keluar', function () {
            \App\Models\AdminActivityLog::record('admin.logout', Auth::guard('admin')->user()->email);
            Auth::guard('admin')->logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();
            return redirect()->route('admin.login');
        })->name('logout');
    });
};

$adminGroup = Route::middleware('admin_ip')->name('admin.');
if ($adminDomain = config('app.admin_domain')) {
    $adminGroup->domain($adminDomain)->group($adminRoutes);
} else {
    $adminGroup->prefix('admin')->group($adminRoutes);
}

// Legal (PSE): syarat layanan & kebijakan privasi
Route::view('/syarat-ketentuan', 'legal.page', ['title' => 'Syarat & Ketentuan', 'since' => '1 November 2026', 'content' => 'legal.terms'])->name('legal.terms');
Route::view('/kebijakan-privasi', 'legal.page', ['title' => 'Kebijakan Privasi', 'since' => '1 November 2026', 'content' => 'legal.privacy'])->name('legal.privacy');

// Peta situs untuk mesin pencari: hanya halaman publik yang boleh diindeks (lihat layouts/base: sisanya noindex)
Route::get('/sitemap.xml', function () {
    $urls = array_map(fn (string $name) => route($name), ['welcome', 'register', 'login', 'legal.terms', 'legal.privacy']);
    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
        .implode('', array_map(fn (string $u) => '  <url><loc>'.e($u).'</loc></url>'."\n", $urls)).'</urlset>'."\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

// Testimoni dari pelanggan lewat link undangan (tanpa login, dibatasi token + throttle)
Route::livewire('/testimoni/{token}', 'testimonial-submit')->name('testimonial.submit')->middleware('throttle:20,1');

// Webhook pembayaran langganan (tanpa login & tanpa CSRF; keaslian dicek lewat signature_key)
Route::post('/billing/midtrans/notification', \App\Http\Controllers\MidtransWebhookController::class)
    ->name('billing.midtrans.notify')->middleware('throttle:120,1');
Route::post('/billing/duitku/callback', \App\Http\Controllers\DuitkuCallbackController::class)
    ->name('billing.duitku.callback')->middleware('throttle:120,1');
Route::post('/billing/qiospay/callback', \App\Http\Controllers\QiospayCallbackController::class)
    ->name('billing.qiospay.callback')->middleware('throttle:120,1');

// Pesan dari meja (scan QR, tanpa login). Token meja menentukan warungnya.
Route::livewire('/m/{token}', 'self-order.menu')->name('self-order')->middleware('throttle:60,1');

// Verifikasi email: tautan dari email boleh dibuka tanpa login (lihat EmailVerificationController)
Route::get('/verifikasi-email/{id}/{hash}', [\App\Http\Controllers\EmailVerificationController::class, 'verify'])
    ->whereNumber('id')->name('verification.verify')->middleware('throttle:6,1');

// Logged in
Route::middleware('auth')->group(function () {
    Route::livewire('/onboarding', 'onboarding.create-store')->name('onboarding.create');

    Route::post('/verifikasi-email/kirim-ulang', [\App\Http\Controllers\EmailVerificationController::class, 'send'])
        ->name('verification.send')->middleware('throttle:6,1');

    // Klik iklan di toko Paket Gratis (hitung klik lalu ke situs pengiklan)
    Route::get('/iklan/{ad}', \App\Http\Controllers\AdClickController::class)->name('ads.click')->middleware('throttle:30,1');

    // Panduan pengguna baru: tandai tur selesai / ulangi semua panduan
    Route::post('/panduan/{tour}/selesai', function (string $tour) {
        \App\Support\Guide::markSeen(auth()->user(), $tour);

        return response()->noContent();
    })->whereIn('tour', \App\Support\Guide::TOURS)->name('guide.seen')->middleware('throttle:30,1');
    Route::post('/panduan/ulang', function () {
        \App\Support\Guide::reset(auth()->user());

        // Kasir tidak punya halaman barang/menu, jadi tidak disebut untuknya
        $manage = in_array(\App\Support\TenantContext::role(), ['owner', 'admin'], true);
        $where = $manage
            ? 'Beranda, layar kasir, dan halaman '.mb_strtolower(\App\Support\BusinessType::term('product'))
            : 'Beranda dan layar kasir';

        return back()->with('toast', ['message' => 'Panduan akan muncul lagi di '.$where, 'type' => 'success']);
    })->name('guide.reset');
    // Halaman Panduan: putar ulang satu tur lalu buka halamannya
    Route::post('/panduan/{tour}/putar', function (string $tour) {
        $route = \App\Support\GuideTopics::tourRoute($tour, \App\Support\TenantContext::current());
        abort_unless($route, 404);
        \App\Support\Guide::replay(auth()->user(), $tour);

        return redirect()->route($route);
    })->whereIn('tour', \App\Support\Guide::TOURS)->name('guide.replay')->middleware(['tenant', 'throttle:30,1']);

    // Peta alamat (OpenStreetMap): hanya untuk pengguna login, dibatasi per menit
    Route::middleware('throttle:30,1')->group(function () {
        Route::get('/alamat/cari',  [\App\Http\Controllers\GeocodeController::class, 'search'])->name('geo.search');
        Route::get('/alamat/titik', [\App\Http\Controllers\GeocodeController::class, 'reverse'])->name('geo.reverse');
    });

    // Halaman billing tetap boleh diakses meski paket habis (perlu user upgrade)
    Route::middleware('tenant')->group(function () {
        Route::livewire('/paket-habis',           'billing.expired')->name('billing.expired');
        // Laporkan masalah: semua peran, juga saat paket habis
        Route::livewire('/bantuan',               'support.index')->name('support');
        // Akun sendiri (nama, email, kata sandi): semua peran
        Route::livewire('/akun',                  'account.index')->name('account');

        // Bayar & riwayat pembayaran: owner saja (admin toko & kasir cukup lihat paket-habis)
        Route::middleware('role:owner')->group(function () {
            Route::livewire('/billing/checkout',      'billing.checkout')->name('billing.checkout');
            Route::livewire('/billing/selesai',       'billing.finish')->name('billing.finish');
            Route::livewire('/lainnya/riwayat-bayar', 'billing.history')->name('billing.history');
            // Data penjualan tidak ikut terkunci saat paket habis
            Route::get('/paket-habis/unduh', [\App\Http\Controllers\ReportExportController::class, 'archive'])->name('billing.export');
        });
    });

    // App utama — paket harus aktif
    Route::middleware(['tenant', 'subscription'])->group(function () {
        Route::livewire('/beranda',         'dashboard.index')->name('dashboard');

        Route::livewire('/jual',            'sales.pos')->name('pos');
        Route::livewire('/kasir',           'fnb.cashier')->name('fnb.cashier')->middleware('module:fnb_cashier');
        // Simpan transaksi dari HP: kasir warung (selalu), dan kasir darurat toko saat offline
        Route::post('/kasir/sync', \App\Http\Controllers\CashierSyncController::class)
            ->name('cashier.sync')->middleware('throttle:60,1');
        // Salinan katalog untuk kasir darurat toko (disimpan service worker, dipakai saat offline)
        Route::get('/jual/katalog', \App\Http\Controllers\PosCatalogController::class)->name('pos.catalog');
        Route::livewire('/jual/{id}',       'sales.detail')->name('sales.detail');
        Route::get('/jual/{id}/struk', [\App\Http\Controllers\ReceiptController::class, 'show'])->name('sales.receipt');
        Route::get('/jual/{id}/struk.png', [\App\Http\Controllers\ReceiptController::class, 'image'])->name('sales.receipt.image');
        Route::get('/jual/{id}/invoice', [\App\Http\Controllers\ReceiptController::class, 'invoice'])->name('sales.invoice');

        // Warung: meja & tagihan terbuka, papan pesanan dapur (semua peran)
        Route::livewire('/meja',            'fnb.tables')->name('fnb.tables')->middleware('module:tables');
        Route::livewire('/reservasi',       'fnb.reservations')->name('fnb.reservations')->middleware(['module:tables', 'feature:reservations']);
        Route::livewire('/pesanan',         'fnb.orders')->name('fnb.orders')->middleware('module:order_board');
        // Pesanan baru dari meja: ditanyakan halaman warung yang sedang terbuka (resources/js/order-alert.js)
        Route::get('/pesanan/baru', fn (\Illuminate\Http\Request $request) => response()->json(
            ['tenant' => \App\Support\TenantContext::id()] + \App\Support\SelfOrder::pulse($request->integer('sejak'))
        )->header('Cache-Control', 'no-store'))->name('fnb.orders.pulse')->middleware('module:order_board');

        // Shift kasir (semua peran; owner/admin melihat semua shift)
        Route::livewire('/shift',           'shifts.index')->name('shifts');

        // Mode kasir untuk owner/admin yang sedang jaga toko (akun kasir selalu di mode ini)
        Route::post('/mode-kasir', function () {
            abort_unless(\App\Support\CashierMode::canToggle(), 403);
            $on = ! \App\Support\CashierMode::active();
            \App\Support\CashierMode::set($on);

            return redirect()->route($on ? \App\Support\CashierMode::sellRoute() : 'dashboard');
        })->name('cashier-mode');

        // Admin toko + owner: kelola operasional selain transaksi kasir
        Route::middleware('role:owner,admin')->group(function () {
            Route::livewire('/barang',          'products.index')->name('products');
            Route::livewire('/barang/kategori', 'products.categories')->name('products.categories');
            Route::livewire('/barang/import',   'products.import')->name('products.import');
            Route::livewire('/barang/baru',     'products.form')->name('products.create');
            Route::livewire('/barang/{id}/ubah', 'products.form')->name('products.edit');

            // Pelanggan (Pro+)
            Route::livewire('/pelanggan',       'customers.index')->name('customers');
            Route::livewire('/pelanggan/{id}',  'customers.detail')->name('customers.detail');

            // Kategori & pilihan menu (F&B)
            Route::livewire('/menu/pilihan',    'fnb.menu-options')->name('menu.options')->middleware('module:menu_options');

            // Bahan baku & resep/HPP (F&B)
            Route::livewire('/bahan',           'fnb.ingredients')->name('fnb.ingredients')->middleware('module:recipes');
            // Belanja bahan (pasar/supplier) → stok & HPP menu otomatis: fitur berbayar
            Route::middleware(['module:recipes', 'feature:ingredient_purchases'])->group(function () {
                Route::livewire('/bahan/belanja',             'fnb.purchases')->name('fnb.purchases');
                Route::livewire('/bahan/belanja/baru',        'fnb.purchase-create')->name('fnb.purchases.create');
                Route::livewire('/bahan/belanja/{id}/terima', 'fnb.purchase-receive')->name('fnb.purchases.receive');
                Route::livewire('/bahan/gudang',              'fnb.storeroom')->name('fnb.storeroom');
                Route::livewire('/bahan/hitung-sisa',         'fnb.counts')->name('fnb.counts');
                Route::livewire('/bahan/hitung-sisa/baru',    'fnb.count-create')->name('fnb.counts.create');
            });

            // Harga ojol (F&B)
            Route::livewire('/menu/ojol',       'fnb.channel-prices')->name('menu.channels')->middleware('module:channel_prices');

            // Atur meja + cetak QR (F&B)
            Route::middleware('module:tables')->group(function () {
                Route::livewire('/meja/atur',   'fnb.tables-manage')->name('fnb.tables.manage');
                Route::get('/meja/qr', [\App\Http\Controllers\TableQrController::class, 'show'])->name('fnb.tables.qr')->middleware('feature:self_order');
            });

            // Supplier & Pembelian (retail saja — lihat config/business_types.php)
            Route::livewire('/supplier',        'suppliers.index')->name('suppliers')->middleware(['module:suppliers', 'feature:stock_tools']);
            Route::middleware(['module:purchases', 'feature:stock_tools'])->group(function () {
                Route::livewire('/pembelian',       'purchases.index')->name('purchases');
                Route::livewire('/pembelian/baru',  'purchases.create')->name('purchases.create');
                Route::livewire('/pembelian/{id}',  'purchases.show')->name('purchases.show');
                Route::livewire('/pembelian/{id}/ubah', 'purchases.create')->name('purchases.edit');
            });

            // Stok Opname
            Route::middleware(['module:opname', 'feature:stock_tools'])->group(function () {
                Route::livewire('/opname',          'opname.index')->name('opname');
                Route::livewire('/opname/baru',     'opname.create')->name('opname.create');
                Route::livewire('/opname/{id}',     'opname.show')->name('opname.show');
                Route::livewire('/opname/{id}/ubah', 'opname.create')->name('opname.edit');
            });

            // Laporan
            Route::livewire('/laporan',                'reports.index')->name('reports');
            Route::get('/laporan/unduh', [\App\Http\Controllers\ReportExportController::class, 'excel'])->name('reports.excel');
            Route::get('/laporan/cetak', [\App\Http\Controllers\ReportExportController::class, 'print'])->name('reports.print');

            // Metode bayar kasir (QRIS, transfer, kartu): owner & admin toko
            Route::livewire('/lainnya/pembayaran',     'more.payments')->name('more.payments');
            Route::livewire('/laporan/riwayat-stok',   'reports.stock-movements')->name('reports.stock')->middleware('module:stock_movements');
            // Siapa mengubah harga, stok, atau membatalkan transaksi (semua paket & jenis usaha)
            Route::livewire('/laporan/catatan',        'reports.activity')->name('reports.activity');
        });

        Route::livewire('/lainnya',         'more.index')->name('more');
        Route::livewire('/lainnya/yang-baru', 'more.whats-new')->name('whats-new');
        Route::livewire('/lainnya/panduan',   'more.guide')->name('guide');
        Route::livewire('/lainnya/panduan/{topic}', 'more.guide-topic')->name('guide.topic')->where('topic', '[a-z]+');

        // Owner only
        Route::middleware('role:owner')->group(function () {
            Route::livewire('/lainnya/pengaturan', 'more.settings')->name('more.settings');
            Route::livewire('/lainnya/struk',      'more.receipt')->name('more.receipt');
            Route::livewire('/lainnya/pengguna',   'more.users')->name('more.users');
            Route::livewire('/lainnya/paket',      'more.plan')->name('more.plan');
            Route::livewire('/lainnya/outlet-baru','outlets.create')->name('outlets.create');
            Route::livewire('/lainnya/usaha-baru', 'outlets.business')->name('businesses.create');
            Route::livewire('/laporan/cabang',     'reports.branches')->name('reports.branches');
            // Memuat gaji & modal usaha, jadi admin toko pun tidak bisa membukanya
            Route::livewire('/laporan/analisa',    'reports.analysis')->name('reports.analysis')->middleware('feature:business_analysis');
        });
    });

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
        return redirect()->route('welcome');
    })->name('logout');
});

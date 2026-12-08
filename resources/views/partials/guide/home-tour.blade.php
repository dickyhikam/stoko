{{-- Tur sambutan di Beranda (tur 'home'): mengenalkan menu utama ke pengguna baru, sekali per pengguna.
     Sasaran: menu bawah (HP, partials/bottom-nav) atau sidebar (desktop, partials/app/sidebar). --}}
@php
    $tenant = \App\Support\TenantContext::current();
    $role = \App\Support\TenantContext::role();
    $manage = in_array($role, ['owner', 'admin'], true);
    $product = mb_strtolower(\App\Support\BusinessType::term('product', $tenant));
    $store = mb_strtolower(\App\Support\BusinessType::term('store', $tenant));
    $fnb = \App\Support\BusinessType::allows('fnb_cashier', $tenant);
    $firstName = \Illuminate\Support\Str::before(trim(auth()->user()->name), ' ');

    // Daftar "Mulai di sini" hanya disorot kalau memang tampil (pemilik usaha baru, belum selesai)
    $checklist = \App\Support\Guide::showChecklist(auth()->user(), $tenant, $role)
        && collect(\App\Support\Guide::steps($tenant))->contains('done', false);

    $steps = array_values(array_filter([
        ['target' => null, 'title' => 'Selamat datang di Tosellba, '.$firstName.'!',
            'body' => 'Tur singkat mengenal menu utama, kurang dari semenit. Bisa dilewati kapan saja.'],
        $checklist ? ['target' => 'home-checklist', 'title' => 'Mulai dari sini',
            'body' => 'Ikuti langkah-langkah ini untuk menyiapkan '.$store.' Anda. Langkah tercentang sendiri begitu selesai.'] : null,
        ['target' => 'home-today', 'title' => 'Ringkasan hari ini',
            'body' => 'Penjualan hari ini dan grafik 7 hari terakhir langsung terlihat setiap membuka aplikasi.'],
        ['target' => 'nav-sell', 'title' => 'Mulai jualan',
            'body' => ($fnb ? 'Menu Kasir' : 'Tombol Jual').' membuka layar kasir untuk mencatat transaksi. Tur layar kasir muncul saat pertama dibuka.'],
        $manage ? ['target' => 'nav-products', 'title' => 'Kelola '.$product,
            'body' => 'Tambah '.$product.', ubah harga, dan pantau stok yang menipis.'] : null,
        $manage ? ['target' => 'nav-reports', 'title' => 'Laporan',
            'body' => 'Penjualan dan laba per hari, minggu, atau bulan. Bisa diunduh ke Excel atau dicetak PDF.'] : null,
        ['target' => 'nav-guide', 'title' => 'Butuh bantuan?',
            'body' => 'Buka Panduan (di HP lewat menu Lainnya) untuk cara pakai tiap fitur. Tur ini juga bisa diputar ulang dari sana.'],
    ]));
@endphp
<x-guide.tour id="home" :steps="$steps" />

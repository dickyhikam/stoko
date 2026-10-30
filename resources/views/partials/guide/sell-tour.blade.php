{{-- Tur layar kasir (toko & warung). Dipakai sales.pos dan fnb.cashier; $tourId = pos | fnb_cashier. --}}
@php
    $fnb = $tourId === 'fnb_cashier';
    $product = mb_strtolower(\App\Support\BusinessType::term('product'));
    $steps = [
        ['target' => null, 'title' => 'Selamat datang di layar kasir', 'body' => 'Tur singkat, kurang dari semenit, supaya Anda langsung bisa jualan. Bisa dilewati kapan saja.'],
        ['target' => 'sell-search', 'title' => 'Cari '.$product, 'body' => $fnb
            ? 'Ketik nama menu untuk menemukannya dengan cepat.'
            : 'Ketik nama barang atau scan barcode. Scanner USB/Bluetooth langsung terbaca, tombol kamera untuk scan pakai HP.'],
        ['target' => 'sell-items', 'title' => 'Ketuk untuk menambah', 'body' => 'Ketuk '.$product.' untuk memasukkan ke pesanan, ketuk lagi untuk menambah jumlah.'
            .($fnb ? ' Menu yang punya pilihan (level, topping) akan menanyakan pilihannya dulu.' : '')],
        ['target' => 'sell-cart', 'title' => 'Pesanan & pembayaran', 'body' => $fnb
            ? 'Pilih makan di sini atau bawa pulang, lalu bayar: uang pas, QRIS, atau tunai. "Simpan, bayar nanti" untuk tagihan meja. Di HP, pesanan muncul di bar bawah.'
            : 'Cek pesanan, pilih pelanggan bila perlu, lalu pilih cara bayar dan proses. Di HP, pesanan dibuka dari tombol Bayar di bawah layar.'],
        ['target' => 'sell-shift', 'title' => 'Shift kasir', 'body' => 'Buka shift dengan uang awal di laci. Saat tutup shift, Tosellba menghitung uang yang seharusnya ada di laci.'],
    ];
    if (\App\Support\CashierMode::canToggle() && ! \App\Support\CashierMode::active()) {
        $steps[] = ['target' => 'cashier-mode', 'title' => 'Mode kasir', 'body' => 'Saat jaga toko, nyalakan mode kasir: menu lain disembunyikan supaya fokus melayani pembeli.'];
    }
@endphp
<x-guide.tour :id="$tourId" :steps="$steps" />

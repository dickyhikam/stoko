<?php

return [
    /*
    |---------------------------------------------------------------------------
    | Default trial duration
    |---------------------------------------------------------------------------
    */
    'trial_days' => 30,

    /*
    |---------------------------------------------------------------------------
    | Daftar fitur yang dapat di-gate per paket
    |---------------------------------------------------------------------------
    | Keys digunakan di PlanLimits::can($tenant, 'feature_key')
    */
    'features' => [
        'discount'       => 'Diskon transaksi',
        'print_receipt'  => 'Cetak struk & invoice',
        'customer_debt'  => 'Hutang pelanggan',
        'multi_outlet'   => 'Multi outlet',
        'stock_tools'    => 'Supplier, pembelian & opname',
        'visual_scan'    => 'Kenali barang dari kamera',
        'no_ads'         => 'Tanpa iklan',
        'clean_receipt'  => 'Struk tanpa merek Tosellba',
        'custom_receipt' => 'Atur isi struk (logo, kertas, QR)',
        'ingredient_purchases' => 'Kontrol bahan warung: belanja, pesanan supplier, gudang & hitung sisa',
        'reservations'   => 'Reservasi meja (warung)',
        'self_order'     => 'Pesan dari meja (QR)',
        'business_analysis' => 'Analisa usaha: laba bersih, balik modal & saran',
    ],

    /*
    |---------------------------------------------------------------------------
    | Plan definitions
    |---------------------------------------------------------------------------
    | limits.* nilai null = unlimited
    | features.* nilai true = paket ini boleh pakai fitur tsb
    */
    'plans' => [
        'trial' => [
            'name'        => 'Coba Gratis',
            'price'       => 0,
            'price_label' => 'Rp 0',
            'period'      => 'trial',
            'desc'        => 'Masa coba gratis, semua fitur penting terbuka.',
            'limits' => [
                'kasir'        => 2,
                'admin'        => 1,
                'products'     => null,   // tanpa batas: trial tidak boleh lebih sempit dari Paket Gratis (150)
                'history_days' => null,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => true,
                'multi_outlet'  => false,
                'stock_tools'   => true,
                'visual_scan'   => true,
                'no_ads'        => true,
                'clean_receipt' => true,
                'custom_receipt' => true,
                'ingredient_purchases' => true,
                'reservations' => true,
                'self_order'    => true,
                'business_analysis' => true,
            ],
        ],

        // Trial yang habis turun ke sini (bukan dikunci), hanya untuk usaha pertama owner.
        // Kasir tetap jalan; yang dibatasi hal yang tumbuh saat usaha makin ramai.
        'gratis' => [
            'name'        => 'Gratis',
            'price'       => 0,
            'price_label' => 'Rp 0',
            'period'      => 'selamanya',
            'desc'        => 'Kasir dasar untuk 1 pengguna, dengan iklan.',
            'limits' => [
                'kasir'        => 0,
                'admin'        => 0,
                'products'     => 150,
                'history_days' => 30,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => false,
                'multi_outlet'  => false,
                'stock_tools'   => false,
                'visual_scan'   => false,
                'no_ads'        => false,
                'clean_receipt' => false,
                'custom_receipt' => false,
                'ingredient_purchases' => false,
                'reservations' => false,
                'self_order'    => false,
                'business_analysis' => false,
            ],
        ],

        // Satu paket berbayar (2026-10-28): semua fitur, tanpa batas.
        // Multi outlet tetap dihitung per outlet (1 outlet = 1 langganan).
        'lengkap' => [
            'name'        => 'Lengkap',
            'price'       => 50000,            // harga normal
            'price_label' => 'Rp 50.000/bln',
            'period'      => 'bulanan',
            'desc'        => 'Semua fitur, tanpa batas barang, menu, dan kasir.',
            // Harga perkenalan: berlaku untuk pembayaran s.d. tanggal ini. Toko yang sudah
            // membayar dengan harga promo tetap dapat harga promo saat perpanjang.
            'promo' => [
                'price' => 35000,
                'until' => env('PLAN_PROMO_UNTIL', '2027-02-28'),
                'label' => 'Harga perkenalan',
            ],
            'limits' => [
                'kasir'        => null,
                'admin'        => null,
                'products'     => null,
                'history_days' => null,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => true,
                'multi_outlet'  => true,
                'stock_tools'   => true,
                'visual_scan'   => true,
                'no_ads'        => true,
                'clean_receipt' => true,
                'custom_receipt' => true,
                'ingredient_purchases' => true,
                'reservations' => true,
                'self_order'    => true,
                'business_analysis' => true,
            ],
        ],
    ],
];

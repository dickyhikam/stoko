<?php

return [
    /*
    |---------------------------------------------------------------------------
    | Jenis usaha
    |---------------------------------------------------------------------------
    | Dipilih saat onboarding dan disimpan di `tenants.business_type`.
    | Menentukan istilah yang tampil dan modul yang tersedia.
    |
    | terms.*   istilah per jenis usaha (dipakai lewat BusinessType::term())
    | modules.* false = menu & route modul ini disembunyikan / ditolak
    */
    'default' => 'retail',

    'types' => [
        'retail' => [
            'label' => 'Toko / Kelontong',
            'desc'  => 'Jual barang jadi: sembako, minuman, kebutuhan rumah.',
            'terms' => [
                'product'  => 'Barang',
                'store'    => 'Toko',
            ],
            'modules' => [
                'suppliers'       => true,
                'purchases'       => true,
                'opname'          => true,
                'stock_movements' => true,
                'menu_options'    => false, // kategori prasmanan + grup modifier
                'fnb_cashier'     => false, // kasir F&B (/kasir)
                'tables'          => false, // meja + pesan dari meja (QR)
                'order_board'     => false, // papan pesanan dapur
                'channel_prices'  => false, // harga ojol (GoFood/GrabFood/ShopeeFood)
                'recipes'         => false, // bahan baku + resep/HPP
            ],
        ],

        'fnb' => [
            'label' => 'Warung Makan & Minuman',
            'desc'  => 'Jual menu racikan: seblak, mie ayam, bakso, es teh, kopi.',
            'terms' => [
                'product'  => 'Menu',
                'store'    => 'Warung',
            ],
            // Supplier dipakai untuk pesanan bahan; pembelian/opname barang tetap khusus toko
            'modules' => [
                'suppliers'       => true,
                'purchases'       => false,
                'opname'          => false,
                'stock_movements' => false,
                'menu_options'    => true,
                'fnb_cashier'     => true,
                'tables'          => true,
                'order_board'     => true,
                'channel_prices'  => true,
                'recipes'         => true,
            ],
        ],
    ],
];

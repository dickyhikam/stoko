<?php

return [
    /*
    |---------------------------------------------------------------------------
    | Default trial duration
    |---------------------------------------------------------------------------
    */
    'trial_days' => 14,

    /*
    |---------------------------------------------------------------------------
    | Daftar fitur yang dapat di-gate per paket
    |---------------------------------------------------------------------------
    | Keys digunakan di PlanLimits::can($tenant, 'feature_key')
    */
    'features' => [
        'discount'       => 'Diskon transaksi',
        'print_receipt'  => 'Cetak struk',
        'customer_debt'  => 'Hutang pelanggan',
        'multi_outlet'   => 'Multi outlet',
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
            'desc'        => '14 hari, semua fitur penting.',
            'limits' => [
                'kasir'    => 2,
                'admin'    => 1,
                'products' => 100,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => true,
                'multi_outlet'  => false,
            ],
        ],

        'basic' => [
            'name'        => 'Basic',
            'price'       => 25000,
            'price_label' => 'Rp 25.000/bln',
            'period'      => 'bulanan',
            'desc'        => 'Cocok untuk toko kecil.',
            'limits' => [
                'kasir'    => 2,
                'admin'    => 1,
                'products' => 500,
            ],
            'features' => [
                'discount'      => false,
                'print_receipt' => true,
                'customer_debt' => false,
                'multi_outlet'  => false,
            ],
        ],

        'pro' => [
            'name'        => 'Pro',
            'price'       => 49000,
            'price_label' => 'Rp 49.000/bln',
            'period'      => 'bulanan',
            'desc'        => 'Untuk toko yang lebih ramai.',
            'limits' => [
                'kasir'    => 5,
                'admin'    => 3,
                'products' => 2000,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => true,
                'multi_outlet'  => false,
            ],
        ],

        'premium' => [
            'name'        => 'Premium',
            'price'       => 99000,
            'price_label' => 'Rp 99.000/bln',
            'period'      => 'bulanan',
            'desc'        => 'Banyak kasir, multi outlet, fitur penuh.',
            'limits' => [
                'kasir'    => null,
                'admin'    => null,
                'products' => null,
            ],
            'features' => [
                'discount'      => true,
                'print_receipt' => true,
                'customer_debt' => true,
                'multi_outlet'  => true,
            ],
        ],
    ],
];

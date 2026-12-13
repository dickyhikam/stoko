<?php

/*
|--------------------------------------------------------------------------
| Bahan umum & contoh resep warung
|--------------------------------------------------------------------------
| Titik awal untuk Bahan & Resep (App\Support\KitchenLibrary). Semua angka PERKIRAAN rumahan:
| isi takaran tergantung sendok/gelas/centong yang dipakai, harga tergantung daerah. Di layar selalu
| disebut perkiraan dan bisa diubah sebelum disimpan.
*/

return [
    // Takaran yang ditawarkan kalau bahannya tidak dikenal: satuan => [nama => isi]
    'measures' => [
        'gram' => ['sdt' => 5, 'sdm' => 14, 'genggam' => 40, 'centong' => 100, 'gelas' => 200, 'porsi' => 100],
        'ml'   => ['sdt' => 5, 'sdm' => 15, 'centong' => 60, 'gelas' => 200, 'porsi' => 100],
        'pcs'  => ['porsi' => 1],
    ],

    // nama => [satuan, isi kemasan, harga kemasan (perkiraan), stok minimal, takaran, nama lain]
    'ingredients' => [
        // --- Pokok ---
        'Beras'            => ['gram', 5000, 75000, 3000, ['porsi' => 100, 'centong nasi' => 50, 'gelas' => 200], ['beras putih']],
        'Mie basah'        => ['gram', 1000, 12000, 1000, ['porsi' => 120, 'genggam' => 60], ['mie kuning', 'mi basah', 'mie telur']],
        'Mie instan'       => ['pcs', 40, 120000, 20, ['bungkus' => 1], ['indomie', 'mi instan']],
        'Makaroni'         => ['gram', 1000, 22000, 300, ['genggam' => 30, 'sdm' => 10], ['makaroni kering']],
        'Roti tawar'       => ['pcs', 12, 16000, 12, ['lembar' => 1, 'tangkup' => 2], ['roti']],
        'Kentang'          => ['gram', 2500, 70000, 2500, ['porsi' => 150, 'genggam' => 75], ['kentang goreng beku', 'kentang beku', 'french fries']],
        'Tepung terigu'    => ['gram', 1000, 13000, 1000, ['sdm' => 10, 'gelas' => 120], ['terigu']],
        'Tepung bumbu'     => ['gram', 1000, 20000, 500, ['sdm' => 10, 'porsi' => 40], ['tepung ayam', 'tepung krispi']],
        'Kerupuk mentah'   => ['gram', 1000, 25000, 500, ['genggam' => 30, 'porsi' => 60], ['kerupuk seblak', 'kerupuk']],

        // --- Lauk ---
        'Daging ayam'      => ['gram', 1000, 38000, 2000, ['potong' => 150, 'sdm' => 15, 'porsi' => 60], ['ayam', 'ayam potong', 'ayam fillet']],
        'Ceker'            => ['gram', 1000, 25000, 500, ['buah' => 40], ['ceker ayam']],
        'Telur ayam'       => ['pcs', 30, 54000, 30, ['butir' => 1], ['telur']],
        'Telur puyuh'      => ['pcs', 50, 25000, 30, ['butir' => 1], []],
        'Bakso sapi'       => ['pcs', 50, 45000, 40, ['butir' => 1], ['bakso', 'bakso urat']],
        'Bakso ikan'       => ['pcs', 50, 30000, 30, ['butir' => 1], []],
        'Sosis'            => ['pcs', 50, 40000, 30, ['buah' => 1], []],
        'Tempe'            => ['pcs', 20, 11000, 20, ['lembar' => 1], ['tempe mendoan']],
        'Pisang'           => ['pcs', 15, 20000, 15, ['buah' => 1], ['pisang kepok']],

        // --- Sayur & bumbu ---
        'Sawi hijau'       => ['gram', 1000, 10000, 500, ['genggam' => 30, 'ikat' => 250], ['sawi', 'sayur sawi', 'caisim']],
        'Cabai rawit'      => ['gram', 1000, 60000, 300, ['buah' => 2, 'sdm' => 10], ['cabai', 'cabe', 'cabe rawit']],
        'Bawang putih'     => ['gram', 1000, 40000, 300, ['siung' => 5, 'sdm' => 10], []],
        'Bawang merah'     => ['gram', 1000, 38000, 300, ['siung' => 7, 'sdm' => 10], []],
        'Garam'            => ['gram', 250, 4000, 250, ['sdt' => 6, 'sdm' => 18, 'sejumput' => 1], []],
        'Kecap manis'      => ['ml', 520, 24000, 300, ['sdm' => 15, 'sdt' => 5], ['kecap']],
        'Minyak goreng'    => ['ml', 2000, 37000, 1000, ['sdm' => 15, 'centong' => 60], ['minyak']],
        'Bumbu kuah'       => ['gram', 1000, 30000, 500, ['sdm' => 15, 'centong' => 50], ['bumbu', 'bumbu halus', 'bumbu bakso']],
        'Saus sambal'      => ['ml', 1000, 22000, 300, ['sdm' => 15, 'sachet' => 9], ['sambal', 'saos']],

        // --- Minuman ---
        'Es batu'          => ['gram', 10000, 15000, 5000, ['gelas' => 150, 'sendok es' => 75, 'cup' => 180], ['es', 'es kristal', 'es batu kristal']],
        'Air galon'        => ['ml', 19000, 7000, 19000, ['gelas' => 200, 'cup' => 150], ['air', 'air minum', 'air galon isi ulang']],
        'Gula pasir'       => ['gram', 1000, 17500, 1000, ['sdm' => 13, 'sdt' => 4, 'gelas' => 200], ['gula', 'gula putih']],
        'Gula aren cair'   => ['ml', 1000, 35000, 500, ['sdm' => 15, 'pump' => 10], ['gula aren', 'gula merah cair', 'gula merah']],
        'Teh celup'        => ['pcs', 100, 25000, 50, ['kantong' => 1], ['teh', 'teh celup sariwangi']],
        'Kopi bubuk'       => ['gram', 500, 45000, 150, ['sdm' => 7, 'sdt' => 2.5], ['kopi', 'kopi hitam', 'bubuk kopi']],
        'Biji kopi'        => ['gram', 1000, 150000, 500, ['shot' => 9, 'double shot' => 18], ['biji kopi espresso', 'kopi espresso', 'house blend']],
        'Susu UHT'         => ['ml', 1000, 19000, 3000, ['gelas' => 150, 'sdm' => 15], ['susu', 'susu full cream', 'susu cair', 'fresh milk']],
        'Susu kental manis' => ['gram', 490, 14000, 490, ['sdm' => 20, 'sachet' => 37], ['skm', 'kental manis', 'susu kental']],
        'Bubuk coklat'     => ['gram', 1000, 85000, 300, ['sdm' => 12, 'sendok takar' => 25], ['coklat bubuk', 'cokelat bubuk']],
        'Bubuk matcha'     => ['gram', 1000, 130000, 300, ['sdm' => 10, 'sendok takar' => 25], ['matcha', 'matcha bubuk']],
        'Jeruk peras'      => ['pcs', 20, 20000, 15, ['buah' => 1], ['jeruk']],
        'Lemon'            => ['pcs', 10, 25000, 5, ['buah' => 1, 'iris' => 0.17], ['jeruk lemon']],
        'Alpukat'          => ['gram', 1000, 30000, 1000, ['buah' => 250], []],
        'Mangga'           => ['gram', 1000, 20000, 1000, ['buah' => 300], []],

        // --- Pelengkap ---
        'Keju parut'       => ['gram', 170, 23000, 170, ['sdm' => 7, 'genggam' => 20], ['keju', 'keju cheddar']],
        'Meses coklat'     => ['gram', 1000, 45000, 200, ['sdm' => 12], ['meses', 'selai coklat']],
        'Mentega'          => ['gram', 200, 10000, 200, ['sdm' => 14, 'sdt' => 5], ['margarin', 'blueband']],
    ],

    // Kemasan, susunannya sama (selalu pcs)
    'packaging' => [
        'Cup plastik'      => ['pcs', 50, 15000, 50, [], ['gelas plastik', 'cup', 'cup 16 oz', 'cup gelas plastik']],
        'Cup kertas'       => ['pcs', 50, 25000, 50, [], ['paper cup', 'gelas kertas', 'cup panas']],
        'Tutup cup'        => ['pcs', 50, 6000, 50, [], ['tutup gelas', 'lid cup']],
        'Sedotan'          => ['pcs', 200, 8000, 100, [], ['sedotan plastik', 'straw']],
        'Mangkuk plastik'  => ['pcs', 25, 22000, 25, [], ['bowl plastik', 'mangkok plastik', 'paper bowl', 'mangkuk']],
        'Box makan'        => ['pcs', 50, 45000, 50, [], ['box nasi', 'kotak nasi', 'lunch box', 'kotak makan', 'styrofoam', 'mika']],
        'Kertas nasi'      => ['pcs', 250, 25000, 100, [], ['kertas bungkus', 'kertas minyak', 'bungkus nasi']],
        'Kantong kertas'   => ['pcs', 100, 15000, 50, [], ['paper bag', 'kertas gorengan', 'bungkus gorengan']],
        'Sendok plastik'   => ['pcs', 100, 10000, 50, [], ['sendok garpu plastik', 'sendok bebek', 'sendok sekali pakai']],
        'Plastik sambal'   => ['pcs', 100, 5000, 50, [], ['plastik klip', 'plastik kecil', 'cup sambal', 'plastik kuah']],
        'Tisu'             => ['pcs', 250, 10000, 100, [], ['tissue', 'tisu makan']],
        'Kantong kresek'   => ['pcs', 50, 8000, 50, [], ['kresek', 'kantong plastik', 'plastik kresek', 'tas plastik']],
    ],

    // Kemasan tiap jenis menu, hanya dipakai saat dibungkus: kelompok => [kemasan => jumlah]
    'takeaway' => [
        'minuman'  => ['Cup plastik' => 1, 'Sedotan' => 1],
        'panas'    => ['Cup kertas' => 1],
        'kuah'     => ['Mangkuk plastik' => 1, 'Sendok plastik' => 1],
        'nasi'     => ['Kertas nasi' => 1, 'Sendok plastik' => 1, 'Plastik sambal' => 1],
        'gorengan' => ['Kantong kertas' => 1],
    ],

    // Tiap 1 pesanan bungkus, berapa pun isinya
    'per_order' => ['Kantong kresek' => 1],

    /*
     * Contoh resep untuk 1 porsi: pola nama menu (tanpa huruf besar & isi kurung) => [bahan => [jumlah, takaran], 'bungkus' => kelompok kemasan].
     * Pola pertama yang cocok yang dipakai, jadi nama yang lebih khusus ditulis lebih dulu.
     */
    'recipes' => [
        // Minuman
        '/^(es )?kopi susu|^es kopi/'       => ['Biji kopi' => [1, 'double shot'], 'Susu UHT' => [0.75, 'gelas'], 'Gula aren cair' => [1.5, 'sdm'], 'Es batu' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/americano|long black/'            => ['Biji kopi' => [1, 'double shot'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/matcha|green tea/'                => ['Bubuk matcha' => [1, 'sendok takar'], 'Susu UHT' => [1, 'gelas'], 'Gula pasir' => [1, 'sdm'], 'Es batu' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/latte|cappuccino|capucino|kapucino/' => ['Biji kopi' => [1, 'double shot'], 'Susu UHT' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/kopi (hitam|tubruk)|^kopi$/'      => ['Kopi bubuk' => [2, 'sdm'], 'Gula pasir' => [1, 'sdm'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'panas'],
        '/^(es |hot |susu )?(coklat|cokelat)( panas| dingin| susu)?$/' => ['Bubuk coklat' => [1, 'sendok takar'], 'Susu UHT' => [1, 'gelas'], 'Es batu' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/lemon tea|teh lemon/'             => ['Teh celup' => [1, 'kantong'], 'Lemon' => [2, 'iris'], 'Gula pasir' => [2, 'sdm'], 'Es batu' => [1, 'gelas'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/teh tarik/'                       => ['Teh celup' => [2, 'kantong'], 'Susu kental manis' => [2, 'sdm'], 'Gula pasir' => [1, 'sdt'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/^es teh|^teh es/'                 => ['Teh celup' => [1, 'kantong'], 'Gula pasir' => [2, 'sdm'], 'Es batu' => [1, 'gelas'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/^teh( manis| hangat| panas| tawar)?/' => ['Teh celup' => [1, 'kantong'], 'Gula pasir' => [2, 'sdm'], 'Air galon' => [1, 'gelas'], 'bungkus' => 'panas'],
        '/^(es )?jeruk/'                    => ['Jeruk peras' => [2, 'buah'], 'Gula pasir' => [1.5, 'sdm'], 'Es batu' => [1, 'gelas'], 'Air galon' => [0.5, 'gelas'], 'bungkus' => 'minuman'],
        '/(jus|juice) alpukat/'             => ['Alpukat' => [1, 'buah'], 'Susu kental manis' => [2, 'sdm'], 'Gula pasir' => [1, 'sdm'], 'Es batu' => [1, 'gelas'], 'bungkus' => 'minuman'],
        '/(jus|juice) mangga/'              => ['Mangga' => [0.5, 'buah'], 'Gula pasir' => [1.5, 'sdm'], 'Es batu' => [1, 'gelas'], 'bungkus' => 'minuman'],

        // Makanan
        '/mie ayam bakso/'                  => ['Mie basah' => [1, 'porsi'], 'Daging ayam' => [3, 'sdm'], 'Bakso sapi' => [3, 'butir'], 'Sawi hijau' => [1, 'genggam'], 'Bumbu kuah' => [2, 'sdm'], 'bungkus' => 'kuah'],
        '/mie ayam/'                        => ['Mie basah' => [1, 'porsi'], 'Daging ayam' => [4, 'sdm'], 'Sawi hijau' => [1, 'genggam'], 'Bumbu kuah' => [2, 'sdm'], 'bungkus' => 'kuah'],
        '/bakso ikan/'                      => ['Bakso ikan' => [2, 'butir']],
        '/bakso/'                           => ['Bakso sapi' => [6, 'butir'], 'Mie basah' => [1, 'genggam'], 'Sawi hijau' => [0.5, 'genggam'], 'Bumbu kuah' => [2, 'sdm'], 'bungkus' => 'kuah'],
        '/racikan seblak/'                  => ['Cabai rawit' => [5, 'buah'], 'Bumbu kuah' => [1.5, 'sdm']],
        '/seblak/'                          => ['Kerupuk mentah' => [1, 'porsi'], 'Telur ayam' => [1, 'butir'], 'Cabai rawit' => [7, 'buah'], 'Bumbu kuah' => [1.5, 'sdm'], 'Sawi hijau' => [0.5, 'genggam'], 'bungkus' => 'kuah'],
        '/ayam geprek|ayam (goreng )?(krispi|crispy|tepung)/' => ['Daging ayam' => [1, 'potong'], 'Tepung bumbu' => [1, 'porsi'], 'Minyak goreng' => [4, 'sdm'], 'Cabai rawit' => [10, 'buah'], 'Beras' => [1, 'porsi'], 'bungkus' => 'nasi'],
        '/ayam goreng/'                     => ['Daging ayam' => [1, 'potong'], 'Bumbu kuah' => [1, 'sdm'], 'Minyak goreng' => [3, 'sdm'], 'bungkus' => 'gorengan'],
        '/nasi goreng/'                     => ['Beras' => [1, 'porsi'], 'Telur ayam' => [1, 'butir'], 'Bawang merah' => [3, 'siung'], 'Bawang putih' => [2, 'siung'], 'Cabai rawit' => [3, 'buah'], 'Kecap manis' => [1, 'sdm'], 'Minyak goreng' => [2, 'sdm'], 'Garam' => [0.5, 'sdt'], 'bungkus' => 'nasi'],
        '/nasi( putih)?$/'                  => ['Beras' => [1, 'porsi'], 'bungkus' => 'nasi'],
        '/indomie|mie instan|internet/'     => ['Mie instan' => [1, 'bungkus'], 'Telur ayam' => [1, 'butir'], 'Sawi hijau' => [0.5, 'genggam'], 'bungkus' => 'kuah'],
        '/mie (goreng|rebus)/'              => ['Mie basah' => [1, 'porsi'], 'Telur ayam' => [1, 'butir'], 'Sawi hijau' => [1, 'genggam'], 'Kecap manis' => [1, 'sdm'], 'Minyak goreng' => [2, 'sdm'], 'bungkus' => 'kuah'],
        '/mie kuning/'                      => ['Mie basah' => [1, 'genggam']],
        '/telur puyuh/'                     => ['Telur puyuh' => [3, 'butir']],
        '/telur/'                           => ['Telur ayam' => [1, 'butir'], 'Minyak goreng' => [1, 'sdm']],
        '/kentang/'                         => ['Kentang' => [1, 'porsi'], 'Minyak goreng' => [2, 'sdm'], 'Saus sambal' => [1, 'sdm'], 'bungkus' => 'gorengan'],
        '/pisang/'                          => ['Pisang' => [2, 'buah'], 'Tepung terigu' => [4, 'sdm'], 'Minyak goreng' => [2, 'sdm'], 'Keju parut' => [1, 'sdm'], 'bungkus' => 'gorengan'],
        '/mendoan|tempe/'                   => ['Tempe' => [5, 'lembar'], 'Tepung terigu' => [5, 'sdm'], 'Minyak goreng' => [3, 'sdm'], 'bungkus' => 'gorengan'],
        '/roti (bakar|panggang)/'           => ['Roti tawar' => [1, 'tangkup'], 'Mentega' => [1, 'sdm'], 'Meses coklat' => [1.5, 'sdm'], 'Keju parut' => [1, 'sdm'], 'bungkus' => 'gorengan'],

        // Topping & tambahan
        '/kerupuk/'                         => ['Kerupuk mentah' => [0.5, 'genggam'], 'Minyak goreng' => [0.5, 'sdm']],
        '/makaroni/'                        => ['Makaroni' => [1, 'genggam']],
        '/sosis/'                           => ['Sosis' => [1, 'buah']],
        '/ceker/'                           => ['Ceker' => [2, 'buah']],
        '/^sawi/'                           => ['Sawi hijau' => [1, 'genggam']],
    ],
];

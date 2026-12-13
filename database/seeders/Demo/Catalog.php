<?php

namespace Database\Seeders\Demo;

/**
 * Katalog contoh yang mirip toko kelontong & kedai sungguhan (harga 2026, rupiah).
 * Barcode dibuat dengan format EAN-13 Indonesia (899…) yang valid, bukan kode resmi pabrik.
 */
final class Catalog
{
    /** Supplier toko kelontong: kunci => [nama, telepon, alamat, catatan, hari kirim (1=Senin)] */
    public const SUPPLIERS = [
        'sembako' => ['UD Makmur Sentosa', '0813-3021-4477', 'Jl. Kapasan No. 112, Simokerto, Surabaya', 'Beras, minyak, gula, telur. Bayar tempo 7 hari.', [1, 4]],
        'grosir'  => ['Grosir Sinar Jaya', '0812-5280-9913', 'Jl. Pasar Kembang No. 9, Surabaya', 'Mie instan, kopi sachet, snack.', [2, 5]],
        'minuman' => ['CV Tirta Segar Abadi', '0821-4310-7752', 'Jl. Margomulyo Indah Blok C-12, Surabaya', 'Minuman botol & susu. Min. order Rp 500.000.', [1, 3, 5]],
        'rumah'   => ['Toko Grosir Abadi', '0857-3366-1208', 'Jl. Pengampon No. 41, Surabaya', 'Sabun, deterjen, perawatan diri.', [3, 6]],
        'rokok'   => ['CV Sumber Tembakau', '0812-3199-6045', 'Jl. Gembong No. 27, Surabaya', 'Sales datang Senin, Rabu, Sabtu.', [1, 3, 6]],
        'gas'     => ['Pangkalan Gas Pak Slamet', '0838-5712-0094', 'Jl. Mulyosari Utara No. 3, Surabaya', 'LPG 3 kg & galon. Antar langsung.', [1, 2, 3, 4, 5, 6]],
        'roti'    => ['Agen Roti Mas Yanto', '0895-3360-2281', 'Jl. Kalijudan Gg. 4 No. 7, Surabaya', 'Antar roti Senin, Rabu, Jumat pagi. Retur roti H-1.', [1, 3, 5]],
    ];

    /** Kategori => kode SKU */
    public const CATEGORIES = [
        'Sembako' => 'SMB', 'Mie Instan' => 'MIE', 'Minuman' => 'MNM', 'Kopi & Teh' => 'KPT', 'Susu' => 'SSU',
        'Makanan Ringan' => 'SNK', 'Roti' => 'RTI', 'Bumbu Dapur' => 'BMB', 'Sabun & Deterjen' => 'SBN',
        'Perawatan Diri' => 'PRW', 'Rokok' => 'RKK', 'Gas & Galon' => 'GAS',
    ];

    /**
     * Barang toko kelontong.
     * [nama, kategori, satuan, harga beli, harga jual, popularitas, supplier, umur simpan (hari)|null, punya barcode, maks qty sekali beli]
     */
    public const RETAIL = [
        ['Beras Ramos Setra 5 kg', 'Sembako', 'karung', 72000, 78000, 3, 'sembako', null, true, 1],
        ['Beras Pandan Wangi 5 kg', 'Sembako', 'karung', 80000, 87000, 2, 'sembako', null, true, 1],
        ['Minyak Goreng Bimoli 2 L', 'Sembako', 'pouch', 38500, 42000, 4, 'sembako', null, true, 2],
        ['Minyakita 1 L', 'Sembako', 'pouch', 15700, 17500, 6, 'sembako', null, true, 2],
        ['Gula Pasir Gulaku 1 kg', 'Sembako', 'pcs', 17500, 19500, 6, 'sembako', null, true, 2],
        ['Telur Ayam Negeri', 'Sembako', 'kg', 27500, 31000, 7, 'sembako', null, false, 2],
        ['Tepung Terigu Segitiga Biru 1 kg', 'Sembako', 'pcs', 12800, 14500, 3, 'sembako', null, true, 1],
        ['Garam Dolphin 250 g', 'Sembako', 'pcs', 3000, 4000, 2, 'sembako', null, true, 1],

        ['Indomie Goreng', 'Mie Instan', 'pcs', 3100, 3500, 18, 'grosir', null, true, 5],
        ['Indomie Soto Mie', 'Mie Instan', 'pcs', 2900, 3300, 10, 'grosir', null, true, 5],
        ['Indomie Ayam Bawang', 'Mie Instan', 'pcs', 2900, 3300, 8, 'grosir', null, true, 5],
        ['Indomie Goreng Rendang', 'Mie Instan', 'pcs', 3300, 3800, 5, 'grosir', null, true, 3],
        ['Mie Sedaap Goreng', 'Mie Instan', 'pcs', 3000, 3500, 10, 'grosir', null, true, 5],
        ['Mie Sedaap Soto', 'Mie Instan', 'pcs', 2800, 3200, 6, 'grosir', null, true, 4],
        ['Sarimi Isi 2 Ayam Kecap', 'Mie Instan', 'pcs', 3500, 4000, 4, 'grosir', null, true, 3],
        ['Pop Mie Ayam', 'Mie Instan', 'cup', 5000, 6500, 4, 'grosir', null, true, 2],

        ['Aqua 600 ml', 'Minuman', 'botol', 3000, 4000, 14, 'minuman', null, true, 4],
        ['Aqua 1500 ml', 'Minuman', 'botol', 5600, 7000, 5, 'minuman', null, true, 2],
        ['Le Minerale 600 ml', 'Minuman', 'botol', 2800, 4000, 10, 'minuman', null, true, 4],
        ['Teh Pucuk Harum 350 ml', 'Minuman', 'botol', 3000, 4000, 12, 'minuman', null, true, 4],
        ['Teh Botol Sosro Kotak 250 ml', 'Minuman', 'kotak', 3300, 4500, 6, 'minuman', null, true, 3],
        ['Coca-Cola 390 ml', 'Minuman', 'botol', 5000, 6500, 4, 'minuman', null, true, 2],
        ['Sprite 390 ml', 'Minuman', 'botol', 5000, 6500, 3, 'minuman', null, true, 2],
        ['Pocari Sweat 500 ml', 'Minuman', 'botol', 6700, 8500, 4, 'minuman', null, true, 2],
        ['Floridina Orange 350 ml', 'Minuman', 'botol', 2900, 4000, 5, 'minuman', null, true, 3],
        ['Good Day Cappuccino 250 ml', 'Minuman', 'botol', 5800, 7500, 3, 'minuman', null, true, 2],
        ['Kopiko 78C 240 ml', 'Minuman', 'botol', 5500, 7000, 4, 'minuman', null, true, 2],
        ['Ale-Ale Jeruk 200 ml', 'Minuman', 'cup', 1200, 2000, 5, 'minuman', null, true, 5],

        ['Kapal Api Special Mix', 'Kopi & Teh', 'sachet', 1500, 2000, 12, 'grosir', null, true, 5],
        ['Good Day Mocacinno', 'Kopi & Teh', 'sachet', 1500, 2000, 8, 'grosir', null, true, 5],
        ['Torabika Cappuccino', 'Kopi & Teh', 'sachet', 1700, 2500, 6, 'grosir', null, true, 4],
        ['Indocafe Coffeemix', 'Kopi & Teh', 'sachet', 1400, 2000, 5, 'grosir', null, true, 4],
        ['ABC Kopi Susu', 'Kopi & Teh', 'sachet', 1400, 2000, 4, 'grosir', null, true, 4],
        ['Teh Celup Sariwangi isi 25', 'Kopi & Teh', 'kotak', 6800, 8500, 3, 'grosir', null, true, 1],

        ['Frisian Flag Kental Manis Putih 370 g', 'Susu', 'kaleng', 12500, 14500, 4, 'minuman', 300, true, 2],
        ['Ultra Milk Coklat 250 ml', 'Susu', 'kotak', 5600, 7000, 7, 'minuman', 150, true, 3],
        ['Ultra Milk Full Cream 1 L', 'Susu', 'kotak', 18500, 21500, 2, 'minuman', 150, true, 1],
        ['Bear Brand 189 ml', 'Susu', 'kaleng', 9600, 11500, 4, 'minuman', 365, true, 2],
        ['Dancow Fortigro Instant 400 g', 'Susu', 'pcs', 46000, 52000, 1, 'minuman', 365, true, 1],

        ['Chitato Sapi Panggang 68 g', 'Makanan Ringan', 'pcs', 10200, 12500, 4, 'grosir', 180, true, 2],
        ['Qtela Singkong Balado 60 g', 'Makanan Ringan', 'pcs', 6800, 8500, 3, 'grosir', 180, true, 2],
        ['Taro Net Seaweed 65 g', 'Makanan Ringan', 'pcs', 6000, 7500, 3, 'grosir', 180, true, 2],
        ['Beng-Beng', 'Makanan Ringan', 'pcs', 2300, 3000, 8, 'grosir', 240, true, 4],
        ['Tango Wafer Coklat 130 g', 'Makanan Ringan', 'pcs', 8500, 10500, 2, 'grosir', 240, true, 1],
        ['Oreo Original 133 g', 'Makanan Ringan', 'pcs', 8700, 10500, 3, 'grosir', 240, true, 2],
        ['Roma Malkist Crackers 105 g', 'Makanan Ringan', 'pcs', 5500, 7000, 2, 'grosir', 240, true, 2],
        ['SilverQueen Almond 58 g', 'Makanan Ringan', 'pcs', 14500, 17500, 2, 'grosir', 270, true, 1],
        ['Kacang Garuda Kulit 100 g', 'Makanan Ringan', 'pcs', 7000, 9000, 2, 'grosir', 240, true, 1],
        ['Momogi Jagung Bakar', 'Makanan Ringan', 'pcs', 800, 1000, 6, 'grosir', 180, true, 5],

        ['Sari Roti Tawar Kupas', 'Roti', 'bungkus', 16500, 19000, 4, 'roti', 5, true, 1],
        ['Sari Roti Sandwich Coklat', 'Roti', 'pcs', 5200, 6500, 6, 'roti', 5, true, 3],
        ['Roti Sobek Coklat', 'Roti', 'bungkus', 13000, 15500, 2, 'roti', 5, true, 1],

        ['Kecap Manis Bango 520 ml', 'Bumbu Dapur', 'pouch', 22500, 25500, 3, 'grosir', null, true, 1],
        ['Royco Kaldu Ayam', 'Bumbu Dapur', 'sachet', 600, 1000, 6, 'grosir', null, true, 5],
        ['Masako Ayam 100 g', 'Bumbu Dapur', 'pcs', 5500, 7000, 2, 'grosir', null, true, 1],
        ['Saus Sambal ABC 335 ml', 'Bumbu Dapur', 'botol', 11000, 13500, 2, 'grosir', null, true, 1],
        ['Saori Saus Tiram 133 ml', 'Bumbu Dapur', 'botol', 8800, 10500, 1, 'grosir', null, true, 1],
        ['Ladaku Merica Bubuk', 'Bumbu Dapur', 'sachet', 800, 1000, 3, 'grosir', null, true, 3],

        ['Rinso Anti Noda 770 g', 'Sabun & Deterjen', 'pcs', 21500, 25000, 3, 'rumah', null, true, 1],
        ['Daia Deterjen 850 g', 'Sabun & Deterjen', 'pcs', 17500, 20500, 2, 'rumah', null, true, 1],
        ['Sunlight Jeruk Nipis 755 ml', 'Sabun & Deterjen', 'pouch', 15500, 18000, 3, 'rumah', null, true, 1],
        ['So Klin Pewangi 900 ml', 'Sabun & Deterjen', 'pouch', 11000, 13500, 2, 'rumah', null, true, 1],
        ['Wipol Karbol Cemara 780 ml', 'Sabun & Deterjen', 'pouch', 14000, 16500, 1, 'rumah', null, true, 1],
        ['Baygon Aerosol 600 ml', 'Sabun & Deterjen', 'kaleng', 39000, 44000, 1, 'rumah', null, true, 1],

        ['Lifebuoy Sabun Batang 75 g', 'Perawatan Diri', 'pcs', 3600, 4500, 5, 'rumah', null, true, 3],
        ['Lux Sabun Batang 75 g', 'Perawatan Diri', 'pcs', 3600, 4500, 3, 'rumah', null, true, 2],
        ['Pepsodent 190 g', 'Perawatan Diri', 'pcs', 12800, 15000, 3, 'rumah', null, true, 1],
        ['Sunsilk Sachet 10 ml', 'Perawatan Diri', 'sachet', 850, 1000, 6, 'rumah', null, true, 4],
        ['Clear Men Shampoo 160 ml', 'Perawatan Diri', 'botol', 24500, 28000, 1, 'rumah', null, true, 1],
        ['Rexona Men Roll On 45 ml', 'Perawatan Diri', 'pcs', 17000, 20000, 1, 'rumah', null, true, 1],
        ['Softex Daun Sirih isi 8', 'Perawatan Diri', 'pcs', 7500, 9500, 2, 'rumah', null, true, 1],
        ['Tisu Paseo 250 lembar', 'Perawatan Diri', 'pcs', 12500, 15000, 2, 'rumah', null, true, 1],

        ['Sampoerna Mild 16', 'Rokok', 'bungkus', 31500, 33500, 8, 'rokok', null, true, 2],
        ['Gudang Garam Surya 12', 'Rokok', 'bungkus', 24500, 26500, 6, 'rokok', null, true, 2],
        ['Djarum Super 12', 'Rokok', 'bungkus', 22500, 24500, 5, 'rokok', null, true, 2],
        ['Gudang Garam Filter 12', 'Rokok', 'bungkus', 21000, 23000, 4, 'rokok', null, true, 1],
        ['Marlboro Merah 20', 'Rokok', 'bungkus', 40500, 43000, 2, 'rokok', null, true, 1],

        ['Gas LPG 3 kg (isi ulang)', 'Gas & Galon', 'tabung', 19000, 22000, 5, 'gas', null, false, 1],
        ['Aqua Galon 19 L (isi)', 'Gas & Galon', 'galon', 20000, 23000, 3, 'gas', null, false, 1],
        ['Air Galon Isi Ulang', 'Gas & Galon', 'galon', 5000, 7000, 4, 'gas', null, false, 1],
    ];

    /** Barang yang telat dipesan ulang di Toko Berkah, supaya Beranda punya peringatan stok. */
    public const NEGLECTED = ['Telur Ayam Negeri', 'Gas LPG 3 kg (isi ulang)', 'Sari Roti Tawar Kupas', 'Pocari Sweat 500 ml', 'Ultra Milk Full Cream 1 L'];

    /** Menu kedai kopi: [nama, kategori, harga jual, HPP, popularitas, grup pilihan] */
    public const COFFEE_MENU = [
        ['Es Kopi Susu Gula Aren', 'Kopi', 18000, 6500, 14, ['suhu', 'gula', 'ukuran', 'tambahan']],
        ['Americano', 'Kopi', 15000, 4500, 6, ['suhu', 'ukuran', 'tambahan']],
        ['Cappuccino', 'Kopi', 20000, 7000, 6, ['suhu', 'gula', 'tambahan']],
        ['Caffe Latte', 'Kopi', 20000, 7000, 7, ['suhu', 'gula', 'ukuran', 'tambahan']],
        ['Kopi Tubruk', 'Kopi', 8000, 2500, 4, ['gula']],
        ['Matcha Latte', 'Non-Kopi', 22000, 8500, 5, ['suhu', 'gula', 'ukuran']],
        ['Coklat', 'Non-Kopi', 18000, 6500, 5, ['suhu', 'gula', 'ukuran']],
        ['Teh Tarik', 'Non-Kopi', 12000, 3500, 4, ['suhu', 'gula']],
        ['Lemon Tea', 'Non-Kopi', 12000, 3500, 4, ['suhu', 'gula']],
        ['Roti Bakar Coklat Keju', 'Camilan', 15000, 6000, 5, []],
        ['Kentang Goreng', 'Camilan', 15000, 5500, 5, []],
        ['Pisang Goreng Keju', 'Camilan', 13000, 4500, 4, []],
        ['Mendoan (isi 5)', 'Camilan', 10000, 3500, 3, []],
    ];

    /** Grup pilihan kedai kopi: kunci => [nama, wajib, maks pilih, [[opsi, harga], ...]] */
    public const COFFEE_MODIFIERS = [
        'suhu'     => ['Es / Panas', true, 1, [['Es', 0], ['Panas', 0]]],
        'gula'     => ['Gula', true, 1, [['Normal', 0], ['Less sugar', 0], ['Tanpa gula', 0]]],
        'ukuran'   => ['Ukuran', false, 1, [['Large', 5000]]],
        'tambahan' => ['Tambahan', false, null, [['Extra shot', 5000], ['Oat milk', 6000], ['Boba', 4000]]],
    ];

    public const FIRST_NAMES = ['Andi', 'Budi', 'Rina', 'Siti', 'Dewi', 'Agus', 'Wawan', 'Yuni', 'Rudi', 'Eko', 'Lilis', 'Fitri', 'Hendra', 'Anton', 'Nur', 'Lina', 'Bayu', 'Putri', 'Rizky', 'Indah'];

    /** Grup pilihan menu warung: nama => [wajib, maks pilih, [[pilihan, harga tambahan]]] */
    public const WARUNG_MODIFIERS = [
        'Level Pedas' => [true, 1, [['Level 0', 0], ['Level 1', 0], ['Level 2', 0], ['Level 3', 0], ['Level 4', 0], ['Level 5', 1000]]],
        'Kuah'        => [true, 1, [['Original', 0], ['Kental', 0], ['Nyemek', 0]]],
        'Tambahan'    => [false, null, [['Bakso', 3000], ['Ceker', 3000], ['Pangsit', 2000], ['Telur', 3000]]],
        'Es / Panas'  => [true, 1, [['Es', 0], ['Panas', 0]]],
    ];

    /** Menu warung mie & seblak: kategori => [[nama, harga jual, grup pilihan]]. "Seblak Prasmanan" dijual per mangkuk. */
    public const WARUNG_PRASMANAN = 'Seblak Prasmanan';
    public const WARUNG_MENU = [
        'Makanan' => [
            ['Mie Ayam', 12000, ['Tambahan']], ['Mie Ayam Bakso', 15000, ['Tambahan']], ['Bakso Urat', 15000, ['Tambahan']],
            ['Seblak Original', 12000, ['Level Pedas', 'Kuah']], ['Ayam Geprek', 15000, ['Level Pedas']],
        ],
        'Minuman' => [['Es Teh Manis', 4000, []], ['Jeruk', 6000, ['Es / Panas']], ['Kopi Hitam', 5000, ['Es / Panas']]],
        'Tambahan' => [['Nasi Putih', 4000, []], ['Kerupuk', 2000, []], ['Telur Ceplok', 4000, []]],
        self::WARUNG_PRASMANAN => [
            ['Racikan Seblak', 5000, ['Level Pedas', 'Kuah']], ['Kerupuk Mawar', 1000, []], ['Makaroni', 1000, []], ['Mie Kuning', 2000, []],
            ['Bakso Ikan', 2000, []], ['Sosis', 2000, []], ['Ceker', 3000, []], ['Telur Puyuh', 3000, []], ['Sawi', 1000, []],
        ],
    ];

    /** EAN-13 valid dengan prefiks Indonesia 899. */
    public static function ean13(int $n): string
    {
        $base = '899'.str_pad((string) (1000000 + $n * 7919 % 9000000), 9, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($base) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return $base.((10 - $sum % 10) % 10);
    }
}

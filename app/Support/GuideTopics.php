<?php

namespace App\Support;

use App\Models\Tenant;
use Illuminate\Support\HtmlString;

/**
 * Isi halaman Lainnya › Panduan: cara pakai per topik, disesuaikan jenis usaha (toko / warung),
 * peran (owner / admin / kasir), dan paket (fitur berbayar diberi tanda).
 *
 * Satu langkah = teks, atau [teks, nama gambar, route halamannya]. **Tebal** untuk nama tombol & menu di layar.
 * Teks harus sama dengan yang tertulis di layar: kalau label tombol berubah, ubah juga di sini,
 * lalu potret ulang gambarnya dengan `npm run guide:shots` (scripts/guide-shots.mjs).
 * Gambar: public/images/guide/{toko,warung}/{nama}.webp, ukuran SHOT_W × SHOT_H.
 */
class GuideTopics
{
    /** Ukuran gambar langkah (rasio 5:4, 2× lebar layar HP). Sama dengan yang dipotret skripnya. */
    public const SHOT_W = 780;
    public const SHOT_H = 624;

    /** Topik yang paling sering dicari: tampil bergambar di atas daftar. Yang tidak tersedia dilewati. */
    private const FEATURED = ['sell', 'receipt', 'recipes', 'bill', 'products', 'debt', 'shift', 'nav'];

    /** Kata lain yang mungkin diketik di kolom cari, padahal tidak ada di teks topiknya. */
    private const KEYWORDS = [
        'start'       => 'mulai pemula baru setup',
        'sell'        => 'transaksi jual kasir scan barcode keranjang diskon',
        'bill'        => 'open bill bon tagihan meja belum bayar',
        'receipt'     => 'nota faktur kuitansi bon printer thermal bluetooth whatsapp pdf foto',
        'payments'    => 'qr dana ovo gopay shopeepay bank rekening non tunai cashless',
        'debt'        => 'utang kasbon bon piutang cicil ngutang',
        'shift'       => 'buka tutup kasir laci modal setoran selisih',
        'void'        => 'hapus refund retur salah batal cancel',
        'offline'     => 'sinyal wifi kuota mati lampu',
        'products'    => 'produk harga foto stok edit hapus',
        'import'      => 'impor upload unggah spreadsheet csv massal',
        'options'     => 'varian variant ekstra pedas es gula',
        'channels'    => 'ojol gojek grab shopee online delivery markup',
        'stock'       => 'kulakan restock persediaan barang masuk hitung stok',
        'visual'      => 'foto ai gambar scan tanpa barcode',
        'recipes'     => 'hpp modal untung porsi takaran sendok centong gelas',
        'ingredients' => 'bahan baku stok es batu gula beras kemasan sendok centong gelas',
        'packaging'   => 'gelas plastik box dus styrofoam mika bungkus sedotan',
        'shopping'    => 'kulakan pasar supplier susut basi gudang',
        'tables'      => 'reservasi booking denah qr code self order',
        'orders'      => 'dapur masak antrean kitchen',
        'reports'     => 'omzet untung rugi laba excel pdf pembukuan pajak',
        'analysis'    => 'untung rugi laba bersih balik modal bep impas biaya sewa gaji listrik saran jam ramai',
        'profile'     => 'nama alamat nomor hp foto logo ukuran kertas',
        'staff'       => 'karyawan pegawai akun password kata sandi hak akses',
        'plan'        => 'upgrade perpanjang biaya harga premium langganan trial',
    ];

    /** Tur yang bisa diputar ulang dari halaman panduan => route halamannya. */
    public static function tourRoute(string $tour, ?Tenant $tenant = null): ?string
    {
        return match ($tour) {
            'home'                => 'dashboard',
            'pos', 'fnb_cashier'  => CashierMode::sellRoute($tenant),
            'products'            => 'products',
            default               => null,
        };
    }

    /**
     * @return list<array{key: string, title: string, topics: list<array{key: string, title: string, icon: string, summary: string, steps: list<array{text: string, shot: ?string, route: ?string}>, tips: list<string>, link: ?array{route: string, label: string}, tour: ?string, locked: bool}>}>
     */
    public static function sections(Tenant $tenant, ?string $role): array
    {
        $fnb = BusinessType::isFnb($tenant);
        $manage = in_array($role, ['owner', 'admin'], true);
        $owner = $role === 'owner';

        return array_values(array_filter([
            ['key' => 'start', 'title' => 'Mulai', 'topics' => self::start($tenant, $fnb, $manage, $owner)],
            ['key' => 'selling', 'title' => 'Jualan', 'topics' => self::selling($tenant, $fnb, $manage, $owner)],
            ['key' => 'catalog', 'title' => $fnb ? 'Menu' : 'Barang & stok', 'topics' => $manage ? self::catalog($tenant, $fnb) : []],
            ['key' => 'kitchen', 'title' => 'Bahan & dapur', 'topics' => $fnb ? self::kitchen($tenant, $manage) : []],
            ['key' => 'reports', 'title' => 'Laporan', 'topics' => $manage ? self::reports($tenant, $owner) : []],
            ['key' => 'account', 'title' => 'Tim & akun', 'topics' => $owner ? self::account($tenant) : []],
        ], fn ($s) => $s['topics'] !== []));
    }

    /** Satu topik beserta bagian, topik sebelum, dan sesudahnya. Null kalau tidak ada untuk peran / jenis usaha ini. */
    public static function find(Tenant $tenant, ?string $role, string $key): ?array
    {
        $topics = [];
        foreach (self::sections($tenant, $role) as $section) {
            foreach ($section['topics'] as $t) {
                $topics[] = $t + ['section' => $section['title']];
            }
        }
        $i = array_search($key, array_column($topics, 'key'), true);

        return $i === false ? null : $topics[$i] + ['prev' => $topics[$i - 1] ?? null, 'next' => $topics[$i + 1] ?? null];
    }

    /** Topik pilihan (paling banyak $max) yang punya gambar sampul, urut dari yang paling sering dicari. */
    public static function featured(array $sections, int $max = 4): array
    {
        $topics = collect($sections)->flatMap(fn ($s) => $s['topics'])->reject(fn ($t) => $t['locked'])->keyBy('key');

        return collect(self::FEATURED)->map(fn ($k) => $topics->get($k))->filter(fn ($t) => $t && self::cover($t))->take($max)->values()->all();
    }

    /** Gambar sampul topik = gambar langkah pertama yang punya gambar. */
    public static function cover(array $topic): ?string
    {
        return collect($topic['steps'])->pluck('shot')->filter()->first();
    }

    /** Alamat gambar langkah. Warung yang belum punya gambar sendiri memakai gambar toko. Null kalau berkasnya tidak ada. */
    public static function image(?string $shot, ?Tenant $tenant = null): ?string
    {
        foreach ($shot ? (BusinessType::isFnb($tenant) ? ['warung', 'toko'] : ['toko']) : [] as $dir) {
            $path = "images/guide/{$dir}/{$shot}.webp";
            if (is_file(public_path($path))) {
                return asset($path).'?v='.filemtime(public_path($path));   // gambar baru langsung tampil walau di-cache browser
            }
        }

        return null;
    }

    /** Teks langkah / tips siap tampil: **nama tombol** jadi tebal. */
    public static function html(string $text): HtmlString
    {
        return new HtmlString(preg_replace('/\*\*(.+?)\*\*/u', '<strong class="font-bold text-forest-900">$1</strong>', e($text)));
    }

    /** Semua kata dalam satu topik (huruf kecil, tanpa tanda tebal) untuk kolom cari. */
    public static function haystack(array $topic): string
    {
        return mb_strtolower(str_replace('**', '', implode(' ', [$topic['title'], $topic['summary'], ...array_column($topic['steps'], 'text'), ...$topic['tips'], self::KEYWORDS[$topic['key']] ?? ''])));
    }

    /**
     * @param  list<string|array{0: string, 1?: ?string, 2?: ?string}|null>  $steps  null dilewati (langkah yang tidak berlaku untuk peran ini)
     * @param  list<?string>  $tips
     */
    private static function topic(string $key, string $title, string $icon, string $summary, array $steps, array $tips = [], ?array $link = null, ?string $tour = null, bool $locked = false): array
    {
        return [
            'key' => $key, 'title' => $title, 'icon' => $icon, 'summary' => $summary,
            'steps' => array_map(fn ($s) => ['text' => ((array) $s)[0], 'shot' => ((array) $s)[1] ?? null, 'route' => $locked ? null : ((array) $s)[2] ?? null], array_values(array_filter($steps))),
            'tips' => array_values(array_filter($tips)),
            'link' => $link ? ['route' => $link[0], 'label' => $link[1]] : null,
            'tour' => $tour, 'locked' => $locked,
        ];
    }

    private static function locked(Tenant $tenant, string $feature): bool
    {
        return ! PlanLimits::can($tenant, $feature);
    }

    /** "barang" / "menu", "toko" / "warung" */
    private static function words(Tenant $tenant): array
    {
        return [mb_strtolower(BusinessType::term('product', $tenant)), BusinessType::term('product', $tenant), mb_strtolower(BusinessType::term('store', $tenant)), BusinessType::term('store', $tenant)];
    }

    // ===== Mulai =====

    private static function start(Tenant $tenant, bool $fnb, bool $manage, bool $owner): array
    {
        [$item, $Item, $store, $Store] = self::words($tenant);
        $topics = [];

        if ($owner) {
            // Langkahnya sama dengan daftar "Mulai di sini" di Beranda (Guide::steps)
            $shots = ['product' => 'barang-tambah', 'recipe' => 'resep-contoh', 'tables' => 'meja-atur', 'payments' => 'metode-qris',
                'receipt' => 'struk-pratinjau', 'staff' => 'pengguna-tambah', 'sale' => $fnb ? 'kasir-pilih' : 'jual-tambah'];
            $topics[] = self::topic('start', 'Langkah pertama', 'clipboard', 'Urutan menyiapkan '.$store.' supaya siap dipakai jualan.',
                array_map(fn ($s) => ['**'.$s['title'].'.** '.$s['desc'], $shots[$s['key']] ?? null, $s['route']], Guide::steps($tenant)), [
                    'Daftar yang sama ada di Beranda (**Mulai di sini**) dan tercentang sendiri begitu langkahnya selesai.',
                    'Isi juga nama, alamat, dan nomor HP di **Lainnya › Pengaturan '.$Store.'**. Semuanya tampil di struk dan invoice.',
                ], ['dashboard', 'Buka Beranda']);
        }

        $topics[] = $manage
            ? self::topic('nav', 'Kenali menu aplikasi', 'compass', 'Lima tombol di bawah layar HP membuka semua bagian Tosellba.', [
                ['**Beranda**: ringkasan penjualan hari ini dan grafik 7 hari terakhir.', 'nav-beranda'],
                ['**'.$Item.'**: daftar '.$item.', harga, dan stok.', 'nav-barang'],
                ['**'.($fnb ? 'Kasir' : 'Jual').'**: layar kasir untuk mencatat transaksi.', 'nav-jual'],
                ['**Laporan**: penjualan dan laba, bisa diunduh untuk pembukuan.', 'nav-laporan'],
                ['**Lainnya**: metode pembayaran, pelanggan, panduan ini, dan Bantuan.', 'nav-lainnya'],
            ], [
                'Di komputer, menu yang sama ada di samping kiri. Tekan **⌘K** atau **Ctrl+K** untuk mencarinya.',
                'Sedang jaga '.$store.'? Ketuk ikon layar (**Mode kasir**) di samping kolom cari pada layar jual. Menu lain disembunyikan supaya fokus melayani.',
            ], null, 'home')
            : self::topic('nav', 'Kenali menu kasir', 'compass', 'Semua yang dibutuhkan kasir ada di bawah layar HP.', [
                [$fnb ? '**Kasir**: pilih menu lalu terima pembayaran.' : '**Jual**: cari barang lalu terima pembayaran.', 'kasir-nav-jual'],
                $fnb ? ['**Meja**: denah meja dan tagihan yang belum dibayar.', 'kasir-nav-meja'] : null,
                $fnb ? ['**Pesanan**: pesanan yang harus disiapkan dapur.', 'kasir-nav-pesanan'] : null,
                ['**Shift**: catat uang di laci saat mulai dan selesai jaga.', 'kasir-nav-shift'],
                ['**Akun**: buka panduan ini, minta bantuan, atau keluar.', 'kasir-nav-akun'],
            ], ['Di komputer dan tablet, menu yang sama ada di samping kiri.']);

        return $topics;
    }

    // ===== Jualan =====

    private static function selling(Tenant $tenant, bool $fnb, bool $manage, bool $owner): array
    {
        [$item, , $store] = self::words($tenant);
        $sell = CashierMode::sellRoute($tenant);

        $topics = [$fnb
            ? self::topic('sell', 'Mencatat pesanan', 'cart', 'Pilih menu, pilih jenis pesanan, lalu terima pembayaran.', [
                ['Buka **Kasir**, lalu ketik nama menu di kolom cari atau pilih kategorinya.', 'kasir-cari'],
                ['Ketuk menu untuk menambahkannya. Ketuk lagi untuk menambah jumlah.', 'kasir-pilih'],
                ['Menu yang punya pilihan (level pedas, ukuran, topping) menanyakannya dulu. Pilih, lalu ketuk **Tambah**.', 'kasir-opsi'],
                ['Ketuk **Lihat pesanan** di bawah layar untuk memeriksa isinya.', 'kasir-pesanan'],
                ['Pilih **Makan di sini** atau **Bungkus**. Meja dan nama pemesan boleh dikosongkan.', 'kasir-jenis'],
                ['Terima pembayaran: **Uang pas**, **QRIS**, atau **Tunai…** kalau perlu menghitung kembalian. **Transfer** dan **Kartu** muncul kalau dinyalakan di Metode Pembayaran.', 'kasir-bayar'],
            ], [
                'Pembeli minta tanpa sambal atau es sedikit? Ketuk **Catatan** di pesanannya. Catatannya ikut tampil di dapur.',
                'Pesanan GoFood, GrabFood, atau ShopeeFood dicatat lewat pilihan **Ojol**. Harganya otomatis memakai harga ojol.',
            ], [$sell, 'Buka Kasir'], 'fnb_cashier')
            : self::topic('sell', 'Mencatat penjualan', 'cart', 'Cari barang, masukkan ke keranjang, lalu terima pembayaran.', [
                ['Buka **Jual**, lalu ketik nama barang di kolom cari. Scanner USB atau Bluetooth langsung terbaca di sini.', 'jual-cari'],
                ['Tidak punya scanner? Ketuk ikon kamera untuk scan barcode pakai HP.', 'jual-kamera'],
                ['Ketuk barang untuk memasukkannya ke keranjang. Ketuk lagi untuk menambah jumlah.', 'jual-tambah'],
                ['Ketuk **Bayar** di bawah layar. Di komputer, keranjang selalu terbuka di sebelah kanan.', 'jual-bayar'],
                ['Pilih cara bayar, lalu isi uang yang diterima. Kembaliannya dihitung otomatis.', 'jual-uang'],
                ['Ketuk **Proses Transaksi**. Struknya bisa langsung dicetak dari jendela yang muncul.', 'jual-proses'],
            ], ['Salah masuk barang? Buka keranjang, lalu ketuk tanda kurang sampai habis atau hapus barangnya.'], [$sell, 'Buka Jual'], 'pos')];

        if ($fnb) {
            $topics[] = self::topic('bill', 'Makan dulu, bayar nanti', 'wallet', 'Simpan pesanan sebagai tagihan meja, terima uangnya saat tamu selesai.', [
                ['Di **Kasir**, masukkan pesanannya, lalu pilih meja atau isi nama pemesan.', 'nanti-meja'],
                ['Ketuk **Simpan, bayar nanti**. Pesanan masuk ke dapur dan tagihannya menunggu.', 'nanti-simpan'],
                ['Saat tamu mau bayar, buka **'.($manage ? 'Meja & tagihan' : 'Meja').'**, lalu ketuk meja yang terisi.', 'nanti-tagihan'],
                ['Cocokkan pesanannya, lalu pilih **Uang pas**, **QRIS**, atau **Tunai…**.', 'nanti-bayar'],
            ], ['Tamu menambah pesanan? Catat lagi dari Kasir dengan meja yang sama. Semuanya terkumpul di satu tagihan.'],
                ['fnb.tables', 'Buka Meja & tagihan']);
        }

        $topics[] = self::receipt($tenant, $fnb, $manage, $owner);

        if ($manage) {
            $topics[] = self::topic('payments', 'Terima QRIS & transfer', 'qr', 'Pasang QRIS dan rekening '.$store.' supaya kasir bisa menerima pembayaran non-tunai.', [
                ['Buka **Lainnya › Metode Pembayaran**, lalu nyalakan cara bayar yang dipakai.', 'metode-nyala'],
                ['**QRIS**: unggah gambar QRIS dari bank atau e-wallet. Gambarnya muncul di layar kasir untuk discan pembeli.', 'metode-qris'],
                ['**Transfer**: isi bank atau e-wallet, nomor rekening, dan atas namanya. Lalu ketuk **Simpan metode pembayaran**.', 'metode-transfer'],
            ], ['Pastikan notifikasi uang masuk sudah muncul sebelum menyimpan transaksi. Jangan percaya tangkapan layar pembeli.'],
                ['more.payments', 'Atur metode bayar']);
        }

        $topics[] = self::topic('debt', 'Hutang pelanggan', 'notebook', 'Pelanggan bayar kurang atau bayar nanti? Sisanya tercatat atas namanya.', [
            ...($fnb ? [
                ['Di **Kasir**, isi pesanannya, lalu ketuk **Hutang**. Tagihan meja juga bisa: buka tagihannya, lalu ketuk **Hutang**.', 'hutang-tombol'],
                ['Cari pelanggannya, atau ketuk **Pelanggan baru**. Isi uang yang dibayar sekarang (boleh kosong), lalu ketuk **Simpan hutang**.', 'hutang-simpan'],
            ] : [
                ['Di layar bayar, ketuk **Pilih pelanggan**. Pelanggan baru bisa ditambahkan langsung dari situ.', 'hutang-pelanggan'],
                ['Nyalakan **Bayar nanti (hutang)**.', 'hutang-uang'],
                ['Isi uang yang dibayar sekarang, atau biarkan kosong. Lalu ketuk **Simpan sebagai Hutang**.', 'hutang-simpan'],
            ]),
            $manage ? ['Saat dilunasi, buka **Lainnya › Pelanggan**, pilih namanya, lalu ketuk **Catat Pembayaran**.', 'hutang-lunas'] : null,
        ], [
            $manage ? null : 'Pelunasan dicatat pemilik atau admin di menu Pelanggan.',
            'Invoice transaksi berhutang menampilkan tanda **BELUM LUNAS** dan sisa tagihannya.',
        ], $manage ? ['customers', 'Buka Pelanggan'] : null, null, self::locked($tenant, 'customer_debt'));

        $topics[] = self::topic('shift', 'Shift kasir', 'clock', 'Catat uang di laci saat mulai, cocokkan saat selesai. Selisihnya langsung kelihatan.', [
            ['Buka **Shift'.($manage ? ' kasir' : '').'**, isi uang awal di laci (modal kembalian), lalu ketuk **Mulai shift**.', 'shift-mulai'],
            ['Jualan seperti biasa. Uang yang seharusnya ada di laci dihitung otomatis.', 'shift-jalan'],
            ['Selesai jaga, hitung uang di laci dan isi jumlahnya. Ketuk **Tutup shift**.', 'shift-tutup'],
        ], [
            'Akun kasir otomatis keluar setelah shift ditutup, supaya HP di meja kasir tidak dipakai orang lain.',
            $manage ? 'Kasir lupa menutup? Tutupkan dari daftar **Shift lain yang masih buka** di halaman ini.' : null,
        ],
            ['shifts', 'Buka Shift kasir']);

        if ($manage) {
            $topics[] = self::topic('void', 'Membatalkan transaksi', 'ban', 'Transaksi yang salah bisa dibatalkan pemilik atau admin. Tidak dihapus, tetap tercatat dengan alasannya.', [
                ['Buka transaksinya dari **Beranda** atau **Laporan**, lalu ketuk **Batalkan Transaksi** di bagian bawah.', 'batal-tombol'],
                ['Isi alasannya, lalu ketuk **Ya, batalkan**. '.($fnb ? 'Bahan' : 'Stok').' dikembalikan dan transaksinya tidak dihitung di laporan.', 'batal-alasan'],
            ], ['Siapa yang membatalkan dan kapan, tercatat di **Laporan › Catatan perubahan**.']);
        }

        $topics[] = self::topic('offline', 'Internet putus saat jualan', 'wifi-off', $fnb ? 'Kasir tetap bisa mencatat pesanan walau internet mati.' : 'Kasir darurat terbuka sendiri, jadi jualan tetap tercatat walau internet mati.', $fnb ? [
            ['Saat internet putus, tanda **Offline** muncul di layar Kasir. Catat pesanan seperti biasa.', 'offline-tanda'],
            ['Pesanan tersimpan di HP dan terkirim sendiri begitu internet kembali. Ketuk **belum terkirim** untuk melihat daftarnya.', 'offline-antrean'],
        ] : [
            ['Saat internet putus, layar Kasir berganti menjadi **Kasir darurat**. Cari atau scan barangnya seperti biasa.', 'offline-darurat'],
            ['Pilih **Uang pas**, **QRIS**, atau **Tunai…**. Transaksinya tersimpan di HP ini.', 'offline-bayar'],
            ['Begitu internet kembali, transaksi terkirim sendiri. Ketuk **belum terkirim** untuk melihat yang masih menunggu.', 'offline-antrean'],
        ], array_filter([
            'Jangan keluar akun atau menghapus data browser sebelum semua '.($fnb ? 'pesanan' : 'transaksi').' terkirim.',
            $fnb ? null : 'Buka halaman Kasir sekali saat ada internet, supaya daftar barangnya tersimpan di HP.',
        ]));

        return $topics;
    }

    private static function receipt(Tenant $tenant, bool $fnb, bool $manage, bool $owner): array
    {
        $open = match (true) {
            ! $fnb => ['Ketuk **Riwayat** (ikon jam) di samping kolom cari layar Kasir, lalu pilih transaksinya.'.($manage ? ' Bisa juga dari Beranda dan Laporan.' : ''), 'jual-riwayat'],
            $manage => ['Buka transaksinya dari **Beranda** atau **Laporan**.', 'laporan-transaksi'],
            // Kasir warung tidak punya daftar transaksi: struknya dari pop-up setelah bayar
            default => ['Begitu pembayaran tersimpan, ketuk **Cetak** untuk struk kertas atau **Kirim WA** untuk pesan WhatsApp.', 'kasir-selesai'],
        };
        $detail = ! $fnb || $manage;

        return self::topic('receipt', $detail ? 'Cetak & kirim struk atau invoice' : 'Cetak & kirim struk', 'receipt',
            $detail ? 'Struk kertas, pesan WhatsApp, gambar, atau invoice rapi untuk pelanggan.' : 'Struk kertas atau pesan WhatsApp, langsung setelah pembayaran.', [
                $open,
                ...($detail ? [
                    ['**Cetak** untuk struk kertas 58 atau 80 mm. Di Android bisa langsung ke printer Bluetooth lewat aplikasi RawBT.', 'detail-cetak'],
                    ['**WA** mengirim rincian struk sebagai pesan WhatsApp.', 'detail-wa'],
                    ['**Gambar** (di layar lebar tertulis **Bagikan gambar**) mengirim struk sebagai foto lewat menu bagikan HP.', 'detail-gambar'],
                    ['**Invoice** berisi nama pelanggan, status lunas, dan sisa tagihan.', 'detail-invoice'],
                    ['Dari halaman invoice, pilih **Bagikan Gambar** atau **Bagikan PDF**, atau cetak di kertas A5.', 'invoice-bagikan'],
                    ['Pesanan dikirim? Isi jadwal dan status kirimnya di **Pengiriman & catatan**. Ikut tampil di invoice.', 'detail-kirim'],
                ] : []),
            ], [
                $owner ? 'Logo, ukuran kertas, dan info yang dicetak diatur di **Lainnya › Tampilan Struk & Invoice**.' : null,
                $fnb && ! $manage ? 'Struk transaksi lama bisa dibuka pemilik atau admin dari Beranda dan Laporan.' : null,
                'Di Android, pilih **Dialog cetak** atau **Printer Bluetooth** di halaman cetak struk. Pilihannya diingat di HP itu.',
            ]);
    }

    // ===== Barang / menu & stok =====

    private static function catalog(Tenant $tenant, bool $fnb): array
    {
        [$item, $Item] = self::words($tenant);

        $topics = [
            self::topic('products', 'Tambah & ubah '.$item, $fnb ? 'utensils' : 'package', 'Semua '.$item.' yang dijual dikelola di halaman '.$Item.'.', [
                ['Buka **'.$Item.'**, lalu ketuk **Tambah**.', 'barang-tambah'],
                [$fnb ? 'Isi nama, harga beli, dan harga jualnya. Foto, kategori, dan pilihan (level, topping) boleh menyusul.' : 'Isi nama, harga beli, harga jual, dan stoknya. Foto, barcode, dan kategori boleh menyusul.', 'barang-isi'],
                [$fnb ? 'Harga berubah? Ketuk menunya di daftar untuk mengubah.' : 'Harga berubah? Ketuk ikon pensil di baris barangnya.', 'barang-ubah'],
                $fnb ? null : ['Barang datang sedikit? Ketuk tombol **+** di barisnya untuk menambah atau mengurangi stok tanpa membuka form.', 'barang-stok'],
            ], [$fnb
                ? 'Belum tahu harga belinya? Biarkan 0 dulu. Begitu resepnya diisi, modalnya terhitung sendiri dari bahan.'
                : 'Kartu **Stok Menipis** dan **Stok Habis** di atas daftar menampilkan barang yang perlu direstok.'],
                ['products', 'Buka '.$Item], 'products'),
            self::topic('import', 'Import '.$item.' dari Excel', 'layers', 'Punya daftar '.$item.' di Excel? Masukkan sekaligus, tidak perlu ketik satu per satu.', [
                ['Di halaman **'.$Item.'**, ketuk **Import**.', 'import-tombol'],
                ['Unduh contoh filenya, lalu isi di Excel atau Google Sheets. Satu baris untuk satu '.$item.'.', 'import-contoh'],
                ['Simpan filenya, lalu unggah di sini. Dari Google Sheets: **File › Download › Microsoft Excel**. Baris yang salah isi langsung disebutkan.', 'import-unggah'],
            ], ['Harga boleh ditulis **3500** atau **3.500**. Barcode dan kategori boleh dikosongkan.'],
                ['products.import', 'Buka Import']),
        ];

        if (BusinessType::allows('menu_options', $tenant) && $fnb) {
            $topics[] = self::topic('options', 'Level, ukuran & topping', 'flame', 'Pilihan yang ditanyakan kasir saat menu dipesan, lengkap dengan tambahan harganya.', [
                ['Buka **Katalog › Pilihan menu**, lalu ketuk **Grup baru**.', 'opsi-grup'],
                ['Isi nama grup, lalu daftar pilihannya. Topping berbayar? Isi tambahan harganya.', 'opsi-isi'],
                ['Pasang grupnya di form menu. Satu grup bisa dipakai banyak menu.', 'opsi-pasang'],
            ], ['Jual seblak atau prasmanan? Ubah kategorinya menjadi **Prasmanan**: isinya dipilih satu per satu ke dalam mangkuk.'],
                ['menu.options', 'Buka Pilihan menu']);
        }
        if (BusinessType::allows('channel_prices', $tenant) && $fnb) {
            $topics[] = self::topic('channels', 'Harga GoFood, GrabFood & ShopeeFood', 'truck', 'Naikkan harga ojol sekali saja. Kasir tidak perlu menghitung komisinya.', [
                ['Buka **Katalog › Harga ojol**, aktifkan layanannya, lalu isi berapa persen harganya naik.', 'ojol-naik'],
                ['Di Kasir, pilih **Ojol** lalu layanannya. Harga menu langsung menyesuaikan.', 'ojol-kasir'],
            ], ['Komisi ojol biasanya sekitar 20%. Supaya hasil bersihnya sama, naikkan sekitar **25%**.'],
                ['menu.channels', 'Buka Harga ojol']);
        }

        if (! $fnb && BusinessType::allows('purchases', $tenant)) {
            $topics[] = self::topic('stock', 'Restok & stok opname', 'clipboard', 'Catat barang masuk dari supplier, lalu cocokkan stok di sistem dengan stok di rak.', [
                ['**Pembelian**: catat restok dari supplier. Stok bertambah dan harga beli ikut diperbarui.', 'stok-pembelian', 'purchases'],
                ['**Stok Opname**: hitung stok di rak dan isi angkanya; selisihnya dengan sistem langsung terlihat. Barang yang kotaknya masih kosong tidak diubah stoknya.', 'stok-opname', 'opname'],
                ['**Riwayat Stok**: semua stok masuk dan keluar, lengkap dengan penyebabnya.', 'stok-riwayat', 'reports.stock'],
            ], ['Ketiganya ada di menu **Lainnya**.'], ['purchases', 'Buka Pembelian'], null, self::locked($tenant, 'stock_tools'));
        }
        if (! $fnb && BusinessType::allows('visual_scan', $tenant)) {
            $topics[] = self::topic('visual', 'Kenali barang dari kamera', 'camera', 'Untuk barang tanpa barcode: kamera HP menebak barangnya.', [
                ['Di halaman **Barang**, ketuk ikon kamera pada barangnya, tekan **Mulai rekam**, lalu putar barang pelan-pelan. Cukup sekali untuk tiap barang.', 'kamera-ajari'],
                ['Di layar Jual, ketuk ikon kamera, pilih tab **Barang**, lalu tekan **Kenali**.', 'jual-kamera'],
            ], ['Pilih tebakan yang benar. Pilihan itu diingat, jadi makin sering dipakai makin tepat.'],
                ['products', 'Buka Barang'], null, self::locked($tenant, 'visual_scan'));
        }

        return $topics;
    }

    // ===== Bahan & dapur (warung) =====

    private static function kitchen(Tenant $tenant, bool $manage): array
    {
        $topics = [];

        if ($manage && BusinessType::allows('recipes', $tenant)) {
            $topics[] = self::topic('recipes', 'Resep & modal per porsi', 'notebook', 'Isi takaran bahan tiap menu. Modal (HPP) dan stok bahan dihitung otomatis.', [
                ['Buka **Bahan & resep › Resep & HPP**. Belum punya resep? Ketuk **Isi dari contoh**, takarannya sudah diperkirakan.', 'resep-contoh'],
                ['Ketuk menunya untuk menyesuaikan takaran. Bisa pakai gram, atau takaran dapur seperti sendok, centong, dan gelas.', 'resep-takaran'],
                ['Modal per porsi langsung kelihatan, dan stok bahan berkurang sendiri tiap menu terjual.', 'resep-modal'],
            ], ['Takaran boleh ditulis **1/2** atau **1,5**.', 'Harga bahan berubah? Semua menu yang memakainya ikut dihitung ulang.'],
                ['fnb.ingredients', 'Buka Bahan & resep']);
            $topics[] = self::topic('ingredients', 'Bahan, isi kemasan & takaran', 'package', 'Beli es satu kantong isinya berapa gelas? Cukup diisi sekali.', [
                ['Di **Bahan & resep › Bahan**, ketuk **+ Bahan**, lalu pilih dari daftar. Satuan dan takarannya terisi sendiri.', 'bahan-tambah'],
                ['Isi harga dan isi satu kemasan seperti saat belanja, misalnya es batu satu kantong isi 10 kg.', 'bahan-kemasan'],
                ['Cocokkan takaran dapurnya: satu gelas, centong, atau sendok itu berapa gram di warungmu.', 'bahan-takaran'],
                ['Sehabis belanja, ketuk **+ Stok** lalu isi jumlah kemasannya.', 'bahan-stok'],
                ['Sisa di dapur berbeda dengan catatan? Ketuk **Hitung**, lalu isi sisa yang sebenarnya.', 'bahan-hitung'],
            ], ['Bahan yang tinggal sedikit diberi tanda **Hampir habis**, jadi ketahuan sebelum belanja.'],
                ['fnb.ingredients', 'Buka Bahan & resep']);
            $topics[] = self::topic('packaging', 'Cup, kotak & kantong bungkus', 'gift', 'Cup plastik, kotak makan, sedotan, dan kresek ikut dihitung stok dan biayanya.', [
                ['Di **Bahan & resep › Kemasan**, ketuk **+ Kemasan**, lalu pilih kemasannya.', 'kemasan-tambah'],
                ['Di resep menu, pasang kemasannya: **Saat dibungkus** saja, atau **Selalu**.', 'kemasan-resep'],
                ['Kantong kresek dihitung per pesanan, bukan per menu. Atur di **Tiap pesanan bungkus**.', 'kemasan-pesanan'],
            ], ['Kemasan **Saat dibungkus** hanya berkurang kalau kasir memilih **Bungkus** atau **Ojol**.'],
                ['fnb.ingredients', 'Buka Bahan & resep']);
            $topics[] = self::topic('shopping', 'Belanja & hitung sisa bahan', 'cart', 'Catat belanja harian, lalu cocokkan sisa bahan saat warung tutup.', [
                ['**Belanja & pesanan**: catat belanja di pasar atau pesanan ke supplier. Stok dan harga bahan ikut diperbarui.', 'belanja-catat', 'fnb.purchases'],
                ['**Gudang & dapur**: pisahkan stok cadangan di gudang dari bahan yang sedang dipakai. Isi gudang tidak cocok? Ketuk **Hitung**.', 'belanja-gudang', 'fnb.storeroom'],
                ['**Hitung sisa**: isi sisa bahan saat tutup. Bahan yang susut atau terbuang langsung ketahuan.', 'belanja-sisa', 'fnb.counts'],
            ], ['Ketiganya ada di menu **Stok**: ketuk tombol menu di kiri atas (HP) atau lihat di samping kiri (komputer).'],
                ['fnb.purchases', 'Buka Belanja'], null, self::locked($tenant, 'ingredient_purchases'));
        }
        if ($manage && BusinessType::allows('tables', $tenant)) {
            $topics[] = self::topic('tables', 'Denah meja & QR pesan sendiri', 'layers', 'Susun meja sesuai letaknya, lalu biarkan tamu memesan sendiri lewat QR.', [
                ['Buka **Meja & tagihan › Atur denah**, tambah meja, lalu seret ke letaknya.', 'meja-atur'],
                ['Ketuk meja untuk mengubah nama, jumlah kursi, dan bentuknya.', 'meja-ubah'],
                ['Ketuk **Cetak semua QR**, lalu tempel di meja. Tamu scan, pilih menu, dan pesanannya masuk ke dapur.', 'meja-qr'],
            ], [
                'QR pesan dari meja ada di paket berbayar. Denah dan **bayar nanti** tersedia di semua paket.',
                'Warung sudah tutup? Ketuk **Tutup** di bagian "Pesan dari meja" pada halaman Meja & Tagihan, supaya QR di meja tidak bisa dipakai memesan.',
                'Tamu mau pesan tempat? Catat lewat tombol **Reservasi** di halaman Meja & Tagihan.',
            ], ['fnb.tables.manage', 'Atur meja']);
        }
        if (BusinessType::allows('order_board', $tenant)) {
            $topics[] = self::topic('orders', 'Papan pesanan dapur', 'flame', 'Dapur melihat pesanan yang harus disiapkan, urut dari yang paling lama.', [
                ['Buka **'.($manage ? 'Papan pesanan' : 'Pesanan').'** di HP atau tablet dapur. Isi pesanan dan catatannya langsung terbaca.', 'pesanan-papan'],
                ['Ketuk **Mulai masak**, **Siap**, lalu **Sudah diantar** sesuai kondisinya.', 'pesanan-tombol'],
            ], [
                'Pesanan baru muncul sendiri, halamannya tidak perlu dimuat ulang. Pesanan dari meja juga berbunyi di halaman lain.',
                'Salah ketuk **Sudah diantar**? Buka **Baru selesai diantar** di bawah papan, lalu ketuk **Kembalikan**.',
            ],
                ['fnb.orders', 'Buka Papan pesanan']);
        }

        return $topics;
    }

    // ===== Laporan =====

    private static function reports(Tenant $tenant, bool $owner): array
    {
        [$item,, $store] = self::words($tenant);
        $fnb = BusinessType::isFnb($tenant);

        return array_values(array_filter([
            self::topic('reports', 'Penjualan & laba', 'chart', 'Omzet, laba, dan '.$item.' terlaris untuk periode yang dipilih.', [
                ['Buka **Laporan**, lalu pilih **Hari ini**, **Minggu ini**, atau **Bulan ini**.', 'laporan-periode'],
                ['Ketuk transaksi di daftar untuk melihat rinciannya.', 'laporan-transaksi'],
                ['Ketuk **Unduh** untuk file Excel pembukuan, atau cetak / PDF untuk arsip.', 'laporan-unduh'],
            ], [
                'Laba dihitung dari harga jual dikurangi '.($fnb ? 'modal per porsi (HPP). Lengkapi resepnya' : 'harga beli. Isi harga beli barang').' supaya labanya tepat.',
                '**Catatan perubahan** menampilkan siapa yang mengubah harga, stok, atau membatalkan transaksi.',
            ], ['reports', 'Buka Laporan']),
            $owner ? self::topic('analysis', 'Analisa usaha', 'trend-up', 'Laba bersih setelah semua biaya, kapan modal kembali, dan saran yang bisa langsung dikerjakan.', [
                ['Buka **Laporan**, lalu ketuk **Analisa usaha**.', 'analisa-buka'],
                ['Ketuk **Biaya & modal**.', 'analisa-biaya'],
                ['Isi sewa, gaji, dan listrik. Kosongkan yang tidak ada. Cukup sekali, bulan berikutnya ikut memakai angka itu.', 'analisa-isi'],
                ['Isi **Modal awal** untuk tahu kapan modalnya kembali, lalu ketuk **Simpan**.', 'analisa-modal'],
                ['Baca **Hasilnya**: untung atau rugi, dan jam paling ramai.', 'analisa-hasil'],
                ['Lihat **Saran** di bawahnya, misalnya '.$item.' yang untungnya tipis.', 'analisa-saran'],
            ], [
                $fnb ? 'Belanja bahan dan potongan ojol tidak perlu ditulis di biaya. Keduanya sudah dihitung sendiri.' : 'Kulakan tidak perlu ditulis di biaya. Sudah dihitung dari harga modal barang yang terjual.',
                'Angkanya setepat data yang diisi. Lengkapi '.($fnb ? 'resep atau harga modal' : 'harga modal').' tiap '.$item.' supaya labanya benar.',
                'Biaya yang diubah bulan ini tidak mengubah bulan-bulan sebelumnya.',
                'Punya beberapa '.$store.'? Biaya diisi dan dihitung untuk tiap '.$store.'.',
            ], ['reports.analysis', 'Buka Analisa usaha'], null, self::locked($tenant, 'business_analysis')) : null,
        ]));
    }

    // ===== Tim & akun =====

    private static function account(Tenant $tenant): array
    {
        [$item, , $store, $Store] = self::words($tenant);

        return [
            self::topic('profile', 'Profil, logo & tampilan struk', 'store', 'Nama, logo, dan alamat yang dilihat pelanggan di struk dan invoice.', [
                ['Buka **Lainnya › Pengaturan '.$Store.'**, lalu ketuk **Unggah logo**.', 'profil-logo'],
                ['Isi nama, alamat, dan nomor HP '.$store.', lalu ketuk **Simpan**.', 'profil-isi'],
                ['Ukuran kertas, QR, dan info lain diatur di **Tampilan Struk & Invoice**. Pratinjaunya langsung berubah.', 'struk-pratinjau'],
            ], [self::locked($tenant, 'custom_receipt') ? 'Logo di struk dan invoice tersedia di '.PlanLimits::label().'.' : 'Logonya cukup diunggah sekali, lalu dipakai di struk dan invoice. Mau logo lain khusus struk? Ganti di **Tampilan Struk & Invoice**.'],
                ['more.settings', 'Buka Pengaturan']),
            self::topic('staff', 'Tambah kasir & admin', 'user-plus', 'Buat akun untuk karyawan. Tiap orang masuk dengan akunnya sendiri.', [
                ['Buka **Lainnya › Kasir & Admin**, lalu ketuk **+ Tambah**.', 'pengguna-tambah'],
                ['Pilih perannya. **Kasir** hanya melihat layar jualan dan shift. **Admin Toko** juga mengelola '.$item.', stok, pelanggan, dan laporan.', 'pengguna-peran'],
                ['Isi nama, email, dan kata sandinya. Karyawan masuk dengan email itu di HP-nya sendiri.', 'pengguna-isi'],
            ], ['Pengaturan '.$store.', struk, karyawan, dan paket hanya bisa diubah pemilik.'],
                ['more.users', 'Buka Kasir & Admin'], null, PlanLimits::limit($tenant, 'kasir') === 0 && PlanLimits::limit($tenant, 'admin') === 0),
            self::topic('plan', 'Paket langganan', 'card', 'Lihat paket aktif, masa berlaku, dan fitur yang terbuka.', [
                ['Buka **Lainnya › Paket Langganan** untuk melihat paket aktif dan masa berlakunya.', 'paket-aktif'],
                ['Perpanjang atau naik paket dari halaman yang sama, lalu bayar lewat QRIS atau metode lain.', 'paket-bayar'],
            ], [
                'Menu bergambar gembok berarti fiturnya ada di paket berbayar.',
                'Saat paket habis, data penjualan tetap aman dan bisa diunduh.',
            ], ['more.plan', 'Buka Paket']),
        ];
    }
}

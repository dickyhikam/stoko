<?php

namespace App\Support;

use App\Models\Tenant;

/**
 * Isi halaman Lainnya › Panduan: cara pakai per topik, disesuaikan jenis usaha (toko / warung),
 * peran (owner / admin / kasir), dan paket (fitur berbayar diberi tanda).
 * Teks harus sama dengan yang tertulis di layar: kalau label tombol berubah, ubah juga di sini.
 */
class GuideTopics
{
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
     * @return list<array{key: string, title: string, topics: list<array{key: string, title: string, icon: string, summary: string, steps: list<string>, tips: list<string>, link: ?array{route: string, label: string}, tour: ?string, locked: bool}>}>
     */
    public static function sections(Tenant $tenant, ?string $role): array
    {
        $fnb = BusinessType::of($tenant) === 'fnb';
        $manage = in_array($role, ['owner', 'admin'], true);
        $owner = $role === 'owner';
        $item = mb_strtolower(BusinessType::term('product', $tenant));
        $Item = BusinessType::term('product', $tenant);
        $store = mb_strtolower(BusinessType::term('store', $tenant));
        $sell = CashierMode::sellRoute($tenant);
        $sellLabel = $fnb ? 'Kasir' : 'Jual';
        $locked = fn (string $feature) => ! PlanLimits::can($tenant, $feature);

        $t = fn (string $key, string $title, string $icon, string $summary, array $steps, array $tips = [], ?array $link = null, ?string $tour = null, bool $locked = false) => compact('key', 'title', 'icon', 'summary', 'steps', 'tips', 'link', 'tour', 'locked');

        $sections = [];

        // ===== Mulai =====
        $start = [];
        if ($owner) {
            $start[] = $t('start', 'Langkah pertama', 'sparkles',
                'Urutan menyiapkan '.$store.' supaya siap dipakai jualan.',
                array_map(fn ($s) => $s['title'].': '.$s['desc'], Guide::steps($tenant)),
                ['Daftar yang sama ada di Beranda ("Mulai di sini") dan tercentang sendiri begitu langkahnya selesai.',
                    'Isi juga Pengaturan '.$store.' (nama, alamat, nomor WA): ikut tampil di struk dan invoice.'],
                ['route' => 'dashboard', 'label' => 'Buka Beranda']);
        }
        $start[] = $t('nav', 'Kenali menu aplikasi', 'compass',
            'Di HP, menu utama ada di bar bawah layar. Di komputer, menu ada di samping kiri.',
            array_values(array_filter([
                'Beranda: ringkasan penjualan hari ini dan grafik 7 hari.',
                $sellLabel.': layar kasir untuk mencatat transaksi.',
                $manage ? $Item.': daftar '.$item.', harga, dan stok.' : null,
                $manage ? 'Laporan: penjualan dan laba, bisa diunduh untuk pembukuan.' : null,
                'Lainnya: pengaturan, pelanggan, panduan ini, dan Bantuan.',
            ])),
            ['Di komputer, tekan ⌘K / Ctrl+K untuk mencari menu.'],
            null, 'home');
        $sections[] = ['key' => 'start', 'title' => 'Mulai', 'topics' => $start];

        // ===== Jualan =====
        $selling = [];
        $selling[] = $fnb
            ? $t('sell', 'Mencatat pesanan', 'cart', 'Dari layar Kasir: pilih menu, pilih jenis pesanan, lalu bayar.', [
                'Buka Kasir. Ketik nama menu di kolom cari, atau ketuk menunya langsung.',
                'Ketuk menu untuk menambah ke pesanan, ketuk lagi untuk menambah jumlah. Menu yang punya pilihan (level, topping) menanyakan pilihannya dulu.',
                'Pilih Makan di sini atau Bungkus.',
                'Bayar dengan uang pas, tunai, atau QRIS. Untuk tagihan meja, pilih "Simpan, bayar nanti".',
            ], ['Di HP, pesanan muncul di bar bawah layar. Ketuk untuk membukanya.'], ['route' => $sell, 'label' => 'Buka Kasir'], 'fnb_cashier')
            : $t('sell', 'Mencatat penjualan', 'cart', 'Dari layar Jual: cari barang, masukkan ke keranjang, lalu bayar.', [
                'Buka Jual. Ketik nama barang atau scan barcode: scanner USB/Bluetooth langsung terbaca, tombol kamera untuk scan pakai HP.',
                'Ketuk barang untuk memasukkan ke keranjang, ketuk lagi untuk menambah jumlah.',
                'Buka pesanan (di HP lewat tombol Bayar di bawah layar). Pilih pelanggan bila perlu.',
                'Pilih cara bayar, isi uang diterima, lalu proses. Kembalian dihitung otomatis.',
            ], ['Tombol Riwayat di layar Jual membuka transaksi terakhir.'], ['route' => $sell, 'label' => 'Buka Jual'], 'pos');

        $selling[] = $t('receipt', 'Cetak & kirim struk atau invoice', 'receipt',
            'Setiap transaksi punya halaman detail. Dari sana struk bisa dicetak atau dikirim ke pelanggan.', [
                'Buka transaksinya: dari Riwayat di layar jual, daftar transaksi di Beranda, atau Laporan.',
                'Cetak: struk thermal 58/80 mm. Di Android bisa langsung ke printer Bluetooth lewat aplikasi RawBT.',
                'WA: kirim rincian struk sebagai pesan WhatsApp.',
                'Bagikan gambar: struk sebagai foto, lewat menu bagikan HP.',
                'Invoice: tagihan rapi berisi nama pelanggan, status lunas, dan sisa tagihan. Bisa dibagikan sebagai gambar atau PDF, atau dicetak A5.',
            ], array_values(array_filter([
                $owner ? 'Logo, alamat, ukuran kertas, dan QR di bawah struk diatur di Lainnya › Tampilan Struk.' : null,
                'Di Android, pilih "Dialog cetak" atau "Printer Bluetooth" di halaman cetak struk. Pilihannya diingat di HP itu.',
            ])));

        if ($manage) {
            $selling[] = $t('payments', 'Terima QRIS & transfer', 'wallet',
                'Pasang QRIS dan rekening '.$store.' supaya kasir bisa menerima pembayaran non-tunai.', [
                    'Buka Lainnya › Metode Pembayaran.',
                    'Nyalakan metode yang dipakai (QRIS, transfer, kartu).',
                    'Untuk QRIS, unggah gambar QRIS '.$store.'. Untuk transfer, isi bank atau e-wallet dan nomor rekeningnya.',
                ], [], ['route' => 'more.payments', 'label' => 'Atur metode bayar']);
        }

        $selling[] = $t('debt', 'Hutang pelanggan', 'notebook',
            'Pelanggan boleh bayar kurang atau bayar nanti, sisanya tercatat sebagai hutang atas namanya.', array_values(array_filter([
                'Saat bayar, pilih pelanggan terlebih dulu (atau tambah pelanggan baru).',
                'Isi uang yang dibayar meski kurang dari total. Sisanya otomatis menjadi hutang.',
                $manage ? 'Saat pelanggan melunasi, buka Pelanggan › nama pelanggan › Catat Pembayaran.' : 'Pelunasan dicatat oleh pemilik atau admin di menu Pelanggan.',
            ])), ['Invoice transaksi berhutang menampilkan status BELUM LUNAS dan sisa tagihannya.'],
            $manage ? ['route' => 'customers', 'label' => 'Buka Pelanggan'] : null, null, $locked('customer_debt'));

        $selling[] = $t('shift', 'Shift kasir', 'clock',
            'Catat uang awal di laci saat mulai, lalu cocokkan saat tutup. Selisih langsung kelihatan.', [
                'Buka menu Shift kasir, isi uang awal di laci (modal kembalian), lalu buka shift.',
                'Jualan seperti biasa. Semua transaksi tercatat di shift yang sedang berjalan.',
                'Saat selesai, tutup shift dan isi uang yang ada di laci. Tosellba menghitung berapa yang seharusnya ada.',
            ], ['Kasir otomatis keluar setelah tutup shift, supaya HP di meja kasir tidak dipakai orang lain.'],
            ['route' => 'shifts', 'label' => 'Buka Shift kasir']);

        if ($manage) {
            $selling[] = $t('void', 'Membatalkan transaksi', 'ban',
                'Transaksi yang salah bisa dibatalkan oleh pemilik atau admin. Tidak dihapus, tetap tercatat dengan alasannya.', [
                    'Buka detail transaksinya.',
                    'Ketuk Batalkan Transaksi, isi alasan, lalu konfirmasi.',
                    'Stok '.$item.' dikembalikan dan transaksi tidak dihitung di laporan.',
                ], ['Siapa yang membatalkan dan kapan tercatat di Laporan › Catatan Perubahan.']);
        }

        if ($fnb) {
            $selling[] = $t('offline', 'Internet putus saat jualan', 'wifi-off',
                'Kasir warung tetap bisa mencatat pesanan walau internet mati.', [
                    'Saat offline, label "Offline" muncul di layar Kasir.',
                    'Pesanan tetap bisa dibuat dan tersimpan di HP.',
                    'Begitu internet kembali, pesanan terkirim otomatis. Jumlah yang belum terkirim tampil di atas layar.',
                ], ['Jangan keluar akun atau hapus data browser sebelum semua pesanan terkirim.']);
        }
        $sections[] = ['key' => 'selling', 'title' => 'Jualan', 'topics' => $selling];

        // ===== Barang / menu & stok =====
        if ($manage) {
            $catalog = [
                $t('products', 'Tambah & ubah '.$item, $fnb ? 'utensils' : 'package',
                    'Semua '.$item.' yang dijual dikelola di halaman '.$Item.'.', [
                        'Buka '.$Item.', ketuk Tambah.',
                        'Isi nama, harga beli, harga jual, dan stok. Foto dan kategori boleh menyusul.',
                        'Ketuk nama '.$item.' untuk mengubahnya. Tombol + di tiap baris untuk menambah atau mengurangi stok tanpa membuka form.',
                    ], ['Kartu stok menipis/habis di atas daftar menampilkan '.$item.' yang perlu direstok.'],
                    ['route' => 'products', 'label' => 'Buka '.$Item], 'products'),
                $t('import', 'Import '.$item.' dari Excel', 'layers',
                    'Punya daftar '.$item.' di spreadsheet? Masukkan sekaligus, tidak perlu ketik satu per satu.', [
                        'Buka '.$Item.' › Import, lalu unduh contoh file.',
                        'Isi kolomnya di Excel atau Google Sheets: nama, barcode, satuan, harga beli, harga jual, stok, stok minimum, kategori.',
                        'Simpan sebagai CSV (File › Simpan sebagai › CSV), lalu unggah.',
                    ], ['Barcode boleh dikosongkan untuk '.$item.' tanpa barcode.'],
                    ['route' => 'products.import', 'label' => 'Buka Import']),
            ];

            if (! $fnb && BusinessType::allows('purchases', $tenant)) {
                $catalog[] = $t('stock', 'Restok & stok opname', 'clipboard',
                    'Catat barang masuk dari supplier dan cocokkan stok di sistem dengan stok di rak.', [
                        'Pembelian: catat restok dari supplier. Stok bertambah dan harga beli ikut diperbarui.',
                        'Stok Opname: hitung stok fisik, masukkan angkanya, dan lihat selisihnya dengan sistem.',
                        'Riwayat Stok: semua pergerakan stok masuk dan keluar, lengkap dengan penyebabnya.',
                    ], [], ['route' => 'purchases', 'label' => 'Buka Pembelian'], null, $locked('stock_tools'));
            }
            if (! $fnb && BusinessType::allows('visual_scan', $tenant)) {
                $catalog[] = $t('visual', 'Kenali barang dari kamera', 'camera',
                    'Untuk barang tanpa barcode: kamera HP menebak barangnya.', [
                        'Ajari kamera sekali: di halaman Barang, ketuk ikon kamera pada barangnya, tekan Mulai rekam, lalu putar barang pelan-pelan beberapa detik.',
                        'Di layar jual, ketuk tombol kamera di sebelah kolom cari, pilih tab Barang, lalu tekan Kenali.',
                        'Pilih tebakan yang benar. Pilihan itu ikut diingat, jadi makin sering dipakai makin akurat.',
                    ], [], ['route' => 'products', 'label' => 'Buka Barang'], null, $locked('visual_scan'));
            }
            $sections[] = ['key' => 'catalog', 'title' => $Item.' & stok', 'topics' => $catalog];
        }

        // ===== Warung =====
        if ($fnb && $manage) {
            $warung = [];
            if (BusinessType::allows('recipes', $tenant)) {
                $warung[] = $t('recipes', 'Bahan & resep', 'notebook',
                    'Isi takaran bahan per porsi: HPP menu dan stok bahan dihitung otomatis setiap ada pesanan.', [
                        'Buka Bahan & resep, tambah bahan beserta satuannya.',
                        'Pilih menu, isi takaran tiap bahan untuk satu porsi.',
                        'Setiap pesanan terjual, stok bahan berkurang sesuai resep.',
                    ], [], ['route' => 'fnb.ingredients', 'label' => 'Buka Bahan & resep']);
            }
            if (BusinessType::allows('tables', $tenant)) {
                $warung[] = $t('tables', 'Meja, tagihan & QR pesan dari meja', 'layers',
                    'Susun denah meja, simpan tagihan per meja, dan biarkan tamu memesan sendiri lewat QR.', [
                        'Buka Meja › Atur, susun meja sesuai warung.',
                        'Di Kasir, pilih "Simpan, bayar nanti" untuk menaruh pesanan di tagihan meja. Bayar saat tamu selesai.',
                        'Cetak QR tiap meja. Tamu memindai QR, memilih menu, dan pesanannya masuk ke papan pesanan.',
                    ], ['QR pesan dari meja hanya ada di paket berbayar. Meja dan bayar nanti tersedia di semua paket.'],
                    ['route' => 'fnb.tables.manage', 'label' => 'Atur meja']);
            }
            if (BusinessType::allows('order_board', $tenant)) {
                $warung[] = $t('orders', 'Papan pesanan dapur', 'flame',
                    'Dapur melihat pesanan yang harus disiapkan, urut dari yang paling lama.', [
                        'Buka Papan pesanan di HP atau tablet dapur.',
                        'Ketuk tombol di kartu pesanan untuk memindahkan statusnya: Menunggu, Dimasak, Siap diantar, Selesai.',
                    ], [], ['route' => 'fnb.orders', 'label' => 'Buka Papan pesanan']);
            }
            if ($warung) {
                $sections[] = ['key' => 'warung', 'title' => 'Warung', 'topics' => $warung];
            }
        }

        // ===== Laporan =====
        if ($manage) {
            $sections[] = ['key' => 'reports', 'title' => 'Laporan', 'topics' => [
                $t('reports', 'Penjualan & laba', 'chart',
                    'Omzet, laba, dan '.$item.' terlaris untuk periode yang dipilih.', [
                        'Buka Laporan, pilih periode: hari ini, minggu ini, atau bulan ini.',
                        'Ketuk transaksi di daftar untuk melihat rinciannya.',
                        'Unduh Excel untuk pembukuan, atau Cetak / PDF untuk arsip.',
                    ], ['Laba dihitung dari harga jual dikurangi harga beli. Isi harga beli '.$item.' supaya labanya tepat.',
                        'Catatan Perubahan mencatat siapa yang mengubah harga, stok, atau membatalkan transaksi.'],
                    ['route' => 'reports', 'label' => 'Buka Laporan']),
            ]];
        }

        // ===== Tim & akun =====
        if ($owner) {
            $sections[] = ['key' => 'account', 'title' => 'Tim & akun', 'topics' => [
                $t('staff', 'Tambah kasir & admin', 'user-plus',
                    'Buat akun untuk karyawan. Tiap orang masuk dengan akunnya sendiri.', [
                        'Buka Lainnya › Kasir & Admin, lalu tambah pengguna.',
                        'Kasir: Beranda, layar jualan, shift kasir, dan struk.',
                        'Admin: seperti kasir, ditambah kelola '.$item.', stok, pelanggan, dan laporan.',
                        'Pengaturan '.$store.', struk, kasir, dan paket hanya bisa diubah pemilik.',
                    ], ['Jumlah kasir dan admin mengikuti paket langganan.'],
                    ['route' => 'more.users', 'label' => 'Buka Kasir & Admin']),
                $t('plan', 'Paket langganan', 'card',
                    'Lihat paket aktif, masa berlaku, dan fitur yang terbuka.', [
                        'Buka Lainnya › Paket Langganan.',
                        'Pilih paket, lalu bayar lewat QRIS atau metode lain yang tersedia.',
                        'Fitur bergembok di menu berarti ada di paket yang lebih lengkap.',
                    ], ['Saat paket habis, data penjualan tetap aman dan bisa diunduh.'],
                    ['route' => 'more.plan', 'label' => 'Buka Paket']),
            ]];
        }

        return $sections;
    }
}

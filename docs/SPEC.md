# Spec: Tosellba (evolusi dari Stoko)

> Status: **DRAFT, menunggu review.** Dibuat 2026-10-27.
> Dokumen ini hidup: kalau ada keputusan yang berubah, ubah spec dulu, baru kodenya.

---

## 0. Asumsi

Bagian ini berisi hal yang saya anggap benar. **Koreksi sekarang** kalau ada yang salah, karena semua bagian di bawah dibangun di atas asumsi ini.

1. **Stoko di-rebrand menjadi Tosellba.** Fitur retail/kelontong Stoko tetap ada dan menjadi jenis usaha pertama (`retail`). Brand "Stoko" tidak dipakai lagi di depan pelanggan.
2. **Satu codebase, beberapa jenis usaha.** Jenis usaha dipilih saat onboarding (`retail`, `fnb`). Jenis usaha menentukan menu, istilah, dan alur kasir yang tampil. Laundry dan cuci motor menyusul sebagai jenis usaha berikutnya, di luar lingkup spec ini.
3. **Target F&B pertama: warung kuliner kecil**, yaitu seblak prasmanan, mie ayam, bakso, geprek, dan es teh/kopi kecil. Bukan kafe atau restoran besar.
4. **Web responsif, mobile-first.** Kasir dipakai di HP Android murah atau tablet, lewat browser. Tidak ada aplikasi native. Mode offline hanya untuk kasir warung (lihat Status implementasi).
5. **Stack tetap seperti Stoko**: Laravel 13 + Livewire 4 (single-file component) + Alpine + Tailwind 3 + MySQL (MAMP). Stack tidak diganti.
6. **Cart kasir F&B berjalan di sisi client (Alpine).** Tap menu atau topping tidak memanggil server. Server hanya dipanggil saat transaksi disimpan. Alasannya, koneksi warung sering lambat. (POS retail Stoko sekarang memanggil server setiap tap. Itu dibiarkan dulu.)
7. **Multi-tenant tetap memakai pola Stoko**: satu database, kolom `tenant_id`, trait `BelongsToTenant`, `TenantContext`, dan middleware `tenant` + `subscription`.
8. **Modul F&B diporting dari Mie Ayam Puas** (`~/Documents/develop/laravel/mie-ayam-puas-pos`): logika order dan status, self-order QR, papan pesanan, dan Reverb. Kodenya ditulis ulang ke pola Livewire + `tenant_id`, bukan disalin mentah.
9. **Folder repo dan nama database (`stoko`) belum diganti** di fase ini. Penggantian nama dilakukan terpisah setelah ada persetujuan (lihat Pertanyaan Terbuka).

---

## Status implementasi

**Fase 0: selesai (2026-10-28)**, kecuali langkah 1 (commit + branch `tosellba`), yang diurus pemilik repo sendiri.

Yang sudah jalan:
- Rebrand teks pengguna Stoko → Tosellba (landing, auth, app, admin, email, `APP_NAME`). `favicon.ico` masih logo lama; `favicon.svg` sudah baru.
- `tenants.business_type` + `config/business_types.php` + `App\Support\BusinessType` (label, istilah Barang/Menu & Toko/Warung, modul per jenis usaha, contoh menu F&B).
- Onboarding: Akun → **Jenis usaha** → Data usaha → Paket. F&B mendapat 3 kategori + 11 contoh menu (modifier menyusul di fase 1).
- Navigasi + middleware `module:*`: tenant F&B tidak melihat dan tidak bisa membuka Supplier, Pembelian, Opname, Riwayat Stok (404).
- `App\Services\SaleService` dipakai POS retail; harga dihitung ulang dari DB.

Penyesuaian dari rencana:
- `products.track_stock` (bagian 5.1) dimajukan ke fase 0, karena contoh menu F&B tanpa stok harus bisa dijual di POS yang ada. `image_path` tetap di fase 1.
- Akun demo F&B: `warung@toko.test` / `password` (Warung Bu Sri).
- Akun demo lengkap di database yang sudah berisi data: `php artisan demo:create` (`owner@demo.test` dkk., Paket Lengkap tanpa tanggal habis). `--fresh` membuat ulang supaya tanggalnya terbaru.
- Jumlah test akhir fase 0: 196 lolos.

**Fase 1: selesai (2026-10-28)**, dengan catatan di bawah.

Yang sudah jalan:
- Skema 5.1 + 5.2: `categories.display_mode`, `products.image_path`, kolom F&B + void di `sales`, `sale_items.note/group_no`, tabel `modifier_groups`, `modifiers`, `product_modifier_group`, `sale_item_modifiers` (snapshot).
- Kelola menu: foto opsional, aktif/nonaktif (tampil di kasir), "Hitung stok", tempel grup pilihan. Halaman **Kategori & Pilihan** (`/menu/pilihan`): kategori biasa/prasmanan + grup pilihan (pilih 1 / boleh banyak, wajib, maks).
- **Kasir F&B** (`/kasir`, menu "Jual" untuk warung): cart di Alpine (`resources/js/fnb-cart.js`), sheet pilihan, catatan per item, Makan di sini/Bungkus + nama/no. meja, bayar Uang pas / QRIS / Tunai nominal lain. Hanya **1 request** saat simpan (dicek lewat tab Network headless).
- Prasmanan: pilih racikan dasar (level, kuah) + tap topping (tahan = kurangi), beberapa mangkuk per transaksi, tersimpan per `group_no`.
- Struk thermal menampilkan pilihan, catatan, mangkuk; tombol **Kirim WA** (`wa.me`).
- Void (owner/admin, wajib alasan): stok barang ber-`track_stock` dikembalikan, hutang pelanggan dihitung ulang, tidak dihitung di dashboard/laporan/panel admin, tetap terlihat di riwayat dengan label VOID.
- Laporan: per metode bayar, per jenis pesanan, menu terlaris. Estimasi untung disembunyikan bila harga modal belum diisi.
- Contoh menu F&B: 4 kategori (termasuk Seblak Prasmanan), 20 menu, 4 grup pilihan.

Kriteria sukses yang sudah dicek: #2 (contoh menu), #3 (1 menu + 2 pilihan + uang pas = 5 tap), #4 (0 request saat mengisi cart), #5 (2 mangkuk tersimpan & tampil benar), #6 (cetak + WA), #7 (void), #8 (test), #9 (360px tanpa scroll horizontal). #1 dan #10 butuh pengecekan manual / uji di warung.

Susulan (2026-10-28):
- **QRIS statis**: owner unggah gambar di Pengaturan; kasir menampilkannya ke pembeli lalu menekan "Sudah dibayar". Kolom baru `tenants.qris_image_path` (disetujui pemilik, ditambahkan ke 5.1).
- Halaman Menu: dikelompokkan per kategori + filter kategori; chip stok/expired disembunyikan untuk warung bila kosong.
- `favicon.ico` sudah logo baru. Nama file template import jadi `template-barang-tosellba.csv`.
- Kriteria #1 dicek: 0 kata "Stoko" di halaman publik dan halaman app (login demo warung).

Admin landing page (2026-10-28):
- Panel super-admin tetap satu project; produksi di subdomain lewat `ADMIN_DOMAIN` (+ `SESSION_DOMAIN=.tosellba.com`). Kosong = `/admin`. Subdomain itu hanya melayani panel: halaman toko yang dibuka di sana (mis. `admin.tosellba.com/beranda`) diarahkan ke `APP_URL` (`KeepStoreOffAdminDomain`, 2026-12-13).
- Menu baru: **Landing** (hero, angka, SEO, harga & promo, tampil/sembunyi testimoni), **FAQ**, **Testimoni** (tulis manual atau link undangan → pelanggan mengisi sendiri dengan persetujuan → admin menyetujui), **Log** aktivitas admin.
- Tabel baru (milik situs, tanpa `tenant_id`): `site_settings`, `faqs`, `testimonials`, `admin_activity_logs`. Isi landing awal jadi nilai bawaan selama belum diubah.

Masih terbuka:
- Kriteria #10 (uji satu hari penuh di warung seblak) — perlu dilakukan langsung.
- Kode mengikuti gaya file yang ada; repo belum diformat Pint secara keseluruhan (Pint akan mengubah banyak file lama).
- Jumlah test sekarang: **225 lolos**.

**Fase 2: selesai (2026-10-29)** — meja, pesan dari meja, papan pesanan, harga ojol.

Keputusan pemilik (2026-10-29): real-time pakai **polling** dulu (Reverb menyusul), QR pakai `endroid/qr-code`, pembayaran pesanan dari meja **dikonfirmasi kasir** (QRIS statis tetap ditandai lunas manual), tabel baru khusus warung memakai awalan `fnb_`.

Yang sudah jalan:
- **Meja opsional** (`/meja/atur`, owner/admin): tambah satu/banyak sekaligus ("Meja 1..N"), ganti nama, aktif/nonaktif, QR baru (mematikan QR lama), hapus (ditolak bila masih ada tagihan). Cetak QR semua meja / satu meja (`/meja/qr`).
- **Kasir F&B**: pilih meja (kalau ada) + tombol **Simpan, bayar nanti** (wajib meja atau nama). Transaksi kasir warung ikut masuk papan pesanan.
- **Meja & tagihan** (`/meja`, semua peran): status meja (kosong / diproses / belum bayar), tagihan tanpa meja, bayar semua tagihan satu meja sekaligus (uang pas / tunai / QRIS), batalkan pesanan yang belum dibayar (kasir boleh, wajib alasan).
- **Pesan dari meja** (`/m/{token}`, tanpa login): menu + pilihan + prasmanan memakai partial yang sama dengan kasir, nama opsional, "Pesanan saya" (hanya pesanan di sesi browser itu) dengan status dapur & lunas, QRIS ditampilkan. Dibatasi 5 pesanan / 10 menit per meja+IP, maks 30 baris & 20 qty per menu. QR lama / meja nonaktif / warung tidak aktif → "Pemesanan tidak tersedia".
- **Papan pesanan** (`/pesanan`, semua peran): Menunggu → Dimasak → Siap diantar → Selesai, polling 5 detik, hanya pesanan hari ini. Badge menu: pesanan dari meja yang menunggu & jumlah tagihan terbuka.
- Tagihan terbuka (`sales.status = open`) tidak dihitung di laporan/dashboard, ditandai "BELUM BAYAR" di riwayat.
- Seeder: Warung Bu Sri punya 9 meja + 4 pesanan berjalan; kasir warung `kasirwarung@toko.test` / `password` (tampil di halaman login).
- **Pesan dari meja khusus paket berbayar** (keputusan pemilik 2026-10-29): fitur paket `self_order` di `config/plans.php` (Lengkap & Trial: aktif, Gratis: mati), bisa diubah per paket dari panel super-admin **Paket & Akses**. Tanpa fitur ini: meja, "bayar nanti", tagihan, dan papan pesanan tetap jalan; QR meja menampilkan "Pemesanan tidak tersedia", cetak QR diarahkan ke halaman Paket.
- **Harga ojol** (`/menu/ojol`, owner/admin): per kanal (GoFood/GrabFood/ShopeeFood) aktif + naik % + dibulatkan ke atas (100/500/1.000), plus harga pas per menu yang menimpa persen. Pilihan (topping/level) ikut naik %. Kasir: tab **Ojol** → harga di layar & cart langsung berubah; simpan tanpa uang (dibayar lewat aplikasi, `payment_method` = kode kanal). Laporan/struk/papan menampilkan nama kanal; dashboard menggabungkan jadi "Ojol".

**Fase 3: selesai sebagian (2026-10-29).**
- **Midtrans Snap** untuk langganan (`MIDTRANS_ENABLED=true` + server key): checkout membuat transaksi Snap lalu pemilik dibawa ke halaman bayar Midtrans (QRIS, e-wallet, VA, kartu). Webhook `POST /billing/midtrans/notification` (tanpa CSRF, cek `signature_key` SHA-512 + nominal), halaman `/billing/selesai` mengecek status ke API Midtrans, `php artisan payments:sync` tiap 10 menit sebagai cadangan webhook dan menutup pending > 24 jam. `markPaid` mengunci baris supaya webhook ganda tidak menambah masa aktif dua kali. Tanpa kunci Midtrans, mode demo lama tetap jalan.
- **Halaman legal**: `/syarat-ketentuan` & `/kebijakan-privasi` (UU PDP 27/2022), ditautkan di footer landing & form daftar. **Isinya draf — wajib ditinjau ahli hukum sebelum produksi.**
- Belum: QRIS dinamis untuk penjualan warung (butuh akun merchant per warung di gateway), pendaftaran PSE Kominfo (proses administratif di luar kode).

**Fase 4: selesai sebagian (2026-10-29).**
- **Shift kasir** (`/shift`, semua peran): buka dengan uang awal, ringkasan berjalan (tunai/QRIS/ojol), tutup dengan uang dihitung → selisih. Dihitung dari `sales.paid_by` + `paid_at` (yang menerima uang & kapan), jadi tagihan bayar-nanti masuk shift kasir yang menerimanya. Owner/admin melihat semua shift; kasir hanya miliknya.
- **Poin member** (retail & warung): diatur di halaman Pelanggan (belanja Rp X = 1 poin, 1 poin = Rp Y, minimal tukar). Poin didapat dari transaksi yang sudah dibayar (tagihan terbuka dapat poin saat dilunasi), ditukar jadi potongan di kasir toko (toggle "Pakai poin") dan kasir warung (cari member + "Pakai poin"). Void menarik poin yang didapat & mengembalikan poin yang ditukar. Riwayat + koreksi manual di detail pelanggan.
- **Bahan & resep / HPP** (`/bahan`, warung, owner/admin): bahan dengan harga kemasan → harga per satuan, resep per porsi → HPP otomatis jadi harga modal menu (laporan untung ikut benar). Stok bahan berkurang tiap menu terjual (termasuk pesan dari meja), kembali saat void. Tambah stok (harga beli baru → HPP semua menu terkait ikut berubah), hitung ulang stok, riwayat, peringatan hampir habis. Takaran dapur, contoh resep, dan kemasan menyusul 2026-12-13 (lihat di bawah).
- Belum: desain ulang multi-outlet (Pertanyaan Terbuka #3, butuh keputusan pemilik).

Data dummy (2026-10-29): `php artisan migrate:fresh --seed` mengisi semua fitur di atas — Warung Bu Sri (meja, pesanan berjalan, harga ojol + ±380 pesanan ojol, 21 bahan + resep semua menu + riwayat belanja bahan, 8 member, shift 3 minggu), Toko Berkah (poin member + riwayat tukar, shift Ana & Dewi), Kedai Kopi (shift).

- Jumlah test sekarang: **377 lolos** (baru: `FnbTablesTest`, `ChannelPriceTest`, `MidtransPaymentTest`, `Phase4Test`).

**Mode offline kasir warung: selesai (2026-10-31).** Mengubah asumsi #4 untuk kasir warung saja.
- Simpan transaksi kasir warung lewat `POST /kasir/sync` (`CashierSyncController`), bukan lagi Livewire `checkout`. Tiap transaksi membawa UUID buatan HP (`sales.client_uuid`, unik per tenant): kiriman ulang mengembalikan transaksi yang sama.
- Tidak terkirim (offline, timeout 12 detik, server galat, sesi habis): transaksi disimpan di IndexedDB HP (`resources/js/offline-queue.js`) lalu dikirim ulang otomatis (saat online, saat halaman dibuka, tiap 30 detik). Ditolak server (mis. menu dinonaktifkan): tetap di HP dengan pesan, bisa dikirim lagi atau dihapus.
- Transaksi offline: tanggal = saat terjadi (dihitung dari selisih jam HP, maks 30 hari), stok boleh minus, harga yang naik selama offline dicatat lunas, pesanan > 15 menit tidak masuk papan dapur (`served`). Harga tetap dihitung ulang server.
- `public/sw.js`: halaman `/kasir` network-first dengan salinan di HP (6 detik sinyal lemah → salinan), aset build/Livewire/foto menu/font di-cache. Halaman lain offline → pemberitahuan "Tidak ada internet". Salinan halaman dihapus saat keluar akun. `public/manifest.json` supaya bisa dipasang ke layar utama.
- Butuh internet: cari member, cetak struk / kirim WA (setelah terkirim), papan pesanan di HP lain, pesan dari meja. Background Sync tidak dipakai (iOS tidak mendukung); pengiriman ulang dari halaman.
- Service worker hanya jalan di https (atau localhost). Di `http://stoko.test` perlu flag Chrome `--unsafely-treat-insecure-origin-as-secure`.
- **Kasir darurat toko** (2026-10-31): POS toko tetap memanggil server tiap tap, jadi saat offline layar `partials/offline/sell` (`resources/js/offline-sell.js`) menutupinya: katalog dari `GET /jual/katalog` (disalin service worker), keranjang di HP, scan barcode lewat kolom cari, bayar uang pas / tunai / QRIS, masuk antrian yang sama (`POST /kasir/sync`, sekarang untuk toko & warung). Keranjang POS yang belum dibayar ikut dibawa dan dikosongkan saat online lagi. Diskon, hutang, member, transfer/kartu tetap butuh internet.
- Belum: cetak struk offline.
- Jumlah test sekarang: **483 lolos** (baru: `OfflineCashierTest`, `ReportExportTest`).

**Celah dibanding pesaing (2026-10-31):**
- **Cetak Bluetooth lewat RawBT**: `App\Support\ReceiptEscPos` membuat struk ESC/POS (58/80 mm, ASCII, QR bawaan printer, potong kertas 80 mm, tanpa logo). Tombol Cetak (kasir warung, POS, detail) membawa `data-escpos`; di HP Android yang memilih "Printer Bluetooth" (per HP, localStorage `tosellba.printer`), struk langsung dikirim ke RawBT lewat `intent:`. Pilihan ada di halaman cetak struk dan Tampilan Struk. Web Bluetooth tidak dipakai: hanya BLE, sedangkan printer murah umumnya Bluetooth Classic.
- **Unduh laporan**: `/laporan/unduh` (Excel, `App\Support\XlsxWriter` tanpa paket tambahan: Ringkasan, Transaksi, Rincian, Terlaris) dan `/laporan/cetak` (A4, simpan PDF lewat browser). Periode: hari/minggu/bulan ini, bulan lalu, atau tanggal sendiri (maks 366 hari). Owner/admin; batas riwayat paket berlaku. Belum dijadikan fitur berbayar.
- **Kamera di warung**: "Ajari kamera" disembunyikan untuk warung (kasir warung tidak punya mode kenali).
- Belum: QRIS dinamis (butuh akun merchant per usaha di gateway + keputusan biaya).

**Hasil riset pesaing, fix #1–#8 (2026-11-06)**, dari `replica/fixes.md` (keluhan teratas di review App Store POS Indonesia: angka tidak bisa dipercaya, dan data dikunci setelah paket habis):
- **Data tidak dikunci.** Unduhan Excel (`/laporan/unduh`) dan detail transaksi lama kini terbuka di semua paket. Batas 30 hari Paket Gratis hanya berlaku untuk layar Laporan dan cetak A4. Usaha yang terkunci karena paketnya habis punya tombol **Unduh data penjualan** di `/paket-habis` (`billing.export`: owner saja, 12 bulan terakhir, ditolak jika disuspend). Landing page kini menulis "Semua data penjualan tetap bisa diunduh".
- **Catatan perubahan** (`/laporan/catatan`, owner/admin, semua paket & jenis usaha). Tabel baru `activity_logs` (per usaha, hanya bisa ditambah) diisi `App\Observers\ActivityObserver` dari event model, jadi semua jalur ikut tercatat (admin, kasir, sinkron offline). Yang dicatat: perubahan nama, harga jual, dan aktif/nonaktif menu; menu dihapus; transaksi dibatalkan (pelaku + alasan); stok toko/bahan yang diubah manual. Yang sengaja tidak dicatat: stok karena penjualan/void, dan harga modal dari resep. `stock_movements.user_id` ditambahkan supaya riwayat stok toko juga menyimpan pelakunya.
- **Bayar tidak dobel, dan yang sudah dibayar pasti aktif (fix #3).** Checkout yang dibuka lagi **memakai tagihan yang masih berlaku** untuk paket yang sama (`PaymentService::resumable`), dengan pemberitahuan "Melanjutkan tagihan…" dan tautan cek status, jadi tidak muncul nomor bayar baru. `syncStatus` dan `payments:sync` ikut memeriksa order yang sudah *diganti* (`cancelled`): kalau ternyata tetap dibayar dan webhook terlewat, paket tetap aktif. Midtrans diperiksa sampai 1 jam setelah kedaluwarsa, Duitku **sekali** setelah kedaluwarsa (penandanya `updated_at`). Halaman status bayar punya tombol **"Saya sudah bayar, cek sekarang"** (manual, maks sekali per menit per order) dan, setelah 15 menit masih menunggu, kotak bantuan + tombol WA berisi Order ID (`SUPPORT_WHATSAPP`, kosong = tombol tidak tampil).
- **Tetap masuk di HP ini (fix #5).** Kotak di halaman login dicentang secara bawaan (dengan petunjuk untuk menghapus centang di HP bersama), dan pemilik yang baru daftar langsung diingat. Aturan satu perangkat untuk kasir tetap berlaku: login di HP baru meng-hash ulang kata sandi, sehingga cookie "ingat saya" di HP lama tidak bisa dipakai lagi (dites). Belum: masuk cepat pakai PIN kasir.
- **Bantuan tanpa sales (fix #4).** `/bantuan` (semua peran, juga saat paket habis): laporan masalah dengan kategori + konteks otomatis (halaman asal `?dari=`, peran, paket, jenis usaha, perangkat), utas balasan, status Terkirim/Dibalas/Selesai, janji waktu balas (`SUPPORT_RESPONSE_PROMISE`), maks 5 laporan/jam per akun. Owner/admin melihat semua laporan usahanya, kasir hanya miliknya. Tabel `support_tickets` + `support_messages`. Panel admin `/admin/bantuan`: daftar per status (penanda jumlah terbuka di menu), detail + konteks, balas, tandai selesai. Penanda balasan baru di menu Lainnya & panel akun mode kasir. **Pengumuman gangguan**: diatur di panel admin (Info/Gangguan, 1 jam / 3 jam / hari ini / sampai dihapus), tampil di layout lengkap dan mode kasir (`App\Support\Announcement`, `site_settings.announcement`, cache 1 menit).
- **Printer & struk (fix #6).** Tombol **Cetak tes** (Tampilan Struk, mode RawBT): struk uji dengan baris penggaris kolom, ukuran kertas, huruf tebal/tinggi, perataan (`ReceiptEscPos::testPage`) + tips kalau struk kosong/terpotong. **Struk gambar** `GET /jual/{id}/struk.png` (`App\Support\ReceiptImage`): perintah ESC/POS diurai lalu digambar dengan GD, jadi isinya sama dengan struk cetak. Tombol "Bagikan gambar" di detail transaksi memakai menu bagikan HP (Web Share API), atau membuka gambar kalau browser tidak mendukung. Daftar "printer teruji" sengaja tidak dibuat sampai ada pengujian nyata. Belum: cetak struk saat offline.
- **Yang baru (fix #7).** `config/changelog.php` (terbaru di atas) tampil di `/lainnya/yang-baru`, dengan penanda di menu Lainnya & panel akun mode kasir sampai dibaca (`users.guide.changelog`, tetap tersimpan saat "Ulangi panduan"; pembaruan sebelum akun dibuat tidak dihitung). Perubahan yang memindah tombol utama kasir wajib ditulis di sini.
- **Pantau waktu respons (fix #8).** Middleware `LogSlowRequests` (paling depan di grup web) mencatat request ≥ `LOG_SLOW_REQUEST_MS` (bawaan 1500, -1 = mati) ke `storage/logs/slow-*.log`: ms, route, status, tenant, peran. Belum: uji beban sungguhan di server staging dengan pola jam ramai.
- **Landing hanya berisi klaim yang bisa dibuktikan (2026-11-06).** Dihapus: "500+ toko aktif" (hero, login, daftar), "3 dtk per transaksi", "100% mobile-first", bintang 5 di hero, avatar "Gabung bersama mereka", dan **testimoni contoh** (Pak Madun, Bu Susi, Mas Adi) yang dulu tampil selama belum ada testimoni asli. Diganti fakta produk: lama trial, satu paket, riwayat 12 bulan bisa diunduh, tanpa instal. Bagian testimoni hanya tampil kalau ada testimoni asli yang disetujui. Aturan: jumlah pengguna, kecepatan, rating, atau testimoni baru boleh dipasang setelah ada datanya (`LandingHonestyTest`).
- Jumlah test sekarang: **523 lolos** (termasuk `LandingHonestyTest`); sebelumnya **519 lolos** (baru: `ActivityLogTest`, `PaymentTrustTest`, `StayLoggedInTest`, `SupportTest`, `PrinterTestPageTest`, `ReceiptImageTest`, `WhatsNewTest`, `SlowRequestLogTest`, tambahan di `ReportExportTest`, `FreePlanTest`).

**Penyempurnaan 2026-12-13:**
- **Panduan bergambar** (`/lainnya/panduan`, `/lainnya/panduan/{topik}`, semua peran). Isi di `App\Support\GuideTopics`: topik mengikuti jenis usaha, peran, dan paket (fitur berbayar diberi tanda, langkahnya tetap bisa dilihat). Satu langkah = teks + gambar layar. Gambarnya dipotret dari akun demo, bukan digambar: `npm run guide:shots` (`scripts/guide-shots.mjs`, butuh Google Chrome dan `php artisan demo:create`) → `public/images/guide/{toko,warung}/*.webp` (780×624, total ±3 MB). **Tampilan layar atau label tombol berubah → sesuaikan teksnya dan potret ulang** (bisa sebagian: `npm run guide:shots -- toko/jual`). `GuidePageTest` menolak langkah tanpa gambar, gambar yang tidak dipakai, dan tautan yang tidak bisa dibuka perannya. Kolom cari mengenali kata sehari-hari (kasbon, nota, refund) lewat `GuideTopics::KEYWORDS`.
- **Takaran dapur.** Bahan menyimpan isi tiap takaran (`fnb_ingredients.measures`, mis. 1 gelas es = 150 gram), resep ditulis dalam takaran itu (`fnb_recipe_items.measure` + `measure_qty`). `quantity` tetap dalam gram/ml/pcs dan jadi satu-satunya dasar HPP & stok; isi takaran diubah → semua resep yang memakainya ikut dihitung ulang.
- **Contoh resep & bahan umum** (`config/fnb_library.php`, `App\Support\KitchenLibrary`): bahan dikenali dari namanya, resep contoh dicocokkan dari nama menu. Semua angkanya perkiraan rumahan, selalu disebut perkiraan di layar, dan tidak menimpa resep yang sudah ada.
- **Kemasan** (`fnb_ingredients.kind = kemasan`, tab Kemasan): di resep bisa **Selalu** atau **Saat dibungkus** (`takeaway_only`; biayanya masuk modal transaksi bungkus, bukan HPP menu). Kantong kresek dihitung per pesanan (`tenants.fnb_settings.order_packaging`): stok berkurang, biaya tidak masuk modal. Void mengembalikan persis yang terpakai, walau resepnya sudah diubah.
- **Logo di profil** (`tenants.logo_path`, Pengaturan Toko/Warung): dipakai struk & invoice selama tidak ada logo khusus struk (`receipt_logo_path`). Tetap fitur paket `custom_receipt`.
- **Invoice**: catatan pesanan, jadwal & status kirim (`sales.order_note`, `delivery_at`, `delivery_status`), semuanya opsional.
- **Import CSV**: judul kolom bahasa Indonesia (nama lama tetap diterima), pemisah koma / titik koma / tab, harga `3.500` / `Rp 3.500` dibaca 3500 (dulu jadi Rp 3), stok tidak wajib untuk warung.
- **Beranda**: grafik 7 hari jadi batang; persentase "vs kemarin" dihitung sampai jam yang sama, sama dengan Laporan.
- **Pesan validasi** tampil di bawah kolomnya dan hilang begitu isinya diubah (`App\Support\ClearFieldErrors` + `resources/js/form-errors.js`). Aturan untuk form baru: `<form wire:submit novalidate>` dan `data-error="nama-kolom"` di elemen `@error` (dijaga `FormValidationTest`).
- **Analisa usaha** (`/laporan/analisa`, owner saja, fitur paket `business_analysis`). `App\Support\BusinessAnalysis` menghitung satu bulan: omzet − HPP − potongan ojol − biaya = laba bersih; ditambah perkiraan akhir bulan, minimal jualan sehari, tanggal biaya tertutup, balik modal, dan ke mana uangnya (stok, hutang). `BusinessItems` mengelompokkan menu/barang (laris & untung, untung tipis, rugi, tidak laku, stok mandek), `BusinessHours` jam & hari ramai, `BusinessAdvice` merangkai kalimat Hasilnya dan Saran. Aturannya:
  - Biaya rutin di `business_costs` (satu daftar per toko per bulan, berlaku sampai ada daftar bulan yang lebih baru), modal awal di `tenants.startup_capital`, potongan ojol di `fnb_channels.commission_percent` (bawaan 20%).
  - Bulan berjalan: biaya dihitung sampai hari terakhir yang ada datanya. Hari ini ikut di jumlah, tapi tidak di rata-rata; di perkiraan hanya kelebihannya kalau sudah lebih ramai dari hari biasa. Penjualan sebelum jam 5 pagi dianggap lanjutan buka semalam.
  - Untung/rugi baru disimpulkan setelah 5 hari jualan penuh, balik modal setelah 30 hari, dan tidak disimpulkan sama sekali kalau lebih dari 10% penjualan belum punya harga modal.
  - Barang yang terjual sebelum harga modalnya diisi memakai harga modal sekarang, begitu juga modal salah ketik (≥ 1,3× harga jual) yang sudah dibetulkan. Bahan susut dan barang hilang ikut sebagai biaya. Modal topping/pilihan belum dihitung (ditulis di halamannya).
  - "Untung" di Laporan › Penjualan & laba tetap laba kotor per barang, jadi angkanya memang lebih besar daripada laba bersih di sini.
- **Perbaikan:** barang yang dijual di bawah modal membuat Beranda, Laporan, dan Semua cabang error di MySQL (hasil pengurangan kolom unsigned minus, error 1690). Aturan: jumlahkan dulu tiap kolom, baru dikurangi.
- Jumlah test sekarang: **640 lolos** (baru: `BusinessAnalysisTest`, `KitchenRecipeTest`, `OrderDeliveryTest`, `DemoAccountTest`, `AdminDomainTest`, `FormValidationTest`, tambahan di `GuidePageTest`, `ImportProductsTest`, `ReceiptSettingsTest`).

---

## 1. Objective

### Apa yang dibangun
**Tosellba**: aplikasi kasir berlangganan (SaaS) untuk usaha kecil Indonesia. Pemilik usaha mendaftar sendiri, mencoba gratis 30 hari (`trial_days`, bisa diubah di panel admin), lalu membayar bulanan. Satu platform melayani beberapa jenis usaha. Spec ini mencakup rebrand dan **jenis usaha F&B**.

### Kenapa
- Fondasi SaaS sudah jadi di Stoko (tenant, trial, plan gate, billing demo, super-admin, multi-outlet, 178 test lolos). Membangun ulang adalah pemborosan.
- Warung kuliner kecil belum terlayani dengan baik oleh POS besar (Moka, ESB, Majoo), yang terlalu rumit dan mahal bagi mereka.
- Pemilik punya akses ke warung seblak prasmanan sebagai pengguna uji coba.

### Pengguna F&B

| Persona | Kebutuhan | Yang dia tolak |
|---|---|---|
| **Pemilik warung** (sering merangkap kasir) | Tahu hari ini laku berapa, menu apa yang laris, untung kira-kira | Setup ribet, istilah asing |
| **Kasir / pelayan** | Tombol menu besar, topping cepat, total langsung kelihatan | Banyak layar, banyak konfirmasi |
| **Dapur** | Daftar pesanan masuk + catatan (level, tanpa sayur) | Kertas pesanan hilang |
| **Pembeli** (fase 2) | Pesan dari meja lewat QR, lihat status pesanan | Harus install aplikasi |

### User stories F&B (fase 0–1)
1. Sebagai pemilik, saya mendaftar, memilih "Warung makan / minuman", dan langsung mendapat contoh menu yang bisa saya edit, dalam waktu kurang dari 2 menit.
2. Sebagai pemilik, saya menambah menu dengan foto (opsional), harga, kategori, dan pilihan tambahan (topping, level pedas, kuah).
3. Sebagai kasir, saya mencatat "Mie ayam + bakso + ceker, level 3, bungkus" lalu menerima pembayaran tunai atau QRIS.
4. Sebagai kasir warung seblak prasmanan, saya men-tap topping yang diambil pembeli (kerupuk ×2, bakso ×3, sosis ×1), memilih level dan kuah, lalu total langsung keluar.
5. Sebagai kasir, saya mengirim struk lewat WhatsApp atau mencetaknya.
6. Sebagai pemilik, saya membatalkan (void) transaksi yang salah input, dengan alasan, dan transaksi itu tercatat.
7. Sebagai pemilik, saya melihat penjualan hari ini, menu terlaris, dan rincian per metode bayar dari HP.

---

## 2. Tech stack

| Bagian | Pilihan |
|---|---|
| Bahasa | PHP 8.4 (minimum `^8.3` di composer) |
| Framework | Laravel 13 |
| UI | Livewire 4 (single-file component `⚡*.blade.php`) + Alpine.js |
| CSS | Tailwind CSS 3.4 (`tailwind.config.js`) |
| Build | Vite 8 |
| Database | MySQL (MAMP) untuk dev; SQLite in-memory untuk test |
| Real-time (fase 2) | Polling Livewire (`wire:poll`) dulu; Laravel Reverb + Echo menyusul |
| QR (fase 2) | `endroid/qr-code` (sudah dipakai di Mie Ayam Puas) |
| Pembayaran langganan (fase 3) | Midtrans (`PaymentService` sudah Midtrans-ready) atau Xendit |

---

## 3. Commands

```bash
# Setup awal
composer setup

# Dev (server + vite)
php artisan serve --port=8003
npm run dev

# Test
php artisan test --compact
php artisan test --compact --filter=FnbPosTest

# Format kode
./vendor/bin/pint

# Build aset produksi
npm run build

# Migrasi + seed ulang (dev saja)
php artisan migrate:fresh --seed
```

Port 8003 dipakai supaya tidak bentrok dengan proyek lain (8000 fendis, 8001 bina, 8002 mie-ayam-puas).

---

## 4. Struktur proyek

```
app/
  Models/                  Model Eloquent; model milik tenant memakai trait BelongsToTenant
  Models/Concerns/         BelongsToTenant
  Services/                Logika bisnis (SaleService, OrderService baru; PaymentService sudah ada)
  Support/                 TenantContext, PlanLimits, BusinessType (baru)
  Http/Middleware/         ResolveTenant, EnsureSubscriptionActive, EnsureRole, EnsureSuperAdmin
config/
  plans.php                Paket + limit + feature flag
  business_types.php       (baru) Definisi jenis usaha: label, menu navigasi, istilah, seeder contoh
resources/views/components/
  sales/                   POS retail (sudah ada)
  fnb/                     (baru) POS F&B, menu, modifier, papan pesanan
  layouts/                 Layout app, admin, guest, base
resources/js/
  fnb-cart.js              (baru) State cart F&B di Alpine
database/
  migrations/
  seeders/                 Termasuk contoh menu F&B untuk onboarding
tests/Feature/             Test fitur (pola yang sudah ada)
docs/
  SPEC.md                  Dokumen ini
```

---

## 5. Model data

### 5.1 Perubahan pada tabel yang sudah ada

| Tabel | Perubahan | Alasan |
|---|---|---|
| `tenants` | + `business_type` string, default `retail` | Menentukan modul yang aktif. Data Stoko lama otomatis `retail`. |
| `categories` | + `display_mode` string, default `grid` (`grid`, `prasmanan`) | Kategori prasmanan tampil sebagai grid topping tap-untuk-tambah |
| `products` | + `track_stock` bool default `true`, + `image_path` nullable | Menu F&B biasanya tidak dihitung stoknya. POS tidak boleh menolak menu karena stok 0. |
| `sales` | + `order_type` (`dine_in`, `takeaway`), + `status` (`completed`, `void`), + `void_reason`, `voided_by`, `voided_at`, + `customer_label` nullable (nama / nomor antrian / nomor meja) | Kebutuhan F&B + pembatalan transaksi |
| `sale_items` | + `note` nullable, + `group_no` nullable | Catatan per item ("tanpa sayur"); `group_no` mengelompokkan item per mangkuk prasmanan |
| `tenants` | + `qris_image_path` nullable | Gambar QRIS statis yang ditunjukkan kasir ke pembeli (ditambahkan 2026-10-28) |

Semua kolom baru punya default, jadi data dan test retail yang ada tidak rusak.

### 5.2 Tabel baru (fase 1)

```mermaid
erDiagram
    tenants ||--o{ products : punya
    tenants ||--o{ modifier_groups : punya
    modifier_groups ||--o{ modifiers : berisi
    products }o--o{ modifier_groups : "product_modifier_group"
    sales ||--o{ sale_items : berisi
    sale_items ||--o{ sale_item_modifiers : berisi
    modifiers ||--o{ sale_item_modifiers : dipakai

    modifier_groups {
        bigint id
        bigint tenant_id
        string name "Level pedas / Topping / Kuah"
        bool is_required
        int min_select
        int max_select "null = bebas"
        int sort_order
    }
    modifiers {
        bigint id
        bigint modifier_group_id
        string name "Level 3 / Bakso / Kuah kental"
        int price "tambahan harga, boleh 0"
        bool is_active
        int sort_order
    }
    product_modifier_group {
        bigint product_id
        bigint modifier_group_id
        int sort_order
    }
    sale_item_modifiers {
        bigint id
        bigint sale_item_id
        bigint modifier_id "nullable, nullOnDelete"
        string name "snapshot"
        int price "snapshot"
        int quantity
    }
```

Aturan:
- `modifier_groups` memakai `BelongsToTenant`. `modifiers` dan `sale_item_modifiers` ikut tenant lewat induknya (pola sama dengan `sale_items` sekarang).
- Nama dan harga modifier **disalin (snapshot)** ke `sale_item_modifiers`, sama seperti `sale_items.product_name`. Mengubah menu tidak mengubah transaksi lama.
- `sale_items.subtotal` = (harga produk + jumlah harga modifier) × qty. Dihitung ulang di server; total dari client tidak dipercaya.

### 5.3 Mode prasmanan

Prasmanan **tidak** butuh tabel khusus:
- Setiap topping adalah `product` biasa di kategori bertanda prasmanan (`categories.display_mode = 'prasmanan'`, kolom baru, default `grid`).
- Level dan kuah adalah `modifier_groups` yang ditempel ke produk dasar "Racikan seblak" (harga 0 atau harga dasar).
- Satu mangkuk = satu `group_no`. Satu transaksi bisa berisi beberapa mangkuk.

### 5.4 Tabel fase 2
- `fnb_dining_tables` (`tenant_id`, `name` unik per tenant, `qr_token` unik, `is_active`, `sort_order`): meja + self-order QR. Model `DiningTable` (`BelongsToTenant`).
- `sales` + `dining_table_id` (nullable, `nullOnDelete`), + `source` (`cashier` default, `self_order`), + `fulfillment_status` nullable (`waiting`, `preparing`, `ready`, `served`; null = bukan pesanan dapur, mis. retail).
- `sales.status` + nilai `open` = tagihan belum dibayar (`payment_method = 'belum'`). Dilunasi lewat `SaleService::settle()`; kembalian dicatat di transaksi terakhir.
- `fnb_channels` (`tenant_id`, `code`, `is_active`, `markup_percent`, `round_to`) + `fnb_product_channel_prices` (`product_id`, `channel`, `price`) + `sales.channel`.

### 5.6 Tabel fase 3–4
- `payments` + `redirect_url`, `payment_type`, `gateway_status` (Midtrans).
- `sales` + `paid_at`, `paid_by` (dasar hitung shift), `points_earned`, `points_redeemed`.
- `cashier_shifts` (`tenant_id`, `user_id`, `opened_at`, `opening_cash`, `closed_at`, `expected_cash`, `closing_cash`, `note`).
- `loyalty_programs` (1 per tenant: `is_active`, `earn_per`, `point_value`, `min_redeem`), `customers.points`, `customer_point_logs` (ledger bertanda).
- `fnb_ingredients` (`unit`, `pack_size`, `pack_price`, `stock` boleh minus, `min_stock`), `fnb_recipe_items` (`product_id`, `ingredient_id`, `quantity` per porsi), `fnb_ingredient_movements` (in/out/adjust, bertanda).
- `fnb_ingredient_purchases` (`purchased_on`, `source` pasar|supplier, `place`, `total`, `voided_at`) + `fnb_ingredient_purchase_items` (`packs`, `pack_size`, `pack_price`, `subtotal`): belanja bahan. Harga per kemasan terakhir = dasar HPP; batal belanja mengembalikan stok & harga ke belanja aktif sebelumnya. Fitur paket `ingredient_purchases`.
  Pesanan supplier memakai tabel yang sama: `status` requested → ordered → received, `supplier_id`, per baris `ordered_packs` vs `packs` diterima + `received_note`.
- Gudang & dapur: `fnb_ingredients.storeroom_stock` (gudang) + `stock` (dapur, dipotong resep), saklar di `tenants.fnb_settings.storeroom`; `fnb_ingredient_movements.location` (kitchen|storeroom), tipe `transfer` untuk keluar ke dapur.
- `fnb_ingredient_counts` + `fnb_ingredient_count_items` (`expected`, `counted`, `used_today`, `unit_cost`): hitung sisa saat tutup; selisih minus = susut (`loss_value` rupiah).
- Denah meja: `fnb_dining_tables.area`, `seats`, `shape` (square|rect|round), `pos_x`/`pos_y` (kanvas 1000 × 640, null = disusun otomatis). `fnb_reservations` (`guest_name`, `phone`, `party_size`, `reserved_at`, `status` booked|seated|done|cancelled|no_show, `dining_table_id`): tidak boleh bentrok ±2 jam di meja yang sama. Fitur paket `reservations`.

### 5.5 Pembagian tabel per jenis usaha
Tabel baru yang hanya dipakai warung memakai awalan `fnb_`. Tabel lama tidak diganti nama (risiko besar, manfaat kecil).

| Dipakai | Tabel |
|---|---|
| Bersama | `tenants`, `users`, `tenant_users`, `categories`, `products`, `sales`, `sale_items`, `customers`, `customer_payments`, `stock_movements`, `product_expiries`, `product_visuals`, `subscriptions`, `payments`, `cashier_shifts`, `loyalty_programs`, `customer_point_logs` |
| Toko (retail) | `suppliers`, `purchases`, `purchase_items`, `stock_opnames`, `stock_opname_items` |
| Warung (F&B) | `modifier_groups`, `modifiers`, `product_modifier_group`, `sale_item_modifiers`, `fnb_dining_tables`, `fnb_channels`, `fnb_product_channel_prices`, `fnb_ingredients`, `fnb_recipe_items`, `fnb_ingredient_movements`, `fnb_ingredient_purchases`, `fnb_ingredient_purchase_items`, `fnb_ingredient_counts`, `fnb_ingredient_count_items`, `fnb_reservations` |
| Situs / admin | `admins`, `site_settings`, `faqs`, `testimonials`, `admin_activity_logs`, `ads` |

---

## 6. Fase dan lingkup

### Fase 0: Persiapan dan rebrand
1. Commit perubahan yang sedang berjalan di Stoko (ada 18 file belum di-commit), lalu buat branch `tosellba`.
2. Rebrand: `APP_NAME`, landing page, judul, logo teks, copy, email, dan nama paket. Semua kata "Stoko" yang terlihat pengguna diganti "Tosellba".
3. `config/business_types.php` + `App\Support\BusinessType`: label, item navigasi, istilah ("Barang" vs "Menu"), dan seeder contoh per jenis usaha.
4. Onboarding: langkah pilih jenis usaha (kartu besar: "Toko / Kelontong", "Warung Makan & Minuman"). Membuat contoh menu sesuai pilihan.
5. Navigasi dan halaman menyesuaikan `business_type`. Tenant F&B tidak melihat Supplier, Pembelian, Opname, dan Riwayat Stok di fase 1.
6. Pindahkan logika simpan transaksi dari komponen `sales/⚡pos` ke `App\Services\SaleService`, supaya POS retail dan F&B memakai satu jalur simpan. Test POS yang ada harus tetap lolos.

### Fase 1: Inti kasir F&B
1. Kelola menu F&B: daftar menu per kategori, tambah/edit, foto opsional, aktif/nonaktif, `track_stock` default mati.
2. Kelola modifier: grup (wajib/opsional, min/max pilih) + opsi + harga tambahan, lalu tempel ke menu.
3. Layar kasir F&B (`/kasir`):
   - Tab kategori + grid menu bertombol besar
   - Bottom sheet modifier saat menu punya grup modifier
   - Cart Alpine: ubah qty, catatan per item, hapus
   - Pilih `dine_in` / `takeaway` + label pelanggan (nama atau nomor meja)
   - Bayar: tunai (nominal cepat: uang pas, 20rb, 50rb, 100rb) atau QRIS (statis, tandai lunas manual)
4. Mode prasmanan: kategori `prasmanan` tampil sebagai grid topping tap-untuk-tambah (tap = +1, tekan lama = −1), dengan pengelompokan per mangkuk.
5. Struk: cetak (pakai struk thermal yang sudah ada) + tombol **Kirim via WhatsApp** (`wa.me` dengan teks struk; tanpa API berbayar).
6. Void transaksi (owner/admin, wajib alasan). Transaksi void tidak dihitung di laporan.
7. Laporan F&B sederhana: penjualan hari ini, jumlah transaksi, menu terlaris, per metode bayar, per `order_type`.

### Di luar lingkup spec ini
Papan pesanan dapur, self-order QR, harga per kanal ojol (fase 2) · billing produksi + gateway asli + legal PSE (fase 3) · resep/HPP bahan, shift kasir, member/poin, desain ulang multi-outlet (fase 4) · laundry, cuci motor · mode offline · aplikasi native.

---

## 7. Gaya kode

Ikuti pola Stoko yang sudah ada:
- Livewire 4 single-file component di `resources/views/components/<modul>/⚡<nama>.blade.php`, didaftarkan lewat `Route::livewire()`.
- Komentar dalam Bahasa Indonesia, menjelaskan *kenapa*, bukan *apa*.
- Model milik tenant **wajib** memakai `BelongsToTenant`. Jangan menulis `where('tenant_id', ...)` manual kalau scope sudah menanganinya.
- Uang disimpan sebagai `unsignedInteger` rupiah utuh (tanpa desimal), sama seperti kolom harga yang ada.
- Logika bisnis yang dipakai lebih dari satu layar masuk ke `app/Services`.

Contoh bentuk service yang diharapkan:

```php
<?php

namespace App\Services;

use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class SaleService
{
    /**
     * Simpan transaksi dari cart. Harga dan subtotal SELALU dihitung ulang
     * dari database, jangan percaya angka dari client (cart Alpine).
     *
     * @param  array<int, array{product_id:int, qty:int, note?:string, group_no?:int, modifiers?:array<int,int>}>  $items
     */
    public function checkout(array $items, string $paymentMethod, int $paidAmount, array $meta = []): Sale
    {
        return DB::transaction(function () use ($items, $paymentMethod, $paidAmount, $meta) {
            // 1. Kunci produk yang track_stock agar stok tidak minus saat kasir paralel
            // 2. Hitung subtotal per item (harga produk + modifier) × qty
            // 3. Buat sale + sale_items + sale_item_modifiers (snapshot nama & harga)
            // 4. Kurangi stok + catat StockMovement hanya untuk produk track_stock
        });
    }
}
```

---

## 8. Strategi test

- **Framework**: PHPUnit lewat `php artisan test`, database SQLite in-memory (sudah diatur di `phpunit.xml`).
- **Lokasi**: `tests/Feature/`, satu file per fitur (`FnbMenuTest`, `ModifierTest`, `FnbPosTest`, `PrasmananTest`, `VoidSaleTest`, `BusinessTypeOnboardingTest`, `SaleServiceTest`).
- **Wajib per model tenant baru**: test isolasi. Tenant A tidak bisa membaca atau mengubah data tenant B (ikuti pola `TenantScopeTest`).
- **Wajib untuk `SaleService`**: total dihitung ulang di server (client mengirim harga palsu tetapi tetap tersimpan harga benar), snapshot modifier, stok hanya berkurang untuk produk `track_stock`, dan rollback kalau gagal.
- **Regresi**: seluruh test yang ada (**178 lolos per 2026-10-27**) harus tetap lolos di setiap langkah.
- **Manual**: alur kasir F&B dicoba di lebar layar 360px (HP Android murah).

---

## 9. Batasan kerja

**Selalu:**
- Jalankan `php artisan test --compact` sebelum commit; semua harus hijau.
- Pakai `BelongsToTenant` untuk setiap model milik tenant, dan tulis test isolasinya.
- Hitung ulang harga dan total di server.
- Jaga POS retail tetap berfungsi. Tenant `retail` tidak boleh merasakan perubahan selain brand.

**Tanya dulu:**
- Mengganti nama folder repo atau database `stoko`.
- Menambah dependency composer/npm baru.
- Mengubah struktur tabel yang sudah ada di luar yang tertulis di bagian 5.1.
- Mengubah harga atau isi paket di `config/plans.php`.
- Menyentuh `PaymentService` atau alur billing.

**Jangan pernah:**
- Commit `.env`, kunci API, atau kredensial Midtrans.
- Menghapus atau melemahkan test yang gagal supaya lolos.
- Query data tenant memakai `withoutGlobalScopes()` di luar panel super-admin.
- Menyalin kode Mie Ayam Puas mentah tanpa `tenant_id`.

---

## 10. Kriteria sukses

Fase 0 dan 1 dianggap selesai bila:
1. Tidak ada kata "Stoko" yang terlihat pengguna di seluruh halaman publik dan aplikasi.
2. Pendaftar baru memilih jenis usaha F&B, lalu mendapat contoh menu (minimal 3 kategori, 10 menu, 2 grup modifier) dan sampai di layar kasir dalam kurang dari 2 menit.
3. Transaksi "1 menu + 2 modifier, bayar uang pas" selesai dalam **≤ 5 tap** dari layar kasir.
4. Menambah item, mengubah qty, dan memilih modifier di cart F&B **tidak memicu request ke server** (dicek di tab Network browser).
5. Transaksi prasmanan dengan 2 mangkuk, masing-masing berisi topping berbeda dan level berbeda, tersimpan dan tercetak dengan pengelompokan per mangkuk yang benar.
6. Struk bisa dicetak dan dikirim via WhatsApp.
7. Transaksi void tidak muncul di total laporan, tetapi tetap terlihat di riwayat dengan alasannya.
8. Semua test lama + test baru lolos; setiap model tenant baru punya test isolasi.
9. Layar kasir F&B bisa dipakai tanpa scroll horizontal di lebar 360px.
10. Warung seblak uji coba bisa menjalankan transaksi sungguhan satu hari penuh tanpa kembali ke buku catatan.

---

## 11. Pertanyaan terbuka

1. **Nama folder repo dan database**: ganti `stoko` menjadi `tosellba` sekarang, atau nanti saat deploy?
2. ~~**Paket dan harga**~~: diputuskan 2026-10-28 (sebelum launching) — **satu paket berbayar "Lengkap"** untuk semua jenis usaha: semua fitur, tanpa batas, Rp 50.000/bulan, dengan **harga perkenalan Rp 35.000** untuk pembayaran s.d. 28 Feb 2027 (`PLAN_PROMO_UNTIL`, diperpanjang 2026-12-13 supaya trial 30 hari selesai sebelum promo habis). Toko yang pernah membayar harga perkenalan tetap dapat harga itu saat perpanjang. Basic/Pro/Premium dihapus. Multi outlet tetap ditagih per outlet.
3. **Multi-outlet**: di Stoko, satu outlet = satu tenant baru (tagihan terpisah per outlet). Apakah ini tetap dipakai, atau nanti dirombak jadi satu akun dengan banyak outlet? Spec ini tidak mengubahnya; keputusan bisa ditunda ke fase 4.
4. **Prasmanan**: apakah warung seblak kenalanmu menghitung per item, ditimbang, atau harga per mangkuk + topping? Spec ini mengasumsikan per item. Ini perlu dicek langsung ke pemiliknya.
5. ~~**QRIS**~~: diputuskan QRIS statis dulu (gambar diunggah, kasir konfirmasi "Sudah dibayar"). QRIS dinamis menyusul bersama gateway (fase 3).
6. **Domain**: `tosellba.com` dan `tosellba.id` sudah dibeli? Merek sudah dicek di PDKI?

# Halaman depan, panduan, bantuan, dan menu

[← Ringkasan QC](README.md)

13 fitur · 21 temuan (8 Sedang, 13 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Landing page
- Lokasi: `/` — publik, tanpa login. File: `resources/views/welcome.blade.php`, isi yang bisa diubah admin dari `app/Support/Site.php` (hero, angka, FAQ, testimoni).
- Siapa: publik. Kalau sudah login, tombol kanan atas berubah jadi "Buka aplikasi".
- Cara pakai: 1. Buka `/`. 2. Menu atas melompat ke bagian: Untuk siapa, Bedanya, Cara kerja, Fitur, Harga, Tanya. 3. Tombol "Daftar Gratis" / "Coba Gratis 30 Hari" ke halaman daftar; "Daftar sebagai Toko" dan "Daftar sebagai Warung" ke halaman daftar dengan jenis usaha sudah terpilih. 4. Di bagian Tanya, ketik di kolom cari atau ketuk chip (harga, resep, struk, kasir, stok, data) untuk menyaring FAQ. 5. Footer: tautan Syarat & Ketentuan, Kebijakan Privasi, email kontak.
- Aturan: bagian "Kata Pengguna" hanya muncul kalau ada testimoni yang disetujui, aktif, dan diizinkan tampil (maksimal 6). FAQ diambil dari database; kalau tabelnya kosong dipakai FAQ bawaan. Harga Paket Lengkap mengikuti `PlanLimits::pricing()` (harga perkenalan Rp 35.000 sampai 28 Feb 2027, normal Rp 50.000). Jumlah hari trial dari `config/plans.php` (30).
- Hasil yang benar: semua tautan bagian melompat ke bagiannya; harga dan jumlah hari sama dengan pengaturan paket; FAQ yang dicari tidak ketemu menampilkan "Belum ada jawaban untuk …" dengan email kontak; tidak ada angka pengguna atau testimoni karangan.
- Status QC: Ada temuan (PB-7, PB-8, PB-9, PB-10, PB-11, PB-12, PB-13, PB-14, PB-15, PB-16, PB-17, PB-19, PB-21)

### 2. Halaman legal (Syarat & Ketentuan, Kebijakan Privasi)
- Lokasi: `/syarat-ketentuan` dan `/kebijakan-privasi` — dari footer landing, FAQ, dan halaman daftar. File: `resources/views/legal/page.blade.php`, `terms.blade.php`, `privacy.blade.php`.
- Siapa: publik.
- Cara pakai: 1. Buka halamannya. 2. Baca per bagian (Syarat 15 bagian, Privasi 11 bagian). 3. Tautan email di bagian Kontak untuk bertanya.
- Aturan: "Berlaku sejak 1 November 2026" ditulis tetap di `routes/web.php`. Email kontak diambil dari `config('mail.from.address')`.
- Hasil yang benar: isi sesuai perilaku aplikasi (misalnya "Ingat saya 30 hari" cocok dengan `config/auth.php` 43200 menit; Google AdSense dan OpenStreetMap disebut; iklan hanya di Beranda/Laporan/Lainnya).
- Status QC: Ada temuan (PB-8, PB-9, PB-10, PB-18)

### 3. Halaman error
- Lokasi: muncul sendiri saat ada error (400, 401, 402, 403, 404, 405, 419, 422, 429, 500, 503, dan cadangan 4xx/5xx). File: `resources/views/errors/`.
- Siapa: semua.
- Cara pakai: 1. Tombol "Ke Beranda" (yang sudah masuk kembali ke Beranda aplikasi atau dasbor panel) dan "Kembali". 2. 401: "Masuk". 3. 419 (sesi habis): "Coba lagi" / "Masuk lagi". 4. 402: "Lihat paket". 5. Di bawah: tautan "Buka halaman Bantuan" untuk yang sudah masuk.
- Aturan: halaman berdiri sendiri (CSS di dalam file, tidak butuh database), diberi tanda noindex.
- Hasil yang benar: tampil rapi walau server sedang bermasalah, ada kode error dan jalan keluar yang jelas.
- Status QC: Ada temuan (PB-20)

### 4. Kirim testimoni lewat undangan
- Lokasi: `/testimoni/{token}` — link dikirim tim Tosellba (dibuat di panel admin). File: `resources/views/components/⚡testimonial-submit.blade.php`.
- Siapa: publik yang memegang link (tanpa login).
- Cara pakai: 1. Buka link. 2. Isi "Nama", "Lama pakai" (boleh kosong), "Nama usaha & kota", pilih bintang di "Penilaian", isi "Cerita Anda". 3. Centang "Saya setuju nama, usaha, dan cerita ini ditampilkan di website Tosellba." 4. Ketuk "Kirim testimoni".
- Aturan: nama 2–80 huruf; usaha wajib, maksimal 120; cerita 20–500 huruf; bintang 1–5; persetujuan wajib dicentang ("Centang persetujuan supaya testimoni boleh ditampilkan."). Link hanya bisa dipakai sekali; token acak 40 karakter. Halaman dibatasi 20 kali buka per menit.
- Hasil yang benar: muncul "Terima kasih! Testimoni Anda sudah kami terima dan akan ditinjau sebelum tampil di website."; testimoni berstatus menunggu dan baru tampil di landing setelah disetujui admin. Link yang sudah dipakai/dibatalkan menampilkan "Link tidak berlaku".
- Status QC: OK (dibaca penuh; token tidak bisa ditebak, tidak bisa dipakai ulang, isi ditampilkan aman). Catatan kecil di PB-19 (halaman ini tidak diberi noindex).

### 5. Bantuan (laporkan masalah)
- Lokasi: `/bantuan` — HP: Lainnya › Bantuan; mode kasir: Akun › "Bantuan & laporkan masalah"; juga dari Panduan ("Masih bingung? Tanya tim Tosellba."), halaman paket habis, halaman selesai bayar, dan Tampilan Struk. File: `resources/views/components/support/⚡index.blade.php`.
- Siapa: owner, admin, kasir; semua paket; tetap bisa dibuka saat paket habis.
- Cara pakai: 1. Pilih "Jenis masalah" (Pembayaran & paket, Kasir & transaksi, Printer & struk, Laporan & stok, Masuk & akun, Lainnya). 2. Isi "Apa yang terjadi?". 3. Ketuk "Kirim laporan". 4. Balasan tim muncul di daftar di bawahnya; tulis di "Tulis balasan…" lalu "Balas".
- Aturan: pesan 10–2.000 huruf ("Ceritakan sedikit lebih lengkap (minimal 10 huruf)."); maksimal 5 laporan baru per jam per pengguna; halaman asal, peran, paket, jenis usaha, dan jenis HP ikut terkirim otomatis. Owner/admin melihat semua laporan usahanya ("Laporan usaha ini"), kasir hanya miliknya ("Laporan saya"). Status: Terkirim / Dibalas / Selesai. Laporan Selesai tidak menampilkan kotak balas dan menolak balasan. Balasan paling banyak 20 per jam per akun. Daftar menampilkan 30 laporan terakhir.
- Hasil yang benar: toast "Laporan terkirim. Kami kabari di halaman ini."; janji waktu balas tampil ("Kami balas paling lambat 1 hari kerja."); saat tim membalas, muncul penanda "N balasan baru dari tim Tosellba" di Lainnya / Akun sampai halaman Bantuan dibuka; usaha lain tidak bisa melihat atau membalas (terbukti di test pembanding).
- Status QC: Ada temuan (PB-2, PB-3, PB-4, PB-5, PB-6)

### 6. Panduan (daftar topik + cari)
- Lokasi: `/lainnya/panduan` — sidebar "Panduan"; HP: Lainnya › Panduan; mode kasir: Akun › Panduan. File: `resources/views/components/more/⚡guide.blade.php`, isi di `app/Support/GuideTopics.php`.
- Siapa: owner, admin, kasir; semua paket; daftar topik menyesuaikan jenis usaha dan peran.
- Cara pakai: 1. Ketik di kolom cari ("Cari: struk, stok, QRIS…") atau ketuk chip bagian. 2. Ketuk kartu di "Paling sering dicari" atau topik di daftar. 3. Di bagian "Tunjukkan langsung di layar", ketuk 'Beranda', 'Layar kasir', atau 'Halaman barang/menu' untuk memutar tur. 4. "Masih bingung? Tanya tim Tosellba." membuka Bantuan.
- Aturan: topik fitur berbayar diberi tanda "Paket berbayar"; pencarian juga mengenali kata lain (misalnya "kasbon", "ojol").
- Hasil yang benar: hasil cari langsung menyaring; kalau tidak ada: 'Tidak ada panduan untuk "…"'; tombol tur membawa ke halaman yang benar lalu tur muncul lagi.
- Status QC: Ada temuan (PB-1, PB-2)

### 7. Halaman topik panduan (bergambar)
- Lokasi: `/lainnya/panduan/{topik}` — dari daftar Panduan. File: `resources/views/components/more/⚡guide-topic.blade.php`.
- Siapa: sama dengan Panduan; topik yang bukan untuk peran/jenis usaha itu dialihkan ke daftar Panduan.
- Cara pakai: 1. Baca langkah bernomor, tiap langkah ada gambar layar. 2. "Buka halamannya" pada langkah yang punya halaman. 3. Tombol utama (misalnya "Buka Kasir") dan "Tunjukkan di layar" kalau ada turnya. 4. "Sebelumnya" / "Selanjutnya" untuk pindah topik; "Semua panduan" untuk kembali.
- Aturan: topik terkunci menampilkan "Fitur ini ada di paket berbayar." (+ "Lihat paket" untuk pemilik, "Minta pemilik untuk naik paket." untuk yang lain) dan tautan ke halamannya disembunyikan.
- Hasil yang benar: nama tombol di teks sama dengan yang ada di layar. Sudah saya cocokkan semua nama tombol tebal di `GuideTopics.php` dengan Blade aslinya: cocok, kecuali yang ada di PB-7 dan PB-21 (dan yang lihat UM-2).
- Status QC: Ada temuan (PB-1, PB-7, PB-21)

### 8. Tur singkat di layar
- Lokasi: muncul sendiri saat pertama membuka Beranda (`home`), layar Jual toko (`pos`), Kasir warung (`fnb_cashier`), halaman Barang/Menu (`products`), dan cara pakai "Kenali barang tanpa barcode" (`visual`, toko saja). File: `resources/views/components/guide/tour.blade.php`, `resources/js/guide-tour.js`, `resources/views/partials/guide/`.
- Siapa: tiap pengguna sekali per tur.
- Cara pakai: 1. Kartu "Panduan i/n" menyorot satu bagian layar. 2. "Lanjut" / "Kembali"; "Lewati" kapan saja; langkah terakhir "Selesai".
- Aturan: selesai atau dilewati sama-sama dicatat sudah dilihat (`POST /panduan/{tur}/selesai`), jadi tidak muncul lagi. Kalau bagian yang disorot tidak ada di layar, kartu tampil di tengah.
- Hasil yang benar: tur tidak muncul dua kali; bisa diputar lagi dari Panduan atau lewat "Ulangi panduan".
- Status QC: Ada temuan (PB-1, PB-21). Posisi sorotan di HP sungguhan: Perlu cek manual di perangkat.

### 9. Ulangi panduan
- Lokasi: HP: Lainnya › tombol "Ulangi panduan" ('Tampilkan lagi tur singkat di Beranda, layar kasir & halaman barang/menu'). `POST /panduan/ulang`.
- Siapa: owner, admin, kasir.
- Cara pakai: 1. Ketuk "Ulangi panduan". 2. Buka lagi Beranda / layar kasir / halaman barang.
- Aturan: semua tur dan daftar "Mulai di sini" direset; tanda sudah membaca "Yang Baru" tidak ikut direset.
- Hasil yang benar: toast "Panduan akan muncul lagi di Beranda, layar kasir & halaman barang"; tur muncul lagi.
- Status QC: Ada temuan (PB-2, PB-21)

### 10. Daftar "Mulai di sini" (checklist pengguna baru)
- Lokasi: `/beranda`, kartu paling atas. File: `resources/views/components/guide/⚡checklist.blade.php`, `app/Support/Guide.php`.
- Siapa: pemilik saja, usaha berumur 30 hari atau kurang, belum disembunyikan.
- Cara pakai: 1. Ikuti langkah: tambah barang/menu → (warung: isi resep, atur meja) → metode bayar → struk → tambah kasir (tidak ada di Paket Gratis) → transaksi pertama. 2. Ketuk langkah untuk membuka halamannya. 3. Tombol silang untuk menyembunyikan; "Lihat panduan lengkap" ke Panduan.
- Aturan: langkah tercentang sendiri dari data (bukan dicentang manual).
- Hasil yang benar: centang muncul begitu langkah selesai; setelah disembunyikan muncul toast 'Daftar disembunyikan. Panduan bisa diulang dari menu Lainnya.'
- Status QC: OK (sudah ada test bawaan `tests/Feature/GuideTest.php`), catatan: teks toast menyebut "menu Lainnya" yang tidak ada di komputer (PB-2).

### 11. Yang Baru
- Lokasi: `/lainnya/yang-baru` — HP: Lainnya › Yang Baru; mode kasir: Akun › "Yang baru". File: `resources/views/components/more/⚡whats-new.blade.php`, isi di `config/changelog.php` (3 catatan: 13 Des, 8 Des, 6 Nov 2026).
- Siapa: owner, admin, kasir.
- Cara pakai: 1. Buka halamannya. 2. Baca daftar perubahan, terbaru di atas.
- Aturan: penanda "Ada pembaruan, ketuk untuk membaca" muncul kalau catatan terbaru belum dibuka; akun yang dibuat sesudah catatan terbaru tidak diberi penanda. Membuka halaman menghapus penanda.
- Hasil yang benar: penanda hilang setelah dibuka; isi sesuai perubahan yang benar-benar ada.
- Status QC: Ada temuan (PB-2, PB-16)

### 12. Ajakan ulasan
- Lokasi: `/beranda`, muncul sendiri sekitar 1 detik setelah halaman terbuka. File: `resources/views/components/review/⚡prompt.blade.php`, `app/Support/ReviewPrompt.php`.
- Siapa: pemilik saja, usaha sudah berjalan 30 hari atau lebih (bisa diubah admin), tur Beranda sudah dilihat minimal sehari sebelumnya, belum pernah mengirim ulasan.
- Cara pakai: 1. Ketuk bintang ("Bagaimana pengalaman Anda memakai Tosellba?"). 2. Isi "Apa yang paling membantu usaha Anda?" (atau "Apa yang perlu kami perbaiki?" kalau 3 bintang ke bawah). 3. Untuk 4–5 bintang boleh centang "Boleh ditampilkan di situs Tosellba beserta nama & usaha saya" lalu isi "Nama" dan "Usaha & kota". 4. "Kirim penilaian", atau "Nanti saja".
- Aturan: bintang wajib ('Pilih jumlah bintang dulu.'); isi 10–500 huruf; "Nanti saja" menunda 7 hari; ulasan masuk sebagai menunggu tinjauan dan hanya bisa tampil di landing kalau dicentang boleh tampil DAN 4 bintang ke atas DAN disetujui admin.
- Hasil yang benar: "Terima kasih! Penilaian Anda sudah kami terima dan dibaca langsung oleh tim Tosellba."; ajakan tidak muncul lagi.
- Status QC: OK (dibaca penuh; ada test bawaan `tests/Feature/ReviewPromptTest.php`). Tampilan di HP: Perlu cek manual di perangkat.

### 13. Daftar topik Panduan per jenis usaha
- Lokasi: `/lainnya/panduan`
- Siapa: lihat keterangan tiap topik (P = pemilik, A = admin, K = kasir).
- Cara pakai: ketuk topiknya.
- Aturan / isi:
  - TOKO
    - Mulai: "Langkah pertama" (P; Beranda) · "Kenali menu aplikasi" (P, A; 5 tombol bawah, ada tur Beranda) / "Kenali menu kasir" (K)
    - Jualan: "Mencatat penjualan" (semua; `/jual`, ada tur) · "Cetak & kirim struk atau invoice" (semua; detail transaksi, invoice) · "Terima QRIS & transfer" (P, A; Lainnya › Metode Pembayaran) · "Hutang pelanggan" (semua, fitur berbayar; layar bayar + Pelanggan) · "Shift kasir" (semua; Shift) · "Membatalkan transaksi" (P, A; detail transaksi)
    - Barang & stok (P, A): "Tambah & ubah barang" (Barang, ada tur) · "Import barang dari Excel" (Barang › Import) · "Restok & stok opname" (fitur berbayar; Pembelian, Stok Opname, Riwayat Stok) · "Kenali barang dari kamera" (fitur berbayar; Barang + Jual)
    - Laporan: "Penjualan & laba" (P, A; Laporan) · "Analisa usaha" (P, fitur berbayar)
    - Tim & akun (P): "Profil, logo & tampilan struk" (Pengaturan Toko, Tampilan Struk & Invoice) · "Tambah kasir & admin" (terkunci di Paket Gratis) · "Paket langganan"
  - WARUNG
    - Mulai: sama seperti toko (langkahnya ditambah resep dan meja)
    - Jualan: "Mencatat pesanan" (semua; `/kasir`, ada tur) · "Makan dulu, bayar nanti" (semua; Kasir + Meja & tagihan) · "Cetak & kirim struk atau invoice" (P, A) / "Cetak & kirim struk" (K) · "Terima QRIS & transfer" (P, A) · "Shift kasir" · "Membatalkan transaksi" (P, A) · "Internet putus saat jualan" (semua)
    - Menu (P, A): "Tambah & ubah menu" (ada tur) · "Import menu dari Excel" · "Level, ukuran & topping" (Katalog › Pilihan menu) · "Harga GoFood, GrabFood & ShopeeFood" (Katalog › Harga ojol)
    - Bahan & dapur: "Resep & modal per porsi" · "Bahan, isi kemasan & takaran" · "Cup, kotak & kantong bungkus" · "Belanja & hitung sisa bahan" (fitur berbayar) · "Denah meja & QR pesan sendiri" (semuanya P, A) · "Papan pesanan dapur" (semua)
    - Laporan dan Tim & akun: sama seperti toko
- Hasil yang benar: kasir tidak melihat topik pengelolaan; toko tidak melihat topik warung dan sebaliknya; tiap langkah punya gambar (dijaga test bawaan `tests/Feature/GuidePageTest.php`).
- Status QC: Ada temuan (PB-7)

## Temuan

<a id="pb-1"></a>

### PB-1 · Sedang · Terbukti: Tombol putar tur kasir untuk warung membawa ke kasir toko (/jual), bukan /kasir

> **Sudah diperbaiki 23 Desember 2026.** Tur kasir warung membuka kasir warung. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: routes/web.php (route `guide.replay`, `POST /panduan/{tour}/putar`, berada di luar grup middleware `tenant`); app/Support/GuideTopics.php:57-65; app/Support/CashierMode.php:33-36
- Skenario: pengguna warung (pemilik, admin, atau kasir) membuka Panduan lalu ketuk 'Layar kasir', atau buka topik "Mencatat pesanan" lalu ketuk "Tunjukkan di layar". Route ini tidak lewat middleware `tenant`, jadi `TenantContext::current()` kosong, usaha dianggap toko, dan pengguna diarahkan ke `/jual`. Di sana yang muncul tur kasir TOKO (soal scan barcode), di layar kasir yang bukan milik warung.
- Dampak: fitur "tunjukkan di layar" salah untuk semua pengguna warung; pengguna baru justru diajari layar yang salah, dan bisa mencatat penjualan di kasir toko (tanpa topping, meja, ojol). Test bawaan tidak menangkap karena `makeUserWithTenant()` mengisi konteks tenant secara statis.
- Arah perbaikan: pindahkan route `guide.replay` ke dalam grup `tenant`, atau ambil usaha dari `auth()->user()->current_tenant_id`.
- Bukti: `bukti/publik/QcPublikPanduanTest.php` — `test_bug_putar_tur_kasir_warung_diarahkan_ke_kasir_toko` dan `test_bug_kasir_warung_juga_diarahkan_ke_kasir_toko` lulus (redirect ke `/jual`); `test_pembanding_dengan_konteks_tenant_terisi_arahnya_benar` lulus.
- Cek ulang: terbukti di Chrome. Kasir warung mendarat di layar kasir toko. Tingkatnya saya turunkan dari Tinggi karena tidak ada data yang rusak.

<a id="pb-2"></a>

### PB-2 · Sedang · Terbukti: Di komputer tidak ada jalur menu ke Bantuan, Yang Baru, dan "Ulangi panduan"; penanda balasan baru tidak terlihat

> **Sudah diperbaiki 23 Desember 2026.** Bantuan, Yang baru, dan Ulangi panduan ada di menu akun kanan atas, dengan penanda balasan baru. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: app/Support/AppNav.php:29-83 (sidebar tidak memuat Bantuan / Yang Baru); resources/views/components/layouts/app.blade.php:151 dan 243-245 (menu akun hanya "Keluar"; navigasi bawah dibungkus `lg:hidden`)
- Skenario: pemilik memakai laptop (layar 1024px ke atas, bukan mode kasir). Tim Tosellba membalas laporannya. Di Beranda tidak ada tautan ke `/bantuan` maupun `/lainnya/yang-baru`, dan penanda "balasan baru" hanya ada di halaman Lainnya, yang tombolnya hanya ada di navigasi bawah HP.
- Dampak: pengguna komputer tidak tahu laporannya sudah dibalas dan tidak tahu ada pembaruan; Bantuan hanya ketemu lewat Panduan › "Masih bingung?". Tips panduan "Di komputer, menu yang sama ada di samping kiri" dan toast 'Panduan bisa diulang dari menu Lainnya' jadi tidak tepat.
- Arah perbaikan: tambahkan Bantuan (dengan angka balasan baru) dan Yang Baru ke sidebar atau menu akun desktop.
- Bukti: `bukti/publik/QcPublikMenuDesktopTest.php` — `test_bug_beranda_pemilik_tidak_punya_tautan_ke_bantuan_dan_yang_baru` lulus; pembandingnya (halaman Lainnya menampilkan "1 balasan baru dari tim Tosellba") lulus.

<a id="pb-3"></a>

### PB-3 · Sedang · Terbukti: Pemilik membuka Bantuan, penanda "balasan baru" milik kasir ikut hilang

> **Sudah diperbaiki 23 Desember 2026.** Penanda hanya hilang untuk laporan milik orang yang membuka. Pemilik tidak lagi diberi penanda untuk laporan karyawan, tetapi tetap bisa membacanya. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: resources/views/components/support/⚡index.blade.php, fungsi `mount()` (baris `SupportTicket::visibleTo(...)->whereNotNull('last_admin_reply_at')->update(['seen_at' => now()])`)
- Skenario: kasir mengirim laporan, tim membalas. Sebelum kasir membuka Bantuan, pemilik (yang melihat semua laporan usahanya) membuka `/bantuan`. Semua laporan yang terlihat pemilik ditandai sudah dibaca, termasuk milik kasir.
- Dampak: kasir tidak pernah mendapat penanda bahwa laporannya sudah dibalas.
- Arah perbaikan: tandai sudah dibaca hanya untuk laporan milik pengguna yang membuka (`where('user_id', auth()->id())`), atau simpan tanda baca per pengguna.
- Bukti: `bukti/publik/QcPublikBantuanTest.php` — `test_bug_pemilik_membuka_bantuan_menghapus_penanda_balasan_milik_kasir` lulus.

<a id="pb-7"></a>

### PB-7 · Sedang · Terbukti: Landing dan panduan menjanjikan hutang pelanggan, transfer, dan kartu untuk Warung, padahal kasir warung tidak punya

> **Sudah diperbaiki 23 Desember 2026.** Kasir warung sekarang punya transfer, kartu, dan hutang (lihat WD-5 dan SP-17). Hutang hanya di paket yang punya fiturnya.

- Lokasi: resources/views/welcome.blade.php:1298-1301 (kartu "QRIS, transfer & kartu" bertanda Toko + Warung, "Rekening tampil di kasir, tinggal salin."), :1459 ('Hutang pelanggan' bertanda Toko + Warung), :834 daftar warung; app/Support/GuideTopics.php:246-251 (topik "Terima QRIS & transfer" langkah Transfer juga untuk warung)
- Skenario: pemilik warung membaca landing, mendaftar, lalu mencari cara mencatat kasbon atau menerima transfer di Kasir. Kasir warung hanya punya "Uang pas", "QRIS", "Tunai…", Ojol, dan "Simpan, bayar nanti"; `CashierSyncController` tidak mengenal hutang; rekening transfer hanya dipakai di kasir toko (`sales/⚡pos.blade.php:591-593`). Panduan warung tetap menyuruh mengisi rekening lalu "Simpan metode pembayaran", yang tidak berpengaruh apa-apa di Kasir.
- Dampak: klaim publik tidak sesuai untuk pembeli warung (kasbon adalah kebutuhan umum warung); pemilik mengisi pengaturan yang tidak pernah tampil.
- Arah perbaikan: ubah tanda kedua kartu jadi Toko saja dan sembunyikan langkah Transfer di panduan warung, atau tambahkan transfer/hutang ke kasir warung.
- Bukti: jejak kode: `grep -i "transfer\|hutang\|debt"` di `resources/views/components/fnb/⚡cashier.blade.php` dan `⚡tables.blade.php` kosong; `PaymentMethods::enabled/accounts` hanya dipanggil di `sales/⚡pos.blade.php`. Tidak dibuatkan test.

<a id="pb-8"></a>

### PB-8 · Sedang · Dugaan: "Pembayaran via Midtrans" ditulis tetap di landing dan halaman legal, padahal kode mendahulukan QiosPay lalu Duitku

> **Sudah diperbaiki 24 Desember 2026.** Nama mitra pembayaran di landing, Syarat, dan Kebijakan Privasi mengikuti gateway yang sedang dinyalakan. Kalau belum ada yang menyala, tertulis umum "mitra pembayaran". Tes: `tests/Feature/LandingHonestyTest.php`.

- Lokasi: resources/views/welcome.blade.php:1903; resources/views/legal/terms.blade.php:63; resources/views/legal/privacy.blade.php:25 dan :61; app/Services/PaymentService.php:123-131
- Skenario: kalau produksi menyalakan QiosPay atau Duitku (urutan pilihnya QiosPay > Duitku > Midtrans), halaman publik dan Kebijakan Privasi tetap menyebut Midtrans sebagai pemroses pembayaran.
- Dampak: keterangan pihak ketiga di dokumen legal tidak benar; pembeli melihat nama gateway berbeda saat membayar.
- Arah perbaikan: ambil nama mitra pembayaran dari gateway yang aktif, atau tulis umum ("mitra pembayaran berizin").
- Bukti: jejak kode di atas. Yang belum bisa dipastikan: gateway mana yang dinyalakan di server produksi.

<a id="pb-9"></a>

### PB-9 · Sedang · Terbukti: Email kontak di landing, FAQ, dan halaman legal memakai alamat pengirim email sistem

> **Sudah diperbaiki 24 Desember 2026.** Alamat pengirim email tidak lagi ditampilkan sebagai kontak. Email kontak diisi di panel admin, Landing Page › Kontak. Selama kosong, pengunjung diarahkan ke Lainnya › Bantuan. **Emailnya masih perlu diisi.** Tes: `tests/Feature/LandingHonestyTest.php`, `tests/Feature/AdminLandingTest.php`.

- Lokasi: resources/views/welcome.blade.php:1824, :1928-1932; resources/views/legal/terms.blade.php:137; resources/views/legal/privacy.blade.php:110, :121 (semuanya `config('mail.from.address')`)
- Skenario: alamat kontak mengikuti `MAIL_FROM_ADDRESS`. Di `.env.example` isinya `halo@stoko.test` (nama lama, domain uji); di `.env` lokal isinya alamat pribadi di domain lain; kalau tidak diisi jadi bawaan Laravel `hello@example.com`. Kalau produksi memakai alamat no-reply, permintaan hapus data dan pertanyaan pembeli tidak sampai ke siapa pun.
- Dampak: satu-satunya kontak publik (dan jalur resmi permintaan data menurut Kebijakan Privasi) bisa salah alamat.
- Arah perbaikan: buat pengaturan kontak sendiri (misalnya `config('services.support.email')` atau lewat panel admin) dan pakai itu di semua halaman publik.
- Bukti: jejak kode di atas; `.env.example` baris `MAIL_FROM_ADDRESS`.

<a id="pb-11"></a>

### PB-11 · Sedang · Terbukti: Klaim struk "dengan logo" di printer Bluetooth dan "0 instal" tidak sesuai cara cetak Bluetooth

> **Sudah diperbaiki 24 Desember 2026.** Landing, tanya jawab, dan Tampilan Struk sekarang menyebut bahwa cetak Bluetooth memakai aplikasi RawBT dan tidak mencetak logo. Tes: `tests/Feature/LandingHonestyTest.php`.

- Lokasi: resources/views/welcome.blade.php:1322 ("Printer 58/80 mm dengan logo & QR Instagram"); app/Support/Site.php:158 (FAQ printer) dan angka '0 instal — … tanpa pasang aplikasi'; app/Support/ReceiptEscPos.php (catatan kelas: "tanpa logo gambar")
- Skenario: pemilik membeli printer thermal Bluetooth sesuai FAQ, mengunggah logo, lalu mencetak lewat "Printer Bluetooth". Struk keluar tanpa logo, dan cetak Bluetooth di Android butuh memasang aplikasi RawBT.
- Dampak: hasil tidak sesuai janji landing justru untuk printer yang disarankan; halaman Tampilan Struk tidak memberi peringatan.
- Arah perbaikan: sebutkan di landing/FAQ dan di Tampilan Struk bahwa logo hanya keluar lewat "Dialog cetak", dan bahwa cetak Bluetooth butuh RawBT; atau cetak logo sebagai gambar ESC/POS.
- Bukti: jejak kode di atas; panduan sendiri menulis "lewat aplikasi RawBT" (GuideTopics.php:303).

<a id="pb-18"></a>

### PB-18 · Sedang · Terbukti: Halaman legal belum menyebut siapa "kami"

> **Tempatnya sudah ada (24 Desember 2026), isinya belum.** Nama penyelenggara dan alamat diisi di panel admin, Landing Page › Kontak, lalu tampil di Syarat dan Kebijakan Privasi. Tinjauan ahli hukum juga masih perlu.

- Lokasi: resources/views/legal/terms.blade.php:3; resources/views/legal/privacy.blade.php:1-8
- Skenario: Syarat dan Kebijakan Privasi menyebut "Tosellba (kami)" sebagai pengendali data tanpa nama badan usaha/penanggung jawab dan alamat; kontaknya hanya email (lihat PB-9). docs/SPEC.md sendiri mencatat isinya masih draf yang wajib ditinjau ahli hukum.
- Dampak: belum layak dipakai di produksi; pembeli tidak tahu berurusan dengan siapa.
- Arah perbaikan: isi identitas penyelenggara dan minta tinjauan hukum sebelum rilis.
- Bukti: jejak kode di atas.

<a id="pb-4"></a>

### PB-4 · Rendah · Terbukti: Sekadar membuka Bantuan mengubah urutan laporan di kotak masuk tim

> **Sudah diperbaiki 25 Desember 2026.** Membuka Bantuan hanya menandai laporan sendiri yang balasannya belum dibaca, dan tidak lagi memajukan `updated_at`. Urutan di kotak masuk tim hanya berubah kalau ada pesan baru. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/components/support/⚡index.blade.php `mount()`; resources/views/components/admin/⚡support.blade.php (daftar diurutkan `latest('updated_at')`)
- Skenario: pengguna yang laporannya pernah dibalas membuka `/bantuan` tanpa menulis apa-apa. `update()` ikut memajukan `updated_at` semua laporan yang pernah dibalas, setiap kali halaman dibuka.
- Dampak: laporan lama naik ke atas di panel admin (dan "diperbarui … lalu" jadi salah), laporan baru dari usaha lain tergeser ke bawah.
- Arah perbaikan: perbarui `seen_at` tanpa menyentuh `updated_at` (matikan timestamps untuk update itu), dan hanya kalau memang ada yang belum dibaca.
- Bukti: `bukti/publik/QcPublikBantuanTest.php` — `test_bug_membuka_bantuan_mengubah_updated_at_dan_urutan_laporan` lulus.

<a id="pb-5"></a>

### PB-5 · Rendah · Terbukti: Laporan "Selesai" masih bisa dibalas dan terbuka lagi; balasan tidak dibatasi

> **Sudah diperbaiki 25 Desember 2026.** Balasan ke laporan Selesai ditolak dengan pesan "Laporan ini sudah selesai. Kalau masalahnya muncul lagi, kirim laporan baru di atas." Balasan dibatasi 20 per jam per akun. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/components/support/⚡index.blade.php, fungsi `replyTo()`
- Skenario: kotak balas disembunyikan untuk laporan Selesai, tapi aksi `replyTo` tidak memeriksa status: panggilan langsung tetap menambah pesan dan mengubah status jadi `open`. Batas 5 per jam hanya untuk laporan baru; 40 balasan beruntun diterima semua.
- Dampak: laporan yang sudah ditutup tim bisa dibuka lagi diam-diam; satu akun bisa membanjiri kotak masuk tim.
- Arah perbaikan: tolak balasan kalau status `closed`, dan beri batas jumlah balasan per jam.
- Bukti: `bukti/publik/QcPublikBantuanTest.php` — `test_bug_laporan_selesai_masih_bisa_dibalas_lewat_panggilan_langsung` dan `test_bug_balasan_tidak_dibatasi` lulus.

<a id="pb-6"></a>

### PB-6 · Rendah · Terbukti: `/bantuan?dari[]=x` menghasilkan error 500

> **Sudah diperbaiki 24 Desember 2026.** Parameter yang bukan teks dianggap kosong. Berlaku juga di halaman pembayaran dan atur ulang kata sandi. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: resources/views/components/support/⚡index.blade.php `mount()` baris `$dari = (string) request()->query('dari', '');`
- Skenario: alamat dibuka dengan parameter `dari` berbentuk array (misalnya dari tautan yang rusak atau pemindai otomatis). Muncul "Array to string conversion".
- Dampak: halaman Bantuan gagal dibuka dan error tercatat di log; tidak ada data yang bocor.
- Arah perbaikan: pakai `request()->string('dari')` atau abaikan kalau bukan teks.
- Bukti: `bukti/publik/QcPublikBantuanTest.php` — `test_bug_parameter_dari_berupa_array_membuat_error_500` lulus (HTTP 500).

<a id="pb-10"></a>

### PB-10 · Rendah · Terbukti: "Coba gratis semua fitur" padahal trial tidak termasuk tambah cabang dan dibatasi 2 kasir + 1 admin

> **Sudah diperbaiki 25 Desember 2026.** Tulisannya sekarang "fitur berbayar" untuk satu outlet; batas kasir dan admin disebut di bagian Harga dan di Syarat (angkanya dibaca dari `config/plans.php`). Isi paket trial tidak diubah. Angka landing yang sudah pernah disimpan dari panel admin (Landing Page) tidak ikut berubah: betulkan di panel. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php:527, :679, :1646, :1660; app/Support/Site.php (angka 'Trial gratis semua fitur, tanpa kartu kredit.'); resources/views/legal/terms.blade.php:62; config/plans.php (paket `trial`: `multi_outlet` false, `kasir` 2, `admin` 1)
- Skenario: calon pembeli yang punya dua cabang mendaftar untuk mencoba multi outlet selama trial; menu Tambah Cabang tidak tersedia.
- Dampak: klaim "semua fitur" tidak sepenuhnya benar (deskripsi paket di config sendiri menulis "semua fitur penting").
- Arah perbaikan: tulis "hampir semua fitur" / "semua fitur kasir" dan sebut pengecualiannya, atau buka multi outlet di trial.
- Bukti: jejak kode di atas.

<a id="pb-12"></a>

### PB-12 · Rendah · Terbukti: Klaim kecepatan tanpa data dan saling berbeda

> **Sudah diperbaiki 24 Desember 2026.** Semua klaim menit dihapus dari halaman depan dan halaman daftar.

- Lokasi: resources/views/welcome.blade.php:695 ("Kurang dari 5 menit sampai jualan"), :899-900 ("<1 menit setup toko"), :935, :1126 ("rata-rata kurang dari 5 menit"), :1856, :1859 ("Setup 1 menit"); resources/views/components/auth/⚡register.blade.php:85 ("Cukup 1 menit")
- Skenario: satu halaman menyebut 1 menit, di bawah 1 menit, dan 5 menit; kata "rata-rata" menyiratkan ada pengukuran.
- Dampak: bertentangan dengan aturan landing sendiri (docs/SPEC.md: klaim kecepatan hanya kalau ada data; `tests/Feature/LandingHonestyTest.php`).
- Arah perbaikan: pakai satu kalimat tanpa angka ukur, atau angka dari data nyata.
- Bukti: jejak kode di atas.

<a id="pb-13"></a>

### PB-13 · Rendah · Dugaan: "Diuji di toko sungguhan." di footer

> **Sudah diperbaiki 24 Desember 2026.** Kalimat itu dihapus.

- Lokasi: resources/views/welcome.blade.php:1947
- Skenario: docs/SPEC.md masih mencatat uji di warung sungguhan sebagai kriteria yang belum selesai.
- Dampak: klaim bisa belum benar.
- Arah perbaikan: hapus sampai ujinya selesai.
- Bukti: jejak dokumen. Yang belum bisa dipastikan: apakah uji lapangan sebenarnya sudah dilakukan di luar catatan SPEC.

<a id="pb-14"></a>

### PB-14 · Rendah · Terbukti: "Pesan ke supplier lewat WhatsApp" bertanda Toko, padahal hanya ada di warung

> **Sudah diperbaiki 25 Desember 2026.** Kartunya sekarang "Supplier & belanja: catat belanja per supplier, stok bertambah saat barang datang", benar untuk toko dan warung. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php:1460
- Skenario: pemilik toko mencari tombol WhatsApp di Pembelian/Supplier; tidak ada (hanya ada di `fnb/⚡purchases`).
- Dampak: klaim tidak sesuai untuk toko.
- Arah perbaikan: tandai Warung saja, atau ubah teksnya untuk toko.
- Bukti: `grep -i "wa.me\|whatsapp"` di view pembelian dan supplier toko kosong.

<a id="pb-15"></a>

### PB-15 · Rendah · Terbukti: FAQ masih bilang "Mode offline untuk Toko menyusul", padahal kasir darurat toko sudah ada

> **Sudah diperbaiki 25 Desember 2026.** Kartu "Internet putus, tetap jualan" dan "Tetap jalan offline" bertanda Toko dan Warung. FAQ bawaan menjelaskan kasir darurat toko beserta batasnya (belum bisa diskon, mencatat hutang, dan mencetak struk). FAQ yang sudah disimpan di panel admin tidak ikut berubah: betulkan di panel. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: app/Support/Site.php:160; resources/views/welcome.blade.php:957-975 dan :1454 (offline hanya bertanda Warung)
- Skenario: toko membaca FAQ dan mengira kasirnya mati total saat internet putus; padahal `/jual` sudah punya kasir darurat (`public/sw.js` baris 9, `resources/js/offline-sell.js`).
- Dampak: landing merendahkan fitur yang sudah ada.
- Arah perbaikan: perbarui FAQ dan tanda kartunya (dengan batasannya: belum bisa cetak struk offline).
- Bukti: jejak kode di atas.

<a id="pb-16"></a>

### PB-16 · Rendah · Terbukti: Kalimat kecil yang tidak sesuai layar: "Cuma butuh email & nomor HP" dan "import dari Excel"

> **Sudah diperbaiki 25 Desember 2026.** Tertulis "Cukup isi nama, email, dan kata sandi." Kalimat import dari Excel dibiarkan, karena file .xlsx sekarang memang bisa diimport (lihat BR-19). Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php:1138, :1139; app/Support/Guide.php (langkah barang); config/changelog.php
- Skenario: form daftar meminta Nama lengkap, Email, dan Kata sandi (Nomor HP justru boleh kosong). Import hanya menerima file CSV, file .xlsx ditolak.
- Dampak: membingungkan pengguna baru.
- Arah perbaikan: tulis "nama, email, dan kata sandi"; tulis "dari Excel (simpan sebagai CSV)".
- Bukti: `resources/views/components/auth/⚡register.blade.php` (aturan validasi), `resources/views/components/products/⚡import.blade.php` (`mimes:csv,txt`).

<a id="pb-17"></a>

### PB-17 · Rendah · Terbukti: Kartu "Semua fitur, satu harga" menampilkan harga perkenalan tanpa keterangan

> **Sudah diperbaiki 25 Desember 2026.** Selama promo berlaku, kartu itu menulis "Harga perkenalan s.d. (tanggal). Harga normal Rp …". Setelah promo habis keterangannya hilang sendiri. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php:1056-1057
- Skenario: tertulis "Rp 35.000 /bulan per outlet" tanpa keterangan bahwa itu harga perkenalan sampai 28 Feb 2027 (di bagian Harga keterangannya ada).
- Dampak: pembeli bisa mengira itu harga tetap.
- Arah perbaikan: pakai komponen harga yang sama dengan bagian Harga (`x-plan-price`).
- Bukti: jejak kode di atas.

<a id="pb-19"></a>

### PB-19 · Rendah · Terbukti: Kelengkapan SEO dan mesin pencari di halaman publik

> **Sudah diperbaiki 25 Desember 2026.** Halaman depan punya canonical, gambar pratinjau 1200×630 (`public/images/og-tosellba.jpg`), dan kartu Twitter. Semua halaman selain halaman depan, legal, masuk, dan daftar diberi noindex, termasuk link undangan testimoni dan pesan dari meja. Ada `/sitemap.xml` berisi lima halaman publik. `robots.txt` tidak diubah; baris `Sitemap:` butuh alamat lengkap, jadi ditambahkan setelah domainnya pasti. Belum dicek: pratinjau di WhatsApp sungguhan (butuh alamat yang bisa dibuka dari internet). Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php:1-21; public/robots.txt; resources/views/components/⚡testimonial-submit.blade.php
- Skenario: landing tidak punya canonical, og:image, dan kartu Twitter; tidak ada sitemap; `robots.txt` membolehkan semua; halaman `/testimoni/{token}` tidak diberi noindex.
- Dampak: pratinjau saat dibagikan di WhatsApp tanpa gambar; link undangan bisa terindeks kalau tersebar.
- Arah perbaikan: tambah og:image + canonical, noindex untuk halaman token.
- Bukti: jejak kode di atas.

<a id="pb-20"></a>

### PB-20 · Rendah · Terbukti: Halaman error: tombol dan kontak kurang pas

> **Sudah diperbaiki 25 Desember 2026.** "Ke Beranda" membawa pengguna yang sudah masuk ke Beranda aplikasi, dan di panel admin ke dasbor panel. Bagian bawah menautkan ke Bantuan untuk yang sudah masuk, atau ke email kontak kalau sudah diisi di panel. "Masuk lagi" di panel admin membuka halaman masuk panel. Halaman 402 dibiarkan: tidak dipakai dan tidak mengganggu. Batasnya: alamat yang tidak dikenal sama sekali tidak membuka sesi, jadi di situ tombolnya tetap ke halaman depan. Aturannya di `app/Support/ErrorPage.php`. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/errors/ (layout dan 419, 402)
- Skenario: "Ke Beranda" membawa pengguna yang sedang login ke landing `/`, bukan `/beranda`; footer "Butuh bantuan? Hubungi tim Tosellba." tanpa tautan atau kontak; 419 "Masuk lagi" selalu ke login toko walau terjadi di panel admin; halaman 402 tidak pernah dipakai (tidak ada `abort(402)`).
- Dampak: pengguna yang kena error tidak punya jalan cepat kembali atau menghubungi.
- Arah perbaikan: arahkan ke `/beranda` kalau login, beri tautan kontak/Bantuan.
- Bukti: jejak kode di atas.

<a id="pb-21"></a>

### PB-21 · Rendah · Terbukti: Kata di layar tidak seragam untuk warung dan kasir

> **Sudah diperbaiki 25 Desember 2026.** Tombol di halaman depan untuk yang sudah masuk bertuliskan "Buka aplikasi". Pesan "Ulangi panduan" mengikuti peran dan jenis usaha (kasir tidak lagi disebut punya halaman barang; warung disebut halaman menu). Tombol bawah warung sudah bernama "Kasir" sejak perbaikan WD-10, jadi teks tur dan panduan sudah cocok. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: resources/views/welcome.blade.php (tombol "Buka Toko"); resources/views/partials/bottom-nav.blade.php:9; resources/views/partials/guide/home-tour.blade.php:24; app/Support/GuideTopics.php:214; routes/web.php (toast `guide.reset`)
- Skenario: pengguna warung yang login melihat tombol "Buka Toko" di landing; tur Beranda dan panduan warung menyebut 'Menu Kasir' / "Buka **Kasir**" sementara tombol di bawah layar HP bertuliskan "Jual"; toast "Ulangi panduan" menyebut Beranda dan halaman barang juga untuk kasir yang tidak punya halaman barang.
- Dampak: pengguna baru mencari tombol dengan nama yang tidak ada.
- Arah perbaikan: label navigasi bawah warung jadi "Kasir"; tombol landing "Buka aplikasi"; toast menyesuaikan peran.
- Bukti: jejak kode di atas.

## Belum dicek

- Tampilan dan posisi sorotan tur di HP sungguhan (hanya dibaca dari kode).
- Tampilan landing di berbagai lebar layar dan animasinya.
- Apakah panel admin benar-benar tidak menampilkan resep/HPP seperti janji Syarat bagian 4 (di luar berkas yang saya baca).
- Kasus tepi penanda "Yang Baru" dan syarat munculnya ajakan ulasan tidak saya uji ulang (mengandalkan `WhatsNewTest` dan `ReviewPromptTest` bawaan, yang tidak saya jalankan sendiri).
- Pencocokan satu per satu berkas gambar panduan dengan langkahnya (mengandalkan `GuidePageTest` bawaan).
- PWA: `manifest.json` hanya punya ikon SVG dan `start_url` `/beranda`; pemasangan ke layar utama di Android/iOS belum dicoba di perangkat.
- Gateway pembayaran dan alamat email yang dipakai di server produksi (menentukan PB-8 dan PB-9).

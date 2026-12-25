# Beranda, laporan, dan analisa usaha

[← Ringkasan QC](README.md)

9 fitur · 18 temuan (3 Tinggi, 8 Sedang, 7 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Beranda
- Lokasi: `/beranda` — menu "Beranda" (sidebar / bottom-nav). Kasir tidak punya tautannya di rel kasir, tapi bisa membuka lewat URL.
- Siapa: semua peran, semua paket, toko & warung. Kasir tidak melihat "Untung (perkiraan)", tombol "Kelola Barang/Menu", "Semua", dan "Lihat semua".
- Cara pakai:
  1. Buka Beranda. Kartu "Penjualan hari ini" menampilkan total hari ini, "7 hari terakhir Rp …", grafik batang 7 hari (sentuh batang untuk angkanya), lencana "+N% vs kemarin".
  2. Di bawahnya: "Transaksi", "Rata-rata / transaksi", "Untung (perkiraan)" (owner/admin).
  3. Kartu "Ramai per jam" (lencana "Puncak HH.00") dan "Metode bayar hari ini" (Tunai, QRIS, Hutang; Transfer/Kartu/Ojol hanya kalau ada transaksinya).
  4. Kartu "Perlu perhatian" (lencana HABIS / MENIPIS, tautan "Lihat semua"), "Hampir kedaluwarsa" (SEGERA / PERHATIAN), "{Barang/Menu} paling laris" (7 hari), "Transaksi terakhir" (5 terbaru, tautan "Semua" ke Laporan).
  5. Tombol "Kelola {Barang/Menu}" dan "Mulai Jual".
- Aturan: hanya transaksi selesai yang dihitung (dibatalkan dan "Belum bayar" tidak); "hari ini" = tanggal `created_at` (waktu transaksi terjadi, termasuk transaksi offline yang dikirim belakangan); persen "vs kemarin" = dibanding kemarin sampai jam yang sama; "Perlu perhatian" paling banyak 5 habis + 5 menipis; keadaan kosong: "Belum ada transaksi hari ini", "Terisi otomatis setelah transaksi pertama hari ini.", "Stok aman terkendali", "Belum ada penjualan minggu ini.", "Belum ada transaksi" + tombol "Mulai Jualan".
- Hasil yang benar: angka hari ini sama dengan Laporan › "Hari ini"; transaksi batal/belum bayar tidak ikut total.
- Status QC: Ada temuan (LP-1, LP-2, LP-3, LP-4, LP-9, LP-10, LP-11, LP-13). Animasi angka dan grafik sentuh: perlu cek manual di perangkat.

### 2. Penjualan & laba (Laporan)
- Lokasi: `/laporan` — menu "Laporan"; juga dari Beranda › "Semua".
- Siapa: owner & admin (kasir 403); semua paket; toko & warung. Paket Gratis: layar hanya 30 hari terakhir.
- Cara pakai:
  1. Pilih periode "Hari ini" / "Minggu ini" / "Bulan ini".
  2. Baca kartu "Total penjualan" (lencana "+N% vs kemarin / minggu lalu / bulan lalu"), grafik "Per jam" atau "Per hari" ("Tertinggi …", "Belum berjalan"), lalu "Transaksi", "Rata-rata / transaksi", "Untung (perkiraan)" + "Margin N%", "{Barang/Menu} terjual".
  3. Owner: kartu "Analisa usaha" (ikon gembok kalau paketnya belum punya).
  4. Rincian: "Metode bayar", "Jenis pesanan" (warung), "{Barang/Menu} terlaris" ("menurut jumlah terjual", 8 teratas).
  5. Daftar "Transaksi": ketuk satu baris untuk membuka detailnya (`/jual/{id}`); label "Dibatalkan" / "Belum bayar"; "{n} dibatalkan (tidak dihitung)".
  6. Tombol atas: "Riwayat stok" (toko), "Catatan perubahan", "Unduh".
- Aturan: minggu mulai Senin; total hanya transaksi selesai; daftar hanya 50 transaksi terbaru ("Menampilkan 50 transaksi terbaru dari M."); kalau belum ada harga modal sama sekali, untung diganti tulisan "Isi harga modal di {barang/menu}"; Paket Gratis melihat pita "Paket Gratis menampilkan laporan mulai {tanggal}. Data lebih lama tetap milik Anda: unduh lengkap lewat tombol Excel, atau lihat di layar ini dengan Paket Lengkap."; kosong: "Belum ada transaksi" / "Transaksi {hari ini…} akan muncul di sini."
- Hasil yang benar: total = jumlah `total_amount` transaksi selesai pada periode; rincian metode bayar jika dijumlah = total.
- Status QC: Ada temuan (LP-1, LP-2, LP-3, LP-5, LP-9, LP-12, LP-14, LP-15).

### 3. Unduh laporan: Excel
- Lokasi: `/laporan` › tombol "Unduh" › jendela "Unduh laporan" › tombol "Excel" (`/laporan/unduh?period=…&from=…&to=…`).
- Siapa: owner & admin; semua paket (Excel tidak dibatasi 30 hari).
- Cara pakai: 1. Ketuk "Unduh". 2. Pilih "Hari ini" / "Minggu ini" / "Bulan ini" / "Bulan lalu" / "Pilih tanggal" (isi "Dari" dan "Sampai"). 3. Ketuk "Excel". Berkas `penjualan-{nama-usaha}-{tanggal}.xlsx` terunduh.
- Aturan: 4 lembar: "Ringkasan" (Total penjualan, Jumlah transaksi, Rata-rata per transaksi, Total diskon, {Barang/Menu} terjual, Estimasi untung atau "Harga modal belum diisi", Transaksi dibatalkan, tabel Metode bayar, tabel Jenis pesanan), "Transaksi" (termasuk yang dibatalkan + alasannya; yang belum bayar tidak ikut), "Rincian {barang/menu}", "{Barang/Menu} terlaris". Tanggal "Sampai" lebih awal dari "Dari" ditukar otomatis; rentang lebih dari 366 hari dipotong diam-diam ke 366 hari terakhir; format tanggal salah ditolak.
- Hasil yang benar: angka Ringkasan sama dengan layar Laporan untuk periode yang sama; berkas terbuka di Excel/Sheets tanpa peringatan; angka berupa angka (bisa dijumlah).
- Status QC: Ada temuan (LP-1, LP-3, LP-7, LP-12). Membuka berkas di Excel/Google Sheets HP: perlu cek manual di perangkat.

### 4. Unduh laporan: Cetak / PDF (A4)
- Lokasi: jendela "Unduh laporan" › tombol "Cetak / PDF" (`/laporan/cetak`).
- Siapa: owner & admin; batas 30 hari Paket Gratis berlaku.
- Cara pakai: 1. Pilih periode seperti di atas. 2. Ketuk "Cetak / PDF". 3. Di halaman cetak: "Cetak / Simpan PDF", "Unduh Excel", atau "Tutup".
- Aturan: isi: Total penjualan, Transaksi, {Barang/Menu} terjual, Estimasi untung ("–" kalau modal belum diisi), Metode bayar, Jenis pesanan, 20 terlaris, semua transaksi (yang batal dicoret + "Batal: alasan"), baris "Total (N transaksi selesai)". Paket Gratis: catatan "Paket Gratis: hanya transaksi mulai …".
- Hasil yang benar: sama dengan Excel untuk periode yang sama (kecuali batas 30 hari).
- Status QC: Ada temuan (LP-1, LP-2). Hasil cetak/simpan PDF dari browser HP: perlu cek manual di perangkat.

### 5. Unduh data penjualan saat paket habis (arsip)
- Lokasi: `/paket-habis` › "Unduh data penjualan" ("Excel 12 bulan terakhir. Data tetap milik Anda, tanpa harus memperpanjang.") → `/paket-habis/unduh`.
- Siapa: owner saja (admin/kasir 403); usaha yang disuspend ditolak ("Usaha ini sedang disuspend.").
- Cara pakai: 1. Saat paket habis, aplikasi membuka halaman paket habis. 2. Ketuk "Unduh data penjualan". 3. Berkas Excel 366 hari terakhir terunduh (isi sama dengan Excel di atas).
- Aturan: tidak butuh paket aktif; tanpa batas riwayat.
- Hasil yang benar: owner selalu bisa mengambil datanya walau terkunci.
- Status QC: Ada temuan (LP-7).

### 6. Analisa usaha
- Lokasi: `/laporan/analisa` (`?bulan=2026-12`) — Laporan › kartu "Analisa usaha"; Lainnya › "Analisa Usaha".
- Siapa: owner saja; paket dengan fitur `business_analysis` (Trial & Lengkap; Gratis terkunci); toko & warung.
- Cara pakai:
  1. Buka halaman; pindah bulan dengan panah kiri/kanan.
  2. Kalau belum ada penjualan: "Belum ada penjualan" + tombol "Isi biaya & modal".
  3. Baca lencana kesimpulan ("Arahnya untung", "Untung", "Arahnya rugi", "Rugi", "Masih awal", "Data sedikit", "Biaya belum diisi", "Modal belum lengkap").
  4. Bagian: "Hitungannya", "Balik modal", "Uangnya ke mana?", "Uang yang jadi stok sekarang", "Hasilnya", "Saran" ("Lihat N saran lainnya"), "Laba bersih per bulan", "Jam ramai", "{Menu/Barang} Anda" (tab Laris & untung, Penarik pembeli, Laris untung tipis, Untung besar kurang laris, Kurang laris, Tidak terjual, Di bawah modal, Belum ada modal), "Cara menghitungnya".
  5. Tombol "Biaya & modal" membuka pop-up isian biaya.
- Aturan: laba bersih = omzet (setelah diskon) − modal barang − potongan ojol − biaya; kesimpulan untung/rugi baru muncul setelah 5 hari jualan penuh; balik modal setelah 30 hari data; kalau lebih dari 10% penjualan belum punya harga modal, tidak disimpulkan; modal salah ketik (≥ 1,3× harga jual) yang sudah dibetulkan memakai modal sekarang; penjualan sebelum jam 05.00 dianggap lanjutan malam sebelumnya kalau malam itu masih ada penjualan jam 18.00 ke atas; "Jam ramai" muncul setelah 100 transaksi.
- Hasil yang benar: "Hitungannya" kalau dijumlah ulang pas; kesimpulan tidak muncul kalau datanya belum cukup.
- Status QC: Ada temuan (LP-9, LP-18); aturan 5 hari / 30 hari / 10% / 1,3× cocok dengan kode dan test yang ada. Tampilan grafik: perlu cek manual di perangkat.

### 7. Biaya & modal (pop-up di Analisa usaha)
- Lokasi: `/laporan/analisa` › "Biaya & modal" (atau "Isi biaya & modal", "Isi modal awal").
- Siapa: owner + fitur `business_analysis`.
- Cara pakai: 1. Isi "Biaya rutin": "Sewa tempat", "Gaji karyawan", "Listrik & air", "Gas LPG" (warung), "Internet & pulsa"; pilih "per bulan / per tahun / per minggu / per hari buka / sekali saja". 2. "+ Biaya lain" untuk baris sendiri. 3. Warung: "Potongan aplikasi ojol" (persen per aplikasi). 4. "Modal awal (opsional)". 5. Lihat "Kira-kira sebulan", ketuk "Simpan" → toast "Biaya & modal disimpan".
- Aturan: paling banyak 30 baris; nama wajib, maks 40 huruf; angka maks Rp 10 miliar ("Angkanya terlalu besar."); modal maks Rp 1 triliun; potongan ojol 0–60; daftar berlaku mulai bulan yang sedang dibuka sampai ada daftar bulan yang lebih baru; bulan sebelum daftar pertama memakai daftar pertama; "sekali saja" hanya untuk bulan itu; kalau sudah pindah usaha: "Belum disimpan. Anda sudah pindah ke …, buka lagi formnya."
- Hasil yang benar: angka Analisa langsung berubah setelah simpan; biaya bulan lama tidak ikut berubah saat bulan ini diubah.
- Status QC: OK (penjaga peran, fitur paket, pindah usaha, dan batas angka sudah ada di kode dan test bawaan).

### 8. Catatan Perubahan
- Lokasi: `/laporan/catatan` — Laporan › "Catatan perubahan"; Lainnya › "Catatan Perubahan".
- Siapa: owner & admin; semua paket; toko & warung.
- Cara pakai: 1. Pilih waktu "Hari ini" / "Minggu ini" / "Bulan ini" / "Semua". 2. Pilih jenis "Semua" / "Harga & menu" / "Stok" / "Pembatalan". 3. Baca daftar: judul, rincian, nama pelaku + waktu. 30 baris per halaman.
- Aturan: diisi otomatis; yang dicatat: nama, harga jual, aktif/nonaktif barang/menu; transaksi dibatalkan (pelaku + alasan); stok toko/bahan yang diubah manual. Tidak dicatat: stok karena penjualan/batal, harga modal. Tidak bisa diubah atau dihapus dari aplikasi. Pelaku kosong tampil "Sistem". Kosong: "Belum ada perubahan pada periode ini."
- Hasil yang benar: setiap perubahan harga/stok manual/pembatalan punya satu baris dengan pelaku yang benar.
- Status QC: Ada temuan (LP-6, LP-8, LP-16).

### 9. Semua Cabang
- Lokasi: `/laporan/cabang` (`?period=today|7d|30d|month`) — sidebar Laporan › "Semua cabang" (muncul kalau usaha punya cabang) dan ikon grafik di samping "Pusat & cabang".
- Siapa: owner saja.
- Cara pakai: 1. Pilih "Hari ini" / "7 hari" / "30 hari" / "Bulan ini". 2. Baca kartu "Omzet semua cabang", "Transaksi", "Perkiraan laba" dan tabel "Toko / Omzet / Transaksi / Laba" per pusat & cabang, baris "Total N toko".
- Aturan: hanya pusat + cabang milik owner yang login dalam satu grup; transaksi batal/belum bayar tidak dihitung.
- Hasil yang benar: angka tiap baris sama dengan Laporan di cabang itu untuk periode yang sama.
- Status QC: Ada temuan (LP-1, LP-4, LP-17).

## Temuan

<a id="lp-1"></a>

### LP-1 · Tinggi · Terbukti: Diskon dan tukar poin tidak mengurangi "Untung" di Beranda, Laporan, Excel, cetak, dan Semua cabang

> **Sudah diperbaiki 23 Desember 2026.** Semua tempat memakai satu hitungan (`SalesReport::profit`). Untung per barang tetap sebelum diskon dan diberi keterangan.

- Lokasi: `resources/views/components/dashboard/⚡index.blade.php:38`, `resources/views/components/reports/⚡index.blade.php:52` (margin di baris 126), `app/Support/SalesReport.php:74,90,98`, `app/Http/Controllers/ReportExportController.php` (lembar Ringkasan & Rincian), `resources/views/components/reports/⚡branches.blade.php:44`. Penyebab: `SaleService::store` menyimpan diskon hanya di `sales.discount_amount`; `sale_items.subtotal` dan harga tetap sebelum diskon, `sale_items.discount_amount` tidak pernah diisi.
- Skenario: barang modal Rp 60.000, harga jual Rp 70.000. Jual 2 dengan diskon Rp 15.000 → Total penjualan Rp 125.000, modal Rp 120.000, untung sebenarnya Rp 5.000. Yang tampil: "Untung (perkiraan)" Rp 20.000 dan "Margin 16%" (seharusnya Rp 5.000 dan 4%). Sama di Beranda, Excel ("Estimasi untung" 20.000 tepat di bawah "Total diskon" 15.000), cetak, dan "Perkiraan laba" Semua cabang. Analisa usaha untuk transaksi yang sama menampilkan laba kotor Rp 5.000. Diskon 100%: Total penjualan Rp 0 tapi untung Rp 10.000 (sebenarnya rugi Rp 60.000).
- Dampak: semua usaha yang memberi diskon atau menerima tukar poin melihat untung lebih besar dari kenyataan, sebesar total diskon. Dua halaman memberi dua angka laba kotor yang berbeda.
- Arah perbaikan: untung = Σ(harga jual − modal) × jumlah − Σ `sales.discount_amount` (transaksi selesai), di lima tempat itu; idealnya satu fungsi bersama.
- Bukti: `test_01_diskon_tidak_mengurangi_untung`, `test_01b_diskon_penuh_untung_tetap_positif` (lulus).

<a id="lp-6"></a>

### LP-6 · Tinggi · Terbukti: Stok (dan harga beli) yang diubah lewat form "Ubah barang" tidak tercatat di Catatan perubahan maupun Riwayat stok

> **Sudah diperbaiki 23 Desember 2026.** Dikerjakan bersama BR-2. Harga beli juga masuk Catatan Perubahan.

- Lokasi: `resources/views/components/products/⚡form.blade.php:108` (`$product->update($data)` berisi `stock` dari kolom "Stok saat ini"); `app/Observers/ActivityObserver.php:21` (hanya `name`, `selling_price`, `is_active`).
- Skenario: admin membuka Barang › Ubah, mengganti "Stok saat ini" 50 → 5 dan "Harga beli" 60.000 → 1.000, Simpan. Stok dan harga beli berubah; `stock_movements` kosong; Catatan perubahan: "Belum ada perubahan pada periode ini." Seharusnya ada baris stok dengan nama pelaku (SPEC baris 120: "stok toko/bahan yang diubah manual" dicatat).
- Dampak: jalur paling mudah untuk mengubah stok tidak meninggalkan jejak sama sekali, padahal halaman ini menjanjikan "Siapa mengubah harga, stok, …". Harga beli yang diubah (langsung mengubah angka untung) juga tidak terlacak.
- Arah perbaikan: di form, kalau `stock` berubah buat `StockMovement` jenis `adjust` (otomatis masuk catatan), atau kunci kolom stok saat mengubah dan arahkan ke "Atur stok"; tambahkan `purchase_price` ke `PRODUCT_FIELDS`.
- Bukti: `test_06_ubah_stok_lewat_form_tidak_tercatat` (lulus).
- Cek ulang: sama dengan bagian kedua BR-2.

<a id="lp-7"></a>

### LP-7 · Tinggi · Terbukti: Unduh Excel / "Unduh data penjualan" kehabisan memori untuk usaha yang ramai

> **Sudah diperbaiki 23 Desember 2026.** Baris ditulis bertahap. 20.000 transaksi: tambahan memori 9 MB, 5 detik.

- Lokasi: `app/Support/SalesReport.php:59-70` (semua transaksi + semua baris + pilihan dimuat sebagai model), `ReportExportController.php:75-98` (disalin lagi ke array), `app/Support/XlsxWriter.php:85,109` (XML tiap lembar dibuat sebagai satu string).
- Skenario: usaha dengan 20.000 transaksi (3 baris per transaksi) dalam 300 hari, kira-kira 65 transaksi sehari. Owner mengetuk "Unduh data penjualan" di `/paket-habis` → `Fatal error: Allowed memory size of 536870912 bytes exhausted … XlsxWriter.php on line 109` (batas 512 MB). Terukur: 3.000 transaksi = +71 MB, 8.000 transaksi = +199 MB (sekitar 24 MB per 1.000 transaksi). Jadi dengan batas 128 MB gagal di sekitar 4.500 transaksi, 256 MB di sekitar 9.500. Halaman cetak A4 kira-kira separuhnya (8.000 transaksi = +94 MB) dan menulis semua transaksi dalam satu halaman HTML.
- Dampak: janji "Data tetap milik Anda" gagal justru untuk pelanggan dengan data terbanyak; layar putih/500 tanpa pesan. Yang tidak diketahui: `memory_limit` di server produksi.
- Arah perbaikan: tulis lembar baris demi baris ke berkas sementara (`cursor()`/`chunk` + `ZipArchive::addFile`), ringkasan dihitung dengan SQL; atau pecah per bulan; untuk cetak A4 batasi jumlah baris transaksi.
- Bukti: `EksporQcTest::test_07_ukur_memori_arsip` (`QC_SALES=20000 vendor/bin/phpunit …/EksporQcTest.php` → fatal memori; bawaan 8.000 mencetak angka memori).

<a id="lp-2"></a>

### LP-2 · Sedang · Terbukti: Untung minus ditampilkan Rp 0 di Beranda dan Laporan, tetapi minus di cetak, Excel, dan Semua cabang

> **Sudah diperbaiki 23 Desember 2026.** Rugi tampil minus ("−Rp 2.000") di Beranda, Laporan, cetak, dan Semua cabang; di Excel angkanya minus. Tes: `tests/Feature/AngkaLaporanStokTest.php`.

- Lokasi: `dashboard/⚡index.blade.php:209` (`max(0, $profitToday)`), `reports/⚡index.blade.php:126,276` (`max(0, $profit)`), `reports/print.blade.php:62`, `reports/⚡branches.blade.php:82,122`.
- Skenario: jual 1 barang modal Rp 10.000 seharga Rp 8.000. Laporan: "Untung (perkiraan) Rp 0 · Margin 0%"; Beranda: Rp 0; cetak A4 dan Semua cabang: "Rp -2.000".
- Dampak: pemilik tidak tahu hari itu rugi; angka layar dan cetak/Excel tidak sama.
- Arah perbaikan: tampilkan angka minus apa adanya (mis. warna merah, "Rugi Rp 2.000") di semua tempat.
- Bukti: `test_02_untung_minus_disembunyikan_jadi_nol` (lulus).

<a id="lp-3"></a>

### LP-3 · Sedang · Terbukti: Penjualan hutang dengan uang muka: seluruh nilai masuk "Hutang", uang tunainya tidak masuk "Tunai"

> **Sudah diperbaiki 23 Desember 2026.** Uang muka masuk Tunai dan sisanya Hutang, sama dengan Shift, di Beranda, Laporan, Excel, dan cetak. Cicilan sesudahnya tidak ikut dihitung sebagai uang muka. Transaksi dengan uang muka terhitung di kedua metode. Tes: `tests/Feature/AngkaLaporanStokTest.php`.

- Lokasi: `reports/⚡index.blade.php:95`, `dashboard/⚡index.blade.php:76-83`, `SalesReport.php:92` (semua mengelompokkan `total_amount` menurut `payment_method`); pembanding `app/Services/ShiftService.php:67`.
- Skenario: jual Rp 10.000 ke pelanggan, bayar Rp 4.000, sisanya hutang. "Metode bayar": Hutang Rp 10.000, Tunai Rp 0 (Beranda, Laporan, Excel, cetak). Halaman Shift: tunai Rp 4.000, hutang Rp 6.000. Seharusnya Tunai Rp 4.000 + Hutang Rp 6.000.
- Dampak: "Tunai" di laporan tidak cocok dengan uang di laci dan dengan rekap Shift; piutang terlihat lebih besar.
- Arah perbaikan: untuk metode `hutang`, pecah menjadi tunai (`paid_amount − change_amount`) dan hutang (`debt_amount`), sama seperti ShiftService.
- Bukti: `test_03_dp_hutang_tidak_masuk_tunai` (lulus).

<a id="lp-4"></a>

### LP-4 · Sedang · Terbukti: Beranda dan Semua cabang menampilkan untung = omzet saat harga modal belum diisi; Laporan menampilkan untung tanpa peringatan saat modal baru sebagian

> **Sudah diperbaiki 23 Desember 2026.** Beranda menulis "Isi harga modal" kalau belum ada satu pun yang bermodal; Laporan dan Semua cabang menyebut berapa barang yang belum ada harga modalnya. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `dashboard/⚡index.blade.php:32-39,266`, `reports/⚡branches.blade.php:41-45`, `reports/⚡index.blade.php:57,275` (`$hasCost` = ada satu baris saja yang bermodal).
- Skenario A: warung, menu Rp 12.000 tanpa harga modal, jual 3. Beranda: "Untung (perkiraan) Rp 36.000" (= omzet); Semua cabang: "Perkiraan laba Rp 36.000"; Laporan: "Isi harga modal di menu". SPEC baris 50: estimasi untung disembunyikan bila harga modal belum diisi.
- Skenario B: satu transaksi berisi barang A (modal 900, jual 1.000) dan barang B (modal kosong, jual 99.000). Laporan: untung Rp 99.100, "Margin 99%", tanpa keterangan.
- Dampak: pemilik warung baru melihat seluruh omzet sebagai untung di halaman pertama yang dibuka.
- Arah perbaikan: pakai aturan Laporan di Beranda dan Semua cabang; kalau baru sebagian bermodal, beri keterangan "N {barang} belum ada harga modal" (Analisa usaha sudah punya aturan 10%).
- Bukti: `test_04_beranda_untung_tanpa_harga_modal`, `test_04b_sebagian_tanpa_modal_tanpa_peringatan` (lulus).

<a id="lp-5"></a>

### LP-5 · Sedang · Terbukti: Daftar transaksi di Laporan hanya 50 terbaru; transaksi lebih lama tidak bisa dibuka dari layar mana pun

> **Sudah diperbaiki 23 Desember 2026.** Daftar transaksi punya "Muat lagi", pencarian nomor transaksi, dan pilihan "Bulan lalu". Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `reports/⚡index.blade.php:20,108`; pilihan periode layar hanya Hari ini / Minggu ini / Bulan ini.
- Skenario: hari ini 60 transaksi. Daftar menulis "Menampilkan 50 transaksi terbaru dari 60."; 10 transaksi pagi tidak ada di "Hari ini", "Minggu ini", maupun "Bulan ini", dan tidak ada tombol halaman berikutnya atau kotak cari. Tempat lain yang menaut ke detail transaksi hanya Beranda (5), "Transaksi Terakhir" di Jual (10), dan halaman pelanggan. Transaksi bulan lalu sama sekali tidak punya daftar di layar.
- Dampak: transaksi pagi yang salah input tidak bisa dibatalkan atau dicetak ulang struknya kecuali mengetik alamat `/jual/{id}`; SPEC baris 119 menjanjikan "detail transaksi lama terbuka di semua paket" tapi tidak ada jalan menuju ke sana.
- Arah perbaikan: tombol "Muat lagi"/halaman dan cari nomor transaksi; tambah periode "Bulan lalu"/"Pilih tanggal" di layar.
- Bukti: `test_05_daftar_transaksi_hanya_50` (lulus) + `grep "route('sales.detail'"` (hanya 4 tempat).

<a id="lp-8"></a>

### LP-8 · Sedang · Terbukti: Catatan perubahan menulis stok opname dengan angka yang salah

> **Sudah diperbaiki 23 Desember 2026.** Catatan Perubahan menulis selisih dan stok akhirnya, mis. "−3 pcs, stok jadi 47 pcs". Lihat BR-3. Tes: `tests/Feature/AngkaLaporanStokTest.php`.

- Lokasi: `reports/⚡activity.blade.php:83` ("Stok disetel jadi {quantity}"); `opname/⚡create.blade.php:120` dan `opname/⚡show.blade.php:37` menyimpan `quantity` = selisih.
- Skenario: opname Gula 10 → 12 dan Kopi 10 → 7, "Posting (sesuaikan stok)". Catatan perubahan: "Gula · Stok disetel jadi 2 pcs" dan "Kopi · Stok disetel jadi -3 pcs". Seharusnya 12 dan 7 (atau "+2" / "−3").
- Dampak: pemilik membaca stok yang keliru; angka minus membingungkan.
- Arah perbaikan: untuk gerakan dengan catatan "Opname …" tampilkan "+N / −N (opname)", atau simpan stok akhir di `changes`.
- Bukti: `test_08_opname_ditulis_salah` (lulus).
- Cek ulang: sama dengan BR-3.

<a id="lp-9"></a>

### LP-9 · Sedang · Terbukti: Semua usaha dihitung dengan jam WIB

> **Sudah diperbaiki 24 Desember 2026.** Tiap usaha punya zona waktu sendiri (WIB, WITA, atau WIT) di Pengaturan. Batas hari, jam di struk, jam ramai, Analisa, dan Excel mengikutinya, termasuk untuk transaksi lama. Usaha baru mengikuti zona waktu HP saat mendaftar, cabang mengikuti pusatnya, dan usaha yang sudah ada tetap WIB sampai pemiliknya mengganti. Tes: `tests/Feature/LaporanDataTest.php`.

- Lokasi: `config/app.php:75` (`APP_TIMEZONE`, bawaan Asia/Jakarta); tidak ada zona waktu per usaha; semua batas hari memakai `now()`.
- Skenario: warung di Makassar (WITA) menjual pukul 00.30 WITA 11 Des → tercatat 23.30 tanggal 10 → masuk "Penjualan hari ini" tanggal 10. Di Papua (WIT) penjualan pukul 19.00 tampil sebagai 17.00: "Ramai per jam", "Puncak 17.00", "Jam ramai" di Analisa, jam di Catatan perubahan dan kolom Tanggal Excel semua mundur 1–2 jam; aturan "sebelum jam 05.00" bergeser jadi 06.00/07.00 waktu setempat.
- Dampak: jam ramai dan batas hari salah untuk pengguna WITA/WIT. Tidak bisa diuji dengan test karena memang tidak ada pengaturannya.
- Arah perbaikan: kolom zona waktu per usaha (WIB/WITA/WIT) dan pakai saat menghitung batas hari & jam.
- Bukti: jejak kode (tidak ada `timezone` di `tenants` maupun `ResolveTenant`).

<a id="lp-13"></a>

### LP-13 · Sedang · Terbukti: Tagihan "bayar nanti" yang dibayar di hari lain masuk laporan tanggal pesan, bukan tanggal uang diterima

> **Sudah diperbaiki 24 Desember 2026.** Tagihan "bayar nanti" sekarang dihitung di hari dibayarnya, sama dengan Shift, di Beranda, Laporan, Analisa, Semua cabang, Excel, dan cetak. Aturannya ditulis di atas daftar transaksi warung, dan tagihan yang dipesan di hari lain diberi tanda "dipesan 9 Des". Jam ramai tetap memakai jam pesan. Angka hari atau bulan yang lalu bisa bergeser karena aturan ini. Tes: `tests/Feature/LaporanDataTest.php`.

- Lokasi: semua laporan menyaring `sales.created_at`; `SaleService::settle` hanya mengisi `paid_at`.
- Skenario: pesan 9 Des 21.00 ("Simpan, bayar nanti"), dibayar tunai 10 Des 09.00. Beranda dan Laporan 10 Des: Rp 0. Shift 10 Des: tunai Rp 12.000. Laporan 9 Des (yang kemarin malam sudah dilihat/dicetak) bertambah Rp 12.000 setelah harinya lewat.
- Dampak: "Tunai" Laporan hari ini tidak cocok dengan Shift; angka hari/bulan yang sudah ditutup berubah belakangan.
- Arah perbaikan: putuskan satu aturan dan tulis di halaman; paling cocok dengan Shift: hitung tagihan terbuka pada `paid_at`.
- Bukti: `test_13_bayar_nanti_dihitung_di_tanggal_pesan` (lulus).

<a id="lp-16"></a>

### LP-16 · Sedang · Terbukti: Perubahan stok manual dengan catatan berawalan "Penjualan " atau "Void " tidak masuk Catatan perubahan

> **Sudah diperbaiki 23 Desember 2026.** Hanya gerakan stok buatan transaksi (punya rujukan transaksi) yang dilewati; catatan yang diketik sendiri tetap tercatat. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `app/Observers/ActivityObserver.php:57` (menyaring menurut teks catatan, bukan `reference_id`).
- Skenario: admin di Barang › atur stok memilih keluar 40 dengan catatan "Penjualan grosir ke Bu Ani" → stok 50 → 10, Riwayat stok mencatat, Catatan perubahan kosong. Catatan "Rusak" tercatat.
- Dampak: celah untuk menyembunyikan pengurangan stok dari pemilik (warung tidak punya halaman Riwayat stok).
- Arah perbaikan: lewati hanya gerakan yang `reference_id`-nya terisi dan dibuat SaleService (atau beri penanda khusus), jangan dari teks.
- Bukti: `test_16_catatan_berawalan_penjualan_tidak_dicatat` (lulus).

<a id="lp-10"></a>

### LP-10 · Rendah · Terbukti: Beranda menulis "+100% vs kemarin" saat kemarin nol; Laporan tidak menampilkan apa-apa

> **Sudah diperbaiki 24 Desember 2026.** Kalau kemarin belum ada penjualan, Beranda tidak menampilkan persentase, sama dengan Laporan. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `dashboard/⚡index.blade.php:47-49` vs `reports/⚡index.blade.php:67`.
- Skenario: kemarin sampai jam ini belum ada penjualan, hari ini Rp 5.000 → Beranda "+100% vs kemarin", Laporan tanpa lencana. SPEC baris 138 menyebut keduanya sama.
- Dampak: angka 100% tidak punya arti (dari nol), dan dua halaman berbeda.
- Arah perbaikan: hapus cabang "muncul dari nol" di Beranda.
- Bukti: `test_10_delta_dari_nol_beda` (lulus).

<a id="lp-11"></a>

### LP-11 · Rendah · Terbukti: "{Barang/Menu} paling laris · 7 hari" sebenarnya menghitung 8 hari

> **Sudah diperbaiki 24 Desember 2026.** Sekarang tepat 7 hari termasuk hari ini, sama dengan grafiknya. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `dashboard/⚡index.blade.php:98` (`whereDate('sales.created_at', '>=', now()->subDays(7))`); grafik 7 hari di baris 52 memakai `subDays(6)`.
- Skenario: hari ini 10 Des, ada penjualan 3 Des → ikut "paling laris", padahal grafik 7 hari (4–10 Des) nol.
- Arah perbaikan: `subDays(6)`.
- Bukti: `test_11_terlaris_7_hari_berisi_8_hari` (lulus).

<a id="lp-12"></a>

### LP-12 · Rendah · Terbukti: "Jenis pesanan" di layar memasukkan pesanan ojol ke "Bungkus"; Excel dan cetak memisahkannya per aplikasi

> **Sudah diperbaiki 24 Desember 2026.** Layar juga memisahkan pesanan ojol per aplikasi. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `reports/⚡index.blade.php:98` (menurut `order_type`) vs `SalesReport.php:93` (menurut `orderLabel()`).
- Skenario: satu pesanan GoFood. Layar: "Bungkus 1"; Excel/cetak: "GoFood 1".
- Arah perbaikan: pakai `orderLabel()` di layar juga.
- Bukti: `test_12_jenis_pesanan_ojol_beda` (lulus).

<a id="lp-14"></a>

### LP-14 · Rendah · Terbukti: Nilai `range` yang tidak dikenal di Laporan membuat error 500

> **Sudah diperbaiki 24 Desember 2026.** Periode yang tidak dikenal kembali ke Hari ini. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: `reports/⚡index.blade.php:17,119` (tidak divalidasi; `[...][$range]`).
- Skenario: permintaan Livewire diubah menjadi `range = xyz` → `Undefined array key "xyz"`. Hanya bisa dilakukan pengguna itu sendiri; tidak membocorkan data.
- Arah perbaikan: `in_array` seperti di Semua cabang.
- Bukti: `test_14_range_tidak_divalidasi` (lulus).

<a id="lp-15"></a>

### LP-15 · Rendah · Terbukti: Kata-kata dan hal kecil di Laporan & Beranda

> **Sudah diperbaiki 25 Desember 2026.** Pita batas riwayat memakai nama paket dari pengaturan, dan untuk admin jadi keterangan biasa ("Paket diganti oleh pemilik."), bukan tautan kosong. Lencana "Transaksi" menghitung yang selesai saja; yang belum dibayar dan dibatalkan disebut di sebelahnya. Rata-rata per transaksi dibulatkan sama di Laporan, Excel, dan Beranda. Rentang unduhan tepat 366 hari kalender, dan layar Unduh memberi tahu kalau rentang yang dipilih lebih panjang. Lencana "Perlu perhatian" menunjukkan jumlah sebenarnya. Tagihan yang belum dibayar di "Transaksi terakhir" berikon jam dan bertulisan "belum dibayar". Dicek di browser, lebar 360 dan 1366 px. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi dan isi:
  - `reports/⚡index.blade.php:201`: pita batas riwayat selalu menulis "Paket Gratis" walau nama paket bisa diubah dari panel admin; untuk admin toko tautannya `#` (tidak ke mana-mana).
  - `reports/⚡index.blade.php`: lencana di judul "Transaksi" menghitung juga yang dibatalkan dan yang belum bayar, sedangkan kartu "Transaksi" di atas hanya yang selesai; hanya yang batal yang dijelaskan.
  - "Rata-rata / transaksi" dibulatkan ke bawah di Laporan/Excel (`intdiv`) dan dibulatkan biasa di Beranda: bisa beda Rp 1.
  - `SalesReport::range`: rentang lebih dari 366 hari dipotong tanpa pemberitahuan (dan hasilnya 367 hari kalender).
  - `dashboard/⚡index.blade.php:86-91`: lencana "Perlu perhatian" paling tinggi 10 walau barang habis/menipis lebih banyak.
  - `dashboard/⚡index.blade.php:108`: "Transaksi terakhir" memuat tagihan "Belum bayar" dengan ikon centang.
- Arah perbaikan: sesuaikan kata dan hitungan seperti di atas.

<a id="lp-17"></a>

### LP-17 · Rendah · Terbukti: Kata-kata di Semua cabang

> **Sudah diperbaiki 25 Desember 2026.** Catatan kakinya "(harga jual − harga beli) × jumlah", dan kolom serta totalnya memakai "warung" untuk warung. Batas riwayat tidak ditambahkan: halamannya paling jauh 31 hari. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: `reports/⚡branches.blade.php:96,128,137`.
- Isi: catatan kaki "Laba = harga jual − harga beli × jumlah" (tanpa kurung, terbaca salah); "Toko" dan "Total N toko" tetap untuk grup warung; halaman tidak punya batas riwayat/fitur paket (tidak berbahaya: paling jauh 31 hari).
- Arah perbaikan: "(harga jual − harga beli) × jumlah"; pakai istilah jenis usaha.

<a id="lp-18"></a>

### LP-18 · Rendah · Terbukti: Analisa usaha: usaha yang selalu jualan sebelum jam 05.00 selamanya "Masih awal"

> **Sudah diperbaiki 24 Desember 2026.** Penjualan sebelum jam 5 dianggap lanjutan semalam hanya kalau malam sebelumnya masih ada penjualan jam 18.00 ke atas. Jam ramai memakai aturan yang sama. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `app/Support/BusinessAnalysis.php:146-148` (penjualan sebelum jam 5 dianggap lanjutan hari sebelumnya kalau hari sebelumnya ada penjualan).
- Skenario: lapak subuh yang semua transaksinya pukul 03.30 selama 20 hari berturut-turut, biaya sudah diisi. Hanya hari pertama dihitung hari buka (`openDays` = 1), lencana tetap "Masih awal". Kalau jamnya 05.30, 20 hari buka dan muncul "Arahnya untung".
- Dampak: kasus langka (hanya jualan dini hari), tapi untuk usaha itu halaman tidak pernah memberi kesimpulan.
- Arah perbaikan: anggap "lanjutan semalam" hanya kalau hari sebelumnya punya penjualan malam (mis. setelah jam 18), atau kalau hari itu juga tidak punya penjualan lain.
- Bukti: `bukti/laporan/AnalisaQcTest.php::test_18_jualan_subuh_selalu_masih_awal` (lulus).

## Belum dicek

- `memory_limit` server produksi (menentukan di jumlah transaksi berapa temuan LP-7 terjadi).
- Query Analisa di MySQL dengan data tidak biasa (penjualan ojol tanpa baris kanal, hitung sisa bahan, opname) tidak dijalankan di MySQL; hanya dibaca.
- Layar Laporan "Bulan ini" untuk usaha sangat ramai: semua transaksi sebulan dimuat ke memori tiap render (tidak diukur terpisah; lebih ringan dari ekspor karena tanpa baris barang).
- Analisa: tiap kombinasi saran (BusinessItems: laris/tipis/stok mandek, harga ojol) tidak diuji satu per satu di luar test bawaan; kasus modal barang direset ke 0 setelah terjual (dihitung "belum ada modal" walau modal saat jual tersimpan) hanya dari bacaan.
- Tampilan di HP: animasi angka Beranda, grafik sentuh, jendela "Unduh laporan", hasil cetak A4/PDF, membuka .xlsx di Excel/Sheets.
- Keputusan desain yang perlu ditegaskan pemilik: kasir bisa membuka `/beranda` lewat URL dan melihat omzet toko, grafik 7 hari, metode bayar, terlaris, dan transaksi kasir lain (hanya untung yang disembunyikan), sementara `/laporan` ditolak. Test bawaan `RoleAccessTest` menegaskan ini sengaja.

## Sudah dicek dan aman

- Excel: nama berisi `=HYPERLINK(...)`, `+1+1`, `@SUM`, `<`, `&`, tanda kutip, dan karakter kontrol ditulis sebagai teks biasa (`inlineStr`, tidak ada sel rumus), semua XML sah, angka berupa angka: `EksporQcTest::test_ok_excel_aman_dari_rumus_dan_xml` lulus.
- Transaksi batal dan belum bayar tidak ikut total di Beranda, Laporan, Excel, cetak, Analisa, Semua cabang (jejak kode + test bawaan).
- Bocor antar usaha: tidak ditemukan. Laporan, ekspor, Analisa, Catatan perubahan memakai scope tenant; Semua cabang hanya `owner_user_id` = pengguna login dan satu grup (test bawaan `MultiOutletTest`).
- Catatan perubahan tidak punya jalur ubah/hapus; menghapus pengguna dari usaha hanya menghapus keanggotaannya, jadi nama pelaku tetap tampil.
- Arsip saat paket habis: owner saja, usaha disuspend ditolak 403 (test bawaan).
- Batas 30 hari Paket Gratis: layar dan cetak dipotong, Excel lengkap (sesuai SPEC baris 119).
- Tanggal "Sampai" sebelum "Dari" ditukar; format tanggal salah ditolak.
- Pembagian nol: rata-rata, margin, dan persen dijaga di semua halaman saat periode kosong.
- SQL mentah di area ini (semua `selectRaw`/`whereRaw`/`orderByRaw` di Beranda, Laporan, Semua cabang, BusinessAnalysis, BusinessHours, BusinessItems): dinilai dari bacaan aman untuk MySQL (alias di GROUP BY, SUM dulu baru dikurangi, ABS + CASE untuk selisih minus); sudah dijalankan halaman bawaannya di MySQL 5.7 tanpa error.
- Kalimat "Hasilnya" dan "Saran" (BusinessAdvice): dibaca seluruhnya, tidak ditemukan kalimat yang pasti salah pada data wajar.

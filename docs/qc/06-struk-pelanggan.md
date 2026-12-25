# Struk, invoice, metode bayar, pelanggan, hutang, dan poin

[← Ringkasan QC](README.md)

20 fitur · 18 temuan (6 Sedang, 12 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Struk thermal (halaman cetak)
- Lokasi: `/jual/{id}/struk` — dari jendela "Transaksi Berhasil" tombol **Cetak** (toko dan warung), atau Detail Transaksi tombol **Cetak**.
- Siapa: semua peran (owner, admin, kasir); paket dengan fitur `print_receipt` (hidup di trial, Gratis, Lengkap); toko dan warung.
- Cara pakai: 1. Selesaikan transaksi, ketuk **Cetak** (atau buka Detail Transaksi lalu **Cetak**). 2. Halaman struk terbuka di tab baru dengan tulisan "Pratinjau struk 58 mm" (atau 80 mm). 3. Ketuk **Cetak Struk**, pilih printer di dialog cetak browser. 4. **Tutup** untuk kembali ke halaman sebelumnya.
- Aturan: tanpa `print_receipt` ditolak 403 "Fitur cetak struk tidak tersedia di paket Anda." Struk toko lain = 404. Dari kasir warung alamatnya membawa `?auto=1` sehingga dialog cetak muncul sendiri. Isi: logo (kalau diizinkan), nama toko, teks kepala, alamat, HP, No, Tanggal, Kasir, (Pelanggan), jenis pesanan/nama, daftar barang per Mangkuk, (Jumlah barang), Subtotal + Diskon + catatan diskon (hanya kalau ada diskon), TOTAL, "Bayar (metode)", Kembali, Sisa hutang (dan nama pelanggannya) kalau belum lunas, (Poin didapat kalau sakelar "Pelanggan & poin" hidup), pesan bawah, QR + keterangan, dan baris "Dibuat dengan Tosellba · tosellba.com" di paket tanpa `clean_receipt`. Transaksi batal diberi "*** DIBATALKAN ***".
- Hasil yang benar: angka di struk sama persis dengan transaksi tersimpan (subtotal − diskon = total; bayar − total = kembali) dan lebar kertas mengikuti pengaturan.
- Status QC: Ada temuan (SP-3, SP-5, SP-9) · hasil cetak di kertas Perlu cek manual di perangkat

### 2. Cetak langsung ke printer Bluetooth (RawBT)
- Lokasi: tombol **Cetak** yang sama; pilihan cara cetak ada di halaman struk ("Cetak lewat": **Dialog cetak** / **Printer Bluetooth**) dan di `/lainnya/struk` bagian "Printer di HP ini".
- Siapa: semua peran, hanya di HP/tablet Android (pilihan tidak muncul di perangkat lain). Pilihan disimpan per perangkat (localStorage `tosellba.printer`).
- Cara pakai: 1. Pasang aplikasi RawBT dan sambungkan ke printer. 2. Di halaman struk pilih **Printer Bluetooth** (muncul keterangan "Butuh aplikasi RawBT yang sudah terhubung ke printer."). 3. Setelah itu setiap ketuk **Cetak** langsung mengirim struk ke RawBT tanpa membuka halaman struk.
- Aturan: teks diubah ke huruf ASCII (huruf beraksen jadi huruf biasa; emoji dan huruf non-Latin tertentu hilang). 58 mm = 32 kolom, 80 mm = 48 kolom; 80 mm diakhiri perintah potong kertas. Logo tidak ikut tercetak di jalur ini.
- Hasil yang benar: struk keluar di printer dengan isi sama seperti struk browser (tanpa logo), tidak terpotong di kanan.
- Status QC: Ada temuan (SP-3, SP-9) · Perlu cek manual di perangkat (butuh HP Android + RawBT + printer)

### 3. Kirim struk lewat WhatsApp (teks)
- Lokasi: Detail Transaksi tombol **WA**; halaman struk tombol **Kirim WA**; jendela berhasil kasir warung tombol **Kirim WA**.
- Siapa: semua peran, semua paket, toko dan warung.
- Cara pakai: 1. Ketuk **WA** / **Kirim WA**. 2. WhatsApp terbuka dengan teks struk sudah terisi; kalau transaksi punya pelanggan ber-nomor HP, langsung ke nomor itu (awalan 0 diubah jadi 62), kalau tidak pilih kontak sendiri. 3. Kirim.
- Aturan: isi teks: nama toko, alamat, nomor & tanggal, jenis pesanan/nama, barang, Subtotal + Diskon (kalau ada), Total, Bayar, Kembali, Sisa hutang, pesan bawah (bawaan "Terima kasih!"), baris merek di paket tanpa `clean_receipt`.
- Hasil yang benar: teks yang terkirim sama dengan transaksi, termasuk tanda kalau transaksinya batal.
- Status QC: Ada temuan (SP-3, SP-10)

### 4. Bagikan gambar struk (PNG)
- Lokasi: `/jual/{id}/struk.png` — Detail Transaksi tombol **Bagikan gambar** (di HP hanya ikon).
- Siapa: semua peran, semua paket.
- Cara pakai: 1. Buka Detail Transaksi. 2. Ketuk **Bagikan gambar**. 3. Menu bagikan HP muncul (pilih WhatsApp dsb.); kalau browser tidak mendukung, gambar dibuka di tab baru untuk disimpan.
- Aturan: gambar dibuat dari struk Bluetooth yang sama (jadi tanpa logo, huruf ASCII). Struk toko lain = 404.
- Hasil yang benar: gambar struk utuh, lebar sesuai kertas, isi sama dengan struk cetak.
- Status QC: Ada temuan (SP-4, SP-6, SP-9) · menu bagikan Perlu cek manual di perangkat

### 5. Invoice (gambar / PDF / cetak A5)
- Lokasi: `/jual/{id}/invoice` — Detail Transaksi tombol **Invoice** (di HP hanya ikon).
- Siapa: semua peran, semua paket.
- Cara pakai: 1. Buka Detail Transaksi, ketuk **Invoice**. 2. Tunggu "Menyiapkan gambar & PDF…" selesai. 3. Ketuk **Bagikan Gambar** atau **Bagikan PDF**, atau **Cetak** (kertas A5). 4. **Tutup** kembali ke Detail Transaksi.
- Aturan: memuat "Ditagihkan kepada" (nama pelanggan, atau nama pesanan, atau "Pelanggan umum"), "Nomor invoice", tanda status: **LUNAS · tanggal**, **BELUM LUNAS** (masih ada hutang), **BELUM DIBAYAR** (tagihan terbuka), **DIBATALKAN**; untuk pesanan kirim ditambah status kirim. Baris: "Sudah dibayar", "Pengiriman", "Subtotal", "Diskon", "Total tagihan", "Sisa tagihan", "Poin didapat", "Catatan pesanan". Kalau browser tidak bisa membuat gambar: "Browser ini tidak bisa membuat gambar. Pakai tombol Cetak, lalu pilih “Simpan sebagai PDF”."
- Hasil yang benar: Sudah dibayar + Sisa tagihan = Total tagihan; status sesuai keadaan transaksi.
- Status QC: Ada temuan (SP-4, SP-7) · pembuatan gambar/PDF Perlu cek manual di perangkat

### 6. Tampilan Struk & Invoice (pengaturan isi struk)
- Lokasi: `/lainnya/struk` — Lainnya › "Tampilan Struk & Invoice"; sidebar Pengaturan › "Struk & invoice".
- Siapa: owner saja; menyimpan butuh fitur `custom_receipt` (trial & Lengkap). Di Gratis halaman terbuka dengan spanduk "Atur struk ada di paket berbayar" + **Lihat paket**.
- Cara pakai: 1. Pilih "Ukuran kertas" **58 mm** / **80 mm**. 2. Di "Kepala struk & invoice" isi "Teks di bawah nama toko" (maks. 60 huruf). 3. Di "Info yang ditampilkan" nyalakan/matikan: "Logo", "Alamat", "Nomor HP", "Nama kasir", "Pelanggan & poin", "Jumlah barang". 4. Lihat hasilnya di "Pratinjau" (tab "Struk 58 mm" / "Invoice"). 5. Ketuk **Simpan tampilan**.
- Aturan: teks kepala maks. 60; kertas hanya 58/80; tanpa `custom_receipt` simpan ditolak (403) dan struk memakai bawaan (kertas 58, tanpa logo, tanpa pelanggan/jumlah barang, tanpa QR). Pengaturan lama tidak hilang saat turun paket. Bawaan: "Pelanggan & poin" dan "Jumlah barang" mati.
- Hasil yang benar: toast "Tampilan struk & invoice tersimpan"; struk browser, struk Bluetooth, gambar, dan invoice semuanya mengikuti.
- Status QC: Ada temuan (SP-8, SP-10)

### 7. Logo struk
- Lokasi: `/lainnya/struk` bagian "Kepala struk & invoice".
- Siapa: owner, fitur `custom_receipt`.
- Cara pakai: 1. Ketuk **Unggah logo** (atau **Ganti logo** / **Pakai logo lain**). 2. Pilih gambar. 3. Untuk kembali, ketuk **Hapus** / **Pakai logo profil**.
- Aturan: PNG/JPG/JPEG/WEBP, maks. 1 MB; disimpan di `receipt-logos/{id toko}` (disk publik), file lama dihapus saat diganti. Tanpa logo struk, dipakai logo profil toko. Logo tampil di struk browser dan invoice saja (tidak di Bluetooth/gambar).
- Hasil yang benar: toast "Logo struk tersimpan"; hapus: "Struk memakai logo dari profil" atau "Logo struk dihapus".
- Status QC: OK (validasi jenis/ukuran & hapus file lama sudah ada test bawaan)

### 8. QR di bagian bawah struk
- Lokasi: `/lainnya/struk` bagian "QR di bagian bawah".
- Siapa: owner, fitur `custom_receipt`.
- Cara pakai: 1. Isi "Tautan" (mis. link Instagram/ulasan). 2. Isi "Keterangan (opsional)". 3. **Simpan tampilan**.
- Aturan: tautan harus http/https, maks. 255; keterangan maks. 40.
- Hasil yang benar: QR tampil di struk browser, struk Bluetooth, dan invoice, dan bisa di-scan.
- Status QC: Ada temuan (SP-6, SP-8) · keterbacaan QR di kertas Perlu cek manual di perangkat

### 9. Printer di HP ini & Cetak tes
- Lokasi: `/lainnya/struk` bagian "Printer di HP ini".
- Siapa: owner (halamannya owner saja); pilihan berlaku untuk perangkat itu.
- Cara pakai: 1. Pilih **Dialog cetak** ("Printer USB/WiFi, atau simpan PDF") atau **Printer Bluetooth** ("Langsung cetak lewat RawBT"). 2. Ketuk **Cetak tes**. 3. Kalau bermasalah, buka "Struk keluar kosong, terpotong, atau tidak tercetak?".
- Aturan: struk uji berisi "TES PRINTER", nama toko, "Kertas 58 mm (32 kolom)", baris angka selebar kertas, contoh huruf tebal/tinggi dan rata kiri/tengah/kanan.
- Hasil yang benar: baris angka pas satu baris; kalau turun baris atau terpotong berarti ukuran kertas salah.
- Status QC: Perlu cek manual di perangkat · catatan: kasir/admin tidak punya tempat "Cetak tes" karena halamannya owner saja (lihat Tidak sempat dicek)

### 10. Pesan bawah struk
- Lokasi: Pengaturan Toko (`⚡settings`), isian "Pesan bawah struk" (di luar halaman Tampilan Struk).
- Siapa: semua paket (sengaja tidak dikunci).
- Aturan: maks. 300 huruf, boleh beberapa baris. Kosong = "Terima kasih / Sampai jumpa lagi" (struk), "Terima kasih!" (WA), "Terima kasih sudah belanja di {toko}" (invoice).
- Hasil yang benar: pesan muncul di struk, struk Bluetooth, gambar, WA, dan invoice.
- Status QC: OK (ada test bawaan ReceiptFooterTest)

### 11. Metode Pembayaran (nyalakan/matikan cara bayar)
- Lokasi: `/lainnya/pembayaran` — Lainnya › "Metode Pembayaran"; sidebar Penjualan › "Metode bayar".
- Siapa: owner & admin; semua paket; toko dan warung.
- Cara pakai: 1. Buka halaman "Metode Pembayaran" ("Pilih cara bayar yang bisa dipakai kasir. Tunai selalu aktif."). 2. Nyalakan/matikan "QRIS", "Transfer bank / e-wallet", "Kartu debit / kredit". 3. Ketuk **Simpan metode pembayaran**.
- Aturan: "Tunai" selalu aktif. Bawaan: QRIS hidup, Transfer & Kartu mati. Transfer dinyalakan tanpa rekening ditolak: "Isi minimal satu rekening supaya pembeli tahu ke mana transfernya." Server menolak metode yang dimatikan: "Metode bayar X belum diaktifkan di toko ini".
- Hasil yang benar: toast "Metode pembayaran tersimpan"; kasir toko hanya menampilkan metode yang hidup.
- Status QC: Ada temuan (SP-2, SP-18)

### 12. Gambar QRIS
- Lokasi: `/lainnya/pembayaran` bagian "Gambar QRIS".
- Siapa: owner & admin.
- Cara pakai: 1. Ketuk **Unggah gambar** (atau **Ganti gambar**). 2. Pilih foto QRIS. 3. **Hapus** untuk mencabut.
- Aturan: "JPG, PNG, atau WebP, maks. 2 MB" (server memeriksa hal yang sama); disimpan di `qris/{id toko}`, file lama dihapus. Tanpa gambar kasir toko menulis "Gambar QRIS belum diunggah. Tunjukkan QRIS fisik di meja kasir.", kasir warung: "Belum ada gambar QRIS. Owner atau admin bisa mengunggahnya di Lainnya › Metode Pembayaran."
- Hasil yang benar: gambar tampil saat kasir memilih QRIS.
- Status QC: OK (test bawaan) · catatan kecil di Tidak sempat dicek (daftar jenis file)

### 13. Rekening tujuan transfer
- Lokasi: `/lainnya/pembayaran` bagian "Rekening tujuan".
- Siapa: owner & admin.
- Cara pakai: 1. Nyalakan "Transfer bank / e-wallet". 2. Isi "BCA / DANA", "Nomor rekening / HP", "Atas nama". 3. **+ Tambah rekening** bila perlu. 4. **Simpan metode pembayaran**.
- Aturan: maks. 3 rekening; bank ≤30, nomor ≤40, nama ≤60, ketiganya wajib; baris kosong dibuang.
- Hasil yang benar: di kasir toko, pilih Transfer menampilkan rekening + tombol **Salin**.
- Status QC: Ada temuan (SP-2, hanya untuk warung)

### 14. Memilih cara bayar di kasir
- Lokasi: `/jual` (toko) bagian "Pembayaran"; `/kasir` dan `/meja` (warung).
- Siapa: semua peran.
- Cara pakai (toko): 1. Pilih metode (tombol muncul kalau lebih dari satu yang hidup). 2. Tunai: **Uang pas** / pecahan / "Uang dibayar". 3. QRIS: tunjukkan gambar, "Minta pembeli scan, lalu tekan Proses setelah notifikasi uang masuk." 4. Transfer: tunjukkan rekening, "Cek mutasi atau bukti transfer, lalu tekan Proses." 5. Kartu: pakai mesin EDC. 6. **Proses Transaksi**.
- Cara pakai (warung): **Uang pas**, **QRIS** (lembar "Bayar dengan QRIS" → **Sudah dibayar**), **Tunai…**, **Simpan, bayar nanti**.
- Aturan: non-tunai selalu dicatat pas sebesar total; hutang hanya lewat tunai di kasir toko.
- Hasil yang benar: metode tercatat di transaksi, struk, dan laporan per metode.
- Status QC: Ada temuan (SP-2) · rincian kasir toko ada di laporan reviewer POS

### 15. Daftar Pelanggan (tambah & cari)
- Lokasi: `/pelanggan` — Lainnya › "Pelanggan"; sidebar Katalog › "Pelanggan".
- Siapa: owner & admin (kasir 403). Halaman terbuka di semua paket.
- Cara pakai: 1. Ketuk **+ Tambah**. 2. Isi "Nama", "Nomor HP (opsional)", "Catatan (opsional)". 3. **Simpan**. 4. Cari lewat "Cari nama / HP…". 5. Ketuk satu pelanggan untuk membuka detailnya.
- Aturan: Nama wajib min. 2 huruf; HP maks. 30; catatan maks. 200. Kotak "Total Hutang Pelanggan" hanya di paket dengan `customer_debt`.
- Hasil yang benar: toast "Pelanggan ditambahkan", pelanggan muncul di daftar (20 per halaman, urut nama).
- Status QC: Ada temuan (SP-1, SP-11, SP-12)

### 16. Detail pelanggan
- Lokasi: `/pelanggan/{id}`.
- Siapa: owner & admin.
- Isi: nama & HP, kotak "Hutang Belum Lunas" / "Saldo Hutang" ("Pelanggan lunas ✅"), "Poin member" + riwayat poin, catatan, "Belum Lunas (n)" dengan "Sisa" tiap transaksi, "Riwayat Pembayaran" (20 terakhir).
- Hasil yang benar: saldo hutang = jumlah "Sisa" semua transaksi belum lunas.
- Status QC: Ada temuan (SP-1, SP-17)

### 17. Catat Pembayaran hutang
- Lokasi: `/pelanggan/{id}` tombol **Catat Pembayaran** (muncul kalau ada hutang).
- Siapa: owner & admin.
- Cara pakai: 1. Ketuk **Catat Pembayaran**. 2. Isi "Jumlah bayar" atau ketuk **Bayar Semua (Rp X)**. 3. Isi "Catatan (opsional)". 4. **Simpan**.
- Aturan: minimal Rp 1; lebih dari sisa hutang dipotong jadi sebesar sisa hutang; dibagi ke transaksi terlama dulu; transaksi batal dan tagihan terbuka tidak ikut. Tanpa hutang: "Pelanggan tidak punya hutang".
- Hasil yang benar: toast "Pembayaran tercatat", saldo berkurang tepat sebesar yang dibayar, transaksi yang sisa 0 jadi lunas.
- Status QC: Ada temuan (SP-7, SP-13) · soal shift/laci lihat laporan reviewer POS SP-7

### 18. Poin member: mengatur program
- Lokasi: `/pelanggan` kartu "Poin member" tombol **Atur**.
- Siapa: owner & admin; semua paket (tidak dikunci paket).
- Cara pakai: 1. Ketuk **Atur**. 2. Centang "Aktifkan poin member". 3. Isi "Belanja per 1 poin (Rp)", "Nilai 1 poin (Rp)", "Minimal tukar (poin)". 4. **Simpan**.
- Aturan: belanja per poin 1.000–10.000.000; nilai poin 1–1.000.000; minimal tukar 1–100.000. Bawaan 10.000 / 100 / 10.
- Hasil yang benar: toast "Poin member aktif" / "Poin member dimatikan"; kartu menulis "Belanja Rp X = 1 poin · 1 poin = Rp Y · tukar min. N poin".
- Status QC: Ada temuan (SP-11, SP-14)

### 19. Poin member di kasir (dapat & tukar)
- Lokasi: `/jual` (toko): pilih pelanggan lalu sakelar "Pakai poin · N poin"; `/kasir` (warung): **+ Member (poin)** lalu centang "Pakai poin".
- Siapa: semua peran. Toko: pemilih pelanggan hanya di paket dengan `customer_debt`. Warung: muncul kalau program poin aktif.
- Aturan: poin didapat = total ÷ "belanja per poin" (dibulatkan ke bawah, dari total setelah diskon). Tukar: tidak boleh melebihi saldo ("Poin {nama} tidak cukup"), tidak boleh di bawah minimal ("Minimal tukar N poin"), potongan tidak melebihi total. Batal transaksi: poin didapat ditarik, poin ditukar dikembalikan, saldo tidak dibuat minus. Tagihan "bayar nanti" dan pesanan ojol tidak bisa tukar poin.
- Hasil yang benar: saldo poin pelanggan = jumlah riwayat poinnya.
- Status QC: Ada temuan (SP-11, SP-14, SP-15, SP-16) · lihat juga laporan reviewer POS SP-2, SP-3

### 20. Koreksi poin manual
- Lokasi: `/pelanggan/{id}` kartu "Poin member" (muncul kalau program aktif atau pelanggan punya poin).
- Siapa: owner & admin.
- Cara pakai: 1. Isi "+/− poin" (mis. 20 atau −5). 2. Isi "Alasan, mis. hadiah ulang tahun". 3. **Koreksi**.
- Aturan: angka bulat, bukan 0, antara −100.000 dan 100.000; alasan 3–150 huruf.
- Hasil yang benar: toast "Poin diperbarui", saldo berubah sebesar angka itu dan tercatat "Penyesuaian" di riwayat.
- Status QC: Ada temuan (SP-16)

## Temuan

<a id="sp-1"></a>

### SP-1 · Sedang · Terbukti: Pelanggan tidak bisa diubah atau dihapus dari layar mana pun

> **Sudah diperbaiki 23 Desember 2026.** Detail pelanggan punya tombol Ubah. Tombol Hapus hanya muncul kalau pelanggan belum punya transaksi, pembayaran hutang, atau catatan poin. Menggabungkan pelanggan ganda belum ada. Tes: `tests/Feature/PelangganAkunKategoriTest.php`.

- Lokasi: resources/views/components/customers/⚡index.blade.php:71-79 (`openEdit` ada tapi tidak dipanggil tombol mana pun), :196-216 (baris daftar hanya tautan ke detail); ⚡detail.blade.php (tidak ada tombol ubah/hapus)
- Skenario: owner menambah "Pak Budi" dengan nomor HP salah ketik → buka daftar dan detailnya → tidak ada tombol **Ubah** maupun **Hapus**. Judul "Ubah Pelanggan" dan toast "Pelanggan diperbarui" tidak pernah bisa muncul. Seharusnya nama/HP/catatan bisa diperbaiki, dan pelanggan tanpa hutang/transaksi bisa dihapus.
- Dampak: salah ketik nomor HP permanen (tombol WA struk jadi ke nomor salah), pelanggan ganda tidak bisa dibereskan.
- Arah perbaikan: beri tombol "Ubah" di detail/daftar yang memanggil `openEdit`; kalau mau ada hapus, tolak selama masih punya hutang.
- Bukti: `test_bug_pelanggan_tidak_bisa_diubah_atau_dihapus_dari_layar` (HTML /pelanggan dan /pelanggan/{id} tidak memuat `openEdit`); grep `openEdit` di seluruh views hanya menemukan definisinya.

<a id="sp-2"></a>

### SP-2 · Sedang · Terbukti: Warung: Transfer dan Kartu bisa dinyalakan, tapi tidak pernah muncul di kasir warung maupun Meja & tagihan

> **Sudah diperbaiki 23 Desember 2026.** Sama dengan WD-5: Transfer dan Kartu yang dinyalakan muncul di Kasir warung dan tagihan meja. Tes: `tests/Feature/HutangWarungTest.php`.

- Lokasi: resources/views/components/fnb/⚡cashier.blade.php:274-289, 305-308 (hanya Uang pas, QRIS, Tunai…, Simpan bayar nanti); ⚡tables.blade.php:407 (hanya QRIS yang dicek); halaman pengaturan resources/views/components/more/⚡payments.blade.php dan panduan `payments` di app/Support/GuideTopics.php tampil juga untuk warung
- Skenario: owner warung membuka Lainnya › Metode Pembayaran, menyalakan "Transfer bank / e-wallet", mengisi rekening BCA, **Simpan metode pembayaran** → toast tersimpan. Di `/kasir` dan `/meja` tidak ada tombol Transfer/Kartu. Pembeli yang transfer terpaksa dicatat Tunai atau QRIS. Seharusnya metode yang dinyalakan bisa dipilih, atau pengaturan itu disembunyikan untuk warung.
- Dampak: laporan per metode bayar dan "Tunai masuk" di shift warung jadi salah (transfer tercatat tunai → laci terlihat kurang).
- Arah perbaikan: tambahkan pilihan Transfer/Kartu di kasir warung dan Meja (server sudah menerimanya), atau sembunyikan dua sakelar itu untuk warung.
- Bukti: `test_bug_warung_transfer_kartu_tidak_muncul_dan_hutang_tidak_bisa` (HTML /kasir tanpa `pay('transfer'`, /meja tanpa kata "transfer", padahal `POST /kasir/sync` method=transfer diterima).
- Cek ulang: sama dengan WD-5.

<a id="sp-3"></a>

### SP-3 · Sedang · Terbukti: Struk transaksi yang sudah dibatalkan: teks WA tanpa tanda batal, dan semua struk masih menulis "Sisa hutang" / "Poin didapat"

> **Sudah diperbaiki 23 Desember 2026.** Teks WA, struk cetak, dan struk layar transaksi batal memuat tanda batal beserta alasannya, tanpa sisa hutang dan poin. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: app/Support/ReceiptText.php:25-75 (tidak ada cek `isVoid`), :63-65; resources/views/receipts/partials/body.blade.php:117-130; app/Support/ReceiptEscPos.php:126-129; app/Services/SaleService.php:448-453 (batal tidak menolkan `debt_amount`); tombol WA tetap ada di detail (resources/views/components/sales/⚡detail.blade.php:155) dan halaman struk
- Skenario: Bu Tini ngebon Rp 50.000 (dapat 5 poin), lalu owner membatalkan transaksinya. Saldo hutang dan poin pelanggan benar jadi 0. Tapi: (a) tombol **WA** mengirim teks struk biasa, tanpa kata "dibatalkan", lengkap dengan "Sisa hutang: 50.000"; (b) struk cetak, struk Bluetooth, dan gambar memang bertanda "*** DIBATALKAN ***" tapi tetap menulis "Sisa hutang 50.000" dan "Poin didapat +5" (kalau sakelar "Pelanggan, hutang & poin" hidup); (c) Detail Transaksi tetap menampilkan kotak "Sisa Hutang". Invoice sudah benar. Seharusnya struk batal tidak menagih apa pun dan teks WA diberi tanda batal.
- Dampak: pelanggan bisa menerima pesan WA berisi tagihan hutang untuk transaksi yang sudah dibatalkan.
- Arah perbaikan: di ReceiptText tambahkan baris "*DIBATALKAN*" dan lewati baris hutang kalau batal; di body/EscPos bungkus hutang & poin dengan "bukan batal".
- Bukti: `test_bug_struk_transaksi_batal_masih_menulis_sisa_hutang_dan_poin_wa_tanpa_tanda_batal`.

<a id="sp-11"></a>

### SP-11 · Sedang · Terbukti: Aturan paket untuk pelanggan & poin tidak konsisten antara halaman Pelanggan, kasir toko, dan kasir warung

> **Sudah diperbaiki 24 Desember 2026.** Satu aturan di semua tempat: pelanggan dan poin member bisa dipakai di semua paket, yang berbayar hanya mencatat hutang. Kasir toko Paket Gratis sekarang bisa memilih pelanggan dan poinnya bertambah. Tes: `tests/Feature/LaporanDataTest.php`, `tests/Feature/HutangWarungTest.php`, `tests/Feature/PosNewCustomerTest.php`.

- Lokasi: routes/web.php:170-171 (tanpa `feature:`); customers/⚡index.blade.php:44-58, 81-98 (tanpa cek paket); sales/⚡pos.blade.php:65-73 (`selectCustomer` tanpa cek) vs :879, 933-937 (pemilih disembunyikan); fnb/⚡cashier.blade.php:145 (member hanya bergantung program aktif)
- Skenario: toko Paket Gratis. Owner membuka Pelanggan (spanduk "fitur paket Pro"), tetap bisa **+ Tambah** pelanggan dan menyalakan "Aktifkan poin member" → kartu menulis AKTIF, "Pelanggan dapat poin setiap belanja". Di layar Jual pemilih pelanggan diganti tulisan "Pilih pelanggan & hutang di Paket Lengkap", jadi poin tidak akan pernah bertambah. Warung Gratis dengan program yang sama justru bisa memilih member dan memberi poin. Server sendiri menerima pelanggan + poin di Gratis (lewat `selectCustomer`). Seharusnya satu aturan: poin member ikut paket yang mana.
- Dampak: owner Gratis mengira poin jalan padahal tidak (toko); pembeda paket bocor di warung.
- Arah perbaikan: tentukan fitur paketnya (mis. `customer_debt` hanya untuk hutang, pelanggan + poin bebas → tampilkan pemilih pelanggan di Gratis tanpa sakelar hutang), lalu samakan di tiga tempat itu.
- Bukti: `test_bug_paket_gratis_pelanggan_dan_poin`.

<a id="sp-14"></a>

### SP-14 · Sedang · Terbukti: Bon yang belum dibayar sepeser pun sudah memberi poin, dan poinnya langsung bisa ditukar

> **Sudah diperbaiki 23 Desember 2026.** Poin dari hutang baru diberikan saat notanya lunas. Poin yang sudah telanjur diberikan tidak ditarik.

- Lokasi: app/Services/LoyaltyService.php:61-75 (syaratnya hanya status selesai); docs/SPEC.md:93 ("Poin didapat dari transaksi yang sudah dibayar")
- Skenario: program 10.000 = 1 poin, 1 poin = Rp 100. Bu Tini ngebon Rp 100.000 tanpa bayar → langsung +10 poin. Belanja berikutnya Rp 1.000 dibayar penuh dengan 10 poin itu (total Rp 0), hutang Rp 100.000 masih utuh. Seharusnya poin dari hutang baru diberikan saat lunas (seperti tagihan "bayar nanti").
- Dampak: toko memberi potongan atas uang yang belum diterima; kalau hutangnya macet, potongannya sudah terlanjur dipakai.
- Arah perbaikan: beri poin sebanding uang yang sudah dibayar, atau saat `is_paid_off` menjadi benar di Catat Pembayaran.
- Bukti: `test_bug_transaksi_hutang_yang_belum_dibayar_sudah_dapat_poin_dan_bisa_ditukar`.

<a id="sp-17"></a>

### SP-17 · Sedang · Terbukti: Warung: "Hutang pelanggan" dijanjikan dan ditampilkan, tapi kasir warung tidak bisa mencatat hutang

> **Sudah diperbaiki 23 Desember 2026.** Kasir warung dan tagihan meja punya tombol Hutang, termasuk uang muka dan saat offline. Hanya untuk paket yang punya fitur Hutang pelanggan (Paket Lengkap dan masa coba). Di paket Gratis kotak hutang disembunyikan selama pelanggannya tidak punya hutang. Tes: `tests/Feature/HutangWarungTest.php`.

- Lokasi: resources/views/welcome.blade.php:1459 (fitur "Hutang pelanggan" untuk toko dan warung); app/Http/Controllers/CashierSyncController.php:90-105 (tidak pernah mengirim `allow_debt`); customers/⚡index.blade.php:137-143 dan ⚡detail.blade.php:140-151 (kotak hutang tampil di warung); panduan `debt` di GuideTopics hanya untuk toko
- Skenario: warung Paket Lengkap, pelanggan langganan mau ngebon. Di `/kasir` tidak ada pilihan hutang; bayar kurang dengan member terpilih ditolak "Bayar belum cukup". Yang ada hanya "Simpan, bayar nanti" (tagihan terbuka per meja/nama, tidak masuk hutang pelanggan). Halaman Pelanggan warung tetap menampilkan "Total Hutang Pelanggan Rp 0" dan "Pelanggan lunas ✅" selamanya.
- Dampak: janji di halaman depan tidak terpenuhi untuk warung; layar hutang di warung menyesatkan.
- Arah perbaikan: sediakan hutang di kasir warung, atau hapus klaim itu untuk warung dan sembunyikan kotak hutang di sana.
- Bukti: `test_bug_warung_transfer_kartu_tidak_muncul_dan_hutang_tidak_bisa` (pesan "Bayar belum cukup").

<a id="sp-4"></a>

### SP-4 · Rendah · Terbukti: Kunci paket "Cetak struk" hanya menutup halaman struk; gambar struk dan invoice (yang punya tombol Cetak) tetap terbuka

> **Sudah diperbaiki 25 Desember 2026.** Diputuskan: satu kunci untuk halaman struk, gambar struk, dan invoice, karena ketiganya mengeluarkan struk yang sama. Tombolnya ikut hilang di Detail Transaksi, dan nama fiturnya jadi "Cetak struk & invoice". Kirim lewat WA tetap terbuka. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: app/Http/Controllers/ReceiptController.php:21 (cek hanya di `show`), :42-56 dan :98-109 tanpa cek; resources/views/components/sales/⚡detail.blade.php:161-172
- Skenario: admin panel mematikan `print_receipt` untuk satu paket → `/jual/{id}/struk` 403 dan tombol Cetak hilang, tetapi **Bagikan gambar** (struk yang sama sebagai PNG) dan **Invoice** → **Cetak** tetap jalan. Saat ini ketiga paket memang menyalakan fitur ini, jadi baru terasa kalau saklarnya dipakai.
- Dampak: fitur berbayar bisa diakali kalau suatu saat dijadikan pembeda paket.
- Arah perbaikan: putuskan mana yang termasuk "Cetak struk", lalu pakai cek yang sama di `image()`/`invoice()` atau ganti nama fiturnya.
- Bukti: `test_bug_invoice_dan_gambar_struk_tidak_ikut_dikunci_print_receipt`.

<a id="sp-5"></a>

### SP-5 · Rendah · Terbukti: Alamat struk/invoice/pelanggan dengan id bukan angka menghasilkan galat 500, bukan 404

> **Sudah diperbaiki 24 Desember 2026.** Alamat dengan id bukan angka, atau angka yang terlalu panjang, sekarang dijawab "tidak ditemukan" (404) di semua halaman. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: routes/web.php:141-143, 171 (tanpa batasan angka); ReceiptController.php:17, 42, 98 (`int $id`); customers/⚡detail.blade.php:43
- Skenario: buka `/jual/abc/struk`, `/jual/abc/struk.png`, `/jual/abc/invoice`, atau `/pelanggan/abc` → 500. Id angka yang tidak ada sudah benar 404.
- Dampak: halaman galat server untuk tautan salah ketik/terpotong; mengotori log galat.
- Arah perbaikan: `Route::pattern('id', '[0-9]+')` atau `->whereNumber('id')` (sekalian menutup `/jual/abc` yang dicatat reviewer POS).
- Bukti: `test_bug_id_bukan_angka_di_struk_invoice_pelanggan` (keempatnya 500).

<a id="sp-6"></a>

### SP-6 · Rendah · Terbukti: Gambar struk ("Bagikan gambar") menulis keterangan QR tapi QR-nya tidak ada

> **Sudah diperbaiki 24 Desember 2026.** QR sekarang ikut digambar di atas keterangannya, dan sudah dicoba terbaca oleh pemindai. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: app/Support/ReceiptImage.php:43-46 (perintah QR dilewati); app/Support/ReceiptEscPos.php:138-141
- Skenario: owner mengisi Tautan + Keterangan "Scan untuk ulasan" → gambar struk yang dibagikan ke WA memuat tulisan "Scan untuk ulasan" tanpa QR apa pun di atasnya (logo juga tidak ada, itu memang disebut di kode). Seharusnya QR ikut digambar, atau keterangannya ikut dihilangkan.
- Dampak: pelanggan diminta scan sesuatu yang tidak ada.
- Arah perbaikan: gambar QR ke PNG (Endroid sudah terpasang) atau lewati keterangan saat membuat gambar.
- Bukti: `test_bug_gambar_struk_memuat_keterangan_qr_tanpa_qr_dan_memotong_teks_panjang`.

<a id="sp-7"></a>

### SP-7 · Rendah · Terbukti: Invoice hutang yang dilunasi belakangan menulis "LUNAS · tanggal jual", bukan tanggal pelunasan

> **Sudah diperbaiki 24 Desember 2026.** Tanggal lunas di invoice memakai tanggal pembayaran hutang yang terakhir, tanpa kolom baru di database. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: app/Http/Controllers/ReceiptController.php:81; app/Services/SaleService.php:257-258 (`paid_at` diisi saat jual walau hutang); customers/⚡detail.blade.php:88-92 (pelunasan tidak mengubah `paid_at`)
- Skenario: bon 1 Des, dilunasi 20 Des lewat **Catat Pembayaran** → invoice menulis "LUNAS · 01 Des 2026". Seharusnya 20 Des 2026.
- Dampak: dokumen untuk pelanggan memuat tanggal lunas yang salah.
- Arah perbaikan: saat sisa hutang jadi 0, isi tanggal lunas (kolom tersendiri, supaya hitungan shift tidak ikut bergeser) dan pakai itu di invoice.
- Bukti: `test_bug_invoice_lunas_menulis_tanggal_jual_bukan_tanggal_pelunasan`.

<a id="sp-8"></a>

### SP-8 · Rendah · Terbukti: Tampilan Struk: menempel tautan QR yang sangat panjang membuat halaman galat sebelum sempat divalidasi

> **Sudah diperbaiki 24 Desember 2026.** Tautan lebih dari 255 huruf langsung diberi tahu di bawah kolomnya dan pratinjau tetap tampil. Kolomnya sengaja tidak memotong tautan, karena tautan yang terpotong menghasilkan QR yang salah. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: resources/views/components/more/⚡receipt.blade.php:143 (pratinjau membuat QR dari isian yang belum divalidasi; isian "Tautan" tanpa maxlength)
- Skenario: owner menempel tautan ±4.000 huruf (mis. tautan Google Maps/pelacakan yang panjang) di "Tautan" → pratinjau langsung melempar galat "Data too big" (jendela galat Livewire), bukan pesan "Tautan QR maksimal 255".
- Dampak: halaman pengaturan terlihat rusak; pengguna tidak tahu sebabnya.
- Arah perbaikan: beri `maxlength="255"` dan buat QR pratinjau hanya kalau panjangnya ≤ 255 (atau bungkus try/catch).
- Bukti: `test_pratinjau_qr_dengan_tautan_sangat_panjang` mencetak "GALAT BaconQrCode\Exception\WriterException — Data too big".

<a id="sp-9"></a>

### SP-9 · Rendah · Dugaan: Nama/keterangan panjang terpotong di struk 58 mm; nama yang hanya emoji tercetak kosong

> **Sudah diperbaiki 24 Desember 2026.** Di struk Bluetooth, gambar, dan browser, nama yang panjang turun baris, sedangkan angka tetap utuh. Nama yang hanya berisi emoji ditulis "Barang" atau "Menu" di struk Bluetooth dan gambar. Dicek di browser untuk kertas 58 mm; di kertas sungguhan belum. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: app/Support/ReceiptEscPos.php:209 (nilai kanan tidak dipecah), :225-228; app/Support/ReceiptImage.php:89 (dipotong di kolom 32); resources/views/receipts/partials/style.blade.php:25 (`.row .r` nowrap)
- Skenario: (a) pesanan dengan nama pembeli 60 huruf (batas isian), atau nama kasir/pelanggan lebih dari 32 huruf, di kertas 58 mm → di gambar struk teksnya dipotong di huruf ke-32; di struk browser nilai kanan tidak bisa turun baris sehingga keluar dari kertas (yang ini belum dilihat di kertas sungguhan). (b) barang bernama emoji saja ("🍜") → di struk Bluetooth dan gambar baris namanya kosong, tinggal "1 x 10.000".
- Dampak: tampilan; informasi nama hilang sebagian.
- Arah perbaikan: pecah nilai kanan per lebar kertas di `row()`, izinkan `.r` turun baris, dan pakai pengganti (mis. "?" atau nama asli tanpa emoji) kalau hasil ASCII kosong.
- Bukti: `test_bug_gambar_struk_memuat_keterangan_qr_tanpa_qr_dan_memotong_teks_panjang` (ada baris 59 huruf di struk 32 kolom; baris nama kosong). Bagian kertas: jejak CSS saja.

<a id="sp-10"></a>

### SP-10 · Rendah · Terbukti: Struk hutang bawaan tidak menulis sisa hutang; pratinjau di Paket Gratis tidak sama dengan struk asli

> **Sudah diperbaiki 24 Desember 2026.** Nama pelanggan dan sisa hutang selalu dicetak selama hutangnya belum lunas, apa pun sakelarnya. Sakelarnya sekarang bernama "Pelanggan & poin". Di paket tanpa pengaturan struk, pratinjau memperlihatkan struk bawaan yang memang tercetak, dengan keterangannya. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: app/Support/ReceiptSettings.php:26 (`show_customer` bawaan mati); receipts/partials/body.blade.php:117-123; ReceiptText.php:63-65; more/⚡receipt.blade.php `with()` (pratinjau memakai isian tersimpan dan `logoPath`, bukan `effective`/`printedLogoPath`)
- Skenario: (a) toko dengan pengaturan bawaan menjual secara hutang → struk cetak hanya menulis "Bayar (Hutang) 0" tanpa "Sisa hutang", nama pelanggan pun tidak ada; teks WA dan invoice menulisnya. (b) toko turun ke Gratis: halaman Tampilan Struk tetap memperlihatkan pratinjau dengan logo, kertas 80 mm, QR tersimpan, padahal struk sungguhan kembali bawaan tanpa logo/QR.
- Dampak: pelanggan yang ngebon tidak memegang bukti sisa hutang kecuali owner tahu harus menyalakan sakelar "Pelanggan, hutang & poin"; pratinjau menyesatkan di Gratis.
- Arah perbaikan: sisa hutang selalu dicetak bila ada (lepas dari sakelar); pratinjau di paket tanpa fitur memakai tampilan bawaan dengan keterangan.
- Bukti: jejak kode di lokasi di atas (belum dibuatkan test).

<a id="sp-12"></a>

### SP-12 · Rendah · Terbukti: Halaman Pelanggan menerima nomor HP ganda dan bukan angka, padahal tambah pelanggan dari kasir menolaknya

> **Sudah diperbaiki 24 Desember 2026.** Aturannya sekarang satu untuk kasir dan halaman Pelanggan: nama 2 sampai 100 huruf, nomor HP hanya angka, dan nomor yang sudah dipakai ditolak dengan nama pemiliknya. 0812…, 0812-…, dan +62812… dianggap nomor yang sama. Pelanggan ganda yang sudah telanjur ada tidak digabung otomatis. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: customers/⚡index.blade.php:83-87 vs sales/⚡pos.blade.php:96-108; migrasi customers (tanpa indeks unik)
- Skenario: sudah ada Pak Joko 0812. Di Pelanggan › **+ Tambah**: "Pak Budi" dengan 0812 → tersimpan (dari kasir: "Nomor ini sudah dipakai Pak Joko."). Nomor "bukan nomor" → tersimpan. Nama 300 huruf → lolos validasi (di MySQL kolom 255 akan galat "Data too long"; yang ini belum dicoba di MySQL). HP kosong disimpan sebagai teks kosong, bukan kosong sungguhan. Pesan galat HP/Catatan juga tidak punya tempat di form (hanya muncul sebagai toast).
- Dampak: pelanggan ganda → poin dan hutang orang yang sama terpecah; tombol WA ke nomor rusak.
- Arah perbaikan: pakai aturan yang sama dengan kasir (angka saja, maks. 20, cek ganda, nama maks. 100) di kedua pintu.
- Bukti: `test_bug_halaman_pelanggan_menerima_nomor_hp_ganda_dan_bukan_angka`.

<a id="sp-13"></a>

### SP-13 · Rendah · Dugaan: Catat Pembayaran: catatan panjang tidak dibatasi, dan dua perangkat yang mencatat bersamaan bisa tercatat dobel

> **Sudah diperbaiki 24 Desember 2026.** Catatan maksimal 200 huruf. Pembayaran kedua menunggu yang pertama, lalu diberi tahu bahwa hutangnya baru saja berubah. Dicoba di MySQL dengan 4 proses yang membayar 20 hutang bersamaan: tidak ada yang tercatat dobel. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: customers/⚡detail.blade.php:57-59 (`payNote` tidak divalidasi; kolom `customer_payments.note` 255), :68-98 (tanpa `lockForUpdate`)
- Skenario: (a) catatan 300 huruf → di SQLite tersimpan (terbukti); di MySQL mode ketat akan jadi galat 500 — belum dicoba di MySQL. (b) owner dan admin menekan **Simpan** untuk hutang yang sama pada detik yang sama → keduanya membaca sisa yang sama dan membuat dua baris "Riwayat Pembayaran", padahal hutang hanya berkurang sekali — tidak bisa diuji di SQLite satu koneksi.
- Dampak: galat saat menyimpan; riwayat pembayaran lebih besar dari hutang yang sebenarnya.
- Arah perbaikan: validasi `payNote` maks. 255 + `maxlength`; kunci baris pelanggan/penjualan di dalam transaksi.
- Bukti: `test_bug_invoice_lunas_...` (catatan 300 huruf tersimpan); sisanya jejak kode.

<a id="sp-15"></a>

### SP-15 · Rendah · Terbukti: Warung: "Pakai poin" + "Simpan, bayar nanti" memperlihatkan total terpotong, lalu potongannya dibuang diam-diam

> **Sudah diperbaiki 24 Desember 2026.** Ketukan pertama "Simpan, bayar nanti" mematikan "Pakai poin" dan menampilkan total penuhnya. Ketukan kedua baru menyimpan. Dicoba di browser pada lebar 360 dan 1366 px; belum ada tes otomatisnya. Menukar poin saat melunasi di Meja & tagihan belum ada.

- Lokasi: resources/js/fnb-cart.js:229-239 (total di layar sudah dipotong), :296-303; app/Http/Controllers/CashierSyncController.php:98; Meja & tagihan tidak punya tukar poin
- Skenario: member 50 poin, centang "Pakai poin" → layar menulis "Tukar 50 poin −Rp 5.000", total Rp 10.000. Kasir menekan **Simpan, bayar nanti** → tagihan tersimpan Rp 15.000, poin tetap 50, tanpa pemberitahuan. Saat membayar di Meja & tagihan tidak ada cara menukar poin.
- Dampak: pembeli sudah diberi tahu harga terpotong, lalu ditagih penuh.
- Arah perbaikan: matikan "Pakai poin" (dengan keterangan) saat bayar nanti, atau sediakan tukar poin saat melunasi.
- Bukti: `test_bug_warung_transfer_kartu_tidak_muncul_dan_hutang_tidak_bisa` (bagian akhir).

<a id="sp-16"></a>

### SP-16 · Rendah · Terbukti: Riwayat poin tidak cocok dengan saldo setelah koreksi minus yang melebihi saldo

> **Sudah diperbaiki 24 Desember 2026.** Riwayat mencatat poin yang benar-benar berubah, jadi jumlahnya selalu sama dengan saldo. Kalau koreksinya melebihi saldo, layar memberi tahu. Riwayat lama tidak diubah. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: app/Services/LoyaltyService.php:93-97 (juga :87-90 untuk pembatalan); tanpa kunci/transaksi
- Skenario: saldo 5 poin, koreksi −100 → saldo jadi 0 (benar, tidak minus), tapi riwayat mencatat "Penyesuaian −100". Jumlah riwayat −95, saldo 0. Hal sama terjadi saat transaksi dibatalkan setelah poinnya terpakai.
- Dampak: owner tidak bisa mencocokkan saldo dengan riwayat.
- Arah perbaikan: catat selisih yang benar-benar diterapkan (−5), dan bungkus dengan kunci baris.
- Bukti: `test_bug_riwayat_poin_tidak_cocok_dengan_saldo_setelah_koreksi_minus`.

<a id="sp-18"></a>

### SP-18 · Rendah · Terbukti: Kata-kata kecil yang tidak sama

> **Sudah diperbaiki 25 Desember 2026.** (a) Gambar QRIS hanya JPG, PNG, atau WebP, sesuai tulisannya. (b) Nama menu di sidebar disamakan dengan judul halamannya. (c) Inisial pelanggan dan supplier memakai huruf utuh. (d) Tombolnya di HP memang bertulisan "Gambar" dan "Invoice"; panduan sekarang menyebut nama itu. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi & isi: (a) more/⚡payments.blade.php menulis "JPG/PNG, maks. 2 MB" tetapi GIF diterima (aturan hanya `image|max:2048`; SVG ditolak) — `test_unggah_qris_svg_dan_gif`. (b) Menu yang sama punya dua nama: sidebar "Metode bayar" (app/Support/AppNav.php:37) vs judul dan Lainnya "Metode Pembayaran"; sidebar "Struk & invoice" (AppNav.php:76) vs "Tampilan Struk & Invoice". (c) customers/⚡index.blade.php:200 inisial pelanggan memakai `substr` — nama berawalan huruf non-ASCII (mis. "Édi") menampilkan kotak rusak. (d) Detail Transaksi: "Bagikan gambar" dan "Invoice" hanya ikon di HP, sementara panduan menyuruh mengetuk tulisan itu.
- Dampak: bingung kecil.
- Arah perbaikan: samakan nama menu; tambah `mimes:jpg,jpeg,png,webp`; pakai `mb_substr`.
- Bukti: test di (a); sisanya jejak kode.

## Belum dicek

- Hasil cetak di kertas sungguhan (58 dan 80 mm), printer Bluetooth lewat RawBT, potong kertas 80 mm, QR terbaca atau tidak, tombol **Bagikan Gambar/PDF** invoice dan menu bagikan HP: butuh perangkat.
- Tombol **Tutup** di halaman struk (kembali ke halaman sebelumnya di tab baru) di HP/PWA: perlu dilihat di perangkat apakah berakhir dengan dua tab kasir.
- **Cetak tes** hanya ada di halaman khusus owner; kasir yang memakai HP sendiri tidak punya tempat untuk tes printer (pilihan Bluetooth tetap bisa diganti di halaman struk). Belum diputuskan apakah ini disengaja.
- Dua pembayaran hutang bersamaan dan dua koreksi poin bersamaan (butuh MySQL + dua koneksi).
- Perilaku MySQL mode ketat untuk nama pelanggan > 255 dan catatan pembayaran > 255 (hanya ditelusuri, test memakai SQLite).
- Transaksi warung offline yang membawa tukar poin lalu ditolak saat dikirim ("Poin … tidak cukup"): hanya terpikir, tidak diuji.
- "Nilai 1 poin" boleh lebih besar dari "Belanja per 1 poin" (mis. belanja 1.000 dapat poin senilai 1.000.000) tanpa peringatan: tidak diuji, hanya terbaca dari aturan validasi.
- Unggah logo/QRIS dengan file sungguhan berukuran besar di HP (kompresi, lama unggah).

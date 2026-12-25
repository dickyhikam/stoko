# QC Tosellba

Diperiksa 23 Desember 2026 pada commit `2a071d7`.

> **Pembaruan 25 Desember 2026:** ke-15 temuan Tinggi sudah diperbaiki, beserta KT-6 dan DP-7. Kelompok uang langganan dan keamanan juga sudah: PL-4, PL-5, PL-8, PL-9, PL-10, PL-14, PL-15, AD-7, AD-8, dan UM-2. Kelompok uang di kasir juga: KT-7, KT-8, KT-9, KT-21, KT-26, WD-16, BR-21, dan SP-14. Kelompok angka laporan dan stok juga: LP-2, LP-3, LP-8, BR-3, dan DP-3. Kelompok fitur yang belum ada juga: SP-1, SP-2, SP-17, AK-6, BR-5, dan WD-5. Kelompok yang membingungkan kasir dan pengguna baru juga: BR-6, BR-10, BR-20, WD-4, WD-6, WD-7, WD-9, KT-1, KT-2, KT-5, AK-3, PL-12, DP-8, DP-9, PB-1, PB-2, PB-3, PB-7, dan UM-3. Kelompok langganan dan panel admin juga: PL-6, PL-7, PL-13, AD-3, AD-4, AD-5, dan AD-6; PL-11 sengaja tidak diubah. Kelompok kasir dan pemilik juga: KT-10, KT-20 (belum diuji di jaringan lemah sungguhan), SP-3, WD-3, WD-8, WD-19, AK-1, AK-2, BR-4, BR-12, LP-4, LP-5, dan LP-16. Kelompok barang dan stok juga: BR-7, BR-8, BR-9, BR-11, BR-13, dan BR-14. Kelompok dapur dan bahan juga: DP-4, DP-5, DP-6, DP-10, dan DP-11. Kelompok laporan dan data juga: LP-9, LP-13, SP-11, BR-18 (belum dicoba dengan kamera HP), BR-19 (belum dicoba di aplikasi Excel), dan BR-22. Kelompok tulisan di halaman publik juga: AK-5, PB-8, PB-9, dan PB-11. Temuan Sedang yang tersisa tinggal PL-3 (menunggu uji pembayaran di sandbox Duitku) dan PB-18 (menunggu identitas penyelenggara). Temuan Rendah kelompok pertama (layar kasir toko dan alamat yang salah ketik) juga: KT-3, KT-4, KT-11, KT-12, KT-13, KT-14, KT-15, KT-16, KT-17, KT-18, KT-19, KT-22, KT-23 (belum diuji dengan scanner sungguhan), KT-24, KT-25, BR-24, SP-5, AD-13, LP-14, DP-13, PB-6, PB-12, dan PB-13. Kelompok kedua (isian terlalu panjang dan angka terlalu besar) juga: AK-8, BR-15, DP-12, DP-21, DP-22, SP-8, SP-12, SP-13, WD-15, dan UM-7. Kelompok ketiga (angka dan tulisan yang menyesatkan) juga: SP-6, SP-7, SP-9, SP-10, SP-15, SP-16, LP-10, LP-11, LP-12, LP-18, DP-16, DP-17, DP-18, DP-20, dan BR-16. Kelompok keempat (langganan dan panel admin) juga: PL-16, PL-17, PL-18, PL-19, PL-20, PL-21, PL-22, PL-23, PL-24, PL-25, AD-9, AD-10, AD-11, dan AD-12 (tanpa verifikasi dua langkah untuk panel). Kelompok kelima (warung dan dapur) juga: WD-10, WD-11, WD-12, WD-13, WD-14, WD-17, WD-18, DP-14, DP-15, DP-19, dan DP-23. Kelompok keenam (akun, barang, struk, dan laporan) juga: AK-7, AK-9, AK-10, AK-11, AK-12, BR-17, BR-23, BR-25, SP-4, SP-18, LP-15, dan LP-17. Kelompok ketujuh (halaman publik dan hal umum) juga: PB-4, PB-5, PB-10, PB-14, PB-15, PB-16, PB-17, PB-19, PB-20, PB-21, UM-4, UM-5 (belum dicoba dengan pembaca layar sungguhan), dan UM-6. Dengan itu semua temuan Rendah sudah dikerjakan. Hasil pemeriksaan di bawah adalah keadaan sebelum perbaikan. Tes untuk perbaikannya: `tests/Feature/QcTinggiTest.php`, `tests/Feature/AdminDomainReplayTest.php`, `tests/Feature/LanggananAmanTest.php`, `tests/Feature/UangKasirTest.php`, `tests/Feature/AngkaLaporanStokTest.php`, `tests/Feature/PelangganAkunKategoriTest.php`, `tests/Feature/HutangWarungTest.php`, `tests/Feature/BingungKasirTest.php`, `tests/Feature/LanggananAdminTest.php`, `tests/Feature/KasirPemilikTest.php`, `tests/Feature/BarangStokTest.php`, `tests/Feature/DapurBahanTest.php`, `tests/Feature/LaporanDataTest.php`, `tests/Feature/LandingHonestyTest.php`, `tests/Feature/AdminLandingTest.php`, `tests/Feature/TrustedProxiesEnvTest.php`, `tests/Feature/KasirRapiTest.php`, `tests/Feature/AlamatSalahTest.php`, `tests/Feature/BatasIsianTest.php`, `tests/Feature/AngkaMenyesatkanTest.php`, `tests/Feature/LanggananRapiTest.php`, `tests/Feature/PanelRapiTest.php`, `tests/Feature/WarungRapiTest.php`, `tests/Feature/AkunBarangRapiTest.php`, dan `tests/Feature/PublikUmumRapiTest.php`.
>
> Saat memasang di server: `composer install --no-dev`, lalu `php artisan migrate --force` (ada dua belas migrasi baru).

**Hasil singkat:** aplikasi bisa dipakai dari daftar sampai laporan. Alur utamanya berjalan dan tidak ada halaman yang error saat dibuka biasa. Ada 15 masalah tingkat Tinggi, semuanya sudah diperbaiki: beberapa menyangkut keamanan, dan beberapa membuat stok, untung, atau data toko salah tanpa disadari.

| | Jumlah |
|---|---|
| Fitur yang dicatat | 196 |
| Temuan Kritis | 0 |
| Temuan Tinggi | 15 (semua sudah diperbaiki) |
| Temuan Sedang | 94 (tersisa PL-3 dan PB-18; PL-11 sengaja tidak diubah) |
| Temuan Rendah | 98 (semua sudah dikerjakan) |

Beberapa temuan muncul di dua bagian karena masalahnya sama. Itu dicatat di temuannya.

## 15 temuan Tinggi (sudah diperbaiki)

Cara perbaikannya ada di tiap temuan. Daftar ini menjelaskan masalahnya semula.

1. **Pembeli bisa melihat harga modal** ([WD-2](03-kasir-warung.md#wd-2)). Halaman pesan dari meja menampilkan error database apa adanya. Siapa pun yang punya QR meja bisa memancingnya tanpa login, dan balasannya memuat harga modal menu serta nama database. *Perbaikan:* Tampilkan pesan umum ke pembeli, simpan detailnya di log.
2. **Pengaman panel admin bisa dilewati** ([AD-1](09-panel-admin.md#ad-1)). Kalau `ADMIN_DOMAIN` dipakai, orang yang pernah menyimpan isi halaman panel (mis. mantan admin) bisa menjalankan perintah admin lewat domain utama tanpa login. *Perbaikan:* Cek login admin dan IP di dalam komponen panel, bukan hanya di alamatnya.
3. **Paket Laravel dan Livewire ketinggalan** ([UM-1](11-umum.md#um-1)). Versi yang dipakai punya banyak celah keamanan yang sudah diumumkan. *Perbaikan:* Perbarui, lalu jalankan semua test.
4. **Data toko lain tertimpa** ([AK-4](01-akun-outlet.md#ak-4)). Buka Pengaturan toko A, lalu pindah ke toko B di tab atau HP lain. Tombol "Simpan" di tab pertama menimpa nama, alamat, dan struk toko B (kedua toko milik pemilik yang sama). *Perbaikan:* Tolak simpan kalau toko aktif sudah berbeda dari saat halaman dibuka.
5. **Pemilik tidak bisa bayar sampai 24 jam** ([PL-1](08-paket-pembayaran.md#pl-1)). Kalau Midtrans atau Duitku tidak menjawab saat tagihan dibuat, tagihan rusaknya terus dipakai ulang dan tombol bayar tidak muncul. *Perbaikan:* Tandai tagihan itu gagal dan buat yang baru.
6. **Suspend batal sendiri setelah bayar** ([PL-2](08-paket-pembayaran.md#pl-2)). Toko yang disuspend admin aktif lagi begitu pemiliknya membayar. *Perbaikan:* Jangan ubah status suspend saat pembayaran masuk.
7. **Sisa langganan berbayar hilang** ([AD-2](09-panel-admin.md#ad-2)). Tombol "Perpanjang trial 14 hari" juga tampil untuk toko berbayar. Sekali tekan, sisa masa aktifnya hilang. *Perbaikan:* Tampilkan hanya untuk toko trial.
8. **Opname menghapus penjualan** ([BR-1](05-barang-stok.md#br-1)). Barang yang terjual saat opname berlangsung kembali ke stok ketika opname diposting. *Perbaikan:* Terapkan selisihnya, bukan angka hitungannya.
9. **Ubah Barang mengembalikan stok lama** ([BR-2](05-barang-stok.md#br-2)). Barang yang terjual saat form "Ubah Barang" terbuka kembali ke stok ketika form disimpan, walau yang diubah hanya harga. *Perbaikan:* Jangan simpan stok kalau angkanya tidak diubah.
10. **Untung terlihat lebih besar** ([LP-1](07-laporan.md#lp-1)). Diskon dan tukar poin tidak mengurangi "Untung" di Beranda, Laporan, Excel, cetak, dan Semua Cabang. *Perbaikan:* Kurangi untung dengan total diskon di kelima tempat itu.
11. **Tagihan meja hilang** ([WD-1](03-kasir-warung.md#wd-1)). Meja yang dinonaktifkan saat masih punya tagihan membuat tagihannya tidak bisa dibuka atau dilunasi. *Perbaikan:* Tolak menonaktifkan meja yang masih punya tagihan.
12. **Hapus bahan menghapus riwayat** ([DP-1](04-dapur-warung.md#dp-1)). Menghapus bahan ikut menghapus rincian belanja, hitung sisa, dan keluar-masuknya untuk selamanya. HPP menunya juga tidak dihitung ulang. *Perbaikan:* Arsipkan bahan yang sudah punya riwayat, dan hitung ulang HPP.
13. **Harga salah tetap dipakai** ([DP-2](04-dapur-warung.md#dp-2)). Membatalkan belanja pertama sebuah bahan tidak mengembalikan harganya, padahal layarnya bilang harga kembali. *Perbaikan:* Simpan harga lama dan pulihkan saat dibatalkan.
14. **Unduh data gagal untuk toko ramai** ([LP-7](07-laporan.md#lp-7)). Unduh Excel 12 bulan kehabisan memori. Pada batas 512 MB gagal di 20.000 transaksi; perkiraan pada batas 128 MB sekitar 4.500 transaksi. *Perbaikan:* Tulis file sedikit demi sedikit.
15. **Stok diubah tanpa jejak** ([LP-6](07-laporan.md#lp-6)). Stok dan harga beli yang diganti lewat "Ubah Barang" tidak masuk Catatan Perubahan. Dikerjakan bersama BR-2. *Perbaikan:* Catat setiap perubahan stok dan harga beli.

Dua hal lagi yang perlu dicek sebelum dinyalakan di server:

- **Duitku** ([PL-3](08-paket-pembayaran.md#pl-3)): rumus tanda tangannya berbeda dari pustaka resmi. Lakukan satu pembayaran di sandbox dulu.
- **MySQL 5.7** ([KT-26](02-kasir-toko.md#kt-26)): dengan setelan bawaannya, jam buka shift tertimpa saat shift ditutup. Jalankan `SELECT @@explicit_defaults_for_timestamp`; hasil 1 berarti aman.

## Isi per bagian

Setiap file berisi daftar fitur (lokasi, siapa yang bisa memakai, langkah, aturan, hasil yang benar) lalu temuannya.

| Bagian | Fitur | Tinggi | Sedang | Rendah |
|---|---|---|---|---|
| [Akun, masuk, karyawan, dan outlet](01-akun-outlet.md) | 21 | 1 | 5 | 6 |
| [Kasir toko, detail transaksi, shift, dan kasir offline](02-kasir-toko.md) | 25 | 0 | 11 | 15 |
| [Kasir warung, meja, reservasi, dan pesan dari meja](03-kasir-warung.md) | 18 | 2 | 9 | 8 |
| [Dapur warung: bahan, resep, belanja, gudang, hitung sisa](04-dapur-warung.md) | 22 | 2 | 9 | 12 |
| [Barang, stok, pembelian, supplier, dan opname](05-barang-stok.md) | 16 | 2 | 17 | 6 |
| [Struk, invoice, metode bayar, pelanggan, hutang, dan poin](06-struk-pelanggan.md) | 20 | 0 | 6 | 12 |
| [Beranda, laporan, dan analisa usaha](07-laporan.md) | 9 | 3 | 8 | 7 |
| [Paket langganan, pembayaran, dan voucher](08-paket-pembayaran.md) | 22 | 2 | 13 | 10 |
| [Panel super-admin](09-panel-admin.md) | 30 | 2 | 6 | 5 |
| [Halaman depan, panduan, bantuan, dan menu](10-halaman-publik.md) | 13 | 0 | 8 | 13 |
| [Umum: keamanan paket, server, dan tampilan HP](11-umum.md) | – | 1 | 2 | 4 |

## Arti label

- **Kritis**: data bocor antar toko atau uang hilang dalam pemakaian biasa. Tidak ditemukan.
- **Tinggi**: data atau uang salah, atau pengaman terlewati, pada keadaan yang wajar terjadi.
- **Sedang**: fitur tidak bekerja seperti yang dijanjikan, tetapi ada jalan lain atau dampaknya terbatas.
- **Rendah**: tampilan, kata-kata, atau kasus langka.
- **Terbukti**: masalahnya sudah diulang lewat test atau browser, atau terbaca pasti dari kode. **Dugaan**: ada bagian yang belum bisa dicoba. Baris "Bukti" di tiap temuan menyebut caranya.

## Yang sudah dijalankan

| Pemeriksaan | Hasil |
|---|---|
| Test bawaan di SQLite | 640 dari 640 lulus |
| Test bawaan di MySQL 5.7 | 637 dari 640 lulus. Dua karena testnya sendiri, satu belum tuntas ditelusuri ([UM-7](11-umum.md#um-7)). Setelah perbaikan: semua lulus |
| Mengisi lebih dari 70 form dan aksi dengan teks dan angka ekstrem di MySQL 5.7 (24 Desember) | Teks panjang, angka terlalu besar, dan tanggal yang tidak muat (misalnya voucher sampai 2040) tidak lagi berakhir error database |
| Membuka semua halaman sebagai tiap peran dan paket | Tidak ada error 500 di SQLite maupun MySQL. Hak akses sesuai aturan |
| Membuka 140 alamat di Chrome, masing-masing di ukuran HP dan laptop | Tidak ada error JavaScript, tidak ada gambar rusak |
| Transaksi toko: jual, kembalian, stok, batal | Berhasil |
| Kasir warung: bayar pas, jual saat offline, kirim ulang | Berhasil, tidak dobel |
| Pesan dari meja lewat QR sampai dibayar | Berhasil |
| Shift buka dan tutup, pembelian, opname | Berhasil |
| Daftar akun sampai toko jadi, tambah barang | Berhasil |
| Bantuan: toko lapor, admin membalas | Berhasil |
| Kebocoran data antar toko milik orang lain | Tidak ditemukan, di luar AD-1 |

## Yang belum bisa dicek dari sini

Ini perlu dicoba langsung oleh Anda:

- [ ] Cetak struk ke printer Bluetooth (RawBT), kertas 58 mm dan 80 mm
- [ ] Scan barcode dengan kamera HP dan alat scan, serta "Kenali barang"
- [ ] Kasir saat sinyal lemah atau Wi-Fi tersambung tanpa internet (KT-20 dan KT-21)
- [ ] Pembayaran sungguhan di sandbox Midtrans, Duitku, dan QiosPay
- [ ] Email yang benar-benar terkirim: konfirmasi, lupa kata sandi, pengingat paket
- [ ] Kirim WhatsApp, bagikan gambar struk, dan pasang aplikasi ke layar utama
- [ ] Pengaturan server produksi: `APP_ENV=production`, `TRUSTED_PROXIES` berisi IP proxy (bukan `*`), kunci gateway terisi, cron berjalan, akun `password` bawaan tidak ada, cadangan data

## Tes di MySQL

`php artisan test` memakai SQLite, yang menerima teks panjang dan angka besar apa adanya. Karena itu, sebelum rilis jalankan juga di MySQL. Buat database kosong dengan nama berakhiran `_test`, lalu:

```
DB_CONNECTION=mysql DB_DATABASE=stoko_test vendor/bin/phpunit
```

Isi database itu dihapus setiap kali tes berjalan. Tes menolak berjalan di database yang namanya tidak berakhiran `test`, `testing`, atau `tmp`.

## Menjalankan ulang bukti

Test bukti ada di folder `bukti/`. Jalankan dari folder proyek, misalnya:

```
vendor/bin/phpunit docs/qc/bukti/barang-stok/ReproTinggiTest.php
```

Kebanyakan test ini **lulus selama bug-nya masih ada** dan gagal setelah diperbaiki, jadi bukti untuk ke-15 temuan Tinggi sekarang memang gagal. Pengecualian: `AdminDomainReplayTest` (sekarang lulus), `TrustedProxiesEnvTest`, dan `PosTokoMysqlCheckTest` ditulis terbalik (gagal = masih ada masalah), satu test di `AdminQcTest` memang gagal karena AD-13, dan test bernama `test_ok_`, `kontrol`, atau `pembanding` memeriksa hal yang memang sudah benar. Test ini memakai database sementara di memori dan tidak ikut jalan bersama `php artisan test`.

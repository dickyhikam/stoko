# Umum: keamanan paket, server, dan tampilan HP

[← Ringkasan QC](README.md)

7 temuan (1 Tinggi, 2 Sedang, 4 Rendah)

Isi: [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Temuan

<a id="um-1"></a>

### UM-1 · Tinggi · Terbukti: Paket yang dipakai aplikasi sudah lama dan punya celah keamanan yang sudah diketahui

> **Sudah diperbaiki 23 Desember 2026.** Laravel 13.49.0, Livewire 4.4.13, dan paket lain diperbarui. `composer audit` dan `npm audit` bersih.

- Lokasi: `composer.lock`, `package-lock.json`
- Skenario: `composer audit` (23 Des 2026) menampilkan daftar panjang celah untuk `laravel/framework` 13.11.2 (terbaru 13.49.0), `livewire/livewire` 4.3.0 (terbaru 4.4.13), `guzzlehttp/*`, `symfony/*`, `league/commonmark`, dan lainnya. `npm audit`: 0 di paket produksi, 9 di paket pengembangan (`vite`, `concurrently`).
- Dampak: yang paling relevan di sini adalah celah Livewire "Changing the Host can bypass Livewire persistent middleware". Polanya sama dengan AD-1 (pengaman panel admin terlewati dari domain utama). Celah Laravel yang berlabel kritis ("Token-based API guard Auth Bypass") tidak langsung mengenai aplikasi ini, karena `config/auth.php` hanya memakai guard sesi. Celah lain tidak saya telusuri satu per satu.
- Arah perbaikan: perbarui Laravel, Livewire, dan paket lain (`composer update`), jalankan seluruh test, lalu uji ulang AD-1. Jangan menganggap AD-1 selesai hanya karena paketnya diperbarui.
- Bukti: jalankan `composer audit --locked` dan `npm audit`.

<a id="um-2"></a>

### UM-2 · Sedang · Terbukti: `TRUSTED_PROXIES` di `.env` tidak pernah terbaca

> **Sudah diperbaiki 23 Desember 2026.** Nilainya dibaca lewat `config/app.php` dan dipasang di `AppServiceProvider`. Tes: `tests/Feature/TrustedProxiesEnvTest.php`.

- Lokasi: `bootstrap/app.php:25`
- Skenario: nilai `TRUSTED_PROXIES` diisi di `.env` sesuai petunjuk `.env.example`. `env()` di baris itu dipanggil sebelum `.env` dimuat, jadi hasilnya kosong dan proxy tidak dipercaya. Hanya bekerja kalau dipasang sebagai variabel di server (mis. pengaturan PHP-FPM atau panel hosting).
- Dampak: hanya terasa kalau server ada di belakang Cloudflare atau load balancer. Semua pengunjung terbaca dari satu alamat IP, sehingga batas percobaan login, batas pendaftaran 3 per jam, dan batas pesan dari meja dipakai bersama semua orang. `ADMIN_ALLOWED_IPS` juga membandingkan IP proxy.
- Arah perbaikan: pindahkan ke file `config/` lalu pasang proxy dari sana. Jangan memakai `*` (lihat AD-8).
- Bukti: `proxyprobe.php` di folder bukti.

<a id="um-3"></a>

### UM-3 · Sedang · Terbukti: Beberapa halaman melebar atau tombolnya tertutup di HP kecil (lebar 360 px)

> **Sudah diperbaiki 24 Desember 2026.** Pengukuran 23 Desember ternyata kurang teliti: `/opname/baru` yang sudah berisi barang masih melebar, dan harga beli di `/pembelian/baru` terpotong ("1.285."). Keduanya dan deretan saringan di `/pembelian` sudah dibetulkan. Semua halaman toko, warung, kasir, panel admin (termasuk `/admin/pendaftar/{id}`), dan halaman tanpa login lalu diukur ulang di lebar 360 dan 390 px dengan huruf aslinya: tidak ada yang melebar.

- Lokasi: `/jual/{id}`, `/jual`, `/meja/qr`, `/laporan/cetak`, `/admin/pendaftar/{id}`, `/menu/pilihan`, `/daftar`, `/lainnya/yang-baru`, `/laporan/catatan`, `/pembelian/baru`, `/opname/baru`
- Skenario: dibuka di Chrome dengan lebar 360 px.
  - Detail transaksi (`/jual/{id}`): tombol kembali tertutup tombol WA, tinggal sekitar 24 px yang terlihat.
  - Kotak cari di `/jual`: pemilik hanya punya ruang sekitar 60 px untuk mengetik, kasir sekitar 120 px.
  - Halaman lebih lebar dari layar dan bisa digeser ke samping: `/meja/qr` (370 px), `/admin/pendaftar/{id}` (398 px), `/laporan/cetak` (457–470 px).
  - Tombol kembali gepeng di `/lainnya/yang-baru`, `/laporan/catatan`, `/pembelian/baru`, `/opname/baru`.
  - Nama kategori di `/menu/pilihan` terpotong jadi sekitar 3 huruf; label langkah di `/daftar` terpotong; tombol di kepala halaman depan turun ke baris kedua.
- Dampak: susah dipakai di HP murah, padahal itu perangkat utama pengguna aplikasi ini.
- Arah perbaikan: beri `shrink-0` pada tombol kembali, pindahkan sebagian tombol ke menu, dan perkecil isi kotak cari di layar sempit.
- Bukti: pengukuran di Chrome tanpa layar, 360 px dan 1366 px.

<a id="um-4"></a>

### UM-4 · Rendah · Terbukti: Kata dan teks yang tertinggal dari versi lama

> **Sudah diperbaiki 25 Desember 2026.** `README.md` ditulis ulang: cara memasang, akun tim, jadwal di server, tes, dan gambar panduan. Tiga lainnya sudah beres di perbaikan sebelumnya: kata "Pro", tulisan `&quot;`, dan petunjuk `SESSION_DOMAIN` (di kedua tempat sekarang: biarkan `null`). Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi dan skenario:
  - `resources/views/components/customers/⚡index.blade.php:146`: "Pelanggan + hutang adalah fitur paket **Pro**", padahal paketnya bernama Lengkap.
  - `resources/views/components/admin/⚡faqs.blade.php:106`: keterangan halaman FAQ menampilkan tulisan `&quot;` apa adanya.
  - `README.md` masih README bawaan Laravel, tidak menjelaskan cara memasang aplikasi ini.
  - `docs/SPEC.md:62` menyuruh `SESSION_DOMAIN=.tosellba.com`, `.env.example:79` menyuruh dikosongkan.
- Dampak: membingungkan; dua petunjuk pengaturan yang berlawanan bisa membuat login bermasalah.
- Arah perbaikan: betulkan teksnya dan pilih satu petunjuk `SESSION_DOMAIN`.
- Bukti: baris di atas.

<a id="um-5"></a>

### UM-5 · Rendah · Terbukti: Tombol ikon dan kotak isian tanpa nama untuk pembaca layar

> **Sudah diperbaiki 25 Desember 2026.** 11 tombol kembali dan 51 kotak isian diberi nama (`aria-label`), termasuk kotak cari di kasir, pelanggan, supplier, peta alamat, dan panel admin. Dicek dengan pemeriksaan otomatis di 128 halaman dan pemindaian semua view. Satu tes menjaga supaya tombol berisi ikon saja tanpa nama tidak muncul lagi. Belum dicoba dengan pembaca layar sungguhan (TalkBack atau VoiceOver). Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: tombol kembali di banyak halaman, tombol hapus supplier, dan sekitar 23 kelompok kotak isian (kebanyakan kotak cari)
- Skenario: pengguna pembaca layar hanya mendengar "tautan" atau "tombol" tanpa keterangan.
- Dampak: sulit dipakai pengguna tunanetra.
- Arah perbaikan: tambah `aria-label` pada komponen tombol kembali dan kotak cari; satu perubahan komponen membereskan banyak halaman.
- Bukti: pemeriksaan otomatis di semua halaman.

<a id="um-6"></a>

### UM-6 · Rendah · Terbukti: Huruf dan peta diambil dari server luar

> **Sudah diperbaiki 25 Desember 2026.** Huruf Plus Jakarta Sans disimpan di `public/fonts` (dua berkas, 49 KB, lisensi OFL ikut disertakan) dan dipasang lewat `partials/font.blade.php`. Leaflet 1.9.4 disimpan di `public/vendor/leaflet`. Tidak ada lagi permintaan ke Google Fonts atau unpkg. Gambar peta tetap dari OpenStreetMap dan pencarian alamat tetap lewat Nominatim, karena keduanya memang layanan luar. Tes: `tests/Feature/PublikUmumRapiTest.php`.

- Lokasi: hampir semua halaman (Google Fonts), peta alamat di `/lainnya/pengaturan` (Leaflet dari unpkg)
- Skenario: internet lambat atau server itu tidak bisa dihubungi.
- Dampak: huruf berubah ke huruf bawaan dan peta tidak muncul. Selain itu tidak ada yang rusak.
- Arah perbaikan: simpan huruf dan Leaflet di aplikasi sendiri.
- Bukti: daftar permintaan jaringan saat halaman dibuka.

<a id="um-7"></a>

### UM-7 · Rendah · Terbukti: Tiga test bawaan gagal kalau dijalankan di MySQL

> **Sudah diperbaiki 24 Desember 2026.** Ketiganya hanya masalah di tesnya: urutan isi JSON, nomor ID yang dianggap mulai dari 1, dan pengguna biasa yang ikut masuk sebagai admin di dalam tes. Semua tes sekarang lulus di SQLite dan di MySQL 5.7. Cara menjalankannya di MySQL ada di [README](README.md#tes-di-mysql).

- Lokasi: `ActivityLogTest::test_stok_manual_tercatat_tapi_stok_penjualan_tidak`, `VisualRecognitionTest::test_sidik_jari_toko_lain_tidak_ikut_dicocokkan`, `ReviewPromptTest::test_admin_mengatur_jadwal_pengingat`
- Skenario: seluruh test dijalankan di MySQL 5.7, hasilnya 637 dari 640 lulus. Di SQLite 640 dari 640 lulus.
- Dampak: bukan bug aplikasi. Dua yang pertama bergantung pada urutan isi JSON dan nomor ID; yang ketiga lulus kalau dijalankan sendirian dan sebabnya tidak saya telusuri sampai tuntas. Masalahnya, test bawaan hanya berjalan di SQLite, jadi error khas MySQL (teks terlalu panjang, angka terlalu besar) tidak pernah tertangkap.
- Arah perbaikan: betulkan tiga test itu dan jalankan test di MySQL juga sebelum rilis.
- Bukti: `DB_CONNECTION=mysql` dengan database khusus test. Jangan arahkan ke database kerja, karena test mengosongkan databasenya.

## Belum dicek

- Isi tiap celah di `composer audit` selain yang disebut di atas.
- Server produksi: isi `.env`, versi MySQL, cron, `memory_limit`, dan cadangan data.

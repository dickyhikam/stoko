# Tosellba

Aplikasi kasir untuk toko kelontong dan warung makan, dipakai dari browser HP. Satu aplikasi melayani banyak usaha: tiap usaha (dan tiap outletnya) punya data sendiri yang terpisah.

- **Toko**: kasir dengan scan barcode, stok, pembelian ke supplier, stok opname, hutang pelanggan.
- **Warung**: kasir dengan topping dan prasmanan, meja dan reservasi, pesan dari meja lewat QR, papan dapur, bahan, resep, dan HPP.
- **Keduanya**: laporan, struk (cetak, WhatsApp, gambar), shift kasir, beberapa pengguna dengan peran Pemilik, Admin Toko, dan Kasir.
- **Panel admin** untuk tim Tosellba: daftar usaha, paket dan harga, isi halaman depan, laporan Bantuan.

Dibangun dengan Laravel 13, Livewire 4, Alpine, dan Tailwind 3.

## Kebutuhan

- PHP 8.3 atau lebih baru, dengan Composer
- MySQL 5.7 atau lebih baru
- Node.js 20.19 atau lebih baru (hanya untuk membangun CSS dan JavaScript)

## Memasang di komputer sendiri

```
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Buat database kosong, lalu isi `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, dan `APP_URL` di `.env`. Setelah itu:

```
php artisan migrate
php artisan storage:link
npm run build
php artisan demo:create
```

`demo:create` membuat akun contoh lengkap (toko, cabang, warung, semua peran) dan menampilkan email serta kata sandinya. Selama `APP_DEBUG=true`, daftar akun demo juga tampil di bawah form halaman masuk.

Selama mengubah tampilan, jalankan `npm run dev` supaya perubahan CSS dan JavaScript langsung terlihat. Hasil `npm run build` (folder `public/build`) ikut disimpan di git, jadi bangun ulang setiap kali mengubah file di `resources/css` atau `resources/js`, atau menambah kelas Tailwind baru.

## Akun tim (panel admin)

```
php artisan admin:create nama@contoh.com --name="Nama"
php artisan admin:remove nama@contoh.com
```

Panel dibuka di `/admin`. Di server, isi `ADMIN_DOMAIN` supaya panel hanya ada di subdomainnya sendiri, dan `ADMIN_ALLOWED_IPS` kalau ingin dibatasi per alamat IP. `SESSION_DOMAIN` dibiarkan `null`.

## Di server

- Jalankan `php artisan migrate --force` setiap kali memasang versi baru.
- Pasang satu cron supaya jadwal berjalan: `* * * * * php /path/ke/aplikasi/artisan schedule:run`. Jadwalnya: `subscriptions:process` setiap pukul 06.00 (masa coba dan paket yang habis, email pengingat) dan `payments:sync` setiap 10 menit (pembayaran yang belum terkonfirmasi).
- Email (verifikasi, lupa kata sandi, pengingat paket) memakai pengaturan `MAIL_*`.
- Pembayaran langganan memakai salah satu dari Duitku, Midtrans, atau Qiospay. Kuncinya ada di `.env.example` beserta keterangannya.
- Di belakang proxy atau load balancer, isi `TRUSTED_PROXIES`.

## Tes

```
php artisan test
```

Tes memakai SQLite di memori, jadi tidak menyentuh database kerja. **Jangan** menambahkan `--env` pada perintah itu: tes akan membaca pengaturan database dari file `.env` yang ditunjuk dan mengosongkan isinya.

Sebelum rilis, jalankan juga di MySQL dengan database kosong yang namanya berakhiran `_test`:

```
DB_CONNECTION=mysql DB_DATABASE=stoko_test vendor/bin/phpunit
```

Isi database itu dihapus setiap kali tes berjalan.

## Gambar panduan

Gambar di menu Lainnya › Panduan dipotret dari layar asli akun demo. Buat ulang setiap kali tampilan berubah:

```
php artisan demo:create --fresh
npm run guide:shots
```

Untuk sebagian saja: `npm run guide:shots -- toko/jual warung/meja`.

## Berkas pihak ketiga di `public/`

Supaya aplikasi tidak bergantung pada server luar, tiga hal ini disimpan di dalam proyek:

- `public/fonts`: huruf Plus Jakarta Sans (lisensi OFL, berkasnya ikut disertakan). Dipasang lewat `resources/views/partials/font.blade.php`.
- `public/vendor/leaflet`: Leaflet 1.9.4 untuk peta alamat. Gambar petanya tetap diambil dari OpenStreetMap.
- `public/vendor/mediapipe`: dipakai fitur kenali barang dari kamera. Salin ulang dengan `npm run vendor:mediapipe` setelah memperbarui paketnya.

## Dokumen

- [docs/SPEC.md](docs/SPEC.md): rancangan, aturan bisnis, dan catatan perubahan.
- [docs/qc/README.md](docs/qc/README.md): hasil pemeriksaan tiap fitur, cara memakainya, dan temuan yang sudah serta belum diperbaiki.
- `config/plans.php`: isi dan batas tiap paket. Fitur khusus paket berbayar diatur di sini.
- `config/changelog.php`: isi halaman "Yang Baru" di aplikasi.

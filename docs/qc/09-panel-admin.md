# Panel super-admin

[← Ringkasan QC](README.md)

30 fitur · 13 temuan (2 Tinggi, 6 Sedang, 5 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Masuk Super Admin
- Lokasi: `/admin/masuk` — tidak ada di menu; dibuka langsung. Membuka `/admin` tanpa login otomatis diarahkan ke sini.
- Siapa: tim internal (akun tabel `admins`).
- Cara pakai: 1. Isi "Email". 2. Isi "Kata sandi". 3. Tekan "Masuk".
- Aturan: 5 kali salah untuk email + IP yang sama → ditolak 5 menit dengan pesan "Terlalu banyak percobaan masuk. Coba lagi dalam {n} detik." Salah email atau sandi pesannya sama: "Email atau kata sandi salah." Tidak ada "ingat saya". Kalau `ADMIN_ALLOWED_IPS` diisi, IP di luar daftar ditolak. Saat `APP_DEBUG=true` muncul kotak "Akun demo: admin@stoko.test / password".
- Hasil yang benar: masuk ke Dashboard admin; akun toko tidak bisa masuk lewat form ini.
- Status QC: Ada temuan (AD-1, AD-6, AD-7, AD-13)

### 2. Keluar
- Lokasi: menu akun di pojok kanan atas → "Keluar" (POST `/admin/keluar`).
- Siapa: admin.
- Cara pakai: 1. Klik nama akun di kanan atas. 2. Tekan "Keluar".
- Aturan: session dihapus dan token diganti. Di menu yang sama ada "Lihat landing ↗".
- Hasil yang benar: kembali ke halaman masuk admin; tombol Back tidak bisa membuka panel lagi.
- Status QC: OK

### 3. Pencarian cepat (bar atas)
- Lokasi: kotak "Cari toko atau email owner…" di bar atas semua halaman panel.
- Siapa: admin.
- Cara pakai: 1. Ketik nama toko / email pemilik. 2. Enter.
- Aturan: membuka halaman Toko dengan kata kunci itu (`/admin/tenants?q=...`).
- Hasil yang benar: daftar toko tersaring.
- Status QC: OK

### 4. Dashboard
- Lokasi: `/admin` — menu "Dashboard".
- Siapa: admin.
- Cara pakai: 1. Buka menu "Dashboard". 2. Baca kartu angka "Total Toko", "Toko Aktif", "MRR Estimasi", "Pembayaran 30 hari". 3. Lihat "Perlu tindakan" ("Testimoni perlu ditinjau", "Uang dikembalikan, paket masih aktif", "Trial habis ≤ 3 hari", "Toko belum bayar tagihan"). 4. Lihat "Toko Terbaru", "Pembayaran Terakhir", "Distribusi Paket", grafik "Pendaftaran" (7 hari) dan "Pendapatan" (14 hari).
- Aturan: hanya baca, tidak ada tombol ubah data.
- Hasil yang benar: angka cocok dengan daftar toko dan pembayaran yang lunas.
- Status QC: Ada temuan (AD-3)

### 5. Toko (daftar semua toko)
- Lokasi: `/admin/tenants` — menu "Toko".
- Siapa: admin.
- Cara pakai: 1. Buka menu "Toko". 2. Ketik di "Nama toko, owner, atau email…". 3. Tekan salah satu kartu saring: "Semua toko", "Aktif", "Sedang trial", "Paket Gratis", "Expired & suspend". 4. Klik baris toko untuk membuka detailnya.
- Aturan: 20 toko per halaman. Kolom: Toko, Pemilik, Paket, Status, Karyawan, Berakhir, Daftar. Kosong: "Tidak ada toko yang cocok."
- Hasil yang benar: semua toko dari semua pemilik terlihat; saringan dan pencarian cocok.
- Status QC: Ada temuan (AD-3)

### 6. Detail Toko
- Lokasi: `/admin/tenants/{id}` — menu "Toko" → klik satu toko.
- Siapa: admin.
- Cara pakai: 1. Buka toko dari daftar. 2. Baca kartu "Info toko", "Langganan", "Yang bisa diakses", "Pengguna toko", "Outlet lain milik pemilik ini", "Riwayat pembayaran", "Riwayat tindakan admin".
- Aturan: angka penjualan hanya menghitung transaksi selesai (batal/terbuka tidak ikut).
- Hasil yang benar: data toko itu saja yang tampil.
- Status QC: OK

### 7. Suspend toko
- Lokasi: Detail Toko → tombol "Suspend toko".
- Siapa: admin.
- Cara pakai: 1. Tekan "Suspend toko". 2. Setujui konfirmasi "Suspend toko ini? Pengguna toko akan diarahkan ke halaman paket habis."
- Aturan: tercatat di Log Aktivitas sebagai `tenant.suspend`. Muncul pesan "Toko disuspend".
- Hasil yang benar: semua pengguna toko itu tidak bisa memakai aplikasi sampai suspend dicabut.
- Status QC: Ada temuan (AD-1, AD-4)

### 8. Cabut suspend / Aktifkan ulang 30 hari
- Lokasi: Detail Toko → tombol "Cabut suspend" (ditambah " (+30 hari)" kalau bukan Paket Gratis) atau "Aktifkan ulang 30 hari".
- Siapa: admin.
- Cara pakai: 1. Tekan tombolnya. 2. Setujui konfirmasi "Buka lagi toko ini di Paket Gratis?" atau "Aktifkan ulang toko ini dengan masa aktif 30 hari?".
- Aturan: Paket Gratis hanya dibuka lagi; paket lain masa aktifnya diset 30 hari dari sekarang. Pesan "Toko diaktifkan".
- Hasil yang benar: toko bisa dipakai lagi.
- Status QC: Sudah diperiksa reviewer langganan (lihat `08-paket-pembayaran.md`) — tidak diulang di sini.

### 9. Perpanjang trial 14 hari
- Lokasi: Detail Toko → tombol "Perpanjang trial 14 hari".
- Siapa: admin.
- Cara pakai: 1. Tekan tombolnya. 2. Setujui "Jadikan toko ini trial dan perpanjang 14 hari?".
- Aturan: paket toko dijadikan trial, masa trial = 14 hari dari sekarang, tanggal langganan berbayar dikosongkan.
- Hasil yang benar: toko trial mendapat tambahan waktu coba.
- Status QC: Ada temuan (AD-2)

### 10. Pendaftar (daftar akun pemilik)
- Lokasi: `/admin/pendaftar` — menu "Pendaftar".
- Siapa: admin.
- Cara pakai: 1. Buka menu "Pendaftar". 2. Cari di "Nama, email, HP, atau toko…". 3. Saring: "Semua", "Punya toko", "Belum buat toko", "Ditangguhkan". 4. Klik satu akun.
- Aturan: 20 per halaman.
- Hasil yang benar: terlihat siapa yang sudah daftar tapi belum membuat toko.
- Status QC: OK

### 11. Detail Akun + Tangguhkan akun / Aktifkan kembali
- Lokasi: `/admin/pendaftar/{id}` — menu "Pendaftar" → klik satu akun.
- Siapa: admin.
- Cara pakai: 1. Baca "Profil akun", "Toko yang didaftarkan", "Karyawan", "Pembayaran langganan", "Riwayat tindakan admin". 2. Untuk menutup akun: tekan "Tangguhkan akun", isi "Alasan penangguhan", tekan "Tangguhkan" (atau "Batal"). 3. Untuk membuka: tekan "Aktifkan kembali", setujui "Aktifkan kembali akun ini? Pemiliknya bisa masuk lagi."
- Aturan: alasan wajib, 5–255 huruf. Pesan: "Akun ditangguhkan. Session yang sedang login langsung keluar." / "Akun diaktifkan kembali." Tercatat `user.suspend` / `user.unsuspend`.
- Hasil yang benar: akun yang ditangguhkan langsung keluar dan tidak bisa masuk lagi sampai diaktifkan.
- Status QC: OK (lebar halaman di HP 360px lihat UM-2)

### 12. Paket & Akses
- Lokasi: `/admin/paket` — menu "Paket & Akses".
- Siapa: admin.
- Cara pakai / Aturan / Hasil: lihat laporan reviewer langganan.
- Status QC: di luar bagian saya (reviewer langganan).

### 13. Voucher
- Lokasi: `/admin/voucher` — menu "Voucher".
- Siapa: admin.
- Cara pakai / Aturan / Hasil: lihat laporan reviewer langganan.
- Status QC: di luar bagian saya (reviewer langganan).

### 14. Landing Page — tab Hero
- Lokasi: `/admin/landing` — menu "Landing Page" → tab "Hero".
- Siapa: admin.
- Cara pakai: 1. Ubah judul baris 1 dan 2, "Kata yang diberi warna lime", sub-judul, dan daftar teks berganti (satu baris satu teks). 2. Tekan "Simpan Hero".
- Aturan: judul wajib, maks 40 huruf per baris; kata berwarna maks 30; sub-judul wajib maks 300; teks berganti wajib, maks 10 baris. Pesan "Hero disimpan".
- Hasil yang benar: halaman depan langsung berubah.
- Status QC: Ada temuan (AD-12)

### 15. Landing Page — tab Angka
- Lokasi: `/admin/landing` → tab "Angka".
- Siapa: admin.
- Cara pakai: 1. Isi 4 angka statistik (nilai, akhiran, keterangan). 2. Tekan "Simpan Angka".
- Aturan: harus tepat 4; nilai 0–9.999.999; akhiran maks 8 huruf; keterangan maks 90. Pesan "Angka statistik disimpan".
- Hasil yang benar: angka di halaman depan berubah.
- Status QC: OK

### 16. Landing Page — tab SEO
- Lokasi: `/admin/landing` → tab "SEO".
- Siapa: admin.
- Cara pakai: 1. Isi judul dan deskripsi. 2. Tekan "Simpan SEO".
- Aturan: judul maks 70, deskripsi maks 160. Pesan "SEO disimpan".
- Hasil yang benar: judul tab browser dan deskripsi pencarian berubah.
- Status QC: OK

### 17. Landing Page — tab Testimoni
- Lokasi: `/admin/landing` → tab "Testimoni".
- Siapa: admin.
- Cara pakai: 1. Atur tampilan bagian testimoni. 2. Tekan "Simpan".
- Aturan: pesan "Pengaturan testimoni disimpan".
- Hasil yang benar: bagian testimoni di halaman depan mengikuti pengaturan.
- Status QC: OK

### 18. FAQ Landing
- Lokasi: `/admin/faq` — menu "FAQ".
- Siapa: admin.
- Cara pakai: 1. Tekan "+ Pertanyaan" (atau "Salin FAQ bawaan untuk diedit" saat masih kosong). 2. Isi "Pertanyaan" dan "Jawaban", centang "Tampilkan di landing". 3. Simpan. 4. Atur urutan dengan ↑ / ↓, ganti "Tampil"/"Sembunyi", atau "Hapus" (konfirmasi "Hapus FAQ ini?").
- Aturan: pertanyaan 5–200 huruf, jawaban 5–2000 huruf. Semua perubahan tercatat di log.
- Hasil yang benar: daftar tanya-jawab di halaman depan sama dengan yang berstatus "Tampil", sesuai urutan.
- Status QC: Ada temuan (AD-4, AD-12) (tanda `&quot;` di sub-judul lihat UM-2)

### 19. Testimoni — undangan, tulis manual, tinjau
- Lokasi: `/admin/testimoni` — menu "Testimoni" (ada angka merah kalau ada yang perlu ditinjau).
- Siapa: admin.
- Cara pakai: 1. "Buat link undangan" → pilih toko di "Untuk toko (opsional)" → salin linknya ("Salin link") dan kirim ke pemilik. 2. Atau "Tulis manual": isi Nama, Usaha & kota, Isi testimoni, Bintang, Lama pakai. 3. Di tab "Perlu ditinjau": tekan "Setujui" atau "Tolak"; untuk masukan yang tidak boleh ditayangkan tekan "Tandai sudah dibaca". 4. Di tab "Disetujui": "Tampil"/"Sembunyi", "Ubah", "Hapus" (konfirmasi "Hapus testimoni ini?"). 5. Di tab "Menunggu diisi": "Salin link" atau "Batalkan" (konfirmasi "Batalkan undangan ini? Link tidak bisa dipakai lagi.").
- Aturan: Nama maks 80, Usaha & kota maks 120, isi 20–500 huruf, Lama pakai maks 40. Penilaian yang pemiliknya tidak mengizinkan ditayangkan tidak bisa disetujui. Tab: "Perlu ditinjau", "Disetujui", "Menunggu diisi", "Sudah dibaca", "Ditolak"; 20 baris per halaman.
- Hasil yang benar: hanya testimoni yang disetujui + "Tampil" + diizinkan pemiliknya yang muncul di halaman depan.
- Status QC: Ada temuan (AD-10, AD-12)

### 20. Testimoni — "Minta penilaian di aplikasi"
- Lokasi: `/admin/testimoni` → kotak "Minta penilaian di aplikasi".
- Siapa: admin.
- Cara pakai: 1. Centang "Aktif". 2. Isi "Muncul pertama setelah" (hari) dan "Kalau ditunda, muncul lagi tiap" (hari). 3. Tekan "Simpan".
- Aturan: muncul pertama 0–365 hari; ulang 1–90 hari.
- Hasil yang benar: pemilik toko mendapat ajakan memberi penilaian sesuai jadwal; hasilnya masuk tab "Perlu ditinjau".
- Status QC: OK

### 21. Form testimoni untuk pemilik (link undangan)
- Lokasi: `/testimoni/{token}` — link dari admin, tanpa login.
- Siapa: siapa saja yang memegang link.
- Cara pakai: 1. Buka link. 2. Isi nama, usaha, bintang, isi testimoni, centang persetujuan. 3. Kirim.
- Aturan: link sekali pakai dan berlaku 30 hari; maksimal 20 kali buka per menit; hasilnya menunggu ditinjau admin.
- Hasil yang benar: testimoni masuk tab "Perlu ditinjau", belum tampil di halaman depan.
- Status QC: OK (catatan AD-9, AD-12)

### 22. Log Aktivitas
- Lokasi: `/admin/log` — menu "Log Aktivitas".
- Siapa: admin.
- Cara pakai: 1. Buka menu. 2. Baca kolom Waktu, Admin, Aksi, Objek, IP. 3. Tekan "detail" untuk melihat perubahan.
- Aturan: 30 baris per halaman; tidak bisa diubah atau dihapus dari panel.
- Hasil yang benar: setiap tindakan admin tercatat dengan nama admin dan IP.
- Status QC: Ada temuan (AD-1, AD-4, AD-11)

### 23. Iklan (kelola iklan)
- Lokasi: `/admin/iklan` — menu "Iklan".
- Siapa: admin.
- Cara pakai: 1. Tekan "Iklan baru". 2. Isi "Pengiklan", "Judul", "Teks", "Tombol", "Link tujuan", pilih "Tayang di", "Untuk" (semua / toko / warung), "Bobot tayang", "Mulai", "Selesai", unggah gambar bila ada, centang "Tayangkan". 3. Simpan. 4. Ubah, "Hapus gambar", atau "Hapus" (konfirmasi "Hapus iklan ini beserta statistiknya?").
- Aturan: Pengiklan maks 80, Tombol maks 30, Judul maks 80, Teks maks 160; link harus http/https maks 500; minimal satu tempat tayang ("Pilih minimal satu tempat tayang."); bobot 1–10; "Selesai" tidak boleh sebelum "Mulai"; gambar maks 1 MB. Status: "Tayang" / "Di luar jadwal" / "Berhenti". Angka atas: "Toko yang melihat iklan", "Iklan tayang", "Total tayangan", "Klik".
- Hasil yang benar: iklan hanya tayang dalam jadwalnya dan hanya di jenis usaha yang dipilih.
- Status QC: Ada temuan (AD-4, AD-12)

### 24. Iklan di aplikasi toko (slot iklan + klik)
- Lokasi: kotak iklan di Dashboard, Laporan, dan menu Lainnya milik toko; klik lewat `/iklan/{ad}`.
- Siapa: pengguna toko yang paketnya tidak punya fitur "tanpa iklan" (bawaan: Paket Gratis). Trial dan Lengkap tidak melihat iklan.
- Cara pakai: 1. Buka halaman toko. 2. Iklan muncul sendiri. 3. Tekan tombol iklan → dibawa ke link pengiklan.
- Aturan: iklan dipilih acak menurut bobot; tayangan dihitung tiap kali tampil; klik dihitung sekali per pengguna per 30 menit; iklan yang sudah berhenti → 404; maksimal 30 klik per menit.
- Hasil yang benar: toko berbayar tidak pernah melihat iklan; angka klik tidak bisa digelembungkan satu orang.
- Status QC: OK

### 25. Bantuan (kotak masuk laporan toko)
- Lokasi: `/admin/bantuan` — menu "Bantuan" (ada angka kalau ada yang belum dibalas).
- Siapa: admin.
- Cara pakai: 1. Pilih tab "Belum dibalas", "Dibalas", "Selesai", atau "Semua". 2. Klik satu laporan. 3. Tulis balasan, tekan "Kirim balasan". 4. Kalau sudah beres tekan "Tandai selesai".
- Aturan: balasan 2–2000 huruf. Pesan "Balasan terkirim" / "Laporan ditandai selesai". Kalau toko membalas lagi, laporan kembali ke "Belum dibalas".
- Hasil yang benar: pemilik toko melihat balasan di halaman Bantuan mereka.
- Status QC: Ada temuan (AD-1, AD-5, AD-11)

### 26. Pengumuman untuk semua toko
- Lokasi: `/admin/bantuan` → kotak "Pengumuman untuk semua toko". Tampil sebagai pita di atas aplikasi toko dan layar kasir.
- Siapa: admin yang memasang; semua pengguna toko yang melihat.
- Cara pakai: 1. Tulis teks. 2. Pilih jenis ("Info" / "Gangguan"). 3. Pilih lama tampil ("1 jam", "3 jam", "Sampai akhir hari ini", "Sampai dihapus"). 4. Tekan "Tampilkan". 5. Kalau hanya memperbaiki tulisannya, biarkan pilihan "Tetap sampai …". 6. Untuk mencabut tekan "Hapus" (ditanya dulu).
- Aturan: teks 5–200 huruf. Pesan "Pengumuman tampil di semua toko" / "Pengumuman dihapus". Toko melihat perubahan paling lambat 1 menit kemudian. Tidak tampil di halaman depan / halaman masuk.
- Hasil yang benar: pita muncul di semua toko dan hilang sendiri saat waktunya habis.
- Status QC: Ada temuan (AD-1, AD-4, AD-11, AD-12)

### 27. Batas IP dan alamat khusus panel (pengaturan server)
- Lokasi: file `.env` — `ADMIN_DOMAIN`, `ADMIN_ALLOWED_IPS`, `TRUSTED_PROXIES`.
- Siapa: yang mengurus server.
- Cara pakai: 1. Isi `ADMIN_DOMAIN=admin.namadomain.com` supaya panel hanya ada di subdomain itu. 2. Isi `ADMIN_ALLOWED_IPS` (dipisah koma, boleh rentang) supaya panel hanya bisa dibuka dari IP itu. 3. Jalankan `php artisan config:cache` setelah mengubah.
- Aturan: `ADMIN_ALLOWED_IPS` kosong = tidak dibatasi. Saat `ADMIN_DOMAIN` diisi, `/admin` di domain utama 404 dan halaman toko tidak bisa dibuka dari subdomain admin.
- Hasil yang benar: panel tidak bisa disentuh dari luar subdomain / IP yang diizinkan.
- Status QC: Ada temuan (AD-1, AD-8) (TRUSTED_PROXIES diabaikan lihat UM-2)

### 28. Perintah: buat / ganti sandi admin
- Lokasi: terminal server.
- Siapa: yang punya akses server.
- Cara pakai: 1. Jalankan `php artisan admin:create email@tosellba.com --name="Nama"`. 2. Ketik "Kata sandi (min. 12 karakter)". 3. Ketik "Ulangi kata sandi". 4. Kalau email sudah ada, jawab pertanyaan "Admin {email} sudah ada. Ganti kata sandinya?".
- Aturan: `--name` wajib untuk akun baru (min 2 huruf); sandi min 12 huruf dan harus sama dua kali. Keluaran: "Admin {email} dibuat." atau "Kata sandi {email} diganti."
- Hasil yang benar: admin bisa masuk di halaman Masuk Super Admin.
- Status QC: Ada temuan (AD-6)

### 29. Perintah: buat akun demo
- Lokasi: terminal server.
- Siapa: yang punya akses server.
- Cara pakai: 1. Jalankan `php artisan demo:create`. Pilihan: `--fresh` (hapus akun demo lama lalu buat ulang), `--password=...` (sandi semua akun demo, min 8 huruf), `--days=45` (berapa hari riwayat penjualan dibuat).
- Aturan: tanpa `--password`, sandinya `password` kecuali di lingkungan `production` (dibuat acak 14 huruf dan ditampilkan). Kalau sudah ada: "Akun demo sudah ada. Pakai --fresh untuk menghapus dan membuatnya ulang." Akun: owner@demo.test, admin@demo.test, kasir@demo.test, kasir2@demo.test, kasir.cabang@demo.test, admin.warung@demo.test, kasir.warung@demo.test, kasir2.warung@demo.test. Toko: Toko Demo, Toko Demo Cabang, Warung Demo (Paket Lengkap tanpa tanggal habis).
- Hasil yang benar: akun demo siap dipakai untuk presentasi tanpa menyentuh toko asli.
- Status QC: Ada temuan (AD-3, AD-7)

### 30. Perintah: isi data contoh (seeder)
- Lokasi: terminal — `php artisan db:seed` / `php artisan migrate --seed`.
- Siapa: developer.
- Aturan: menolak jalan kalau sudah ada toko di database. Membuat admin `admin@stoko.test` dan `support@stoko.test` dengan sandi `password`.
- Hasil yang benar: hanya dipakai di komputer developer.
- Status QC: Ada temuan (AD-7)

## Temuan

<a id="ad-1"></a>

### AD-1 · Tinggi · Terbukti: Aksi panel admin bisa dijalankan dari domain utama tanpa login admin dan tanpa lolos batas IP (saat `ADMIN_DOMAIN` diisi)

> **Sudah diperbaiki 23 Desember 2026.** Komponen panel memeriksa login admin dan IP sendiri, dari domain mana pun (`app/Support/SnapshotGuard.php`).

- Lokasi: `routes/web.php:48-53` (grup admin terikat domain), `app/Providers/AppServiceProvider.php:34-42` (pengaman hanya dipasang sebagai middleware route), semua komponen `resources/views/components/admin/⚡*.blade.php` (tidak ada pengecekan admin di dalam komponennya).
- Skenario: produksi memakai `ADMIN_DOMAIN=admin.tosellba.com` dan `ADMIN_ALLOWED_IPS` diisi. Seseorang memegang isi halaman panel yang pernah dibuka admin (mantan admin yang akunnya sudah dihapus, halaman yang tersimpan/ter-cache di browser, file rekaman jaringan). Ia mengirim ulang data halaman itu ke alamat Livewire di domain utama (`tosellba.com/livewire-xxxx/update`), bukan ke subdomain admin. Yang terjadi: perintahnya dijalankan. Di test, tamu tanpa login (baris admin sudah dihapus, IP di luar daftar) berhasil men-suspend toko; log mencatat `admin_id: null`. Test kedua: akun toko biasa memakai data halaman "Bantuan" admin → berhasil memasang pengumuman ke semua toko ("Transfer biaya langganan ke rekening 999 a.n. Penipu") dan ikut menerima isi laporan toko lain. Yang seharusnya: ditolak (404), sama seperti kalau dikirim ke subdomain admin.
- Kenapa bisa: pengecekan admin dan IP dicari ulang berdasarkan alamat halaman asal. Di domain utama alamat seperti `tenants/5` tidak ada, jadi tidak ada pengecekan sama sekali; alamat yang kebetulan sama dengan halaman toko (`/bantuan`, `/masuk`, `/`) malah memakai pengecekan milik toko. Data halaman itu tidak punya masa berlaku dan tidak terikat ke akun yang login.
- Dampak: mantan admin tetap bisa suspend/aktifkan toko, tangguhkan akun, ubah landing, pasang pengumuman palsu, baca laporan bantuan semua toko; batas IP tidak berguna untuk jalur ini; log tidak tahu siapa pelakunya. Syaratnya pelaku harus pernah memegang halaman panel yang sah, jadi bukan terbuka untuk semua orang. Naik jadi Kritis begitu ada admin yang diberhentikan. Mode `/admin` (tanpa `ADMIN_DOMAIN`) aman — lihat kontrol.
- Arah perbaikan: cek guard `admin` + batas IP di dalam setiap komponen `admin.*` (satu trait dengan `boot()`), jangan hanya di route; atau tolak permintaan Livewire untuk komponen `admin.*` kalau host bukan `ADMIN_DOMAIN`.
- Bukti: `bukti/admin/AdminDomainReplayTest.php` — `test_snapshot_admin_diputar_ulang_di_domain_utama_tanpa_login_melewati_guard_dan_ip_allowlist` (status 200, toko jadi `suspended`, log `admin_id: null`) dan `test_snapshot_bantuan_admin_dipakai_akun_toko_biasa_di_domain_utama` (status 200, pengumuman terpasang). Kontrol mode `/admin`: `AdminQcTest.php::test_kontrol_mode_prefix_snapshot_admin_ditolak_untuk_tamu` → 404, toko tidak berubah.
- Cek ulang: test dijalankan ulang, hasilnya sama. Livewire punya celah resmi dengan pola yang sama, lihat UM-1.

<a id="ad-2"></a>

### AD-2 · Tinggi · Terbukti: "Perpanjang trial 14 hari" pada toko berbayar menghapus sisa masa langganan yang sudah dibayar

> **Sudah diperbaiki 23 Desember 2026.** Tombol hanya ada untuk toko trial dan Paket Gratis, server menolak paket berbayar, dan jumlahnya tetap 14 hari.

- Lokasi: `resources/views/components/admin/⚡tenant-detail.blade.php:49-64` (aksi) dan `:188-189` (tombol tampil untuk semua toko, apa pun paketnya).
- Skenario: toko Paket Lengkap, aktif, sisa 200 hari. Admin menekan "Perpanjang trial 14 hari" (misalnya salah toko, atau mengira ini bonus 14 hari) dan menyetujui "Jadikan toko ini trial dan perpanjang 14 hari?". Yang terjadi: paket jadi `trial`, tanggal langganan dikosongkan, trial berakhir 14 hari lagi. 200 hari yang sudah dibayar hilang dan tidak ada tombol untuk mengembalikannya. Yang seharusnya: tombol tidak ada / ditolak untuk toko berbayar, atau sisa masa berbayar tetap disimpan.
- Tambahan: jumlah hari dikirim dari browser tanpa batas. `extendTrial(-30)` membuat trial langsung habis; `extendTrial(36500)` memberi trial 100 tahun. Pada toko Paket Gratis tombol ini juga mengubahnya jadi trial tanpa peringatan; pada toko yang disuspend tombol ini sekaligus mencabut suspend.
- Dampak: pelanggan berbayar kehilangan masa aktif karena satu klik; setelah 14 hari toko turun ke Gratis/terkunci.
- Arah perbaikan: tampilkan tombol hanya untuk toko trial (atau trial yang baru habis), tolak di server untuk paket berbayar, dan kunci jumlah hari di server (mis. hanya 7/14/30).
- Bukti: `AdminQcTest.php::test_bukti_perpanjang_trial_menghapus_masa_berbayar` (keluaran: `paket: trial | langganan sampai: NULL | trial sampai: 2027-01-06`) dan `test_bukti_jumlah_hari_perpanjang_trial_bisa_diisi_bebas_dari_browser` (`-30` → 2026-11-28; `36500` → 2126-11-29).

<a id="ad-3"></a>

### AD-3 · Sedang · Terbukti: Angka Dashboard dan saringan "Sedang trial" tidak cocok dengan keadaan sebenarnya

> **Sudah diperbaiki 23 Desember 2026.** Setiap toko masuk satu kelompok saja, rumus "aktif" sama di Dashboard dan halaman Toko, dan MRR hanya menghitung toko yang pernah membayar. Baris "Trial habis" dan "Toko belum bayar tagihan" membuka daftar yang sudah tersaring. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `resources/views/components/admin/⚡dashboard.blade.php:23-36`; `resources/views/components/admin/⚡tenants.blade.php:48,62`.
- Skenario: 3 toko, tidak ada satu pun pembayaran: (a) trial yang sudah habis, (b) trial yang disuspend, (c) toko demo hasil `demo:create` (Paket Lengkap tanpa tanggal habis). Yang terjadi: Dashboard menampilkan Trial = 2 dan Expired = 2 (dua toko yang sama dihitung dua kali, jumlah "Distribusi Paket" = 5 untuk 3 toko), "berbayar" = 1 dan "MRR Estimasi" = Rp 35.000 dari toko demo yang tidak pernah bayar. Di halaman Toko, saringan "Sedang trial" tetap menampilkan toko yang trialnya sudah habis. Yang seharusnya: tiap toko masuk satu kelompok saja; MRR hanya dari toko yang benar-benar punya pembayaran lunas; "Sedang trial" hanya trial yang masih berjalan.
- Tambahan: "Toko Aktif" di Dashboard dihitung dari tanggal, kartu "Aktif" di halaman Toko dihitung dari status, jadi dua angka itu bisa berbeda. "Pembayaran pending" di "Perlu tindakan" tidak bisa diklik (tidak ada halaman pembayaran di panel) dan "Trial habis ≤ 3 hari" membuka daftar toko tanpa saringan. Dashboard memuat semua toko ke memori setiap dibuka; setelah promo selesai (2027-02-28) ada satu query pembayaran per toko berbayar.
- Dampak: tim membaca omzet bulanan dan jumlah pelanggan yang salah; makin banyak akun demo makin besar selisihnya.
- Arah perbaikan: kelompokkan tiap toko ke satu status (pakai `isActive()` lebih dulu), keluarkan toko demo/tanpa pembayaran dari MRR, samakan rumus "aktif" di dua halaman.
- Bukti: `AdminQcTest.php::test_bukti_angka_dashboard_dobel_dan_mrr_menghitung_toko_yang_tidak_bayar` — keluaran `{"total":3,"active":1,"expired":2,"trial":2,"free":0,"paying":1,"mrr":35000}` dan `html memuat 'Trial Habis': YA`.

<a id="ad-4"></a>

### AD-4 · Sedang · Terbukti: Di MySQL, beberapa aksi admin berakhir error 500 setelah datanya sudah tersimpan, karena kolom "Objek" di log hanya 120 huruf

> **Sudah diperbaiki 23 Desember 2026.** Teks objek dipotong sebelum masuk log, dan aksi Bantuan serta pengumuman punya nama yang terbaca. Diuji juga di MySQL. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: migrasi `admin_activity_logs.subject` = `string(120)`; pemanggil: `⚡support.blade.php:72-73,79-80` (teks pengumuman sampai 200 huruf), `⚡faqs.blade.php:56,59,70,92` (pertanyaan sampai 200 huruf), `⚡ads.blade.php:91,107,113` (pengiklan + " · " + judul sampai 163 huruf), `⚡tenant-detail.blade.php:34,45,62` (nama toko, kolomnya 255). `config/database.php` memakai `strict => true`.
- Skenario: admin memasang pengumuman 150 huruf (form mengizinkan sampai 200). Pengumuman disimpan dan tampil di semua toko, lalu pencatatan log mencoba menyimpan 150 huruf ke kolom 120 → MySQL menolak (error 1406) → admin melihat layar error, tidak ada pesan "Pengumuman tampil di semua toko", tidak ada catatan log. Hal yang sama untuk FAQ dengan pertanyaan 121–200 huruf: tersimpan tapi error; dan karena "Hapus" mencatat log dulu sebelum menghapus, FAQ sepanjang itu tidak bisa dihapus lagi dari panel. Yang seharusnya: aksi selesai normal dan log tercatat (teks dipotong).
- Dampak: admin mengira gagal lalu mengulang; aksi penting tidak tercatat di log; FAQ panjang tidak bisa dihapus.
- Arah perbaikan: potong `subject` di `AdminActivityLog::record()` (`Str::limit($subject, 117)`) atau lebarkan kolom jadi 255.
- Bukti: `AdminQcTest.php::test_bukti_teks_objek_log_lebih_panjang_dari_kolom_120` — yang dikirim ke kolom = 150 huruf (SQLite tidak menolak). Yang TIDAK bisa saya jalankan: penolakan oleh MySQL itu sendiri (lihat "Cek ulang"). `AdminActivityLog::record()` (`app/Models/AdminActivityLog.php:27`) tidak memotong teks.
- Cek ulang: terbukti di MySQL. Pengumuman 150 huruf tersimpan, tetapi layarnya error 500.

<a id="ad-5"></a>

### AD-5 · Sedang · Terbukti: Kotak masuk Bantuan hanya menampilkan 100 laporan terbaru; laporan lama yang belum dibalas tidak bisa dibuka

> **Sudah diperbaiki 23 Desember 2026.** Daftar punya halaman berikutnya (30 per halaman), dan "Belum dibalas" diurutkan dari yang paling lama menunggu. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `resources/views/components/admin/⚡support.blade.php:87-93` (`latest('updated_at')->limit(100)`, tanpa halaman berikutnya).
- Skenario: ada 105 laporan "Belum dibalas". Admin membuka tab "Belum dibalas". Yang terjadi: hanya 100 yang paling baru tampil; 5 yang paling lama (justru yang paling lama menunggu) tidak ada di daftar dan tidak ada tombol halaman berikutnya, padahal angka di menu menghitung semuanya. Yang seharusnya: yang paling lama menunggu tampil paling atas, atau ada halaman berikutnya.
- Dampak: saat ramai (misalnya gangguan), pelapor paling awal tidak pernah dibalas.
- Arah perbaikan: pakai `paginate()`, dan urutkan tab "Belum dibalas" dari yang paling lama.
- Bukti: `AdminQcTest.php::test_bukti_kotak_masuk_bantuan_hanya_100_laporan_terbaru` — `belum dibalas di database: 105 | yang tampil: 100 | laporan tertua tampil: TIDAK`.

<a id="ad-6"></a>

### AD-6 · Sedang · Terbukti: Mengganti sandi admin tidak mengeluarkan admin yang sedang login; tidak ada cara menghapus admin

> **Sudah diperbaiki 23 Desember 2026.** Sesi admin berakhir begitu kata sandinya diganti. Admin yang sudah tidak bertugas dihapus dengan `php artisan admin:remove email`; admin terakhir tidak bisa dihapus. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `app/Console/Commands/CreateAdmin.php` (ganti sandi); `bootstrap/app.php` (`AuthenticateSingleSession` hanya memeriksa guard `web`); `app/Models/Admin.php` (tidak ada tanda aktif/nonaktif).
- Skenario: laptop admin hilang / sandi bocor. Sandi diganti dengan `php artisan admin:create email --name=...` → "Kata sandi ... diganti." Yang terjadi: browser yang masih login tetap bisa memakai panel (session berlaku 8 jam sejak aktivitas terakhir, jadi selama terus dipakai tidak pernah habis). Yang seharusnya: semua session admin itu langsung keluar. Selain itu tidak ada perintah untuk menghapus/menonaktifkan admin yang sudah keluar dari tim; harus hapus baris di database dengan tangan.
- Dampak: akses admin yang bocor tidak bisa diputus dengan cepat.
- Arah perbaikan: simpan hash sandi di session admin dan cocokkan di `EnsureSuperAdmin` (atau hapus session admin itu saat sandi diganti); tambah `admin:remove`.
- Bukti: `AdminQcTest.php::test_bukti_sesi_admin_tetap_hidup_setelah_sandi_diganti` — `/admin` tetap 200 setelah sandi diganti (test memakai session yang berisi id admin, seperti session login asli).

<a id="ad-7"></a>

### AD-7 · Sedang · Terbukti: Seeder membuat dua akun super-admin dengan sandi "password" dan tidak menolak jalan di produksi

> **Sudah diperbaiki 23 Desember 2026.** Seeder menolak jalan di produksi, dan `demo:create` memakai sandi acak di luar komputer lokal. Akun yang telanjur ada di server tidak ikut terhapus, jadi perlu dicek manual.

- Lokasi: `database/seeders/DatabaseSeeder.php:82-86` (hanya menolak kalau sudah ada toko); `app/Console/Commands/CreateDemo.php` (sandi `password` di semua lingkungan selain `production`).
- Skenario: deploy pertama dijalankan dengan `php artisan migrate --seed --force` (database masih kosong, jadi seeder tidak menolak). Yang terjadi: `admin@stoko.test` dan `support@stoko.test` dengan sandi `password` ada di server asli, dan alamat itu juga tertulis di kotak "Akun demo" halaman masuk saat `APP_DEBUG=true`. Yang seharusnya: seeder menolak di `production`. Hal serupa: `demo:create` di server staging (APP_ENV bukan `production`) memberi semua akun demo sandi `password`.
- Dampak: panel admin bisa dimasuki siapa saja yang menebak akun bawaan.
- Arah perbaikan: `if (app()->isProduction()) return;` di seeder (atau jangan buat admin dari seeder); `demo:create` pakai sandi acak kecuali di `local`.
- Bukti: jejak kode (seeder tidak dijalankan supaya database kerja aman): `admins()` dipanggil tanpa cek lingkungan, satu-satunya penolakan adalah `Tenant::exists()`.

<a id="ad-8"></a>

### AD-8 · Sedang · Terbukti: `TRUSTED_PROXIES=*` (yang disarankan di `.env.example`) membuat batas IP panel bisa dipalsukan

> **Sudah diperbaiki 23 Desember 2026.** `*` dan rentang `/0` diabaikan, dan sarannya dihapus dari `.env.example`. Isi IP atau rentang proxy yang dipakai.

- Lokasi: `.env.example` (komentar "atau * untuk semua"), `bootstrap/app.php:25`, `app/Http/Middleware/RestrictAdminIp.php:20`, kunci batas login di `⚡login.blade.php`.
- Skenario: `ADMIN_ALLOWED_IPS=10.0.0.0/24`, proxy dipercaya dengan `*`, dan server bisa dihubungi langsung (tidak hanya lewat proxy). Pengunjung dari IP lain mengirim header `X-Forwarded-For: 10.0.0.5`. Yang terjadi: halaman masuk admin terbuka (200); tanpa `*` hasilnya 404. Dengan header yang diganti-ganti, batas 5 kali salah sandi juga selalu mulai dari nol. Yang seharusnya: hanya IP proxy yang benar-benar dipakai yang dipercaya.
- Dampak: batas IP dan batas percobaan login admin bisa dilewati. Catatan: saat ini nilai di `.env` memang belum terbaca (lihat UM-2); masalah ini muncul begitu itu diperbaiki atau nilainya dipasang sebagai variabel server.
- Arah perbaikan: hapus saran `*` dari `.env.example`, isi IP/rentang proxy yang dipakai.
- Bukti: `AdminQcTest.php::test_bukti_trusted_proxies_bintang_membuat_batas_ip_admin_bisa_dipalsukan` — `tanpa trust: 404 | TRUSTED_PROXIES=*: 200`.

<a id="ad-9"></a>

### AD-9 · Rendah · Terbukti: Log "request lambat" menyimpan token rahasia yang ada di alamat

> **Sudah diperbaiki 25 Desember 2026.** Yang dicatat sekarang pola alamatnya, misalnya `/reset-password/{token}`, bukan alamat aslinya. Berkas `storage/logs/slow-*.log` yang lama tidak diubah. Tes: `tests/Feature/PanelRapiTest.php`.

- Lokasi: `app/Http/Middleware/LogSlowRequests.php:41` (`'path' => $request->path()`).
- Skenario: halaman `/reset-password/{token}` atau `/testimoni/{token}` kebetulan lambat (di atas 1,5 detik). Yang terjadi: alamat lengkap berikut tokennya ditulis ke `storage/logs/slow-*.log` dan disimpan 30 hari. Yang seharusnya: hanya pola alamatnya (`reset-password/{token}`); SPEC juga hanya menyebut ms, route, status, toko, peran.
- Dampak: siapa pun yang bisa membaca log bisa memakai link reset sandi yang belum dipakai / mengisi testimoni atas nama toko.
- Arah perbaikan: tulis `$request->route()?->uri()` sebagai pengganti path asli.
- Bukti: `AdminQcTest.php::test_bukti_log_request_lambat_menyimpan_token_link` — `token undangan tertulis: YA | token reset sandi tertulis: YA`.

<a id="ad-10"></a>

### AD-10 · Rendah · Terbukti: "Tandai sudah dibaca" memindahkan masukan ke tab "Ditolak"

> **Sudah diperbaiki 25 Desember 2026.** Ada tab sendiri, "Sudah dibaca". Masukan lama yang dulu masuk "Ditolak" ikut pindah ke tab itu. Tes: `tests/Feature/PanelRapiTest.php`.

- Lokasi: `resources/views/components/admin/⚡testimonials.blade.php` (tombol "Tandai sudah dibaca" memanggil aksi tolak).
- Skenario: pemilik memberi penilaian rendah / tidak mengizinkan ditayangkan. Admin menekan "Tandai sudah dibaca". Yang terjadi: masukan pindah ke tab "Ditolak" dan log mencatat penolakan. Yang seharusnya: label tab/aksi yang netral ("Sudah dibaca" / "Arsip"), karena masukannya tidak ditolak.
- Dampak: membingungkan saat mencari masukan lama; log tidak sesuai kejadian.
- Arah perbaikan: status tersendiri, atau ganti nama tab jadi "Ditolak / diarsipkan".
- Bukti: jejak kode (tombol dan aksi di file yang sama).

<a id="ad-11"></a>

### AD-11 · Rendah · Terbukti: Empat jenis aksi tampil sebagai kode mentah di Log Aktivitas; masuk/keluar admin tidak tercatat

> **Sudah diperbaiki 25 Desember 2026.** Semua aksi punya nama yang terbaca. Masuk, gagal masuk, dan keluar panel tercatat beserta IP-nya. Satu alamat IP juga berhenti setelah 20 kali salah dalam 5 menit, walau emailnya berganti-ganti. Tes: `tests/Feature/PanelRapiTest.php`.

- Lokasi: `app/Models/AdminActivityLog.php:46-60` (daftar nama aksi).
- Skenario: admin membalas laporan, menandai selesai, memasang atau menghapus pengumuman, lalu membuka "Log Aktivitas". Yang terjadi: kolom Aksi berisi `support.reply`, `support.close`, `announcement.set`, `announcement.clear`, sementara aksi lain berbahasa Indonesia. Login admin (berhasil maupun gagal) dan keluar tidak tercatat sama sekali. Yang seharusnya: "Balas laporan", "Tandai laporan selesai", "Pasang pengumuman", "Hapus pengumuman"; login tercatat.
- Dampak: log sulit dibaca; percobaan membobol panel tidak terlihat.
- Arah perbaikan: tambah empat nama itu di `label()`; catat `admin.login` / `admin.login_failed`.
- Bukti: jejak kode — keempat kode dipakai di `⚡support.blade.php` dan tidak ada di daftar `label()`.

<a id="ad-12"></a>

### AD-12 · Rendah · Terbukti: Kumpulan hal kecil yang kurang pas (kata-kata dan alur)

> **Sudah diperbaiki 25 Desember 2026.** Sepuluh butirnya sudah dikerjakan, kecuali verifikasi dua langkah untuk panel (butir 8) yang belum dibuat. Link undangan testimoni berlaku 30 hari sejak dibuat, termasuk link yang sudah telanjur dikirim. Tes: `tests/Feature/PanelRapiTest.php`.

- Lokasi dan skenario:
  1. Pengumuman — `⚡support.blade.php` `mount()`: membuka lagi halaman Bantuan mengembalikan teks dan jenis, tapi lama tampil kembali ke "3 jam". Admin yang hanya memperbaiki salah ketik pada pengumuman "Sampai dihapus" lalu menekan "Tampilkan" tanpa sadar mengubahnya jadi 3 jam.
  2. Pengumuman — tombol "Hapus" tanpa konfirmasi, padahal langsung hilang dari semua toko.
  3. Undangan testimoni — di jendela "Buat link undangan", toko yang sudah dipilih di "Untuk toko (opsional)" tidak bisa dibatalkan, dan pilihan terakhir masih terisi saat jendela dibuka lagi → undangan berikutnya bisa tertaut ke toko yang salah.
  4. Testimoni — daftar tiap tab tidak dibagi halaman; makin lama makin berat.
  5. Hero — "Kata yang diberi warna lime" tidak diperiksa: kalau diisi dua kata atau kata yang tidak ada di judul baris 2, tidak ada yang berwarna dan tidak ada peringatan.
  6. FAQ — kalau semua disetel "Sembunyi", bagian FAQ di halaman depan tampil kosong (bukan kembali ke FAQ bawaan / disembunyikan).
  7. Iklan — angka "Toko Paket Gratis" menghitung paket `gratis` saja, padahal yang melihat iklan ditentukan oleh fitur "tanpa iklan" di Paket & Akses; kalau fitur itu diubah, angkanya tidak ikut.
  8. Masuk admin — komentar di kode (`⚡login.blade.php:36`) bilang session berakhir saat browser ditutup; kenyataannya bertahan 8 jam (`config/session.php` `expire_on_close=false`). Tidak ada verifikasi dua langkah untuk panel.
  9. Link undangan testimoni tidak punya masa berlaku.
  10. Dokumen: `docs/SPEC.md` menyuruh `SESSION_DOMAIN=.tosellba.com`, `.env.example` menyuruh dikosongkan. Kalau diisi, cookie dipakai bersama subdomain admin dan toko (file `.env` lokal memang begitu: `.stoko.test`). SPEC juga masih menyebut "harga & promo" di halaman Landing, padahal sudah pindah ke "Paket & Akses".
- Dampak: salah paham kecil, tidak merusak data.
- Arah perbaikan: per butir — simpan dan pulihkan lama tampil; tambah `wire:confirm`; tombol "kosongkan" + reset saat jendela dibuka; `paginate`; validasi kata harus ada di judul; sembunyikan bagian FAQ bila kosong; hitung toko dengan `Ads::shouldShow`; betulkan komentar dan dokumen.
- Bukti: jejak kode di file-file tersebut (tidak dibuat test karena hanya tampilan/kata-kata).

<a id="ad-13"></a>

### AD-13 · Rendah · Terbukti: Alamat detail dengan id bukan angka memberi error 500, bukan 404

> **Sudah diperbaiki 24 Desember 2026.** Alamat dengan id bukan angka, atau angka yang terlalu panjang, sekarang dijawab "tidak ditemukan" (404) di semua halaman. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: `resources/views/components/admin/⚡tenant-detail.blade.php` `mount(int $id)`; `⚡owner-detail.blade.php` `mount(int $id)`; `routes/web.php` (route `/tenants/{id}` dan `/pendaftar/{id}` tanpa `whereNumber`).
- Skenario: admin login membuka `/admin/tenants/abc` atau `/admin/pendaftar/abc` (salah ketik / link terpotong). Yang terjadi: error 500. Yang seharusnya: 404 "tidak ditemukan". Hanya terjadi untuk admin yang sudah login.
- Dampak: kosmetik; mengotori log error.
- Arah perbaikan: `->whereNumber('id')` pada dua route itu.
- Bukti: `AdminQcTest.php::test_kontrol_id_toko_bukan_angka_tidak_500` GAGAL — `[/admin/tenants/abc] 500 | [/admin/pendaftar/abc] 500`.

## Belum dicek

- Penolakan MySQL untuk teks log > 120 huruf (AD-4) — database lokal tidak dipakai; hanya dibuktikan bahwa teks 150 huruf sampai ke perintah simpan.
- Unggah gambar iklan di browser asli (pratinjau, "Hapus gambar", tampilan di HP) dan apakah file gambar lama terhapus dari penyimpanan saat iklan dihapus/diganti.
- Tampilan semua halaman panel di HP (selain yang lihat UM-2) dan pita pengumuman di layar kasir kecil.
- Hitungan tayangan iklan saat halaman toko di-refresh berulang (tayangan naik tiap tampil; tidak ada batas per pengguna) — perlu keputusan apakah itu disengaja.
- `ADMIN_DOMAIN` di server asli: perilaku cookie saat `SESSION_DOMAIN` diisi (keluar dari panel ikut mengeluarkan akun toko di browser yang sama atau tidak).
- Seeder dan `demo:create` tidak dijalankan (supaya database kerja aman); isinya hanya dibaca.
- Isi test bawaan `AdminLandingTest`, `AccountSuspensionTest`, `SupportTest`, `DemoAccountTest` tidak dibaca ulang baris per baris; alur tangguhkan akun dan balas laporan dinilai dari kode komponennya.
- Tab "Testimoni" di halaman Landing: label tiap isian tidak saya catat rinci.

# Akun, masuk, karyawan, dan outlet

[← Ringkasan QC](README.md)

21 fitur · 12 temuan (1 Tinggi, 5 Sedang, 6 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Daftar
- Lokasi: `/daftar` — dari landing (tombol daftar) atau kartu "Belum punya toko? Daftar gratis N hari" di halaman masuk. `?usaha=retail|fnb` diingat untuk onboarding.
- Siapa: tamu (belum masuk).
- Cara pakai: 1. Isi "Nama lengkap". 2. Isi "Email". 3. "Nomor HP" (opsional). 4. Isi "Kata sandi" (placeholder "Minimal 8 karakter", ada meter Terlalu pendek/Cukup/Kuat/Sangat kuat). 5. Ketuk "Lanjut Buat Toko".
- Aturan: nama min 2 huruf; email harus valid dan belum terdaftar; HP maks 30; kata sandi min 8. Maks 20 pendaftaran per jam per IP: "Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam {m} menit." Jawaban "email sudah dipakai" paling banyak 10 kali per jam per IP; sesudahnya "Terlalu banyak percobaan dari jaringan ini." Email konfirmasi dikirim, tapi gagal kirim tidak menggagalkan pendaftaran.
- Hasil yang benar: akun dibuat, langsung masuk (diingat), pindah ke `/onboarding`.
- Status QC: Ada temuan (AK-5, AK-6, AK-7, AK-8, AK-9). Kiriman email asli perlu cek manual.

### 2. Masuk
- Lokasi: `/masuk` — tautan "Masuk" di landing/halaman daftar.
- Siapa: tamu.
- Cara pakai: 1. Isi "Email". 2. Isi "Kata sandi". 3. Biarkan/hapus centang "Tetap masuk di HP ini" (bawaan tercentang; petunjuk "Hapus centang kalau HP ini dipakai bersama orang lain."). 4. Ketuk "Masuk".
- Aturan: salah → "Email atau kata sandi salah." (pesan sama untuk email tak terdaftar). 5 kali salah per email+IP → "Terlalu banyak percobaan masuk. Coba lagi dalam {n} detik." (60 detik). Akun ditangguhkan → "Akun Anda sedang ditangguhkan. Hubungi tim Tosellba untuk informasi lebih lanjut."
- Hasil yang benar: kasir langsung ke layar jual (`/jual` toko, `/kasir` warung); owner/admin ke `/beranda`.
- Status QC: Ada temuan (AK-3, AK-5). Alur dasar OK (dicakup AuthTest, AccountSuspensionTest).

### 3. Tetap masuk & satu perangkat untuk kasir
- Lokasi: otomatis saat masuk.
- Siapa: semua; aturan satu perangkat hanya untuk akun yang semua perannya kasir.
- Cara pakai: 1. Kasir masuk di HP baru. 2. HP lama dikeluarkan di permintaan berikutnya.
- Aturan: HP lama melihat "Perangkat ini dikeluarkan karena akun masuk di perangkat lain atau kata sandinya diganti. Masuk lagi kalau ini perangkat Anda." Cookie "ingat saya" lama ikut mati. Owner/admin boleh banyak perangkat. Sesi 8 jam, "ingat saya" 30 hari.
- Hasil yang benar: hanya satu HP kasir aktif; owner tidak terganggu.
- Status QC: OK (ditelusuri sampai SessionGuard; dicakup SingleDeviceTest, StayLoggedInTest). Kata "kamu" tidak seragam dengan "Anda" (AK-10).

### 4. Lupa kata sandi
- Lokasi: `/lupa-password` — tautan "Lupa kata sandi?" di halaman masuk.
- Siapa: tamu.
- Cara pakai: 1. Isi "Email". 2. Ketuk "Kirim Tautan Reset". 3. Buka email, ketuk tautannya.
- Aturan: selalu tampil "Jika email terdaftar, tautan untuk membuat kata sandi baru akan dikirim. Belum masuk dalam beberapa menit? Cek folder spam, lalu coba lagi." Emailnya dikirim setelah jawaban itu tampil. Maks 5 permintaan per 10 menit per IP: "Terlalu banyak permintaan. Coba lagi dalam beberapa menit." Satu email per menit per alamat. Tautan berlaku 60 menit.
- Hasil yang benar: email berisi tautan reset terkirim ke alamat terdaftar.
- Status QC: Ada temuan (AK-5, AK-7). Kiriman email asli perlu cek manual.

### 5. Buat kata sandi baru
- Lokasi: `/reset-password/{token}?email=…` — dari tautan di email.
- Siapa: tamu.
- Cara pakai: 1. "Email" sudah terisi. 2. Isi "Kata sandi baru". 3. Isi "Ulangi kata sandi". 4. Ketuk "Simpan Kata Sandi".
- Aturan: min 8, dua isian harus sama. Tautan salah/kedaluwarsa → "Tautan reset tidak valid atau sudah kedaluwarsa." + tautan "Minta tautan baru". Maks 5 percobaan per menit per IP: "Terlalu banyak percobaan. Coba lagi dalam satu menit."
- Hasil yang benar: kembali ke `/masuk` dengan "Kata sandi berhasil diganti. Silakan masuk kembali."; semua perangkat lain keluar.
- Status QC: OK (kode). Judul tab "Reset Password"/"Lupa Password" tidak seragam dengan "kata sandi" (AK-10).

### 6. Konfirmasi email & "Kirim ulang"
- Lokasi: tautan di email (`/verifikasi-email/{id}/{hash}`); banner di atas halaman owner: "Konfirmasi email {email} lewat tautan yang kami kirim, supaya lupa kata sandi bisa dipulihkan." + tombol "Kirim ulang".
- Siapa: banner hanya untuk owner yang belum konfirmasi. Tautan bisa dibuka tanpa masuk.
- Cara pakai: 1. Buka email, ketuk tautan. Atau 2. ketuk "Kirim ulang" di banner.
- Aturan: konfirmasi tidak wajib (aplikasi tetap bisa dipakai). Tautan berlaku 24 jam. Pesan: "Email berhasil dikonfirmasi. Terima kasih!", "Email Anda sudah terkonfirmasi sebelumnya.", "Tautan verifikasi sudah kedaluwarsa. Masuk, lalu kirim ulang tautan dari Beranda.", "Tautan verifikasi tidak valid. Kirim ulang tautan dari Beranda." Kirim ulang 1x per 60 detik: "Tunggu {n} detik sebelum mengirim ulang."
- Hasil yang benar: banner hilang setelah konfirmasi.
- Status QC: Ada temuan (AK-6). Kiriman email asli perlu cek manual.

### 7. Onboarding: buat toko/warung pertama
- Lokasi: `/onboarding` — otomatis setelah daftar, atau saat akun tidak punya toko.
- Siapa: akun yang sudah masuk dan belum punya toko.
- Cara pakai: 1. "Usaha Anda apa?": ketuk "Toko / Kelontong" atau "Warung Makan & Minuman". 2. "Beri nama {toko|warung} Anda": isi "Nama {toko}", "Nomor HP {toko}" (opsional), "Alamat {toko}" (peta), ketuk "Lanjut Pilih Paket". 3. "Pilih paket untuk mulai": pilih "Coba Gratis" atau "Paket Lengkap", ketuk "Buat Toko Saya" / "Buat Toko & Bayar".
- Aturan: nama min 2; alamat maks 200. Toko selalu dibuat sebagai trial dulu; pilih Paket Lengkap → diteruskan ke halaman bayar. Tidak ada contoh barang/menu yang dibuat.
- Hasil yang benar: toko dibuat, pemakai jadi owner, masuk `/beranda` (atau `/billing/checkout`).
- Status QC: Ada temuan (AK-8, AK-10, AK-11). Peta & "Lokasi saya" perlu cek manual di perangkat.

### 8. Keluar
- Lokasi: tombol "Keluar" di menu Lainnya, menu akun (desktop), rail; "Keluar akun" di panel Akun mode kasir; "Keluar" di onboarding dan `/paket-habis`.
- Siapa: semua.
- Cara pakai: 1. Ketuk "Keluar".
- Aturan: sesi dihapus.
- Hasil yang benar: kembali ke halaman tamu.
- Status QC: OK. Tujuan tidak seragam: dari Lainnya ke `/masuk`, dari tombol lain ke landing (AK-10).

### 9. Akun ditangguhkan
- Lokasi: otomatis.
- Siapa: akun yang ditangguhkan tim Tosellba.
- Cara pakai: tidak ada.
- Aturan: saat masuk ditolak; kalau sedang masuk, dikeluarkan di permintaan berikutnya.
- Hasil yang benar: tidak bisa memakai aplikasi, melihat pesan penangguhan.
- Status QC: OK (AccountSuspensionTest).

### 10. Mode kasir
- Lokasi: tombol "Mode kasir" (owner/admin); "Keluar mode kasir" di panel Akun. `POST /mode-kasir`.
- Siapa: owner dan admin (kasir selalu di tampilan kasir).
- Cara pakai: 1. Ketuk "Mode kasir". 2. Untuk kembali: Akun › "Keluar mode kasir".
- Aturan: kasir yang memanggilnya ditolak (403).
- Hasil yang benar: tampilan berganti ke layar jual sederhana dan sebaliknya.
- Status QC: OK (CashierModeTest).

### 11. Pindah toko
- Lokasi: rail kiri (desktop), laci menu "Pindah toko" (HP), panel Akun mode kasir "Pindah toko".
- Siapa: akun yang terdaftar di lebih dari satu toko.
- Cara pakai: 1. Ketuk toko tujuan.
- Aturan: toko yang bukan miliknya ditolak: "Akses toko ditolak". Kasir diarahkan ke layar jual toko tujuan, lainnya ke Beranda.
- Hasil yang benar: semua halaman menampilkan data toko tujuan.
- Status QC: Ada temuan (AK-3, AK-4). Pindah ke toko orang lain tidak bisa (dicek di `switchTo()` dan lagi di `ResolveTenant`).

### 12. Menu Lainnya
- Lokasi: `/lainnya` — tab "Lainnya" di navigasi bawah.
- Siapa: semua peran; isi menu mengikuti peran.
- Cara pakai: 1. Ketuk menu yang dituju. Khusus owner: "Analisa Usaha", "Tambah Cabang", "Tambah Usaha Baru" (dua terakhir hanya paket dengan multi outlet), "Pengaturan Toko|Warung", "Tampilan Struk & Invoice", "Kasir & Admin", "Paket Langganan", "Riwayat Pembayaran". Semua: "Ulangi panduan", "Keluar".
- Aturan: halaman owner dibuka peran lain → 403 "Akses ditolak untuk halaman ini."
- Hasil yang benar: hanya menu yang boleh dibuka yang tampil.
- Status QC: OK. Nama menu tidak seragam dengan sidebar desktop (AK-10).

### 13. Pengaturan Toko/Warung
- Lokasi: `/lainnya/pengaturan` — Lainnya › "Pengaturan Toko|Warung" (sidebar desktop: "Profil toko|warung").
- Siapa: owner.
- Cara pakai: 1. Logo: "Unggah logo"/"Ganti logo" (langsung tersimpan), "Hapus". 2. Isi "Nama {toko}", "Nomor HP", "Alamat" (peta), "Pesan bawah struk". 3. Ketuk "Simpan".
- Aturan: logo PNG/JPG/WEBP maks 1 MB; nama min 2; HP maks 30; alamat maks 200; pesan struk maks 300. Logo di struk hanya Paket Lengkap ("Logo di struk & invoice tersedia di Paket Lengkap.").
- Hasil yang benar: toast "Pengaturan tersimpan" / "Logo tersimpan" / "Logo dihapus"; struk memakai data baru.
- Status QC: Ada temuan (AK-4, AK-8, AK-10).

### 14. Peta alamat
- Lokasi: bagian alamat di onboarding, Pengaturan, Tambah Cabang, Usaha Baru.
- Siapa: yang bisa membuka halaman-halaman itu.
- Cara pakai: 1. Ketik alamat. 2. Ketik di "Cari di peta, mis. Jl. Mawar Sleman", ketuk "Cari". 3. Atau ketuk "Lokasi saya", atau ketuk peta. 4. "Hapus titik" untuk membatalkan.
- Aturan: pencarian min 3 huruf ("Ketik minimal 3 huruf."); 30 pencarian/menit. Pesan lain: "Alamat tidak ditemukan. Coba kata lain atau klik langsung di peta.", "Izin lokasi ditolak. Cari alamat atau klik di peta.", "Peta tidak bisa dimuat. Alamat tetap bisa diketik manual."
- Hasil yang benar: titik tersimpan bersama alamat; tanpa peta, alamat tetap bisa diketik.
- Status QC: Perlu cek manual di perangkat (peta, GPS, layanan Nominatim).

### 15. Kasir & Admin: tambah pengguna
- Lokasi: `/lainnya/pengguna` — Lainnya › "Kasir & Admin".
- Siapa: owner. Jatah: trial 2 kasir + 1 admin; Gratis 0; Lengkap tanpa batas.
- Cara pakai: 1. Ketuk "+ Tambah". 2. Di "Tambah Pengguna" pilih "Kasir" atau "Admin". 3. Isi "Nama", "Email", "Kata sandi". 4. Ketuk "Tambah".
- Aturan: nama min 2, kata sandi min 8. Jatah habis → "Batas kasir paket {Paket} adalah {n}. Naikkan paket untuk menambah lagi." atau "Paket Gratis hanya untuk pemilik. Naikkan ke Paket Lengkap untuk menambah kasir." Email sudah ada di akun mana pun → "Email ini sudah dipakai akun lain. Gunakan email lain untuk kasir/admin."
- Hasil yang benar: toast "Pengguna ditambahkan"; karyawan bisa masuk dengan email itu.
- Status QC: Ada temuan (AK-1, AK-8, AK-10).

### 16. Kasir & Admin: hapus pengguna
- Lokasi: `/lainnya/pengguna` — ikon tempat sampah (title "Hapus").
- Siapa: owner.
- Cara pakai: 1. Ketuk ikon hapus. 2. Setujui "Hapus pengguna ini?".
- Aturan: pemilik tidak bisa dihapus ("Pemilik tidak bisa dihapus"). Di jendela "Tambah Pengguna", tiap peran menulis jatahnya ("2 dari 2 terpakai" atau "tanpa batas"); kalau habis, tombol "Tambah" mati dan ada tautan "Lihat paket". Yang dihapus hanya keanggotaan di toko ini; akunnya tetap ada.
- Hasil yang benar: toast "Pengguna dihapus"; orang itu tidak bisa lagi membuka toko ini.
- Status QC: Ada temuan (AK-1).

### 17. Kasir & Admin: karyawan di cabang lain
- Lokasi: `/lainnya/pengguna` — kotak "Karyawan di cabang lain" (muncul kalau ada).
- Siapa: owner yang punya pusat + cabang.
- Cara pakai: 1. Ketuk "+ Kasir" atau "+ Admin" di samping nama.
- Aturan: hanya karyawan dari pusat/cabang dalam satu grup usaha; jatah paket tetap berlaku; selain itu "Karyawan tidak ditemukan di cabang Anda".
- Hasil yang benar: toast "Karyawan ditambahkan ke {toko}"; karyawan memakai login yang sama.
- Status QC: Ada temuan (AK-2).

### 18. Tambah Cabang
- Lokasi: `/lainnya/outlet-baru` — Lainnya › "Tambah Cabang", sidebar "Tambah cabang".
- Siapa: owner, paket dengan multi outlet (Lengkap).
- Cara pakai: 1. Isi "Nama cabang". 2. "Nomor HP (opsional)", alamat. 3. Centang "Salin {barang|menu} dari {toko}" dan bila perlu "Ikut salin jumlah stok (kosongkan = stok cabang mulai 0)". 4. Ketuk "Buat Cabang".
- Aturan: nama maks 80. Bukan owner → "Hanya pemilik toko yang dapat menambah outlet."; paket tidak mendukung → "Fitur multi outlet tidak tersedia di paket Anda." Cabang ikut jenis usaha dan sisa masa aktif toko yang sedang dibuka, lalu berlangganan sendiri.
- Hasil yang benar: cabang dibuat, pemakai langsung dipindah ke cabang itu.
- Status QC: OK (MultiOutletTest). Toast "Cabang baru dibuat" kemungkinan tidak terlihat karena langsung pindah halaman (perlu cek manual).

### 19. Tambah Usaha Baru
- Lokasi: `/lainnya/usaha-baru` — Lainnya › "Tambah Usaha Baru", tombol "+" di rail.
- Siapa: owner, paket dengan multi outlet.
- Cara pakai: 1. "Buka usaha baru": pilih jenis usaha. 2. "Kenalkan {toko|warung} barunya": isi "Nama usaha", "Nomor HP usaha", "Alamat usaha", ketuk "Lanjut". 3. "Mulai dengan apa?": pilih "Salin dari {usaha}" atau "Mulai kosong", ketuk "Buka Toko|Warung". 4. Di layar "{nama} siap dibuka" ketuk "Masuk ke {nama}".
- Aturan: nama maks 80; salinan hanya dari usaha sendiri yang jenisnya sama. "Langsung aktif, ikut masa aktif {toko} sampai {tanggal}. Setelah itu berlangganan sendiri."
- Hasil yang benar: usaha terpisah dibuat dan langsung aktif.
- Status QC: Ada temuan (AK-2, AK-10).

### 20. Halaman paket habis / tidak dapat jatah
- Lokasi: `/paket-habis` — otomatis saat paket toko habis, toko disuspend, atau karyawan tidak kebagian jatah.
- Siapa: semua peran.
- Cara pakai: owner memilih paket / "Unduh data penjualan" / "Ada masalah? Laporkan" / "Riwayat pembayaran"; karyawan hanya "Cek lagi" dan "Keluar".
- Aturan: karyawan tanpa jatah melihat "Akun Anda belum bisa masuk ke {toko}".
- Hasil yang benar: owner bisa membayar; setelah aktif, "Cek lagi" membuka Beranda.
- Status QC: Ada temuan (AK-3). (Pembayaran di luar area.)

### 21. Akun tanpa toko / dikeluarkan dari toko saat sedang masuk
- Lokasi: otomatis.
- Siapa: akun yang keanggotaannya dihapus.
- Cara pakai: tidak ada.
- Aturan: permintaan berikutnya dialihkan ke `/onboarding`.
- Hasil yang benar: tidak bisa lagi melihat data toko lama.
- Status QC: OK untuk keamanan. Tampilannya saat layar kasir sedang terbuka perlu cek manual (lihat "Tidak sempat dicek").

## Temuan

<a id="ak-4"></a>

### AK-4 · Tinggi · Terbukti: Pindah toko berlaku untuk semua tab dan perangkat akun itu; "Simpan" di tab lama menimpa data toko lain

> **Sudah diperbaiki 23 Desember 2026.** Berlaku untuk semua halaman toko: tab lama ditolak dan muncul pop-up "Anda sudah pindah toko" (`app/Support/SnapshotGuard.php`).

- Lokasi: resources/views/components/layout/⚡tenant-switcher.blade.php (`switchTo` menulis `users.current_tenant_id`); app/Http/Middleware/ResolveTenant.php; resources/views/components/more/⚡settings.blade.php:79-80
- Skenario: owner membuka "Pengaturan Toko" Toko A di tab 1. Di tab 2 (atau HP lain dengan akun yang sama) pindah ke Toko B. Kembali ke tab 1 yang masih menampilkan data A, ketuk "Simpan" → nama, HP, alamat, pesan struk Toko B tertimpa data Toko A, toast "Pengaturan tersimpan". Seharusnya ditolak atau tetap menyimpan ke A.
- Dampak: data toko lain milik owner yang sama tertimpa diam-diam. Hal yang sama berlaku untuk form polos lain (mis. "Tambah Pengguna" masuk ke toko B). Tidak bocor ke owner lain.
- Arah perbaikan: simpan toko aktif per sesi (bukan di baris user), atau kunci id toko di komponen dan tolak aksi bila beda dengan toko aktif ("Anda sudah pindah toko, muat ulang").
- Bukti: bukti/akun/AkunQcTest.php `test_4_simpan_pengaturan_dari_tab_lama_menimpa_toko_lain` lolos (nama, HP, alamat Toko B menjadi milik Toko A). Uji meniru langkah `ResolveTenant` dengan memasang toko aktif secara manual, karena `Livewire::test` tidak menjalankan middleware; `ResolveTenant` terdaftar sebagai middleware tetap Livewire di app/Providers/AppServiceProvider.php:34-42.
- Cek ulang: terbukti di Chrome dengan dua sesi dan MySQL. Nama, nomor HP, alamat, dan pesan struk "Kedai Kopi Berkah" tertimpa data "Toko Berkah". Tingkatnya saya naikkan dari Sedang.

<a id="ak-1"></a>

### AK-1 · Sedang · Terbukti: Karyawan yang dihapus tidak bisa ditambahkan lagi dengan email yang sama, dan tidak ada cara ganti kata sandi/peran karyawan

> **Sudah diperbaiki 23 Desember 2026.** Karyawan yang pernah dihapus bisa ditambahkan lagi dengan email yang sama, selama akunnya memang dibuat pemilik ini dan tidak terdaftar di toko lain. Di daftar karyawan ada "Ganti kata sandi" dan "Jadikan admin/kasir". Kata sandi akun milik orang lain tetap tidak bisa diganti dari sini. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: resources/views/components/more/⚡users.blade.php:58-61 (tolak email yang sudah ada), :110 (hapus hanya keanggotaan)
- Skenario: owner menambah kasir ana@toko.test. Ana lupa kata sandi (emailnya karangan, jadi "Lupa kata sandi" tidak menolong). Owner menghapus Ana lalu "+ Tambah" lagi dengan email yang sama → ditolak "Email ini sudah dipakai akun lain. Gunakan email lain untuk kasir/admin." karena akun lama masih ada di tabel users. Seharusnya owner bisa memasang kata sandi baru atau menambahkan lagi orangnya.
- Dampak: tiap kasir lupa sandi atau mau diganti perannya (kasir → admin), owner harus mengarang email baru; email lama hangus selamanya. Akun yang dihapus juga masih bisa masuk dan dibawa ke onboarding untuk membuat toko sendiri.
- Arah perbaikan: beri tombol "Ganti kata sandi" dan "Ubah peran" di daftar; saat hapus, hapus juga akun yang tidak punya toko lain, atau izinkan menambah ulang akun yatim.
- Bukti: bukti/akun/AkunQcTest.php `test_1_kasir_dihapus_tidak_bisa_ditambah_lagi_dengan_email_sama` lolos (tambah ulang ditolak di kolom email; akun lama dialihkan ke /onboarding).

<a id="ak-2"></a>

### AK-2 · Sedang · Terbukti: Layar "siap dibuka" menjanjikan "Kasir dari usaha lain bisa langsung ditambahkan", padahal tidak bisa

> **Sudah diperbaiki 23 Desember 2026.** Karyawan dari semua usaha milik pemilik yang sama (bukan hanya cabang) muncul untuk ditambahkan. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: resources/views/components/outlets/⚡business.blade.php:334; app/Services/BranchService.php:137-139
- Skenario: owner Paket Lengkap punya Toko A dengan kasir Budi, lalu membuat usaha baru B lewat "Tambah Usaha Baru". Layar akhir menawarkan "Ajak karyawan — Kasir dari usaha lain bisa langsung ditambahkan". Di "Kasir & Admin" usaha B, kotak "Karyawan di cabang lain" tidak muncul (hanya mencari di pusat+cabang grup yang sama), dan menambah Budi dengan emailnya ditolak "Email ini sudah dipakai akun lain".
- Dampak: janji di layar tidak terpenuhi; Budi harus dibuatkan akun kedua dengan email lain.
- Arah perbaikan: perluas `staffFromOtherBranches()` ke semua usaha milik owner yang sama, atau ubah kalimatnya.
- Bukti: bukti/akun/AkunQcTest.php `test_2_kasir_usaha_lain_tidak_ditawarkan_di_usaha_baru` lolos (kalimat janji tampil; Budi tidak ditawarkan di usaha baru, `addExisting` ditolak, tambah manual ditolak; di cabang Toko A Budi ditawarkan).

<a id="ak-3"></a>

### AK-3 · Sedang · Terbukti: Di halaman paket habis tidak ada cara pindah ke toko lain yang masih aktif

> **Sudah diperbaiki 23 Desember 2026.** Halaman paket habis menampilkan toko lain yang masih aktif dan bisa langsung dibuka. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: resources/views/components/billing/⚡expired.blade.php:56-196 (tidak ada pemilih toko); app/Http/Middleware/EnsureSubscriptionActive.php
- Skenario: owner punya Toko A (aktif) dan Cabang B (langganan sendiri, sudah habis). Terakhir membuka B. Setiap buka aplikasi atau masuk ulang → selalu `/paket-habis` milik B. Di halaman itu tidak ada "Pindah toko". Owner hanya bisa lolos lewat jalan memutar ("Riwayat pembayaran" atau "Ada masalah? Laporkan", yang memakai layout dengan pemilih toko). Kasir/admin yang terdaftar di A dan B hanya melihat "Cek lagi" dan "Keluar", jadi terkunci total kecuali mengetik `/bantuan` sendiri.
- Dampak: toko yang masih dibayar tidak bisa dibuka; terlihat seperti seluruh akun terkunci.
- Arah perbaikan: tampilkan pemilih toko di `/paket-habis` bila akun punya toko lain, atau otomatis pindah ke toko aktif saat masuk.
- Bukti: bukti/akun/AkunQcTest.php `test_3_paket_habis_tanpa_jalan_pindah_toko` lolos (/beranda dan /jual dialihkan ke /paket-habis; halaman tidak memuat nama toko aktif, "Pindah toko", atau tautan /bantuan untuk kasir; owner baru melihat toko aktif di /lainnya/riwayat-bayar).
- Cek ulang: sama dengan PL-12.

<a id="ak-5"></a>

### AK-5 · Sedang · Terbukti: Halaman masuk, daftar, dan lupa sandi masih memuat klaim yang dilarang aturan proyek sendiri

> **Sudah diperbaiki 24 Desember 2026.** Testimoni karangan beserta bintangnya, "Transaksi 3 detik", dan "Backup otomatis harian" dihapus. Klaim lamanya mengisi di langkah daftar ikut dihapus, juga klaim sejenis di landing dan pendaftaran: "kurang dari 5 menit", "Setup 1 menit", dan "Diuji di toko sungguhan". Tes: `tests/Feature/LandingHonestyTest.php`.

- Lokasi: resources/views/components/auth/⚡login.blade.php:223-232 (5 bintang + testimoni "Pak Madun · Surabaya"); resources/views/components/auth/⚡register.blade.php:196 ("Transaksi 3 detik"); resources/views/partials/auth-secure-aside.blade.php:22 ("Backup otomatis harian")
- Skenario: buka `/masuk` di layar lebar → tampil kutipan "Sekarang tinggal buka HP. Anak saya yang jaga sore pun langsung paham." dari "Pak Madun · Surabaya" dengan 5 bintang. docs/SPEC.md (catatan 2026-11-06) menyebut testimoni contoh Pak Madun dan klaim "3 dtk per transaksi" sudah dihapus dan tidak boleh dipasang tanpa data. `LandingHonestyTest` hanya memeriksa "500+" di halaman masuk/daftar. Untuk "Backup otomatis harian": tidak ada perintah, jadwal, atau paket backup di kode (routes/console.php hanya `subscriptions:process` dan `payments:sync`).
- Dampak: testimoni karangan dan janji backup yang tidak didukung kode; bertentangan dengan posisi "angka yang bisa dipercaya".
- Arah perbaikan: hapus testimoni/bintang dan "Transaksi 3 detik"; hapus klaim backup kecuali memang dijalankan di server; tambah pemeriksaan di `LandingHonestyTest`.
- Bukti: baris di atas. Catatan: backup di tingkat server tidak bisa dinilai dari kode.

<a id="ak-6"></a>

### AK-6 · Sedang · Terbukti: Tidak ada cara mengubah email, nama, atau kata sandi akun sendiri

> **Sudah diperbaiki 23 Desember 2026.** Halaman Akun saya (`/akun`) untuk semua peran: nama, nomor HP, email, dan kata sandi. Email dan kata sandi baru meminta kata sandi sekarang, dibatasi 5 percobaan per menit. Ganti kata sandi mengeluarkan perangkat lain. Tes: `tests/Feature/PelangganAkunKategoriTest.php`.

- Lokasi: tidak ada halamannya (dicari di app/, resources/views, routes: hanya daftar, reset lewat email, dan tambah pengguna yang menulis email/kata sandi); panel admin juga hanya bisa menangguhkan.
- Skenario: owner mendaftar dengan email salah ketik (budi@gmial.com). Langsung bisa masuk dan berjualan. Banner terus menampilkan "Konfirmasi email budi@gmial.com …" tanpa cara membetulkannya. Saat lupa kata sandi, tautan reset pergi ke alamat salah; kalau alamat itu milik orang lain, orang itu bisa mereset sandi dan mengambil alih toko. Owner yang ingin ganti kata sandi karena dicurigai bocor harus keluar dulu dan lewat "Lupa kata sandi".
- Dampak: akun bisa hilang permanen atau diambil alih; tidak ada perbaikan selain lewat database.
- Arah perbaikan: halaman "Akun saya" (ubah nama, email dengan konfirmasi ulang, kata sandi dengan sandi lama).
- Bukti: pencarian `current_password|Hash::make|'password' =>` di luar admin hanya menemukan auth/⚡login, ⚡register, ⚡reset-password, more/⚡users.

<a id="ak-7"></a>

### AK-7 · Rendah · Terbukti: Email terdaftar bisa ditebak: form daftar tanpa batas percobaan, dan lupa sandi membedakan saat email gagal terkirim

> **Sudah diperbaiki 25 Desember 2026.** (a) Form daftar hanya menjawab "email sudah dipakai" sepuluh kali per jam per jaringan. Sesudah itu semua percobaan, email terdaftar atau bukan, dijawab "Terlalu banyak percobaan dari jaringan ini." (b) Lupa sandi selalu menjawab kalimat yang sama, juga saat server email bermasalah, dan emailnya dikirim setelah jawaban diberikan (`defer()`), bukan lewat antrean. Yang belum dipastikan: di server yang tidak memakai PHP-FPM, lama menunggunya bisa tetap berbeda. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: resources/views/components/auth/⚡register.blade.php:39-58 (validasi `unique` jalan sebelum pembatas); resources/views/components/auth/⚡forgot-password.blade.php:34-40
- Skenario: (a) di `/daftar`, isi email milik orang lain → pesan email sudah dipakai; karena pembatas 3/jam baru dihitung setelah validasi lolos, ini bisa diulang tanpa batas. (b) di `/lupa-password`, saat server email bermasalah: email terdaftar → "Email gagal dikirim. Coba lagi beberapa saat lagi."; email tak terdaftar → "Jika email terdaftar, tautan reset password akan dikirim." Email dikirim langsung (bukan antrean), jadi lama jawaban juga berbeda.
- Dampak: daftar email pelanggan bisa dikumpulkan; pesan generik di lupa sandi jadi kurang berarti.
- Arah perbaikan: hitung pembatas sebelum validasi di daftar; di lupa sandi selalu tampilkan pesan generik dan kirim email lewat antrean.
- Bukti: bukti/akun/AkunQcTest.php `test_7a_daftar_membocorkan_email_tanpa_batas` (8 kali berturut-turut, pembatas tetap 0) dan `test_7b_lupa_sandi_beda_jawaban_saat_email_gagal` lolos. Beda lama jawaban tidak diukur.

<a id="ak-8"></a>

### AK-8 · Rendah · Terbukti: Isian tanpa batas panjang bisa membuat error 500 di MySQL

> **Sudah diperbaiki 24 Desember 2026.** Nama orang maksimal 100 huruf, nama toko 80, email 255, nomor HP toko 30, alamat 200, dengan pesan di bawah kolomnya. Berlaku di daftar, buat toko, Pengaturan, Kasir & admin, Akun, dan tambah usaha atau cabang. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: ⚡register.blade.php:40-41 (nama, email), onboarding/⚡create-store.blade.php (nama; nomor HP tidak divalidasi sama sekali), more/⚡settings.blade.php:65, more/⚡users.blade.php:34-35
- Skenario: tempel teks lebih dari 255 huruf di "Nama toko" (atau nomor HP panjang di onboarding) → kolom varchar(255) → MySQL mode ketat menolak "Data too long" → halaman error, bukan pesan validasi.
- Dampak: error tak ramah di kasus langka.
- Arah perbaikan: tambah `max:` (nama 80/100, email 255, HP 30) seperti di Tambah Cabang.
- Bukti: jejak kode + migrasi. Tidak bisa diuji: uji memakai SQLite yang menerima teks panjang.
- Cek ulang: terbukti di MySQL untuk nama toko 300 huruf di Pengaturan (500). Isian lain di daftar itu tidak dicoba satu per satu.

<a id="ak-9"></a>

### AK-9 · Rendah · Terbukti: Batas 3 pendaftaran per jam per jaringan terlalu ketat untuk satu Wi-Fi

> **Sudah diperbaiki 25 Desember 2026.** Batasnya sekarang 20 pendaftaran per jam per jaringan. Tes: `tests/Feature/SecurityTest.php`.

- Lokasi: resources/views/components/auth/⚡register.blade.php:52-58
- Skenario: pelatihan UMKM, 10 peserta mendaftar lewat Wi-Fi yang sama → peserta ke-4 dan seterusnya ditolak "Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam 60 menit."
- Dampak: pendaftaran gagal justru saat promosi langsung.
- Arah perbaikan: naikkan batas (mis. 10-20/jam) atau pakai captcha setelah beberapa kali.
- Bukti: jejak kode (pembatas `register|IP`, 3 kali, 3600 detik).

<a id="ak-10"></a>

### AK-10 · Rendah · Terbukti: Kumpulan kata dan label yang tidak seragam

> **Sudah diperbaiki 25 Desember 2026.** Semua butirnya sudah dikerjakan. Pembuatan usaha, Pengaturan, form dan import memakai "Warung"/"Menu" untuk warung, dengan contoh struk warung. Menu di sidebar bernama sama dengan halamannya: "Pengaturan toko/warung", "Metode pembayaran", "Tampilan struk & invoice". Peran ditulis "Pemilik", "Admin Toko", "Kasir" di semua tempat. Judul dan pesan lupa sandi memakai "kata sandi". "Keluar" dari Lainnya ke halaman depan. Tautan QRIS di halaman usaha baru menuju "QRIS & metode pembayaran". "Hapus" logo meminta konfirmasi. Inisial nama memakai huruf utuh. Jatah kasir dan admin terlihat di pilihan peran sebelum form diisi, dan tombol "Tambah" mati kalau jatahnya habis. Tampilan pengalih toko yang tidak dipakai dihapus. "Kasir" di tombol tengah warung sudah dibetulkan di kelompok kelima. Dicek di browser, lebar 360 dan 1366 px. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi & isi:
  - onboarding/⚡create-store.blade.php: untuk warung tetap "Buat Toko" (judul), "Buat Toko Saya", "Buat Toko & Bayar", "Toko dibuat dengan trial dulu."; contoh struk berisi Indomie/Aqua.
  - more/⚡settings.blade.php:14 judul tab "Pengaturan Toko" dan :72 label galat "Nama toko" walau usahanya warung.
  - Menu yang sama bernama "Pengaturan Toko" di Lainnya tapi "Profil toko" di sidebar desktop (app/Support/AppNav.php), jadi pencarian menu "pengaturan" tidak menemukannya.
  - Navigasi bawah warung "Jual", sidebar/mode kasir "Kasir".
  - more/⚡users.blade.php:149 lencana "Owner" dan :107 "Owner tidak bisa dihapus", tempat lain "pemilik"; "Admin" vs "Admin Toko".
  - app/Http/Middleware/AuthenticateSingleSession.php: "…kalau ini perangkat kamu", tempat lain "Anda".
  - Judul tab "Lupa Password" / "Reset Password" dan pesan "tautan reset password", isi halaman "kata sandi".
  - "Keluar" dari Lainnya ke `/masuk`, dari tombol lain ke landing.
  - outlets/⚡business.blade.php:335 "Struk & QRIS — Catatan kaki struk dan gambar QRIS" menuju Pengaturan, padahal QRIS sudah pindah ke "QRIS & metode pembayaran".
  - more/⚡settings.blade.php: "Hapus" logo tanpa konfirmasi.
  - more/⚡users.blade.php:142 dan more/⚡index: inisial nama pakai `substr` (huruf non-Latin jadi rusak), baris 176 sudah benar pakai `mb_substr`.
  - Jatah kasir/admin baru diberitahu setelah form "Tambah Pengguna" diisi lengkap dan dikirim.
  - layout/⚡tenant-switcher: tampilan bawaan `header` ("Ketuk untuk ganti toko") tidak dipakai halaman mana pun.
- Dampak: membingungkan, terutama pemilik warung.
- Arah perbaikan: pakai `BusinessType::term()` dan satu istilah per hal.
- Bukti: baris di atas.

<a id="ak-11"></a>

### AK-11 · Rendah · Terbukti: Dokumen masih menjanjikan contoh menu untuk warung baru

> **Sudah diperbaiki 25 Desember 2026.** `docs/SPEC.md` sekarang menulis keadaan sebenarnya: warung baru mulai dengan menu kosong, contoh menu hanya ada di akun demo.

- Lokasi: docs/SPEC.md baris 31, 171, 360, 462 vs onboarding/⚡create-store.blade.php `submit()`
- Skenario: daftar sebagai warung → menu kosong. SPEC menulis warung baru mendapat contoh menu; test `test_onboarding_fnb_menyimpan_jenis_usaha_tanpa_contoh_menu` justru memastikan kosong.
- Dampak: dokumen dan aplikasi tidak cocok.
- Arah perbaikan: perbarui SPEC.
- Bukti: baris di atas.

<a id="ak-12"></a>

### AK-12 · Rendah · Terbukti: Layanan peta tidak menjawab → pemakai melihat "Server Error"

> **Sudah diperbaiki 25 Desember 2026.** Layanan peta yang lambat atau tidak terjangkau sekarang dijawab dengan pesan yang sama dengan saat ia menjawab galat: "Layanan peta sedang sibuk, coba lagi sebentar." Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: app/Http/Controllers/GeocodeController.php:25 dan :55 (tidak menangkap `ConnectionException`); resources/js/address-map.js:121
- Skenario: di kotak peta ketik "Jalan Mawar", ketuk "Cari" saat Nominatim lambat (lebih dari 8 detik) atau tidak terjangkau → server menjawab 500, di bawah kotak cari muncul tulisan "Server Error". Seharusnya "Layanan peta sedang sibuk, coba lagi sebentar." seperti saat Nominatim menjawab galat.
- Dampak: pesan bahasa Inggris yang tidak menjelaskan apa-apa; alamat tetap bisa diketik manual.
- Arah perbaikan: bungkus panggilan HTTP dengan try/catch dan balas 503 dengan pesan yang sama.
- Bukti: bukti/akun/GeocodeQcTest.php `test_timeout_nominatim_jadi_500` lolos (status 500, pesan "Server Error").

## Belum dicek

- Kiriman email sungguhan (konfirmasi, reset sandi, pengingat paket): isi dan tautan hanya dibaca dari kode.
- Peta, tombol "Lokasi saya", dan izin lokasi di HP sungguhan.
- Langkah terakhir onboarding di browser sungguhan (sudah dicoba belakangan dan berhasil); di kode dan OnboardingTest jalan.
- Tampilan di browser saat karyawan dihapus ketika layar kasirnya sedang terbuka: server mengalihkan permintaan Livewire ke /onboarding, belum dilihat apakah muncul sebagai halaman atau jendela galat, dan apa yang terjadi pada antrean transaksi offline.
- AK-4 di browser dengan dua tab sungguhan (uji meniru langkah middleware).
- AK-8 (teks lebih dari 255 huruf) di MySQL: database lokal tidak disentuh.
- Beda lama jawaban "Lupa kata sandi" antara email terdaftar dan tidak (butuh server email sungguhan).
- Apakah toast "Cabang baru dibuat" dan toast konfirmasi email (untuk akun yang belum punya toko) sempat terlihat.
- Kalimat di /paket-habis untuk karyawan tanpa jatah ("…yang hanya untuk pemilik toko") bila batas paket diubah admin menjadi lebih dari 0: hanya dibaca, tidak diuji.
- Backup harian di tingkat server (klaim di AK-5).

# Paket langganan, pembayaran, dan voucher

[← Ringkasan QC](README.md)

22 fitur · 25 temuan (2 Tinggi, 13 Sedang, 10 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Paket Langganan
- Lokasi: `/lainnya/paket` — menu Lainnya › "Paket Langganan" (keterangan "Paket aktif & ganti paket"); di sidebar pemilik, grup "Pengaturan" › "Paket langganan".
- Siapa: hanya pemilik (owner). Semua paket, Toko maupun Warung. Kasir dan admin ditolak (403).
- Cara pakai:
  1. Buka Lainnya › "Paket Langganan".
  2. Lihat kartu "Paket aktif": nama paket dan lencana "Sisa trial N hari" / "Selamanya" / "Sampai {tanggal}" / "Tanpa batas waktu".
  3. Lihat kotak pemakaian: "Kasir", "Admin", jumlah barang (atau menu), "Riwayat laporan".
  4. Bandingkan kartu Paket Gratis dan paket berbayar (ada tanda "Disarankan" dan "Aktif").
  5. Tekan tombol di kartu paket berbayar: "Berlangganan" (saat trial), "Buka semua fitur" (saat Gratis), "Pilih paket ini", atau "Perpanjang paket" (saat sudah berbayar) → pindah ke halaman "Bayar Paket".
  6. Punya kode? Isi kotak "Punya kode voucher?" lalu tekan "Pakai".
  7. Tautan "Riwayat pembayaran" ada di bagian bawah.
- Aturan: harga yang tampil mengikuti `PlanLimits::pricing()` (harga normal dicoret + "−N%" + "/bulan" kalau promo aktif). Saat perpanjang ada tulisan "Sisa hari tidak hilang, perpanjangan ditambahkan setelah tanggal berakhir." Saat trial, di bawah tombolnya ditulis sampai tanggal berapa paket aktif kalau dibayar hari ini, sudah termasuk sisa trial. Di kartu Paket Gratis ada catatan "Otomatis dipakai setelah trial berakhir — kecuali cabang & usaha tambahan…". Kalau dibuka dari fitur bergembok (`?fitur=…`) muncul banner yang menyorot fitur itu. Di bawah tertulis "Data tidak pernah dihapus saat paket turun…".
- Hasil yang benar: pemilik melihat paket yang benar-benar aktif, sisa harinya, pemakaian terhadap batas, dan harga yang sama dengan yang nanti ditagih.
- Status QC: Ada temuan (PL-6, PL-16, PL-20)

### 2. Bayar Paket (checkout)
- Lokasi: `/billing/checkout?plan=lengkap` — dari tombol paket di "Paket Langganan", dari "Paket Sudah Habis", atau otomatis setelah daftar kalau memilih paket berbayar.
- Siapa: hanya pemilik.
- Cara pakai:
  1. Halaman "Bayar Paket" menampilkan "Paket dipilih", harga, "Total Bayar", dan "Order ID:".
  2. (Opsional) isi "Kode voucher" (contoh di kolom: "Contoh: TSB-HEMAT50") lalu tekan "Pakai". Untuk membatalkan tekan tombol silang (aria-label "Lepas voucher").
  3. Tekan "Lanjut Bayar" → dibawa ke halaman bayar milik gateway (Midtrans Snap / Duitku / QRIS QiosPay).
  4. Setelah bayar, kembali ke halaman "Status Pembayaran".
- Aturan: paket harus paket berbayar yang ada (kalau tidak: 422 "Paket tidak valid."). Tagihan berlaku 24 jam (`Payment::EXPIRES_HOURS`). Urutan gateway yang dipakai: QiosPay > Duitku > Midtrans > demo. Kalau tidak ada gateway yang hidup dan demo mati, muncul "Pembayaran online sedang disiapkan. Hubungi tim Tosellba untuk melanjutkan upgrade paket." Masa aktif = 30 hari per pembayaran; kalau paket berbayar masih berjalan, 30 hari ditambahkan setelah tanggal berakhir; kalau masih trial, dihitung dari saat bayar (sisa hari trial hangus).
- Hasil yang benar: satu tagihan dengan jumlah yang sama persis dengan harga yang tampil; setelah lunas paket aktif 30 hari.
- Status QC: Ada temuan (PL-1, PL-2, PL-3, PL-16, PL-17, PL-18)

### 3. Melanjutkan tagihan yang belum dibayar
- Lokasi: `/billing/checkout?plan=lengkap` (otomatis), atau tombol "Lanjut bayar" di "Riwayat Pembayaran" (`/billing/checkout?plan=…&order=…`).
- Siapa: hanya pemilik.
- Cara pakai:
  1. Buat tagihan, jangan dibayar, tutup halaman.
  2. Buka lagi halaman "Bayar Paket" untuk paket yang sama.
  3. Muncul "Melanjutkan tagihan {tanggal}…" dengan tautan "Cek status pembayaran"; tombol "Lanjut Bayar" membuka halaman bayar yang lama.
- Aturan: hanya tagihan berstatus menunggu, gateway yang sama, dan belum lewat 24 jam yang dilanjutkan. Kalau halaman dibuka dengan `?voucher=KODE`, tagihan lama TIDAK dilanjutkan — dibuat tagihan baru.
- Hasil yang benar: tidak ada tagihan dobel; pemilik selalu punya tombol untuk membayar.
- Status QC: Ada temuan (PL-1, PL-4, PL-15)

### 4. Punya kode voucher? (potongan harga)
- Lokasi: kolom di halaman "Bayar Paket"; kotak "Punya kode voucher?" ("Potongan harga atau gratis langganan dari tim Tosellba.") di "Paket Langganan" dan "Paket Sudah Habis"; atau link langsung `/billing/checkout?plan=lengkap&voucher=KODE` (dibuat admin lewat "Salin link").
- Siapa: hanya pemilik.
- Cara pakai:
  1. Ketik kode di "Kode voucher" → "Pakai" (tombol berubah "Cek…" saat memeriksa).
  2. Kalau sah, "Total Bayar" turun sesuai potongan; lanjut "Lanjut Bayar".
- Aturan (`VoucherService::problem`), dengan pesan penolakannya:
  - kode tidak ada → "Kode voucher tidak ditemukan. Periksa lagi penulisannya."
  - nonaktif / sudah lewat "Berakhir" → "Voucher ini sudah tidak berlaku."
  - belum mulai → "Voucher ini baru bisa dipakai mulai {tanggal}."
  - bukan untuk paket ini → "Voucher ini tidak berlaku untuk paket yang dipilih."
  - toko disuspend → "Usaha ini sedang disuspend, voucher belum bisa dipakai."
  - khusus email lain → "Voucher ini khusus untuk akun lain."
  - kuota habis → "Kuota voucher ini sudah habis."
  - pemilik ini sudah pernah memakainya (di toko mana pun miliknya) → "Voucher ini sudah pernah dipakai di akun Anda."
  - khusus pelanggan baru padahal sudah pernah bayar → "Voucher ini khusus untuk yang belum pernah berlangganan."
  - Potongan % maksimal 100; potongan Rp tidak bisa melebihi harga (total tidak pernah minus).
- Hasil yang benar: satu pemilik memakai satu voucher satu kali; kuota tidak pernah terlampaui.
- Status QC: Ada temuan (PL-4, PL-5, PL-19)

### 5. Voucher gratis hari ("Aktifkan Paket … Hari")
- Lokasi: halaman "Bayar Paket" setelah memasukkan voucher jenis "Gratis hari" (atau voucher yang potongannya menutup seluruh harga).
- Siapa: hanya pemilik.
- Cara pakai:
  1. Masukkan kode voucher → "Pakai".
  2. Muncul tombol "Aktifkan Paket {nama} {N} Hari" dengan tulisan "Tanpa pembayaran. Masa aktif ditambahkan ke paket Anda sekarang."
  3. Tekan tombol itu → paket langsung aktif, tanpa gateway; kembali ke "Paket Langganan" dengan pesan "Voucher dipakai · Paket … aktif sampai …".
- Aturan: baris voucher dikunci dan dicek ulang saat aktivasi (kuota aman untuk jalur gratis ini); tercatat di Riwayat Pembayaran dengan jumlah Rp 0; tetap bisa dipakai walau belum ada gateway yang hidup.
- Hasil yang benar: masa aktif bertambah N hari, satu kali saja per pemilik.
- Status QC: OK

### 6. Mode demo ("Tandai Sudah Bayar")
- Lokasi: halaman "Bayar Paket", hanya kalau tidak ada gateway yang hidup dan `PAYMENT_DEMO_ENABLED` menyala.
- Siapa: hanya pemilik; dimaksudkan untuk lokal/staging.
- Cara pakai:
  1. Buka "Bayar Paket"; muncul tulisan "Mode demo: pembayaran disimulasikan…".
  2. Tekan "Tandai Sudah Bayar" → paket aktif tanpa uang, pindah ke beranda.
- Aturan: bawaan `config/services.php:26` — demo hidup kalau `APP_ENV` bukan `production`, kecuali `PAYMENT_DEMO_ENABLED` diisi sendiri. Tombol hanya bekerja untuk tagihan ber-gateway `demo` milik toko sendiri.
- Hasil yang benar: di produksi tombol ini tidak pernah ada.
- Status QC: Ada temuan (PL-14) — Perlu cek manual `.env` produksi

### 7. Status Pembayaran
- Lokasi: `/billing/selesai?order_id=…` (Duitku: `?merchantOrderId=…`) — tujuan setelah kembali dari gateway; tautan "Cek status pembayaran" di halaman bayar.
- Siapa: hanya pemilik (hanya tagihan tokonya sendiri).
- Cara pakai:
  1. Setelah bayar, halaman menampilkan salah satu: "Pembayaran berhasil" + "Paket aktif sampai …" + "Ke beranda"; "Menunggu pembayaran"; "Pembayaran gagal / kedaluwarsa" + "Coba lagi"; atau "Order ini sudah diganti".
  2. Saat menunggu: halaman mengecek sendiri tiap 5 detik; tombol "Saya sudah bayar, cek sekarang" (maksimal 1 kali per menit, kalau terlalu cepat: "Tunggu N detik sebelum mengecek lagi.") dan "Buka halaman bayar".
  3. Setelah 15 menit menunggu muncul kotak "Sudah bayar tapi belum aktif?" dengan "Chat tim Tosellba di WhatsApp" dan "Laporkan di aplikasi".
- Aturan: status diambil ulang dari gateway (Midtrans/QiosPay tiap render, Duitku sekali saat halaman dibuka).
- Hasil yang benar: status berubah jadi berhasil tanpa harus menunggu webhook; halaman tidak pernah error.
- Status QC: Ada temuan (PL-9)

### 8. Riwayat Pembayaran
- Lokasi: `/lainnya/riwayat-bayar` — Lainnya › "Riwayat Pembayaran" ("Daftar pembayaran toko"); sidebar pemilik "Pengaturan" › "Riwayat pembayaran"; tautan di "Paket Langganan" dan "Paket Sudah Habis".
- Siapa: hanya pemilik.
- Cara pakai:
  1. Buka halaman; tampil 50 pembayaran terakhir dengan status "Lunas" / "Menunggu bayar" / "Kedaluwarsa" / "Diganti" / "Gagal" / "Dikembalikan".
  2. Tagihan yang masih menunggu punya tombol "Lanjut bayar" dan tulisan "Bayar sebelum … · sisa …".
- Aturan: hanya pembayaran toko yang sedang dibuka (per outlet). "Diganti" = "Diganti tagihan baru (mis. voucher dipasang atau paket diganti)."
- Hasil yang benar: status di daftar sama dengan keadaan sebenarnya.
- Status QC: Ada temuan (PL-17, PL-21)

### 9. Paket Sudah Habis
- Lokasi: `/paket-habis` — otomatis saat paket/trial habis (toko yang bukan usaha pertama), toko disuspend, atau akun tidak punya kursi di paket sekarang.
- Siapa: semua peran (isi berbeda per peran).
- Cara pakai (pemilik):
  1. Halaman "Paket Sudah Habis" menampilkan kartu paket → tekan untuk ke "Bayar Paket".
  2. Kotak "Punya kode voucher?" → "Pakai".
  3. "Unduh data penjualan" ("Excel 12 bulan terakhir…").
  4. Tautan "Ada masalah? Laporkan" dan "Riwayat pembayaran"; tombol "Keluar".
- Varian lain:
  - Toko disuspend: "Toko disuspend" / "{nama} sedang disuspend".
  - Akun tanpa kursi (kasir/admin di Paket Gratis): "Akun Anda belum bisa masuk ke {nama}" + "…memakai Paket {paket} yang hanya untuk pemilik toko. Minta pemilik naik ke Paket Lengkap…" + tombol "Cek lagi".
  - Bukan pemilik: "Hanya pemilik toko yang bisa membayar".
- Aturan: tertulis "Paket aktif 30 hari sejak pembayaran terkonfirmasi."
- Hasil yang benar: orang yang terkunci tahu alasannya dan punya jalan keluar (bayar, unduh data, pindah outlet, atau keluar).
- Status QC: Ada temuan (PL-2, PL-12, PL-22)

### 10. Unduh data penjualan saat terkunci
- Lokasi: `/paket-habis/unduh` — tombol "Unduh data penjualan" di "Paket Sudah Habis".
- Siapa: hanya pemilik (kasir/admin 403 — dicek di `test_C2_…`).
- Cara pakai: 1. Tekan "Unduh data penjualan". 2. File Excel 12 bulan terakhir terunduh.
- Aturan: tetap bisa walau paket habis.
- Hasil yang benar: data tidak tersandera saat paket habis.
- Status QC: OK untuk hak aksesnya (isi file Excel tidak dicek di area ini)

### 11. Trial habis / langganan habis → turun ke Paket Gratis atau terkunci
- Lokasi: otomatis (tanpa menu) — dijalankan saat halaman dibuka (`EnsureSubscriptionActive`) dan oleh cron harian `subscriptions:process` jam 06:00 WIB.
- Siapa: semua toko.
- Cara pakai: tidak ada langkah; terjadi saat `trial_ends_at` atau `subscription_ends_at` lewat.
- Aturan (`Tenant::lapse()`): usaha PERTAMA milik pemilik turun ke Paket Gratis (selamanya); cabang dan usaha tambahan jadi `expired` dan dikunci ke "Paket Sudah Habis". Toko yang disuspend tidak ikut turun. Data tidak dihapus. Email "pindah ke Paket Gratis" / "paket habis" dikirim ke pemilik.
- Hasil yang benar: usaha pertama tetap bisa jualan di Paket Gratis; cabang terkunci sampai dibayar; pemilik dapat email.
- Status QC: Ada temuan (PL-7)

### 12. Batas paket (kursi kasir/admin, jumlah barang, riwayat laporan)
- Lokasi: terasa di Lainnya › pengguna (tambah kasir/admin), tambah barang/menu (form, impor, tambah cepat di kasir), dan halaman laporan.
- Siapa: toko di Paket Gratis (trial: 2 kasir + 1 admin, barang tanpa batas; Lengkap: tanpa batas).
- Cara pakai: tidak ada langkah khusus; saat batas tercapai aksi ditolak dengan pesan, mis. "Batas barang paket Gratis adalah 150. Naikkan paket untuk menambah lagi." atau "Paket Gratis hanya untuk pemilik. Naikkan ke Paket Lengkap untuk menambah kasir."
- Aturan (`config/plans.php`, bisa diubah admin): Gratis = 0 kasir, 0 admin, 150 barang, riwayat 30 hari; fitur yang tetap hidup di Gratis: diskon & cetak struk. Barang di atas 150 yang sudah ada tidak dihapus, hanya tidak bisa menambah. Kasir/admin yang sudah ada tidak dihapus tetapi tidak bisa masuk ("Akun Anda belum bisa masuk…"); kalau kursi terbatas, yang bergabung paling akhir yang tidak kebagian.
- Hasil yang benar: tidak ada data yang hilang saat turun paket; semua jalur tambah barang menghormati batas.
- Status QC: OK untuk batasnya (form, impor, tambah cepat kasir, salin ke cabang sudah ditelusuri); Ada temuan (PL-20, PL-22) untuk tampilan & kata-katanya

### 13. Fitur bergembok
- Lokasi: setiap halaman fitur berbayar (middleware `EnsurePlanFeature`).
- Siapa: toko yang paketnya tidak punya fitur itu.
- Cara pakai: 1. Pemilik membuka halaman fitur berbayar. 2. Otomatis dialihkan ke "Paket Langganan" dengan banner fitur tersebut (`/lainnya/paket?fitur=…`).
- Aturan: kasir/admin (atau permintaan Livewire) mendapat 403, bukan dialihkan.
- Hasil yang benar: pemilik langsung tahu fitur itu butuh paket apa.
- Status QC: OK

### 14. Harga perkenalan (promo)
- Lokasi: tampil di "Paket Langganan", "Paket Sudah Habis", "Bayar Paket", dan halaman depan.
- Siapa: semua pemilik.
- Cara pakai: tidak ada langkah; harga promo otomatis dipakai sampai akhir hari tanggal "Promo sampai".
- Aturan: bawaan Rp 50.000 normal, Rp 35.000 "Harga perkenalan" sampai 2027-02-28 (`PLAN_PROMO_UNTIL`). Pelanggan yang pernah membayar dengan harga promo dijanjikan tetap membayar harga itu saat perpanjang ("Harga perkenalan Anda tetap berlaku"; halaman depan: "… dan tetap berlaku saat perpanjang.").
- Hasil yang benar: jumlah yang ditagih = harga yang tampil; pelanggan lama tetap di harga promo.
- Status QC: Ada temuan (PL-6)

### 15. Pembayaran lewat Midtrans
- Lokasi: webhook `POST /billing/midtrans/notification`; halaman bayar Snap milik Midtrans.
- Siapa: sistem (dipanggil server Midtrans).
- Cara pakai: 1. Pemilik tekan "Lanjut Bayar" → halaman Snap. 2. Bayar. 3. Midtrans memanggil webhook → paket aktif.
- Aturan: tanda tangan sha512(order_id + status_code + gross_amount + server key), dibandingkan dengan `hash_equals`; jumlah harus sama dengan tagihan; webhook dobel tidak menambah masa aktif dua kali (baris dikunci); "expire" setelah lunas tidak membatalkan; kartu kredit berstatus "challenge" belum dianggap lunas.
- Hasil yang benar: hanya notifikasi asli yang mengaktifkan paket, sekali saja.
- Status QC: Ada temuan (PL-1, PL-8, PL-9, PL-10, PL-25) + Perlu cek manual di perangkat (pembayaran sandbox asli)

### 16. Pembayaran lewat Duitku
- Lokasi: callback `POST /billing/duitku/callback`; halaman bayar Duitku.
- Siapa: sistem (dipanggil server Duitku).
- Cara pakai: sama seperti Midtrans.
- Aturan: tanda tangan dicek, `merchantCode` dan jumlah harus sama, `resultCode` 00 = lunas; selain itu status ditanyakan ulang ke Duitku.
- Hasil yang benar: hanya callback asli yang mengaktifkan paket.
- Status QC: Ada temuan (PL-1, PL-3, PL-8, PL-9, PL-10) + Perlu cek manual di perangkat (sandbox Duitku — wajib sebelum Duitku dinyalakan)

### 17. Pembayaran lewat QiosPay (QRIS)
- Lokasi: callback `POST /billing/qiospay/callback`; halaman QRIS QiosPay.
- Siapa: sistem.
- Cara pakai: sama seperti Midtrans.
- Aturan: header tanda tangan `t=…,v1=…` (HMAC-SHA256), umur maksimal 600 detik, ditolak kalau secret kosong, event mode test hanya diterima dengan secret `whsec_test_…`.
- Hasil yang benar: hanya callback asli dan baru yang mengaktifkan paket.
- Status QC: Ada temuan (PL-15, PL-21) + Perlu cek manual di perangkat

### 18. Pengingat & proses langganan harian (`subscriptions:process`)
- Lokasi: perintah terjadwal, tiap hari 06:00 WIB (`routes/console.php:12`).
- Siapa: sistem; email ke pemilik.
- Cara pakai: otomatis. Email: trial tinggal 3 dan 1 hari; paket berbayar tinggal 7, 3, 1 hari; paket habis / pindah ke Gratis. Bisa dijalankan tanpa email dengan `--no-mail`.
- Aturan: pengingat hanya dikirim tepat di hari H-7/H-3/H-1 (tidak ada susulan kalau cron terlewat, tidak ada catatan "sudah dikirim").
- Hasil yang benar: tiap pemilik dapat tiap pengingat tepat satu kali.
- Status QC: Ada temuan (PL-7, PL-13, PL-23)

### 19. Sinkron pembayaran tertunda (`payments:sync`)
- Lokasi: perintah terjadwal, tiap 10 menit (`routes/console.php:15`).
- Siapa: sistem.
- Cara pakai: otomatis; menanyakan status tagihan "menunggu" ke gateway supaya paket aktif walau webhook tidak sampai, dan menutup tagihan yang sudah lewat 24 jam.
- Aturan: hanya gateway yang sedang hidup yang dicek; Duitku hanya ditanya setelah tagihan lewat batas waktu (Duitku melarang tanya berulang).
- Hasil yang benar: tidak ada pembayaran lunas yang tertinggal tidak aktif.
- Status QC: Ada temuan (PL-1, PL-10)

### 20. Tagihan per outlet (cabang & usaha tambahan)
- Lokasi: tambah cabang / usaha baru (halaman outlet); tiap outlet punya "Paket Langganan" dan "Riwayat Pembayaran" sendiri.
- Siapa: pemilik dengan paket yang punya fitur multi-outlet.
- Cara pakai: 1. Tambah cabang (tertulis "Ikut masa aktif pusat sampai tanggalnya, lalu Rp X/bulan per cabang."). 2. Setelah tanggal itu, pindah ke cabang tersebut lalu bayar dari "Paket Langganan"-nya.
- Aturan: 1 outlet = 1 langganan; cabang baru menyalin paket + tanggal berakhir pusat; cabang yang habis tidak turun ke Gratis, tetapi terkunci.
- Hasil yang benar: tiap outlet membayar sendiri setelah masa ikut-pusat habis.
- Status QC: Ada temuan (PL-11, PL-12)

### 21. [Super-admin] Paket & Akses
- Lokasi: `/admin/paket` — panel admin › "Paket & Akses".
- Siapa: super-admin.
- Cara pakai:
  1. Tekan "Ubah paket".
  2. Ubah "Lama trial toko baru" (1–90 hari), "Nama paket", "Deskripsi singkat", "Harga normal" (Rp 1.000–10.000.000), "Harga promo" (kosong = tanpa promo; harus lebih murah dari harga normal), "Promo sampai" (wajib kalau harga promo diisi), "Label promo", batas tiap paket (angka atau centang "Tanpa batas"), dan centang fitur per paket.
  3. "Simpan perubahan" atau "Batal". "Kembalikan bawaan" (dengan konfirmasi) menghapus semua perubahan.
  4. Nilai yang berbeda dari bawaan diberi keterangan "bawaan …". Yang lain mengikuti `config/plans.php`.
  5. Daftar "Toko melebihi batas paket" menunjukkan toko yang pemakaiannya di atas batas.
- Aturan: perubahan langsung berlaku untuk semua toko (cache pengaturan dibersihkan saat simpan); pesan setelah simpan "Paket disimpan. Langsung berlaku untuk semua toko." atau "… N toko melebihi batas baru — lihat daftarnya." Batas kosong tanpa centang ditolak: 'Isi angka batas atau centang "Tanpa batas".'
- Hasil yang benar: harga & batas baru langsung dipakai di semua halaman; janji harga pelanggan lama tidak rusak.
- Status QC: Ada temuan (PL-6, PL-24)

### 22. [Super-admin] Voucher
- Lokasi: `/admin/voucher` — panel admin › "Voucher".
- Siapa: super-admin.
- Cara pakai:
  1. Tekan "Voucher baru".
  2. Isi "Kode" (atau "Acak"; 4–20 karakter huruf/angka/tanda hubung), "Jenis" (Potongan % 1–100 / Potongan Rp 1.000–10.000.000 / Gratis hari 1–366), "Kuota pemakaian", "Paket" (hanya muncul kalau paket berbayar lebih dari satu), "Khusus email pemilik", "Mulai", "Berakhir", "Catatan internal", centang "Hanya untuk pemilik yang belum pernah berlangganan" dan "Aktif".
  3. Lihat "Pratinjau", lalu "Buat voucher" / "Simpan".
  4. Di daftar: saring "Semua" / "Berjalan" / "Selesai", cari, "Salin link", "Salin pesan", lihat "Dipakai oleh", "Hapus" (dengan konfirmasi).
- Aturan: kode unik ("Kode ini sudah dipakai voucher lain."); voucher yang sudah dipakai tidak bisa diubah kode & jenisnya, kuotanya tidak boleh di bawah jumlah pemakaian, dan tidak bisa dihapus. "Mulai" berlaku dari awal hari, "Berakhir" sampai akhir hari.
- Hasil yang benar: voucher hanya terpakai sebanyak kuotanya.
- Status QC: Ada temuan (PL-4, PL-5)

## Temuan

<a id="pl-1"></a>

### PL-1 · Tinggi · Terbukti: Gateway timeout saat membuat tagihan membuat pemilik tidak bisa bayar sampai 24 jam

> **Sudah diperbaiki 23 Desember 2026.** Tagihan ditandai gagal kalau gateway tidak menjawab, dan yang tidak punya halaman bayar tidak dipakai lagi.

- Lokasi: `app/Services/PaymentService.php:154-185` (Midtrans), `:191-228` (Duitku), `:446-460` (`resumable`); `resources/views/components/billing/⚡checkout.blade.php:58-63`
- Skenario: Midtrans (atau Duitku) hidup. Pemilik membuka "Bayar Paket" tepat saat koneksi ke gateway putus/timeout. Baris pembayaran sudah dibuat berstatus menunggu, lalu panggilan ke gateway melempar error koneksi yang tidak ditangkap → halaman error 500, baris tetap "menunggu" tanpa link bayar. Saat pemilik membuka lagi "Bayar Paket", sistem "melanjutkan" baris rusak itu: muncul "Melanjutkan tagihan…" dan "Pembayaran online sedang disiapkan…", TANPA tombol "Lanjut Bayar", dan tidak membuat tagihan baru. `payments:sync` juga tidak menutupnya sebelum 24 jam. Seharusnya: tagihan yang gagal dibuat langsung ditandai gagal dan percobaan berikutnya membuat tagihan baru.
- Dampak: pelanggan yang mau bayar tidak bisa bayar selama 24 jam (kecuali kebetulan memasukkan kode voucher, yang memaksa tagihan baru). Jalur QiosPay sudah benar (error ditangkap).
- Arah perbaikan: tangkap `ConnectionException` di `createSnapTransaction`/`createDuitkuInvoice` lalu tandai gagal; `resumable()` hanya boleh mengembalikan tagihan yang punya `redirect_url`.
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B1_timeout_midtrans_membuat_checkout_macet_24_jam`, `test_B1b_timeout_duitku_membuat_checkout_macet` (lulus).

<a id="pl-2"></a>

### PL-2 · Tinggi · Terbukti: Toko yang disuspend admin aktif lagi sendiri begitu membayar

> **Sudah diperbaiki 23 Desember 2026.** Toko yang disuspend tidak bisa membuat tagihan. Pembayaran yang telanjur masuk menambah masa aktif tanpa mencabut suspend, dan "Cabut suspend" tidak memotong sisa masa aktif yang lebih dari 30 hari.

- Lokasi: `app/Services/PaymentService.php:551` (`markPaid` selalu menulis `subscription_status = 'active'`); `resources/views/components/billing/⚡checkout.blade.php:38-77` (tidak ada cek suspend; hanya jalur voucher yang mengecek)
- Skenario: admin men-suspend sebuah toko. Pemilik toko itu mengetik `/billing/checkout?plan=lengkap` (halaman tetap terbuka), lalu membayar — atau menekan "Tandai Sudah Bayar" di mode demo, atau webhook lunas datang untuk tagihan yang dibuat sebelum suspend. Status toko berubah jadi `active` dan `/beranda` terbuka lagi. Seharusnya: toko yang disuspend tidak bisa membuat tagihan, dan pembayaran yang masuk tidak menghapus suspend.
- Dampak: suspend (alat admin untuk menghentikan toko bermasalah) bisa dibatalkan sendiri oleh pemilik dengan membayar satu bulan.
- Arah perbaikan: tolak checkout saat toko disuspend; di `markPaid` jangan timpa status `suspended` (cukup tambah masa aktif).
- Bukti: `bukti/langganan/QcLanggananATest.php` — `test_A1_toko_disuspend_aktif_lagi_setelah_bayar`, `test_A1b_webhook_lunas_mengangkat_suspend` (lulus).

<a id="pl-3"></a>

### PL-3 · Sedang · Dugaan: Rumus tanda tangan Duitku di aplikasi berbeda dari pustaka resmi Duitku — kemungkinan besar semua pembayaran Duitku gagal

- Lokasi: `app/Services/PaymentService.php:198` (buat tagihan), `:353` (callback), `:389` (cek status)
- Skenario: `DUITKU_ENABLED=true` dengan kunci yang benar. Aplikasi menghitung ketiga tanda tangan dengan HMAC-SHA256 (`hash_hmac('sha256', data, apiKey)`). Pustaka PHP resmi Duitku (`duitkupg/duitku-php`, file `Duitku/Pop.php`) memakai rumus lain: buat tagihan = `hash('sha256', merchantCode + timestamp + apiKey)`; callback = `md5(merchantCode + amount + merchantOrderId + apiKey)`; cek status = `md5(merchantCode + merchantOrderId + apiKey)`. Kalau server Duitku memakai rumus pustakanya sendiri: (1) setiap "Lanjut Bayar" ditolak Duitku → halaman error 502; (2) kalaupun tagihan terbuat, callback lunas dari Duitku ditolak aplikasi (403) sehingga paket tidak pernah aktif; (3) cek status juga ditolak. Seharusnya: rumus sama dengan dokumentasi Duitku.
- Dampak: Duitku tidak bisa dipakai sama sekali; pelanggan yang sempat membayar tidak diaktifkan. Saat ini `DUITKU_ENABLED=false` di lokal, jadi baru terasa saat Duitku dinyalakan.
- Arah perbaikan: samakan tiga rumus dengan dokumentasi/pustaka resmi Duitku, lalu uji satu pembayaran di sandbox Duitku sebelum dinyalakan di produksi. Test bawaan proyek memakai rumus yang sama dengan kodenya, jadi tidak akan menangkap ini.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C4_rumus_tanda_tangan_duitku_berbeda_dari_pustaka_resmi` (lulus: header yang dikirim bukan sha256 polos, callback bertanda tangan md5 ala pustaka resmi dijawab 403 dan paket tetap trial). Yang TIDAK bisa saya pastikan: perilaku server Duitku yang asli (tidak boleh memanggil gateway asli; halaman dokumentasi docs.duitku.com menolak dibuka otomatis). Sumber rumus pembanding: kode pustaka resmi di GitHub `duitkupg/duitku-php`.
- Cek ulang: sumbernya bertentangan. Pustaka resmi Duitku memakai SHA-256/MD5, tetapi komentar di kode dan sebuah pustaka komunitas (`rachmanzz/php-duitku-client`) menyebut HMAC-SHA256. Dokumentasi Duitku tidak bisa saya buka. Jadi ini bukan bug pasti, tetapi wajib dites di sandbox sebelum Duitku dinyalakan. Tingkatnya saya turunkan dari Tinggi.

<a id="pl-4"></a>

### PL-4 · Sedang · Terbukti: Voucher sekali-pakai bisa dipakai berkali-kali lewat beberapa tagihan yang belum dibayar

> **Sudah diperbaiki 23 Desember 2026.** Membuka lagi link voucher memakai tagihan yang sama. Tagihan lain toko itu dibatalkan, dan tagihan yang belum dibayar ikut dihitung dalam "sekali per akun". Sisa yang tidak bisa ditutup dari aplikasi: halaman bayar lama di gateway tetap terbuka sampai batas waktunya, dan kalau tetap dibayar, paketnya tetap diaktifkan.

- Lokasi: `resources/views/components/billing/⚡checkout.blade.php:58` dan `:67-76`; `app/Services/VoucherService.php:58-62` (hanya menghitung pembayaran yang sudah lunas)
- Skenario: voucher potongan 50%. Pemilik membuka `/billing/checkout?plan=lengkap&voucher=KODE` dua kali (atau memakai kotak "Punya kode voucher?" dua kali). Tiap kali dibuat tagihan baru berdiskon dan tagihan lama tidak dibatalkan. Ia membayar keduanya → dua pembayaran berdiskon dengan voucher yang sama (60 hari dengan harga separuh). Seharusnya: tagihan lama dibatalkan/dilanjutkan, dan saat lunas voucher dicek ulang. Hal yang sama berlaku untuk syarat "Hanya untuk pemilik yang belum pernah berlangganan": tagihan berdiskon yang dibuat sebelum pembayaran pertama tetap bisa dibayar sesudahnya.
- Dampak: potongan diberikan lebih banyak daripada yang diizinkan (uang masuk berkurang).
- Arah perbaikan: saat membuat tagihan bervoucher, batalkan tagihan menunggu lain milik toko itu; hitung juga tagihan menunggu dalam cek "sudah pernah pakai".
- Bukti: `bukti/langganan/QcLanggananATest.php` — `test_A2_voucher_sekali_pakai_terpakai_dua_kali_lewat_dua_tagihan_pending` (lulus).

<a id="pl-5"></a>

### PL-5 · Sedang · Terbukti: "Kuota pemakaian" voucher potongan tidak benar-benar membatasi

> **Sudah diperbaiki 23 Desember 2026.** Tagihan yang belum dibayar memesan jatah kuota selama 24 jam, termasuk kalau vouchernya dilepas lagi. Pemilik berikutnya melihat harga biasa beserta alasannya. Diuji di MySQL dengan 8 pemilik bersamaan: kuota 3 menghasilkan tepat 3 tagihan.

- Lokasi: `app/Services/VoucherService.php:54`; `app/Models/Voucher.php` (`redemptions()` = hanya pembayaran lunas)
- Skenario: voucher potongan dengan "Kuota pemakaian" 1. Pemilik A dan pemilik B sama-sama memasukkan kode sebelum ada yang membayar; keduanya mendapat tagihan Rp 17.500. Keduanya membayar → terpakai 2 dari kuota 1. Seharusnya: yang kedua ditolak, atau saat lunas kuota dicek ulang.
- Dampak: voucher promosi "untuk 10 orang pertama" bisa terpakai oleh berapa pun orang yang sempat membuka checkout.
- Arah perbaikan: hitung tagihan menunggu yang belum kedaluwarsa sebagai pemakaian (reservasi), dengan kunci baris voucher seperti di jalur gratis.
- Bukti: `bukti/langganan/QcLanggananATest.php` — `test_A3_kuota_voucher_jebol_oleh_tagihan_pending` (lulus).

<a id="pl-6"></a>

### PL-6 · Sedang · Terbukti: Janji "harga perkenalan tetap berlaku saat perpanjang" putus kalau admin mengosongkan atau mengubah harga promo

> **Sudah diperbaiki 23 Desember 2026.** Setiap tagihan mencatat harga normal saat dibuat. Toko yang pernah membayar di bawah harga normal tetap memakai harga itu, juga setelah promo dihapus, diganti, atau harga normal naik. Promo baru yang lebih murah tetap dipakai. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `app/Support/PlanLimits.php:83-101`; `resources/views/components/admin/⚡plans.blade.php:127-138`; janji di `resources/views/welcome.blade.php:1721`
- Skenario: pelanggan sudah membayar Rp 35.000 (harga perkenalan). Promo selesai; admin membuka "Paket & Akses", mengosongkan "Harga promo" (keterangan kolomnya "kosong = tanpa promo") atau menggantinya dengan promo baru Rp 30.000, lalu "Simpan perubahan". Saat pelanggan lama memperpanjang, harganya jadi Rp 50.000. Seharusnya: tetap Rp 35.000, sesuai tulisan "Harga perkenalan Anda tetap berlaku".
- Dampak: pelanggan lama ditagih lebih mahal daripada yang dijanjikan di halaman depan. (Selama admin tidak menyentuh kolom promo, kuncinya bekerja benar.)
- Arah perbaikan: simpan harga terkunci per toko (mis. dari pembayaran lunas terakhir) alih-alih mencocokkannya dengan promo yang sedang tersimpan.
- Bukti: `bukti/langganan/QcLanggananATest.php` — `test_A4_harga_terkunci_hilang_saat_admin_mematikan_atau_mengubah_promo` (lulus).

<a id="pl-7"></a>

### PL-7 · Sedang · Terbukti: Email "paket habis" / "pindah ke Paket Gratis" tidak terkirim kalau ada yang membuka aplikasi sebelum cron jam 06:00

> **Sudah diperbaiki 23 Desember 2026.** Toko yang paketnya turun diberi penanda, siapa pun yang lebih dulu memicunya, dan proses harian mengirim emailnya satu kali. Email batal kalau toko sudah membayar lagi. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `app/Http/Middleware/EnsureSubscriptionActive.php:22`; `app/Console/Commands/ProcessSubscriptions.php:39-46`
- Skenario: trial habis jam 20:00. Jam 21:00 kasir/pemilik membuka halaman apa saja → middleware menurunkan paket diam-diam (tanpa email). Jam 06:00 cron tidak lagi menemukan toko itu sebagai "baru habis" → tidak ada email. Seharusnya: email tetap terkirim satu kali.
- Dampak: justru toko yang aktif dipakai tidak pernah diberi tahu lewat email bahwa paketnya turun/habis.
- Arah perbaikan: kirim notifikasi dari satu tempat (mis. di `Tenant::lapse()` atau lewat penanda "belum diberi tahu" yang dibaca cron).
- Bukti: `bukti/langganan/QcLanggananATest.php` — `test_A5_email_paket_habis_tidak_terkirim_kalau_middleware_lebih_dulu` (lulus).

<a id="pl-8"></a>

### PL-8 · Sedang · Terbukti: Webhook Midtrans dan Duitku bisa dipalsukan kalau gateway dinyalakan tetapi kuncinya kosong

> **Sudah diperbaiki 23 Desember 2026.** Webhook Midtrans dan Duitku ditolak (404) kalau kuncinya kosong.

- Lokasi: `app/Services/PaymentService.php:426` (Midtrans), `:353` (Duitku) — bandingkan dengan `:278` (QiosPay sudah menolak secret kosong)
- Skenario: `MIDTRANS_ENABLED=true` tetapi server key belum terisi (lupa, atau salah nama variabel). Pemilik mana pun membuka checkout (gagal 502, tetapi Order ID tercatat di "Riwayat Pembayaran"), lalu mengirim sendiri POST ke `/billing/midtrans/notification` dengan tanda tangan sha512(order + "200" + jumlah + "") → pembayaran yang statusnya "Gagal" itu dianggap lunas, Paket Lengkap aktif. Sama untuk Duitku dengan api key kosong. Seharusnya: webhook ditolak kalau kunci kosong.
- Dampak: Paket Lengkap gratis untuk siapa saja selama salah konfigurasi itu ada.
- Arah perbaikan: di awal `handleNotification`/`handleDuitkuCallback`, tolak kalau kunci kosong.
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B2_webhook_midtrans_bisa_dipalsukan_kalau_server_key_kosong`, `test_B2b_callback_duitku_bisa_dipalsukan_kalau_api_key_kosong` (lulus).

<a id="pl-9"></a>

### PL-9 · Sedang · Terbukti: Halaman "Status Pembayaran" error 500 saat API status gateway timeout

> **Sudah diperbaiki 23 Desember 2026.** Halaman tetap menampilkan "Menunggu pembayaran". `payments:sync` juga tidak menutup tagihan selama gateway tidak menjawab, paling lama 48 jam setelah kedaluwarsa.

- Lokasi: `app/Services/PaymentService.php:487-489` (`syncStatus`, Midtrans), `:386` (`syncDuitku`); `resources/views/components/billing/⚡finish.blade.php:34` dan `:63`
- Skenario: pemilik baru saja membayar dan kembali ke `/billing/selesai?order_id=…`; saat itu API status Midtrans/Duitku tidak menjawab. Halaman menampilkan error 500 (dan karena mengecek tiap 5 detik, bisa berulang). Seharusnya: tetap tampil "Menunggu pembayaran".
- Dampak: pelanggan yang baru membayar melihat halaman error dan mengira uangnya hilang.
- Arah perbaikan: bungkus panggilan status dengan try/catch (seperti jalur QiosPay) dan anggap "belum ada kabar".
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B3_halaman_status_bayar_galat_saat_api_status_timeout`, `test_B3b_halaman_status_bayar_duitku_galat_saat_timeout` (lulus).

<a id="pl-10"></a>

### PL-10 · Sedang · Terbukti: Mengganti gateway saat masih ada tagihan menunggu membuat pembayaran lama tidak pernah mengaktifkan paket

> **Sudah diperbaiki 23 Desember 2026.** Callback dan pengecekan status kini bergantung pada kunci gateway, bukan `*_ENABLED`. Setelah ganti gateway, biarkan kunci yang lama terisi minimal 3 hari.

- Lokasi: `app/Http/Controllers/DuitkuCallbackController.php:18`, `MidtransWebhookController.php:17`, `QiospayCallbackController.php:18` (404 kalau gateway dimatikan); `app/Console/Commands/SyncPendingPayments.php:22` (hanya gateway hidup); `app/Services/PaymentService.php:471-482`
- Skenario: pemilik membuat tagihan Duitku dan sedang membayar. Pengelola memindahkan gateway ke QiosPay (`DUITKU_ENABLED=false`). Callback lunas dari Duitku dijawab 404, dan `payments:sync` tidak lagi memeriksa tagihan Duitku → uang sudah masuk, paket tetap trial/Gratis. Seharusnya: tagihan yang sudah dibuat tetap dilayani oleh gateway asalnya.
- Dampak: pelanggan sudah bayar tetapi paket tidak aktif; harus diaktifkan manual.
- Arah perbaikan: pisahkan "gateway dipakai untuk tagihan baru" dari "gateway masih menerima callback/sinkron" (cukup cek kredensialnya ada, bukan flag enabled).
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B4_ganti_gateway_membuat_pembayaran_lama_tidak_pernah_aktif` (lulus).

<a id="pl-11"></a>

### PL-11 · Sedang · Terbukti: Cabang / usaha baru mewarisi seluruh sisa masa aktif pusat tanpa bayar

> **Tidak diubah, 23 Desember 2026.** Cabang baru tetap ikut masa aktif pusat. Dashboard admin menghitungnya terpisah sebagai "Lengkap, belum pernah bayar".

- Lokasi: `app/Services/BranchService.php:36-39` dan `:71-74`
- Skenario: pusat membayar di muka sampai sisa 360 hari, lalu membuat 5 cabang. Kelima cabang langsung Paket Lengkap 360 hari tanpa satu pun pembayaran. Ini memang sesuai tulisan di form ("Ikut masa aktif pusat sampai tanggalnya, lalu Rp X/bulan per cabang."), jadi bukan salah kode — tetapi berlawanan dengan aturan "tagihan per outlet". Seharusnya: ada batas (mis. ikut pusat paling lama 30 hari).
- Dampak: tagihan per-outlet bisa dihindari: bayar pusat 12 bulan, cabang gratis 12 bulan berapa pun jumlahnya.
- Arah perbaikan: batasi masa warisan cabang, atau putuskan dengan sadar bahwa ini memang bonus yang diinginkan.
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B5_cabang_baru_mewarisi_masa_aktif_pusat_berapa_pun_lamanya` (lulus).

<a id="pl-12"></a>

### PL-12 · Sedang · Terbukti: Di "Paket Sudah Habis" tidak ada jalan pindah ke outlet lain yang masih aktif

> **Sudah diperbaiki 23 Desember 2026.** Sama dengan AK-3. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/billing/⚡expired.blade.php` (tanpa pemilih outlet; pemilih outlet hanya ada di layout aplikasi/kasir)
- Skenario: pemilik (atau kasir) punya 2 outlet; outlet yang terakhir dibuka adalah cabang yang paketnya habis. Setiap masuk ia langsung dilempar ke `/paket-habis`, dan di halaman itu nama outlet lain tidak muncul sama sekali — hanya bayar, unduh, "Cek lagi", atau "Keluar". Seharusnya: ada daftar outlet lain untuk dipilih.
- Dampak: pengguna mengira seluruh akunnya terkunci padahal outlet pusat masih aktif. Jalan memutarnya ada tetapi tersembunyi: halaman "Riwayat pembayaran" (pemilik) dan halaman bantuan (semua peran) memakai layout aplikasi yang masih menampilkan outlet lain (dicek di `test_C6_…`).
- Arah perbaikan: tampilkan pemilih outlet di halaman "Paket Sudah Habis".
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B6_paket_habis_tidak_ada_jalan_pindah_outlet` (lulus); `bukti/langganan/QcLanggananCTest.php` — `test_C6_jalan_memutar_pindah_outlet_saat_terkunci` (mencetak: riwayat-bayar YA, bantuan YA).

<a id="pl-13"></a>

### PL-13 · Sedang · Terbukti: Satu email gagal menghentikan seluruh proses langganan harian; pengingat tidak punya susulan dan bisa dobel

> **Sudah diperbaiki 23 Desember 2026.** Kegagalan di satu toko dicatat dan toko lain tetap diproses. Email yang gagal dicoba lagi di jadwal berikutnya, pengingat yang terlewat disusulkan satu kali, dan menjalankan ulang di hari yang sama tidak mengirim dobel. Tes: `tests/Feature/LanggananAdminTest.php`.

- Lokasi: `app/Console/Commands/ProcessSubscriptions.php:39-62` (kirim email langsung, tanpa try/catch, tanpa catatan "sudah dikirim")
- Skenario: jam 06:00 cron berjalan; server email menolak satu alamat (atau SMTP sedang mati). Perintah berhenti dengan error di toko itu; toko-toko setelahnya tidak diproses dan tidak diberi pengingat hari itu. Karena pengingat hanya dikirim tepat di H-7/H-3/H-1, pengingat yang terlewat tidak pernah dikirim ulang. Sebaliknya, kalau perintah dijalankan dua kali di hari yang sama (mis. dijalankan ulang manual setelah gagal), pengingat terkirim dua kali. Seharusnya: satu kegagalan tidak menghentikan yang lain, dan tiap pengingat terkirim tepat sekali.
- Dampak: pemilik tidak diingatkan sebelum paket habis → paket habis mendadak; atau menerima email kembar.
- Arah perbaikan: try/catch per toko (atau antrekan email), dan catat pengingat yang sudah dikirim.
- Bukti: `bukti/langganan/QcLanggananBTest.php` — `test_B7_satu_email_gagal_menghentikan_cron_langganan` (lulus); `bukti/langganan/QcLanggananCTest.php` — `test_C7_pengingat_terkirim_dobel_kalau_cron_jalan_dua_kali` (lulus).

<a id="pl-14"></a>

### PL-14 · Sedang · Dugaan: Mode demo ("Tandai Sudah Bayar") bisa hidup di produksi kalau `.env` disalin dari contoh

> **Sudah diperbaiki 23 Desember 2026.** Di produksi mode demo selalu mati, apa pun isi `.env`. Contoh di `.env.example` diubah jadi `false`.

- Lokasi: `.env.example:51` (`PAYMENT_DEMO_ENABLED=true`, tanpa peringatan); `config/services.php:26`; komentar `app/Services/PaymentService.php:23` menyebut nama variabel yang salah (`PAYMENTS_DEMO_ENABLED`, pakai S)
- Skenario: `.env` produksi dibuat dari `.env.example` dan belum ada gateway yang dinyalakan (atau semua gateway dimatikan sementara). Setiap pemilik yang membuka "Bayar Paket" melihat "Tandai Sudah Bayar" dan mendapat Paket Lengkap 30 hari gratis, berulang-ulang. Seharusnya: di produksi tombol itu tidak pernah ada, apa pun isi `.env`. Catatan: begitu salah satu gateway hidup, tombol demo tidak muncul lagi (sudah saya telusuri di `markPaidDemo`, `⚡checkout.blade.php:145-158`).
- Dampak: Paket Lengkap gratis selama kondisi itu berlangsung.
- Arah perbaikan: ubah baris di `.env.example` jadi `false` + komentar; abaikan demo saat `APP_ENV=production`; betulkan nama variabel di komentar.
- Bukti: jejak kode. Yang tidak bisa saya pastikan: isi `.env` di server produksi (perlu dicek manual: `PAYMENT_DEMO_ENABLED`, `APP_ENV`, dan gateway mana yang hidup).

<a id="pl-15"></a>

### PL-15 · Sedang · Terbukti: QiosPay: membuka lagi "Bayar Paket" setelah tagihan lama ternyata sudah lunas malah membuat tagihan baru

> **Sudah diperbaiki 23 Desember 2026.** Kalau tagihan lama ternyata sudah lunas, pemilik dialihkan ke halaman "Status Pembayaran" dan tidak ada tagihan baru.

- Lokasi: `app/Services/PaymentService.php:453-457`; `resources/views/components/billing/⚡checkout.blade.php:58-76`
- Skenario: pemilik scan QRIS dan membayar, callback belum sampai. Ia menekan tombol kembali / membuka lagi "Bayar Paket". Sistem mengecek ke QiosPay, mendapati tagihan lama LUNAS dan mengaktifkan paket (benar), tetapi lalu diam-diam membuat tagihan kedua dan menampilkan halaman bayar baru dengan "Lanjut Bayar" — tanpa satu kata pun bahwa pembayaran pertama berhasil. Seharusnya: dialihkan ke "Status Pembayaran" yang menyatakan berhasil. (Komentar di kode sendiri menyebut tujuan bagian ini: "Pemilik yang sudah transfer tidak boleh sampai membayar dua kali.")
- Dampak: pemilik mengira pembayaran pertama belum masuk dan membayar lagi (uangnya tidak hilang — masa aktif jadi 60 hari — tetapi itu bukan yang ia mau), dan ada satu tagihan "Menunggu bayar" menggantung di riwayat.
- Arah perbaikan: kalau hasil sinkron di `resumable()` = lunas, alihkan ke halaman status dan jangan buat tagihan baru.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C1_qiospay_tagihan_lama_sudah_lunas_malah_dibuat_tagihan_baru` (lulus).

<a id="pl-16"></a>

### PL-16 · Rendah · Terbukti: Bayar saat trial masih berjalan membuat sisa hari trial hangus, tanpa pemberitahuan di halaman Paket

> **Sudah diperbaiki 25 Desember 2026.** Sisa hari trial sekarang ikut dihitung: trial masih 10 hari lalu bayar berarti aktif 40 hari. Tanggal akhirnya ditulis di "Paket Langganan" dan di "Bayar Paket" sebelum tombol bayar ditekan. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Services/PaymentService.php:545-553`; `resources/views/components/more/⚡plan.blade.php` (tombol "Berlangganan")
- Skenario: trial masih 10 hari. Pemilik menekan "Berlangganan" dan membayar hari ini. Masa aktif jadi 30 hari dari hari ini, bukan 10 + 30. Halaman "Paket Langganan" tidak memberi tahu hal ini (kalimat "Sisa hari tidak hilang…" hanya muncul untuk perpanjangan paket berbayar; halaman daftar memang menulis "Paket aktif 30 hari sejak pembayaran terkonfirmasi"). Seharusnya: sisa trial ikut dihitung, atau ada kalimat jelas di dekat tombol.
- Dampak: pemilik yang bayar lebih awal merasa rugi; ini juga membuat orang menunda bayar sampai trial habis.
- Arah perbaikan: pakai `trial_ends_at` yang masih di depan sebagai titik awal, atau tulis keterangannya.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C8_sisa_trial_hangus_saat_bayar_lebih_awal` (lulus).

<a id="pl-17"></a>

### PL-17 · Rendah · Terbukti: Saat gateway menolak membuat tagihan, pesannya umum dan tiap "Coba lagi" menambah baris "Gagal" di riwayat

> **Sudah diperbaiki 25 Desember 2026.** Pesan gangguan sekarang tampil di halaman "Bayar Paket" dengan tombol "Coba lagi". Percobaan berikutnya memakai baris tagihan yang sama, dan tagihan yang tidak pernah punya halaman bayar tidak muncul di riwayat pemilik. Kalau voucher dipasang saat gateway gangguan, tagihan lama tetap bisa dibayar. Dicoba di browser dengan gateway tiruan yang dimatikan lalu dinyalakan. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Services/PaymentService.php:178`, `:221`, `:251` (abort 502 dengan pesan); `resources/views/errors/5xx.blade.php:4-5`
- Skenario: gateway sedang gangguan. Pemilik membuka "Bayar Paket" → halaman "Layanan sedang bermasalah — Ada gangguan di server kami." Pesan yang sudah disiapkan ("Halaman pembayaran belum bisa dibuka. Coba lagi beberapa saat.") tidak pernah tampil. Tombol "Coba lagi" memuat ulang halaman dan tiap kali menambah satu baris "Gagal" di "Riwayat Pembayaran". Seharusnya: pesan yang tepat tampil di halaman bayar, tanpa menumpuk baris.
- Dampak: membingungkan; riwayat penuh baris "Gagal" padahal pemilik belum membayar apa-apa.
- Arah perbaikan: tampilkan pesan di halaman checkout (bukan abort), dan pakai ulang/hapus baris yang gagal dibuat.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C9_gagal_buat_tagihan_pesannya_umum_dan_riwayat_menumpuk` (lulus).

<a id="pl-18"></a>

### PL-18 · Rendah · Terbukti: Tombol panah kembali di "Bayar Paket" bisa menunjuk ke halaman itu sendiri

> **Sudah diperbaiki 25 Desember 2026.** Panah kembali selalu menuju "Paket Langganan". Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `resources/views/components/billing/⚡checkout.blade.php:179` (`url()->previous()`)
- Skenario: pemilik membuka "Bayar Paket", menekan "Pakai" voucher (halaman digambar ulang lewat Livewire). Setelah itu alamat "sebelumnya" menurut server adalah halaman bayar itu sendiri, sehingga panah kembali hanya memuat ulang halaman bayar. Seharusnya: selalu kembali ke "Paket Langganan".
- Dampak: tombol kembali terasa tidak berfungsi.
- Arah perbaikan: pakai tujuan tetap (`route('more.plan')`).
- Bukti: jejak kode saja; perlu dicek di browser (di test Livewire header "referer" tidak sama dengan browser asli).
- Cek ulang: terbukti di Chrome. Setelah menekan "Pakai", tautan kembali menunjuk ke halaman Bayar Paket itu sendiri.

<a id="pl-19"></a>

### PL-19 · Rendah · Terbukti: Tidak ada pembatas percobaan kode voucher

> **Sudah diperbaiki 25 Desember 2026.** Setelah 10 kode yang tidak berlaku dalam 10 menit, akun itu harus menunggu. Batasnya berlaku untuk kotak voucher, "Bayar Paket", dan link `?voucher=`. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `resources/views/components/billing/⚡checkout.blade.php:98-111` (`applyVoucher`); `resources/views/components/billing/⚡voucher.blade.php:12` (`redeem`) — tidak ada `RateLimiter` (bandingkan `⚡finish.blade.php:47`)
- Skenario: seorang pemilik menulis skrip yang menekan "Pakai" ribuan kali dengan tebakan kode (kode buatan tangan seperti "PROMO10" mudah ditebak). Tidak ada jeda atau blokir. Seharusnya: dibatasi, mis. 10 percobaan per menit.
- Dampak: kode voucher yang seharusnya untuk orang tertentu bisa ditemukan dengan menebak.
- Arah perbaikan: `RateLimiter` per pengguna di kedua aksi; anjurkan kode acak ("Acak") untuk voucher bernilai besar.
- Bukti: jejak kode (tidak ada pembatas di kedua komponen).

<a id="pl-20"></a>

### PL-20 · Rendah · Terbukti: Kotak "Kasir & admin" menjumlahkan dua batas yang sebenarnya terpisah

> **Sudah diperbaiki 25 Desember 2026.** Kasir dan admin ditampilkan di kotak terpisah, masing-masing dengan batasnya. Kalau keduanya tanpa batas atau keduanya nol, tetap satu kotak. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `resources/views/components/more/⚡plan.blade.php:40` dan `:159`
- Skenario: paket trial = 2 kasir + 1 admin. Halaman menulis satu angka gabungan (jatah 3). Pemilik yang sudah punya 2 kasir mengira masih bisa menambah 1 kasir lagi, lalu ditolak "Batas kasir paket … adalah 2". Seharusnya: ditulis terpisah ("2 kasir, 1 admin").
- Dampak: angka di halaman Paket tidak cocok dengan penolakan di halaman pengguna.
- Arah perbaikan: tampilkan dua baris terpisah.
- Bukti: jejak kode.

<a id="pl-21"></a>

### PL-21 · Rendah · Terbukti: QRIS QiosPay yang kedaluwarsa ditulis "Gagal", bukan "Kedaluwarsa"

> **Sudah diperbaiki 25 Desember 2026.** Ditulis "Kedaluwarsa". Yang ditolak bank tetap "Gagal", juga setelah lewat sehari. Kode status kedaluwarsa dari Duitku belum bisa dicocokkan dengan dokumentasinya, tetapi labelnya tetap benar karena mengikuti batas 24 jam. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Models/Payment.php:55-59` (hanya mengenali `gateway_status = 'expire'` milik Midtrans; QiosPay menyimpan `'expired'`)
- Skenario: pemilik membuat QRIS QiosPay lalu tidak membayar sampai QR-nya habis waktu (sebelum 24 jam). Di "Riwayat Pembayaran" baris itu berlabel "Gagal" berwarna merah. Seharusnya: "Kedaluwarsa".
- Dampak: pemilik mengira ada pembayaran yang gagal/ditolak.
- Arah perbaikan: kenali juga `'expired'` (dan kode kedaluwarsa Duitku) di `isExpired()`.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C3_qris_qiospay_kedaluwarsa_ditulis_gagal` (lulus).

<a id="pl-22"></a>

### PL-22 · Rendah · Terbukti: Kata-kata batas paket kurang pas: "barang" untuk warung, "Paket Lengkap" ditulis mati, "hanya untuk pemilik toko"

> **Sudah diperbaiki 25 Desember 2026.** Pesan memakai "menu" untuk warung dan nama paket yang berlaku di panel admin. Karyawan yang tidak kebagian kursi membaca alasan yang sebenarnya, misalnya "hanya memuat 2 kasir, dan semuanya sudah terisi". Teks mode demo tidak lagi menyebut Xendit. Halaman Syarat & Ketentuan tetap menulis "Paket Lengkap". Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Support/PlanLimits.php:199-209`; `resources/views/components/billing/⚡expired.blade.php:81`; `resources/views/components/billing/⚡checkout.blade.php:280`
- Skenario: (a) Warung di Paket Gratis menambah menu ke-151 → pesan "Batas barang paket Gratis adalah 150…" (warung memakai kata "menu"). (b) Admin mengganti nama paket berbayar di "Paket & Akses" → pesan tetap menyuruh "Naikkan ke Paket Lengkap". (c) Kasir yang kehilangan kursi karena batas diturunkan (bukan 0) tetap membaca "…yang hanya untuk pemilik toko". (d) Teks mode demo menyebut "Midtrans Snap / Xendit Checkout" padahal Xendit bukan gateway aplikasi ini. Seharusnya: memakai istilah jenis usaha dan nama paket yang sebenarnya.
- Dampak: kecil, hanya membingungkan.
- Arah perbaikan: pakai `BusinessType::term('product')` dan nama paket dari `PlanLimits::paidPlans()`.
- Bukti: jejak kode.

<a id="pl-23"></a>

### PL-23 · Rendah · Terbukti: Toko trial yang disuspend tetap dikirimi email "trial segera berakhir"

> **Sudah diperbaiki 25 Desember 2026.** Sudah ikut diperbaiki saat proses harian dirombak untuk PL-13: toko yang disuspend tidak dikirimi pengingat. Sekarang ada tesnya. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Console/Commands/ProcessSubscriptions.php:49-55`; `app/Models/Tenant.php:82-85` (`isOnTrial()` hanya melihat nama paket)
- Skenario: toko masih trial lalu disuspend admin; 3 hari sebelum tanggal trial habis pemiliknya menerima email ajakan berlangganan. Seharusnya: toko disuspend tidak dikirimi pengingat.
- Dampak: pesan yang bertentangan (disuspend tetapi diajak bayar) — dan bersama temuan PL-2, membayar memang mengangkat suspend.
- Arah perbaikan: lewati toko yang `isSuspended()` di awal perulangan.
- Bukti: `bukti/langganan/QcLanggananCTest.php` — `test_C5_toko_disuspend_tetap_dapat_pengingat_trial` (lulus).

<a id="pl-24"></a>

### PL-24 · Rendah · Terbukti: Sekali "Simpan perubahan" di "Paket & Akses", semua batas & fitur dibekukan — perubahan di `config/plans.php` tidak lagi berpengaruh

> **Sudah diperbaiki 25 Desember 2026.** Yang disimpan hanya nilai yang berbeda dari `config/plans.php`, termasuk harga dan promo. Nilai yang diubah diberi keterangan "bawaan …" di sebelahnya. Kalau "Paket & Akses" pernah disimpan sebelum perbaikan ini, tekan "Simpan perubahan" sekali supaya salinan lamanya ikut dirapikan. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `resources/views/components/admin/⚡plans.blade.php:103-125`; `app/Support/PlanLimits.php:37-47`
- Skenario: admin pernah menekan "Simpan perubahan" (walau hanya mengganti nama paket). Yang tersimpan adalah salinan SEMUA batas dan SEMUA centang fitur semua paket. Belakangan developer mengubah `config/plans.php` (mis. batas barang Gratis 150 → 200, atau mematikan satu fitur di Gratis) dan deploy → tidak ada yang berubah, tanpa peringatan, sampai admin menekan "Kembalikan bawaan" atau mengubahnya juga di panel. (Fitur yang BARU ditambahkan ke config tetap ikut config — itu aman.) Seharusnya: yang disimpan hanya yang benar-benar diubah admin.
- Dampak: jebakan saat mengatur fitur berbayar lewat config: perubahan terasa "tidak jalan".
- Arah perbaikan: simpan hanya selisih terhadap config, atau tampilkan tanda "ditimpa dari panel" di halaman admin.
- Bukti: jejak kode.

<a id="pl-25"></a>

### PL-25 · Rendah · Terbukti: Refund / pembatalan setelah lunas di Midtrans tidak mengubah apa pun di aplikasi

> **Sudah diperbaiki 25 Desember 2026.** Pengembalian uang dicatat, tidak dihitung sebagai pendapatan, dan ditulis "Dikembalikan" di riwayat pemilik dan panel. Dashboard admin menampilkan "Uang dikembalikan, paket masih aktif" sampai ditangani. Paketnya sengaja tidak dimatikan otomatis, admin yang memutuskan. Tes: `tests/Feature/LanggananRapiTest.php`.

- Lokasi: `app/Services/PaymentService.php:31-32` (daftar status), `:499-513`, `:559-563` (`markFailed` hanya dari status menunggu)
- Skenario: pembayaran sudah lunas, lalu di-refund / chargeback dari dashboard Midtrans. Notifikasi "refund" diterima tetapi diabaikan: pembayaran tetap "Lunas" dan paket tetap aktif sampai tanggalnya. Seharusnya: minimal tercatat dan admin diberi tahu.
- Dampak: uang sudah dikembalikan tetapi paket tetap jalan; harus dikoreksi manual oleh admin.
- Arah perbaikan: catat status refund di pembayaran dan beri tanda di panel admin.
- Bukti: jejak kode.

## Belum dicek

- Pembayaran sungguhan di sandbox tiap gateway (Midtrans Snap, Duitku POP termasuk popup-nya, QRIS QiosPay) dari HP — perlu akun sandbox dan perangkat. Ini yang paling penting untuk Duitku (lihat PL-3).
- Bentuk data asli API QiosPay: apakah `amount` di callback/cek status berisi nominal dasar atau sudah termasuk kode unik. Kode mengharapkan nominal dasar; kalau ternyata termasuk kode unik, pembayaran tidak akan pernah cocok dan paket tidak aktif.
- Batas nominal minimum gateway untuk total kecil setelah voucher (mis. sisa Rp 500): kemungkinan ditolak gateway, jadi "Halaman pembayaran belum bisa dibuka" akan terus muncul.
- Isi `.env` server produksi: `APP_ENV`, `PAYMENT_DEMO_ENABLED`, kunci tiap gateway, dan apakah `schedule:run` benar-benar terpasang di cron server.
- Dua pembayaran BERBEDA untuk toko yang sama yang lunas pada detik yang sama: `markPaid` mengunci baris pembayaran tetapi tidak baris toko, jadi secara teori satu periode 30 hari bisa hilang. Tidak bisa ditiru di SQLite; perlu MySQL dengan dua koneksi.
- `payments:sync` dengan lebih dari 1.000 tagihan menunggu (`each()` sambil mengubah status bisa melewatkan baris).
- Midtrans: tanda tangan notifikasi tidak mencakup `transaction_status`. Tidak ditemukan cara penyerang mendapatkan tanda tangan yang sah, jadi bukan temuan; sebagai pengaman tambahan, status bisa ditanyakan ulang ke Midtrans sebelum mengaktifkan.
- Tombol kembali di "Bayar Paket" (PL-18) perlu dilihat langsung di browser.
- Tampilan dan isi email pengingat di klien email sungguhan.
- Langkah pilih paket saat daftar (onboarding) hanya dibaca sekilas untuk melihat sambungannya ke checkout.

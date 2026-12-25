# Kasir warung, meja, reservasi, dan pesan dari meja

[← Ringkasan QC](README.md)

18 fitur · 19 temuan (2 Tinggi, 9 Sedang, 8 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Kasir (warung)
- Lokasi: `/kasir` — menu samping Penjualan › "Kasir"; di HP tombol tengah bawah "Kasir"; di tampilan kasir menu "Kasir".
- Siapa: owner, admin, kasir. Hanya jenis usaha Warung (fnb). Semua paket.
- Cara pakai:
  1. Buka "Kasir". Cari menu lewat kotak "Cari menu…" atau pilih tab kategori.
  2. Ketuk menu. Menu tanpa pilihan langsung masuk ke "Pesanan". Menu yang punya pilihan membuka lembar pilihan (lihat fitur 2).
  3. Di panel "Pesanan" pilih "Makan di sini" atau "Bungkus" (dan "Ojol" kalau ada kanal ojol aktif).
  4. Pilih meja di daftar ("Tanpa meja" atau nama meja) dan/atau isi nama di kotak "Nama (opsional)" (kalau warung belum punya meja, kotaknya bertulis "Nama / no. meja (opsional)").
  5. Tiap baris pesanan bisa ditambah/dikurangi dan diberi "Catatan" (contoh di kotak: "Mis. tanpa sayur, pedas dipisah").
  6. Bayar: "Uang pas", atau "QRIS" lalu "Sudah dibayar", atau "Tunai…" lalu isi "Uang diterima" (ada tombol cepat 20rb / 50rb / 100rb) lalu "Simpan transaksi".
  7. Muncul "Transaksi Berhasil" berisi "Total" dan "Kembali", dengan tombol "Kirim WA", "Cetak" (atau "Detail" kalau paketnya tanpa cetak struk), dan "Pesanan Baru".
  - Di HP: bar bawah "Lihat pesanan" + "QRIS" + "Uang pas". "Kosongkan" menghapus isi pesanan (ada konfirmasi "Kosongkan pesanan?").
- Aturan:
  - Harga selalu dihitung ulang di server; angka dari HP tidak dipercaya.
  - Pesanan kosong ditolak: "Keranjang masih kosong". Uang kurang: "Bayar belum cukup".
  - Menu yang stoknya dihitung dan habis ditandai "HABIS"; kalau tetap dikirim: "Stok {menu} tidak cukup".
  - Tombol "QRIS" hanya muncul kalau QRIS dinyalakan di Metode Pembayaran. Metode yang dimatikan ditolak: "Metode bayar {X} belum diaktifkan di toko ini".
  - Catatan per baris maksimal 150 huruf, nama maksimal 60 huruf.
  - Meja yang dinonaktifkan/dihapus ditolak: "Meja tidak ditemukan".
  - Pesanan yang dibayar langsung tetap masuk Papan Pesanan (status "Menunggu").
- Hasil yang benar: transaksi tersimpan lunas dengan nomor INV-tanggal-urut, kembalian benar, pesanan muncul di Papan Pesanan, dan uang tunai masuk hitungan shift kasir yang menerima.
- Status QC: Ada temuan (WD-5, WD-7). Selebihnya OK: harga dihitung server, stok, metode bayar, kembalian (test bawaan `FnbPosTest`). Cetak struk Bluetooth/RawBT dan "Kirim WA" dari layar "Transaksi Berhasil": Perlu cek manual di perangkat.

### 2. Pilihan menu saat memesan (lembar pilihan) dan kategori "Prasmanan"
- Lokasi: muncul di `/kasir` dan di halaman pesan dari meja `/m/{token}` saat menu yang punya pilihan diketuk.
- Siapa: semua yang bisa memakai kasir warung; pembeli lewat QR meja.
- Cara pakai:
  1. Ketuk menu bertanda "+ pilihan".
  2. Di lembar yang muncul, pilih isi tiap grup sesuai keterangan aturannya (mis. wajib pilih 1, atau boleh banyak sampai batas "Maks.").
  3. Isi "Catatan (opsional), mis. tanpa sayur" kalau perlu.
  4. Tekan "Tambah · Rp X". Selama grup wajib belum dipilih tombolnya bertulis "Pilih {nama grup}".
  5. Kategori yang diatur "Prasmanan": pilih dulu racikan dasarnya (tombol "Pilih {nama grup} · Rp") untuk "Mangkuk 1", lalu ketuk isiannya ("Tap = tambah 1 · tahan = kurangi 1 · masuk ke Mangkuk N"). "+ Mangkuk" membuat mangkuk berikutnya.
- Aturan (dicek ulang di server):
  - Pilihan harus aktif dan termasuk grup yang ditempel ke menu itu: kalau tidak, "Pilihan untuk {menu} tidak valid".
  - Grup wajib yang belum dipilih: "{grup} untuk {menu} belum dipilih". Melebihi batas: "{grup} untuk {menu} maksimal N pilihan".
  - Harga pilihan ditambahkan ke harga satuan menu.
- Hasil yang benar: baris pesanan menampilkan pilihan ("+ Level 5"), harga satuan = harga menu + harga pilihan, dan dapur melihat pilihan + catatan itu di kartu pesanan.
- Status QC: Ada temuan (WD-4, WD-7, WD-17, WD-18). Aturan wajib/maksimal dan pilihan milik warung lain: OK (test bawaan `FnbPosTest`). Tekan-lama isian prasmanan di layar sentuh: Perlu cek manual di perangkat.

### 3. Simpan, bayar nanti (tagihan terbuka)
- Lokasi: `/kasir` — tombol "Simpan, bayar nanti" di panel "Pesanan".
- Siapa: owner, admin, kasir. Warung. Semua paket.
- Cara pakai:
  1. Susun pesanan seperti biasa.
  2. Pilih meja, atau isi nama pembeli.
  3. Tekan "Simpan, bayar nanti".
  4. Muncul "Pesanan Disimpan" dengan keterangan "Terima pembayarannya nanti di menu Meja & tagihan."
- Aturan:
  - Harus ada meja atau nama: di layar "Pilih meja atau isi nama dulu", di server "Pilih meja atau isi nama untuk bayar nanti".
  - Tagihan terbuka tidak memakai diskon maupun tukar poin.
  - Bahan resep sudah berkurang saat pesanan disimpan (makanannya tetap dibuat).
  - Belum masuk laporan penjualan dan belum masuk uang shift sampai dibayar.
- Hasil yang benar: pesanan masuk Papan Pesanan dengan tanda "BELUM BAYAR", meja jadi "Terisi" dengan "Belum bayar Rp …", dan bisa dilunasi dari "Meja & Tagihan".
- Status QC: OK (test bawaan `FnbTablesTest`), dengan catatan WD-1: tagihannya bisa tersembunyi kalau mejanya dinonaktifkan.

### 4. Pesanan ojol di kasir (GoFood / GrabFood / ShopeeFood)
- Lokasi: `/kasir` — tombol "Ojol" di panel "Pesanan".
- Siapa: owner, admin, kasir. Warung. Tombol "Ojol" hanya muncul kalau minimal satu kanal dinyalakan di "Harga Ojol".
- Cara pakai:
  1. Tekan "Ojol". Kalau kanal aktif lebih dari satu, pilih kanalnya (GoFood / GrabFood / ShopeeFood).
  2. Harga di daftar menu berubah ke harga ojol. Pilihan meja disembunyikan.
  3. Isi "Nama / kode pesanan ojol (opsional)".
  4. Tekan "Simpan pesanan {kanal}" (di HP: "Simpan {kanal}").
- Aturan:
  - Tidak ada uang yang diterima kasir: transaksi dicatat lunas sebesar total, metode bayar = nama kanal, jenis pesanan "Bungkus", tanpa meja.
  - Harga = harga khusus per menu kalau diisi, kalau tidak = harga biasa dinaikkan persen lalu dibulatkan ke atas. Harga pilihan (level, topping) ikut dinaikkan dengan rumus yang sama.
  - Kanal yang tidak aktif ditolak: "Kanal ojol tidak aktif".
  - Tidak bisa tukar poin dan tidak bisa bayar nanti.
- Hasil yang benar: transaksi tersimpan dengan harga ojol, tampil di ringkasan shift pada kelompok ojol (bukan uang tunai di laci), dan masuk Papan Pesanan dengan label kanalnya.
- Status QC: OK. Rumus harga di browser sama dengan server (2,4 juta kombinasi dicek lewat `cart-check.mjs`), dan pesanan ojol tidak menambah uang tunai shift (`WarungDepanSanityTest::test_pesanan_ojol_tidak_menambah_uang_tunai_shift`). Catatan kecil WD-14.

### 5. Member & poin di kasir warung
- Lokasi: `/kasir` — "+ Member (poin)" di panel "Pesanan" (hanya kalau program poin aktif).
- Siapa: owner, admin, kasir. Warung.
- Cara pakai:
  1. Tekan "+ Member (poin)", ketik di "Cari nama / no. HP member" (minimal 2 huruf), pilih membernya.
  2. Kalau poinnya cukup, centang "Pakai poin" untuk memotong total.
  3. "Lepas" untuk melepas member dari pesanan.
- Aturan: cari member butuh internet ("Cari member butuh internet"). Poin tidak bisa ditukar untuk bayar nanti. Pesanan ojol tidak memakai member: memilih kanal ojol melepasnya. Hitungan potongan diulang di server.
- Hasil yang benar: total terpotong sesuai nilai poin, poin member berkurang, dan member mendapat poin baru dari transaksi itu.
- Status QC: Ada temuan (WD-14). Aturan poin sendiri dicek reviewer lain.

### 6. Jadwal kirim dan catatan pesanan
- Lokasi: `/kasir` — "+ Jadwal kirim / catatan pesanan".
- Siapa: owner, admin, kasir. Warung.
- Cara pakai:
  1. Tekan "+ Jadwal kirim / catatan pesanan".
  2. Nyalakan "Pesanan dikirim", isi "Tanggal kirim" dan "Jam kirim".
  3. Isi "Catatan pesanan, mis. kirim ke lobi" (maksimal 300 huruf).
  4. Bayar / simpan seperti biasa.
- Aturan: menyalakan "Pesanan dikirim" otomatis mengubah jenis pesanan jadi "Bungkus"; kalau tanggal/jam belum diisi: "Isi tanggal dan jam kirim dulu". Tanggal/jam yang tidak masuk akal ditolak "Tanggal atau jam kirim tidak valid". Pesanan ojol tidak memakai jadwal kirim.
- Hasil yang benar: kartu di Papan Pesanan menampilkan "Kirim {tanggal, jam}" dan catatannya.
- Status QC: Ada temuan (WD-3, skenario B).

### 7. Kasir warung saat internet putus (antrean offline)
- Lokasi: `/kasir` — tanda "Offline" dan "N belum terkirim" di atas; daftar "Belum terkirim".
- Siapa: owner, admin, kasir. Warung.
- Cara pakai:
  1. Saat internet putus, transaksi tetap bisa disimpan; muncul "Tersimpan di HP".
  2. Saat internet kembali, transaksi terkirim sendiri (dicoba tiap 30 detik) atau tekan "Kirim sekarang".
  3. Transaksi yang ditolak server tampil "Ditolak: {alasan}" dan bisa di-"Hapus".
- Aturan: tiap transaksi punya ID unik dari HP, jadi kiriman ulang tidak dobel. Sekali kirim maksimal 20 transaksi. Transaksi offline dianggap dibayar pas dan stok boleh minus. Transaksi offline yang umurnya lebih dari 15 menit langsung dianggap sudah diantar (tidak muncul di Papan Pesanan). Sesi habis → diminta masuk lagi, antrean tetap ada di HP.
- Hasil yang benar: semua transaksi offline masuk ke server satu kali, dengan jam saat transaksi terjadi.
- Status QC: Perlu cek manual di perangkat (mode pesawat di HP, service worker, penyimpanan di HP). Sisi server OK (test bawaan `OfflineCashierTest`).

### 8. Meja & Tagihan (denah, daftar, tagihan tanpa meja)
- Lokasi: `/meja` — menu samping Penjualan › "Meja & tagihan"; di tampilan kasir menu "Meja".
- Siapa: owner, admin, kasir. Warung. Semua paket (panel reservasi hanya paket yang punya fitur reservasi).
- Cara pakai:
  1. Buka "Meja & tagihan". Pilih tampilan "Denah" atau "Daftar"; kalau area lebih dari satu, pilih areanya.
  2. Warna meja: "Kosong", "Dipesan" (ada reservasi dalam 3 jam), "Terisi" (ada tagihan, tamu reservasi sudah duduk, atau pesanan masih diproses dapur).
  3. Ketuk meja yang punya tagihan → terbuka tagihannya (fitur 9). Ketuk meja lain → detail meja dengan tombol "Catat pesanan untuk {meja}" (membuka Kasir dengan meja itu sudah terpilih) dan "Reservasi meja ini".
  4. Pesanan bayar nanti yang hanya pakai nama tampil di "Tagihan tanpa meja" dengan tulisan "belum bayar".
  5. Panel "Reservasi hari ini": "+ Tambah", "Datang" (tamu duduk), "Selesai" (meja kosong lagi).
  6. "Pesan dari meja dibuka" → "Tutup": QR di semua meja berhenti menerima pesanan sampai "Buka" ditekan. Hanya tampil kalau paket memuat pesan dari meja dan ada meja yang aktif.
- Aturan: halaman menyegarkan sendiri tiap 15 detik. Tombol "Atur denah" hanya untuk owner/admin. Tombol "Reservasi" dan panel reservasi hanya kalau paket punya fitur reservasi.
- Hasil yang benar: semua tagihan yang belum dibayar terlihat (di meja atau di "Tagihan tanpa meja") dan status meja sesuai keadaan.
- Status QC: Ada temuan (WD-1, WD-3, WD-8, WD-11, WD-19).

### 9. Bayar tagihan meja / tagihan tanpa meja
- Lokasi: `/meja` — ketuk meja "Terisi" atau kartu di "Tagihan tanpa meja".
- Siapa: owner, admin, kasir. Warung.
- Cara pakai:
  1. Jendela tagihan menampilkan "{n} pesanan belum dibayar", isi tiap pesanan (jam, "Pesan dari meja" atau "Kasir"), dan "Total".
  2. Pilih "Uang pas", atau "QRIS" → "Sudah dibayar", atau "Tunai…" → isi "Uang diterima" → "Simpan pembayaran".
  3. Muncul pesan "Lunas" (dengan "kembali Rp X" kalau ada kembalian).
- Aturan:
  - Semua pesanan yang tampil dibayar sekaligus; tidak bisa bayar sebagian pesanan satu meja.
  - Kalau salah satu pesanan sudah dibayar/dibatalkan orang lain: tidak ada yang dibayar, muncul "Sebagian tagihan sudah dibayar atau dibatalkan. Muat ulang halaman."
  - Uang kurang: "Bayar belum cukup". Kembalian dicatat di pesanan terakhir.
  - Di layar QRIS ada peringatan "Pastikan notifikasi pembayaran sudah masuk. Jangan percaya screenshot saja."
- Hasil yang benar: semua pesanan meja itu jadi lunas dengan metode yang dipilih, uangnya masuk shift kasir yang menerima, meja kembali "Kosong".
- Status QC: Ada temuan (WD-5). Hitungan total, kembalian, dua kasir bergantian, sebagian pesanan sudah batal: OK (`WarungDepanSanityTest::test_bayar_tagihan_meja_semua_atau_tidak_sama_sekali` + test bawaan).

### 10. Batalkan pesanan yang belum dibayar
- Lokasi: `/meja` — di jendela tagihan, tulisan "Batalkan" pada tiap pesanan.
- Siapa: owner, admin, kasir. Warung.
- Cara pakai:
  1. Buka tagihan, tekan "Batalkan" pada pesanan yang dimaksud.
  2. Isi "Alasan, mis. pembeli tidak jadi" (minimal 3 huruf).
  3. Tekan tombol merah "Batalkan". Muncul "Pesanan dibatalkan".
- Aturan: alasan wajib ("Alasan pembatalan wajib diisi"). Pesanan tetap tersimpan sebagai batal (jejak), stok dan bahan dikembalikan, poin dibalik. Pesanan hilang dari Papan Pesanan.
- Hasil yang benar: pesanan itu tidak lagi ditagih, pembeli melihat "Dibatalkan" di "Pesanan saya".
- Status QC: OK (test bawaan; pembatalan tercatat di Log Aktivitas dan tampil "dibatalkan" di Laporan). Catatan kecil WD-11.

### 11. Atur Meja & Denah
- Lokasi: `/meja/atur` — dari "Meja & tagihan" tekan "Atur denah".
- Siapa: owner, admin. Warung. Semua paket.
- Cara pakai:
  1. "Tambah meja": isi jumlah di "Banyak sekaligus, bernomor urut" lalu "Tambah {n} meja", atau ketik nama sendiri (contoh "mis. Lesehan A / VIP 1") lalu "Tambah".
  2. Seret meja ke letaknya di denah. "Susun otomatis" mengembalikan susunan berbaris.
  3. Ketuk meja → panel "Ubah meja": "Nama meja", "Area", "Kursi", "Bentuk" (Persegi / Panjang / Bulat) → "Simpan perubahan".
  4. Sakelar "Meja dipakai" untuk menonaktifkan/mengaktifkan meja.
  5. "+ Area" → ketik nama → "Buat area". Areanya langsung bisa dipilih di "Ubah meja", tapi baru tersimpan setelah ada mejanya.
  6. "Hapus meja ini" → "Ya, hapus". Kalau meja itu dipesan, nama tamu dan jamnya disebut dulu; begitu juga saat dinonaktifkan.
- Aturan: nama meja wajib, maksimal 30 huruf, tidak boleh sama dalam satu warung. Tambah sekaligus 1–50 meja. Kursi 1–30. Nama area maksimal 40 huruf. Meja yang masih punya tagihan tidak bisa dihapus: "Masih ada tagihan belum dibayar di meja ini". Pindah area mengembalikan posisi meja ke susunan otomatis.
- Hasil yang benar: denah di "Meja & tagihan" sama dengan yang disusun di sini.
- Status QC: Ada temuan (WD-1, WD-8, WD-10, WD-15, WD-18). Seret meja di layar sentuh: Perlu cek manual di perangkat.

### 12. QR meja (cetak dan ganti QR)
- Lokasi: `/meja/atur` — "Cetak semua QR"; di panel meja: "Cetak QR", "Ganti QR". Halaman cetak: `/meja/qr` (satu meja: `/meja/qr?id=…`).
- Siapa: owner, admin. Warung. Paket yang punya fitur "pesan dari meja" (trial dan Lengkap; paket Gratis tidak).
- Cara pakai:
  1. Tekan "Cetak semua QR" (atau "Cetak QR" pada satu meja). Terbuka halaman kartu QR.
  2. Tekan "Cetak", tempel kartunya di meja.
  3. Kalau QR bocor/disalahgunakan: "Ganti QR" → "Ya, ganti QR", lalu cetak ulang.
- Aturan: hanya meja aktif yang dicetak. Setelah "Ganti QR", QR lama langsung tidak berlaku. Paket tanpa fitur ini melihat "Pesan dari meja (QR) ada di paket berbayar" + "Lihat paket".
- Hasil yang benar: tiap kartu memuat nama meja dan QR ke `/m/{token}` meja itu, dengan tulisan "Scan untuk lihat menu & pesan".
- Status QC: Perlu cek manual di perangkat (hasil cetak dan scan kamera HP). Logikanya OK: QR lama langsung mati setelah "Ganti QR", juga untuk halaman pembeli yang sudah terbuka (`WarungDepanSanityTest`).

### 13. Reservasi
- Lokasi: `/reservasi` — menu samping Penjualan › "Reservasi"; tombol "Reservasi" di "Meja & tagihan".
- Siapa: owner, admin, kasir. Warung. Paket yang punya fitur reservasi (trial dan Lengkap; paket Gratis terkunci).
- Cara pakai:
  1. Tekan "Tambah reservasi".
  2. Isi "Nama tamu", "No. HP / WA (opsional)", "Tanggal", "Jam", "Orang", "Meja" (boleh "Tentukan saat tamu datang"), "Catatan (opsional)".
  3. Tekan "Simpan reservasi".
  4. Di daftar: ikon "Kirim konfirmasi WA", "Ubah", "Lainnya" › "Tidak datang" / "Batalkan", "Tamu datang", lalu "Selesai" setelah tamu pulang.
  5. Ganti tanggal dengan panah "Hari sebelumnya" / "Hari berikutnya" atau "Hari ini"; saring "Aktif" / "Selesai / batal" / "Semua".
- Aturan:
  - Nama 2–80 huruf; nomor HP hanya angka, spasi, + dan - ("Nomor HP hanya boleh angka."); orang 1–200; catatan maksimal 200.
  - Reservasi baru tidak boleh lebih dari 15 menit yang lalu: "Jam reservasi sudah lewat."
  - Meja yang sama tidak boleh dipesan dalam jarak kurang dari 2 jam: "Meja ini sudah dipesan jam HH:MM atas nama {tamu}".
  - Jumlah orang melebihi kursi hanya diberi peringatan "{meja} hanya N kursi untuk M orang."
  - "Tamu datang" ditolak kalau meja sedang dipakai tamu reservasi lain ("Meja ini sedang dipakai tamu lain") atau mejanya sudah nonaktif ("Meja ini sudah tidak dipakai. Pilih meja lain.").
  - Yang dibatalkan atau ditandai tidak datang bisa dikembalikan dari tab "Selesai / batal" sampai harinya lewat. Kalau mejanya keburu dipesan orang lain, mejanya dipilih lagi.
- Hasil yang benar: reservasi tampil di tanggalnya, meja berstatus "Dipesan" mulai 3 jam sebelum jamnya, "Terisi" setelah "Tamu datang", dan "Kosong" lagi setelah "Selesai".
- Status QC: Ada temuan (WD-6, WD-10, WD-13, WD-18). Bentrok jadwal dan kunci paket: OK (test bawaan `FloorPlanReservationTest`).

### 14. Papan Pesanan (dapur)
- Lokasi: `/pesanan` — menu samping Penjualan › "Papan pesanan"; di tampilan kasir menu "Pesanan".
- Siapa: owner, admin, kasir. Warung. Semua paket.
- Cara pakai:
  1. Pesanan baru muncul di kolom "Menunggu".
  2. Tekan "Mulai masak" → pindah ke "Dimasak". Tekan "Siap" → pindah ke "Siap diantar". Tekan "Sudah diantar" → hilang dari papan.
  3. Atau seret kartu ke kolom lain (boleh mundur kalau salah tekan).
- Aturan: papan menyegarkan sendiri tiap 5 detik. Hanya pesanan HARI INI yang tampil. Kartu menampilkan meja/nama, jam, nomor urut, tanda "DARI MEJA", "BELUM BAYAR", nama kanal ojol, isi pesanan + pilihan + catatan, jadwal kirim. Salah tekan "Sudah diantar"? Buka "Baru selesai diantar" di bawah papan, lalu "Kembalikan". Pesanan baru dari meja juga diberitahukan dan berbunyi di halaman lain (dicek tiap 15 detik); bunyinya bisa dimatikan per perangkat dengan tombol "Bunyi nyala".
- Hasil yang benar: tiap pesanan bergerak Menunggu → Dimasak → Siap diantar → selesai, dan pembeli yang pesan dari meja melihat status yang sama di HP-nya.
- Status QC: Ada temuan (WD-3, WD-18, WD-19). Perpindahan status dan seret mundur: OK (test bawaan). Seret kartu di layar sentuh: Perlu cek manual di perangkat.

### 15. Pesan dari meja (QR, tanpa login)
- Lokasi: `/m/{token}` — dibuka pembeli dengan scan QR di meja.
- Siapa: siapa saja yang punya QR meja (tanpa akun). Syarat warung: jenis Warung, langganan aktif, paket punya fitur "pesan dari meja", meja aktif.
- Cara pakai:
  1. Scan QR di meja. Tampil nama warung, nama meja, dan daftar menu.
  2. Cari lewat "Cari menu…", ketuk menu, pilih pilihannya bila ada.
  3. Tekan "Lihat pesanan". Atur jumlah, isi "Catatan, mis. tanpa sayur" per menu dan "Nama kamu (opsional, supaya mudah dipanggil)".
  4. Tekan "Kirim pesanan".
  5. Bayar di kasir (keterangan di layar: "Bayar di kasir atau lewat QRIS setelah pesan.").
- Aturan:
  - Satu pesanan maksimal 30 baris ("Pesanan terlalu banyak. Pesan sebagian dulu.") dan 20 per menu ("Jumlah per menu maksimal 20").
  - Maksimal 5 pesanan berhasil per 10 menit per meja per alamat internet: "Terlalu banyak pesanan. Tunggu beberapa menit atau panggil pelayan."
  - Harga dihitung server; pilihan menu divalidasi sama seperti di kasir.
  - Pesan dari meja sedang ditutup: tampil "Pesan dari meja sedang ditutup", menunya tidak bisa dipesan, tapi pesanan sebelumnya tetap terlihat.
  - Isi keranjang tetap ada kalau halaman dimuat ulang di tab yang sama.
  - QR lama (sudah diganti), meja nonaktif, warung tidak aktif, atau paket tanpa fitur ini: tampil "Pemesanan tidak tersedia" dan pesanan ditolak "Meja ini sedang tidak menerima pesanan".
- Hasil yang benar: pesanan masuk sebagai tagihan belum dibayar di meja itu, langsung muncul di Papan Pesanan bertanda "DARI MEJA" dan "BELUM BAYAR".
- Status QC: Ada temuan (WD-2, WD-9, WD-12, WD-16, WD-18). Dicek dan aman (`WarungDepanSanityTest`): tidak bisa memesan menu/pilihan milik warung lain, harga dan meja ditentukan server, batas jumlah berlaku, nama/catatan berisi HTML tampil sebagai teks biasa, QR diganti / meja nonaktif / paket turun langsung menolak. Scan QR dengan kamera HP: Perlu cek manual di perangkat.

### 16. Pesanan saya (status pesanan untuk pembeli)
- Lokasi: bagian bawah halaman `/m/{token}`; tombol "Pesanan saya" di kanan atas, muncul setelah ada pesanan.
- Siapa: pembeli yang memesan dari browser yang sama.
- Cara pakai:
  1. Setelah "Kirim pesanan", bagian "Pesanan saya" muncul.
  2. Terlihat "Belum dibayar" + jumlahnya, gambar QRIS warung (kalau ada), dan tiap pesanan dengan tanda "Belum bayar" / "Lunas" / "Dibatalkan" serta langkah "Diterima" → "Dimasak" → "Siap diantar" → "Selesai".
- Aturan: hanya pesanan yang dibuat dari browser itu (maksimal 20 terakhir), hanya untuk meja itu, hanya hari ini. Menyegarkan sendiri tiap 8 detik selama masih ada pesanan yang belum selesai/belum lunas.
- Hasil yang benar: pembeli hanya melihat pesanannya sendiri, dan statusnya mengikuti Papan Pesanan serta pembayaran di kasir.
- Status QC: Ada temuan (WD-3, WD-9, WD-18). Pembeli tidak bisa melihat pesanan orang lain atau meja lain: OK.

### 17. Kategori & pilihan menu
- Lokasi: `/menu/pilihan` — menu samping Katalog › "Pilihan menu".
- Siapa: owner, admin. Warung. Semua paket.
- Cara pakai:
  1. Bagian "Kategori": ketik di "Kategori baru, mis. Minuman" → "Tambah". Tiap kategori bisa diganti tampilannya "Biasa" / "Prasmanan", atau dihapus.
  2. Bagian "Grup pilihan": tekan "Grup baru" (atau "Buat grup pertama").
  3. Isi "Nama grup", pilih "Pilih 1" atau "Boleh banyak", centang "Wajib dipilih" bila perlu, isi "Maks." untuk grup boleh banyak.
  4. Di "Pilihan" tekan "Tambah pilihan", isi nama dan harga tambahan tiap pilihan. "Centang = tersedia. Hilangkan centang kalau sedang habis."
  5. Tekan "Simpan". Grup ditempelkan ke menu dari halaman Menu (di luar area ini).
- Aturan: nama kategori 2–60 huruf; nama grup 2–60 huruf; "Maks." 1–50; minimal satu pilihan ("Tambahkan minimal 1 pilihan."); harga pilihan angka 0 atau lebih. Hapus kategori: "Hapus kategori X? Menunya tetap ada, hanya tanpa kategori." Hapus grup: "Hapus grup ini? Menu yang memakainya tidak lagi punya pilihan ini."
- Hasil yang benar: grup dan pilihannya muncul di lembar pilihan kasir dan halaman QR; pilihan yang tidak dicentang tidak ditawarkan.
- Status QC: Ada temuan (WD-4, WD-18). Simpan/ubah/hapus grup dan kategori: OK (test bawaan `ModifierTest`).

### 18. Harga Ojol
- Lokasi: `/menu/ojol` — menu samping Katalog › "Harga ojol".
- Siapa: owner, admin. Warung. Semua paket.
- Cara pakai:
  1. Pada kartu kanal (GoFood / GrabFood / ShopeeFood) nyalakan "Aktif".
  2. Isi "Naik" (persen) dan pilih "Bulatkan harga per menu ke atas" (Kelipatan 100 / 500 / 1.000) → "Simpan". Muncul "Harga {kanal} disimpan".
  3. Di "Harga per menu" isi harga khusus bila harga di aplikasi ojol berbeda. "Kosongkan = ikut kenaikan persen (angka abu-abu)."
- Aturan: persen 0–100; pembulatan hanya 100/500/1.000; harga khusus maksimal Rp 10.000.000 (lebih dari itu ditolak di kotaknya), tersimpan saat kotaknya ditinggalkan dengan pemberitahuan; mengosongkan/0 menghapus harga khusus. Kalau belum ada kanal aktif: "Aktifkan minimal satu kanal ojol di atas."
- Hasil yang benar: tombol "Ojol" muncul di Kasir dan harga yang dipakai sama dengan yang tampil di halaman ini.
- Status QC: OK (test bawaan `ChannelPriceTest`). Hal kecil di WD-18.

## Temuan

<a id="wd-1"></a>

### WD-1 · Tinggi · Terbukti: Meja dinonaktifkan saat masih punya tagihan: tagihannya hilang dari "Meja & Tagihan"

> **Sudah diperbaiki 23 Desember 2026.** Ditolak kalau masih ada tagihan. Tagihan di meja yang telanjur nonaktif tampil di "Tagihan tanpa meja".

- Lokasi: `resources/views/components/fnb/⚡tables-manage.blade.php:146-150` (`toggle()` tanpa cek tagihan), `resources/views/components/fnb/⚡tables.blade.php:106` (hanya meja aktif yang ditampilkan) dan `:118` ("Tagihan tanpa meja" hanya untuk pesanan yang memang tanpa meja).
- Skenario: Meja 1 punya pesanan "Simpan, bayar nanti" Rp 12.000. Owner/admin buka "Atur denah", ketuk Meja 1, matikan sakelar "Meja dipakai" → meja langsung nonaktif, tanpa pertanyaan dan tanpa peringatan. Hasilnya di "Meja & tagihan": Meja 1 hilang dari denah dan daftar, tagihannya tidak muncul di "Tagihan tanpa meja", dan jendela tagihannya tidak bisa dibuka. Angka di menu "Meja & tagihan" tetap menghitung 1 tagihan, tapi tidak ada yang bisa diketuk. Seharusnya: menonaktifkan ditolak, sama seperti "Hapus meja ini" yang sudah benar menolak dengan "Masih ada tagihan belum dibayar di meja ini" — atau tagihannya tetap tampil.
- Dampak: tagihan tidak bisa dilunasi dari aplikasi sampai seseorang sadar harus mengaktifkan mejanya lagi. Selama itu penjualannya tidak masuk laporan dan tidak masuk uang shift. Halaman detail transaksinya pun hanya menyuruh "Terima pembayarannya di Meja & tagihan".
- Arah perbaikan: di `toggle()` tolak menonaktifkan meja yang masih punya tagihan terbuka (pakai cek yang sama dengan `delete()`), dan sebagai pengaman tampilkan tagihan milik meja nonaktif di "Tagihan tanpa meja".
- Bukti: `test_k1_meja_dinonaktifkan_saat_ada_tagihan_tagihannya_hilang_dari_halaman_meja` lulus.
- Cek ulang: terbukti di Chrome dan MySQL. Tagihan Rp 38.000 di Meja 2 hilang dari halaman setelah mejanya dinonaktifkan.

<a id="wd-2"></a>

### WD-2 · Tinggi · Terbukti: Halaman pesan dari meja menampilkan galat database mentah ke pembeli, termasuk harga modal menu

> **Sudah diperbaiki 23 Desember 2026.** Pembeli hanya melihat pesan umum, detailnya masuk log. Nomor mangkuk dibatasi 99.

- Lokasi: `resources/views/components/self-order/⚡menu.blade.php:72-76` (`catch (\RuntimeException)` ikut menangkap galat database, karena `QueryException` adalah turunan `RuntimeException`, lalu pesannya dikirim ke layar pembeli). Pemicu sengaja: `app/Services/SaleService.php:187` (`group_no` tidak dibatasi) + `database/migrations/2026_10_28_100000_add_fnb_phase1_tables.php:35` (kolomnya `unsignedSmallInteger`, maksimal 65.535).
- Skenario: siapa pun yang memegang QR meja membuka halaman pesan, lalu dari konsol browser memanggil `placeOrder` dengan satu baris menu berisi `group_no: 70000`. Di MySQL mode strict (sesuai `config/database.php:60`) penyimpanan baris pesanan ditolak "Out of range value". Pesan galat lengkap dikirim balik dan tampil merah di keranjang pembeli: nama koneksi, alamat dan port server database, nama database, perintah SQL, dan semua nilainya — termasuk `purchase_price` (harga modal) menu itu. Pesanannya tidak tersimpan, jadi pembatas "5 pesanan per 10 menit" tidak ikut menghitung dan cara ini bisa diulang untuk setiap menu. Tanpa niat jahat pun, galat database apa saja saat pembeli menekan "Kirim pesanan" (database sibuk/terputus) akan tampil mentah seperti itu. Seharusnya pembeli hanya melihat pesan umum, mis. "Pesanan gagal dikirim. Coba lagi atau panggil pelayan.", dan detailnya masuk log.
- Dampak: harga modal tiap menu (dan detail teknis server) bisa dibaca orang luar tanpa login; pembeli melihat tulisan teknis yang membingungkan.
- Arah perbaikan: di `placeOrder` tangkap `QueryException` lebih dulu (catat ke log, balas pesan umum) seperti yang sudah benar di `app/Http/Controllers/CashierSyncController.php:107-108`; batasi `group_no` (mis. 1–99). Pola `catch (\RuntimeException)` yang sama ada di `⚡tables.blade.php:77` dan `:93` (hanya terlihat staf, tetap sebaiknya dirapikan).
- Bukti: `test_k5_galat_database_ditampilkan_mentah_ke_pembeli_di_halaman_publik` lulus. Pesan yang diterima pembeli pada test: `SQLSTATE[23000]: … (Connection: sqlite, Database: :memory:, SQL: insert into "sale_items" ("sale_id", "product_id", "product_name", "purchase_price", …) values (1, 1, Mie Ayam, 7500, 12000, …))`. Yang TIDAK bisa dibuktikan di sini: bahwa MySQL benar-benar menolak angka 70000 — test berjalan di SQLite yang tidak punya batas angka, jadi penolakannya ditiru dengan trigger. Kalau test ini dijalankan di MySQL, trigger tiruan otomatis dilewati dan yang diuji perilaku MySQL asli.
- Cek ulang: terbukti di MySQL dari halaman pembeli tanpa login. Balasannya memuat alamat server database, nama database, nama menu, dan harga modalnya.

<a id="wd-3"></a>

### WD-3 · Sedang · Terbukti: Pesanan yang masih diproses hilang dari Papan Pesanan begitu ganti hari (tengah malam, dan pesanan kirim untuk besok)

> **Sudah diperbaiki 23 Desember 2026.** Papan Pesanan menampilkan pesanan yang belum selesai dari 18 jam terakhir (atau yang jadwal kirimnya dalam rentang itu), tidak lagi terpotong tengah malam. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `resources/views/components/fnb/⚡orders.blade.php:41` (dan `:50`), `app/Support/FloorPlan.php:86`, `resources/views/components/fnb/⚡tables.blade.php:103`, `resources/views/components/self-order/⚡status.blade.php:38`, angka di menu: `resources/views/components/layouts/app.blade.php:41`, `resources/views/components/layouts/cashier.blade.php:23`. Semuanya menyaring "tanggal dibuat = hari ini".
- Skenario A (warung buka lewat tengah malam): pesanan masuk 23.50 dan masih "Menunggu". Tepat 00.00 kartunya hilang dari Papan Pesanan (di database masih menunggu), meja yang tadinya "Pesanan diproses" berubah "Kosong", dan pembeli yang pesan lewat QR melihat "Pesanan saya" kosong padahal belum bayar.
- Skenario B (pesanan kirim): hari ini 15.00 kasir mencatat 20 nasi kotak dengan "Jadwal kirim" besok 10.00. Hari ini kartunya tampil dengan tulisan "Kirim …". Besok pagi papan kosong; pesanan itu hanya bisa ditemukan lewat riwayat transaksi di Laporan. Tidak ada halaman lain yang mendaftar pesanan kirim.
- Seharusnya: pesanan yang belum selesai tetap tampil sampai ditandai selesai (atau paling tidak sampai warung tutup), dan pesanan berjadwal tampil pada hari kirimnya. Catatan: saringan "hari ini" ini sengaja dibuat supaya pesanan kemarin yang lupa ditandai tidak menumpuk (komentar di kode), dan bagian Analisa Usaha sendiri sudah menganggap penjualan sebelum jam 05.00 sebagai lanjutan malam sebelumnya (`app/Support/BusinessAnalysis.php:48`) — jadi dua bagian aplikasi memakai aturan "hari" yang berbeda.
- Dampak: dapur warung malam kehilangan pesanan yang sedang dikerjakan tiap ganti hari; pesanan kirim bisa terlupa di hari kirimnya. Tagihan yang belum dibayar sendiri tidak hilang (tetap ada di "Meja & tagihan").
- Arah perbaikan: ganti saringan tanggal dengan jendela waktu (mis. pesanan belum selesai dalam 18–24 jam terakhir, atau sejak jam 05.00), dan untuk pesanan berjadwal pakai tanggal kirimnya.
- Bukti: `test_k2_…`, `test_k2b_…`, `test_k2c_…` lulus.

<a id="wd-4"></a>

### WD-4 · Sedang · Terbukti: Grup pilihan wajib yang semua pilihannya "tidak tersedia" membuat menunya tidak bisa dijual

> **Sudah diperbaiki 23 Desember 2026.** Pilihan yang sedang habis tidak lagi diwajibkan, jadi menunya tetap bisa dijual tanpa pilihan itu. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `app/Support/FnbMenu.php:48` (grup tanpa pilihan aktif disembunyikan dari kasir/QR) berlawanan dengan `app/Services/SaleService.php:515-519` (server tetap mewajibkan grup itu); form `resources/views/components/fnb/⚡menu-options.blade.php:87-101` tidak mewajibkan minimal satu pilihan tersedia.
- Skenario: grup "Level" (Wajib dipilih) ditempel ke "Mie Ayam". Owner membuka grup itu, menghilangkan semua centang pilihan (petunjuk di layar: "Hilangkan centang kalau sedang habis"), lalu "Simpan" → tersimpan tanpa peringatan. Di Kasir dan di halaman QR, Mie Ayam tampil biasa (tidak "HABIS", tidak ada lembar pilihan). Saat dibayar atau dikirim: "Level untuk Mie Ayam belum dipilih" — padahal tidak ada yang bisa dipilih. Seharusnya salah satu: grup wajib tanpa pilihan tersedia tidak diwajibkan, atau menunya ditandai tidak tersedia, atau form menolak disimpan.
- Dampak: semua menu yang memakai grup itu tidak bisa dijual dari kasir maupun QR sampai owner mencentang lagi, dan pesan errornya tidak menunjukkan sebabnya.
- Arah perbaikan: samakan aturan server dengan tampilan (lewati grup yang tidak punya pilihan aktif) atau tolak di form.
- Bukti: `test_k10_…` lulus.

<a id="wd-5"></a>

### WD-5 · Sedang · Terbukti: Transfer dan Kartu bisa dinyalakan di "Metode bayar", tapi tidak ada tombolnya di Kasir warung maupun di tagihan meja

> **Sudah diperbaiki 23 Desember 2026.** Metode yang dinyalakan muncul di Kasir warung dan tagihan meja, untuk semua paket. Tes: `tests/Feature/HutangWarungTest.php`.

- Lokasi: `resources/views/components/fnb/⚡cashier.blade.php:273-284` dan `:305-309` (hanya "Uang pas", "QRIS", "Tunai…"), `resources/views/components/fnb/⚡tables.blade.php:404-411` (sama). Pengaturannya: `resources/views/components/more/⚡payments.blade.php:125-126` ("Transfer bank / e-wallet", "Kartu debit / kredit … di warung") — halaman itu ada di menu warung (Penjualan › "Metode bayar").
- Skenario: owner warung menyalakan "Transfer bank / e-wallet" dan mengisi rekening, lalu membuka Kasir → pilihan bayar tetap hanya "Uang pas", "QRIS", "Tunai…". Pembeli yang transfer atau gesek kartu hanya bisa dicatat sebagai tunai atau QRIS. Seharusnya metode yang dinyalakan muncul di Kasir warung dan di jendela tagihan (server-nya sudah menerima `transfer`/`kartu`).
- Dampak: pengaturan tidak berpengaruh di warung; uang transfer/kartu tercatat sebagai tunai sehingga "uang tunai seharusnya" di shift lebih besar dari isi laci, dan laporan per metode bayar salah.
- Arah perbaikan: tampilkan tombol untuk setiap metode aktif (`PaymentMethods::enabled()`) di Kasir warung dan di tagihan meja, atau sembunyikan dua pilihan itu dari "Metode bayar" untuk warung.
- Bukti: jejak kode — tidak ada kata `transfer`/`kartu` di `⚡cashier.blade.php`, `⚡tables.blade.php`, maupun `resources/js/fnb-cart.js`; satu-satunya pengecekan metode di sana adalah `PaymentMethods::isEnabled(…, 'qris')`. Panduan di aplikasi juga menjanjikannya untuk warung: topik "Terima QRIS & transfer" (`app/Support/GuideTopics.php:246-249`) tampil untuk owner/admin warung dan menyuruh mengisi rekening "supaya kasir bisa menerima pembayaran non-tunai".

<a id="wd-6"></a>

### WD-6 · Sedang · Terbukti: Reservasi "Tentukan saat tamu datang" tidak bisa didudukkan dari tombol "Tamu datang"

> **Sudah diperbaiki 23 Desember 2026.** Tombol Tamu datang menawarkan daftar meja yang belum terisi, juga kalau meja yang dipesan masih dipakai tamu lain. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/fnb/⚡reservations.blade.php:103-106` dan `resources/views/components/fnb/⚡tables.blade.php:40-43` (memanggil `seat()` tanpa meja), padahal `app/Services/ReservationService.php:52-60` sudah menerima pilihan meja; pilihan di form: `⚡reservations.blade.php:297-298`.
- Skenario: reservasi Bu Rina disimpan dengan Meja = "Tentukan saat tamu datang". Saat tamu datang kasir menekan "Tamu datang" (halaman Reservasi) atau "Datang" (panel "Reservasi hari ini") → hanya muncul pesan "Pilih meja untuk tamu ini", tanpa pilihan meja apa pun. Jalan keluarnya tidak ditunjukkan: "Ubah" → pilih "Meja" → "Simpan perubahan" → baru "Tamu datang". Seharusnya tombol itu menawarkan daftar meja kosong.
- Dampak: alur yang dijanjikan nama pilihannya tidak ada; kasir kebingungan saat tamu sudah menunggu.
- Arah perbaikan: kalau reservasi belum punya meja, buka pemilih meja lalu teruskan ke `seat($r, $tableId)`.
- Bukti: `test_k7_…` lulus.

<a id="wd-7"></a>

### WD-7 · Sedang · Terbukti: Menu yang sama diketuk lagi ikut masuk ke baris yang sudah diberi catatan

> **Sudah diperbaiki 23 Desember 2026.** Menu yang sama tanpa catatan masuk ke baris baru. Dicek di Chrome.

- Lokasi: `resources/js/fnb-cart.js:165-169` (kunci baris dibuat dari catatan saat baris dibuat; catatan yang diketik belakangan lewat `x-model="l.note"` di `⚡cashier.blade.php:246` dan `self-order/⚡menu.blade.php:176` tidak mengubah kuncinya).
- Skenario: di Kasir ketuk "Es Teh" (menu tanpa pilihan), tekan "Catatan" di barisnya, ketik "tanpa gula". Lalu ketuk "Es Teh" sekali lagi untuk es teh biasa → tidak jadi baris baru; baris tadi menjadi 2× Es Teh "tanpa gula". Dapur menerima 2 es teh tanpa gula. Sama persis di halaman pesan dari meja. Seharusnya es teh kedua jadi baris sendiri tanpa catatan. (Menu yang punya pilihan tidak kena, karena catatannya diisi di lembar pilihan sebelum masuk keranjang.)
- Dampak: dapur membuat pesanan yang salah; untuk menu tanpa pilihan tidak ada cara membuat "1 tanpa gula + 1 biasa" selain menulisnya di catatan.
- Arah perbaikan: saat mencari baris yang sama, bandingkan catatan baris saat ini (bukan kunci lama), atau perbarui kunci ketika catatan berubah.
- Bukti: `cart-check.mjs` → `[K11 kasir] jumlah baris = 1; baris 1 = 2x Es Teh "tanpa gula"` (dan sama untuk "pesan dari meja"); pembanding menu berpilihan = 2 baris.

<a id="wd-8"></a>

### WD-8 · Sedang · Terbukti: "Susun otomatis" menumpuk meja kalau satu area berisi lebih dari 12 meja

> **Sudah diperbaiki 23 Desember 2026.** Denah memanjang ke bawah kalau mejanya banyak, jadi "Susun otomatis" tidak menumpuk meja. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `app/Support/FloorPlan.php:64-70` (baris baru terus turun, lalu di baris 69 dijepit ke tepi bawah kanvas).
- Skenario: owner menambah 19 meja sekaligus (form mengizinkan sampai 50) sehingga area "Utama" berisi 20 meja, tanpa menyeret satu pun. Susunan otomatis memuat 4 meja per baris: baris ke-4 (Meja 13–16) menimpa sebagian baris ke-3 (Meja 9–12), dan baris ke-5 (Meja 17–20) jatuh persis di posisi Meja 13–16. Di denah "Meja & tagihan" Meja 13–16 tertutup Meja 17–20 dan tidak bisa diketuk (harus pindah ke tampilan "Daftar"). Seharusnya meja tidak pernah bertumpuk.
- Dampak: denah tidak bisa dipakai apa adanya untuk warung dengan banyak meja; meja yang tertutup mudah terlewat sampai owner menyeretnya satu per satu.
- Arah perbaikan: hitung jumlah baris lebih dulu lalu rapatkan/skalakan, atau tinggikan kanvas mengikuti jumlah baris.
- Bukti: `test_k6_…` lulus (posisi Meja 13 = Meja 17, 14 = 18, 15 = 19, 16 = 20).

<a id="wd-9"></a>

### WD-9 · Sedang · Terbukti: Pembeli tetap diarahkan bayar lewat QRIS walau QRIS sudah dimatikan

> **Sudah diperbaiki 23 Desember 2026.** Gambar dan kalimat QRIS hanya tampil kalau QRIS dinyalakan. Kartu QR meja yang sudah dicetak tidak ikut berubah. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/self-order/⚡status.blade.php:44` dan `:67-70` (gambar QRIS tampil asal filenya ada), teks tetap di `resources/views/components/self-order/⚡menu.blade.php:198` dan kartu QR `resources/views/fnb/table-qr.blade.php:39`.
- Skenario: owner mematikan QRIS di "Metode bayar" (gambar QRIS lama masih tersimpan). Pembeli pesan dari meja → "Pesanan saya" menampilkan "Bayar di kasir, atau scan QRIS di bawah…" lengkap dengan gambar QRIS lama. Pembeli membayar ke QRIS itu. Di kasir tombol "QRIS" sudah tidak ada dan server menolak metode itu ("Metode bayar QRIS belum diaktifkan di toko ini"), jadi pembayarannya hanya bisa dicatat sebagai tunai. Seharusnya gambar dan ajakan QRIS hanya muncul kalau QRIS aktif.
- Dampak: uang bisa masuk ke QRIS yang sudah tidak dipakai/dipantau; pencatatan metode bayar jadi salah.
- Arah perbaikan: cek `PaymentMethods::isEnabled($tenant, 'qris')` sebelum menampilkan gambar dan kalimat QRIS; sesuaikan teks di keranjang pembeli dan di kartu QR.
- Bukti: `test_k12_…` lulus.

<a id="wd-16"></a>

### WD-16 · Sedang · Dugaan: Pesanan dari meja bisa tersimpan dua kali kalau jawaban server tidak sampai ke HP pembeli

> **Sudah diperbaiki 23 Desember 2026.** Pesanan dari meja punya ID, jadi kiriman ulang tetap satu pesanan. Kalau isinya sudah diubah, pembeli diberi tahu bahwa pesanan sebelumnya sudah masuk.

- Lokasi: `resources/js/fnb-cart.js` fungsi `submit()` di `selfOrderCart` (baris 409-427: kalau permintaan gagal, tampil "Koneksi bermasalah. Coba lagi." dan keranjang dibiarkan utuh), `resources/views/components/self-order/⚡menu.blade.php:59-85` dan `app/Services/OrderService.php:43-50` (tidak ada ID unik per kiriman; jalur kasir punya `client_uuid`, jalur ini tidak).
- Skenario: sinyal pembeli lemah. Ia menekan "Kirim pesanan"; pesanan sampai dan tersimpan di server, tapi jawabannya tidak sampai ke HP. Layar menampilkan "Koneksi bermasalah. Coba lagi." dengan keranjang masih penuh. Pembeli menekan "Kirim pesanan" lagi → pesanan kedua yang persis sama ikut tersimpan. Dapur menerima dua kartu, tagihan meja jadi dua kali lipat. Seharusnya kiriman ulang dikenali sebagai pesanan yang sama (seperti di kasir).
- Dampak: makanan dibuat dobel dan tagihan dobel; baru ketahuan saat pembeli melihat "Pesanan saya" atau saat membayar.
- Arah perbaikan: kirim ID unik dari keranjang pembeli tiap kali "Kirim pesanan" pertama ditekan dan teruskan sebagai `client_uuid` ke `checkout()` (mekanismenya sudah ada).
- Bukti: sisi server dibuktikan `test_k16_pesanan_dari_meja_yang_dikirim_ulang_tersimpan_dua_kali` (dua kiriman sama → dua tagihan, total Rp 52.000). Sisi browser hanya dibaca dari kode: Livewire menolak promise saat jaringan gagal (`vendor/livewire/livewire/dist/livewire.esm.js` `invokeOnFailure` → `rejectActionPromises`), lalu `submit()` masuk ke `catch`. Yang TIDAK diuji: kejadian nyata "permintaan sampai tapi jawaban hilang" di HP dengan sinyal lemah.

<a id="wd-19"></a>

### WD-19 · Sedang · Terbukti: Meja tetap "Terisi · Pesanan diproses" sampai ganti hari kalau Papan Pesanan tidak dipakai

> **Sudah diperbaiki 23 Desember 2026.** Meja kosong sendiri 3 jam setelah pesanannya dibayar, dan ada tombol "Tamu selesai · meja kosong" di layar Meja. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `app/Support/FloorPlan.php:86` dan `:106` (meja dianggap terisi selama ada pesanan hari ini yang belum ditandai "Sudah diantar"), `resources/views/components/fnb/⚡tables.blade.php:103,113`.
- Skenario: warung memakai Kasir + denah, tapi tidak pernah membuka Papan Pesanan (aplikasi sendiri mengakui pola ini: angka di menu "Papan pesanan" sengaja tidak menghitung pesanan kasir — komentar di `layouts/app.blade.php:39-40`). Jam 09.00 tamu Meja 1 pesan dan langsung bayar lunas, 09.30 pulang. Jam 15.00 Meja 1 masih kuning "Terisi · Pesanan diproses", padahal tidak ada tagihan dan tidak ada tamu. Di jendela detail meja tidak ada tombol untuk mengosongkannya; satu-satunya cara adalah membuka Papan Pesanan dan menekan "Mulai masak" → "Siap" → "Sudah diantar" untuk tiap pesanan. Menjelang sore hampir semua meja kuning. Seharusnya status ini punya batas waktu (tamu reservasi yang duduk saja dianggap pulang setelah 3 jam — `FloorPlan.php:88-90`) atau ada tombol "meja kosong".
- Dampak: warna denah tidak bisa dipercaya untuk warung yang tidak memakai papan dapur; tombol "Reservasi meja ini" juga hilang dari meja yang dianggap terisi.
- Arah perbaikan: beri batas waktu (mis. 2–3 jam sejak pesanan terakhir) atau tombol "Tamu selesai · meja kosong" yang sekaligus menandai pesanan meja itu selesai.
- Bukti: `test_k18_meja_tetap_terisi_seharian_kalau_papan_pesanan_tidak_dipakai` lulus.

<a id="wd-10"></a>

### WD-10 · Rendah · Terbukti: Hapus atau nonaktifkan meja yang punya reservasi mendatang tidak diberi peringatan

> **Sudah diperbaiki 25 Desember 2026.** Sebelum meja dihapus atau dinonaktifkan, konfirmasinya menyebut nama tamu dan jam reservasinya. Sesudahnya ada pemberitahuan berapa reservasi yang perlu dipilihkan meja lagi. Kalau mejanya sudah tidak dipakai, "Tamu datang" menampilkan "Meja ini sudah tidak dipakai. Pilih meja lain." beserta pilihan mejanya. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡tables-manage.blade.php:146-150` dan `:158-171`.
- Skenario: Meja 1 sudah direservasi Bu Rina besok 19.00. Owner menekan "Hapus meja ini" → konfirmasinya hanya menyebut "Riwayat transaksinya tetap tersimpan." → "Meja dihapus"; reservasi Bu Rina diam-diam berubah jadi "meja belum dipilih". Kalau mejanya hanya dinonaktifkan, reservasinya tetap menunjuk meja itu dan saat tamu datang ditolak "Meja tidak ditemukan". Seharusnya ada peringatan bahwa meja itu punya reservasi.
- Dampak: tamu datang tanpa meja; digabung temuan WD-6, kasir harus "Ubah" reservasinya dulu.
- Arah perbaikan: sebelum hapus/nonaktif, cek reservasi "Akan datang" di meja itu dan sebutkan di konfirmasi.
- Bukti: `test_k14_…` lulus.

<a id="wd-11"></a>

### WD-11 · Rendah · Terbukti: Setelah "Batalkan" pesanan terakhir, jendela tagihan meja itu muncul sendiri saat pesanan baru masuk

> **Sudah diperbaiki 25 Desember 2026.** Begitu tagihan yang terbuka tidak punya pesanan lagi, pilihannya dilupakan, termasuk kalau dilunasi dari HP lain. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡tables.blade.php:88-98` (`cancel()` tidak mengosongkan `$bill`; bandingkan `pay()` di baris 83).
- Skenario: kasir membuka tagihan Meja 1, membatalkan satu-satunya pesanan → jendela tertutup. Kasir tetap di halaman itu. Beberapa menit kemudian pembeli di Meja 1 memesan lewat QR → pada penyegaran otomatis berikutnya (15 detik) jendela tagihan Meja 1 terbuka sendiri menutupi layar. Seharusnya tidak terbuka sendiri (setelah bayar memang tidak).
- Dampak: mengagetkan; bisa salah tekan "Uang pas" pada tagihan yang tidak sengaja terbuka.
- Arah perbaikan: kosongkan `$this->bill` di `cancel()` kalau tagihannya sudah tidak punya pesanan.
- Bukti: `test_k3_…` dan pembandingnya lulus.

<a id="wd-12"></a>

### WD-12 · Rendah · Terbukti: Pesanan dari meja tercatat atas nama akun yang sedang login di browser pembeli

> **Sudah diperbaiki 25 Desember 2026.** Pesanan dari meja selalu tersimpan tanpa kasir, juga di riwayat stok barang dan bahan. Kasirnya terisi saat uangnya diterima. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `app/Services/SaleService.php:240` (`'user_id' => Auth::id()`), dipanggil dari halaman publik `self-order/⚡menu.blade.php:73`.
- Skenario: pemilik usaha lain yang juga pengguna Tosellba makan di warung A dan scan QR dari HP yang masih login → pesanan di warung A tersimpan dengan `user_id` orang itu (akun dari usaha lain). Pesanan tamu biasa `user_id`-nya kosong, lalu diisi kasir yang menerima uang; yang ini tidak diisi ulang. Sama kalau owner/kasir warung A sendiri mencoba QR dari HP-nya: pesanan tercatat sebagai dibuat akun itu.
- Dampak: kolom kasir pada transaksi itu menunjuk orang yang bukan kasir (bisa orang luar); uang shift tidak terpengaruh karena memakai penerima pembayaran.
- Arah perbaikan: untuk sumber `self_order` selalu simpan `user_id` kosong.
- Bukti: `test_k4_…` lulus.

<a id="wd-13"></a>

### WD-13 · Rendah · Terbukti: Jam bawaan form reservasi bisa di luar daftar jam

> **Sudah diperbaiki 25 Desember 2026.** Jam bawaan selalu salah satu jam di daftar. Lewat dari jam 23.00, form terisi besok jam 07:00. Reservasi lama di luar daftar, misalnya 06:15, tetap menampilkan jamnya saat diubah. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡reservations.blade.php:49` (jam berikutnya dibulatkan) vs daftar jam 07:00–23:30 di `:133-138`.
- Skenario: jam 23.10 kasir menekan "Tambah reservasi" → kolom "Jam" tampak kosong (nilai bawaannya "00:00", tidak ada di daftar), tanggal terisi hari ini. Kalau langsung "Simpan reservasi": "Jam reservasi sudah lewat." Jam 05.30 nilai bawaannya "06:00": kolom "Jam" tampak kosong tetapi reservasi tersimpan untuk 06.00 hari itu. Seharusnya nilai bawaan selalu salah satu jam di daftar (mis. jam buka berikutnya).
- Dampak: membingungkan; bisa tersimpan di jam yang tidak pernah dilihat kasir.
- Arah perbaikan: jepit nilai bawaan ke dalam daftar jam (dan geser tanggal ke besok kalau sudah lewat 23.30).
- Bukti: `test_k8_…` dan `test_k8b_…` lulus.

<a id="wd-14"></a>

### WD-14 · Rendah · Terbukti: Member yang sudah dipilih ikut terbawa ke pesanan ojol tanpa terlihat

> **Sudah diperbaiki 25 Desember 2026.** Memilih kanal ojol melepas pelanggan dari pesanan, dengan pemberitahuan yang menyebut namanya. Dicek di browser, lebar 360 dan 1366 px.

- Lokasi: `resources/js/fnb-cart.js:108-115` (`setChannel` tidak melepas member), `:335` (member tetap dikirim), `resources/views/components/fnb/⚡cashier.blade.php:146` (blok member disembunyikan di mode Ojol).
- Skenario: kasir memilih member Bu Rina, lalu menekan "Ojol" → blok member hilang dari layar (tidak bisa "Lepas"), tapi membernya masih menempel. "Simpan pesanan GoFood" → Bu Rina mendapat poin dari pesanan ojol, dan layar berhasil menampilkan "+N poin member". Seharusnya member dilepas saat pindah ke Ojol, atau tetap terlihat.
- Dampak: poin diberikan ke orang yang salah untuk pesanan ojol.
- Arah perbaikan: lepas member di `setChannel()` saat kanal dipilih, atau jangan sembunyikan bloknya.
- Bukti: `cart-check.mjs` → `[K13] … member masih = {"id":77,…}` dan `test_k13_…` lulus (pesanan ojol dengan member memberi poin).

<a id="wd-15"></a>

### WD-15 · Rendah · Terbukti: "Tambah {n} meja" bisa gagal (halaman error) di MySQL kalau sudah ada meja bernama "meja 1" huruf kecil

> **Sudah diperbaiki 24 Desember 2026.** Nama meja dibandingkan tanpa membedakan huruf besar dan kecil, nomor yang sudah ada dilewati, dan jumlah meja yang diminta selalu jadi. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: `resources/views/components/fnb/⚡tables-manage.blade.php:59-72` (membandingkan nama dengan membedakan huruf besar/kecil dan tanpa validasi unik), indeks unik `tenant_id + name` di tabel `fnb_dining_tables`.
- Skenario: owner pernah menambah meja dengan mengetik "meja 1" (huruf kecil). Lalu menekan "Tambah 3 meja" → kode menganggap belum ada "Meja N" dan mencoba membuat "Meja 1". Di MySQL (collation `utf8mb4_unicode_ci`, tidak membedakan huruf besar/kecil) itu dianggap nama kembar → galat database → halaman error. Seharusnya dilanjutkan ke nomor berikutnya atau ditolak dengan pesan biasa.
- Dampak: tombol tambah sekaligus tidak bisa dipakai di warung itu.
- Arah perbaikan: bandingkan nama tanpa membedakan huruf besar/kecil dan lewati yang sudah ada.
- Bukti: jejak kode saja. Tidak bisa dibuktikan di SQLite (indeks uniknya membedakan huruf). `test_k9_…` sudah disiapkan: dilewati di SQLite, dan di MySQL akan lulus kalau dugaan ini benar.
- Cek ulang: terbukti di MySQL. Kalau meja bernomor terbesar ditulis huruf kecil ("meja 13"), "Tambah 5 meja" gagal dengan error 500.

<a id="wd-17"></a>

### WD-17 · Rendah · Terbukti: Di kategori Prasmanan, isian yang ditambahkan lewat "Cari menu…" masuk ke luar mangkuk

> **Sudah diperbaiki 25 Desember 2026.** Menu dari kategori prasmanan selalu masuk ke mangkuk yang sedang aktif, juga saat ditemukan lewat pencarian. Selama mencari ditulis "Isian prasmanan masuk ke Mangkuk N". Dicek di browser, lebar 360 dan 1366 px.

- Lokasi: `resources/js/fnb-cart.js:76-78` (`isPrasmanan` jadi salah begitu kotak cari terisi) dan `tap()` / `openSheet()` (mangkuk hanya dipakai kalau `isPrasmanan`).
- Skenario: kasir sedang mengisi "Mangkuk 2" di kategori Prasmanan, lalu mencari "sosis" lewat "Cari menu…" dan mengetuk hasilnya → Sosis masuk pesanan tanpa mangkuk (di keranjang dan di kartu dapur tampil di luar "Mangkuk 1/2"). Seharusnya isian dari kategori prasmanan tetap masuk ke mangkuk yang sedang aktif.
- Dampak: dapur tidak tahu isian itu untuk mangkuk yang mana.
- Arah perbaikan: saat mencari, tetap pakai mangkuk aktif untuk menu yang kategorinya prasmanan.
- Bukti: `cart-check.mjs` → `[K17] mangkuk aktif = 2; baris = [{"name":"Bakso","group_no":2},{"name":"Sosis","group_no":null}]`.

<a id="wd-18"></a>

### WD-18 · Rendah · Terbukti: Kumpulan hal kecil: kata-kata dan tampilan yang kurang pas

> **Sudah diperbaiki 25 Desember 2026.** Dua belas butirnya sudah dikerjakan; tombol uang cepat dan kategori bernama sama sudah lebih dulu dibetulkan di kelompok sebelumnya. Yang baru: "Kasir" di tombol tengah untuk warung, "Pesanan saya" muncul setelah ada pesanan, nama grup di tombol racikan, tanda tersimpan di Harga Ojol, tombol "Kembalikan" untuk reservasi dan Papan Pesanan, pemberitahuan dan bunyi saat ada pesanan dari meja, tombol buka/tutup pesan dari meja, area baru langsung bisa dipilih, dan keranjang pembeli tidak hilang saat halaman dimuat ulang. Bunyinya belum didengarkan di HP sungguhan. Tes: `tests/Feature/WarungRapiTest.php`.

Semua dibaca langsung dari kode/Blade (jalurnya tunggal, tidak perlu test).
- "Jual" vs "Kasir": di HP tombol tengah bawah bertulis "Jual" (`resources/views/partials/bottom-nav.blade.php:9`), padahal untuk warung menu samping dan judul halamannya "Kasir" (`app/Support/AppNav.php:32`). Arah: pakai "Kasir" untuk warung.
- Tombol "Pesanan saya" di halaman pembeli selalu tampil (`self-order/⚡menu.blade.php:122`), tapi sebelum ada pesanan bagian tujuannya kosong (`self-order/⚡status.blade.php:58`), jadi ditekan tidak terjadi apa-apa. Arah: sembunyikan sampai ada pesanan, atau tampilkan "Belum ada pesanan".
- Tulisan "Pilih level & kuah" pada racikan dasar prasmanan adalah teks tetap (`resources/views/partials/fnb/menu.blade.php:67`), walau grup pilihannya bernama lain (mis. "Ukuran"). Arah: pakai nama grupnya.
- Tombol uang cepat "20rb / 50rb / 100rb" mengisi `max(tombol, total)` (`⚡cashier.blade.php` jendela "Bayar tunai", `⚡tables.blade.php:416`): untuk total Rp 75.000 tombol "20rb" dan "50rb" sama-sama mengisi 75.000. Arah: sembunyikan tombol yang lebih kecil dari total.
- "Harga per menu" di Harga Ojol tersimpan saat kotak ditinggalkan tanpa tanda apa pun, dan angka di atas Rp 10.000.000 diam-diam dipotong (`⚡channel-prices.blade.php:42-53`). Arah: beri tanda "tersimpan".
- Kategori boleh bernama sama (`⚡menu-options.blade.php:31` tanpa aturan unik) → bisa muncul dua tab "Minuman" di kasir.
- "Lainnya" › "Batalkan" / "Tidak datang" pada reservasi langsung berlaku tanpa konfirmasi dan tidak bisa dikembalikan (`⚡reservations.blade.php:237-238`, `app/Services/ReservationService.php:74`); salah tekan = harus buat reservasi baru.
- Papan Pesanan: setelah "Sudah diantar" kartu tidak bisa dikembalikan (salah tekan tidak bisa dibetulkan; `app/Services/OrderService.php:79`), sedangkan kolom lain bisa diseret mundur.
- Pesanan baru dari meja tidak memberi tanda atau suara. Angka di menu "Papan pesanan" / "Meja & tagihan" hanya dihitung saat halaman dimuat (`layouts/app.blade.php:41-42`), jadi kasir yang sedang di halaman "Kasir" tidak tahu ada pesanan masuk sampai pindah halaman.
- Tidak ada sakelar "tutup" untuk pesan dari meja selain menonaktifkan meja satu per satu atau "Ganti QR": QR (atau fotonya) tetap bisa dipakai memesan kapan saja, termasuk saat warung tutup.
- Area baru tidak bisa langsung diisi dengan meja lama: area hanya "ada" kalau sudah punya meja (`⚡tables-manage.blade.php:74-83`, `:175-180`), jadi setelah "+ Area" lalu kembali ke area lama, nama area baru hilang dari pilihan "Area" di panel "Ubah meja". Owner harus membuat satu meja baru di area itu dulu, baru memindahkan meja lama.
- Halaman pembeli yang dibiarkan terbuka lebih dari 8 jam: saat "Kirim pesanan" muncul jendela "Sesi Anda sudah habis" dengan tombol "Masuk lagi" ke halaman login staf (`layouts/base.blade.php:52-83`) — tidak cocok untuk pembeli, dan "Coba lagi" mengosongkan keranjangnya.

## Belum dicek

- Semua yang butuh perangkat sungguhan: cetak struk ke printer Bluetooth/RawBT dari layar "Transaksi Berhasil"; scan QR meja dengan kamera HP dan hasil cetak kartunya; kasir saat internet putus di HP (mode pesawat, sinyal lemah, salinan halaman oleh service worker, antrean "Belum terkirim"); seret meja di "Atur Meja & Denah" dan seret kartu di Papan Pesanan pada layar sentuh; tekan-lama isian prasmanan; tampilan denah di layar kecil.
- Tampilan tiap halaman tidak dibuka di browser. Yang dicek: kode Blade/JS dibaca penuh, komponen dijalankan lewat test, dan logika keranjang dijalankan lewat Node.
- MySQL: seluruh test saya berjalan di SQLite. Dua hal yang bergantung pada MySQL (pemicu sengaja di temuan WD-2 dan temuan WD-15) belum dibuktikan; test-nya sudah disiapkan untuk dijalankan di MySQL (`test_k5_…` otomatis melewati trigger tiruan, `test_k9_…` hanya berjalan di MySQL).
- Kejadian yang benar-benar bersamaan: dua kasir menekan bayar pada detik yang sama (di kode sudah memakai kunci baris + cek ulang status, tapi SQLite tidak punya kunci baris, jadi hanya diuji berurutan); dua pesanan masuk bersamaan sehingga nomor invoice bentrok (kode mengulang sampai 3 kali); dua staf menyimpan reservasi meja yang sama bersamaan (tidak ada kunci di `ReservationService::save`).
- Sisi browser temuan WD-16 (jawaban server hilang di jalan) tidak diuji di HP.
- Pembatas "5 pesanan per 10 menit" memakai alamat internet pembeli. Kalau server berada di belakang Cloudflare/proxy tanpa `TRUSTED_PROXIES`, semua pembeli terbaca dari satu alamat; pengaturan server produksi tidak saya lihat.
- Beban: permintaan pesan dari meja yang gagal tidak ikut dihitung pembatas dan `throttle` rute tidak berlaku untuk permintaan Livewire; tidak diuji seberapa berat kalau dibanjiri.
- Kecocokan teks Panduan (`app/Support/GuideTopics.php`) dengan alur nyata hanya dicek untuk topik pembayaran (lihat temuan WD-5), tidak semua topik.
- Kasir yang sengaja mengubah data dari konsol browser (mis. memundurkan jam transaksi offline) tidak diuji.

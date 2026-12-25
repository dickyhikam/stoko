# Dapur warung: bahan, resep, belanja, gudang, hitung sisa

[← Ringkasan QC](README.md)

22 fitur · 23 temuan (2 Tinggi, 9 Sedang, 12 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Daftar bahan (tambah, ubah, hapus)
- Lokasi: `/bahan` (tab "Bahan") — menu Stok → "Bahan & resep"
- Siapa: owner dan admin; usaha jenis warung/F&B; semua paket (termasuk Gratis)
- Cara pakai:
  1. Buka "Bahan & resep". Tab "Bahan" terbuka lebih dulu.
  2. Tekan "+ Bahan". Di jendela "Tambah bahan" bisa memilih dari "Pilih dari daftar umum" (atau "Lainnya…") supaya satuan, isi, harga perkiraan dan takarannya terisi sendiri.
  3. Isi "Nama bahan", "Satuan" (gram / ml / pcs), "Isi 1 kemasan", "Harga 1 kemasan".
  4. Kalau mau, isi "Takaran dapur (opsional)" (lihat fitur 2), "Ingatkan kalau stok ≤", dan "Stok sekarang" (hanya muncul saat menambah).
  5. Tekan "Simpan". Untuk mengubah, ketuk nama bahan di daftar; untuk menghapus, buka bahannya lalu "Hapus".
- Aturan: nama wajib, maksimal 80 huruf, tidak boleh sama dengan bahan/kemasan lain di usaha yang sama ("… sudah digunakan."); isi kemasan wajib, minimal 1; tidak ada batas atas untuk isi/harga/stok (temuan DP-22); mengganti "Satuan" mengosongkan daftar takaran; kalau memilih dari daftar umum muncul catatan "Angka ini perkiraan umum. Sesuaikan isi dan harganya dengan yang biasa Anda beli."; hapus meminta konfirmasi "Hapus bahan ini? Baris resep yang memakainya ikut terhapus."
- Hasil yang benar: toast "Bahan disimpan"; bahan muncul di daftar dengan harga per satuan (mis. "Rp 17/gram"), jumlah menu yang memakainya, dan stoknya; stok awal tercatat di tab "Riwayat" dengan catatan "Stok awal"; mengubah harga/isi langsung mengubah HPP semua menu yang memakainya; setelah hapus muncul toast "Sudah dihapus".
- Status QC: Ada temuan (DP-1, DP-22, DP-23)

### 2. Takaran dapur (sdm, gelas, centong, dst.)
- Lokasi: `/bahan` → jendela tambah/ubah bahan → bagian "Takaran dapur (opsional)"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Buka bahan (atau "+ Bahan").
  2. Di "Takaran dapur (opsional)" tekan salah satu saran (mis. "+ sdm") atau "+ takaran lain".
  3. Isi nama takaran dan SALAH SATU dari dua kolom: "isinya (gram/ml/pcs)" atau "1 kemasan jadi" berapa takaran. Kolom satunya terhitung sendiri.
  4. "Simpan".
- Aturan: maksimal 12 takaran per bahan; nama wajib, maksimal 30 huruf, tidak boleh kembar ("Takaran ini sudah ada."), tidak boleh sama dengan nama satuan ("Nama ini sudah jadi satuan bahan."); isi harus lebih dari 0 ("Isi takaran harus lebih dari 0."); isi dibulatkan 2 angka di belakang koma.
- Hasil yang benar: di daftar bahan tampil mis. "1 sdm = 13 gram"; di resep takaran itu bisa dipilih sehingga resep ditulis "2 sdm"; stok juga ditampilkan dalam takaran; mengubah isi takaran menghitung ulang semua resep yang memakainya dan HPP-nya.
- Status QC: Ada temuan (DP-21)

### 3. Kemasan (cup, box, kertas nasi, kresek)
- Lokasi: `/bahan?tab=kemasan` — "Bahan & resep" → tab "Kemasan"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Buka tab "Kemasan", tekan "+ Kemasan".
  2. Pilih dari daftar umum atau isi "Nama kemasan", "Isi 1 pak", "Harga 1 pak", "Ingatkan kalau stok ≤", "Stok sekarang".
  3. "Simpan". Pasang kemasan ke menu lewat tab "Resep & HPP" (fitur 8) atau ke tiap pesanan bungkus (fitur 4).
- Aturan: sama seperti bahan (nama tidak boleh kembar dengan bahan maupun kemasan lain).
- Hasil yang benar: toast "Kemasan disimpan"; di daftar tampil harga per pcs dan keterangan "N menu", "tiap pesanan bungkus", atau "belum dipakai".
- Status QC: OK (catatan hapus kemasan: DP-1 dan DP-15)

### 4. Kemasan "Tiap pesanan bungkus"
- Lokasi: `/bahan?tab=kemasan` → kotak "Tiap pesanan bungkus" di bawah daftar kemasan
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Tekan "+ Tambah", pilih kemasan di "Pilih kemasan", isi "Jumlah" (pcs).
  2. Tekan "Simpan".
  3. Untuk membuang, tekan tombol hapus di barisnya, lalu "Simpan".
- Aturan: dipakai sekali per pesanan bungkus, berapa pun isinya; stoknya berkurang tetapi biayanya TIDAK masuk HPP menu (tertulis di layar); kalau belum ada kemasan muncul "Tambahkan kemasannya dulu di atas."
- Hasil yang benar: toast "Kemasan per pesanan disimpan"; setiap penjualan bungkus memotong stok kemasan itu sekali saja.
- Status QC: Ada temuan (DP-15)

### 5. Tambah stok cepat ("+ Stok")
- Lokasi: `/bahan` → tombol "+ Stok" di baris bahan/kemasan
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Tekan "+ Stok". Jendela "Tambah stok · <nama>" menampilkan "Stok sekarang".
  2. Isi "Jumlah dibeli" dan pilih satuannya: kemasan/pak, satuan dasar (gram/ml/pcs), atau takaran dapur.
  3. Kalau harga berubah, isi "Total harga beli (opsional)".
  4. "Simpan".
- Aturan: jumlah boleh "2", "0,5", "1/2", "1 1/2", "½"; harus ada angkanya ("Isi jumlahnya dengan angka."); terlalu besar ditolak ("Jumlahnya terlalu besar."); bila mode gudang menyala, stok masuk GUDANG; harga bahan hanya berubah kalau total harga diisi.
- Hasil yang benar: toast "Stok <nama> diperbarui"; stok bertambah; riwayat mencatat "Belanja bahan"; kalau harga diisi, harga per kemasan dan HPP menu ikut berubah. Catatan: belanja lewat tombol ini tidak masuk daftar "Belanja Bahan".
- Status QC: Ada temuan (DP-4, DP-12)

### 6. Hitung ulang stok satu bahan ("Hitung")
- Lokasi: `/bahan` → tombol "Hitung" di baris bahan/kemasan
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Tekan "Hitung". Jendela "Hitung ulang · <nama>".
  2. Isi "Jumlah yang ada sekarang" dan pilih satuannya.
  3. "Simpan".
- Aturan: sama dengan "+ Stok" untuk cara menulis angka; hanya mengubah stok DAPUR (bukan gudang); tidak mengubah harga.
- Hasil yang benar: stok dapur jadi persis angka yang diisi; riwayat mencatat selisihnya dengan catatan "Hitung ulang stok"; toast "Stok <nama> diperbarui".
- Status QC: Ada temuan (DP-11, DP-12)

### 7. Resep & HPP per menu
- Lokasi: `/bahan?tab=resep` — "Bahan & resep" → tab "Resep & HPP"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Buka tab "Resep & HPP". Tiap menu menampilkan isi resepnya atau "Belum ada resep", serta "HPP … · jual … · untung …%".
  2. Ketuk menu. Di jendela "Resep · <menu>", bagian "Bahan untuk 1 porsi": pilih bahan di "Pilih bahan", isi "Jumlah", pilih takaran (takaran dapur atau satuan dasar).
  3. "+ Bahan" untuk menambah baris; tombol hapus untuk membuang baris.
  4. Lihat "HPP per porsi" (dengan persen untung), "Kalau dibungkus", dan "Stok bahan cukup untuk ± N porsi" di bawah.
  5. Tekan "Simpan resep".
- Aturan: jumlah boleh pecahan ("0,5", "1/2", "½"); baris kosong dilewati, baris yang baru terisi sebagian ditolak dengan pesan di barisnya; satu bahan hanya sekali per menu; jumlah disimpan dalam satuan dasar bulat, minimal 1 (lihat DP-6 untuk pcs); HPP = jumlah × harga per satuan bahan; menu yang punya resep HPP-nya dihitung dari resep dan menggantikan modal isian sendiri.
- Hasil yang benar: toast "Resep disimpan · HPP Rp X"; modal menu (harga beli) berubah jadi HPP itu; persen untung di daftar ikut berubah; kalau semua baris dihapus toast "Resep dikosongkan".
- Status QC: Ada temuan (DP-5, DP-6, DP-12, DP-14, DP-20, DP-23)

### 8. Kemasan di resep ("Selalu" / "Saat dibungkus")
- Lokasi: `/bahan?tab=resep` → jendela resep → bagian "Kemasan"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Di jendela resep tekan "+ Kemasan".
  2. Pilih di "Pilih kemasan", isi "Jumlah" (pcs).
  3. Pilih "Saat dibungkus" (hanya terpakai untuk pesanan bungkus) atau "Selalu" (terpakai juga untuk makan di tempat).
  4. "Simpan resep".
- Aturan: "Saat dibungkus" tidak terpakai untuk makan di sini (tertulis di layar); kemasan "Selalu" masuk HPP per porsi, kemasan "Saat dibungkus" hanya menambah HPP penjualan bungkus; kemasan yang sama tidak bisa dipasang dua kali di satu menu (ditolak dengan pesan); kalau belum ada kemasan muncul "Belum ada kemasan. Tambahkan di tab Kemasan."
- Hasil yang benar: di daftar menu muncul "+Rp X kalau dibungkus"; penjualan bungkus memotong stok kemasan dan modalnya bertambah sebesar itu; kalau hanya kemasan yang diisi toastnya "Kemasan menu disimpan".
- Status QC: Ada temuan (DP-5, DP-14)

### 9. Isi resep dari contoh
- Lokasi: `/bahan?tab=resep` → kotak "N menu belum punya resep" → tombol "Isi dari contoh"; atau di jendela resep kosong → "Pakai contoh takaran"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Tekan "Isi dari contoh". Jendela "Isi resep dari contoh" terbuka.
  2. Di "Menu yang diisi" centang menu yang mau diisi (tiap menu menampilkan contoh takarannya).
  3. Kalau ditawarkan, centang "1 kantong kresek tiap pesanan bungkus".
  4. Di "Bahan & kemasan yang ditambahkan" isi harga beli tiap bahan baru.
  5. Tekan "Isi N resep".
- Aturan: contoh hanya ada untuk menu yang namanya dikenali (mis. es teh, nasi goreng); bahan yang sudah ada dipakai, yang belum ada dibuatkan; "HPP menu yang dicentang dihitung dari resepnya, menggantikan HPP yang diisi sendiri."; takaran dan harga hanya perkiraan umum.
- Hasil yang benar: toast "N resep terisi. Sesuaikan takarannya, lalu isi stok bahan."; menu punya resep dan HPP; bahan baru muncul di tab Bahan dengan stok 0 ("Stok belum diisi").
- Status QC: Ada temuan (DP-6 — contoh "Es Lemon Tea")

### 10. Riwayat keluar-masuk bahan
- Lokasi: `/bahan?tab=riwayat` — "Bahan & resep" → tab "Riwayat"
- Siapa: owner dan admin; warung; semua paket
- Cara pakai:
  1. Buka tab "Riwayat".
  2. Baca tiap baris: nama bahan, tanggal & jam, catatan (mis. "Stok awal", "Belanja bahan", "Hitung ulang stok", penjualan), nama pengguna, dan jumlah +/−.
- Aturan: 60 baris terbaru, ditambah 60 tiap "Tampilkan lebih banyak"; bisa disaring per bahan atau kemasan; kosong → "Belum ada riwayat."
- Hasil yang benar: setiap perubahan stok bahan punya satu baris dengan jumlah dan arah yang benar.
- Status QC: Ada temuan (DP-13, DP-16)

### 11. Bahan terpotong sendiri saat menu terjual, dan kembali saat penjualan dibatalkan
- Lokasi: tidak ada halaman sendiri — terjadi otomatis di layar kasir (`/kasir` atau `/jual`), pesanan meja, pesan mandiri pelanggan, dan penjualan offline yang dikirim ulang
- Siapa: semua peran yang bisa menjual; warung; semua paket
- Cara pakai:
  1. Pastikan menu punya resep (fitur 7).
  2. Jual menu seperti biasa. Tidak ada langkah tambahan.
- Aturan: bahan dipotong saat pesanan dibuat (termasuk "bayar nanti"), bukan saat dibayar; pesanan bungkus juga memotong kemasan "Saat dibungkus" dan kemasan "Tiap pesanan bungkus" (sekali per pesanan); stok bahan boleh jadi minus (penjualan tidak ditolak); pilihan/topping dari grup pilihan tidak memotong bahan; saat mode gudang menyala yang dipotong hanya stok dapur.
- Hasil yang benar: stok dapur tiap bahan berkurang = jumlah resep × jumlah porsi; riwayat mencatat keluarnya; membatalkan penjualan mengembalikan persis jumlah yang dulu dipotong walau resepnya sudah diubah; melunasi "bayar nanti" tidak memotong lagi; kiriman ulang penjualan offline tidak memotong dua kali.
- Status QC: OK (dites: `KitchenQcMoreTest.php` → `test_ok_jual_bungkus_bayar_nanti_dan_batal_mengembalikan_persis`, `test_ok_kiriman_ulang_offline_tidak_memotong_bahan_dua_kali`)

### 12. Peringatan stok menipis
- Lokasi: `/bahan` (label di baris dan angka kuning di tab), `/bahan/belanja/baru` (tombol "Isi dari stok menipis (N)")
- Siapa: owner dan admin; warung; label di semua paket, tombol di form belanja hanya Paket Lengkap/masa coba
- Cara pakai:
  1. Isi "Ingatkan kalau stok ≤" di tiap bahan.
  2. Lihat label "Hampir habis" di baris bahan dan angka kuning di tab "Bahan"/"Kemasan".
  3. Di form belanja tekan "Isi dari stok menipis (N)" untuk memasukkan semua bahan yang menipis sebagai baris belanja (masing-masing 1 kemasan dengan harga terakhir).
- Aturan: menipis = stok dapur + gudang ≤ batas, dan batas lebih dari 0; bahan baru yang stoknya belum pernah diisi ditandai "Stok belum diisi", bukan "Hampir habis"; kalau tidak ada yang menipis, menekan tombolnya menampilkan "Belum ada bahan yang stoknya menipis".
- Hasil yang benar: hanya bahan yang benar-benar menipis yang ditandai dan dihitung.
- Status QC: OK (kecuali keadaan stok gudang minus di DP-3)

### 13. Daftar Belanja Bahan
- Lokasi: `/bahan/belanja` — menu Stok → "Belanja & pesanan"
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba (di Gratis menunya bergembok)
- Cara pakai:
  1. Buka "Belanja & pesanan". Di atas ada "Belanja <bulan>" (total dan "N kali belanja") serta total per sumber ("Pasar / toko bulan ini", "Supplier bulan ini").
  2. Saring dengan "Semua", "Menunggu" (ada angka pesanan yang belum datang), "Pasar / toko", "Supplier".
  3. Ketuk satu belanja untuk melihat rincian per bahan (jumlah × isi @ harga, harga per satuan, catatan).
  4. "Tampilkan lebih banyak" untuk yang lebih lama.
- Aturan: label status "Permintaan", "Dipesan · belum datang", "Dibatalkan" (dicoret, tidak dihitung); bulan dihitung dari tanggal belanja/pesan (lihat DP-18); kosong → "Belum ada belanja tercatat" dengan tombol "+ Catat belanja pertama".
- Hasil yang benar: total bulan = jumlah belanja yang sudah diterima dan tidak dibatalkan di bulan itu.
- Status QC: Ada temuan (DP-18)

### 14. Catat belanja (barang sudah di tangan)
- Lokasi: `/bahan/belanja/baru` — tombol "Catat belanja" di halaman Belanja Bahan atau di "Bahan & resep"
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Di "Belanja di mana?" pilih "Pasar / toko" atau "Supplier".
  2. Pasar: isi "Nama pasar / toko" (atau ketuk nama yang pernah dipakai). Supplier: pilih di "Pilih supplier" atau "+ Supplier baru" (nama + nomor HP → "Simpan"), lalu biarkan "Barang sudah datang".
  3. Atur "Tanggal belanja" dan "Catatan (opsional)".
  4. Di "Bahan yang dibeli": pilih bahan, isi "Jumlah" (kemasan), "Isi per kemasan", "Harga per kemasan". "+ Tambah bahan" untuk baris lain, atau "Isi dari stok menipis (N)".
  5. Periksa "Total belanja", lalu "Simpan belanja".
- Aturan: tanggal tidak boleh setelah hari ini ("Tanggal belanja tidak boleh setelah hari ini."); minimal satu bahan ("Isi minimal satu bahan yang dibeli"); bahan wajib dipilih ("Pilih bahannya.") dan tidak boleh dobel ("Bahan ini sudah ada di baris lain."); jumlah 1–100.000; isi 1–10.000.000; harga 0–100.000.000; sumber supplier wajib memilih supplier ("Pilih supplier, atau tambah supplier baru."); tiap baris menampilkan "+N gram ke stok" (atau "ke gudang") dan label "naik X%" / "turun X%" / "harga sama" / "harga pertama"; harga 0 tidak mengubah harga bahan.
- Hasil yang benar: kembali ke daftar dengan toast "Belanja tercatat · stok & HPP menu diperbarui"; stok tiap bahan bertambah jumlah × isi (ke gudang bila mode gudang menyala); harga & isi kemasan bahan mengikuti belanja ini; HPP menu yang memakainya ikut berubah; riwayat bahan mencatat masuknya.
- Status QC: Ada temuan (DP-17, DP-22)

### 15. Pesan ke supplier (permintaan → dipesan → kirim WA)
- Lokasi: `/bahan/belanja/baru?pesan=1` — tombol "Pesan ke supplier" di kepala halaman Belanja Bahan; lanjutannya di baris pesanan pada `/bahan/belanja`
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Tekan "Pesan ke supplier" di kepala halaman. Form terbuka dengan sumber "Supplier" dan status "Pesan dulu", dan bahan yang stoknya menipis langsung dimasukkan sebagai baris.
  2. Pilih supplier, atur "Tanggal pesan", isi "Bahan yang dipesan" (kolom "Dipesan", "Isi per kemasan", "Harga per kemasan" sebagai perkiraan).
  3. Tekan "Pesan sekarang" (langsung berstatus dipesan) atau "Simpan sebagai permintaan" (dicek dulu).
  4. Di daftar, buka pesanannya: untuk permintaan tekan "Pesan lewat WA" (status jadi dipesan dan WhatsApp terbuka; hanya kalau supplier punya nomor) atau "Tandai sudah dipesan". Setelah dipesan, "Kirim WA" membuka WhatsApp berisi daftar pesanan.
  5. Setelah barang datang, tekan "Barang datang · terima & cek" (fitur 16).
- Aturan: stok belum berubah selama belum diterima ("Stok belum berubah. Setelah barang datang, cek dan terima dari daftar belanja."); "Kirim WA" hanya muncul bila supplier punya nomor HP; aturan baris sama dengan fitur 14.
- Hasil yang benar: toast "Pesanan tercatat · kirim ke supplier lewat WhatsApp dari daftar belanja" atau "Permintaan tersimpan · pesan ke supplier dari daftar belanja"; pesanan muncul di saringan "Menunggu" dengan label "Permintaan" atau "Dipesan · belum datang"; stok dan HPP belum berubah.
- Status QC: Ada temuan (DP-19) + Perlu cek manual di perangkat (WhatsApp terbuka setelah tombol baris "Pesan lewat WA")

### 16. Terima & cek barang
- Lokasi: `/bahan/belanja/{id}/terima` — tombol "Barang datang · terima & cek" di baris pesanan berstatus dipesan
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Buka pesanan yang sudah dipesan, tekan "Barang datang · terima & cek".
  2. Untuk tiap bahan, cocokkan "Diterima" (kemasan), "Isi per kemasan", "Harga per kemasan" dengan barang dan nota. Bawaannya sama dengan pesanan.
  3. Isi catatan bila ada yang rusak/kurang (mis. "1 ikat layu, dikembalikan").
  4. Periksa "Total diterima" dan keterangan "Semua sesuai pesanan" / "N bahan tidak sesuai pesanan".
  5. Tekan "Konfirmasi terima".
- Aturan: diterima 0–100.000 (0 = tidak datang); isi 1–10.000.000; harga 0–100.000.000; catatan maksimal 150 huruf; tiap baris berlabel "Sesuai" / "Kurang N" / "Lebih N"; pesanan yang sudah diterima atau dibatalkan tidak bisa dibuka lagi (halaman tidak ditemukan) dan tidak bisa diterima dua kali ("Pesanan ini sudah diterima atau dibatalkan").
- Hasil yang benar: kembali ke daftar dengan toast "Barang diterima · stok & HPP menu diperbarui"; hanya jumlah yang diterima yang masuk stok (dapur, atau gudang bila mode gudang menyala); harga bahan dan HPP menu ikut harga yang diterima; di rincian tampil "(dipesan N)" bila beda.
- Status QC: Ada temuan (DP-7, DP-18). Halaman terbuka normal untuk owner dan admin (`KitchenQcAccessTest.php`); terima dua kali ditolak (`test_ok_terima_dua_kali_ditolak`).

### 17. Batalkan belanja / batalkan pesanan
- Lokasi: `/bahan/belanja` → buka satu belanja → "Batalkan belanja" (sudah diterima) atau "Batalkan pesanan" (belum datang)
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Buka belanjanya, tekan "Batalkan belanja" / "Batalkan pesanan".
  2. Baca dialog "Batalkan belanja ini?" / "Batalkan pesanan ini?".
  3. Tekan "Ya, batalkan" (atau "Kembali").
- Aturan: belanja yang sudah diterima — "Stok bahan dikurangi lagi dan harga kembali ke belanja sebelumnya."; pesanan yang belum datang — "Stok belum pernah berubah, jadi tidak ada yang dikembalikan."; "Riwayat tetap tersimpan."; tidak bisa dibatalkan dua kali ("Belanja ini sudah dibatalkan").
- Hasil yang benar: baris jadi dicoret berlabel "Dibatalkan" dan tidak dihitung di total bulan; stok berkurang sebesar yang dulu masuk; harga bahan kembali ke belanja sebelumnya; HPP menu ikut.
- Status QC: Ada temuan (DP-2, DP-3)

### 18. Gudang & Dapur — menyalakan dan mematikan
- Lokasi: `/bahan/gudang` — menu Stok → "Gudang & dapur"
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Buka "Gudang & dapur". Kalau belum dipakai ada penjelasan "Punya gudang atau lemari stok?".
  2. Tekan "Nyalakan gudang & dapur".
  3. Untuk berhenti: tekan "Matikan gudang & dapur" di bawah daftar → dialog "Matikan gudang & dapur?" → "Ya, matikan".
- Aturan: saat dinyalakan, "Stok sekarang dianggap stok dapur."; sesudahnya belanja, terima barang, dan "+ Stok" masuk gudang; penjualan hanya memotong dapur; saat dimatikan "Isi gudang semua bahan digabung ke stok dapur, lalu stok kembali jadi satu."
- Hasil yang benar: toast "Gudang & dapur dinyalakan · belanja berikutnya masuk gudang" / "Gudang dimatikan · isi gudang digabung ke dapur"; halaman menampilkan tabel Bahan / Gudang / Dapur; di halaman Bahan stok tampil "dapur · gudang N".
- Status QC: Ada temuan (DP-3, DP-4, DP-11)

### 19. Keluarkan ke dapur
- Lokasi: `/bahan/gudang` → tombol "Keluarkan ke dapur" di baris bahan
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba; mode gudang menyala
- Cara pakai:
  1. Cari bahan lewat "Cari bahan…" bila perlu.
  2. Tekan "Keluarkan ke dapur". Jendela "Keluarkan <nama>" menampilkan "Gudang N → dapur N".
  3. Pilih "1 kemasan" / "2 kemasan" / "3 kemasan" / "Semua", atau isi "Jumlah" sendiri.
  4. Isi catatan bila perlu (mis. "untuk display pagi"), tekan "Keluarkan".
- Aturan: tombol mati kalau stok gudang 0; jumlah minimal 1; tidak boleh melebihi stok gudang ("Stok gudang <nama> tinggal N <satuan>").
- Hasil yang benar: toast "<nama> dikeluarkan ke dapur"; gudang berkurang dan dapur bertambah sebesar itu; riwayat bahan mencatat sepasang baris −N dan +N.
- Status QC: OK (catatan kecil di DP-16: riwayat tidak menyebut gudang/dapur)

### 20. Riwayat hitung sisa (halaman Hitung Sisa Bahan)
- Lokasi: `/bahan/hitung-sisa` — menu Stok → "Hitung sisa"
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Buka "Hitung sisa". Di atas ada kartu "Susut <bulan>" (dengan "N kali hitung") dan "Sudah dihitung hari ini" / "Belum dihitung hari ini".
  2. Ketuk satu hitungan untuk melihat tiap bahan: "Terpakai … · seharusnya … · dihitung …", selisih, dan nilai rupiahnya.
  3. "Tampilkan lebih banyak" untuk yang lebih lama.
- Aturan: tiap hitungan berlabel "−Rp X" (susut), "+Rp X" (lebih), atau "Cocok"; kosong → "Belum pernah hitung sisa".
- Hasil yang benar: kartu "Susut" = jumlah nilai bahan yang hilang bulan itu.
- Status QC: Ada temuan (DP-10)

### 21. Hitung sisa sekarang
- Lokasi: `/bahan/hitung-sisa/baru` — tombol "Hitung sisa sekarang" (atau "Hitung sisa dapur" di halaman Gudang & Dapur)
- Siapa: owner dan admin; warung; Paket Lengkap atau masa coba
- Cara pakai:
  1. Tekan "Hitung sisa sekarang". Yang tampil lebih dulu "Bahan yang terpakai hari ini"; tekan "Tampilkan semua bahan" untuk semuanya (dan "Hanya yang terpakai hari ini" untuk kembali).
  2. Tiap baris menampilkan "Terpakai" hari ini dan "Seharusnya". Timbang/hitung sisanya dan isi "Sisa dihitung"; kalau sama, tekan tombol ✓ ("Sama dengan sistem").
  3. Lihat kolom "Selisih" dan nilai rupiah total di bawah.
  4. Isi catatan bila perlu (mis. "tutup malam · ayam basi 200 g"), lalu "Simpan hitungan".
- Aturan: "Yang dikosongkan tidak ikut dihitung."; angka bulat 0–100.000.000; minimal satu bahan diisi (tombol simpan mati kalau belum ada; pesan "Isi hitungan minimal satu bahan"); catatan maksimal 200 huruf; "Seharusnya" yang dipakai adalah stok saat tombol simpan ditekan (kalau masih ada penjualan selama menghitung, selisihnya ikut bergeser — sebaiknya dilakukan saat tutup); hanya stok dapur yang disamakan.
- Hasil yang benar: kembali ke daftar dengan toast "Sisa tercatat · susut Rp X" atau "Sisa tercatat · stok dapur sudah cocok"; stok dapur tiap bahan yang diisi jadi sama dengan hitungan; riwayat bahan mencatat selisihnya dengan catatan "Hitung sisa"; "Selisih minus dicatat sebagai susut dalam rupiah."
- Status QC: Ada temuan (DP-8, DP-9, DP-10) + Perlu cek manual di perangkat (DP-9)

### 22. Kunci peran, jenis usaha, dan paket
- Lokasi: semua alamat di atas
- Siapa: —
- Cara pakai: tidak ada langkah; ini aturan siapa yang bisa membuka.
- Aturan: kasir tidak bisa membuka satu pun halaman dapur (ditolak 403) dan menunya tidak tampil; usaha jenis toko (retail) tidak punya halaman ini (tidak ditemukan/404); Paket Gratis hanya mendapat `/bahan` (bahan, kemasan, resep, HPP, "+ Stok", "Hitung", riwayat) — "Belanja & pesanan", "Gudang & dapur", "Hitung sisa" bergembok "Ada di Paket Lengkap" dan bila alamatnya dibuka pemilik dialihkan ke halaman paket; masa coba mendapat semuanya.
- Hasil yang benar: tidak ada peran/paket/usaha lain yang bisa membuka atau mengubah data dapur; ID bahan atau pesanan milik usaha lain selalu ditolak.
- Status QC: OK (dites: `KitchenQcAccessTest.php` 4 test, dan `KitchenQcMoreTest.php` → `test_ok_tanpa_fitur_berbayar_halaman_bahan_tetap_jalan_dan_halaman_kontrol_terkunci`). Sisa masalah hanya DP-4 (mode gudang tertinggal menyala setelah turun paket).

## Temuan

<a id="dp-1"></a>

### DP-1 · Tinggi · Terbukti: Hapus bahan: HPP menu tidak dihitung ulang, dan riwayat belanja / hitung sisa / keluar-masuk bahan ikut hilang tanpa diberi tahu

> **Sudah diperbaiki 23 Desember 2026.** Bahan disembunyikan, bukan dihapus permanen: riwayat tetap ada dan HPP dihitung ulang. Riwayat yang sudah hilang sebelum perbaikan tidak bisa dikembalikan.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:237-243` (`deleteIngredient`), teks konfirmasi di baris 780; aturan hapus berantai (`cascadeOnDelete` pada `ingredient_id`) di `database/migrations/2026_10_29_200000_add_phase4_shift_loyalty_recipes.php:86` (riwayat), `database/migrations/2026_10_30_120000_create_fnb_ingredient_purchases.php:29` (baris belanja), `database/migrations/2026_10_30_130000_add_fnb_stock_control.php:47` (baris hitung sisa).
- Skenario: Menu "Nasi Ayam" resepnya beras + ayam, HPP Rp 6.000. Ada belanja ayam Rp 80.000 dan satu hitung sisa yang mencatat susut ayam Rp 20.000. Pemilik menghapus bahan "Ayam" (misalnya karena salah nama dan mau dibuat ulang). Konfirmasinya hanya bilang "Baris resep yang memakainya ikut terhapus."
- Dampak: (1) HPP menu tetap Rp 6.000 padahal resepnya tinggal beras (seharusnya Rp 2.000) — untung di laporan salah sampai resep disimpan ulang. (2) Belanja Rp 80.000 masih ada totalnya tapi isinya kosong. (3) Hitung sisa masih menulis susut Rp 20.000 tapi barisnya hilang. (4) Semua riwayat keluar-masuk bahan itu hilang. Tidak bisa dikembalikan. Menurut saya ini paling dekat ke "Kritis" di area ini karena ada data riwayat yang hilang permanen.
- Arah perbaikan: setelah hapus, hitung ulang HPP menu yang memakainya; tolak hapus (atau cukup "arsipkan") bila bahan sudah punya belanja/hitungan/riwayat; minimal sebutkan semua akibatnya di konfirmasi.
- Bukti: `KitchenQcTest.php` → `test_hapus_bahan_hpp_menu_tidak_dihitung_ulang_dan_riwayat_belanja_hilang` (lulus).

<a id="dp-2"></a>

### DP-2 · Tinggi · Terbukti: Batalkan belanja: harga bahan tidak kembali kalau belum ada belanja lain, padahal dialognya menjanjikan

> **Sudah diperbaiki 23 Desember 2026.** Harga lama disimpan saat belanja dan dikembalikan saat dibatalkan. Belanja yang dicatat sebelum perbaikan tidak punya harga lama, jadi harganya masih perlu dicek sendiri.

- Lokasi: `app/Services/IngredientPurchaseService.php:132-171` (`void`); teks dialog di `resources/views/components/fnb/⚡purchases.blade.php:228` ("Stok bahan dikurangi lagi dan harga kembali ke belanja sebelumnya.").
- Skenario: Bahan "Ayam" harga Rp 30.000/kemasan. Catat belanja pertama, salah ketik harga jadi Rp 300.000. Sadar salah, tekan "Batalkan belanja" → "Ya, batalkan".
- Dampak: stok memang berkurang lagi, tapi harga bahan tetap Rp 300.000 dan HPP menu tetap ikut harga salah (di test: Rp 6.000, seharusnya Rp 600). Harga sebelum belanja tidak pernah disimpan, jadi ini terjadi pada SETIAP belanja pertama sebuah bahan. Untung di laporan jadi salah diam-diam sampai pemilik mengubah harga bahan sendiri.
- Arah perbaikan: simpan harga lama di baris belanja (mis. `prev_pack_price`) dan kembalikan saat batal; atau ubah teks dialog dan minta pemilik cek harga.
- Bukti: `KitchenQcTest.php` → `test_batal_belanja_satu_satunya_harga_bahan_tidak_kembali` (lulus).

<a id="dp-3"></a>

### DP-3 · Sedang · Terbukti: Batalkan belanja setelah barangnya dikeluarkan ke dapur (atau setelah mode gudang dimatikan) membuat stok gudang minus

> **Sudah diperbaiki 23 Desember 2026.** Pembatalan mengambil dari gudang sebanyak yang masih ada, sisanya dari dapur. Stok gudang yang telanjur minus dipindah ke dapur oleh migrasi, totalnya tetap. Tes: `tests/Feature/AngkaLaporanStokTest.php`.

- Lokasi: `app/Services/IngredientPurchaseService.php:132-171` (`void`, mengurangi kolom sesuai `to_storeroom` belanja itu tanpa melihat stok gudang sekarang).
- Skenario A: mode gudang menyala, belanja 3.000 g masuk gudang, lalu semuanya "Keluarkan ke dapur", lalu belanja dibatalkan → dapur 3.000, gudang −3.000. Skenario B: belanja masuk gudang, lalu "Matikan gudang & dapur" (stok digabung ke dapur), lalu belanja dibatalkan → dapur 3.300, gudang −3.000.
- Dampak: di skenario B halaman Bahan menampilkan 3.300 tetapi memberi tanda "Hampir habis" (karena hitungan menipis memakai dapur + gudang = 300), dan baris gudang tidak tampil — pemilik tidak bisa melihat atau memperbaiki angka minus itu. Di skenario A stok gudang tampil minus.
- Arah perbaikan: saat batal, kurangi dari gudang sebanyak yang masih ada di gudang, sisanya dari dapur; kalau mode gudang mati selalu kurangi dari dapur.
- Bukti: `KitchenQcTest.php` → `test_batal_belanja_setelah_gudang_dimatikan_membuat_stok_gudang_minus_tersembunyi` dan `test_batal_belanja_setelah_dikeluarkan_ke_dapur_gudang_minus` (lulus).

<a id="dp-4"></a>

### DP-4 · Sedang · Terbukti: Masa coba habis saat mode gudang masih menyala: "+ Stok" masuk ke gudang yang halamannya sudah terkunci

> **Sudah diperbaiki 24 Desember 2026.** Mode gudang sekarang ikut paket. Begitu paketnya tidak lagi memuat gudang (masa coba habis, paket turun, atau fiturnya dimatikan admin), isi gudang digabung ke stok dapur saat toko dibuka dan pemilik diberi tahu sekali. Toko yang sudah telanjur kena ikut beres dengan sendirinya. Kalau nanti berlangganan lagi, mode gudang dinyalakan lagi dari halamannya. Tes: `test_masa_coba_habis_isi_gudang_pindah_ke_dapur_dan_belanja_masuk_dapur`, `test_layar_yang_terbuka_saat_paket_habis_tidak_menambah_stok_ke_gudang`, `test_fitur_dimatikan_admin_gudang_ikut_ditutup_walau_yang_membuka_kasir`.

- Lokasi: `app/Support/Storeroom.php:14` (`enabled()` hanya membaca `fnb_settings.storeroom`, tidak melihat paket); `app/Models/Tenant.php:144` (`lapse()` tidak mematikan mode gudang); `app/Services/RecipeService.php:122` (`restock`).
- Skenario: Selama masa coba pemilik menyalakan "Gudang & dapur". Masa coba habis → paket jadi Gratis. Halaman `/bahan` masih bisa dipakai. Pemilik menekan "+ Stok" 2.000 g.
- Dampak: 2.000 g itu masuk stok gudang, bukan dapur. Halaman `/bahan/gudang` sudah terkunci (dialihkan ke halaman paket), jadi tidak bisa "Keluarkan ke dapur" dan tidak bisa mematikan mode gudang. Stok dapur terus terpotong penjualan sampai minus (di test: −100) walau barangnya ada.
- Arah perbaikan: `Storeroom::enabled()` ikut mengecek fitur paket, atau `lapse()` menggabung gudang ke dapur dan mematikan modenya.
- Bukti: `KitchenQcTest.php` → `test_paket_gratis_dengan_gudang_menyala_tambah_stok_masuk_gudang_yang_tidak_bisa_dibuka` (lulus).

<a id="dp-5"></a>

### DP-5 · Sedang · Terbukti: Menu yang resepnya hanya berisi kemasan "Selalu" — modal yang diisi sendiri tertimpa harga kemasannya saja

> **Sudah diperbaiki 24 Desember 2026.** Resep yang isinya cuma kemasan tidak lagi mengubah harga modal. Layar resep menjelaskan bahwa HPP memakai harga modal di data menu, dan menyebut biaya kemasan yang belum termasuk. Modal yang dulu telanjur tertimpa tidak bisa dipulihkan otomatis, perlu diisi ulang. Tes: `test_resep_berisi_kemasan_saja_tidak_menimpa_modal_yang_diisi_sendiri`.

- Lokasi: `app/Services/RecipeService.php:102-113` (`syncCost`: menulis `purchase_price` asal ada baris `takeaway_only = false`, termasuk baris kemasan).
- Skenario: Menu titipan "Kerupuk" modalnya diisi sendiri Rp 2.000 di form menu. Pemilik hanya menambah kemasan "Plastik" Rp 300 dengan pilihan "Selalu" di resepnya (tanpa bahan), lalu "Simpan resep".
- Dampak: modal menu berubah dari Rp 2.000 jadi Rp 300. Untung di laporan jadi terlalu besar. Teks di layar hanya menyebut penggantian HPP untuk resep contoh, bukan untuk kasus ini.
- Arah perbaikan: HPP dari resep hanya menggantikan modal bila ada baris bahan (bukan kemasan); untuk menu berisi kemasan saja, tambahkan biaya kemasan di atas modal yang diisi sendiri atau biarkan modalnya.
- Bukti: `KitchenQcTest.php` → `test_kemasan_selalu_saja_menimpa_modal_yang_diisi_sendiri` (lulus).

<a id="dp-6"></a>

### DP-6 · Sedang · Terbukti: Bahan bersatuan pcs: takaran pecahan dibulatkan jadi 1 pcs penuh (resep contoh "Es Lemon Tea" ikut kena)

> **Sudah diperbaiki 24 Desember 2026.** Jumlah di resep sekarang boleh pecahan (2 iris lemon = 0,34 buah). Stok bahan tetap bulat: pecahannya dikumpulkan dan baru memotong stok saat genap satu, dan pembatalan mengembalikan persis yang terpakai. Migrasinya membetulkan resep lama yang ditulis dengan takaran, beserta HPP menunya kalau HPP itu belum diganti sendiri. Resep lama yang ditulis langsung dalam pcs ("0,5" yang tersimpan jadi 1) perlu diketik ulang. Tes: `test_dua_iris_lemon_bukan_satu_buah_dan_stok_terpotong_saat_genap`, `test_setengah_telur_bisa_ditulis_langsung_di_resep`, `test_contoh_resep_es_lemon_tea_memakai_irisan`, `test_hitungan_fisik_memulai_lagi_dari_bahan_utuh`.

- Lokasi: `app/Services/RecipeService.php:81` (`toUnit()`: `max(1, min(1_000_000, round(qty × isi takaran)))`); `config/fnb_library.php` (Lemon: `iris => 0.17`, resep lemon tea 2 iris).
- Skenario: (a) "Telur" satuan pcs, resep "0,5" → tersimpan 1 pcs, HPP Rp 1.800 padahal seharusnya Rp 900. (b) "Lemon" 2 iris (0,34 buah) → tersimpan 1 buah, biaya Rp 2.500 padahal seharusnya sekitar Rp 850. (c) "Isi dari contoh" untuk menu "Es Lemon Tea" langsung menghasilkan baris Lemon 1 buah per gelas.
- Dampak: HPP terlalu tinggi dan stok bahan terpotong 2–3 kali lebih cepat dari kenyataan. Takaran yang tampil di layar tetap "2 iris", jadi pemilik tidak tahu.
- Arah perbaikan: simpan jumlah resep sebagai desimal (atau satuan terkecil per seribu) untuk bahan pcs; minimal beri peringatan saat takaran kurang dari 1 pcs.
- Bukti: `KitchenQcTest.php` → `test_bahan_pcs_dengan_takaran_pecahan_dibulatkan_jadi_satu_pcs` (lulus).

<a id="dp-7"></a>

### DP-7 · Sedang · Terbukti: Terima barang dari tab lama setelah pindah usaha: pesanan jadi "diterima" tapi stok tidak bertambah

> **Sudah diperbaiki 23 Desember 2026.** Ikut selesai bersama AK-4: tab lama ditolak setelah pindah usaha.

- Lokasi: `resources/views/components/fnb/⚡purchase-receive.blade.php:14` (`public IngredientPurchase $purchase` — Livewire memuat ulang model ini tanpa saringan usaha); `app/Services/IngredientPurchaseService.php:94-130` (`receive`, mencari bahan dengan saringan usaha yang sedang aktif).
- Skenario: Pemilik punya 2 usaha. Tab 1 membuka "Terima & Cek Barang" untuk pesanan usaha A. Di tab 2 ia pindah ke usaha B. Kembali ke tab 1, tekan "Konfirmasi terima".
- Dampak: pesanan usaha A berubah jadi "diterima" (total Rp 150.000 masuk angka belanja), tapi stok tidak bertambah dan tidak ada riwayat masuk, karena bahannya dicari di usaha B. Pesanan itu tidak bisa diterima ulang; jalan keluarnya hanya "Batalkan belanja" (yang justru mengurangi stok lagi). Bukan kebocoran data ke orang lain — kedua usaha milik orang yang sama.
- Arah perbaikan: simpan hanya ID pesanan dan muat ulang dengan saringan usaha di `receive()`, atau tolak bila `purchase->tenant_id` beda dengan usaha aktif.
- Bukti: `KitchenQcTest.php` → `test_terima_barang_setelah_pindah_usaha_pesanan_ditandai_diterima_tanpa_stok` (lulus).

<a id="dp-8"></a>

### DP-8 · Sedang · Terbukti: Hitung sisa: tombol ✓ "Sama dengan sistem" pada bahan yang stoknya minus membuat hitungan tidak bisa disimpan, tanpa pesan yang jelas

> **Sudah diperbaiki 23 Desember 2026.** Tombol ✓ pada stok minus mengisi 0, dan pesan kesalahan tampil di barisnya. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/fnb/⚡count-create.blade.php:19-22` (`sameAsSystem` mengisi `counted` dengan stok sistem apa adanya), `:26` (validasi `counted.*` `min:0`), `:112-113` (kolom dan tombol ✓; tidak ada elemen `@error`).
- Skenario: Stok dapur "Ayam" −120 (terjual lebih banyak dari yang dicatat). Di form hitung sisa, tekan ✓ di baris itu, lalu "Simpan hitungan".
- Dampak: kolomnya tampak kosong dan barisnya bertulis "Cocok", tapi simpan gagal. Yang muncul hanya toast umum "… minimal harus 0." tanpa menunjuk baris mana. Tidak ada yang tersimpan, termasuk baris lain yang sudah diisi benar.
- Arah perbaikan: ✓ pada stok minus mengisi 0 (atau tombolnya disembunyikan); tampilkan pesan di baris yang salah.
- Bukti: `KitchenQcMoreTest.php` → `test_sama_dengan_sistem_pada_stok_minus_membuat_hitungan_tidak_bisa_disimpan` (lulus).

<a id="dp-9"></a>

### DP-9 · Sedang · Terbukti: Hitung sisa: kolom yang sudah tersentuh tidak bisa dikosongkan lagi; isinya jadi 0 dan stok bahan itu dinolkan

> **Sudah diperbaiki 23 Desember 2026.** Kolom yang dikosongkan tetap kosong dan tidak ikut dihitung. Tes: `tests/Feature/BingungKasirTest.php`. Dicek di Chrome.

- Lokasi: `resources/views/components/ui/number-input.blade.php:15-29` (`parse('')` menghasilkan 0 dan `format(0)` menampilkan "0", lalu `$wire.set(model, 0)`); dipakai di `⚡count-create.blade.php:112` untuk kolom "Sisa dihitung".
- Skenario: Kasir salah ketik angka di baris "Gula", lalu menghapusnya supaya baris itu tidak ikut dihitung (di layar tertulis yang dikosongkan tidak ikut dihitung). Kolom berubah jadi "0". Ia lanjut dan menekan "Simpan hitungan".
- Dampak: stok dapur Gula jadi 0 dan seluruh stoknya tercatat sebagai susut. Cara lolos sekarang: tekan ✓ di baris itu atau muat ulang halaman.
- Arah perbaikan: untuk kolom ini, isian kosong harus tetap kosong (`null`), bukan 0.
- Bukti: jejak kode komponen `number-input` (fungsi `parse`/`format`) dan `recordCount` di `app/Services/StockControlService.php`. Perlu dicoba sekali di browser untuk memastikan.
- Cek ulang: terbukti di Chrome. Kolom yang dikosongkan berubah jadi "0" dan ikut terkirim sebagai 0.

<a id="dp-10"></a>

### DP-10 · Sedang · Terbukti: Angka "Susut": kelebihan satu bahan menutupi susut bahan lain

> **Sudah diperbaiki 24 Desember 2026.** Susut sekarang hanya menjumlah bahan yang kurang; yang lebih ditampilkan terpisah, di layar hitung, di pesan simpan, dan di riwayatnya. Hitungan lama ikut dibetulkan lewat migrasi. Kartu bulanannya memakai cara hitung yang sama dengan Analisa usaha: kurang dan lebih bahan yang sama dijumlah dulu sebulan, dan selisihnya dijelaskan di kartu. Sekalian dibetulkan: nama bahan di layar Hitung Sisa terpotong jadi "P.." di komputer. Tes: `test_kelebihan_beras_tidak_menutupi_ayam_yang_hilang`.

- Lokasi: `app/Services/StockControlService.php:66-111` (`recordCount`: `loss_value` = jumlah bersih semua selisih × harga); `resources/views/components/fnb/⚡counts.blade.php:23` (kartu "Susut {bulan}" hanya menjumlah hitungan yang `loss_value < 0`); pesan simpan di `⚡count-create.blade.php:36-39`; teks di `:146` ("Selisih minus dicatat sebagai susut dalam rupiah.").
- Skenario: Satu kali hitung: ayam kurang 100 g (Rp 4.000), beras lebih 400 g (Rp 6.000).
- Dampak: `loss_value` hitungan itu +2.000, pesan simpannya "stok dapur sudah cocok", dan kartu "Susut" bulan itu Rp 0. Ayam yang hilang Rp 4.000 tidak pernah terlihat. Halaman Analisa usaha menghitung per bahan, jadi angkanya bisa beda dengan kartu ini.
- Arah perbaikan: simpan susut (jumlah selisih minus saja) terpisah dari kelebihan, dan pakai angka itu di kartu serta pesan.
- Bukti: `KitchenQcTest.php` → `test_hitung_sisa_susut_tertutup_kelebihan_bahan_lain` (lulus).

<a id="dp-11"></a>

### DP-11 · Sedang · Terbukti: Stok gudang tidak bisa dikoreksi di mana pun

> **Sudah diperbaiki 24 Desember 2026.** Halaman Gudang & Dapur punya tombol **Hitung** di tiap bahan: isi jumlah kemasan utuh dan sisa kemasan yang sudah dibuka. Selisihnya tercatat di riwayat dengan tanda (gudang) dan ikut dihitung sebagai susut di Analisa usaha. Tes: `test_isi_gudang_bisa_dihitung_ulang_dan_tercatat_sebagai_susut`, `test_susut_gudang_ikut_di_analisa_usaha`.

- Lokasi: `resources/views/components/fnb/⚡storeroom.blade.php:107-131` (hanya ada "Keluarkan ke dapur"); `app/Services/RecipeService.php:144` (`adjust`) dan `app/Services/StockControlService.php:66` (`recordCount`) hanya mengubah stok dapur.
- Skenario: Mode gudang menyala. Satu karung beras di gudang rusak kena air, atau jumlah gudang salah catat.
- Dampak: tidak ada tombol untuk menghitung ulang / mengurangi stok gudang. Satu-satunya cara: keluarkan ke dapur dulu lalu "Hitung" di dapur — dan susutnya tercatat sebagai susut dapur. Angka gudang yang minus (temuan DP-3) juga tidak bisa dibetulkan.
- Arah perbaikan: tambahkan "Hitung ulang" untuk stok gudang (catat pergerakan `adjust` lokasi gudang).
- Bukti: jejak kode; tidak ada aksi yang menulis `storeroom_stock` selain belanja, keluarkan ke dapur, batal belanja, dan mematikan mode.

<a id="dp-12"></a>

### DP-12 · Rendah · Terbukti: Angka pecahan tertentu salah dibaca: "0.125" jadi 125, "11/2" jadi 1,5, "-5" jadi 0

> **Sudah diperbaiki 24 Desember 2026.** "0.125" dibaca 0,125 dan "11/2" dibaca 5,5. Angka minus atau yang tidak terbaca ditolak dengan pesan. Jumlah kemasan harus angka bulat. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:78-96` (helper `int()` dan `num()`), `:257-279` (`stockQty`, `saveStock`).
- Skenario: (a) Di resep mengetik "0.125" gelas (pakai titik) → dibaca 125 gelas = 25.000 g. (b) Mengetik "11/2" (maksudnya sebelas per dua, atau salah ketik) → dibaca 1 1/2. (c) Di "Hitung" mengetik "-5" → stok jadi 0 tanpa pesan.
- Dampak: HPP dan pemotongan stok bisa meleset jauh tanpa peringatan; kasusnya jarang karena orang biasanya pakai koma.
- Arah perbaikan: titik diikuti tepat 3 angka hanya dianggap ribuan bila angka depannya bukan 0; tolak tanda minus dengan pesan.
- Bukti: `KitchenQcTest.php` → `test_angka_pecahan_tertentu_salah_dibaca`; `KitchenQcMoreTest.php` → `test_hitung_ulang_dengan_angka_minus_mengosongkan_stok` (lulus).

<a id="dp-13"></a>

### DP-13 · Rendah · Terbukti: Alamat `/bahan?tab=<apa saja selain 4 tab>` membuat halaman error 500

> **Sudah diperbaiki 24 Desember 2026.** Tab yang tidak dikenal kembali ke tab Bahan. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:464` dan `:660` (`#[Url] $tab`; `with()` hanya mengisi `$movements` saat `tab === 'riwayat'`, sedangkan cabang `@else` di Blade menampilkan riwayat untuk tab apa pun yang tidak dikenal).
- Skenario: buka `/bahan?tab=stok` (tautan lama, salah ketik, atau bookmark).
- Dampak: halaman error, bukan kembali ke tab Bahan.
- Arah perbaikan: di `mount()`/`with()` kembalikan tab yang tidak dikenal ke `bahan`.
- Bukti: `KitchenQcTest.php` → `test_tab_tidak_dikenal_di_url_membuat_halaman_bahan_error` (lulus).
- Cek ulang: terbukti di Chrome dan MySQL (500).

<a id="dp-14"></a>

### DP-14 · Rendah · Terbukti: Resep: baris dibuang diam-diam, dan takaran berubah jadi satuan dasar saat bahannya diganti

> **Sudah diperbaiki 25 Desember 2026.** Baris yang belum lengkap atau dobel diberi pesan di barisnya, dan resepnya tidak disimpan sampai dibetulkan. Saat bahan diganti, jumlahnya hanya dipertahankan kalau artinya tetap sama (takaran bernama sama, atau satuan dasar yang sama). Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:311-319` (`updatedRows`) dan `:332-370` (`saveRecipe`).
- Skenario: (a) Baris dengan jumlah "secukupnya" atau kosong → hilang saat disimpan, toast tetap "Resep disimpan". (b) Kemasan yang sama dipasang dua kali ("Selalu" dan "Saat dibungkus") → baris kedua hilang tanpa pesan. (c) Baris "2 sdm" lalu bahannya diganti → angka 2 tetap, takarannya jadi satuan dasar (2 ml).
- Dampak: resep tersimpan tidak sama dengan yang diketik; HPP bisa terlalu kecil.
- Arah perbaikan: tampilkan pesan di baris yang tidak lengkap/dobel; saat bahan diganti, kosongkan jumlah atau pilih takaran pertama bahan baru.
- Bukti: `KitchenQcTest.php` → `test_baris_resep_tanpa_jumlah_dibuang_diam_diam_dan_ganti_bahan_mengubah_takaran_jadi_satuan`; `KitchenQcMoreTest.php` → `test_kemasan_yang_sama_dua_kali_baris_kedua_dibuang_diam_diam` (lulus).

<a id="dp-15"></a>

### DP-15 · Rendah · Terbukti: "Tiap pesanan bungkus": jumlah 0 dibilang tersimpan padahal tidak; kemasan yang dihapus meninggalkan baris kosong

> **Sudah diperbaiki 25 Desember 2026.** Jumlah 0 dan kemasan yang dobel ditolak dengan pesan. Setelah disimpan, yang tampil sama dengan yang tersimpan. Menghapus baris baru berlaku setelah "Simpan", dan kemasan yang dihapus dari daftar ikut keluar dari sini. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:377-390` (`removeOrderPack`, `saveOrderPacks`); `app/Services/RecipeService.php:190-205` (`orderPackaging`, `saveOrderPackaging`).
- Skenario: (a) Tambah kresek dengan jumlah 0 → "Simpan" → toast "Kemasan per pesanan disimpan", baris masih tampil, tapi tidak ada yang tersimpan. (b) Kemasan yang dipakai di sini dihapus dari tab Kemasan → ID-nya tetap tersimpan dan tampil sebagai baris kosong. (c) Tombol hapus baris langsung menyimpan tanpa tanya, sedangkan tambah baris perlu "Simpan".
- Dampak: membingungkan; kresek dikira sudah ikut dihitung padahal tidak.
- Arah perbaikan: tolak jumlah 0 dengan pesan, muat ulang baris setelah simpan, bersihkan ID kemasan yang sudah dihapus.
- Bukti: `KitchenQcTest.php` → `test_kemasan_per_pesanan_jumlah_nol_tetap_tampil_tapi_tidak_tersimpan`; `KitchenQcMoreTest.php` → `test_hapus_kemasan_yang_dipakai_tiap_pesanan_meninggalkan_baris_kosong` (lulus).

<a id="dp-16"></a>

### DP-16 · Rendah · Terbukti: Tab "Riwayat" hanya menampilkan 60 baris terakhir dan tidak menyebut gudang/dapur

> **Sudah diperbaiki 24 Desember 2026.** Riwayat bisa disaring per bahan dan dilanjutkan dengan "Tampilkan lebih banyak". Kalau gudang dipakai, tiap baris menyebut gudang atau dapur. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:464` (`limit(60)`), `:660-672` (baris riwayat).
- Skenario: Warung dengan 30 penjualan sehari × 3 bahan = 90 baris; riwayat kemarin sudah tidak bisa dilihat. Tidak ada "Tampilkan lebih banyak", cari, atau saring per bahan. "Keluarkan ke dapur" tampil sebagai sepasang +N / −N dengan catatan sama tanpa keterangan lokasi.
- Dampak: riwayat praktis tidak bisa dipakai untuk menelusuri selisih stok.
- Arah perbaikan: tambah "Tampilkan lebih banyak" + saring per bahan, dan tampilkan lokasi.
- Bukti: `KitchenQcMoreTest.php` → `test_riwayat_bahan_hanya_60_baris_terakhir` (lulus).

<a id="dp-17"></a>

### DP-17 · Rendah · Terbukti: Belanja yang tanggalnya dimundurkan menimpa harga terbaru

> **Sudah diperbaiki 24 Desember 2026.** Harga bahan mengikuti tanggal belanja yang terbaru. Belanja lama yang baru dicatat tetap menambah stok, dan pesannya menyebut harga yang tidak diganti. Membatalkan belanja lama juga tidak lagi mengubah harga yang sekarang dipakai. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `app/Services/IngredientPurchaseService.php:246-255` (`stockIn`: harga bahan selalu diganti harga belanja yang baru dicatat, tanpa melihat tanggalnya).
- Skenario: Hari ini beli ayam Rp 42.000. Lalu baru ingat mencatat belanja minggu lalu Rp 38.000 (tanggal dimundurkan).
- Dampak: harga bahan dan HPP menu kembali memakai Rp 38.000.
- Arah perbaikan: perbarui harga hanya bila tanggal belanja ini paling baru untuk bahan itu.
- Bukti: `KitchenQcTest.php` → `test_belanja_bertanggal_mundur_menimpa_harga_terbaru` (lulus).

<a id="dp-18"></a>

### DP-18 · Rendah · Terbukti: Pesanan yang baru diterima bulan ini tetap dihitung di bulan tanggal pesan

> **Sudah diperbaiki 24 Desember 2026.** Saat pesanan diterima, tanggal belanjanya menjadi tanggal barang datang. Tanggal pesannya tetap terlihat di rinciannya. Pesanan yang sudah diterima sebelum perbaikan ini tidak dipindah bulannya. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `app/Services/IngredientPurchaseService.php:94-130` (`receive` tidak mengubah `purchased_on`); ringkasan bulan di `resources/views/components/fnb/⚡purchases.blade.php:54-75`.
- Skenario: Pesan ke supplier 30 November, barang datang dan diterima 2 Desember.
- Dampak: "belanja bulan ini" (Desember) Rp 0; angkanya masuk November walau barang dan tagihannya Desember.
- Arah perbaikan: simpan tanggal terima terpisah (`received_on`) dan pakai itu untuk ringkasan.
- Bukti: `KitchenQcTest.php` → `test_pesanan_diterima_tetap_dihitung_di_bulan_tanggal_pesan` (lulus).

<a id="dp-19"></a>

### DP-19 · Rendah · Terbukti: "Pesanan dikirim ke supplier" muncul walau supplier tidak punya nomor WA; dua tombol berbeda sama-sama bernama "Pesan ke supplier"

> **Sudah diperbaiki 25 Desember 2026.** Tombol di baris sekarang "Tandai sudah dipesan", dan "Pesan lewat WA" kalau supplier punya nomor. Pemberitahuannya mengatakan apa yang benar-benar terjadi. Tab WhatsApp dibuka saat tombol ditekan supaya tidak diblokir browser, dan form pesanan tidak lagi memunculkan pemberitahuan sendiri. Dicoba di browser komputer dengan tab tiruan, belum di HP sungguhan. Tes: `tests/Feature/WarungRapiTest.php`.

- Lokasi: `resources/views/components/fnb/⚡purchases.blade.php:39-52` (`markOrdered`), `:94` (tombol di kepala halaman), `:197` (tombol per baris).
- Skenario: Supplier tanpa nomor HP. Di baris permintaan tekan "Pesan ke supplier".
- Dampak: toast bilang "Pesanan dikirim ke supplier" padahal tidak ada yang terkirim; status jadi "dipesan". Selain itu tombol "Pesan ke supplier" di kepala halaman membuka form pesanan baru, sedangkan tombol bernama sama di baris mengubah status — mudah tertukar. Membuka WhatsApp setelah tombol baris ditekan dilakukan lewat `window.open` sesudah bolak-balik ke server, yang di sebagian browser HP bisa diblokir (perlu cek manual; tautan "Kirim WA" tetap ada sebagai cadangan). Hal kecil lain di alur ini (jejak kode `⚡purchase-create.blade.php:37-41` dan `:77-83`): membuka "Pesan ke supplier" saat tidak ada bahan menipis langsung memunculkan toast "Belum ada bahan yang stoknya menipis" padahal pengguna tidak menekan apa-apa.
- Arah perbaikan: bila tidak ada nomor, toast-nya "Ditandai sudah dipesan · supplier belum punya nomor WA"; beri nama berbeda untuk tombol baris (mis. "Tandai sudah dipesan").
- Bukti: `KitchenQcMoreTest.php` → `test_pesan_ke_supplier_tanpa_nomor_wa_tetap_bilang_dikirim` (lulus).

<a id="dp-20"></a>

### DP-20 · Rendah · Terbukti: Resep dikosongkan: HPP lama tetap dipakai

> **Sudah diperbaiki 24 Desember 2026.** Modal menu memang sengaja tidak dihapus. Pesannya sekarang menyebut angkanya dan di mana mengubahnya. Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `app/Services/RecipeService.php:102-113` (`syncCost` tidak menulis apa-apa bila resep kosong).
- Skenario: Menu ber-HPP Rp 600 dari resep. Semua baris resep dihapus → "Simpan resep" → toast "Resep dikosongkan".
- Dampak: modal menu tetap Rp 600 walau tidak ada resep lagi. Bisa dianggap disengaja (kembali jadi modal isian sendiri), tapi tidak dijelaskan di layar.
- Arah perbaikan: tulis di toast "modal menu tetap Rp X, ubah di form menu", atau tanyakan.
- Bukti: `KitchenQcTest.php` → `test_resep_dikosongkan_hpp_lama_tetap_dipakai` (lulus).

<a id="dp-21"></a>

### DP-21 · Rendah · Terbukti: Takaran dapur: nama takaran yang dihapus lalu dipakai takaran lain mengubah resep; isi takaran sangat kecil tersimpan 0

> **Sudah diperbaiki 24 Desember 2026.** Resep yang takarannya dihapus tetap memakai jumlah gram yang sama, tidak pindah ke takaran lain. Kalau isi takaran diubah, muncul "Jumlahnya di N resep ikut berubah". Isi takaran minimal 0,01. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:201-235` (`saveIngredient`, `round(size, 2)`); `app/Services/RecipeService.php:91-100` (`syncMeasures`, mencocokkan takaran resep lewat nama).
- Skenario: (a) Bahan punya "sdm" (13 g) dan "sdt" (4 g). Hapus "sdm", ganti nama "sdt" jadi "sdm", simpan → resep "2 sdm" (26 g) diam-diam jadi 8 g. (b) Isi takaran "0,004" lolos validasi (lebih dari 0) tapi tersimpan 0 → takaran itu tidak bisa dipakai.
- Dampak: HPP/pemotongan stok berubah tanpa disadari; kasusnya jarang.
- Arah perbaikan: validasi isi takaran minimal 0,01; beri tahu berapa resep yang ikut berubah saat takaran diubah.
- Bukti: `KitchenQcMoreTest.php` → `test_takaran_yang_dihapus_lalu_namanya_dipakai_takaran_lain_resep_ikut_berubah`, `test_isi_takaran_sangat_kecil_tersimpan_nol` (lulus).

<a id="dp-22"></a>

### DP-22 · Rendah · Terbukti: Angka sangat besar di form bahan lolos validasi; di MySQL kemungkinan jadi halaman error

> **Sudah diperbaiki 24 Desember 2026.** Isi kemasan maksimal 10 juta, harga kemasan 100 juta, stok 1 miliar, dan total belanja dibatasi. Semuanya memberi pesan. Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:201-235` (tidak ada batas atas untuk isi kemasan, harga, batas menipis, stok awal); kolom `fnb_ingredients.pack_size/pack_price/min_stock` bertipe unsigned integer (maks ± 4,29 miliar). Hal serupa: subtotal belanja = jumlah × harga bisa sampai 10 triliun, melebihi kolom `subtotal`/`total`.
- Skenario: Salah tempel angka 99.999.999.999 di "harga".
- Dampak: di SQLite (test) tersimpan; di MySQL mode ketat mestinya ditolak database → halaman error 500, bukan pesan validasi.
- Yang belum bisa dipastikan: perilaku di MySQL sungguhan (saya database lokal tidak disentuh).
- Arah perbaikan: tambah `max` di validasi (mis. harga ≤ 100.000.000, isi ≤ 10.000.000) dan batasi subtotal.
- Bukti: `KitchenQcMoreTest.php` → `test_angka_sangat_besar_lolos_validasi_form_bahan` (lulus di SQLite: validasi tidak menolak).
- Cek ulang: terbukti di MySQL. Harga 99.999.999.999 membuat simpan gagal dengan error 500, bahan tidak tersimpan.

<a id="dp-23"></a>

### DP-23 · Rendah · Terbukti: Jendela resep / bahan tertutup saat klik di luar, isian hilang tanpa tanya

> **Sudah diperbaiki 25 Desember 2026.** Kalau isiannya sudah berubah, menyentuh luar jendela atau menekan X menampilkan "Isian belum disimpan. Tutup saja?". Kalau belum ada yang diubah, jendela langsung tertutup. Dicek di browser, lebar 360 dan 1366 px.

- Lokasi: `resources/views/components/fnb/⚡ingredients.blade.php:681` (modal memakai `@click.outside`).
- Skenario: Sedang mengisi resep 8 baris di HP, jari menyentuh area gelap di luar jendela.
- Dampak: jendela tertutup, semua isian yang belum disimpan hilang.
- Arah perbaikan: tanya dulu bila ada perubahan, atau jangan tutup lewat klik luar untuk form panjang.
- Bukti: jejak kode Blade; perlu dicoba di perangkat.

## Belum dicek

- Perilaku di MySQL sungguhan untuk angka kebesaran (temuan DP-22) — database lokal tidak disentuh.
- Hal yang hanya bisa dilihat di browser/HP: WhatsApp terbuka atau diblokir setelah tombol "Pesan ke supplier" di baris; kolom angka di form hitung sisa (temuan DP-9); klik ganda cepat pada "Simpan belanja"/"Konfirmasi terima"; dua perangkat menerima pesanan yang sama pada saat bersamaan; tampilan tabel di layar HP kecil.
- Tanggal belanja untuk pengguna WITA/WIT (batas "tidak boleh setelah hari ini" memakai jam Jakarta): antara pukul 00.00–02.00 waktu setempat tanggal "hari ini" mereka mungkin ditolak. Belum dicoba.
- Gambar/tangkapan layar di halaman panduan untuk topik dapur (apakah masih sama dengan layar sekarang).

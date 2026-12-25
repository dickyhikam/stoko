# Barang, stok, pembelian, supplier, dan opname

[← Ringkasan QC](README.md)

16 fitur · 25 temuan (2 Tinggi, 17 Sedang, 6 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Daftar Barang / Menu
- Lokasi: `/barang` — menu samping "Katalog › Barang" (Toko) atau "Katalog › Menu" (Warung); menu bawah "Barang" / "Menu".
- Siapa: owner dan admin (kasir ditolak); Toko dan Warung; semua paket.
- Cara pakai:
  1. Buka halaman. Di atas ada kartu angka "Semua", "Stok Menipis", "Stok Habis", "Hampir Expired". Ketuk salah satu untuk menyaring daftar. (Warung: kartu yang angkanya 0 disembunyikan.)
  2. Ketik atau scan di kotak "Cari nama atau barcode…" (Warung: "Cari nama menu…"). Barcode harus cocok persis.
  3. Ketuk chip kategori: "Semua kategori", nama kategori, atau "Tanpa kategori".
  4. Daftar memuat 20 baris dulu. Ketuk "Tampilkan lebih banyak" untuk 20 berikutnya.
  5. Ketuk baris barang (atau ikon pensil "Ubah") untuk membuka form ubah. Ikon "+" ("Atur stok") membuka jendela Atur Stok. Ikon kamera ("Ajari kamera") membuka jendela ajari kamera.
  6. Tombol kanan atas: "Import", "Tambah", dan khusus Warung "Pilihan".
- Aturan: pencarian hanya mencocokkan nama. "Stok Menipis" = "Hitung stok" hidup dan stok di atas 0 tetapi ≤ min. stok. "Stok Habis" = "Hitung stok" hidup dan stok ≤ 0. "Hampir Expired" = punya tanggal kadaluarsa antara hari ini sampai 30 hari ke depan. Label di baris: "Nonaktif", "Habis", "Menipis", "tanpa stok", dan "exp …".
- Hasil yang benar: daftar dan angka kartu sesuai isi toko; bila kosong atau pencarian tidak ketemu, muncul pesan yang menjelaskan.
- Status QC: Ada temuan (BR-6, BR-7, BR-10, BR-17, BR-25)

### 2. Tambah / Ubah Barang (Menu)
- Lokasi: `/barang/baru` dan `/barang/{id}/ubah` — dari Daftar Barang ketuk "Tambah", atau ketuk barangnya.
- Siapa: owner dan admin; Toko dan Warung; semua paket (Paket Gratis dibatasi 150 barang, lihat fitur 7).
- Cara pakai:
  1. (Opsional) ketuk "Tambah foto" — "Opsional · JPG/PNG maks. 2 MB". Bila sudah ada foto: "Ganti foto" / "Hapus foto".
  2. Bagian "Identitas": isi "Nama barang*" (contoh di kotak: "Misal: Indomie Goreng"), "Barcode (opsional)" ("Scan atau ketik"), pilih "Kategori" (atau "Tanpa kategori"), isi "Satuan*".
  3. Bagian "Harga": isi "Harga beli*" dan "Harga jual*". Di bawahnya muncul "Untung per pcs" (atau "Rugi per pcs") dan persennya dari harga beli. Bila harga beli kosong: "Isi harga beli untuk melihat estimasi untung otomatis."
  4. Khusus Warung: bagian "Pilihan (topping, level, kuah)" untuk menempelkan kelompok pilihan ke menu.
  5. Bagian "Stok & status": tombol geser "Hitung stok", "Tampil di kasir", "Punya tanggal kadaluarsa"; isi "Stok saat ini*", "Min. stok*", dan "Tanggal expired" (lihat fitur 4, 5, 6).
  6. Ketuk "Tambah Barang" (atau "Simpan Perubahan"). "Batal" untuk kembali.
- Aturan: nama wajib, minimal 2 huruf; barcode maksimal 64 karakter; satuan wajib, maksimal 20 karakter; harga beli, harga jual, stok, min. stok angka bulat ≥ 0; foto harus gambar, maksimal 2 MB; kategori harus milik toko sendiri. Barang baru di Warung bawaannya satuan "porsi" dan "Hitung stok" mati; di Toko "pcs" dan hidup. Tidak ada tombol hapus barang.
- Hasil yang benar: kembali ke Daftar Barang dengan pesan "Barang berhasil ditambahkan" / "Barang berhasil diperbarui" (Warung: "Menu …"); barang langsung bisa dijual bila "Tampil di kasir" hidup.
- Status QC: Ada temuan (BR-2, BR-4, BR-5, BR-7, BR-11, BR-15, BR-16, BR-17)

### 3. Atur Stok cepat (Masuk / Keluar / Set)
- Lokasi: `/barang` — ikon "+" ("Atur stok") di baris barang.
- Siapa: owner dan admin; Toko dan Warung; semua paket. Ikon hanya muncul untuk barang yang "Hitung stok"-nya hidup.
- Cara pakai:
  1. Ketuk ikon "+" di baris barang. Jendela "Atur Stok" menampilkan "Stok sekarang" dan "Jadi" (perkiraan setelah disimpan).
  2. Pilih jenis: "Masuk", "Keluar", atau "Set".
  3. Isi "Jumlah" (atau ketuk chip "+5", "+10", "+20", "+50", "+100").
  4. (Opsional) isi "Catatan" — contoh di kotak: "Misal: Restok dari supplier".
  5. Ketuk "Simpan Stok". "Batal" untuk menutup.
- Aturan: "Jumlah" angka bulat minimal 1. "Masuk" menambah, "Keluar" mengurangi (tidak bisa di bawah 0), "Set" mengganti stok jadi angka itu. Setiap simpan menulis satu baris Riwayat Stok.
- Hasil yang benar: pesan "Stok berhasil diperbarui", stok di daftar berubah, dan Riwayat Stok mencatat perubahan yang benar-benar terjadi.
- Status QC: Ada temuan (BR-3, BR-12)

### 4. Hitung stok dan alarm stok menipis
- Lokasi: form barang, bagian "Stok & status".
- Siapa: owner dan admin; Toko dan Warung.
- Cara pakai:
  1. Hidupkan "Hitung stok" (petunjuk di layar: "Matikan untuk menu yang dibuat saat dipesan").
  2. Isi "Stok saat ini*" dan "Min. stok*" ("Alarm saat stok ≤ angka ini").
  3. Simpan.
- Aturan: bila "Hitung stok" mati, kotak stok disembunyikan, barang diberi label "tanpa stok", tidak ikut dihitung "Stok Habis"/"Stok Menipis", dan penjualan tidak mengurangi stok. Angka stok lama tetap tersimpan dan muncul lagi bila dihidupkan kembali.
- Hasil yang benar: barang muncul di kartu "Stok Menipis" saat stok ≤ min. stok dan di "Stok Habis" saat 0.
- Status QC: Ada temuan (BR-2, BR-17)

### 5. Menyembunyikan barang dari kasir ("Tampil di kasir")
- Lokasi: form barang, bagian "Stok & status".
- Siapa: owner dan admin; Toko dan Warung.
- Cara pakai: matikan tombol geser "Tampil di kasir" ("Matikan sementara kalau sedang tidak dijual"), lalu simpan. Hidupkan lagi untuk menjual kembali.
- Aturan: barang yang dimatikan diberi label "Nonaktif" di daftar, tidak muncul di layar Jual, dan tidak bisa dicari di Tambah Pembelian maupun Mulai Opname. Ini satu-satunya cara "menyingkirkan" barang, karena hapus tidak ada.
- Hasil yang benar: barang hilang dari layar Jual tetapi datanya tetap ada.
- Status QC: Ada temuan (BR-7, BR-14)

### 6. Tanggal kadaluarsa dan peringatan "Hampir Expired"
- Lokasi: form barang ("Punya tanggal kadaluarsa", "Tanggal expired"); kartu "Hampir Expired" di `/barang`; juga daftar peringatan di Beranda.
- Siapa: owner dan admin; Toko dan Warung.
- Cara pakai:
  1. Di form barang hidupkan "Punya tanggal kadaluarsa" ("Makanan, minuman, atau obat yang bisa expired").
  2. Pilih "Tanggal expired" (kalender hanya menawarkan hari ini ke depan).
  3. Simpan. Di Daftar Barang, ketuk kartu "Hampir Expired" untuk melihat barang yang kadaluarsa dalam 30 hari.
- Aturan: satu barang hanya punya satu tanggal. Baris barang menampilkan "exp tanggal".
- Hasil yang benar: barang yang mendekati atau sudah lewat tanggal kadaluarsa terlihat sebagai peringatan.
- Status QC: Ada temuan (BR-10)

### 7. Batas jumlah barang Paket Gratis (150)
- Lokasi: berlaku di `/barang/baru` dan `/barang/import`.
- Siapa: toko di Paket Gratis. Masa coba dan Paket Lengkap tidak dibatasi.
- Cara pakai: tidak ada langkah khusus; batas dicek saat menyimpan barang baru dan saat menekan tombol import.
- Aturan: yang dihitung semua barang, termasuk yang "Nonaktif". Saat sudah 150, barang baru ditolak: "Batas barang paket Gratis adalah 150. Naikkan paket untuk menambah lagi." Import ditolak bila jumlah sekarang + baris import melebihi 150: "Total barang setelah import akan melebihi batas paket (150). Naikkan paket atau kurangi baris." Barang yang sudah ada tetap bisa diubah dan dijual walau lebih dari 150 (misalnya setelah turun paket).
- Hasil yang benar: barang ke-151 tidak tersimpan dan pemilik tahu sebab serta jalan keluarnya.
- Status QC: Ada temuan (BR-7, BR-17)

### 8. Import Barang dari CSV
- Lokasi: `/barang/import` — dari Daftar Barang ketuk "Import".
- Siapa: owner dan admin; Toko dan Warung; semua paket (kena batas 150 di Paket Gratis).
- Cara pakai:
  1. Ketuk "Unduh contoh file" (`template-barang-tosellba.csv`; Warung `template-menu-tosellba.csv`). "Isi, lalu simpan sebagai CSV".
  2. Di "Unggah filenya" ketuk "Pilih file CSV" — "Diperiksa dulu sebelum disimpan · maks. 2 MB".
  3. Baca hasil periksa: "N barang siap diimport" + "Cek dulu harga dan stoknya.", dan bila ada baris salah "N baris dilewati" beserta alasannya. Bila tidak ada yang lolos: "Belum ada yang bisa diimport".
  4. Ketuk "Import N Barang". Untuk mengganti file: "Ganti file" / "Pilih file lain".
- Aturan: hanya CSV (pemisah koma, titik koma, atau tab dikenali sendiri). Kolom wajib Toko: Nama, Harga beli, Harga jual, Stok; Warung tanpa Stok. Angka boleh ditulis "3500", "3.500", "Rp 3.500", "3500,00". Baris salah dilewati dengan alasan "Nama kosong", "Harga beli bukan angka (…)", "Harga jual bukan angka (…)", "Stok bukan angka". Judul kolom tidak dikenal: "Kolom "…" tidak ditemukan. Samakan judul kolomnya dengan contoh file." Bukan CSV (mis. .xlsx): "File harus CSV. Di Excel: File › Simpan sebagai › CSV. Di Google Sheets: File › Download › CSV." Kategori yang belum ada dibuat otomatis. Semua baris selalu jadi barang baru.
- Hasil yang benar: semua baris yang lolos masuk, pesan "N barang berhasil diimport", lalu kembali ke Daftar Barang.
- Status QC: Ada temuan (BR-8, BR-9, BR-15, BR-17, BR-19)

### 9. Kategori
- Lokasi: Warung: `/menu/pilihan` — "Katalog › Pilihan menu" atau tombol "Pilihan" di halaman Menu. Toko: tidak ada halaman kategori.
- Siapa: owner dan admin; hanya Warung (Toko membuka alamat itu mendapat "halaman tidak ditemukan").
- Cara pakai (Warung):
  1. Di bagian "Kategori & pilihan menu", ketik nama di kotak "Kategori baru, mis. Minuman", ketuk "Tambah".
  2. Ganti cara tampil kategori: "Biasa" atau "Prasmanan".
  3. Hapus kategori: konfirmasi "Hapus kategori X? Menunya tetap ada, hanya tanpa kategori."
  4. Pasang kategori ke barang lewat pilihan "Kategori" di form barang/menu.
- Aturan: nama kategori 2–60 karakter. Tidak ada ubah nama. Nama kembar tidak dicegah.
- Hasil yang benar: kategori baru muncul di pilihan "Kategori" form dan sebagai chip saringan di daftar.
- Status QC: Ada temuan (BR-5, BR-17)

### 10. Ajari kamera dan Kenali barang tanpa barcode
- Lokasi: `/barang` — spanduk "BARU — Barang tanpa barcode? Ajari kamera" ("Lihat caranya") dan ikon kamera di baris barang; dipakai di layar Jual (kamera, tab "Barang", tombol "Kenali").
- Siapa: owner dan admin untuk mengajari; hanya Toko; butuh fitur paket `visual_scan` (masa coba dan Paket Lengkap; Paket Gratis tidak).
- Cara pakai:
  1. Di Daftar Barang ketuk ikon kamera pada barang yang tidak punya barcode. Pertama kali muncul "Menyiapkan kamera & pengenal barang… (sekali saja, ±8 MB)".
  2. Ikuti tips: "Cahaya terang", "Latar polos", "Satu barang di bingkai".
  3. Ketuk "Mulai rekam 8 foto", lalu putar barang pelan-pelan ("Merekam n/8 — putar barang pelan-pelan").
  4. Selesai: "Selesai! Barang ini sudah dikenali kamera." Untuk mengulang dari nol: "Hapus data".
  5. Di layar Jual: buka kamera, pilih tab "Barang", arahkan ke barang, ketuk "Kenali", lalu pilih barang yang benar di "Ini barang apa? Pilih yang benar" (atau "Bukan semuanya — coba lagi").
- Aturan: maksimal 20 contoh per barang; pilihan yang dibenarkan kasir ikut menambah contoh. Yang disimpan bukan fotonya, hanya "sidik jari" angka. Barang nonaktif tidak pernah ditebak.
- Hasil yang benar: barang yang sudah diajari muncul sebagai tebakan teratas; barang toko lain tidak pernah ikut.
- Status QC: Perlu cek manual di perangkat (kamera, unduhan model, kecepatan di HP murah). Bagian server: Ada temuan (BR-18)

### 11. Scan barcode di form dan pencarian
- Lokasi: kotak "Barcode (opsional)" di form barang; kotak "Cari / scan barang…" di Tambah Pembelian dan Mulai Opname.
- Siapa: owner dan admin.
- Cara pakai: taruh kursor di kotaknya lalu tembak barcode dengan alat scan (alat scan mengetik angkanya). Di pembelian/opname hasil pencarian muncul, lalu ketuk barangnya.
- Aturan: pencarian di pembelian/opname mencocokkan nama (sebagian) atau barcode (persis), hanya barang aktif. Tombol Enter dari alat scan tidak menambahkan barang.
- Hasil yang benar: barang dengan barcode itu muncul sebagai hasil.
- Status QC: Perlu cek manual di perangkat (alat scan sungguhan); Ada temuan (BR-4, BR-14, BR-25)

### 12. Supplier
- Lokasi: `/supplier` — "Stok › Supplier"; halaman "Lainnya" → "Supplier" ("Daftar pemasok barang").
- Siapa: owner dan admin; Toko dan Warung; butuh fitur paket `stock_tools` (masa coba dan Paket Lengkap). Di Paket Gratis menunya bergembok dan owner diarahkan ke halaman paket.
- Cara pakai:
  1. Ketuk "+ Tambah". Isi "Nama*", "Nomor HP", "Alamat supplier" (bisa cari di peta: "Cari di peta, mis. Jl. Mawar Sleman" → "Cari", atau "Lokasi saya", "Hapus titik"), "Catatan". Ketuk "Simpan".
  2. Cari dengan kotak "Cari nama / HP…".
  3. Ketuk "Ubah" untuk mengubah; ikon tempat sampah untuk menghapus (konfirmasi "Hapus supplier ini?").
- Aturan: nama wajib minimal 2 huruf; HP maksimal 30 karakter; alamat dan catatan maksimal 200 karakter. Daftar 20 per halaman.
- Hasil yang benar: pesan "Supplier ditambahkan" / "Supplier diperbarui" / "Supplier dihapus"; supplier bisa dipilih di Tambah Pembelian. Kosong: "Belum ada supplier."
- Status QC: Ada temuan (BR-15, BR-22). Peta: Perlu cek manual di perangkat.

### 13. Pembelian (restok) — daftar, tambah, posting
- Lokasi: `/pembelian`, `/pembelian/baru`, `/pembelian/{id}` — "Stok › Pembelian"; "Lainnya" → "Pembelian" ("Catat restok dari supplier").
- Siapa: owner dan admin; hanya Toko (Warung: halaman tidak ditemukan); butuh `stock_tools` (masa coba dan Paket Lengkap).
- Cara pakai:
  1. Di daftar ketuk "+ Tambah" → "Tambah Pembelian" ("Catat barang masuk dari supplier. Stok bertambah saat diposting.").
  2. "Pilih barang": ketik di "Cari / scan barang…"; tiap hasil menampilkan "Stok kini N · Beli Rp…"; ketuk untuk menambah. Menambah barang yang sama lagi menaikkan jumlahnya 1.
  3. Di "Daftar beli" isi "Harga beli" dan "Jumlah" tiap barang; "Subtotal" dihitung sendiri.
  4. "Detail pembelian": pilih "Supplier (opsional)" (atau "Tanpa supplier"), isi "Catatan (opsional)" ("mis. no. nota supplier"). Lihat "Total pembelian".
  5. Ketuk "Posting (stok bertambah)" untuk langsung menambah stok, atau "Simpan draft". (Di HP tombolnya "Posting" dan "Draft".)
  6. Draft diposting dari halaman detailnya: "Posting Pembelian (Stok +)", konfirmasi "Posting pembelian ini? Stok akan otomatis bertambah."
  7. Di daftar, saring dengan chip "Semua" / "Draft" / "Diposting" / "Dibatalkan".
- Aturan: nomor otomatis `PO-tanggal-urutan`. Jumlah minimal 1, harga minimal 0, catatan maksimal 200 karakter. Saat diposting: stok tiap barang bertambah, "Harga beli" barang diganti harga di pembelian ini, dan Riwayat Stok mencatat "Masuk" dengan catatan "Pembelian PO-…". Yang sudah diposting tidak bisa diposting dua kali. Tidak ada ubah, hapus, atau batal.
- Hasil yang benar: pesan "Pembelian disimpan & stok ditambah" (atau "Pembelian disimpan sebagai draft" / "Pembelian diposting & stok ditambah"); stok naik tepat sebesar jumlah beli. Kosong: "Belum ada pembelian."
- Status QC: Ada temuan (BR-14, BR-20, BR-21, BR-22)

### 14. Stok Opname — daftar, mulai, posting
- Lokasi: `/opname`, `/opname/baru`, `/opname/{id}` — "Stok › Stok opname"; "Lainnya" → "Stok Opname" ("Audit fisik vs sistem").
- Siapa: owner dan admin; hanya Toko; butuh `stock_tools` (masa coba dan Paket Lengkap).
- Cara pakai:
  1. Di daftar ("Hitung fisik vs sistem. Bantuan untuk cek selisih stok di gudang.") ketuk "+ Mulai" → "Mulai Opname" ("Isi jumlah fisik tiap barang. Saat diposting, stok barang yang sudah diisi disesuaikan; yang masih kosong tidak diubah.").
  2. "Hitung barang": cari satu per satu di "Cari / scan barang…", atau ketuk "Muat semua" (konfirmasi "Muat semua barang aktif ke opname?"; hanya barang yang stoknya dihitung). Barang yang sudah ada di daftar bertanda "Ke barisnya": ketuk atau scan ulang, layar pindah ke barisnya.
  3. Di "Daftar opname" tiap barang menampilkan "Sistem: N"; isi "Jumlah fisik" (kotaknya kosong dan bertanda "Belum" sampai diisi), lalu Enter untuk kembali ke kotak cari. Selisih tampil di sampingnya, dan jumlah yang belum dihitung tampil di atas daftar.
  4. (Opsional) isi "Catatan" ("mis. opname akhir bulan, gudang belakang"). Lihat "Ringkasan selisih": Lebih / Kurang / Sama.
  5. Ketuk "Posting (sesuaikan stok)" atau "Simpan draft".
  6. Draft diposting dari halaman detailnya: "Posting Opname (Sesuaikan Stok)", konfirmasi "Posting opname ini? Stok sistem akan disesuaikan ke jumlah fisik.", didahului "N barang belum dihitung, stoknya tidak diubah." kalau ada yang kosong. Draft tanpa satu pun hitungan tidak bisa diposting.
- Aturan: nomor otomatis `SO-tanggal-urutan`. Angka "Sistem" diambil saat barang dimasukkan ke daftar. Saat diposting, barang yang selisihnya bukan 0 stoknya diganti jadi "Jumlah fisik" dan Riwayat Stok mencatat "Penyesuaian" dengan catatan "Opname SO-…". Draft tidak bisa diubah atau dihapus.
- Hasil yang benar: pesan "Opname disimpan & stok disesuaikan" (atau "Opname disimpan sebagai draft" / "Opname diposting & stok disesuaikan"); stok sistem sama dengan isi rak. Kosong: "Belum ada opname."
- Status QC: Ada temuan (BR-1, BR-3, BR-14, BR-21, BR-23)

### 15. Riwayat Stok
- Lokasi: `/laporan/riwayat-stok` — "Stok › Riwayat stok"; "Lainnya" → "Riwayat Stok" ("Pergerakan stok masuk/keluar"); juga dari halaman Laporan.
- Siapa: owner dan admin; hanya Toko; semua paket (tidak butuh `stock_tools`).
- Cara pakai:
  1. Pilih rentang: "Hari Ini", "Minggu Ini" (bawaan), "Bulan Ini".
  2. Pilih jenis: "Semua", "Masuk", "Keluar", "Penyesuaian".
  3. Pilih barang di dropdown (bisa diketik) — "Semua Barang" atau satu barang.
  4. Daftar 25 baris per halaman, terbaru di atas. Mengganti saringan mengembalikan ke halaman 1.
- Aturan: isinya dari penjualan ("Penjualan INV-…"), batal jual ("Void …"), pembelian, opname, dan Atur Stok. Kosong: "Belum ada pergerakan stok pada periode ini."
- Hasil yang benar: setiap perubahan stok terlihat dengan arah (+/−) dan jumlah yang benar.
- Status QC: Ada temuan (BR-2, BR-3, BR-13)

### 16. Hak akses dan pemisahan data (dicek, hasilnya benar)
- Kasir ditolak (403) di semua halaman area ini. Warung tidak bisa membuka Pembelian, Opname, Riwayat Stok (404). Toko tidak bisa membuka `/menu/pilihan` (404). Paket Gratis: owner diarahkan ke halaman paket saat membuka Supplier, Pembelian, Opname; Daftar Barang, Import, dan Riwayat Stok tetap terbuka.
- Barang, pembelian, opname, dan supplier toko lain tidak bisa dibuka lewat alamat langsung (404), tidak muncul di daftar atau pencarian, dan aksi langsung dengan id milik toko lain (Atur Stok, hapus data kamera, tambah ke pembelian/opname, hapus supplier, memalsukan isi `items`) tidak mengubah apa pun di toko lain.
- Bukti: `CekAksesTest.php` (7 test, 85 assert, semua lulus).

## Temuan

<a id="br-1"></a>

### BR-1 · Tinggi · Terbukti: Stok opname menimpa stok dengan hitungan lama — penjualan selama opname "hilang" dari stok

> **Sudah diperbaiki 23 Desember 2026.** Yang diterapkan selisihnya. Opname juga tidak bisa diposting dua kali.

- Lokasi: `resources/views/components/opname/⚡create.blade.php:100-125`, `resources/views/components/opname/⚡show.blade.php:23-43`
- Skenario: Gula stok sistem 10. Buka Mulai Opname, tambah Gula (tercatat "Sistem: 10"), isi "Jumlah fisik" 9 (hilang 1). Sebelum menekan "Posting", kasir menjual 2 (sistem jadi 8, di rak tinggal 7). Tekan "Posting (sesuaikan stok)" → stok jadi 9. Seharusnya 7. Sama untuk draft: dihitung saat sistem 10 / fisik 9, diposting beberapa hari kemudian setelah terjual 5 → stok jadi 9, seharusnya 4. Riwayat Stok mencatat −1 padahal stok nyatanya naik dari 8 ke 9.
- Dampak: stok sistem lebih besar dari isi rak setiap kali opname dilakukan sambil toko buka, atau draft diposting belakangan; kasir bisa menjual barang yang sudah tidak ada dan nilai stok di laporan salah. Pembelian yang masuk di sela itu juga terhapus dari stok.
- Arah perbaikan: saat posting, kunci barang lalu bandingkan stok sekarang dengan angka "Sistem" yang tersimpan; bila berbeda, terapkan selisihnya (fisik − sistem saat dihitung) ke stok terbaru, atau tampilkan barang yang berubah dan minta hitung ulang.
- Bukti: `ReproTinggiTest.php` — `test_bug1_opname_menimpa_penjualan_yang_terjadi_selama_menghitung` (stok akhir 9, benar 7; riwayat −1) dan `test_bug1_draft_opname_diposting_belakangan_memakai_hitungan_lama` (Gula 9, benar 4). Keduanya lulus = bug terulang.

<a id="br-2"></a>

### BR-2 · Tinggi · Terbukti: Menyimpan "Ubah Barang" mengembalikan stok ke angka saat form dibuka, dan perubahan stok lewat form tidak tercatat

> **Sudah diperbaiki 23 Desember 2026.** Stok hanya berubah kalau angkanya diganti, sebesar selisihnya, dan tercatat di Riwayat Stok (termasuk stok awal barang baru). Stok awal lewat import belum dicatat.

- Lokasi: `resources/views/components/products/⚡form.blade.php:60,80,106-108` (ubah), `:117` (barang baru)
- Skenario: Indomie stok 10. Owner membuka Ubah Barang untuk ganti harga. Selagi form terbuka kasir menjual 2 (stok 8). Owner mengubah "Harga jual" lalu "Simpan Perubahan" → stok kembali 10. Seharusnya tetap 8. Kedua: mengganti "Stok saat ini" dari 10 ke 3 lewat form → stok berubah tetapi Riwayat Stok dan Catatan Perubahan tidak mencatat apa pun. Stok awal barang baru (form maupun import) juga tanpa catatan.
- Dampak: penjualan yang terjadi selagi form terbuka kembali ke stok (mudah terjadi di toko yang ramai); siapa pun dengan akses admin bisa mengubah stok tanpa jejak, sehingga selisih stok tidak bisa dilacak.
- Arah perbaikan: saat mengubah barang, jangan ikut menyimpan `stock` kecuali angkanya memang diganti pengguna; bila diganti (dan untuk stok awal barang baru), tulis `StockMovement` sebesar selisihnya.
- Bukti: `ReproTinggiTest.php` — `test_bug2_simpan_form_ubah_barang_mengembalikan_stok_lama` (stok 10, seharusnya 8; 0 baris riwayat) dan `test_bug2_ganti_stok_lewat_form_tidak_tercatat_di_riwayat` (10 → 3 dan stok awal 40: 0 baris `stock_movements`, 0 `stock.changed`). Keduanya lulus = bug terulang.
- Cek ulang: terbukti di Chrome dan MySQL. Stok 19, terjual 4, setelah "Simpan Perubahan" stok kembali 19.

<a id="br-3"></a>

### BR-3 · Sedang · Terbukti: Angka "Penyesuaian" punya dua arti, sehingga Riwayat Stok dan Catatan Perubahan menampilkan angka yang salah

> **Sudah diperbaiki 23 Desember 2026.** "Set" dan opname sama-sama menyimpan selisih bertanda, ditambah stok akhirnya (kolom `stock_after`). Baris "Set" lama tampil "Jadi N" karena selisihnya tidak pernah disimpan. Tes: `tests/Feature/AngkaLaporanStokTest.php`.

- Lokasi: `resources/views/components/products/⚡index.blade.php:72-82` (menyimpan stok baru), `resources/views/components/opname/⚡create.blade.php:117-123` dan `⚡show.blade.php:34-40` (menyimpan selisih), `resources/views/components/reports/⚡stock-movements.blade.php:104-107`, `resources/views/components/reports/⚡activity.blade.php:79-83`
- Skenario: Gula stok 80. Atur Stok → "Set" 50 (turun 30). Lalu opname: sistem 50, fisik 47 (turun 3). Riwayat Stok menampilkan "+50" untuk yang pertama dan "3" (tanpa tanda minus) untuk yang kedua. Catatan Perubahan menampilkan "Stok disetel jadi 50 pcs" dan "Stok disetel jadi -3 pcs". Seharusnya −30 dan −3 di Riwayat Stok, dan "jadi 47" di Catatan Perubahan.
- Dampak: pemilik membaca stok "bertambah 50" padahal berkurang 30; opname kurang terlihat seperti tambah; kalimat "disetel jadi -3" tidak masuk akal.
- Arah perbaikan: pilih satu arti untuk `quantity` jenis `adjust` (selisih bertanda), simpan itu juga dari "Set", dan tampilkan tanda minus di kedua layar.
- Bukti: `ReproSedangTest.php` `test_bug3_angka_penyesuaian_punya_dua_arti` (lulus): `quantity` tersimpan 50 dan −3; Riwayat Stok menampilkan "+50" dan "3"; Catatan Perubahan "Stok disetel jadi -3 pcs".

<a id="br-4"></a>

### BR-4 · Sedang · Terbukti: Barcode yang sama bisa dipakai dua barang (form barang dan import)

> **Sudah diperbaiki 23 Desember 2026.** Form barang dan import menolak barcode yang sudah dipakai barang lain atau muncul dua kali di file. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `resources/views/components/products/⚡form.blade.php:74`, `resources/views/components/products/⚡import.blade.php:197-207`
- Skenario: sudah ada "Indomie Goreng" barcode 8990001. Tambah Barang "Indomie Soto" dengan barcode 8990001 → tersimpan tanpa peringatan. Di layar Jual, scan 8990001 selalu memasukkan "Indomie Goreng". Seharusnya form menolak, seperti "Tambah cepat" di layar Jual yang sudah menolak ("Barcode ini sudah dipakai …").
- Dampak: barang kedua tidak pernah bisa dijual lewat scan; kasir menjual barang dan harga yang salah tanpa sadar.
- Arah perbaikan: tambahkan aturan barcode unik per toko di form dan import (abaikan barang itu sendiri saat mengubah).
- Bukti: `ReproSedangTest.php` `test_bug4_barcode_kembar_diterima_form` (lulus: 2 barang dengan barcode sama); `ProbeBTest.php` test_e (scan di layar Jual mengembalikan "Indomie Goreng").

<a id="br-5"></a>

### BR-5 · Sedang · Terbukti: Toko tidak punya cara membuat, mengganti nama, atau menghapus kategori

> **Sudah diperbaiki 23 Desember 2026.** Toko punya halaman Kategori (`/barang/kategori`) untuk menambah, mengganti nama, dan menghapus, serta "+ Kategori baru" di form barang. Nama kembar ditolak. Tes: `tests/Feature/PelangganAkunKategoriTest.php`.

- Lokasi: `routes/web.php` (rute `menu.options` hanya untuk `module:menu_options`), `resources/views/components/products/⚡form.blade.php:247-248` (pilihan "Kategori" hanya berisi kategori yang sudah ada)
- Skenario: toko baru (jenis Toko) membuka Tambah Barang → pilihan "Kategori" hanya "Tanpa kategori". Tidak ada tombol tambah kategori di form maupun di Daftar Barang. Membuka `/menu/pilihan` → halaman tidak ditemukan. Satu-satunya jalan: import CSV dengan kolom Kategori. Kategori yang salah ketik dari import tidak bisa diperbaiki atau dihapus.
- Dampak: kategori (chip saringan di daftar) praktis tidak terpakai untuk Toko.
- Arah perbaikan: beri pilihan "+ Kategori baru" di form barang, atau buka halaman kelola kategori untuk Toko.
- Bukti: `CekAksesTest.php` `test_toko_tidak_punya_halaman_pilihan_menu` (404); `ProbeCTest.php` test_p (form dan daftar barang tidak memuat kontrol tambah kategori).

<a id="br-6"></a>

### BR-6 · Sedang · Terbukti: Daftar kosong tanpa penjelasan: "Belum ada barang" tidak muncul untuk Toko, "Tidak ada … cocok" tidak muncul sama sekali

> **Sudah diperbaiki 23 Desember 2026.** Daftar kosong dan pencarian tanpa hasil sekarang dijelaskan. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/products/⚡index.blade.php:218` (blok `@empty` di baris 467-485 tidak pernah tercapai)
- Skenario: Toko baru tanpa barang membuka `/barang` → di bawah kartu angka hanya ruang kosong; pesan "Belum ada barang" beserta tombol tambah/import tidak tampil. Ketik kata yang tidak ada di kotak cari → layar kosong, pesan "Tidak ada barang cocok" tidak tampil (Toko dan Warung). Penyebab: untuk daftar tanpa kelompok, `$groups` selalu berisi satu kelompok (walau isinya kosong).
- Dampak: pengguna baru mengira halaman rusak; tidak ada petunjuk langkah pertama.
- Arah perbaikan: cek `$products->isEmpty()` sebelum mengelompokkan.
- Bukti: `ReproSedangTest.php` `test_bug6_pesan_daftar_kosong_tidak_muncul` (lulus: ketiga pesan tidak ada di HTML).

<a id="br-7"></a>

### BR-7 · Sedang · Terbukti: Barang tidak bisa dihapus; slot 150 Paket Gratis tidak bisa dikosongkan; barang "Nonaktif" tetap dihitung di kartu "Stok Habis" / "Stok Menipis"

> **Sudah diperbaiki 23 Desember 2026.** Form Ubah Barang punya tombol "Hapus": barang yang belum pernah tercatat dihapus, yang sudah pernah terjual, dibeli, atau diopname hanya dinonaktifkan supaya laporan lama tetap benar. Barang nonaktif tidak lagi dihitung di batas paket maupun kartu Stok Habis/Menipis; mengaktifkannya lagi dicek seperti menambah barang. Tes: `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/products/⚡form.blade.php:112` (batas memakai `Product::count()`), `resources/views/components/products/⚡index.blade.php:164-171` (hitungan kartu tanpa syarat aktif); tidak ada aksi hapus di `⚡form.blade.php` maupun `⚡index.blade.php`
- Skenario: barang salah input atau tidak dijual lagi hanya bisa dimatikan lewat "Tampil di kasir". Di Paket Gratis dengan 150 barang (30 di antaranya nonaktif), menambah barang baru tetap ditolak "Batas barang paket Gratis adalah 150…". Tiga puluh barang nonaktif berstok 0 itu juga membuat kartu "Stok Habis" menunjukkan 30, sementara Beranda (hanya barang aktif) menunjukkan 0. Kata kunci pencarian Panduan untuk topik barang memuat "hapus" (`app/Support/GuideTopics.php:37`), padahal hapus tidak ada.
- Dampak: daftar makin kotor (apalagi setelah import dobel, lihat BR-9), batas paket terasa tidak adil, angka peringatan stok tidak bisa dipercaya.
- Arah perbaikan: sediakan hapus (arsip bila sudah pernah terjual), atau jangan hitung barang nonaktif di batas paket dan di kartu peringatan.
- Bukti: `ReproSedangTest.php` `test_bug7_barang_nonaktif_ikut_dihitung` (lulus). Tidak adanya hapus: jejak kode (tidak ada pemanggilan hapus `Product` di `app/` dan `resources/`).

<a id="br-8"></a>

### BR-8 · Sedang · Terbukti: Import di atas kira-kira 4.000 baris: pratinjau berhasil, tombol "Import N Barang" gagal

> **Sudah diperbaiki 23 Desember 2026.** Pratinjau hanya memuat 100 baris pertama dan file dibaca ulang saat disimpan; 4.500 baris tersimpan. Sekalian ditemukan bug lain: aksinya bernama `commit`, nama milik Livewire di browser, sehingga tombol "Import N Barang" tidak menyimpan apa pun berapa pun jumlah barisnya. Aksinya sudah diganti nama dan ada tes yang menolak nama seperti itu. Tes: `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/products/⚡import.blade.php:150-162` (semua baris disimpan di properti publik `rows`), `config/livewire.php:277` (`payload.max_size` 1 MB)
- Skenario: unggah CSV 4.500 baris (sekitar 250 KB, jauh di bawah "maks. 2 MB") → pratinjau "4500 barang siap diimport". Tekan "Import 4500 Barang" → server menjawab error 500 "Livewire request payload is too large (1063KB)". Tidak ada yang tersimpan dan tidak ada pesan yang bisa dipahami. 4.000 baris masih berhasil; batas persisnya tergantung panjang nama.
- Dampak: toko besar (grosir, minimarket) tidak bisa import sekali jalan dan tidak tahu harus memecah file.
- Arah perbaikan: jangan simpan semua baris di properti publik (simpan hasil periksa di file sementara/cache, baca ulang saat commit), atau batasi jumlah baris dengan pesan yang jelas.
- Bukti: `ReproSedangTest.php` `test_bug8_import_4500_baris_gagal_saat_commit` (lulus). `ProbeDTest.php`: 4000 baris (945 KB) → 200, tersimpan 4000; 4500 baris (1063 KB) → 500, tersimpan 0.

<a id="br-9"></a>

### BR-9 · Sedang · Terbukti: Import tidak mengenali barang yang sudah ada maupun baris kembar; barcode yang dirusak Excel diterima; angka desimal dibulatkan diam-diam

> **Sudah diperbaiki 23 Desember 2026.** Barcode yang sudah ada, kembar di file, atau dirusak Excel ditolak per baris. Nama yang sudah ada di toko atau di baris lain dilewati, kecuali keduanya punya barcode berbeda. Angka desimal yang dibulatkan disebut di pratinjau. Tes: `tests/Feature/KasirPemilikTest.php` dan `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/products/⚡import.blade.php:150-162` (periksa baris), `:183-209` (`commit()`)
- Skenario: toko sudah punya "Indomie Goreng". Import file berisi dua baris "Indomie Goreng" → jadi 3 barang bernama sama. Import file yang sama sekali lagi (misal karena ragu sudah masuk) → 5. Barcode 13 digit yang oleh Excel diubah jadi "8.99001E+12" (kelakuan umum Excel saat menyimpan CSV, dan contoh file sendiri berisi barcode 13 digit) disimpan apa adanya. Harga "27,5" jadi 28 dan stok "1,5" jadi 2 tanpa pemberitahuan. Pratinjau tidak menampilkan satu pun peringatan.
- Dampak: barang kembar yang tidak bisa dihapus (lihat BR-7), barcode tidak bisa di-scan, angka berubah tanpa diketahui.
- Arah perbaikan: di pratinjau tandai baris yang nama/barcode-nya sudah ada (lewati atau perbarui), tolak barcode berbentuk "E+" dengan petunjuk "ubah kolom barcode jadi Teks", dan beri tahu bila ada pembulatan.
- Bukti: `ReproSedangTest.php` `test_bug9_import_menggandakan_barang` (lulus: 3 lalu 5 "Indomie Goreng", barcode "8.99001E+12" tersimpan, "27,5" → 28, "1,5" → 2, daftar peringatan kosong).

<a id="br-10"></a>

### BR-10 · Sedang · Terbukti: Barang yang sudah lewat tanggal expired hilang dari "Hampir Expired" dan dari Beranda

> **Sudah diperbaiki 23 Desember 2026.** Barang yang sudah lewat tanggal ikut diperingatkan di Beranda dan di kartu "Cek Expired", selama stoknya masih ada. Tanggal wajib diisi kalau dinyalakan. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/products/⚡index.blade.php:155-158,169`, `app/Models/Product.php:84-89` (`scopeExpiringSoon`), `resources/views/components/products/⚡form.blade.php:84-85`
- Skenario: "Roti Kemarin" expired kemarin, "Roti Besok" expired besok. Kartu "Hampir Expired" menunjukkan 1 dan saringannya hanya menampilkan "Roti Besok"; Beranda juga hanya "Roti Besok". Barang yang sudah kadaluarsa — yang paling berbahaya — tidak muncul di peringatan mana pun. Tambahan: "Punya tanggal kadaluarsa" bisa dihidupkan tanpa mengisi tanggal; barang seperti itu tidak pernah diperingatkan.
- Dampak: peringatan berhenti tepat saat barang lewat tanggal, sehingga barang kadaluarsa tetap terjual.
- Arah perbaikan: ikutkan tanggal yang sudah lewat (beri label "Sudah expired"), dan wajibkan tanggal bila tombolnya hidup.
- Bukti: `ReproSedangTest.php` `test_bug10_barang_sudah_expired_hilang_dari_hampir_expired` (lulus).

<a id="br-11"></a>

### BR-11 · Sedang · Terbukti: Foto barang: file HEIC / AVIF / PDF membuat form error, dan foto di atas 2 MB baru ditolak saat tombol simpan ditekan

> **Sudah diperbaiki 23 Desember 2026.** Foto diperiksa begitu dipilih; HEIC atau PDF ditolak dengan pesan tanpa menghapus isian. Foto besar dikecilkan di browser (sisi terpanjang 1200 px) sebelum diunggah. Belum dicoba di iPhone sungguhan. Tes: `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/products/⚡form.blade.php:203` (`$photo->temporaryUrl()`), `:98-102` (aturan foto baru dicek di `save()`), `:221` (`<input type="file" wire:model="photo" accept="image/*">`)
- Skenario: (a) di Tambah Barang ketuk "Tambah foto", pilih `IMG_0001.heic` (format bawaan kamera iPhone) atau salah pilih PDF → halaman error (`FileNotPreviewableException`) dan isian form hilang. Seharusnya muncul pesan di bawah foto. (b) pilih foto kamera 3 MB → foto terunggah dan pratinjaunya tampil tanpa peringatan; setelah semua kolom diisi dan "Tambah Barang" ditekan baru muncul "Foto tidak boleh lebih dari 2048 kilobyte." Foto kamera HP sekarang umumnya di atas 2 MB, dan tidak ada pengecilan otomatis.
- Dampak: fitur foto sering gagal justru di HP (perangkat utama aplikasi ini); pesan "2048 kilobyte" tidak cocok dengan tulisan "maks. 2 MB" di layar.
- Arah perbaikan: validasi foto di `updatedPhoto()` (sebelum pratinjau), kecilkan gambar di browser sebelum diunggah (mis. sisi terpanjang 1200 px), dan tulis pesannya "maksimal 2 MB".
- Bukti: `ReproSedangTest.php` `test_bug11_foto_heic_membuat_form_error` (lulus: `FileNotPreviewableException`) dan `test_bug11_foto_di_atas_2mb_baru_ditolak_saat_simpan` (lulus; pesan tercetak "Foto tidak boleh lebih dari 2048 kilobyte."); `ProbeATest.php` test J (sama untuk pdf dan avif). Perlu cek di perangkat: apakah iPhone mengirim HEIC apa adanya atau sudah diubah jadi JPG.

<a id="br-12"></a>

### BR-12 · Sedang · Terbukti: Atur Stok: "Keluar" melebihi stok mencatat jumlah penuh; "Set" ke 0 ditolak; kotak "Jumlah" tidak bisa dikosongkan

> **Sudah diperbaiki 23 Desember 2026.** "Keluar" melebihi stok ditolak dengan pesan, "Set" ke 0 diterima, dan kotak Jumlah bisa dikosongkan. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `resources/views/components/products/⚡index.blade.php:57-86` (simpan), `:588` dan `:593-599` (kotak dan chip), `resources/views/components/ui/number-input.blade.php` (`onInput`)
- Skenario:
  - Gula stok 3. Atur Stok → "Keluar" 10 → stok jadi 0 (benar tidak minus) tetapi Riwayat Stok mencatat keluar 10, padahal yang keluar hanya 3. "Keluar" manual ikut dihitung sebagai barang hilang di Analisa usaha, jadi nilainya membengkak.
  - "Set" dengan jumlah 0 ditolak "Jumlah minimal harus 1.", jadi stok tidak bisa dinolkan lewat "Set" (harus pakai "Keluar" sebesar stok).
  - Kotak "Jumlah" diberi batas bawah 1: saat isinya dihapus untuk mengetik ulang, kotak langsung berisi "1" lagi, sehingga mengetik "20" setelahnya menjadi "120" (dari jejak kode; belum dilihat di HP).
  - Chip "+5", "+10", "+20", "+50", "+100" mengganti isi "Jumlah" (ketuk "+5" dua kali tetap 5); pada jenis "Set", chip "+50" berarti "stok jadi 50".
  - Stok disimpan dulu, riwayat ditulis sesudahnya, tanpa transaksi; penambahan memakai baca-lalu-tulis (`$p->stock += …`), bukan `increment()`.
- Dampak: riwayat dan nilai "barang hilang" tidak sesuai kenyataan; mengoreksi angka di jendela ini mudah salah.
- Arah perbaikan: catat jumlah yang benar-benar berubah (atau tolak bila melebihi stok); izinkan 0 untuk "Set"; biarkan kotak kosong sampai diisi; tulis chip tanpa tanda "+" atau buat benar-benar menambah; bungkus dalam transaksi dan pakai `increment()`/`decrement()`.
- Bukti: `ReproSedangTest.php` `test_bug12_atur_stok_keluar_melebihi_stok_dan_set_nol` (lulus: stok 3, "Keluar" 10 → stok 0, riwayat 10; "Set" 0 → error di `stockQty`). Chip: `⚡index.blade.php:595` (`$set('stockQty', N)` dengan tulisan "+N").

<a id="br-13"></a>

### BR-13 · Sedang · Terbukti: Riwayat Stok hanya bisa melihat sampai "Bulan Ini"; pilihan barang hanya 200 pertama; nama pengubah tidak tampil

> **Sudah diperbaiki 23 Desember 2026.** Ada pilihan Bulan Lalu, Semua, dan Pilih Tanggal; barang dicari lewat nama atau barcode; nama pengubah tampil; urutan pada detik yang sama sudah benar. Tes: `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/reports/⚡stock-movements.blade.php:18,30,40-46,50,66`
- Skenario: tanggal 2 Januari pemilik ingin melihat pergerakan stok Desember → hanya ada "Hari Ini", "Minggu Ini", "Bulan Ini"; data bulan lalu tidak bisa dibuka (kodenya sudah mengenal rentang "all" tetapi tombolnya tidak ada). Toko dengan lebih dari 200 barang: barang ke-201 dan seterusnya (urut nama) tidak ada di dropdown. Nama pengguna yang mengubah stok tersimpan (`user_id`) tetapi tidak ditampilkan. Urutan hanya memakai waktu, sehingga baris pada detik yang sama bisa tertukar.
- Dampak: jejak stok lama tidak bisa diperiksa justru saat dibutuhkan (awal bulan, mencari sebab selisih opname), dan tidak terlihat siapa yang mengubah.
- Arah perbaikan: tambah pilihan tanggal bebas atau "Semua", cari barang lewat server (bukan 200 pertama), tampilkan nama pengguna, urutkan `latest()->latest('id')`.
- Bukti: jejak kode pada baris di atas; `ProbeBTest.php` test_h (dua baris pada detik yang sama tampil tidak terbaru-dulu).

<a id="br-14"></a>

### BR-14 · Sedang · Terbukti: Pembelian dan opname tidak bisa diperbaiki: draft tidak bisa diubah/dihapus, yang sudah diposting tidak bisa dibatalkan

> **Sudah diperbaiki 23 Desember 2026.** Draft pembelian dan opname bisa diubah dan dihapus. Yang sudah diposting bisa dibatalkan: stok dibalik, dan harga beli kembali kalau belum diganti lagi. Pembelian yang diposting sebelum perbaikan ini tidak menyimpan harga lama, jadi hanya stoknya yang kembali. Modal pada transaksi yang sudah terjual di antaranya tidak dihitung ulang. Posting sekarang minta konfirmasi, Enter setelah scan langsung memasukkan barang, dan barang nonaktif bisa dicari. Tes: `tests/Feature/BarangStokTest.php`.

- Lokasi: `resources/views/components/purchases/⚡show.blade.php:23-53` (hanya ada `post()`), `resources/views/components/purchases/⚡create.blade.php:276,294` (tombol posting tanpa konfirmasi), `resources/views/components/opname/⚡show.blade.php:23-47`
- Skenario: di Tambah Pembelian salah ketik jumlah 100 (seharusnya 10) lalu ketuk "Posting (stok bertambah)" — tanpa konfirmasi → stok +100, "Harga beli" barang ikut diganti, dan total pembelian masuk ke Analisa usaha selamanya; tidak ada tombol ubah, batal, atau hapus. Draft yang salah juga hanya bisa diposting atau dibiarkan selamanya di daftar. Hal kecil lain di layar yang sama: barang nonaktif tidak bisa dicari; setelah scan harus mengetuk hasilnya karena Enter tidak berbuat apa-apa.
- Dampak: satu salah ketik merusak stok, harga beli, dan angka Analisa usaha tanpa jalan koreksi selain mengakali lewat Atur Stok.
- Arah perbaikan: izinkan ubah/hapus draft, sediakan "Batalkan" untuk yang sudah diposting (membalik stok dengan catatan), beri konfirmasi pada "Posting" di layar tambah.
- Bukti: jejak kode (ketiga komponen tidak punya aksi ubah/hapus/batal).

<a id="br-18"></a>

### BR-18 · Sedang · Dugaan: Data "Ajari kamera" disimpan dalam satu cache besar yang dibangun ulang setiap kasir membenarkan tebakan

> **Sudah diperbaiki 24 Desember 2026.** Data foto disimpan seperempat ukuran semula dan dibaca langsung dari database sedikit demi sedikit, tanpa cache besar. Satu toko menyimpan paling banyak 6.000 contoh; kalau penuh, yang dikurangi barang yang contohnya paling banyak. Data lama ikut dirapikan lewat migrasi. Terukur di komputer: 2.000 contoh dicocokkan dalam 55 milidetik. Belum dicoba dengan kamera HP sungguhan. Tes: `tests/Feature/LaporanDataTest.php`.

- Lokasi: `app/Services/VisualMatcher.php:59-83,127-140`
- Skenario: tiap contoh foto memakan sekitar 29 KB di cache. Dengan cache `database` (bawaan `config/cache.php`), kolomnya menampung 16 MB → penuh pada kira-kira 564 contoh (sekitar 28 barang × 20 contoh). Dengan cache `file`, memori 128 MB terancam pada kira-kira 125 barang yang diajari penuh. Cache dihapus setiap ada contoh baru, jadi sering dibangun ulang.
- Dampak: toko yang rajin mengajari kamera bisa mendapati "Kenali" melambat atau error.
- Arah perbaikan: simpan vektor lebih ringkas, batasi jumlah contoh per toko, dan jangan bangun ulang seluruh indeks untuk satu tambahan.
- Bukti: `ProbeCTest.php` test_q (ukuran terukur: 20 contoh = 581 KB). Yang belum bisa dipastikan: driver cache di server sungguhan dan perilaku nyata pada data sebesar itu.

<a id="br-19"></a>

### BR-19 · Sedang · Dugaan: Contoh file CSV terbuka dalam satu kolom di Excel berpengaturan Indonesia

> **Sudah diperbaiki 24 Desember 2026.** Import menerima file Excel (.xlsx) langsung, dan contoh filenya juga Excel dengan kolom barcode berformat teks. CSV tetap diterima. File `.xls` lama atau file rusak mendapat pesan yang jelas. Bolak-balik unduh, isi, dan unggah sudah dicoba di Chrome, tetapi file isiannya dibuat dengan program, belum dengan aplikasi Excel. Tes: `tests/Feature/LaporanDataTest.php`, `tests/Feature/ImportProductsTest.php`.

- Lokasi: `resources/views/components/products/⚡import.blade.php:60-74` (contoh ditulis dengan pemisah koma, tanpa BOM)
- Skenario: contoh file memakai koma. Excel dengan pengaturan wilayah Indonesia memakai titik koma (kodenya sendiri sudah tahu, lihat komentar baris 106), sehingga saat contoh dibuka semua isi tiap baris masuk kolom A. Pengguna yang lalu mengisi kolom B, C, … dan menyimpan kemungkinan besar mendapat pesan "Kolom … tidak ditemukan". Di Excel yang memakai koma, kolomnya terbaca tetapi barcode 13 digit di contoh tampil sebagai "8.99E+12" dan tersimpan begitu (lihat BR-9).
- Dampak: langkah pertama import langsung membingungkan bagi pengguna Excel.
- Arah perbaikan: sediakan contoh `.xlsx`, atau CSV titik koma dengan BOM; lebih baik lagi terima `.xlsx` langsung.
- Bukti: jejak kode. Yang belum bisa dipastikan: belum dicoba di Excel sungguhan dengan pengaturan wilayah Indonesia.

<a id="br-20"></a>

### BR-20 · Sedang · Terbukti: Daftar Pembelian: ganti chip saat berada di halaman 2 menampilkan "Belum ada pembelian." padahal datanya ada

> **Sudah diperbaiki 23 Desember 2026.** Ganti chip kembali ke halaman 1. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/purchases/⚡index.blade.php:16-25,42` (tidak ada `resetPage()` saat `status` berubah)
- Skenario: toko punya 25 pembelian (3 draft, 22 sudah diposting). Buka halaman 2 pada chip "Semua", lalu ketuk chip "Draft" → daftar kosong dengan tulisan "Belum ada pembelian." dan tombol halaman hilang. Seharusnya kembali ke halaman 1 dan menampilkan 3 draft. (Riwayat Stok dan Supplier sudah benar: keduanya kembali ke halaman 1.)
- Dampak: pemilik mengira tidak punya draft yang belum diposting, sehingga stoknya tidak pernah ditambahkan.
- Arah perbaikan: panggil `$this->resetPage()` saat `status` berubah (seperti di `reports/⚡stock-movements.blade.php:21-26`).
- Bukti: `ReproSedangTest.php` `test_bug_pembelian_ganti_chip_di_halaman_dua_menampilkan_daftar_kosong` (lulus: 3 draft ada, daftar berisi 0, HTML memuat "Belum ada pembelian.").

<a id="br-21"></a>

### BR-21 · Sedang · Terbukti: "15.000" di kotak "Harga beli" Pembelian terbaca Rp 15; "1.200" di "Jumlah fisik" opname terbaca 1

> **Sudah diperbaiki 23 Desember 2026.** Titik ribuan dibaca benar dan muncul otomatis di Pembelian dan Opname. Form "tambah cepat" di layar Jual punya masalah yang sama dan ikut diperbaiki.

- Lokasi: `resources/views/components/purchases/⚡create.blade.php:49-57` dan `:233-239`, `resources/views/components/opname/⚡create.blade.php:65-69` dan `:232-233`
- Skenario: di Tambah Pembelian, "Harga beli" adalah kotak angka polos (bukan kotak Rupiah seperti di form barang yang memberi titik ribuan sendiri). Ketik "15.000" → server memotongnya jadi 15 (`(int) "15.000"`); "Subtotal" jadi Rp 15 × jumlah. Bila diposting, "Harga beli" barang ikut berganti jadi Rp 15 dan laporan untung membengkak. Sama di opname: "Jumlah fisik" diketik "1.200" → tersimpan 1, dan saat diposting stok jadi 1. Seharusnya titik ribuan diabaikan (seperti kotak "Jumlah" di Atur Stok) atau ditolak.
- Dampak: salah harga beli atau salah stok tanpa pesan error; satu-satunya tanda adalah angka Subtotal atau selisih. Karena tanpa titik ribuan, angka besar juga sulit dibaca (150000 atau 1500000).
- Arah perbaikan: pakai komponen `x-ui.rupiah-input` / `x-ui.number-input` yang sudah ada, atau buang semua karakter bukan angka sebelum `(int)`.
- Bukti: `ReproSedangTest.php` `test_bug21_titik_ribuan_dipotong_jadi_desimal` (lulus: harga 15, `purchase_price` barang jadi 15, jumlah fisik 1). Perlu cek di perangkat: papan ketik HP mana yang menyediakan titik pada kotak ini (di komputer bisa).

<a id="br-22"></a>

### BR-22 · Sedang · Terbukti: Menghapus supplier menghilangkan nama supplier dari semua pembelian lama, tanpa peringatan

> **Sudah diperbaiki 24 Desember 2026.** Supplier yang dihapus hilang dari daftar pilihan, tetapi namanya tetap ada di pembelian lama. Konfirmasi hapusnya menjelaskan itu. Nama yang sudah hilang sebelum perbaikan ini tidak bisa dikembalikan. Tes: `tests/Feature/LaporanDataTest.php`.

- Lokasi: `resources/views/components/suppliers/⚡index.blade.php:73-77,123` (aksi `delete`, konfirmasi "Hapus supplier ini?"); kolom `purchases.supplier_id` (`nullOnDelete`)
- Skenario: supplier "PT Sumber Rejeki" punya pembelian PO-1 yang sudah diposting. Hapus supplier itu → di Daftar Pembelian PO-1 berubah jadi "Tanpa supplier" dan di halaman detailnya nama supplier hilang. Tidak bisa dikembalikan.
- Dampak: riwayat "beli dari siapa" hilang untuk semua pembelian lama supplier itu.
- Arah perbaikan: simpan nama supplier di baris pembelian (seperti `product_name` di item), atau larang hapus bila sudah dipakai dan sediakan "nonaktifkan".
- Bukti: `ReproSedangTest.php` `test_bug22_hapus_supplier_menghilangkan_nama_di_pembelian_lama` (lulus); `ProbeETest.php` test_t.

<a id="br-15"></a>

### BR-15 · Rendah · Terbukti: Tidak ada batas panjang nama dan batas angka — di MySQL berakhir halaman error

> **Sudah diperbaiki 24 Desember 2026.** Nama barang maksimal 255 huruf, harga dan stok maksimal 1 miliar, catatan 200 huruf. Berlaku di form barang, Atur Stok, import, supplier, pembelian, dan opname. Stok yang hasil akhirnya melewati 1 miliar juga ditolak. Daftar barang di pembelian dan opname tidak bisa lagi diisi langsung dari browser (dulu harga minus bisa dikirim lewat cara itu). Tes: `tests/Feature/BatasIsianTest.php`.

- Lokasi: `resources/views/components/products/⚡form.blade.php:72-85`, `resources/views/components/products/⚡import.blade.php:150-162`, `resources/views/components/suppliers/⚡index.blade.php` (nama), `resources/views/components/products/⚡index.blade.php:59-64,81` (`stockNote` tanpa aturan), `resources/views/components/opname/⚡create.blade.php:95` (catatan tanpa aturan)
- Skenario: nama barang 300 huruf, harga jual 5.000.000.000, atau stok 3.000.000.000 lolos validasi (di test SQLite tersimpan). Kolomnya `varchar(255)` / `int`, jadi di MySQL mode strict hasilnya halaman error 500, bukan pesan di bawah kolom. Catatan Atur Stok lebih dari 255 huruf: stok sudah berubah, lalu pencatatan riwayat gagal.
- Dampak: jarang terjadi, tetapi hasilnya halaman error tanpa penjelasan.
- Arah perbaikan: tambah `max:255` untuk teks dan batas atas untuk angka (mis. `max:2000000000`).
- Bukti: `ProbeCTest.php` test_r (validasi lolos untuk ketiganya). Yang belum dijalankan: error MySQL-nya sendiri (disimpulkan dari jenis kolom di migrasi).
- Cek ulang: error 500 di MySQL sudah terbukti untuk masalah sejenis di DP-22 dan AK-8. Form barangnya sendiri tidak dicoba di MySQL.

<a id="br-16"></a>

### BR-16 · Rendah · Terbukti: Barang bisa tersimpan dengan harga jual Rp 0, dan angka untung tidak konsisten saat jual di bawah modal

> **Sudah diperbaiki 24 Desember 2026.** Harga jual Rp 0 ditanyakan dulu, dan baru tersimpan kalau tombol simpan ditekan sekali lagi. Harga jual di bawah harga beli ditulis "Rugi per pcs", dan persennya diberi nama "Dari harga beli". Tes: `tests/Feature/AngkaMenyesatkanTest.php`.

- Lokasi: `resources/views/components/products/⚡form.blade.php:27-30,78-81` (nilai bawaan 0 lolos `required`), `:152-157` (`getMarginProperty`)
- Skenario: isi nama saja lalu "Tambah Barang" → tersimpan dengan harga jual Rp 0 tanpa peringatan, padahal kolomnya bertanda *. Harga jual di bawah harga beli: "Untung per pcs" menampilkan Rp 0 sementara "Margin" menampilkan persen minus.
- Dampak: barang gratis tidak sengaja di kasir; angka untung menyesatkan.
- Arah perbaikan: beri peringatan/konfirmasi bila harga jual 0 atau di bawah harga beli; tampilkan rugi apa adanya.
- Bukti: `ReproSedangTest.php` `test_bug16_barang_tersimpan_dengan_harga_jual_nol` (lulus). Bagian untung/margin: jejak kode.

<a id="br-17"></a>

### BR-17 · Rendah · Terbukti: Kata-kata yang kurang pas

> **Sudah diperbaiki 25 Desember 2026.** Judul tab, pesan validasi, dan petunjuk "Hitung stok" mengikuti jenis usaha. Form memakai satu kata, "kedaluwarsa". Dokumen yang sudah diposting berlabel "Diposting". Lencana kategori menghitung semua isinya, bukan yang dimuat saja. "Muat semua" hanya memuat barang yang stoknya dihitung dan menyebut jumlah yang benar-benar ditambahkan. Empat butir lain (pesan batas paket, teks layar kosong, import Excel, kategori kembar) sudah dibetulkan di kelompok sebelumnya. Chip "Cek Expired" di Daftar Barang sengaja tidak diubah: itu kata yang dipakai pemilik toko. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: lihat tiap butir
- Skenario:
  - Warung: judul halaman form tetap "Barang" (`products/⚡form.blade.php:17`) dan import "Import Barang" (`products/⚡import.blade.php:16`); pesan validasi menyebut "Nama barang" (`⚡form.blade.php:87`); pesan batas paket menyebut "barang" (`app/Support/PlanLimits.php:205`); teks layar kosong "Coba kata kunci lain atau tambah barang baru." / "Mulai catat barang yang dijual…" (`products/⚡index.blade.php:472`).
  - Toko: petunjuk "Hitung stok" berbunyi "Matikan untuk menu yang dibuat saat dipesan" (`⚡form.blade.php:313`).
  - Tombol dan teks menyebut "Import dari Excel" / "Import dari Excel/CSV" (`⚡index.blade.php:237,472,480,681`), padahal file Excel (.xlsx) ditolak; yang diterima hanya CSV.
  - Pembelian dan opname yang sudah diposting diberi label "Tersimpan" (`purchases/⚡index.blade.php:41`), padahal draft juga "disimpan".
  - Satu form memakai "kadaluarsa" dan "expired" bergantian (`⚡form.blade.php:315,346`).
  - Warung: lencana "N menu" di kartu kategori hanya menghitung menu yang sudah dimuat (20 pertama).
  - Opname "Muat semua": pesan "N barang dimuat" menghitung semua barang aktif, bukan yang benar-benar ditambahkan (`opname/⚡create.blade.php:62`); barang yang "Hitung stok"-nya mati ikut dimuat.
  - Kategori bernama sama bisa dibuat dua kali (Warung).
- Dampak: membingungkan, terutama pengguna Warung yang membaca kata "barang".
- Arah perbaikan: pakai istilah dari `BusinessType::term('product')` di semua teks itu; ganti "Tersimpan" jadi "Diposting"; tulis "Import dari CSV".
- Bukti: `ReproSedangTest.php` `test_bug17_kata_barang_di_layar_warung` dan `test_bug17_muat_semua_memuat_barang_tanpa_hitung_stok` (lulus); `ProbeCTest.php` test_p2 (kategori kembar); `ProbeFTest.php` test_x (.xlsx ditolak); jejak Blade pada baris di atas.

<a id="br-23"></a>

### BR-23 · Rendah · Dugaan: Opname "Muat semua" berat untuk toko dengan ratusan barang, dan barang yang belum dihitung tidak bisa dibedakan

> **Sudah diperbaiki 25 Desember 2026.** Kotak "Jumlah fisik" kosong sampai diisi dan barisnya bertanda "Belum"; jumlah yang belum dihitung tampil di atas daftar dan di pertanyaan sebelum posting. Barang yang belum dihitung tidak diubah stoknya, dan opname tanpa satu pun hitungan tidak bisa diposting. Mencari atau men-scan barang yang sudah ada membawa layar ke barisnya, menyorotnya, dan menaruh kursor di kotaknya; Enter mengembalikan kursor ke kotak cari. Mengisi jumlah, mencari, dan scan ulang tidak lagi mengirim ulang halaman: di toko 500 barang tiap langkah itu satu kiriman sekitar 55 KB (daftarnya sendiri 1,7 MB, sekarang hanya dikirim saat "Muat semua" atau saat barang ditambah). Isian masih dikirim satu per satu, bukan sekaligus. Yang belum dipastikan: kecepatan di HP sungguhan dengan sinyal lemah. Ada satu migrasi baru (`stock_opname_items.counted`). Dicek di browser, lebar 360 dan 1366 px. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: `resources/views/components/opname/⚡create.blade.php:28-47` (`addProduct`), `:49-63` (`addAll`), `:232-233` (tiap isian memanggil server)
- Skenario: toko 500 barang menekan "Muat semua" → setiap kali satu "Jumlah fisik" diisi, server mengirim ulang seluruh daftar (HTML sekitar 1 MB untuk 500 barang, 4 MB untuk 2.000 barang, sebelum kompresi). Untuk mengisi barang tertentu pengguna harus menggulir; mencari atau men-scan barang yang sudah ada di daftar hanya mengosongkan kotak cari tanpa membawa ke barisnya. Semua "Jumlah fisik" sudah terisi angka sistem, jadi barang yang belum dihitung terlihat sama dengan yang sudah dihitung dan cocok.
- Dampak: opname penuh di HP dengan sinyal lemah terasa lambat; barang yang terlewat tidak ketahuan.
- Arah perbaikan: kosongkan "Jumlah fisik" sampai diisi (tandai "belum dihitung"), simpan isian di browser dan kirim sekaligus, serta gulir/sorot baris saat barang yang sudah ada dicari atau di-scan.
- Bukti: `ProbeETest.php` test_s (500 barang: snapshot 46 KB, HTML 1.040 KB; 2.000 barang: 185 KB dan 4.145 KB). Yang belum bisa dipastikan: seberapa lambat di HP sungguhan.

<a id="br-24"></a>

### BR-24 · Rendah · Terbukti: Alamat dengan id bukan angka berakhir error 500, bukan "tidak ditemukan"

> **Sudah diperbaiki 24 Desember 2026.** Alamat dengan id bukan angka, atau angka yang terlalu panjang, sekarang dijawab "tidak ditemukan" (404) di semua halaman. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: `routes/web.php:167,202,209` (rute `products.edit`, `purchases.show`, `opname.show` tanpa `whereNumber('id')`); `mount(int $id)` di `products/⚡form.blade.php:42`, `purchases/⚡show.blade.php:18`, `opname/⚡show.blade.php:18`
- Skenario: buka `/barang/abc/ubah`, `/pembelian/abc`, atau `/opname/abc` (salah ketik atau tautan terpotong) → halaman error 500 (`TypeError`). Id angka yang tidak ada (mis. `/barang/999999/ubah`) sudah benar 404.
- Dampak: kecil; tetapi mengotori log error dan tampil sebagai "server bermasalah".
- Arah perbaikan: tambahkan `->whereNumber('id')` pada ketiga rute.
- Bukti: `ProbeFTest.php` test_w (ketiganya 500 `TypeError`; id 999999 → 404).

<a id="br-25"></a>

### BR-25 · Rendah · Terbukti: Daftar Barang hanya bisa dicari dengan nama; barcode tidak ketemu

> **Sudah diperbaiki 25 Desember 2026.** Kotak cari Daftar Barang juga mencocokkan barcode secara persis, dan tulisannya untuk toko "Cari nama atau barcode…". Dicek di browser, lebar 360 dan 1366 px. Tes: `tests/Feature/AkunBarangRapiTest.php`.

- Lokasi: `resources/views/components/products/⚡index.blade.php:148-150`
- Skenario: pemilik ingin mengubah harga barang yang dipegangnya, lalu men-scan atau mengetik barcode 8990001 di kotak cari Daftar Barang → tidak ada hasil (dan karena BR-6, layarnya kosong tanpa pesan). Di Tambah Pembelian dan Mulai Opname, barcode bisa dicari.
- Dampak: toko yang memakai alat scan tidak bisa menemukan barang dengan cara yang paling alami.
- Arah perbaikan: cocokkan juga `barcode` (persis) di pencarian daftar; ubah tulisan kotaknya jadi "Cari nama atau barcode…".
- Bukti: `ReproSedangTest.php` `test_kurang_pas_daftar_barang_tidak_bisa_dicari_dengan_barcode` (lulus: 0 hasil).

## Belum dicek

- Kamera di HP sungguhan: Ajari kamera dan "Kenali" (izin kamera, kecepatan, ketepatan tebakan, HP tanpa WebGL). Ukuran unduhan: tulisan "±8 MB" hanya benar bila server mengompres file `.wasm` (13 MB mentah, 3,8 MB bila di-gzip; model 4,1 MB tidak mengecil). Tanpa kompresi totalnya sekitar 17 MB. `public/.htaccess` tidak mengatur kompresi; pengaturan server asli tidak bisa dilihat dari sini.
- Alat scan barcode sungguhan di kotak "Barcode (opsional)" dan "Cari / scan barang…".
- iPhone: apakah foto dari galeri/kamera dikirim sebagai HEIC (terkait BR-11).
- Excel berpengaturan Indonesia membuka dan menyimpan contoh file (terkait BR-9 dan BR-19).
- Error MySQL untuk BR-15, dan urutan/halaman Riwayat Stok di MySQL saat banyak baris tercatat pada detik yang sama (bisa mengulang atau melewatkan baris antar halaman).
- Apakah pesan sukses benar-benar muncul setelah pindah halaman pada Import, simpan Pembelian, dan simpan Opname: ketiganya memakai `dispatch('toast')` tepat sebelum `redirectRoute(..., navigate: true)`, sedangkan form barang sengaja memakai session flash "supaya tetap muncul". Hanya bisa dilihat di browser.
- Ketuk dua kali cepat pada "Simpan draft" / "Draft" di Tambah Pembelian dan Mulai Opname (tombol ini tidak dimatikan selama proses, berbeda dengan tombol "Posting"): bisa jadi dua draft, dan draft tidak bisa dihapus. Juga dua perangkat menekan "Posting" pada draft yang sama di detik yang sama, dan dua orang menyimpan pembelian bersamaan (nomor `PO-…` dihitung dari jumlah hari itu, ada indeks unik).
- Peta di form Supplier ("Cari", "Lokasi saya") — butuh jaringan dan izin lokasi.
- Tampilan di layar HP kecil untuk semua halaman area ini (tidak dirender di browser), dan kecepatan Daftar Barang / import ribuan baris di MySQL.
- Kotak "Jumlah" Atur Stok yang kembali ke "1" saat dikosongkan (bagian dari BR-12) disimpulkan dari kode JavaScript-nya, belum dilihat di perangkat.

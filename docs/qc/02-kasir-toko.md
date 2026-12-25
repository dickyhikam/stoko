# Kasir toko, detail transaksi, shift, dan kasir offline

[← Ringkasan QC](README.md)

25 fitur · 26 temuan (11 Sedang, 15 Rendah)

Isi: [Fitur dan cara pakai](#fitur-dan-cara-pakai) · [Temuan](#temuan) · [Belum dicek](#belum-dicek)

## Fitur dan cara pakai

### 1. Layar Jual (kasir toko): cari, kategori, pilih barang
- Lokasi: `/jual` — HP: tombol tengah **Jual** di menu bawah. Komputer: samping kiri **Penjualan › Jual**. Akun kasir / mode kasir: menu **Jual** di rail kasir.
- Siapa: owner, admin, kasir. Semua paket. Untuk toko (retail). Warung memakai `/kasir`; `/jual` tetap bisa dibuka warung lewat alamat langsung (tidak ada penjaga jenis usaha di route ini).
- Cara pakai:
  1. Buka **Jual**. Judul layar **Kasir**, di bawahnya tanggal hari ini dan status shift.
  2. Ketik di kolom **Cari atau scan barcode…** (mencari nama, SKU, atau barcode persis), atau pilih kategori (**Semua** / nama kategori).
  3. Ketuk kartu barang = masuk keranjang 1. Ketuk lagi = tambah 1. Tombol **−** di kartu = kurangi 1.
  4. Tekan Enter di kolom cari: barcode persis → nama persis → hasil pertama pencarian langsung masuk keranjang.
  5. Tombol kotak-kotak di kanan atas daftar (**Kecil / Sedang / Besar**) mengubah ukuran kartu; diingat selama sesi login.
- Aturan:
  - Hanya barang aktif yang tampil, paling banyak 60 kartu ("Menampilkan 60 dari N barang"); sisanya lewat cari/kategori.
  - Barang stok habis ditaruh paling bawah, bertanda **HABIS**, tidak bisa diketuk. Sudah sebanyak stok → kartu tidak bisa diketuk lagi ("Sudah sebanyak stok").
  - Stok ≤ stok minimum → tulisan stok berwarna kuning.
  - Stok di layar disegarkan tiap 30 detik selama tab terlihat.
  - Belum ada barang: owner/admin melihat tautan **Tambah barang**, kasir melihat "Minta owner atau admin menambahkan barang."
- Hasil yang benar: barang yang diketuk muncul di panel **Pesanan** dengan jumlah dan harga yang benar; angka di lencana kartu = jumlah di keranjang.
- Status QC: Ada temuan (KT-1, KT-17)

### 2. Scan barcode dengan scanner fisik (USB/Bluetooth)
- Lokasi: `/jual` — tidak perlu klik kolom cari dulu (ikon barcode dengan titik hijau = "Scanner siap").
- Siapa: semua peran, semua paket.
- Cara pakai: 1. Buka **Jual**. 2. Scan barang. 3. Scan lagi barang yang sama untuk menambah jumlah.
- Aturan:
  - Dikenali sebagai scan kalau ≥ 4 karakter diketik cepat (jeda antar-karakter ≤ 45 ms) lalu Enter/Tab. Hanya dicocokkan ke barcode, tidak pernah ke nama.
  - Kalau fokus sedang di kolom lain (mis. **Uang dibayar**), isi kolom itu dikembalikan seperti semula.
  - Berhasil: bunyi "bip" + toast "‹nama› +1 · N di keranjang". Stok habis: "Stok ‹nama› habis". Melebihi stok: "Stok ‹nama› tidak cukup (sudah N di keranjang)".
  - Barcode tidak dikenal: owner/admin → form **Barcode belum terdaftar** (fitur 5); kasir → "Barcode ‹kode› belum terdaftar. Minta owner/admin menambahkannya."
- Hasil yang benar: tiap scan menambah 1 barang yang tepat, tanpa mengubah kolom yang sedang diisi.
- Status QC: Perlu cek manual di perangkat (butuh scanner sungguhan). Logika server (`scan()`) OK.

### 3. Scan barcode pakai kamera HP
- Lokasi: `/jual` — tombol kamera gelap di kanan kolom cari ("Scan pakai kamera").
- Siapa: semua peran, semua paket. Butuh https.
- Cara pakai: 1. Ketuk tombol kamera. 2. Tab **Barcode** (bawaan). 3. Arahkan ke barcode ("Arahkan ke barcode. Scan lagi untuk menambah jumlah."). 4. Ketuk **Selesai · N scan · lihat keranjang**.
- Aturan: kode yang sama diabaikan selama 1,5 detik (supaya tidak terhitung dua kali). Tanpa https: "Kamera hanya bisa dipakai lewat HTTPS…". Izin ditolak: "Izin kamera ditolak. Izinkan kamera untuk situs ini di pengaturan browser." Barcode tidak dikenal (owner/admin): kamera tertutup dan form tambah barang cepat terbuka.
- Hasil yang benar: pita hijau "‹nama› · Nx" muncul tiap barang terbaca, hitungan scan naik.
- Status QC: Perlu cek manual di perangkat (kamera, BarcodeDetector Android / ZXing iPhone).

### 4. Kenali barang dari kamera (tab "Barang")
- Lokasi: `/jual` — tombol kamera → tab **Barang**.
- Siapa: semua peran; fitur paket `visual_scan` (Coba Gratis & Lengkap). Di Paket Gratis tab bergembok, toast "Kenali barang tanpa barcode ada di Paket Lengkap".
- Cara pakai: 1. Buka kamera → **Barang**. 2. "Taruh barang di tengah bingkai, lalu tekan Kenali." 3. Tekan tombol bulat **Kenali**. 4. Pilih tebakan di kotak "Ini barang apa? Pilih yang benar" (atau **Bukan semuanya — coba lagi**).
- Aturan: belum ada barang yang diajarkan → kotak "Kamera belum kenal barang Anda" (owner/admin dapat tombol **Ajari di halaman Barang**). Pertama kali memuat pengenal ±8 MB. Tebakan yang dipilih ikut dipelajari.
- Hasil yang benar: barang yang dipilih masuk keranjang (+1).
- Status QC: Perlu cek manual di perangkat (kamera + WebGL). Penjaga paket di server (`recognize`, `pickVisual`) OK.

### 5. Tambah barang cepat dari barcode yang belum terdaftar
- Lokasi: `/jual` — muncul sendiri saat owner/admin scan / mengetik barcode (≥ 6 angka) yang belum ada.
- Siapa: owner, admin. Kasir hanya mendapat pemberitahuan.
- Cara pakai: 1. Scan barcode baru. 2. Di jendela **Barcode belum terdaftar** isi **Nama barang**, **Harga jual**, **Harga beli (opsional)**, **Stok awal**. 3. Ketuk **Simpan & masuk keranjang** (atau **Batal**).
- Aturan: nama 2–120 huruf; harga jual ≥ 1; stok awal ≥ 1; satuan otomatis "pcs", tanpa kategori. Batas jumlah barang paket berlaku (Paket Gratis 150). Barcode yang sudah dipakai barang lain (termasuk nonaktif) ditolak: "Barcode ini sudah dipakai "‹nama›" (nonaktif)."
- Hasil yang benar: toast "‹nama› ditambahkan & masuk keranjang", barang langsung ada di keranjang dan di halaman Barang.
- Status QC: OK (kolom angka yang dikosongkan tidak membuat galat; Harga jual kosong → "Harga jual minimal harus 1." — `PosTokoProbe3Test::test_tambah_barang_cepat_kolom_angka_dikosongkan`)

### 6. Keranjang ("Pesanan"): ubah jumlah, hapus, kosongkan
- Lokasi: `/jual` — komputer: panel kanan **Pesanan**. HP: bar hijau tua di bawah ("Total belanja … **Bayar**") membuka panel.
- Siapa: semua peran.
- Cara pakai: 1. Tombol **−** / **+** di tiap baris mengubah jumlah. 2. Tanda silang menghapus baris. 3. **Kosongkan** (konfirmasi "Kosongkan semua barang di keranjang?") menghapus semua.
- Aturan: **+** mati saat jumlah = stok ("Stok tinggal N"). Jumlah hanya bisa diubah satu-satu (tidak ada kolom ketik jumlah). **Kosongkan** juga melepas pelanggan, diskon, catatan, jadwal kirim.
- Hasil yang benar: Subtotal dan Total langsung mengikuti.
- Status QC: Ada temuan (KT-1, KT-3, KT-17)

### 7. Pilih pelanggan & tambah pelanggan baru dari kasir
- Lokasi: `/jual` — panel Pesanan, bagian **Pelanggan** → tombol **Pilih pelanggan (opsional)**.
- Siapa: semua peran; fitur paket `customer_debt` (Coba Gratis & Lengkap). Paket Gratis: tertulis "Pelanggan umum — Pilih pelanggan & hutang di Paket Lengkap".
- Cara pakai: 1. Ketuk **Pilih pelanggan (opsional)**. 2. Cari di **Cari nama / HP…**, ketuk namanya. 3. Pelanggan baru: ketuk **Baru** (atau "Tambah "‹kata›" sebagai pelanggan baru"), isi **Nama** dan **Nomor HP (opsional, untuk kirim struk WA)**, ketuk **Simpan & pilih**. 4. **Lepas** untuk membatalkan pilihan.
- Aturan: nama wajib 2–100 huruf; nomor HP hanya angka/spasi/+/- ("Nomor HP hanya boleh angka."); nomor yang sudah dipakai ditolak: "Nomor ini sudah dipakai ‹nama›." Daftar menampilkan 8 pelanggan; sisa hutang tampil di kanan namanya.
- Hasil yang benar: kartu pelanggan tampil di panel (nama, nomor, "hutang Rp …" kalau ada), toast "‹nama› ditambahkan" untuk pelanggan baru.
- Status QC: OK

### 8. Hutang pelanggan dari kasir (bayar kurang / bayar nanti)
- Lokasi: `/jual` — setelah pelanggan dipilih.
- Siapa: semua peran; fitur paket `customer_debt`; hanya metode **Tunai**.
- Cara pakai: 1. Pilih pelanggan. 2. Isi **Uang dibayar** kurang dari total (boleh 0). 3. Kotak kuning "Dicatat sebagai hutang Rp …" muncul dan tombol berubah menjadi **Simpan sebagai Hutang**. 4. Ketuk tombol itu.
- Aturan: tanpa pelanggan, bayar kurang ditolak ("Uang kurang Rp …", petunjuk "Pilih pelanggan kalau sisanya mau dicatat sebagai hutang."). Tidak ada batas hutang per pelanggan. Pelunasan dicatat owner/admin di **Pelanggan › Catat Pembayaran** (di luar area ini).
- Hasil yang benar: jendela **Transaksi Berhasil** menampilkan kotak **Hutang Rp …**; toast "Transaksi tersimpan (hutang)"; saldo hutang pelanggan bertambah; metode bayar transaksi = "Hutang".
- Status QC: Ada temuan (KT-4, KT-7, KT-11)

### 9. Pakai poin member
- Lokasi: `/jual` — kartu pelanggan → sakelar **Pakai poin · N poin**.
- Siapa: semua peran; butuh fitur `customer_debt` (karena pemilih pelanggan ikut fitur itu) dan program poin aktif (diatur di halaman Pelanggan).
- Cara pakai: 1. Pilih pelanggan. 2. Nyalakan **Pakai poin**. 3. Baris "Tukar N poin −Rp …" muncul di Ringkasan. 4. Proses seperti biasa.
- Aturan: poin di bawah minimal → sakelar redup, tertulis "Minimal N poin untuk ditukar". Potongan tidak melebihi sisa total; poin yang tidak terpakai tetap milik pelanggan. Poin baru didapat dari total yang dibayar.
- Hasil yang benar: total berkurang sesuai "1 poin = Rp …", poin pelanggan berkurang, catatan diskon transaksi berisi "Tukar N poin".
- Status QC: Ada temuan (KT-2, KT-3)

### 10. Diskon transaksi
- Lokasi: `/jual` — Ringkasan → kolom **Diskon** (Rp), lalu **Catatan diskon (opsional)**.
- Siapa: semua peran (kasir juga); fitur paket `discount` (aktif di semua paket bawaan; kalau dimatikan: tautan "+ Diskon — tersedia di Paket Lengkap").
- Cara pakai: 1. Isi nominal di **Diskon**. 2. (Opsional) isi **Catatan diskon**. 3. Proses.
- Aturan: nominal rupiah saja (bukan persen), per transaksi (bukan per barang), paling besar = subtotal (dipotong otomatis, juga dihitung ulang di server). Tidak ada batas per peran.
- Hasil yang benar: Total = Subtotal − Diskon; di detail transaksi tampil baris "Diskon (catatan) −Rp …".
- Status QC: Ada temuan (KT-6, KT-16)

### 11. Pengiriman & catatan pesanan (saat menjual)
- Lokasi: `/jual` — panel Pesanan → **Pengiriman & catatan (opsional)**.
- Siapa: semua peran, semua paket.
- Cara pakai: 1. Nyalakan **Pesanan dikirim**. 2. Pilih **Tanggal kirim** dan **Jam kirim** (bawaan 09:00). 3. Isi **Catatan pesanan, mis. kirim ke lobi** (maks 300 huruf). 4. Proses.
- Aturan: sakelar menyala tanpa tanggal/jam → "Isi tanggal dan jam kirim dulu". Kalender tidak mengizinkan tanggal lampau (server tidak memeriksa ulang; jam yang sudah lewat hari ini tetap diterima).
- Hasil yang benar: jadwal & catatan tampil di detail transaksi (status awal **Disiapkan**) dan di invoice.
- Status QC: OK

### 12. Pembayaran tunai
- Lokasi: `/jual` — panel Pesanan → **Pembayaran** (tab **Tunai** kalau ada lebih dari satu metode).
- Siapa: semua peran.
- Cara pakai: 1. Ketuk **Uang pas**, atau **20rb / 50rb / 100rb**, atau ketik di **Uang dibayar**. 2. Lihat kotak status: "Kembalian Rp …" / "Uang pas" / "Uang kurang Rp …". 3. Ketuk **Proses Transaksi**.
- Aturan: tombol mati selama uang kurang ("Isi uang dibayar dulu untuk memproses" / "Uang dibayar kurang Rp … dari total"). Total 0 (diskon/poin penuh) boleh diproses tanpa uang. Harga dan total dihitung ulang di server dari harga barang saat itu.
- Hasil yang benar: jendela **Transaksi Berhasil** dengan **Total**, **Bayar**, **Kembali** yang benar.
- Status QC: Ada temuan (KT-1, KT-14, KT-16)

### 13. Pembayaran QRIS / Transfer / Kartu
- Lokasi: `/jual` — tab metode di **Pembayaran** (hanya yang dinyalakan di **Penjualan › Metode bayar**; QRIS menyala secara bawaan).
- Siapa: semua peran.
- Cara pakai: 1. Pilih **QRIS** / **Transfer** / **Kartu**. 2. QRIS: tunjukkan gambar QRIS ("Minta pembeli scan, lalu tekan Proses setelah notifikasi uang masuk."). Transfer: tunjukkan rekening, tombol **Salin** ("Cek mutasi atau bukti transfer, lalu tekan Proses."). Kartu: "Masukkan nominal di mesin EDC…". 3. Ketuk **Proses Transaksi**.
- Aturan: selalu dicatat lunas sebesar total; tidak bisa hutang. Gambar QRIS belum diunggah → "Gambar QRIS belum diunggah. Tunjukkan QRIS fisik di meja kasir." Rekening kosong → "Belum ada rekening. Tambahkan di Metode pembayaran." Tidak ada pengecekan uang masuk otomatis: kasir yang memastikan.
- Hasil yang benar: transaksi tersimpan dengan metode yang dipilih, Bayar = Total, Kembali Rp 0.
- Status QC: Ada temuan (KT-1)

### 14. Jendela "Transaksi Berhasil" & cetak struk
- Lokasi: muncul setelah **Proses Transaksi**.
- Siapa: semua peran; tombol **Cetak** butuh fitur `print_receipt` (aktif di semua paket bawaan).
- Cara pakai: 1. Periksa nomor invoice, **Total / Bayar / Kembali** (atau **Hutang**). 2. **Cetak** membuka halaman struk (di Android yang memilih "Printer Bluetooth": langsung ke RawBT). 3. **Transaksi Baru** menutup jendela.
- Aturan: nomor invoice `INV-TTTTBBHH-0001`, urut per hari per toko.
- Hasil yang benar: keranjang kosong lagi, stok barang berkurang, transaksi ada di **Riwayat**.
- Status QC: Ada temuan (KT-15). Cetak perlu cek manual di perangkat (printer Bluetooth/RawBT, dialog cetak).

### 15. Transaksi Terakhir (Riwayat)
- Lokasi: `/jual` — tombol jam di kanan kolom cari (di layar lebar bertulisan **Riwayat**; judul daftarnya **Transaksi Terakhir**).
- Siapa: semua peran. Tombol hanya ada kalau toko sudah punya transaksi.
- Cara pakai: 1. Ketuk tombolnya. 2. Ketuk satu baris untuk membuka **Detail Transaksi**.
- Aturan: 10 transaksi terakhir toko (semua kasir), berisi pelanggan, nomor urut, jumlah jenis barang, jam, total, dan lencana **Lunas** / **Hutang**. Tidak ada pencarian atau tanggal.
- Hasil yang benar: transaksi yang baru disimpan ada di urutan teratas.
- Status QC: Ada temuan (KT-5)

### 16. Detail Transaksi (struk, WA, gambar, invoice)
- Lokasi: `/jual/{id}` — dari **Riwayat** di layar Jual, dari Beranda, atau dari Laporan.
- Siapa: semua peran (kasir boleh membuka transaksi kasir lain di toko yang sama). **Estimasi Untung** hanya owner/admin.
- Cara pakai: 1. Buka transaksinya. 2. Tombol atas: **WA** (pesan WhatsApp), **Bagikan gambar** (struk PNG), **Invoice**, **Cetak**. 3. Tombol panah kiri kembali (kasir/mode kasir → layar Jual; owner/admin → Laporan).
- Aturan: lencana status **Lunas / Hutang / Belum dibayar / Dibatalkan**. Bagian **Pembayaran**: Pelanggan, Metode Bayar, Dibayar, Kasir, lalu **Kembalian** atau **Sisa Hutang**. Transaksi toko lain → 404.
- Hasil yang benar: angka sama persis dengan struk; transaksi batal bertanda merah "Transaksi dibatalkan" + alasan, pelaku, waktu.
- Status QC: Ada temuan (KT-6, KT-12, KT-13). Cetak/WA/gambar: perlu cek manual di perangkat.

### 17. Ubah pengiriman & catatan, status kirim (di detail)
- Lokasi: `/jual/{id}` — kartu **Pengiriman & catatan** → **Isi** / **Ubah**.
- Siapa: semua peran. Tidak bisa untuk transaksi yang dibatalkan.
- Cara pakai: 1. Ketuk **Isi**/**Ubah**. 2. Atur **Pesanan dikirim**, tanggal, jam, **Catatan pesanan**. 3. **Simpan**. 4. Kalau ada jadwal: ketuk status **Disiapkan / Siap dikirim / Dikirim / Terkirim**.
- Aturan: tanggal dan jam wajib kalau sakelar menyala; catatan maks 300 huruf. Mematikan sakelar menghapus jadwal dan statusnya.
- Hasil yang benar: toast "Pengiriman & catatan tersimpan" / "Status kirim: …"; ikut tampil di invoice.
- Status QC: OK

### 18. Batalkan Transaksi (void)
- Lokasi: `/jual/{id}` — tombol merah **Batalkan Transaksi** di bawah.
- Siapa: owner, admin (kasir tidak melihat tombolnya; dipaksa lewat server → 403). Semua paket.
- Cara pakai: 1. Ketuk **Batalkan Transaksi**. 2. Di jendela "Batalkan transaksi?" isi **Alasan** (3–200 huruf). 3. Ketuk **Ya, batalkan** (atau **Kembali**).
- Aturan: tidak ada batas waktu (transaksi lama pun bisa). Stok barang yang dihitung stoknya kembali (tercatat "Void INV-…" di riwayat stok). Poin yang didapat ditarik, poin yang ditukar dikembalikan (saldo poin tidak dibuat minus). Saldo hutang pelanggan dihitung ulang. Tidak dihitung di laporan, tetap tersimpan, tercatat di **Laporan › Catatan perubahan**. Batal dua kali ditolak: "Transaksi ini sudah dibatalkan".
- Hasil yang benar: toast "Transaksi dibatalkan", lencana **Dibatalkan**, total dicoret, stok kembali persis.
- Status QC: Ada temuan (KT-5, KT-8, KT-11). Inti void (stok, poin, hutang, dobel-void) OK.

### 19. Shift kasir — buka shift
- Lokasi: `/shift` — komputer: **Penjualan › Shift kasir**. Akun kasir/mode kasir: menu **Shift**. Dari layar Jual: pil **Shift belum dibuka · Buka** (mode kasir) atau pil **Shift 00:12:34**.
- Siapa: semua peran, semua paket, toko & warung.
- Cara pakai: 1. Buka **Shift kasir**. 2. Isi **Uang awal di laci (modal kembalian)** atau ketuk **100rb / 200rb / 300rb / 500rb**. 3. Ketuk **Mulai shift**.
- Aturan: boleh Rp 0. Satu orang satu shift: masih punya shift buka → "Shift kamu masih terbuka. Tutup dulu sebelum buka baru."; shift buka di toko lain → "Shift kamu di ‹toko› masih buka. Tutup dulu di sana sebelum buka shift di sini." Buka shift tidak wajib untuk berjualan: transaksi tanpa shift tidak masuk hitungan shift mana pun.
- Hasil yang benar: toast "Shift dibuka", kartu gelap "Shift berjalan sejak …" dengan penghitung waktu.
- Status QC: OK

### 20. Shift berjalan — "Seharusnya di laci"
- Lokasi: `/shift` selama shift buka.
- Siapa: pemilik shift.
- Cara pakai: buka halaman; angka besar **Seharusnya di laci** = Uang awal + Tunai masuk. Kotak rincian: **Uang awal, Tunai masuk, QRIS**, dan (kalau ada) **Transfer, Kartu, Ojol, Hutang**.
- Aturan: yang dihitung = transaksi selesai (bukan batal, bukan tagihan terbuka) yang uangnya diterima orang ini (`paid_by`) antara jam buka dan sekarang (`paid_at`). Tunai masuk = dibayar − kembalian, termasuk uang muka transaksi hutang. Halaman tidak menyegarkan diri; angka baru muncul setelah dibuka ulang.
- Hasil yang benar: setelah tiap penjualan tunai, angka naik sebesar totalnya.
- Status QC: Ada temuan (KT-7, KT-8, KT-9)

### 21. Tutup shift
- Lokasi: `/shift` — kartu putih **Tutup shift**.
- Siapa: pemilik shift.
- Cara pakai: 1. Hitung uang fisik, isi **Uang di laci sekarang**. 2. Selisih langsung tampil (**Uang pas / Lebih / Kurang**). 3. (Opsional) isi **Catatan (opsional), mis. ambil 50rb untuk beli gas**. 4. Ketuk **Tutup shift** → jendela "Tutup shift sekarang?" → **Ya, tutup shift**.
- Aturan: kolom uang wajib ("Uang di laci wajib diisi"). Akun **kasir otomatis keluar** setelah tutup ("Setelah ditutup, akun kasir akan keluar otomatis."), lalu di halaman masuk tampil "Shift ditutup · kurang Rp … . Silakan masuk lagi untuk shift berikutnya." Owner/admin tetap masuk dan mendapat toast. "Seharusnya di laci" dihitung sekali saat tutup lalu disimpan.
- Hasil yang benar: shift pindah ke **Riwayat shift** dengan "Seharusnya Rp … · dihitung Rp …" dan lencana **Pas / +… / −…**.
- Status QC: Ada temuan (KT-9, KT-18, KT-26)

### 22. Riwayat shift & shift lain yang masih buka
- Lokasi: `/shift` bagian bawah.
- Siapa: kasir melihat miliknya saja; owner/admin melihat semua, plus kotak **Shift lain yang masih buka**.
- Cara pakai: gulir ke **Riwayat shift**.
- Aturan: 30 shift terakhir, tanpa halaman berikutnya, tanpa saringan tanggal/kasir, tanpa rincian per shift (hanya seharusnya, dihitung, catatan, selisih). Owner/admin tidak bisa menutup shift orang lain.
- Hasil yang benar: tiap shift yang ditutup muncul dengan tanggal, jam buka–tutup, dan selisihnya.
- Status QC: Ada temuan (KT-19, KT-26)

### 23. Kasir darurat (toko, saat internet putus)
- Lokasi: `/jual` — muncul sendiri menutupi layar Jual saat HP/komputer offline. Kepala layar **Kasir darurat** — "Internet putus. Transaksi disimpan di HP, terkirim otomatis nanti."
- Siapa: semua peran, semua paket. Syarat: halaman Jual pernah dibuka di HP itu saat ada internet (lewat https) supaya halaman dan daftar barang tersimpan.
- Cara pakai:
  1. Saat offline, cari di **Cari nama atau scan barcode…** lalu ketuk barangnya (atau scan dengan scanner fisik lalu Enter).
  2. Atur jumlah dengan **−** / **+** di kotak **Pesanan**; **Kosongkan** untuk mengulang.
  3. Bayar: **Uang pas**, **QRIS** (kalau aktif; → "Bayar dengan QRIS" → **Sudah dibayar**), atau **Tunai…** (isi **Uang diterima** → **Simpan transaksi**).
  4. Jendela **Tersimpan di HP** → **Transaksi berikutnya**.
  5. Internet kembali: transaksi terkirim sendiri; tombol **Kasir biasa** (atau otomatis kalau keranjang kosong) kembali ke layar Jual biasa.
- Aturan:
  - Keranjang layar Jual yang belum dibayar ikut dibawa (tanpa diskon, pelanggan, dan poin), dan keranjang aslinya dikosongkan saat kembali online.
  - Tidak ada: diskon, pelanggan/hutang, poin, transfer/kartu, kamera, cetak struk ("Struk bisa dicetak dari riwayat setelah terkirim.").
  - Stok tidak dibatasi (boleh minus). Harga memakai salinan terakhir di HP; saat terkirim server menghitung ulang dengan harga saat itu, dan uang yang kurang karena harga naik dianggap lunas. Akibatnya total yang tercatat bisa berbeda dari uang yang benar-benar diterima kalau harga diubah selagi offline.
  - Waktu transaksi = saat terjadi (dihitung dari selisih jam HP, paling lama 30 hari ke belakang); nomor invoice memakai tanggal itu.
  - Daftar barang belum tersimpan → "Daftar barang belum tersimpan di HP ini. Buka halaman Jual sekali saat ada internet…".
- Hasil yang benar: setelah online, transaksi muncul di Riwayat/Laporan pada jam terjadinya, stok berkurang, penanda "N belum terkirim" hilang.
- Status QC: Ada temuan (KT-9, KT-20, KT-21, KT-22, KT-23, KT-24). Perlu cek manual di perangkat (service worker, IndexedDB, mode pesawat).

### 24. Daftar "Belum terkirim"
- Lokasi: `/jual` — pil **N belum terkirim** di samping tanggal (dan di kepala Kasir darurat). Pil **Offline** tampil selama tidak ada internet.
- Siapa: semua peran.
- Cara pakai: 1. Ketuk **N belum terkirim**. 2. Lihat daftar (jam, jumlah item, total). 3. **Kirim sekarang** untuk mencoba lagi. 4. Yang ditolak server bertanda "Ditolak: ‹alasan›" dan punya tombol **Hapus** (konfirmasi "Hapus transaksi ini dari HP? Penjualannya tidak akan masuk laporan.").
- Aturan: antrian disimpan di HP itu (IndexedDB), per akun dan per toko; dicoba kirim saat online, saat halaman dibuka, dan tiap 30 detik. Kiriman ulang tidak membuat transaksi ganda (UUID per transaksi, unik per toko). Sesi habis/paket tidak aktif → "Sesi habis atau paket tidak aktif. Masuk lagi supaya transaksi terkirim." Keluar akun lewat tombol Keluar saat masih ada antrian → konfirmasi dulu.
- Hasil yang benar: daftar kosong dan pil hilang setelah semua terkirim.
- Status QC: Ada temuan (KT-18, KT-25). Perlu cek manual di perangkat.

### 25. Pasang ke layar utama & halaman "Tidak ada internet"
- Lokasi: menu browser "Tambahkan ke layar utama" (manifest `public/manifest.json`, nama "Tosellba Kasir", mulai di `/beranda`).
- Siapa: semua akun yang sudah masuk.
- Cara pakai: 1. Buka aplikasi di Chrome/Safari. 2. Pilih "Tambahkan ke layar utama". 3. Buka dari ikon.
- Aturan: saat offline, halaman selain Jual/Kasir menampilkan "Tidak ada internet — Halaman ini butuh internet." dan, kalau halaman kasir sudah tersimpan, tombol **Buka Kasir**. Ikon manifest hanya SVG (`favicon.svg`).
- Hasil yang benar: aplikasi terbuka layar penuh; offline → tombol **Buka Kasir** membawa ke kasir darurat.
- Status QC: Perlu cek manual di perangkat (apakah Android/iOS menerima ikon SVG saja untuk pemasangan).

## Temuan

<a id="kt-1"></a>

### KT-1 · Sedang · Terbukti: Harga di keranjang tidak ikut berubah saat harga barang diubah: layar bilang uang cukup, server menolak "Bayar belum cukup"

> **Sudah diperbaiki 23 Desember 2026.** Harga dan stok di keranjang disamakan dengan data barang setiap layar disegarkan. Kalau harganya berubah, kasir diberi tahu dan transaksi tidak langsung disimpan. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:339-360` (harga disalin sekali ke keranjang; baris yang sudah ada hanya memperbarui stok), `:428-435` (subtotal dari harga keranjang), `:507` (non-tunai membayar sebesar total versi layar); `app/Services/SaleService.php:177,224-226`.
- Skenario: Gula Rp 10.000 sudah di keranjang kasir. Pemilik mengubah harganya jadi Rp 12.000 dari HP lain. Kasir menekan **Uang pas** (layar: Total Rp 10.000, "Uang pas") lalu **Proses Transaksi** → toast "Bayar belum cukup", padahal layar tetap menampilkan total Rp 10.000 dan status hijau. Menunggu 30 detik, atau mengetuk/scan ulang barang yang sama, tidak memperbarui harga baris itu. Dengan **QRIS/Transfer/Kartu** pesannya sama, dan kasir tidak punya kolom uang untuk "menambah". Satu-satunya jalan: hapus barisnya lalu masukkan lagi — tidak ada petunjuk ke arah itu. Kalau harga turun (12.000 → 10.000): transaksi tersimpan total 10.000, bayar 12.000, kembali 2.000, padahal layar sebelum simpan bilang kembalian Rp 0.
- Dampak: kasir macet di depan pembeli dengan pesan yang bertentangan dengan layar; pada kasus harga turun, kembalian yang tercatat tidak sama dengan yang diberikan.
- Arah perbaikan: saat `save()` (dan saat render/poll) samakan harga, nama, dan stok tiap baris keranjang dengan database; kalau ada yang berubah, tampilkan "Harga ‹barang› berubah jadi Rp …" dan jangan simpan dulu.
- Bukti: `PosTokoProbe1Test::test_harga_naik_setelah_masuk_keranjang_tunai`, `::test_harga_naik_setelah_masuk_keranjang_qris`, `::test_harga_turun_setelah_masuk_keranjang` — lulus (toast `["Bayar belum cukup"]`, harga keranjang tetap 10000 saat DB 12000).

<a id="kt-2"></a>

### KT-2 · Sedang · Terbukti: "Pakai poin" menampilkan potongan yang kemudian ditolak server ("Minimal tukar N poin")

> **Sudah diperbaiki 23 Desember 2026.** Potongan poin tidak ditampilkan kalau belanjanya di bawah minimal tukar, dan alasannya ditulis. Berlaku juga di kasir warung. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:450-460` (poin dipotong mengikuti total, tanpa cek minimal sesudahnya); `app/Services/LoyaltyService.php:34-38` (cek minimal dilakukan sebelum dipotong mengikuti total).
- Skenario: program poin minimal tukar 10 poin, 1 poin = Rp 100. Bu Rina punya 50 poin, belanja Permen Rp 500. Kasir menyalakan **Pakai poin** → layar menampilkan "Tukar 5 poin −Rp 500", Total Rp 0, tombol proses menyala. Ditekan → toast "Minimal tukar 10 poin", transaksi tidak tersimpan. Terjadi setiap kali total belanja < minimal tukar × nilai poin.
- Dampak: kasir bingung; harus menebak bahwa sakelar poin harus dimatikan dulu.
- Arah perbaikan: di `getPointsRedeemProperty` kembalikan `[0, 0]` (dan tulis alasannya di bawah sakelar) kalau poin yang bisa dipakai setelah dibatasi total < `min_redeem`; samakan urutannya dengan `LoyaltyService::quote`.
- Bukti: `PosTokoProbe1Test::test_tukar_poin_di_bawah_minimal_karena_total_kecil` — lulus (`pointsRedeem = [5,500]`, toast `["Minimal tukar 10 poin"]`, 0 transaksi).

<a id="kt-5"></a>

### KT-5 · Sedang · Terbukti: Transaksi yang dibatalkan (dan tagihan terbuka) tampil "Lunas" di Transaksi Terakhir layar Jual

> **Sudah diperbaiki 23 Desember 2026.** Ada label Dibatalkan dan Belum dibayar. Tes: `tests/Feature/BingungKasirTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:702-716` (lencana hanya membedakan Hutang / Lunas), `:568-572` (daftar memuat semua status).
- Skenario: owner membatalkan INV-…-0001 (salah input). Kasir membuka **Riwayat** → baris itu tetap "Pelanggan umum · #0001 · 1 barang · 15:10 · Rp 10.000 · **Lunas**". SPEC menyebut transaksi void "tetap terlihat di riwayat dengan label VOID". Hal yang sama untuk transaksi berstatus belum dibayar (lihat KT-10).
- Dampak: kasir mengira transaksi itu sah (mis. mencetak ulang struknya atau menghitungnya saat mencocokkan uang).
- Arah perbaikan: tambah lencana **Dibatalkan** (dan **Belum dibayar**) di daftar, total dicoret; atau jangan tampilkan yang batal.
- Bukti: `PosTokoProbe1Test::test_transaksi_void_tampil_lunas_di_riwayat_pos` — lulus (baris: `"Pelanggan umum #0001 · 1 barang · 15:10 Rp 10.000 Lunas"`).

<a id="kt-6"></a>

### KT-6 · Sedang · Terbukti: "Estimasi Untung" di detail transaksi tidak dikurangi diskon dan tukar poin

> **Sudah diperbaiki 23 Desember 2026.** Ikut selesai bersama LP-1.

- Lokasi: `resources/views/components/sales/⚡detail.blade.php:104-106` dan `:400-408`.
- Skenario: barang harga jual Rp 10.000, harga beli Rp 8.000, diberi diskon Rp 3.000 → dibayar Rp 7.000 (rugi Rp 1.000). Detail transaksi menampilkan **Estimasi Untung Rp 2.000**. Sama untuk potongan tukar poin (ia juga disimpan sebagai diskon).
- Dampak: pemilik melihat untung pada transaksi yang sebenarnya rugi; makin besar diskon makin jauh melesetnya.
- Arah perbaikan: untung = Σ(harga jual − harga beli) × jumlah − `discount_amount`; tampilkan nilai negatif sebagai rugi (sekarang dipaksa minimal 0).
- Bukti: `PosTokoProbe1Test::test_estimasi_untung_detail_mengabaikan_diskon` — lulus ("Estimasi Untung Rp 2.000" untuk total 7.000 / modal 8.000). Rumus yang sama dipakai `app/Support/SalesReport.php:74` (lihat Di luar area).
- Cek ulang: sebabnya sama dengan LP-1.

<a id="kt-7"></a>

### KT-7 · Sedang · Terbukti: Shift: pelunasan hutang tunai masuk ke shift kasir yang dulu menjual, bukan ke yang menerima uangnya — atau tidak masuk shift mana pun

> **Sudah diperbaiki 23 Desember 2026.** Saat mencatat pelunasan, pemilik memilih laci yang menerima uangnya, atau "Tidak masuk laci" untuk transfer. Layar Shift menampilkannya sebagai "Pelunasan hutang". Pelunasan yang dicatat sebelum perbaikan ini tidak punya data laci, jadi tidak muncul di shift mana pun.

- Lokasi: `app/Services/ShiftService.php:62-68` (menghitung `paid_amount − change_amount` transaksi bermetode `hutang` berdasarkan `paid_by`/`paid_at` transaksi awal); pelunasan menaikkan `paid_amount` transaksi lama tanpa mengubah `paid_by`/`paid_at` (`resources/views/components/customers/⚡detail.blade.php:86-92`).
- Skenario A: Kasir Ana (shift buka, uang awal 100rb) menjual hutang Rp 100.000 dengan uang muka Rp 20.000 → "Seharusnya di laci" Ana Rp 120.000. Sore itu pemilik menerima pelunasan Rp 80.000 dan mencatatnya di Pelanggan. "Seharusnya di laci" Ana naik jadi Rp 200.000 walau uangnya tidak masuk lacinya; shift pemilik sendiri tidak berubah.
- Skenario B: pelunasan terjadi besoknya, uang masuk laci Ana yang sedang jaga → shift hari itu tetap "Tunai masuk Rp 0" → saat tutup tampil **Lebih Rp 80.000**. Shift kemarin (sudah tutup) tersimpan Rp 120.000, tidak berubah.
- Dampak: selisih laci muncul tanpa sebab yang bisa dilacak dari layar Shift; kasir yang jujur terlihat kurang/lebih.
- Arah perbaikan: hitung pelunasan dari `customer_payments` (`user_id` + `created_at`) sebagai baris tersendiri "Pelunasan hutang" di shift penerima, dan jangan ikutkan kenaikan `paid_amount` di shift transaksi awal (uang muka saja).
- Bukti: `PosTokoProbe2Test::test_pelunasan_hutang_masuk_shift_penjual_awal_bukan_penerima_uang` dan `::test_pelunasan_hutang_setelah_shift_tutup_tidak_masuk_shift_mana_pun` — lulus (Ana 120.000 → 200.000; shift hari berikutnya tunai masuk 0).

<a id="kt-8"></a>

### KT-8 · Sedang · Terbukti: Shift: membatalkan transaksi dari shift sebelumnya tidak mengurangi "Seharusnya di laci" shift yang sedang jalan

> **Sudah diperbaiki 23 Desember 2026.** Saat membatalkan transaksi dari shift lama, uang yang dikembalikan dikurangkan dari laci yang dipilih. Batal di shift yang sama tetap otomatis. Cicilan hutang yang tidak masuk laci tidak ikut dihitung sebagai uang kembali.

- Lokasi: `app/Services/ShiftService.php:62-65` (hanya transaksi selesai dalam jendela waktu shift); `app/Services/SaleService.php:435-480` (void tidak mencatat uang keluar).
- Skenario: kemarin terjual tunai Rp 50.000 (shift kemarin tutup, pas). Hari ini pembeli mengembalikan barang; owner membatalkan transaksinya dan mengembalikan Rp 50.000 dari laci. "Seharusnya di laci" shift hari ini tetap Rp 100.000 (uang awal), laci nyata Rp 50.000 → saat tutup **Kurang Rp 50.000**. (Void transaksi dari shift yang sama langsung mengurangi, jadi perilakunya tidak konsisten.)
- Dampak: kasir tampak kurang setor setiap ada retur lintas hari; satu-satunya penjelasan adalah kolom Catatan yang diisi tangan.
- Arah perbaikan: saat void transaksi tunai yang `paid_at`-nya di luar shift berjalan, catat pengembalian uang (siapa, kapan, berapa) dan kurangkan dari shift orang yang membatalkan/mengembalikan; minimal tampilkan peringatan di jendela void.
- Bukti: `PosTokoProbe2Test::test_void_transaksi_shift_lama_tidak_mengurangi_laci_shift_sekarang` — lulus.

<a id="kt-9"></a>

### KT-9 · Sedang · Terbukti: Transaksi offline yang waktunya jatuh di luar shift berjalan tidak masuk hitungan laci shift mana pun (dan waktunya bisa dimundurkan lewat /kasir/sync)

> **Sudah diperbaiki 23 Desember 2026.** Transaksi offline susulan menambah hitungan shift yang sudah tutup, dengan keterangan di riwayatnya. Kalau waktunya di luar shift mana pun, uangnya masuk ke shift kasir itu yang sedang berjalan.

- Lokasi: `app/Http/Controllers/CashierSyncController.php:76-80` (waktu transaksi = sekarang − selisih jam yang dikirim HP), `app/Services/SaleService.php:257,268` (`paid_at`/`created_at` = waktu itu), `app/Services/ShiftService.php:90-96` (`expected_cash` dibekukan saat tutup).
- Skenario A (wajar terjadi): jam 10:00 internet putus, kasir darurat mencatat Rp 30.000 tunai. Antriannya tertahan (mis. ditolak karena barangnya dinonaktifkan, atau sesi habis). Jam 12:00 shift ditutup, laci dihitung Rp 130.000 → **Lebih Rp 30.000** tersimpan di riwayat. Jam 13:00 antrian terkirim: transaksi tercatat jam 10:00, yaitu di dalam shift yang sudah tutup. Angka tersimpan shift itu tidak dihitung ulang, dan shift baru tidak memuatnya.
- Skenario B (celah): siapa pun yang bisa masuk sebagai kasir dapat mengirim ke `/kasir/sync` dengan `offline: true` dan `occurred_at` 5 jam sebelum `sent_at` (atau memundurkan jam HP saat memakai kasir darurat). Transaksi tunai Rp 30.000 tercatat jam 07:00, sebelum shift dibuka jam 08:00 → "Tunai masuk" shift tetap Rp 0. Stok dan laporan tetap cocok, jadi uangnya bisa diambil tanpa selisih laci.
- Dampak: uang tunai yang sah tercatat sebagai "lebih" tanpa penjelasan; lebih serius, ada cara mencatat penjualan tanpa membuat laci terlihat kurang.
- Arah perbaikan: untuk hitungan shift pakai waktu transaksi diterima server (kolom baru, mis. `synced_at`) atau masukkan transaksi offline ke shift yang sedang buka saat terkirim; tandai transaksi offline di laporan; hitung ulang/beri tanda shift tutup yang kemasukan transaksi susulan.
- Bukti: `PosTokoProbe2Test::test_transaksi_offline_terkirim_setelah_shift_tutup` dan `::test_sync_offline_mundur_waktu_keluar_dari_shift_berjalan` — lulus (`paid_at = 2026-12-01 07:00:00`, tunai masuk shift 0).

<a id="kt-10"></a>

### KT-10 · Sedang · Terbukti: Toko: /kasir/sync menerima "bayar nanti" — stok keluar, tidak masuk laporan maupun shift, tampil "Lunas", dan toko tidak punya layar untuk melunasinya

> **Sudah diperbaiki 23 Desember 2026.** Akun toko yang mengirim bayar nanti, meja, atau pesanan ojol ditolak, dan stoknya tidak berubah. Tes: `tests/Feature/KasirPemilikTest.php`.

- Lokasi: `app/Http/Controllers/CashierSyncController.php:82,95` (`later` diteruskan tanpa melihat jenis usaha), `app/Services/SaleService.php:92,109,254-259`; route `routes/web.php:136` tanpa `module:`.
- Skenario: di toko (retail), akun kasir mengirim satu transaksi ke `/kasir/sync` dengan `later: true` dan `label: "x"` (mis. dari konsol browser; layar toko sendiri tidak punya tombol ini). Hasil: transaksi berstatus `open` Rp 60.000, stok 10 → 8, "Tunai masuk" shift 0, tidak dihitung di laporan, tetapi di **Riwayat** layar Jual tampil "Rp 60.000 · Lunas". Halaman pelunasan tagihan (`/meja`) 404 untuk toko, jadi tagihan itu tidak bisa dibayar; hanya bisa dibatalkan owner/admin kalau menemukannya.
- Dampak: jalan bagi kasir untuk mengeluarkan barang tanpa uang yang diharapkan di laci dan tanpa selisih stok saat opname. Butuh permintaan buatan, jadi bukan kejadian sehari-hari.
- Arah perbaikan: di `CashierSyncController` tolak `later`, `table_id`, `order_type`, `channel` kalau `BusinessType::allows('tables')` / modul terkait tidak aktif untuk usaha itu.
- Bukti: `PosTokoProbe2Test::test_sync_bayar_nanti_diterima_untuk_toko` — lulus (`status = open`, stok 10 → 8, baris riwayat berakhiran "Lunas", GET /meja → 404).

<a id="kt-20"></a>

### KT-20 · Sedang · Dugaan: Kasir darurat hanya terbuka kalau perangkat benar-benar "offline"; sinyal lemah atau server tidak terjangkau membuat kasir toko macet

> **Sudah dikerjakan 23 Desember 2026.** Kasir darurat sekarang juga terbuka kalau dua permintaan ke server gagal berturut-turut, dan kasir bisa membukanya sendiri lewat tombol "Koneksi lambat · pakai kasir darurat". Dicoba di Chrome dengan server diputus: kasir darurat terbuka lalu pulih sendiri. Belum diuji di jaringan lemah sungguhan, dan tidak ada tes otomatisnya (logikanya di JavaScript).

- Lokasi: `resources/js/offline-sell.js:35-43` (`follow` hanya mengikuti status `navigator.onLine`/peristiwa `offline`); tidak ada tombol untuk masuk kasir darurat secara manual.
- Skenario: HP tersambung Wi-Fi tapi internetnya mati (kuota habis, router tanpa internet), atau sinyal sangat lemah. Browser tetap menganggap "online", jadi kasir darurat tidak muncul; tiap ketukan barang/tombol **Proses Transaksi** menunggu lalu gagal. Ini justru keadaan "internet putus" yang paling sering di warung/toko.
- Dampak: kasir tidak bisa berjualan padahal fitur offline ada.
- Arah perbaikan: anggap offline juga kalau permintaan ke server gagal/terlalu lama (mis. 2 kali berturut-turut), dan sediakan tombol "Pakai kasir darurat".
- Bukti: ditelusuri dari kode. Yang belum dipastikan: bagaimana tepatnya browser/Livewire di HP bereaksi pada keadaan ini (perlu dicoba: sambungkan ke Wi-Fi tanpa internet).

<a id="kt-21"></a>

### KT-21 · Sedang · Dugaan: Kasir toko biasa: jawaban server hilang → kasir menekan lagi → transaksi ganda

> **Sudah diperbaiki 23 Desember 2026.** Setiap keranjang punya ID. Kalau diproses ulang, transaksi yang sudah tersimpan dikenali, termasuk saat keranjang pindah ke kasir darurat tanpa diubah. Kalau isinya sudah diubah, kasir diberi tahu. Diuji di Chrome dengan jawaban server yang sengaja dibuang.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:503-518` (`checkout` dipanggil tanpa `client_uuid`); pembanding: jalur offline memakai UUID (`app/Services/SaleService.php:118-131`).
- Skenario: kasir menekan **Proses Transaksi**, server menyimpan, tetapi sinyal putus sebelum jawaban sampai. Layar tetap menampilkan keranjang (atau pindah ke kasir darurat dengan keranjang yang sama). Kasir memproses lagi → dua transaksi, stok berkurang dua kali, laporan dan "Seharusnya di laci" kelebihan satu transaksi. Ketuk dobel biasa aman (permintaan kedua menemukan keranjang kosong).
- Dampak: penjualan dan stok tercatat dua kali; baru ketahuan saat laci kurang atau opname.
- Arah perbaikan: buat UUID per keranjang di komponen (diganti saat keranjang dikosongkan/tersimpan) dan kirim sebagai `client_uuid`, juga saat keranjang dioper ke kasir darurat.
- Bukti: ditelusuri dari kode. Yang belum dipastikan: seberapa sering jawaban hilang di jaringan nyata, dan apa yang ditampilkan Livewire saat itu.

<a id="kt-26"></a>

### KT-26 · Sedang · Terbukti, tergantung setelan MySQL: MySQL 5.7 / MariaDB lama: jam buka shift tertimpa jam tutup saat shift ditutup

> **Sudah diperbaiki 23 Desember 2026.** Kolom jam buka diganti tipenya, jadi tidak ikut berubah. Diuji di MySQL 5.7 dengan setelan yang bermasalah. Jam buka yang sudah telanjur tertimpa tidak bisa dikembalikan.

- Lokasi: `database/migrations/2026_10_29_200000_add_phase4_shift_loyalty_recipes.php:26` (`$table->timestamp('opened_at');` — satu-satunya kolom `timestamp` wajib-isi tanpa default di semua migrasi, dan kolom TIMESTAMP pertama di tabelnya); `app/Services/ShiftService.php:90-96` (tutup shift = UPDATE tanpa menyebut `opened_at`); tampilan `resources/views/components/shifts/⚡index.blade.php:310-314`.
- Skenario: Laravel membuat kolomnya sebagai `timestamp not null`. Pada MySQL 5.7 dan MariaDB sebelum 10.10 dengan pengaturan bawaan (`explicit_defaults_for_timestamp = OFF`), kolom TIMESTAMP pertama seperti itu otomatis menjadi `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`. Kasir buka shift 08:00 dan tutup 16:05 → `opened_at` ikut berubah jadi 16:05 (jam server database). Riwayat shift menampilkan "16:05–16:05" untuk semua shift; jam buka yang asli hilang permanen. Uang (`expected_cash`) tidak terpengaruh karena dihitung sebelum disimpan. Kalau jam server database bukan WIB, jam bukanya malah melenceng beberapa jam.
- Dampak: pemilik tidak bisa lagi melihat kapan shift dimulai/berapa lama kasir jaga; data demo dari seeder (yang menutup shift lewat jalur yang sama) akan menampilkan tanggal/jam buka = saat seeder dijalankan.
- Arah perbaikan: migrasi baru yang mengubah kolom jadi `dateTime('opened_at')` (atau `timestamp` dengan `DEFAULT CURRENT_TIMESTAMP` saja tanpa ON UPDATE).
- Bukti: perilaku MySQL ini terdokumentasi dan SQL yang dibuat Laravel sudah saya baca (`MySqlGrammar::typeTimestamp`), lihat "Cek ulang" di bawah. Cara memastikan (pilih satu): (a) `SHOW CREATE TABLE cashier_shifts` — lihat apakah baris `opened_at` memuat `ON UPDATE CURRENT_TIMESTAMP`; (b) jalankan `PosTokoMysqlCheckTest.php` dengan koneksi test MySQL 5.7 — gagal = bug nyata (di SQLite lulus); (c) buka `/shift` dengan data demo di MySQL dan lihat apakah jam buka = jam tutup / tanggalnya tanggal seeding. Di MySQL 8 bawaan masalah ini tidak ada.
- Cek ulang: dicoba di MySQL 5.7.39. Dengan `explicit_defaults_for_timestamp` mati (bawaan MySQL 5.7), jam buka langsung berubah menjadi jam tutup. Dengan setelan itu menyala (seperti di komputer Anda) jamnya aman. Cek setelan server produksi dengan `SELECT @@explicit_defaults_for_timestamp`; hasil 1 berarti aman.

<a id="kt-3"></a>

### KT-3 · Rendah · Terbukti: Sakelar "Pakai poin" tetap menyala setelah "Kosongkan": poin pelanggan berikutnya langsung terpotong

> **Sudah diperbaiki 24 Desember 2026.** "Pakai poin" mati lagi saat keranjang dikosongkan dan saat pelanggannya diganti. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:405-415` (`clearCart()` tidak mereset `usePoints`; bandingkan `clearCustomer()` baris 117-122 dan akhir `save()` baris 545 yang meresetnya).
- Skenario: kasir melayani Bu A dengan **Pakai poin** menyala, pembeli batal, kasir menekan **Kosongkan**. Pembeli berikutnya Pak B (80 poin) dipilih → tanpa menyentuh sakelar, Ringkasan langsung "Tukar 80 poin −Rp 8.000" dan kalau diproses poin Pak B habis terpakai. Jalur yang sama terjadi saat kasir darurat menutup diri (ia memanggil `clearCart()`).
- Dampak: poin pelanggan terpakai tanpa diminta (terlihat di layar, tapi mudah terlewat).
- Arah perbaikan: reset `usePoints` di `clearCart()` dan saat pelanggan berganti (`selectCustomer`).
- Bukti: `PosTokoProbe1Test::test_pakai_poin_terbawa_setelah_kosongkan` — lulus (`usePoints = true` setelah Kosongkan; transaksi B tersimpan dengan `points_redeemed = 80`).

<a id="kt-4"></a>

### KT-4 · Rendah · Terbukti: Sakelar "Bayar nanti (hutang)" tidak berpengaruh apa pun

> **Sudah diperbaiki 24 Desember 2026.** Sakelarnya sekarang menentukan: hutang hanya dicatat kalau "Bayar nanti (hutang)" menyala. Kalau uangnya kurang, di atas tombol proses ada tombol **Catat sisanya sebagai hutang**, yang meminta pelanggan dulu kalau belum dipilih. Ini mengubah kebiasaan lama (memilih pelanggan dan mengisi uang kurang langsung jadi hutang). Tes: `tests/Feature/KasirRapiTest.php`, `tests/Feature/CustomerDebtTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:911-921` (sakelar memakai `wire:model.live="payAsDebt"`), `:418-425` (`getDebtAmountProperty` memberi hasil sama untuk nyala/mati), `:124-138` (`togglePayAsDebt()` yang mengosongkan uang dibayar tidak pernah dipanggil dari layar; hanya dipanggil test `CustomerDebtTest`).
- Skenario: pelanggan dipilih. Sakelar MATI + uang dibayar 0 → tetap "Dicatat sebagai hutang Rp 10.000" dan tombol **Simpan sebagai Hutang**. Sakelar NYALA + uang dibayar 10.000 → tetap **Proses Transaksi** lunas, uang dibayar tidak dikosongkan. Yang menentukan hutang hanya: ada pelanggan + uang dibayar < total (sesuai panduan "Sisanya otomatis menjadi hutang").
- Dampak: tombol di layar yang tidak melakukan apa-apa; kasir yang memilih pelanggan hanya untuk poin lalu lupa mengisi uang akan menyimpan hutang penuh walau sakelar mati (tombolnya memang berubah kuning).
- Arah perbaikan: hapus sakelarnya, atau jadikan ia syarat (hutang hanya kalau sakelar menyala) dan sambungkan ke `togglePayAsDebt()`.
- Bukti: `PosTokoProbe1Test::test_toggle_bayar_nanti_tidak_berpengaruh` — lulus (tabel `debtAmount` identik untuk ON/OFF).

<a id="kt-11"></a>

### KT-11 · Rendah · Terbukti: Membatalkan transaksi hutang yang sudah dicicil: cicilannya hilang jejak

> **Sudah diperbaiki 24 Desember 2026.** Jendela "Batalkan transaksi" menyebut cicilan yang sudah diterima dan total yang harus dikembalikan. Setelah dibatalkan, pengingatnya tetap tampil di detail transaksi. Cicilannya tidak dialihkan otomatis ke hutang lain. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `app/Services/SaleService.php:435-480` (void tidak menyentuh `customer_payments`); `app/Models/Customer.php:33-38`.
- Skenario: hutang Rp 100.000, sudah dicicil Rp 40.000 (saldo 60.000). Owner membatalkan transaksinya (barang dikembalikan). Saldo hutang jadi Rp 0, cicilan Rp 40.000 tetap tercatat pada transaksi batal, dan tidak ada peringatan bahwa Rp 40.000 itu harus dikembalikan atau dialihkan ke hutang lain.
- Dampak: uang pelanggan yang sudah masuk tidak tertagih balik oleh sistem; tergantung ingatan pemilik.
- Arah perbaikan: di jendela void tampilkan "Sudah dibayar Rp … — kembalikan ke pelanggan", atau alihkan cicilan ke hutang lain pelanggan itu.
- Bukti: `PosTokoProbe2Test::test_void_transaksi_hutang_yang_sudah_dicicil` — lulus (saldo 0, cicilan tercatat 40000).

<a id="kt-12"></a>

### KT-12 · Rendah · Terbukti: Kasir melihat tautan nama pelanggan di Detail Transaksi, tapi tujuannya 403

> **Sudah diperbaiki 24 Desember 2026.** Kasir melihat nama pelanggan tanpa tautan. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `resources/views/components/sales/⚡detail.blade.php:307-312`; route `/pelanggan/{id}` hanya owner/admin (`routes/web.php:163-171`).
- Skenario: kasir membuka detail transaksi berpelanggan lalu mengetuk nama pelanggannya → halaman "Akses ditolak" (403).
- Dampak: jalan buntu bagi kasir.
- Arah perbaikan: tampilkan nama tanpa tautan untuk peran kasir.
- Bukti: `PosTokoProbe1Test::test_tautan_pelanggan_di_detail_403_untuk_kasir` — lulus (HTTP 403).

<a id="kt-13"></a>

### KT-13 · Rendah · Terbukti: Alamat `/jual/‹bukan angka›` menghasilkan galat 500, bukan 404

> **Sudah diperbaiki 24 Desember 2026.** Alamat dengan id bukan angka, atau angka yang terlalu panjang, sekarang dijawab "tidak ditemukan" (404) di semua halaman. Tes: `tests/Feature/AlamatSalahTest.php`.

- Lokasi: `routes/web.php:140` (tanpa `whereNumber('id')`), `resources/views/components/sales/⚡detail.blade.php:31` (`mount(int $id)`).
- Skenario: membuka `/jual/abc` (salah ketik, tautan terpotong) → HTTP 500 dan tercatat sebagai galat di log. Sama untuk `/jual/abc/struk` dkk. bila controllernya juga bertipe int (tidak saya cek).
- Dampak: halaman galat server dan log kotor untuk hal yang seharusnya "tidak ditemukan".
- Arah perbaikan: `->whereNumber('id')` pada route `/jual/{id}` dan turunannya.
- Bukti: `PosTokoProbe1Test::test_url_detail_bukan_angka` — mencetak `GET /jual/abc → HTTP 500`.

<a id="kt-14"></a>

### KT-14 · Rendah · Terbukti: Tombol pecahan "20rb / 50rb" mengisi uang pas saat total lebih besar dari pecahannya

> **Sudah diperbaiki 24 Desember 2026.** Tombol uang menampilkan pecahan berikutnya di atas total (total 30.000: 40rb, 50rb, 100rb), dan isinya selalu sama dengan tulisannya. Saat mencatat hutang, yang tampil pecahan di bawah total untuk uang muka. Berlaku juga di kasir darurat, kasir warung, dan tagihan meja. Tes: `tests/Feature/KasirRapiTest.php`; versi HP dicek di Chrome.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:1074-1078` (`$val = max($this->total, $q)`); sama di kasir darurat `resources/views/partials/offline/sell.blade.php:113`.
- Skenario: total Rp 30.000. Tombol **20rb** mengisi Uang dibayar Rp 30.000 (bukan 20.000) → transaksi langsung dianggap uang pas.
- Dampak: label tombol tidak sesuai isinya; pada penjualan berhutang kasir tidak bisa memakai tombol ini untuk uang muka 20rb.
- Arah perbaikan: sembunyikan/nonaktifkan pecahan yang lebih kecil dari total, atau isi sesuai labelnya.
- Bukti: `PosTokoProbe1Test::test_tombol_pecahan_saat_total_lebih_besar` — mencetak `20rb → paid=30000`.

<a id="kt-15"></a>

### KT-15 · Rendah · Dugaan: Nomor invoice masih bisa bentrok kalau 4 transaksi atau lebih masuk di saat yang sama

> **Sudah diperbaiki 24 Desember 2026.** Nomor yang bentrok dicoba lagi sampai 10 kali dengan jeda acak. Dicoba di MySQL: enam kasir menyimpan 150 transaksi bersamaan, dua kali; semuanya tersimpan dengan nomor berbeda dan stoknya cocok. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `app/Services/SaleService.php:118-135` (diulang paling banyak 3 kali), `:231-235` (nomor = jumlah transaksi hari itu + 1).
- Skenario: internet baru pulih, dua HP mengirim antrian offline-nya bersamaan sementara kasir ketiga menekan **Proses Transaksi**. Tiap percobaan bisa kalah dari kiriman HP lain; kalah 3 kali berturut-turut → transaksi kasir gagal dengan pesan SQL (lihat KT-16), atau kiriman offline dibalas 500 (HP mencoba lagi sendiri 30 detik kemudian, tidak ganda).
- Dampak: jarang; kasir harus menekan sekali lagi. Tidak ada uang/data yang hilang.
- Arah perbaikan: ambil nomor dari penghitung per toko per hari yang dikunci (`lockForUpdate`), atau naikkan batas ulang dan beri pesan "Coba lagi".
- Bukti: ditelusuri dari kode; tidak ada jalur lain yang membuat nomor bolong (transaksi tidak pernah dihapus, tanggal nomor = tanggal `created_at`). Bentrokan serentak sungguhan tidak bisa saya jalankan di SQLite satu koneksi.

<a id="kt-16"></a>

### KT-16 · Rendah · Terbukti: Galat database tampil apa adanya (SQL mentah berbahasa Inggris) di toast kasir

> **Sudah diperbaiki 24 Desember 2026.** Pesan database tidak pernah tampil lagi di layar kasir. Catatan diskon dibatasi 150 huruf, dan uang dibayar serta total dibatasi Rp 4 miliar dengan pesan biasa. Uang awal dan uang dihitung di Shift juga. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:519-522` (`catch (\RuntimeException $e)` menampilkan `$e->getMessage()`; pengecualian database adalah turunan `RuntimeException`). Pemicu yang pasti di MySQL: `:1012-1013` **Catatan diskon** tanpa `maxlength` dan `app/Services/SaleService.php:202` tidak memotongnya, sedangkan kolom `discount_note` VARCHAR(255) (`database/migrations/2026_05_24_065944_add_discount_to_sales_table.php:13`) dan `config/database.php:60` `strict => true`.
- Skenario: kasir mengisi diskon dan menempel catatan lebih dari 255 huruf (atau 245 huruf + "· Tukar 80 poin") lalu **Proses Transaksi** → di MySQL transaksi gagal dan toast berisi "SQLSTATE[22001]… Data too long for column 'discount_note' … insert into `sales` …" sepanjang ratusan huruf. Pemicu lain: **Uang dibayar** di atas Rp 4.294.967.295 (kolom `unsignedInteger`), dan bentrok nomor invoice (KT-15).
- Dampak: kasir melihat pesan teknis yang tidak bisa dipahami, dan isi perintah SQL (nama tabel/kolom) terlihat di layar.
- Arah perbaikan: tangkap hanya pengecualian buatan sendiri (kelas khusus, mis. `SaleException`), galat lain → "Transaksi gagal disimpan, coba lagi" + `report($e)`; beri `maxlength="255"` dan potong catatan diskon di server; batasi nominal uang.
- Bukti: `PosTokoProbe3Test::test_galat_database_tampil_mentah_di_toast_kasir` — lulus (toast 825 huruf diawali `SQLSTATE[23000]: Integrity constraint violation…`, bentrokan dibuat-buat). `::test_catatan_diskon_300_huruf_tidak_dipotong` — lulus (SQLite menyimpan 300 huruf utuh = aplikasi tidak memotong). Galat "Data too long" di MySQL sendiri tidak saya jalankan; test yang sama boleh dijalankan di MySQL (ia lulus kalau toast berisi SQLSTATE).

<a id="kt-17"></a>

### KT-17 · Rendah · Terbukti: Jumlah barang tidak bisa diketik, hanya ±1 per ketukan

> **Sudah diperbaiki 24 Desember 2026.** Jumlah di keranjang bisa diketik, dibatasi stok (barang tanpa hitung stok paling banyak 9.999). Berlaku juga di kasir darurat. Jumlah pecahan (0,5 kg) tetap belum bisa. Tes: `tests/Feature/KasirRapiTest.php`; layarnya dicek di Chrome.

- Lokasi: `resources/views/components/sales/⚡pos.blade.php:970-982` (jumlah berupa teks di antara tombol − dan +; tiap ketukan satu permintaan ke server).
- Skenario: pembeli grosir mengambil 48 botol → kasir mengetuk **+** 47 kali (atau scan 48 kali). Barang timbangan/pecahan (0,5 kg) tidak bisa sama sekali.
- Dampak: lambat untuk toko grosir/sembako; rawan salah hitung.
- Arah perbaikan: jadikan angka jumlah bisa diketuk lalu diketik (dibatasi stok).
- Bukti: dibaca dari Blade; tidak ada `input` jumlah di keranjang.

<a id="kt-18"></a>

### KT-18 · Rendah · Terbukti: Tutup shift mengeluarkan akun kasir tanpa memperingatkan transaksi offline yang belum terkirim

> **Sudah diperbaiki 24 Desember 2026.** Saat **Tutup shift** ditekan, transaksi yang tertahan dicoba dikirim dulu. Kalau masih ada, jendelanya menulis "Masih ada N transaksi belum terkirim" dengan tombol **Kirim sekarang** dan **Lihat daftarnya**. Hitungan laci menyesuaikan sendiri begitu terkirim. Dicek di Chrome dengan internet dimatikan; tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `resources/views/components/shifts/⚡index.blade.php:54-62` (kasir otomatis logout); peringatan antrian hanya dipasang pada form tombol Keluar (`resources/js/offline-queue.js`, `guardLogout`).
- Skenario: internet putus-nyambung, 3 transaksi masih "belum terkirim". Kasir menutup shift → langsung keluar tanpa konfirmasi. Antrian tetap di HP itu dan baru terkirim kalau akun yang sama masuk lagi di HP yang sama; sampai saat itu penjualannya tidak ada di laporan, dan uangnya tampil sebagai **Lebih** di shift (lihat KT-9).
- Dampak: penjualan tertunda masuk laporan, selisih laci tanpa penjelasan; kalau HP berganti pemakai/akun, antriannya bisa lama tidak terkirim.
- Arah perbaikan: di jendela "Tutup shift sekarang?" tampilkan "Masih ada N transaksi belum terkirim" dan coba kirim dulu sebelum menutup.
- Bukti: ditelusuri dari kode; perilaku antrian di HP sungguhan tidak dijalankan.

<a id="kt-19"></a>

### KT-19 · Rendah · Terbukti: Riwayat shift: hanya 30 terakhir tanpa rincian, dan owner tidak bisa menutup shift kasir yang lupa ditutup

> **Sudah diperbaiki 24 Desember 2026.** Owner/admin bisa menutup shift karyawan dari **Shift lain yang masih buka**: uang di laci diisi, dan nama yang menutup ikut dicatat. Riwayat bisa dimuat lebih lama, dan tiap shift bisa diketuk untuk melihat rinciannya. Tes: `tests/Feature/KasirRapiTest.php`.

- Lokasi: `resources/views/components/shifts/⚡index.blade.php:73-76` (`limit(30)`), `:281-297` (daftar "Shift lain yang masih buka" tanpa tombol), `app/Services/ShiftService.php:41-43`.
- Skenario: kasir pulang lupa tutup shift (atau berhenti kerja). Owner melihat namanya di **Shift lain yang masih buka** tapi tidak bisa berbuat apa-apa; shift itu terus menghitung semua transaksi kasir tersebut berhari-hari, dan kasir itu tidak bisa buka shift di toko lain milik owner yang sama ("Shift kamu di ‹toko› masih buka"). Toko dengan 2 kasir × 2 shift sehari kehilangan riwayat setelah ±1 minggu dari layar; rincian tunai/QRIS per shift tutup tidak bisa dilihat lagi.
- Dampak: owner tidak bisa membereskan shift gantung; pemeriksaan selisih lama tidak bisa dilakukan dari aplikasi.
- Arah perbaikan: tombol "Tutup paksa" untuk owner/admin (dengan catatan), halaman berikutnya/saringan tanggal, dan rincian per shift.
- Bukti: dibaca dari kode.

<a id="kt-22"></a>

### KT-22 · Rendah · Dugaan: Kasir darurat: tombol bayar tidak dijaga dari ketukan dobel

> **Sudah diperbaiki 24 Desember 2026.** Ketukan kedua selagi menyimpan diabaikan dan tombolnya mati. Dicek di Chrome: tiga ketukan cepat menghasilkan satu transaksi.

- Lokasi: `resources/js/offline-sell.js:129-155` (`pay()` tanpa penanda "sedang menyimpan"; kasir warung `resources/js/fnb-cart.js` punya penanda `saving`).
- Skenario: di HP lambat kasir mengetuk **Uang pas** / **Simpan transaksi** dua kali cepat sebelum jendela "Tersimpan di HP" muncul → dua transaksi dengan UUID berbeda masuk antrian → terkirim dua-duanya.
- Dampak: penjualan ganda dari mode darurat.
- Arah perbaikan: pasang penanda `saving` seperti di `fnb-cart.js` dan matikan tombol selama menyimpan.
- Bukti: dibaca dari kode. Yang belum dipastikan: apakah jeda penulisan IndexedDB di HP nyata cukup lama untuk ketukan kedua masuk.

<a id="kt-23"></a>

### KT-23 · Rendah · Dugaan: Kasir darurat: scan dengan scanner fisik saat fokus di tombol +/− menambah barang yang salah; kamera tidak tersedia

> **Sudah diperbaiki 24 Desember 2026.** Hasil scan ditangkap di mana pun fokusnya, dan diabaikan selagi jendela bayar terbuka. Tombol kamera ada kalau browsernya punya pemindai barcode sendiri (Chrome Android); di iPhone kamera belum tersedia saat offline. Dicek di Chrome dengan ketikan secepat scanner; scanner dan kamera sungguhan belum dicoba.

- Lokasi: `resources/js/barcode-scanner.js` (berhenti lebih awal saat kasir darurat terbuka), `resources/views/partials/offline/sell.blade.php` (scan hanya lewat kolom **Cari nama atau scan barcode…** + Enter).
- Skenario: kasir baru saja mengetuk **+** pada Gula, lalu scan Kopi. Karena fokus masih di tombol **+**, angka barcode tidak masuk ke mana-mana dan Enter dari scanner "menekan" tombol itu → Gula bertambah 1, Kopi tidak masuk.
- Dampak: isi keranjang salah tanpa pesan apa pun.
- Arah perbaikan: saat kasir darurat terbuka, tangkap scan secara global seperti di layar Jual biasa dan arahkan ke pencarian darurat.
- Bukti: ditelusuri dari kode; perlu scanner sungguhan untuk memastikan.

<a id="kt-24"></a>

### KT-24 · Rendah · Terbukti: Kasir darurat: Enter pada kata yang cocok dengan beberapa barang dijawab "tidak ada di katalog HP ini"

> **Sudah diperbaiki 24 Desember 2026.** Muncul petunjuk "Ada beberapa barang yang cocok. Ketuk salah satu di daftar.", dan kata yang diketik tidak dihapus. Dicek di Chrome.

- Lokasi: `resources/js/offline-sell.js:85-95` (`enter()`).
- Skenario: kasir mengetik "indomie" (ada 4 varian di daftar) lalu Enter → pesan "indomie tidak ada di katalog HP ini" dan kolom dikosongkan, padahal barangnya ada dan baru saja tampil.
- Dampak: pesan yang salah; kasir mengira barangnya belum tersimpan di HP.
- Arah perbaikan: kalau hasilnya lebih dari satu, biarkan daftar tampil ("Pilih salah satu") dan jangan kosongkan kolom.
- Bukti: dibaca dari kode (cabang "bukan tepat satu hasil" memakai pesan yang sama dengan "nol hasil").

<a id="kt-25"></a>

### KT-25 · Rendah · Terbukti: Kata-kata dan panduan yang kurang pas untuk toko

> **Sudah diperbaiki 24 Desember 2026.** Istilahnya mengikuti jenis usaha, toko punya panduan "Internet putus saat jualan" bergambar, tombolnya disebut **Riwayat** di layar dan panduan, tertulis "jenis barang", dan tanggal tampil kalau bukan hari ini. Tes: `tests/Feature/KasirRapiTest.php`, `tests/Feature/GuidePageTest.php`.

- Lokasi dan isi:
  - `resources/views/partials/offline/pending.blade.php:34` — alasan penolakan menyarankan "aktifkan lagi menunya"; di toko namanya "barang".
  - `app/Support/GuideTopics.php:279-284` — topik panduan "internet putus" hanya ada untuk warung (`if ($fnb)`); toko punya Kasir darurat tapi tidak ada panduannya.
  - `app/Support/GuideTopics.php:292` menyebut "Transaksi terakhir", sedangkan tombol di layar lebar bertulisan **Riwayat** dan di HP hanya ikon jam.
  - `resources/views/components/sales/⚡pos.blade.php:702-716` dan jendela Transaksi Berhasil — "N barang" sebenarnya jumlah baris (3 Gula + 2 Kopi = "2 barang"); daftar hanya menampilkan jam tanpa tanggal, padahal bisa berisi transaksi kemarin.
- Dampak: pemilik/kasir toko bingung membaca petunjuk.
- Arah perbaikan: pakai istilah sesuai jenis usaha, tambahkan topik panduan offline untuk toko, samakan nama tombol, tulis "N jenis barang" dan tambahkan tanggal bila bukan hari ini.
- Bukti: dibaca dari file-file di atas.

## Belum dicek

- Scanner fisik USB/Bluetooth (kecepatan ketik, akhiran Enter/Tab, fokus di kolom lain) — hanya logika servernya yang diuji.
- Kamera: baca barcode (BarcodeDetector/ZXing), "Kenali barang", izin kamera, https.
- Cetak struk: RawBT/printer Bluetooth, dialog cetak browser, **Bagikan gambar**, tautan WA. Isi struk/invoice (ReceiptController) tidak saya periksa; juga `/jual/abc/struk` dkk. dengan id bukan angka.
- Service worker, IndexedDB, mode pesawat, pindah otomatis ke/dari Kasir darurat, kirim otomatis saat online — semuanya hanya dibaca dari kode, tidak dijalankan di browser.
- Pasang ke layar utama dengan ikon SVG saja (Android/iOS).
- Perilaku Livewire saat sinyal buruk (poll 30 detik gagal, sesi habis di tengah transaksi) — dasar KT-20 dan KT-21.
- Keserentakan di MySQL sungguhan: dua kasir merebut stok terakhir (kode mengunci baris barang, seharusnya aman) dan bentrok nomor invoice (KT-15).
- Semua yang khusus MySQL (KT-16 "Data too long", KT-26) — database lokal tidak dipakai.
- Tampilan (tata letak HP/komputer, mode gelap, teks terpotong) tidak dilihat sama sekali; saya bekerja dari kode dan test tanpa browser.
- Di harness test, **Stok awal** yang dikosongkan pada form tambah barang cepat kembali ke 1; di browser sungguhan (nilai kosong dan simpan dalam satu permintaan) seharusnya muncul pesan wajib isi — belum dicoba di browser.

# Riset pesaing: apa yang dibenci pengguna POS Indonesia

Dibuat 2026-11-06 dengan skill `replica-entrepreneur`, untuk Tosellba (warung kuliner kecil).

## Sampel dan batasannya

- **1.395 review App Store Indonesia** (1.378 setelah duplikat dibuang) dari 14 aplikasi POS. Diambil lewat feed RSS resmi Apple, teks persis seperti aslinya, di [reviews.csv](reviews.csv). Aplikasinya: Majoo (+Owner), Kasir Pintar, Olsera, Moka, Loyverse, PosSaku, Kasir Warung, POST. (Payfazz), Youtap, Kasir Mini, MKASIR, ESB POSLite, dan Bisakasir.
- **Yang saya baca satu per satu: 217 review bintang 1–3 sejak Januari 2023.** Angka di bawah adalah jumlah review hasil kode manual saya, bukan hasil hitungan mesin. Daftar ID per tema ada di bagian akhir. Peringkat otomatis dari `reviews.py` ada di [feedback.md](feedback.md).
- **Tidak terjangkau:** Google Play (halamannya hanya menampilkan 3 review dan alat baca saya memotong kutipannya), Reddit (memblokir akses tanpa login), dan Pawoon & Qasir (tidak ada di App Store Indonesia). Sebagai pembanding, rating Qasir di Play Store 3,6 dari 29,7 ribu ulasan.
- **Bias yang perlu diingat:**
  1. Semua review berasal dari pengguna iPhone/iPad, sedangkan warung umumnya memakai Android murah. Keluhan printer (banyak yang khusus iOS) dan bug iOS kemungkinan terlalu besar porsinya.
  2. Rata-rata bintang tidak bisa dipercaya. Kasir Pintar punya 500 review dengan rata-rata 4,83 dalam 11 bulan. Ada juga review Majoo yang menulis bahwa teknisinya *"insist ambil tab sy untuk kasi review bintang 5 di appstore yang dia ketik sendiri"* (ID 11816941328).
- Link kutipan mengarah ke halaman review aplikasinya di App Store, karena Apple tidak menyediakan link per review. Setiap kutipan saya beri ID review supaya bisa dilacak di `reviews.csv`.

## 1. Yang mereka benci

| # | Masalah | Review | Aplikasi |
| --- | --- | --- | --- |
| 1 | **Angka tidak bisa dipercaya**: stok berubah sendiri, pesanan hilang atau dobel, laporan kasir beda dengan laporan owner | 37 | 10 |
| 2 | **Customer service dan sales menghilang setelah dibayar**: jawaban template, dilempar ke sana-sini | 36 | 8 |
| 3 | **Sudah bayar tapi dijebak atau tidak aktif**: plugin berbayar tambahan, data dikunci, ditagih saat masih trial, sudah bayar tapi akun tidak aktif | 31 | 8 |
| 4 | **Login, daftar, atau logout yang bikin repot**: logout sendiri tiap hari, kode undangan, diminta KTP dan selfie | 18 | 8 |
| 5 | **Printer dan struk**: tidak terhubung, hanya logo yang tercetak, laci kasir tidak terbuka | 16 | 8 |
| 6 | **Aplikasi mati saat ramai atau saat internet jelek** | 13 | 5 |
| 7 | **Terlalu ribet untuk UMKM** | 12 | 3 |
| 8 | **Update merusak**: makin lemot, fitur hilang, update otomatis tanpa pilihan | 11 | 4 |
| 9 | **QRIS bermasalah**: pembayaran tidak masuk ke POS, dana telat cair | 11 | 3 |
| 10 | Kasir bisa membuka laci atau mengakali sistem *(tipis: hanya 3 review)* | 3 | 3 |

**Kutipan pilihan**

1. **Angka:**
   - *"Customer pesennya 10 menu, pas bayar yang keluar cuma 7 menu di tagihannya. Restoran buntung jadinya harus nombok"* (Majoo, 1★, ID 11566402012, [App Store](https://apps.apple.com/id/app/id1642259472?see-all=reviews))
   - *"Stock tiba2 hilang Kadang2 nambah sendiri / Saya uda nuduh yg enggk2 sama karywan saya"* (POST., 1★, ID 11242445917, [App Store](https://apps.apple.com/id/app/id1501307847?see-all=reviews))
   - *"Menu rawon harusnya keluar 10 porsi, kecatatnya 9 porsi!! ... Malah jadi beban, hitung manual lagi!!!!"* (POST., 1★, ID 10303306791, [App Store](https://apps.apple.com/id/app/id1501307847?see-all=reviews))
2. **Customer service dan sales:**
   - *"hati2 di awal dia nawarin produk fast respon giliran sudah berlangganan sangat susah untuk di hubungi"* (Majoo, 1★, ID 12949768262, [App Store](https://apps.apple.com/id/app/id1642259472?see-all=reviews))
   - *"Saat akan perpanjangan subsribtion tahunan salesnya sibuk mengingatkan…giliran ada kendala dalam penggunaan aplikasi,,hilang no respon"* (Olsera, 1★, ID 12997251690, [App Store](https://apps.apple.com/id/app/id1172633730?see-all=reviews))
3. **Bayar tapi dijebak:**
   - *"Mau pake a bayar, mau pake b bayar lagi pluginnya. Kebanyakan bayar bayar."* (Kasir Pintar, 1★, ID 14633356854, [App Store](https://apps.apple.com/id/app/id1594336570?see-all=reviews))
   - *"Terjebak harus bayar yg pro. Pdhal sebelumnya ngga pernah nyoba trialnya. So data ngga bisa diakses."* (PosSaku, 2★, ID 12985011242, [App Store](https://apps.apple.com/id/app/id1665500068?see-all=reviews))
4. **Login:**
   - *"Setiap hari kelog out sendiri, masa harus login ulang tiap hari"* (Majoo Owner, 3★, ID 10067617954, [App Store](https://apps.apple.com/id/app/id6446137792?see-all=reviews))
   - *"Masa baru daftar disuruh foto KTP, selfie dg KTP, dan tandatangan. Berasa mau ngajukan pinjaman online"* (Youtap, 3★, ID 9655231301, [App Store](https://apps.apple.com/id/app/id1568058454?see-all=reviews))
5. **Printer:**
   - *"“No compatible printer found” padahal uda beli printer sesuai rekomendasi di web moka ... grab merchant aja lnsg bisa printer apapun"* (Moka, 2★, ID 11472819206, [App Store](https://apps.apple.com/id/app/id955811575?see-all=reviews))
6. **Mati saat ramai atau saat internet jelek:**
   - *"pas lagi rame aplikasi tiba tiba-tiba gk bisa dibuka sampai berjam jam"* (Youtap, 1★, ID 14178029061, [App Store](https://apps.apple.com/id/app/id1568058454?see-all=reviews))
   - *"Kalau aplikasi POS harus selalu online, setiap gangguan internet langsung terasa dampaknya: transaksi terhenti, pelanggan menunggu"* (Majoo, 2★, ID 13703844796, [App Store](https://apps.apple.com/id/app/id1642259472?see-all=reviews))
7. **Ribet:**
   - *"Terlalu ribet untuk UMKM. Sering bug dan error. Harus di sinkronisasi terus kalo nggak laporan kasir dan owner beda."* (Majoo, 1★, ID 10514112299, [App Store](https://apps.apple.com/id/app/id1642259472?see-all=reviews))
8. **Update:**
   - *"yang di pakai hanya perlu yang simple bukan di buat terlalu ribet gara-gara update melulu, yang parahnya update otomatis dari pusat"* (Majoo, 1★, ID 12026983772, [App Store](https://apps.apple.com/id/app/id1642259472?see-all=reviews))
9. **QRIS:**
   - *"transaksi di hp customer berhasil tapi di aplikasi kasir tidak terkonfirmasi pembayaran. Sehingga sering double bill."* (Youtap, 1★, ID 9701570973, [App Store](https://apps.apple.com/id/app/id1568058454?see-all=reviews))
10. **Laci kasir:**
    - *"laci terbuka dengan mudah dan karyawan bisa otak atik duit yg ada di laci kasir TANPA harus menggunakan PIN"* (Olsera, 1★, ID 12116120179, [App Store](https://apps.apple.com/id/app/id1172633730?see-all=reviews))

## 2. Yang kurang (diminta dengan menyebut fiturnya)

Semua tema di sini tipis, karena masing-masing hanya punya 1–2 review. Anggap sebagai petunjuk, bukan tren.

| Permintaan | Kutipan | Di Tosellba |
| --- | --- | --- |
| Kirim tagihan atau struk sebagai gambar/PDF, bukan hanya dicetak | *"Saran untuk bill bisa di share Pdf/jpg ke customer tdk harus ke perangkat cetak krn bisnis FnB skarang byk yg via online"* (MKASIR, 3★, ID 13512716111). Diminta juga di Kasir Mini (5★, ID 14120273436) | Sebagian: struk WA masih berupa teks |
| Diskon per produk, bukan hanya per tagihan | *"tolong tambahkan fitur diskon di setiap produk, jangan langsung diskon seluruh penjumlahan"* (Kasir Warung, 4★, ID 14091555876). Sama dengan Youtap (ID 9701570973) | Belum: hanya ada diskon transaksi |
| Ubah harga sementara per item | *"Mohon adakan opsi ubah harga sementara pada tiap item penjualan dong kak"* (Kasir Mini, 4★, ID 14044749563) | Perlu dicek |
| Menu otomatis nonaktif saat stok habis | *"Katanya ada fitur kalau inventory habis, maka otomatis menu akan OFF dan tidak bisa terjual. Tapi ternyata tidak ada."* (Majoo, 1★, ID 11816941328) | Perlu dicek: saat ini baru ada peringatan stok bahan hampir habis |
| Varian wajib dipilih ("es atau panas?") dan cukup nama pelanggan | *"required variant (like, you always ask people "want ice or hot drinks?")"* dan *"customer name is enough others optional"* (Majoo, 2★, ID 10425939303) | Sudah: grup modifier wajib, nama opsional |
| Biaya tambahan per transaksi | *"tidak ada opsi menambah biaya di transaksi penjualan"* (Kasir Pintar, 2★, ID 13918439088) | Perlu dicek |

## 3. Yang belum terlayani (bahan positioning)

1. **Warung yang hanya butuh "jualan lancar, struk keluar, kas rapi".** Kutipan paling jelas: *"hal paling penting dari sistem POS sebenarnya bukan fitur yang canggih, tapi aplikasi bisa dipakai jualan dengan lancar kapan pun. / Selama transaksi bisa jalan, struk bisa keluar, dan kas tercatat rapi, itu sudah sangat membantu."* (Majoo, 2★, ID 13703844796). Penulis yang sama mengeluh bahwa offline hanya ada *"di paket berbayar tinggi"*. Didukung oleh tema "ribet" (12 review) dan "mati saat ramai" (13 review).
2. **Pemilik yang tidak bisa memercayai angkanya sendiri, lalu mencurigai karyawan.** Dua review menulis bahwa karyawan sampai dituduh curang karena angka di sistem salah (ID 11242445917 dan 12041667319). Ini sisi emosional dari tema #1 (37 review).
3. **Usaha kecil yang tidak mau berurusan dengan sales.** Banyak cerita dengan pola yang sama: janji manis, hard selling, lalu menghilang setelah bayar (ID 11690433274, 10514112299, 10001036002, 9688198117). POS besar dijual lewat tim sales dan onboarding. Warung kecil butuh produk yang bisa dipakai sendiri tanpa didampingi.

## 4. Rencana perbaikan

Kolom "Sekarang" menunjukkan kondisi Tosellba per SPEC 2026-10-31. Urutannya berdasarkan kuatnya bukti dikali murahnya perbaikan.

| # | Perbaikan | Ukuran | Sekarang | Bukti |
| --- | --- | --- | --- | --- |
| 1 | **Angka yang bisa dipercaya.** Tiap perubahan stok, harga, void, dan hapus dicatat (siapa, kapan, dari berapa jadi berapa). Ada halaman "kenapa stok ini segini?" per menu/bahan, dan layar tutup shift yang menunjukkan selisih per transaksi. Transaksi offline yang belum terkirim diberi tanda jelas, supaya laporan tidak diam-diam kurang. | M | Sebagian: data sudah satu sumber (tanpa sinkron manual antar-HP), shift menampilkan selisih, batal pesanan wajib alasan. Belum ada jejak perubahan stok/harga untuk pemilik. | 37 review, 10 aplikasi |
| 2 | **Data tidak pernah disandera.** Paket Gratis atau langganan yang habis tetap bisa *melihat dan mengunduh* semua riwayat. Yang dibatasi fiturnya, bukan akses ke data. | S | Belum: paket Gratis `history_days = 30` | 31 review, 8 aplikasi (bagian "data dikunci") |
| 3 | **Bayar langsung aktif, atau jelas kenapa belum.** Setelah bayar, status muncul di layar. Kalau pembayaran tercatat tapi paket belum aktif, sistem mengaktifkan otomatis atau memberi tahu pemilik dan admin. | S | Sebagian: webhook Midtrans + `payments:sync` tiap 10 menit sudah ada | 31 review, 8 aplikasi (bagian "sudah bayar tidak aktif") |
| 4 | **Bantuan tanpa sales.** Tombol "Laporkan masalah" di dalam aplikasi yang otomatis membawa konteks (usaha, halaman, waktu), status laporan bisa dilihat pemilik, janji waktu respons ditulis terbuka, dan ada pengumuman jika sedang gangguan. | M | Belum | 36 review, 8 aplikasi |
| 5 | **Tidak logout sendiri di HP kasir.** Sesi panjang per perangkat, masuk cepat pakai PIN kasir, daftar tanpa KTP dan kode undangan. | S | Perlu dicek: lama sesi dan PIN kasir | 18 review, 8 aplikasi |
| 6 | **Printer yang pasti jalan dan struk tanpa printer.** Halaman "tes printer" dengan daftar printer yang sudah diuji, cetak struk saat offline, serta struk/tagihan berupa gambar yang bisa dibagikan ke WA. | S–M | Sebagian: RawBT 58/80 mm dan struk WA teks. Belum: cetak offline, struk gambar | 16 review, 8 aplikasi + 2 permintaan |
| 7 | **Update yang tidak mengejutkan.** Catatan "Yang baru" di dalam aplikasi, perubahan besar diumumkan dulu, dan posisi tombol utama kasir tidak dipindah tanpa pemberitahuan. | S | Belum | 11 review, 4 aplikasi |
| 8 | **Uji jam sibuk.** Uji beban kasir dan papan pesanan dengan pola malam Minggu sebelum launch, plus pemantauan waktu respons. | S | Belum | 13 review, 5 aplikasi |

Masalah harga dan tagihan (#2, #3, dan "plugin berbayar") juga dibawa ke `/replica-launch`. Struktur paket Tosellba saat ini sudah menjawab sebagian besar keluhan itu: satu paket Rp 50.000 (perkenalan Rp 35.000), semua fitur, tanpa batas kasir. Ini perlu ditonjolkan.

QRIS (#9 di daftar keluhan) sengaja tidak dimasukkan. Tosellba memakai QRIS statis yang dananya langsung masuk ke rekening warung, jadi masalah "dana telat cair" tidak terjadi. Kalau nanti QRIS dinamis dibuat, 11 review ini jadi daftar hal yang harus dihindari.

## 5. Positioning

**A. Angka yang bisa dipercaya** (rekomendasi)
> Untuk pemilik warung yang capek karena catatan kasir tidak cocok dengan uang di laci, Tosellba mencatat setiap pesanan, perubahan stok, dan pembatalan: siapa, kapan, berapa. Laporannya bisa dipercaya tanpa sinkron manual.
> Bukti: tema "angka tidak bisa dipercaya", 37 review dari 10 aplikasi.

**B. Satu harga, semua fitur, tanpa sales**
> Untuk pemilik warung yang kapok dirayu sales lalu ditinggal, Tosellba punya satu paket Rp 50.000/bulan dengan semua fitur, bisa dipakai sendiri tanpa sales, dan datamu tidak pernah dikunci.
> Bukti: "bayar tapi dijebak" (31 review, 8 aplikasi) + "CS/sales menghilang" (36 review, 8 aplikasi).

**C. Tetap jualan walau sinyal hilang**
> Untuk warung yang sinyalnya putus-putus, kasir Tosellba tetap mencatat pesanan tanpa internet dan mengirimnya otomatis saat sinyal kembali, tanpa paket mahal.
> Bukti: "mati saat ramai/internet jelek", 13 review dari 5 aplikasi. Fiturnya sudah ada, tapi buktinya paling sedikit.

**Saya sarankan A sebagai headline, dengan B sebagai baris pendukung di bagian harga.** Alasannya:
- A punya bukti terbanyak dan menyentuh rasa sakit yang paling mahal, yaitu uang hilang dan karyawan dicurigai.
- Arsitektur Tosellba sudah separuh jalan ke sana (satu sumber data, shift dengan selisih).
- B mudah ditiru pesaing dengan menurunkan harga. A butuh produk yang memang benar.

Aturan: jangan sebut nama pesaing di nama aplikasi, iklan, atau listing store. Halaman perbandingan dengan pesaing perlu dicek ahli hukum dulu. Kutipan review di atas adalah bahan riset dan **tidak boleh dipakai sebagai testimoni** di landing page.

## Lampiran: ID review per tema (bintang 1–3, sejak 2023)

Dicek dengan `scripts/coded_counts.py` (di folder scratchpad sesi riset): semua ID ada di `reviews.csv`, berbintang ≤ 3, dan bertanggal ≥ 2023-01-01.

- **Angka tidak bisa dipercaya (37):** 14609526414 14575220134 14345004618 14272523892 14265643755 14135395796 13838647138 13346660376 12684716092 12650099801 12339670957 12157479998 12041667319 11933536384 11566402012 11548802989 11242445917 11112107502 11102394669 11084371180 11031323019 11031013426 10973982788 10854870605 10439636027 10303306791 10263764715 10087441213 9838542990 9701570973 9688198117 13607179847 14449396165 10881337431 10823917622 11174295415 10514112299
- **CS/sales menghilang (36):** 14691742663 14623079366 14478833435 14413703800 14184113687 13552263575 13545896592 13405476183 13285134287 12997251690 12949768262 12394783876 12157479998 11690433274 10891529307 10888588688 10827939908 10514112299 10488316683 10360021572 10240153651 10001036002 9838542990 9688198117 9544782450 11983879615 10823917622 12954132963 12658053451 13169000348 13801430997 14507778556 11031013426 11102394669 11525887978 11816941328
- **Bayar tapi dijebak (31):** 14633356854 14599237496 14521784870 14442948228 14420747292 14203710609 13910966014 14013051230 13789710489 13738469383 13721695607 13676513743 13645386280 13631386869 13556361362 13472653635 13186090562 13022558496 12985011242 12961855413 12734052951 12730896339 13948455922 14123995538 13293956366 11983879615 11816941328 11431677880 9809179166 10240153651 14736709547
- **Login/daftar/logout (18):** 14586175943 14562616304 14502614258 14362760247 14190474727 13642155744 12953385643 12687491048 10715984180 10377316437 10067617954 10034983184 9935025671 9655231301 13607179847 12373738079 13285134287 10859673810
- **Printer & struk (16):** 14732822898 14560148337 14278142906 13970175601 13929553461 13771914960 13706780757 13684846779 12763808393 11924914156 11472819206 10829415231 10397197739 10087441213 9537886348 13552263575
- **Mati saat ramai/internet jelek (13):** 13703844796 14239595283 14205227908 14178029061 12454506419 12174745469 11774815784 11548802989 9971023365 9585990602 13448980929 13642155744 10543127444
- **Terlalu ribet (12):** 10514112299 11658683589 10425939303 12026983772 13789710489 13942639166 10289635953 11206444579 14264941668 11967528654 13472653635 10263764715
- **Update merusak (11):** 12026983772 13970175601 14013051230 13608099234 13363365101 13345451831 10811837775 10854870605 11658683589 10973982788 12356570553
- **QRIS & pencairan (11):** 12954132963 12850336038 12658053451 12550022317 11684137638 11597426271 10681189920 10360021572 9701570973 10823917622 12986349720
- **Kontrol kasir (3):** 12116120179 12041667319 11242445917

Satu review bisa masuk ke lebih dari satu tema.

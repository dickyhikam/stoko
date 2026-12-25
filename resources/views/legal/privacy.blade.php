<section id="peran">
    <h2>1. Siapa kami & peran kami</h2>
    <p>Kebijakan ini menjelaskan data apa yang diproses Tosellba, untuk apa, dan bagaimana kami melindunginya, sesuai Undang-Undang No. 27 Tahun 2022 tentang Pelindungan Data Pribadi (UU PDP).</p>
    @if($operator = \App\Support\Site::operator())<p>Tosellba diselenggarakan oleh {{ $operator }}.</p>@endif
    <ul>
        <li>Untuk data akun Anda (pemilik, admin, dan kasir), Tosellba adalah <b>pengendali data</b>.</li>
        <li>Untuk data pelanggan dan pembeli yang Anda catat, <b>usaha Anda</b> adalah pengendali data, dan Tosellba memprosesnya atas nama Anda sebagai <b>prosesor data</b>.</li>
    </ul>
</section>

<section id="data">
    <h2>2. Data yang kami proses</h2>
    <h3>Akun</h3>
    <p>Nama, email, nomor HP, dan kata sandi. Kata sandi disimpan sebagai hash satu arah, sehingga tim kami pun tidak dapat membacanya.</p>
    <h3>Data usaha</h3>
    <p>Nama, alamat, dan titik lokasi usaha (opsional), logo dan gambar QRIS, rekening untuk transfer, barang/menu, harga, stok, transaksi, shift kasir, laporan, serta pengaturan struk.</p>
    <h3>Bahan & resep (warung)</h3>
    <p>Bahan baku, resep, takaran per porsi, HPP, catatan belanja bahan, harga beli, supplier, stok gudang dan dapur, serta hasil hitung sisa. Perlakuan khususnya dijelaskan di bagian 4.</p>
    <h3>Pelanggan & pembeli Anda</h3>
    <p>Nama, nomor HP, catatan hutang, data reservasi (nama, nomor HP, jumlah tamu, waktu, dan catatan), serta isi pesanan dari meja beserta nama yang diisi pembeli. Pembeli yang memesan dari meja tidak perlu akun maupun nomor HP.</p>
    <h3>Penilaian & testimoni</h3>
    <p>Bila Anda mengirim penilaian dari aplikasi atau mengisi testimoni lewat tautan undangan: rating, isi penilaian, serta nama dan nama usaha. Penilaian hanya tampil di situs bila Anda mengizinkannya dan setelah kami tinjau; tanpa izin, penilaian hanya dibaca tim kami sebagai masukan.</p>
    <h3>Teknis</h3>
    <p>Alamat IP, jenis peramban dan perangkat, waktu akses, serta cookie sesi untuk menjaga akun tetap masuk dan aman.</p>
    <h3>Pembayaran langganan</h3>
    <p>Diproses oleh {{ app(\App\Services\PaymentService::class)->partnerName() ?? 'mitra pembayaran kami' }}. Kami hanya menerima status, nominal, dan metode pembayaran, bukan nomor kartu atau PIN.</p>
</section>

<section id="tujuan">
    <h2>3. Untuk apa data dipakai</h2>
    <ul>
        <li>Menjalankan kasir, stok, resep dan HPP, laporan, serta fitur lain yang Anda pakai.</li>
        <li>Menagih langganan dan mengirim pemberitahuan penting, seperti masa coba atau masa aktif yang akan habis.</li>
        <li>Menjaga keamanan: membatasi percobaan masuk, mencegah penyalahgunaan, dan menyelidiki gangguan.</li>
        <li>Membantu Anda saat Anda menghubungi kami.</li>
    </ul>
    <p>Kami <b>tidak</b> menjual data Anda, tidak memakai data transaksi atau resep untuk iklan, dan tidak memakainya untuk melatih kecerdasan buatan (AI).</p>
</section>

<section id="resep">
    <h2>4. Resep & takaran: perlakuan khusus</h2>
    <div class="callout">
        <x-icon name="lock" class="w-5 h-5" />
        <span>Resep dan takaran sering kali adalah nilai utama sebuah warung. Karena itu kami menjaganya lebih ketat daripada data biasa.</span>
    </div>
    <ul>
        <li><b>Terpisah per usaha.</b> Setiap data terikat ke usaha Anda dan tidak dapat dibuka oleh usaha lain.</li>
        <li><b>Anda yang menentukan akses.</b> Hanya pemilik dan admin yang dapat membuka halaman bahan dan resep. Kasir hanya melihat menu dan harga jual.</li>
        <li><b>Tidak tampil di panel internal.</b> Panel tim Tosellba hanya menampilkan ringkasan akun (jumlah barang, jumlah dan total transaksi, daftar pengguna, serta pembayaran langganan), tanpa isi resep, takaran, atau HPP.</li>
        <li><b>Dibuka hanya bila perlu.</b> Tim kami membuka data usaha hanya atas permintaan Anda untuk bantuan, untuk menangani insiden keamanan, atau karena kewajiban hukum. Perubahan yang dilakukan tim kami pada akun usaha tercatat di log aktivitas.</li>
        <li><b>Tidak keluar dari Tosellba.</b> Tidak dijual, tidak dibagikan ke mitra, dan tidak dipakai untuk iklan maupun melatih AI.</li>
        <li><b>Ikut terhapus.</b> Saat Anda meminta penghapusan, resep dan takaran ikut dihapus bersama data usaha (lihat bagian 8).</li>
    </ul>
    <p>Pesanan bahan ke supplier lewat WhatsApp hanya berisi nama bahan dan jumlah yang dipesan, tidak memuat resep atau takaran.</p>
</section>

<section id="berbagi">
    <h2>5. Dengan siapa data dibagikan</h2>
    <p>Hanya dengan penyedia yang membantu layanan berjalan, sebatas yang mereka perlukan:</p>
    <ul>
        <li><b>Penyedia hosting dan email:</b> menyimpan data dan mengirim email, misalnya untuk atur ulang kata sandi.</li>
        <li><b>{{ app(\App\Services\PaymentService::class)->partnerName() ?? 'Mitra pembayaran' }}:</b> memproses pembayaran langganan.</li>
        <li><b>OpenStreetMap (Nominatim):</b> saat Anda mencari lokasi usaha, teks alamat atau titik yang Anda pilih dikirim untuk menemukan lokasinya. Tidak ada data lain yang ikut dikirim.</li>
        <li><b>Google AdSense</b> (hanya Paket Gratis, bila aktif): menampilkan iklan dan dapat memakai cookie sesuai kebijakan Google. Google tidak menerima data transaksi, resep, atau pelanggan Anda.</li>
    </ul>
    <p><b>WhatsApp:</b> struk, konfirmasi reservasi, dan pesanan ke supplier dikirim dengan membuka WhatsApp di perangkat Anda. Pesan terkirim dari akun WhatsApp Anda sendiri dan tunduk pada kebijakan WhatsApp.</p>
    <p>Selain itu, data hanya kami serahkan bila diwajibkan hukum.</p>
</section>

<section id="cookie">
    <h2>6. Cookie</h2>
    <ul>
        <li><b>Sesi dan keamanan:</b> menjaga Anda tetap masuk dan melindungi formulir dari penyalahgunaan. Wajib agar aplikasi berjalan.</li>
        <li><b>Ingat saya:</b> bila dicentang saat masuk, Anda tetap masuk hingga 30 hari di perangkat tersebut.</li>
        <li><b>Iklan:</b> hanya di Paket Gratis bila Google AdSense aktif.</li>
    </ul>
    <p>Kami tidak memakai cookie pelacak untuk analitik.</p>
</section>

<section id="keamanan">
    <h2>7. Keamanan</h2>
    <ul>
        <li>Kata sandi disimpan sebagai hash satu arah.</li>
        <li>Percobaan masuk dibatasi untuk mencegah tebak-tebakan kata sandi.</li>
        <li>Akun kasir hanya aktif di satu perangkat, dan sesi berakhir sendiri setelah lama tidak dipakai.</li>
        <li>Akses berdasarkan peran: pemilik, admin, dan kasir hanya melihat yang mereka perlukan.</li>
        <li>Data setiap usaha dipisahkan di sistem.</li>
        <li>Perubahan yang dilakukan tim kami lewat panel internal tercatat beserta waktu dan alamat IP.</li>
    </ul>
    <p>Tidak ada sistem yang sepenuhnya kebal. Bila terjadi kegagalan pelindungan data yang menyangkut data Anda, kami memberi tahu Anda paling lambat 3 × 24 jam sejak mengetahuinya, sesuai UU PDP, beserta langkah yang kami ambil.</p>
</section>

<section id="penyimpanan">
    <h2>8. Lama penyimpanan & penghapusan</h2>
    <ul>
        <li>Data disimpan selama akun Anda aktif, termasuk saat usaha turun ke Paket Gratis.</li>
        <li>Saat Anda meminta penghapusan, data akun dan data usaha, termasuk resep dan takaran, dihapus paling lambat 30 hari setelah permintaan dikonfirmasi.</li>
        <li>Catatan pembayaran langganan dapat disimpan lebih lama bila diwajibkan aturan perpajakan.</li>
    </ul>
</section>

<section id="hak">
    <h2>9. Hak Anda</h2>
    <p>Sesuai UU PDP, Anda berhak:</p>
    <ul>
        <li>mendapat informasi tentang data yang kami proses beserta salinannya;</li>
        <li>memperbaiki data yang salah (sebagian besar dapat langsung diubah di aplikasi);</li>
        <li>meminta penghapusan data;</li>
        <li>menarik persetujuan dan mengajukan keberatan atas pemrosesan.</li>
    </ul>
    <p>Kirim permintaan @include('partials.contact-link'). Kami tanggapi paling lambat 3 × 24 jam hari kerja.</p>
    <p>Pelanggan atau pembeli Anda yang ingin memakai haknya sebaiknya menghubungi usaha Anda; kami akan membantu Anda memenuhinya.</p>
</section>

<section id="perubahan">
    <h2>10. Perubahan kebijakan</h2>
    <p>Kebijakan ini dapat diperbarui. Perubahan penting diberitahukan melalui aplikasi atau email paling lambat 7 hari sebelum berlaku. Versi terbaru selalu ada di halaman ini.</p>
</section>

<section id="kontak">
    <h2>11. Kontak</h2>
    <p>Pertanyaan atau permintaan terkait data pribadi dapat dikirim @include('partials.contact-link').</p>
</section>

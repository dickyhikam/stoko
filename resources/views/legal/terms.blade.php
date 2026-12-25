<section id="layanan">
    <h2>1. Tentang layanan ini</h2>
    <p>Tosellba adalah aplikasi kasir berbasis web untuk toko kelontong serta warung makan & minuman{{ ($company = \App\Support\Site::get('contact')['company']) ? ', diselenggarakan oleh '.$company : '' }}. Syarat ini mengatur hubungan antara Tosellba ("kami") dan pemilik usaha yang mendaftar ("Anda"). Dengan membuat akun atau memakai Tosellba, Anda menyetujui Syarat ini dan <a href="{{ route('legal.privacy') }}">Kebijakan Privasi</a>.</p>
    <h3>Istilah yang dipakai</h3>
    <ul>
        <li><b>Usaha / outlet:</b> toko atau warung yang Anda daftarkan. Satu akun pemilik dapat mengelola beberapa outlet.</li>
        <li><b>Pengguna:</b> Anda dan orang yang Anda tambahkan sebagai admin atau kasir.</li>
        <li><b>Data Usaha:</b> semua yang Anda dan pengguna masukkan ke Tosellba, misalnya barang, menu, harga, stok, transaksi, pelanggan, supplier, dan laporan.</li>
        <li><b>Informasi Rahasia Usaha:</b> bagian Data Usaha yang bernilai sebagai rahasia dagang, yaitu resep, takaran, komposisi bahan, cara racik, HPP, harga beli, daftar supplier, dan angka penjualan Anda.</li>
    </ul>
</section>

<section id="akun">
    <h2>2. Akun & keamanan</h2>
    <ul>
        <li>Data pendaftaran harus benar, dan Anda berwenang mewakili usaha yang didaftarkan.</li>
        <li>Anda bertanggung jawab menjaga kata sandi akun Anda serta akun admin dan kasir yang Anda buat, termasuk semua aktivitas di akun tersebut.</li>
        <li>Untuk keamanan, akun kasir hanya dapat aktif di satu perangkat. Masuk dari perangkat baru otomatis mengeluarkan perangkat lama. Sesi juga berakhir sendiri setelah lama tidak dipakai.</li>
        <li>Bila Anda curiga akun dipakai orang lain, segera ganti kata sandi dan hubungi kami.</li>
    </ul>
</section>

<section id="akses">
    <h2>3. Peran & hak akses</h2>
    <p>Anda menentukan siapa melihat apa di usaha Anda:</p>
    <ul>
        <li><b>Pemilik:</b> akses penuh, termasuk paket, pembayaran, dan pengaturan usaha.</li>
        <li><b>Admin:</b> mengelola operasional, termasuk barang/menu, pelanggan, bahan, dan resep.</li>
        <li><b>Kasir:</b> melayani transaksi dan shift. Kasir tidak dapat membuka halaman barang/menu, pelanggan, bahan, dan resep, sehingga takaran dan HPP tidak terlihat oleh kasir.</li>
    </ul>
    <p>Berikan peran admin hanya kepada orang yang Anda percaya memegang resep usaha Anda.</p>
</section>

<section id="kerahasiaan">
    <h2>4. Kepemilikan & kerahasiaan resep</h2>
    <div class="callout">
        <x-icon name="lock" class="w-5 h-5" />
        <span>Resep, takaran, dan racikan Anda adalah rahasia dagang Anda. Kami menyimpannya agar aplikasi bisa menghitung stok dan HPP untuk Anda, bukan untuk kami pakai.</span>
    </div>
    <h3>Tetap milik Anda</h3>
    <ul>
        <li>Seluruh Data Usaha, termasuk resep, takaran, nama menu, foto, logo, dan desain struk, tetap milik Anda. Tosellba tidak mengklaim hak kekayaan intelektual apa pun atasnya.</li>
        <li>Anda memberi kami izin terbatas untuk menyimpan, memproses, dan menampilkan Data Usaha kepada pengguna di usaha Anda, semata-mata untuk menjalankan layanan. Izin ini berakhir saat data dihapus.</li>
    </ul>
    <h3>Janji kami atas Informasi Rahasia Usaha</h3>
    <ul>
        <li>Tidak dibagikan ke usaha lain dan tidak dapat dilihat pengguna usaha lain. Data setiap usaha dipisahkan di sistem.</li>
        <li>Tidak dijual, disewakan, atau diberikan kepada pihak mana pun untuk kepentingan mereka.</li>
        <li>Tidak dipublikasikan, tidak dijadikan contoh, dan tidak dipakai untuk membuat atau menjual menu maupun produk.</li>
        <li>Tidak dipakai untuk melatih kecerdasan buatan (AI) dan tidak dipakai untuk memilih iklan.</li>
        <li>Panel internal tim Tosellba hanya menampilkan ringkasan akun (jumlah barang, jumlah dan total transaksi, daftar pengguna, serta pembayaran langganan). Isi resep, takaran, dan HPP tidak ditampilkan di sana.</li>
        <li>Tim kami hanya membuka Data Usaha Anda bila Anda memintanya untuk bantuan, untuk menangani gangguan keamanan, atau bila diwajibkan hukum, dan hanya sebatas yang diperlukan.</li>
        <li>Bila hukum mewajibkan kami menyerahkan data, kami memberi tahu Anda lebih dulu sejauh hal itu diizinkan.</li>
        <li>Kewajiban kerahasiaan ini tetap berlaku setelah Anda berhenti memakai Tosellba.</li>
    </ul>
    <p>Kami dapat memakai statistik gabungan yang tidak dapat dikaitkan ke usaha mana pun (misalnya jumlah usaha aktif atau rata-rata waktu transaksi) untuk mengembangkan layanan. Statistik ini tidak pernah memuat isi resep, takaran, atau nama menu Anda.</p>
</section>

<section id="paket">
    <h2>5. Paket & pembayaran</h2>
    <ul>
        <li>Usaha baru mendapat masa coba gratis dengan fitur paket berbayar untuk satu outlet, dengan paling banyak {{ config('plans.plans.trial.limits.kasir') }} akun kasir dan {{ config('plans.plans.trial.limits.admin') }} akun admin. Menambah outlet perlu berlangganan. Setelah habis, usaha pertama turun ke Paket Gratis dengan batasan; usaha berikutnya perlu berlangganan.</li>
        <li>Paket berbayar ditagih per 30 hari di muka melalui mitra pembayaran{{ ($partner = app(\App\Services\PaymentService::class)->partnerName()) ? ' ('.$partner.')' : '' }}. Harga yang berlaku adalah harga yang tampil saat Anda membayar. Harga perkenalan berlaku sesuai keterangan di halaman harga.</li>
        <li>Kode voucher dari kami memberi potongan harga atau masa langganan gratis sesuai ketentuan pada voucher tersebut (paket, masa berlaku, dan kuota). Satu voucher hanya dapat dipakai satu kali per akun pemilik untuk semua outletnya, tidak dapat diuangkan, dan tidak dapat digabung dengan voucher lain. Voucher dianggap terpakai saat pembayarannya berhasil.</li>
        <li>Tidak ada perpanjangan otomatis. Pembayaran yang sudah berhasil tidak dapat dikembalikan, kecuali terjadi tagihan ganda karena kesalahan sistem.</li>
        <li>Saat paket berakhir, data Anda tidak dihapus. Fitur berbayar atau akses outlet tambahan terkunci sampai Anda memperpanjang.</li>
    </ul>
</section>

<section id="pelanggan">
    <h2>6. Data pelanggan & pembeli Anda</h2>
    <p>Saat Anda mencatat pelanggan, hutang, dan reservasi, atau menerima pesanan dari meja, usaha Anda adalah pengendali data pribadi pembeli tersebut dan kami memprosesnya atas nama Anda. Anda bertanggung jawab untuk:</p>
    <ul>
        <li>memiliki dasar yang sah untuk mencatat data tersebut, misalnya persetujuan pembeli;</li>
        <li>hanya mencatat data yang diperlukan untuk usaha;</li>
        <li>memakai nomor HP pembeli sesuai keperluannya, misalnya mengirim struk atau konfirmasi reservasi.</li>
    </ul>
</section>

<section id="pembayaran-pembeli">
    <h2>7. Pembayaran dari pembeli</h2>
    <p>QRIS, rekening transfer, dan informasi pembayaran lain yang tampil di kasir atau di halaman pesan dari meja adalah milik usaha Anda. Uang pembeli masuk langsung ke rekening atau QRIS Anda, tidak melalui Tosellba; kami hanya mencatat metode pembayaran yang Anda pilih. Pastikan pembayaran sudah benar-benar diterima sebelum menandai transaksi lunas.</p>
</section>

<section id="larangan">
    <h2>8. Yang tidak boleh dilakukan</h2>
    <ul>
        <li>Memakai Tosellba untuk penipuan, menjual barang terlarang, atau kegiatan lain yang melanggar hukum.</li>
        <li>Mencoba mengakses data usaha lain, membobol keamanan, atau sengaja membebani sistem.</li>
        <li>Menjual ulang, menyalin, atau merekayasa balik aplikasi tanpa izin tertulis dari kami.</li>
        <li>Memasukkan data pribadi orang lain tanpa dasar yang sah.</li>
    </ul>
    <p>Pelanggaran dapat membuat akun ditangguhkan. Bila memungkinkan, kami memberi tahu alasannya lebih dulu.</p>
</section>

<section id="iklan">
    <h2>9. Iklan di Paket Gratis</h2>
    <p>Paket Gratis dapat menampilkan iklan di halaman ringkasan seperti Beranda dan Laporan, tidak di layar kasir, formulir, maupun struk. Iklan dipilih berdasarkan jenis usaha (toko atau warung), bukan berdasarkan isi transaksi, resep, atau data pelanggan Anda. Paket berbayar tidak menampilkan iklan.</p>
</section>

<section id="ketersediaan">
    <h2>10. Ketersediaan & perubahan fitur</h2>
    <p>Kami berusaha menjaga layanan tetap berjalan dan memberi tahu lebih dulu bila ada pemeliharaan terjadwal, tetapi kami tidak menjamin layanan selalu bebas gangguan. Fitur dapat ditambah, diubah, atau dihentikan. Perubahan yang mengurangi fitur paket berbayar yang sedang Anda jalani akan kami beritahukan lebih dulu.</p>
</section>

<section id="tanggung-jawab">
    <h2>11. Batas tanggung jawab</h2>
    <ul>
        <li>Angka seperti stok, HPP, dan perkiraan untung dihitung dari data yang Anda masukkan. Periksa kembali sebelum memakainya untuk keputusan penting atau urusan pajak.</li>
        <li>Kami tidak bertanggung jawab atas kerugian tidak langsung akibat gangguan koneksi, perangkat, printer, atau layanan pihak ketiga seperti WhatsApp, bank, dan penyedia QRIS.</li>
        <li>Sejauh diizinkan hukum, tanggung jawab kami paling banyak sebesar biaya langganan yang Anda bayar dalam 3 bulan terakhir.</li>
    </ul>
</section>

<section id="berhenti">
    <h2>12. Berhenti & penghapusan data</h2>
    <ul>
        <li>Anda bisa berhenti kapan saja, tanpa kontrak dan tanpa denda.</li>
        <li>Sebelum berhenti, Anda dapat meminta salinan Data Usaha dengan menghubungi kami.</li>
        <li>Anda dapat meminta akun dan seluruh Data Usaha, termasuk resep dan takaran, dihapus. Setelah permintaan dikonfirmasi, data dihapus dari sistem kami paling lambat 30 hari, kecuali data yang wajib disimpan menurut hukum seperti catatan pembayaran langganan.</li>
        <li>Kami dapat menghentikan akun yang melanggar Syarat ini.</li>
    </ul>
</section>

<section id="perubahan">
    <h2>13. Perubahan syarat</h2>
    <p>Syarat ini dapat diperbarui. Perubahan penting diberitahukan melalui aplikasi atau email paling lambat 7 hari sebelum berlaku. Bila Anda tidak setuju, Anda dapat berhenti sebelum perubahan berlaku.</p>
</section>

<section id="hukum">
    <h2>14. Hukum & penyelesaian masalah</h2>
    <p>Syarat ini tunduk pada hukum Republik Indonesia. Bila terjadi perselisihan, kita selesaikan lebih dulu secara musyawarah. Bila dalam 30 hari tidak tercapai kesepakatan, perselisihan diselesaikan melalui pengadilan negeri yang berwenang di Indonesia.</p>
</section>

<section id="kontak">
    <h2>15. Kontak</h2>
    <p>Pertanyaan tentang Syarat ini dapat dikirim @include('partials.contact-link').</p>
    @if($operator = \App\Support\Site::operator())<p>Penyelenggara: {{ $operator }}.</p>@endif
</section>

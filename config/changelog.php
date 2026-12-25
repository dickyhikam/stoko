<?php

/*
|--------------------------------------------------------------------------
| Yang baru di Tosellba
|--------------------------------------------------------------------------
| Tampil di Lainnya › Yang baru, dengan penanda sampai dibaca (App\Support\WhatsNew).
| Terbaru di atas. `id` unik dan tidak diubah setelah rilis. Tulis dari sisi pemilik warung:
| apa yang berubah untuk mereka, bukan nama teknisnya. Perubahan yang memindah tombol utama
| kasir wajib ditulis di sini.
*/

return [
    [
        'id'    => '2026-12-24',
        'date'  => '2026-12-24',
        'title' => 'Jam setempat, laporan yang cocok dengan Shift, dan import langsung dari Excel',
        'items' => [
            'Zona waktu usaha bisa dipilih di Pengaturan: WIB, WITA, atau WIT. Jam di struk, jam ramai, dan pergantian hari di laporan mengikuti jam setempat.',
            'Warung: tagihan "bayar nanti" sekarang masuk laporan di hari dibayarnya, sama dengan Shift. Angka bulan lalu bisa sedikit bergeser karena aturan ini.',
            'Import barang bisa langsung dari file Excel (.xlsx), tidak perlu diubah ke CSV dulu. Contoh filenya juga sudah Excel.',
            'Pelanggan dan poin member bisa dipakai di kasir semua paket. Mencatat hutang tetap di Paket Lengkap.',
            'Menghapus supplier tidak lagi menghilangkan namanya dari pembelian lama.',
            'Toko: hutang sekarang hanya dicatat kalau "Bayar nanti (hutang)" dinyalakan. Uang kurang? Ketuk "Catat sisanya sebagai hutang".',
            'Toko: jumlah barang di keranjang bisa diketik langsung, tidak perlu menekan + berkali-kali.',
            'Kasir lupa menutup shift? Pemilik dan admin bisa menutupkannya dari halaman Shift. Riwayat shift juga bisa dibuka rinciannya.',
            'Warung: takaran resep boleh pakai koma (misalnya 1,5 sendok), dan isi gudang bisa dihitung ulang dengan tombol Hitung.',
            'Struk hutang sekarang selalu mencetak nama pelanggan dan sisa hutangnya, dan gambar struk ikut memuat kode QR Anda.',
            'Warung: harga bahan mengikuti tanggal belanja yang terbaru, jadi belanja lama yang baru dicatat tidak mengubah modal menu. Pesanan supplier dihitung di bulan barangnya datang.',
            'Pelanggan dengan nomor HP yang sudah terdaftar tidak bisa ditambah dua kali, jadi hutang dan poinnya tidak terpecah.',
            'Bayar paket saat masa coba masih berjalan? Sisa harinya sekarang ikut dihitung, dan tanggal aktifnya ditulis sebelum Anda membayar.',
            'Warung: pesanan baru dari meja sekarang berbunyi dan muncul di halaman mana pun. Bunyinya bisa dimatikan di Papan Pesanan.',
            'Warung: pesan dari meja bisa ditutup dan dibuka lagi dengan satu tombol di Meja & Tagihan, misalnya saat warung tutup.',
            'Warung: salah tekan "Sudah diantar" atau salah membatalkan reservasi bisa dikembalikan.',
            'Warung: tombol tengah di bawah layar HP sekarang bernama "Kasir", sebelumnya "Jual". Tempat dan fungsinya sama.',
            'Toko: Daftar Barang bisa dicari dengan barcode. Ketik atau scan barcodenya di kotak cari.',
            'Toko: di Stok Opname, kotak jumlah fisik sekarang kosong sampai Anda isi. Barang yang belum dihitung bertanda "Belum" dan stoknya tidak diubah saat diposting. Scan ulang barang yang sudah ada di daftar langsung membawa ke barisnya.',
            'Nama menu disamakan: "Pengaturan toko" atau "Pengaturan warung" (sebelumnya "Profil"), "Metode pembayaran", dan "Tampilan struk & invoice". Tempatnya tidak berubah.',
            'Saat menambah kasir atau admin, jatah yang masih tersisa di paket Anda langsung terlihat.',
            'Bantuan: laporan yang sudah Selesai tidak bisa dibalas lagi. Kalau masalahnya muncul lagi, kirim laporan baru.',
            'Huruf dan peta alamat sekarang disimpan di aplikasi sendiri, jadi tampilan tidak berubah saat internet lambat.',
        ],
    ],
    [
        'id'    => '2026-12-13',
        'date'  => '2026-12-13',
        'title' => 'Analisa usaha, panduan bergambar, dan invoice yang lebih lengkap',
        'items' => [
            'Baru: Analisa usaha, di menu Laporan. Isi biaya bulanan sekali saja, lalu kelihatan laba bersihnya, kapan modal kembali, jam paling ramai, dan saran yang bisa langsung dikerjakan. Untuk pemilik, di Paket Lengkap.',
            'Panduan (menu Lainnya) sekarang bergambar: tiap langkah ada contoh layarnya, dengan lingkaran di tombol yang dimaksud. Akun kasir membukanya dari tombol Akun.',
            'Warung: resep bisa ditulis pakai takaran dapur seperti sendok, centong, gelas, atau cup. Isi satu takaran cukup dicatat sekali, dan menu yang belum punya resep bisa diisi dari contoh.',
            'Warung: cup, kotak makan, sedotan, dan kantong kresek punya tab Kemasan sendiri. Stoknya berkurang saat pesanan dibungkus.',
            'Logo cukup diunggah sekali di Pengaturan, lalu dipakai di struk dan invoice.',
            'Jadwal kirim dan catatan pesanan bisa diisi di layar kasir atau di detail transaksi, lalu ikut tampil di invoice. Tidak wajib diisi.',
            'Status kirim (Disiapkan, Siap dikirim, Dikirim, Terkirim) diubah dari detail transaksi.',
            'Pengaturan struk sekarang bernama Tampilan Struk & Invoice (menu Lainnya), dengan pratinjau untuk struk kertas dan invoice.',
            'Grafik penjualan di Beranda lebih mudah dibaca. Ketuk batangnya untuk melihat angka hari itu.',
            'Import dari Excel menerima judul kolom berbahasa Indonesia dan harga bertitik seperti 3.500.',
        ],
    ],
    [
        'id'    => '2026-12-08',
        'date'  => '2026-12-08',
        'title' => 'Invoice untuk pelanggan dan Panduan',
        'items' => [
            'Invoice rapi di detail transaksi (tombol Invoice): nama pelanggan, rincian barang, status lunas, dan sisa tagihan. Bagikan sebagai gambar atau PDF ke WhatsApp, atau cetak ukuran A5.',
            'Halaman Panduan (Lainnya › Panduan): cara pakai tiap fitur langkah demi langkah, bisa dicari, sesuai jenis usaha dan peran Anda.',
            'Tur singkat di Beranda untuk pengguna baru. Semua tur bisa diputar ulang dari halaman Panduan.',
        ],
    ],
    [
        'id'    => '2026-11-06',
        'date'  => '2026-11-06',
        'title' => 'Angka yang bisa dipercaya, struk gambar, dan Bantuan',
        'items' => [
            'Catatan perubahan (Laporan › Catatan perubahan): lihat siapa yang mengubah harga, stok, atau membatalkan transaksi, dan kapan.',
            'Data penjualan tidak pernah dikunci: unduh Excel riwayat lengkap di paket apa pun, juga saat paket habis.',
            'Struk bisa dibagikan sebagai gambar ke WhatsApp dari detail transaksi.',
            'Tombol Cetak tes di Tampilan Struk untuk mengecek printer Bluetooth, plus tips kalau struk kosong.',
            'Halaman Bantuan: laporkan masalah langsung dari aplikasi dan lihat balasan tim Tosellba.',
            'Bayar paket lebih aman: membuka halaman bayar lagi tidak membuat tagihan baru, dan ada tombol "Saya sudah bayar, cek sekarang".',
            'Tetap masuk di HP ini: kasir tidak perlu login ulang tiap pagi.',
        ],
    ],
];

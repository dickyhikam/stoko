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

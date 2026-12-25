{{-- Huruf Plus Jakarta Sans disimpan di aplikasi sendiri (public/fonts), bukan diambil dari Google Fonts:
     tetap tampil saat internet lambat, dan alamat pengunjung tidak ikut terkirim ke server luar.
     Satu berkas memuat semua ketebalan (200–800). Kalau berkasnya diganti, ganti juga nama berkasnya:
     service worker (public/sw.js) menyimpan /fonts/ tanpa memeriksa ulang.
     Dipasang oleh layout app, cashier, admin, auth, dan oleh halaman yang memakai layout guest (yang tidak memasangnya). --}}
<link rel="preload" href="{{ asset('fonts/plus-jakarta-sans-v12-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
<style>
    @font-face { font-family: 'Plus Jakarta Sans'; font-style: normal; font-weight: 200 800; font-display: swap;
        src: url('{{ asset('fonts/plus-jakarta-sans-v12-latin-ext.woff2') }}') format('woff2');
        unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F, U+A720-A7FF; }
    @font-face { font-family: 'Plus Jakarta Sans'; font-style: normal; font-weight: 200 800; font-display: swap;
        src: url('{{ asset('fonts/plus-jakarta-sans-v12-latin.woff2') }}') format('woff2');
        unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD; }
</style>

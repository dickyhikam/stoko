{{-- Panel kanan untuk halaman lupa & reset kata sandi --}}
<div class="auth-anim auth-anim-2 relative w-24 h-24">
    <span class="absolute inset-0 rounded-[28px] bg-zest/20 rotate-6"></span>
    <span class="relative w-24 h-24 rounded-[28px] bg-zest text-forest-900 flex items-center justify-center shadow-2xl shadow-zest/20">
        <svg class="w-11 h-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">
            <path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.4 7.5 9.5 4.3-1.1 7.5-4.9 7.5-9.5V6z"/><path d="M8.8 12.2 11 14.4l4.4-4.6"/>
        </svg>
    </span>
</div>

<h2 class="auth-anim auth-anim-3 mt-10 text-[40px] xl:text-[50px] font-bold leading-[1.05] tracking-[-0.025em]">
    Tenang,<br><span class="text-zest">data toko tetap aman.</span>
</h2>
<p class="auth-anim auth-anim-4 mt-5 text-white/65 text-[17px] leading-relaxed max-w-md">
    Mengganti kata sandi tidak mengubah data penjualan, stok, atau laporan Anda sedikit pun.
</p>

<ul class="auth-anim auth-anim-5 mt-10 max-w-md space-y-3">
    @foreach([
        ['Tautan reset berlaku 60 menit', 'Lewat dari itu, minta tautan baru saja.'],
        ['Data tiap toko terpisah', 'Hanya akun yang Anda izinkan yang bisa masuk.'],
        ['Backup otomatis harian', 'Riwayat transaksi tersimpan dengan aman.'],
    ] as $item)
        <li class="flex items-start gap-3.5 rounded-2xl bg-white/5 border border-white/10 p-4">
            <span class="mt-0.5 w-6 h-6 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span>
                <span class="block font-semibold text-[15px]">{{ $item[0] }}</span>
                <span class="block text-[13px] text-white/55">{{ $item[1] }}</span>
            </span>
        </li>
    @endforeach
</ul>

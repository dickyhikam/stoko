<x-layouts.base title="Stoko · Aplikasi Toko Madura, Kelontong & Warung">
<div class="min-h-screen flex flex-col overflow-x-hidden bg-bg">

    {{-- ===== STYLES KHUSUS LANDING ===== --}}
    <style>
        /* Gradient mesh halus untuk hero */
        .hero-mesh {
            background:
                radial-gradient(at 18% 12%, rgba(22, 163, 74, 0.10) 0px, transparent 45%),
                radial-gradient(at 85% 18%, rgba(245, 158, 11, 0.08) 0px, transparent 50%),
                radial-gradient(at 75% 92%, rgba(37, 99, 235, 0.06) 0px, transparent 45%);
        }

        /* Pattern titik halus */
        .dot-pattern {
            background-image: radial-gradient(rgba(15, 23, 42, 0.06) 1px, transparent 1px);
            background-size: 22px 22px;
        }

        /* Scroll-reveal: default sembunyi, dibuka via .is-visible (set oleh JS) */
        .reveal {
            opacity: 0;
            transform: translateY(16px);
            transition: opacity .7s cubic-bezier(.22,1,.36,1), transform .7s cubic-bezier(.22,1,.36,1);
            will-change: opacity, transform;
        }
        .reveal.is-visible { opacity: 1; transform: translateY(0); }
        .reveal-1 { transition-delay: .05s; }
        .reveal-2 { transition-delay: .12s; }
        .reveal-3 { transition-delay: .20s; }
        .reveal-4 { transition-delay: .28s; }
        .reveal-5 { transition-delay: .36s; }
        .reveal-6 { transition-delay: .44s; }

        /* Card hover lift */
        .lift {
            transition: transform .25s cubic-bezier(.22,1,.36,1), box-shadow .25s ease, border-color .25s ease;
        }
        .lift:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 40px rgba(15,23,42,.08);
        }

        /* Floating notif di hero — animasi melayang halus */
        @keyframes floaty {
            0%   { transform: translateY(0); }
            50%  { transform: translateY(-6px); }
            100% { transform: translateY(0); }
        }
        .floaty-a { animation: floaty 4.5s ease-in-out infinite; }
        .floaty-b { animation: floaty 5.5s ease-in-out infinite .8s; }

        /* Blob bergerak sangat pelan di latar hero */
        @keyframes drift {
            0%   { transform: translate(0, 0) scale(1); }
            50%  { transform: translate(20px, -10px) scale(1.06); }
            100% { transform: translate(0, 0) scale(1); }
        }
        .blob-a { animation: drift 14s ease-in-out infinite; }
        .blob-b { animation: drift 18s ease-in-out infinite reverse; }

        /* Cycle data di phone mockup — auto-rotate state */
        .cycle > * { opacity: 0; transition: opacity .5s ease; position: absolute; inset: 0; }
        .cycle > .is-active { opacity: 1; position: relative; }

        /* Gradient teks untuk satu kata penting */
        .accent {
            background: linear-gradient(135deg, #16a34a 0%, #22c55e 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
        }

        /* Pill marquee untuk trust bar */
        @keyframes ticker {
            from { transform: translateX(0); }
            to   { transform: translateX(-50%); }
        }
        .ticker-track {
            animation: ticker 32s linear infinite;
        }

        /* Pulse dot for "live" indicator */
        @keyframes pulse-ring {
            0%   { box-shadow: 0 0 0 0 rgba(22, 163, 74, .55); }
            70%  { box-shadow: 0 0 0 8px rgba(22, 163, 74, 0); }
            100% { box-shadow: 0 0 0 0 rgba(22, 163, 74, 0); }
        }
        .live-dot { animation: pulse-ring 2s infinite; }

        /* Bottom-nav demo di phone mockup */
        .mini-nav-active { color: #16a34a; }

        /* Respect reduced motion */
        @media (prefers-reduced-motion: reduce) {
            .reveal { opacity: 1; transform: none; transition: none; }
            .floaty-a, .floaty-b, .blob-a, .blob-b, .ticker-track, .live-dot { animation: none; }
        }
    </style>

    {{-- ===== HEADER ===== --}}
    <header class="sticky top-0 z-40 bg-bg/85 backdrop-blur-md border-b border-line">
        <div class="max-w-6xl mx-auto px-5 h-14 flex items-center justify-between">
            <a href="/" class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-md bg-primary text-white flex items-center justify-center font-bold shadow-sm">S</div>
                <span class="font-semibold tracking-tight">Stoko</span>
            </a>
            <nav class="hidden md:flex items-center gap-7 text-sm">
                <a href="#cara-kerja" class="text-muted hover:text-ink transition">Cara Kerja</a>
                <a href="#fitur" class="text-muted hover:text-ink transition">Fitur</a>
                <a href="#harga" class="text-muted hover:text-ink transition">Harga</a>
                <a href="#tanya" class="text-muted hover:text-ink transition">Tanya Jawab</a>
            </nav>
            <div class="flex items-center gap-2">
                @auth
                    <a href="{{ route('dashboard') }}" class="tap h-9 px-4 rounded-md bg-primary hover:bg-primary-hover text-white text-sm font-medium flex items-center transition">Buka Toko</a>
                @else
                    <a href="{{ route('login') }}" class="tap h-9 px-3 rounded-md text-sm font-medium flex items-center hover:bg-surface-soft transition">Masuk</a>
                    <a href="{{ route('register') }}" class="tap h-9 px-4 rounded-md bg-primary hover:bg-primary-hover text-white text-sm font-medium flex items-center transition">Daftar Gratis</a>
                @endauth
            </div>
        </div>
    </header>

    <main class="flex-1">

        {{-- ===== HERO ===== --}}
        <section class="relative overflow-hidden">
            <div class="absolute inset-0 hero-mesh"></div>
            <div class="absolute inset-0 dot-pattern opacity-50"></div>
            {{-- Blobs --}}
            <div class="absolute -top-20 -left-20 w-72 h-72 rounded-full bg-primary/10 blur-3xl blob-a"></div>
            <div class="absolute top-40 -right-20 w-80 h-80 rounded-full bg-warning/10 blur-3xl blob-b"></div>

            <div class="relative max-w-6xl mx-auto px-5 pt-12 pb-20 md:pt-20 md:pb-28">
                <div class="md:grid md:grid-cols-2 md:gap-12 md:items-center">

                    {{-- Kolom kiri --}}
                    <div>
                        <div class="reveal inline-flex items-center gap-2 text-[12px] font-medium text-primary bg-primary/10 px-3 py-1.5 rounded-full">
                            <span class="relative flex h-2 w-2">
                                <span class="absolute inline-flex h-full w-full rounded-full bg-primary opacity-75 live-dot"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                            </span>
                            Untuk toko Madura, kelontong & warung
                        </div>

                        <h1 class="reveal reveal-1 mt-5 text-[34px] sm:text-[40px] md:text-[52px] leading-[1.05] font-semibold tracking-tight">
                            Tutup buku tulis. <br>
                            Buka <span class="accent">Stoko</span> di HP.
                        </h1>

                        <p class="reveal reveal-2 mt-5 text-[17px] text-muted max-w-xl leading-relaxed">
                            Aplikasi kasir & stok yang ngerti toko kecil. Catat jualan, pantau stok, hitung untung — semua dari satu HP, tanpa bingung.
                        </p>

                        <div class="reveal reveal-3 mt-7 flex flex-col sm:flex-row gap-3">
                            <a href="{{ route('register') }}"
                               class="group tap h-12 px-7 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold flex items-center justify-center gap-2 shadow-lg shadow-primary/25 transition">
                                Coba Gratis 14 Hari
                                <svg class="w-4 h-4 transition-transform group-hover:translate-x-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                                    <path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </a>
                            <a href="#cara-kerja" class="tap h-12 px-7 rounded-md bg-surface border border-line hover:border-ink/20 font-medium flex items-center justify-center gap-2 transition">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <circle cx="12" cy="12" r="10"/>
                                    <path d="M10 8l6 4-6 4z" fill="currentColor"/>
                                </svg>
                                Lihat Caranya
                            </a>
                        </div>

                        <div class="reveal reveal-4 mt-5 flex flex-wrap items-center gap-x-5 gap-y-2 text-xs text-muted">
                            <span class="flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Tanpa kartu kredit
                            </span>
                            <span class="flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Setup &lt; 1 menit
                            </span>
                            <span class="flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Bahasa Indonesia
                            </span>
                        </div>
                    </div>

                    {{-- Kolom kanan: Phone mockup yang hidup --}}
                    <div class="reveal reveal-2 relative mt-12 md:mt-0">
                        <div x-data="phoneCycle()" x-init="start()" class="relative mx-auto max-w-[280px]">

                            {{-- Floating notif kiri atas --}}
                            <div class="floaty-a hidden sm:flex absolute -left-8 top-12 z-10 items-center gap-2 bg-surface rounded-xl shadow-soft px-3 py-2 border border-line">
                                <div class="w-8 h-8 rounded-full bg-primary/10 text-primary flex items-center justify-center">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </div>
                                <div class="text-left">
                                    <div class="text-[11px] text-muted">Transaksi baru</div>
                                    <div class="text-[12px] font-semibold">+Rp 18.500</div>
                                </div>
                            </div>

                            {{-- Floating notif kanan bawah --}}
                            <div class="floaty-b hidden sm:flex absolute -right-10 bottom-16 z-10 items-center gap-2 bg-surface rounded-xl shadow-soft px-3 py-2 border border-line">
                                <div class="w-8 h-8 rounded-full bg-warning/10 text-warning flex items-center justify-center">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4M12 17h.01" stroke-linecap="round"/><circle cx="12" cy="12" r="10"/></svg>
                                </div>
                                <div class="text-left">
                                    <div class="text-[11px] text-muted">Stok menipis</div>
                                    <div class="text-[12px] font-semibold">Indomie tinggal 3</div>
                                </div>
                            </div>

                            {{-- Phone frame --}}
                            <div class="relative mx-auto rounded-[40px] bg-ink p-3 shadow-2xl shadow-ink/20">
                                {{-- Notch --}}
                                <div class="absolute top-3 left-1/2 -translate-x-1/2 w-24 h-5 bg-ink rounded-b-2xl z-10"></div>

                                <div class="rounded-[30px] bg-bg overflow-hidden h-[540px] flex flex-col">
                                    {{-- Statusbar --}}
                                    <div class="h-8"></div>

                                    {{-- App header --}}
                                    <div class="px-4 pb-3 flex items-center justify-between border-b border-line">
                                        <div class="flex items-center gap-2">
                                            <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center text-xs font-bold">B</div>
                                            <div>
                                                <div class="text-[12px] font-semibold leading-tight">Toko Berkah</div>
                                                <div class="text-[10px] text-muted">Owner</div>
                                            </div>
                                        </div>
                                        <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-primary/10 text-primary font-medium">Trial: 12h</span>
                                    </div>

                                    {{-- Cycling content --}}
                                    <div class="flex-1 p-4 relative">
                                        <div class="cycle relative h-full">

                                            {{-- State 1: Beranda --}}
                                            <div :class="state === 0 && 'is-active'">
                                                <div class="rounded-lg bg-primary text-white p-4">
                                                    <div class="text-[10px] opacity-80">Penjualan Hari Ini</div>
                                                    <div class="text-[22px] font-semibold mt-0.5" x-text="formatRp(salesToday)"></div>
                                                    <div class="text-[10px] opacity-80 mt-2"><span x-text="txCount"></span> transaksi</div>
                                                </div>
                                                <div class="grid grid-cols-2 gap-2 mt-3">
                                                    <div class="rounded-lg bg-warning/10 p-3">
                                                        <div class="text-[10px] text-warning font-medium">Stok Menipis</div>
                                                        <div class="text-lg font-semibold mt-1">4</div>
                                                    </div>
                                                    <div class="rounded-lg bg-danger/10 p-3">
                                                        <div class="text-[10px] text-danger font-medium">Hampir Expired</div>
                                                        <div class="text-lg font-semibold mt-1">2</div>
                                                    </div>
                                                </div>
                                                <div class="mt-3 rounded-lg bg-surface border border-line p-3">
                                                    <div class="text-[10px] text-muted font-medium">Barang Laris</div>
                                                    <div class="mt-2 space-y-1.5 text-[12px]">
                                                        <div class="flex justify-between"><span>Indomie Goreng</span><span class="text-muted">42</span></div>
                                                        <div class="flex justify-between"><span>Teh Pucuk 350ml</span><span class="text-muted">31</span></div>
                                                        <div class="flex justify-between"><span>Aqua 600ml</span><span class="text-muted">28</span></div>
                                                    </div>
                                                </div>
                                            </div>

                                            {{-- State 2: POS --}}
                                            <div :class="state === 1 && 'is-active'">
                                                <div class="rounded-md border border-line bg-surface px-3 h-10 flex items-center text-[11px] text-muted">
                                                    <svg class="w-4 h-4 mr-2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                                                    Cari atau scan barcode…
                                                </div>
                                                <div class="text-[10px] text-muted font-medium mt-3 mb-2">Keranjang (3)</div>
                                                <div class="space-y-1.5">
                                                    <div class="rounded-md bg-surface border border-line p-2 flex justify-between items-center">
                                                        <div>
                                                            <div class="text-[12px] font-medium">Indomie Goreng</div>
                                                            <div class="text-[10px] text-muted">Rp 3.500 × 2</div>
                                                        </div>
                                                        <div class="text-[12px] font-semibold">Rp 7.000</div>
                                                    </div>
                                                    <div class="rounded-md bg-surface border border-line p-2 flex justify-between items-center">
                                                        <div>
                                                            <div class="text-[12px] font-medium">Aqua 600ml</div>
                                                            <div class="text-[10px] text-muted">Rp 4.000 × 1</div>
                                                        </div>
                                                        <div class="text-[12px] font-semibold">Rp 4.000</div>
                                                    </div>
                                                    <div class="rounded-md bg-surface border border-line p-2 flex justify-between items-center">
                                                        <div>
                                                            <div class="text-[12px] font-medium">Teh Pucuk</div>
                                                            <div class="text-[10px] text-muted">Rp 5.000 × 1</div>
                                                        </div>
                                                        <div class="text-[12px] font-semibold">Rp 5.000</div>
                                                    </div>
                                                </div>
                                                <div class="mt-3 rounded-md bg-primary text-white p-3 flex justify-between items-center">
                                                    <span class="text-[11px] opacity-80">Total</span>
                                                    <span class="text-[16px] font-semibold">Rp 16.000</span>
                                                </div>
                                                <div class="mt-2 h-9 rounded-md bg-primary text-white text-[12px] font-semibold flex items-center justify-center">Simpan Transaksi</div>
                                            </div>

                                            {{-- State 3: Laporan --}}
                                            <div :class="state === 2 && 'is-active'">
                                                <div class="rounded-lg bg-primary text-white p-4">
                                                    <div class="text-[10px] opacity-80">Total Penjualan · Minggu Ini</div>
                                                    <div class="text-[22px] font-semibold mt-0.5">Rp 8.420.000</div>
                                                    <div class="text-[10px] opacity-80 mt-2">156 transaksi · Untung Rp 1.890.000</div>
                                                </div>
                                                <div class="mt-3 rounded-lg bg-surface border border-line p-3">
                                                    <div class="text-[10px] text-muted font-medium mb-2">Penjualan per Hari</div>
                                                    <div class="flex items-end gap-1.5 h-16" x-init="$el.querySelectorAll('[data-h]').forEach(el => el.style.height = el.dataset.h + '%')">
                                                        @php $heights = [40, 60, 35, 75, 90, 70, 100]; @endphp
                                                        @foreach($heights as $h)
                                                            <div class="flex-1 bg-primary/80 rounded-t" data-h="{{ $h }}"></div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                                <div class="mt-3 space-y-1.5">
                                                    <div class="rounded-md bg-surface border border-line p-2 flex justify-between items-center">
                                                        <div class="text-[12px] font-medium">INV-0042</div>
                                                        <div class="text-[12px] font-semibold text-primary">Rp 22.500</div>
                                                    </div>
                                                    <div class="rounded-md bg-surface border border-line p-2 flex justify-between items-center">
                                                        <div class="text-[12px] font-medium">INV-0041</div>
                                                        <div class="text-[12px] font-semibold text-primary">Rp 15.000</div>
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>

                                    {{-- Bottom nav demo --}}
                                    <div class="border-t border-line bg-surface px-2 py-1.5">
                                        <div class="grid grid-cols-5 text-center text-[9px]">
                                            <div :class="state === 0 ? 'mini-nav-active' : 'text-muted'">
                                                <div class="w-5 h-5 mx-auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 11.5 12 4l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/></svg></div>
                                                <div class="mt-0.5">Beranda</div>
                                            </div>
                                            <div class="text-muted">
                                                <div class="w-5 h-5 mx-auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9"/></svg></div>
                                                <div class="mt-0.5">Barang</div>
                                            </div>
                                            <div :class="state === 1 ? 'mini-nav-active' : 'text-muted'">
                                                <div class="-mt-3">
                                                    <div class="w-8 h-8 mx-auto rounded-full bg-primary text-white flex items-center justify-center">
                                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                    </div>
                                                </div>
                                                <div class="mt-0.5">Jual</div>
                                            </div>
                                            <div :class="state === 2 ? 'mini-nav-active' : 'text-muted'">
                                                <div class="w-5 h-5 mx-auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M4 19h16 M7 16V9 M12 16V5 M17 16v-4"/></svg></div>
                                                <div class="mt-0.5">Laporan</div>
                                            </div>
                                            <div class="text-muted">
                                                <div class="w-5 h-5 mx-auto"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg></div>
                                                <div class="mt-0.5">Lainnya</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {{-- Indicator dot pagination --}}
                            <div class="flex justify-center gap-1.5 mt-5">
                                <template x-for="i in 3">
                                    <button @click="state = i - 1; restart()"
                                            :class="state === i - 1 ? 'bg-primary w-6' : 'bg-line w-1.5'"
                                            class="h-1.5 rounded-full transition-all duration-300"></button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== TICKER STAT BAR ===== --}}
        <section class="relative border-y border-line bg-surface overflow-hidden">
            <div class="ticker-track flex gap-12 whitespace-nowrap py-4 text-sm text-muted">
                @php
                    $stats = [
                        ['icon' => '🏪', 'text' => '500+ toko aktif setiap hari'],
                        ['icon' => '⚡', 'text' => 'Transaksi rata-rata 3 detik'],
                        ['icon' => '📱', 'text' => '100% mobile-first untuk HP Android'],
                        ['icon' => '🇮🇩', 'text' => 'Dibuat untuk pasar Indonesia'],
                        ['icon' => '💚', 'text' => 'Cocok untuk owner gaptek sekalipun'],
                    ];
                @endphp
                @for($i = 0; $i < 2; $i++)
                    @foreach($stats as $s)
                        <div class="flex items-center gap-2 shrink-0">
                            <span>{{ $s['icon'] }}</span>
                            <span>{{ $s['text'] }}</span>
                            <span class="w-1 h-1 rounded-full bg-line"></span>
                        </div>
                    @endforeach
                @endfor
            </div>
        </section>

        {{-- ===== PAIN POINTS ===== --}}
        <section class="px-5 py-20">
            <div class="max-w-5xl mx-auto">
                <div class="reveal text-center max-w-2xl mx-auto">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Masalah yang biasa</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">
                        Buku catatan toko bocor di mana-mana?
                    </h2>
                    <p class="mt-4 text-muted">Catatan tercecer, stok hilang nggak ketahuan, kasir baru bingung di hari pertama. Stoko menyelesaikan ini.</p>
                </div>

                <div class="mt-12 grid md:grid-cols-3 gap-4">
                    @foreach([
                        ['🤯', 'Catat di buku, kelewat satu', 'Habis ramai, lupa nulis. Sore harinya stok ngambang—nggak tahu sisa berapa.'],
                        ['📊', 'Untung gak ketahuan jelas', 'Modal masuk, uang keluar. Akhirnya cuma "kira-kira".'],
                        ['😵', 'Kasir baru butuh seminggu belajar', 'Anaknya bantu sebentar pun bingung. Akhirnya yang jaga harus owner sendiri.'],
                    ] as $i => $p)
                        <div class="reveal reveal-{{ $i + 1 }} lift rounded-2xl bg-surface border border-line p-6">
                            <div class="text-3xl mb-3">{{ $p[0] }}</div>
                            <div class="font-semibold text-lg">{{ $p[1] }}</div>
                            <div class="text-muted text-sm mt-2 leading-relaxed">{{ $p[2] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== CARA KERJA ===== --}}
        <section id="cara-kerja" class="relative px-5 py-20 bg-gradient-to-b from-bg to-surface-soft">
            <div class="max-w-5xl mx-auto">
                <div class="reveal text-center max-w-2xl mx-auto">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Cara Kerja</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">3 langkah, langsung jualan</h2>
                    <p class="mt-4 text-muted">Dari daftar sampai transaksi pertama—rata-rata kurang dari 5 menit.</p>
                </div>

                <div class="mt-14 relative">
                    {{-- Connector line desktop --}}
                    <div class="hidden md:block absolute top-8 left-[16%] right-[16%] h-0.5 bg-gradient-to-r from-primary/30 via-primary/30 to-primary/30"></div>

                    <div class="grid md:grid-cols-3 gap-8">
                        @foreach([
                            ['1', 'Daftar gratis', 'Cuma butuh email & nomor HP. Tidak ada kartu kredit, tidak ada form panjang.'],
                            ['2', 'Tambah barang', 'Manual satu-satu, atau import sekaligus dari Excel/CSV. Bisa scan barcode.'],
                            ['3', 'Mulai jualan', 'Buka menu Jual, cari/scan barang, simpan. Stok otomatis update.'],
                        ] as $i => $step)
                            <div class="reveal reveal-{{ $i + 1 }} relative text-center">
                                <div class="relative inline-flex items-center justify-center w-16 h-16 rounded-full bg-primary text-white text-2xl font-bold shadow-lg shadow-primary/30">
                                    {{ $step[0] }}
                                    <div class="absolute inset-0 rounded-full bg-primary opacity-30 animate-ping" style="animation-duration: 3s;"></div>
                                </div>
                                <div class="mt-5 font-semibold text-lg">{{ $step[1] }}</div>
                                <div class="text-muted text-sm mt-2 leading-relaxed max-w-xs mx-auto">{{ $step[2] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== FITUR GRID ===== --}}
        <section id="fitur" class="px-5 py-20">
            <div class="max-w-6xl mx-auto">
                <div class="reveal text-center max-w-2xl mx-auto">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Fitur</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">Semua yang toko Anda butuhkan</h2>
                    <p class="mt-4 text-muted">Tidak kelebihan, tidak kurang. Diukur dari kebutuhan toko kecil yang sebenarnya.</p>
                </div>

                <div class="mt-12 grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
                    @php
                        $features = [
                            ['svg' => '<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>', 'color' => 'primary', 'title' => 'Transaksi 3 detik', 'desc' => 'Cari atau scan barcode, masuk keranjang, simpan. Selesai.'],
                            ['svg' => '<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round" stroke-linecap="round"/>', 'color' => 'info', 'title' => 'Stok otomatis', 'desc' => 'Stok turun sendiri setiap kali ada penjualan. Tidak perlu manual.'],
                            ['svg' => '<path d="M12 9v4M12 17h.01" stroke-linecap="round"/><circle cx="12" cy="12" r="10"/>', 'color' => 'warning', 'title' => 'Peringatan menipis', 'desc' => 'Aplikasi notif duluan saat barang hampir habis atau mau expired.'],
                            ['svg' => '<path d="M4 19h16 M7 16V9 M12 16V5 M17 16v-4" stroke-linecap="round"/>', 'color' => 'primary', 'title' => 'Laporan harian', 'desc' => 'Penjualan, transaksi, estimasi untung—dalam satu glance.'],
                            ['svg' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3 2.7-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2.6"/><path d="M15 20c0-2 2-3.5 4-3.5s2 1 2 3"/>', 'color' => 'info', 'title' => 'Kasir & admin', 'desc' => 'Tambah orang bantu jaga toko. Tiap role dapat akses yang pas.'],
                            ['svg' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h7v7h-7z"/>', 'color' => 'warning', 'title' => 'Barcode scanner', 'desc' => 'Scan barang langsung masuk keranjang. Tidak perlu ketik nama.'],
                            ['svg' => '<path d="M12 2l2.5 5L20 8l-4 4 1 6-5-3-5 3 1-6-4-4 5.5-1z" stroke-linejoin="round"/>', 'color' => 'primary', 'title' => 'Hutang pelanggan', 'desc' => 'Catat siapa yang bon, kapan, berapa. Cicilan dialokasi otomatis.'],
                            ['svg' => '<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M2 10h20"/>', 'color' => 'info', 'title' => 'QRIS & multi-bayar', 'desc' => 'Tunai, QRIS, transfer—semua bisa dicatat dalam satu transaksi.'],
                            ['svg' => '<path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/>', 'color' => 'warning', 'title' => 'Multi outlet', 'desc' => 'Punya lebih dari 1 toko? Kelola semua dari satu akun (paket Premium).'],
                        ];
                    @endphp
                    @foreach($features as $i => $f)
                        <div class="reveal reveal-{{ ($i % 6) + 1 }} lift group rounded-xl bg-surface border border-line p-5">
                            <div class="w-11 h-11 rounded-lg bg-{{ $f['color'] }}/10 text-{{ $f['color'] }} flex items-center justify-center mb-4 group-hover:scale-110 transition-transform duration-300">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5">
                                    {!! $f['svg'] !!}
                                </svg>
                            </div>
                            <div class="font-semibold text-[15px]">{{ $f['title'] }}</div>
                            <div class="text-muted text-[13px] mt-1.5 leading-relaxed">{{ $f['desc'] }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== TESTIMONI ===== --}}
        <section class="px-5 py-20 bg-surface border-y border-line">
            <div class="max-w-6xl mx-auto">
                <div class="reveal text-center max-w-2xl mx-auto">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Kata Pengguna</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">
                        Sudah dipakai banyak toko
                    </h2>
                </div>

                <div class="mt-12 grid md:grid-cols-3 gap-4">
                    @foreach([
                        ['M', 'Pak Madun', 'Toko Madura, Surabaya', 'Awalnya saya catat di buku. Sering bingung sore hari stok kopi sisa berapa. Sekarang tinggal buka HP. Anak saya yang jaga sore pun langsung paham.', '4 bulan pakai'],
                        ['S', 'Bu Susi', 'Warung Sembako, Bekasi', 'Yang paling enak fitur stok menipis. Saya jadi tidak pernah kehabisan minyak goreng atau gula lagi. Pelanggan jadi nggak kabur ke warung sebelah.', '8 bulan pakai'],
                        ['A', 'Mas Adi', 'Toko Kelontong, Yogya', 'Setup 3 menit doang. Saya import dari Excel yang sudah ada, langsung jalan. Kasir saya (umur 18) kerja di hari pertama tanpa diajari.', '6 bulan pakai'],
                    ] as $i => $t)
                        <div class="reveal reveal-{{ $i + 1 }} lift rounded-2xl bg-bg border border-line p-6 flex flex-col">
                            <div class="flex text-warning mb-3">
                                @for($s = 0; $s < 5; $s++)
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="m12 2 2.7 5.6 6.2.9-4.5 4.3 1.1 6.1L12 17l-5.5 2.9 1.1-6.1L3.1 9.5l6.2-.9z"/></svg>
                                @endfor
                            </div>
                            <blockquote class="text-[15px] leading-relaxed flex-1">"{{ $t[3] }}"</blockquote>
                            <div class="mt-5 flex items-center gap-3 pt-4 border-t border-line">
                                <div class="w-10 h-10 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold">{{ $t[0] }}</div>
                                <div>
                                    <div class="font-semibold text-sm">{{ $t[1] }}</div>
                                    <div class="text-xs text-muted">{{ $t[2] }} · {{ $t[4] }}</div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== HARGA ===== --}}
        <section id="harga" class="px-5 py-20">
            <div class="max-w-5xl mx-auto">
                <div class="reveal text-center max-w-2xl mx-auto">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Harga</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">Murah, jelas, ramah toko kecil</h2>
                    <p class="mt-4 text-muted">Mulai gratis 14 hari. Bisa upgrade atau downgrade kapan saja.</p>
                </div>

                <div class="mt-12 grid sm:grid-cols-3 gap-4">
                    @php
                        $plans = [
                            ['Basic', 'Rp 25.000', '/bulan', false, [
                                '500 barang',
                                '2 kasir',
                                'Cetak struk thermal',
                                'Laporan dasar',
                                'Import Excel',
                            ]],
                            ['Pro', 'Rp 49.000', '/bulan', true, [
                                '2.000 barang',
                                '5 kasir + 3 admin',
                                'Diskon transaksi',
                                'Hutang pelanggan',
                                'Pembelian & opname',
                                'Laporan lengkap',
                            ]],
                            ['Premium', 'Rp 99.000', '/bulan', false, [
                                'Tanpa batas barang',
                                'Tanpa batas kasir',
                                'Multi outlet',
                                'QRIS otomatis',
                                'Semua fitur Pro',
                            ]],
                        ];
                    @endphp
                    @foreach($plans as $i => $p)
                        <div class="reveal reveal-{{ $i + 1 }} relative lift rounded-2xl p-6 flex flex-col
                                    {{ $p[3] ? 'bg-ink text-white border-2 border-primary shadow-xl shadow-primary/20' : 'bg-surface border-2 border-line' }}">
                            @if($p[3])
                                <div class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-1 rounded-full bg-primary text-white text-[11px] font-semibold tracking-wide">
                                    PALING POPULER
                                </div>
                            @endif

                            <div class="font-semibold text-lg">{{ $p[0] }}</div>
                            <div class="mt-3 flex items-baseline gap-1">
                                <span class="text-3xl font-semibold">{{ $p[1] }}</span>
                                <span class="text-sm {{ $p[3] ? 'text-white/60' : 'text-muted' }}">{{ $p[2] }}</span>
                            </div>

                            <ul class="mt-6 space-y-2.5 flex-1">
                                @foreach($p[4] as $item)
                                    <li class="flex items-start gap-2 text-sm">
                                        <svg class="w-4 h-4 mt-0.5 shrink-0 {{ $p[3] ? 'text-primary' : 'text-primary' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <span>{{ $item }}</span>
                                    </li>
                                @endforeach
                            </ul>

                            <a href="{{ route('register') }}"
                               class="tap mt-6 h-11 rounded-md font-semibold text-sm flex items-center justify-center
                                      {{ $p[3] ? 'bg-primary hover:bg-primary-hover text-white' : 'bg-surface-soft hover:bg-line text-ink' }}">
                                Mulai Gratis
                            </a>
                        </div>
                    @endforeach
                </div>

                <p class="mt-8 text-center text-xs text-muted">
                    Semua paket mulai dari trial 14 hari. Tidak ada penalty kalau batal.
                </p>
            </div>
        </section>

        {{-- ===== FAQ ===== --}}
        <section id="tanya" class="px-5 py-20 bg-surface border-y border-line">
            <div class="max-w-3xl mx-auto">
                <div class="reveal text-center">
                    <span class="text-xs font-medium text-primary tracking-wider uppercase">Tanya Jawab</span>
                    <h2 class="mt-2 text-[28px] md:text-[36px] font-semibold leading-tight">Pertanyaan yang sering masuk</h2>
                </div>

                <div class="mt-10 space-y-3" x-data="{ open: 0 }">
                    @foreach([
                        ['Apa beda Stoko dengan POS yang lain?', 'Stoko dirancang khusus untuk toko Indonesia ukuran kecil. Tidak ada fitur yang tidak Anda butuhkan, bahasanya familiar, dan tombolnya besar—bisa dipakai dari HP murah sekalipun.'],
                        ['Apakah perlu komputer / printer mahal?', 'Tidak. Cukup HP Android. Kalau ingin cetak struk, bisa pakai printer thermal Bluetooth ukuran 58mm yang harganya sekitar Rp 200-500 ribu.'],
                        ['Bagaimana kalau internet mati?', 'Untuk sekarang Stoko butuh internet untuk transaksi. Fitur offline-mode sedang kami kembangkan untuk paket Premium di tahun depan.'],
                        ['Apa data toko saya aman?', 'Aman. Setiap toko punya database terpisah secara logis. Backup otomatis harian. Akun owner di-protect dengan password yang Anda atur sendiri.'],
                        ['Bisa pakai untuk lebih dari 1 toko?', 'Bisa, di paket Premium. Owner bisa kelola beberapa outlet dengan satu login. Data per toko tetap terpisah.'],
                        ['Apakah bisa stop kapan saja?', 'Tentu. Tidak ada kontrak minimum. Berhenti = data tetap kami simpan 60 hari—jadi kalau ganti pikiran, masih bisa lanjut.'],
                    ] as $i => $faq)
                        <div class="reveal reveal-{{ ($i % 3) + 1 }} rounded-xl bg-bg border border-line overflow-hidden">
                            <button @click="open = open === {{ $i }} ? null : {{ $i }}"
                                    class="tap w-full text-left px-5 py-4 flex items-center justify-between gap-4">
                                <span class="font-semibold text-[15px]">{{ $faq[0] }}</span>
                                <svg :class="open === {{ $i }} ? 'rotate-180' : ''" class="w-5 h-5 text-muted transition-transform duration-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                            <div x-show="open === {{ $i }}" x-collapse>
                                <div class="px-5 pb-4 text-sm text-muted leading-relaxed">{{ $faq[1] }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== FINAL CTA ===== --}}
        <section class="px-5 py-24 relative overflow-hidden">
            <div class="absolute inset-0 bg-gradient-to-br from-primary via-primary to-primary-hover"></div>
            <div class="absolute inset-0 dot-pattern opacity-10"></div>
            <div class="absolute -top-20 -right-20 w-80 h-80 rounded-full bg-white/10 blur-3xl blob-a"></div>
            <div class="absolute -bottom-20 -left-20 w-80 h-80 rounded-full bg-white/10 blur-3xl blob-b"></div>

            <div class="relative max-w-3xl mx-auto text-center text-white">
                <h2 class="reveal text-[32px] md:text-[44px] font-semibold leading-tight tracking-tight">
                    Tutup buku tulis Anda.<br>
                    Mulai gratis sekarang.
                </h2>
                <p class="reveal reveal-1 mt-5 text-white/85 text-lg max-w-xl mx-auto">
                    14 hari gratis penuh, tanpa kartu kredit. Setup di bawah satu menit.
                </p>
                <div class="reveal reveal-2 mt-8 flex flex-col sm:flex-row gap-3 justify-center">
                    <a href="{{ route('register') }}"
                       class="tap h-13 px-8 rounded-md bg-white text-primary font-semibold flex items-center justify-center gap-2 shadow-xl hover:shadow-2xl transition group">
                        Daftar Toko Anda
                        <svg class="w-4 h-4 transition-transform group-hover:translate-x-1" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                    <a href="{{ route('login') }}" class="tap h-13 px-8 rounded-md bg-white/10 hover:bg-white/15 text-white font-medium flex items-center justify-center backdrop-blur transition">
                        Sudah Punya Akun
                    </a>
                </div>

                <div class="reveal reveal-3 mt-10 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-white/80">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Tanpa kartu kredit
                    </span>
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Setup 1 menit
                    </span>
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Bisa stop kapan saja
                    </span>
                </div>
            </div>
        </section>
    </main>

    {{-- ===== FOOTER ===== --}}
    <footer class="bg-ink text-white/60 px-5 py-12">
        <div class="max-w-5xl mx-auto grid sm:grid-cols-4 gap-8">
            <div class="sm:col-span-2">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-md bg-primary text-white flex items-center justify-center font-bold">S</div>
                    <span class="font-semibold text-white">Stoko</span>
                </div>
                <p class="mt-4 text-sm max-w-sm leading-relaxed">
                    Aplikasi kasir & stok sederhana untuk toko Madura, kelontong, dan warung kecil Indonesia.
                </p>
            </div>
            <div>
                <div class="text-white text-sm font-semibold mb-3">Produk</div>
                <ul class="space-y-2 text-sm">
                    <li><a href="#fitur" class="hover:text-white transition">Fitur</a></li>
                    <li><a href="#harga" class="hover:text-white transition">Harga</a></li>
                    <li><a href="#tanya" class="hover:text-white transition">Tanya Jawab</a></li>
                </ul>
            </div>
            <div>
                <div class="text-white text-sm font-semibold mb-3">Akun</div>
                <ul class="space-y-2 text-sm">
                    <li><a href="{{ route('register') }}" class="hover:text-white transition">Daftar</a></li>
                    <li><a href="{{ route('login') }}" class="hover:text-white transition">Masuk</a></li>
                </ul>
            </div>
        </div>

        <div class="max-w-5xl mx-auto mt-10 pt-6 border-t border-white/10 flex flex-col sm:flex-row justify-between gap-3 text-xs">
            <span>© {{ date('Y') }} Stoko. Dibuat di Indonesia.</span>
            <span>Dirancang untuk toko kecil. Diuji di toko sungguhan.</span>
        </div>
    </footer>
</div>

{{-- ===== SCRIPTS: reveal on scroll + phone cycle ===== --}}
<script>
    // Phone mockup Alpine data
    function phoneCycle() {
        return {
            state: 0,
            salesToday: 0,
            txCount: 0,
            timer: null,
            start() {
                this.tick();
                this.timer = setInterval(() => {
                    this.state = (this.state + 1) % 3;
                    this.tick();
                }, 4000);
            },
            restart() {
                clearInterval(this.timer);
                this.start();
            },
            tick() {
                // Animate numbers when on dashboard (state 0)
                if (this.state === 0) {
                    const target = 1245000 + Math.floor(Math.random() * 100000);
                    const targetTx = 28 + Math.floor(Math.random() * 8);
                    this.animateNumber('salesToday', target, 1200);
                    this.animateNumber('txCount', targetTx, 800);
                }
            },
            animateNumber(prop, to, duration) {
                const from = this[prop];
                const start = performance.now();
                const step = (now) => {
                    const t = Math.min(1, (now - start) / duration);
                    const eased = 1 - Math.pow(1 - t, 3);
                    this[prop] = Math.round(from + (to - from) * eased);
                    if (t < 1) requestAnimationFrame(step);
                };
                requestAnimationFrame(step);
            },
            formatRp(v) {
                return 'Rp ' + (v || 0).toLocaleString('id-ID');
            },
        };
    }

    // Scroll reveal
    (function () {
        if (!('IntersectionObserver' in window)) {
            document.querySelectorAll('.reveal').forEach(el => el.classList.add('is-visible'));
            return;
        }
        const io = new IntersectionObserver((entries) => {
            entries.forEach(entry => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    io.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });

        document.querySelectorAll('.reveal').forEach(el => io.observe(el));
    })();
</script>
</x-layouts.base>

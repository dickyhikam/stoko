{{-- Kerangka halaman auth: form di kiri, panel gelap (slot `aside`) di kanan pada layar lebar.
     Dipakai di dalam komponen Livewire auth.* (layout guest tetap jadi pembungkus HTML). --}}
@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@endpush

<div class="min-h-screen bg-canvas font-display text-forest-900 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:p-3">
    <style>
        @keyframes authFadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .auth-anim { animation: authFadeUp .7s cubic-bezier(.22,1,.36,1) both; }
        .auth-anim-1 { animation-delay: .05s; }
        .auth-anim-2 { animation-delay: .12s; }
        .auth-anim-3 { animation-delay: .20s; }
        .auth-anim-4 { animation-delay: .28s; }
        .auth-anim-5 { animation-delay: .36s; }
        .auth-anim-6 { animation-delay: .44s; }

        .auth-grid {
            background-image:
                linear-gradient(rgba(255,255,255,.045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px);
            background-size: 56px 56px;
            -webkit-mask-image: radial-gradient(ellipse at 30% 20%, #000 0%, transparent 75%);
                    mask-image: radial-gradient(ellipse at 30% 20%, #000 0%, transparent 75%);
        }
        .auth-dots {
            background-image: radial-gradient(rgba(205, 240, 101, .14) 1px, transparent 1px);
            background-size: 18px 18px;
        }

        @keyframes authFloat {
            0%, 100% { transform: translateY(0); }
            50%      { transform: translateY(-8px); }
        }
        .auth-float   { animation: authFloat 6s ease-in-out infinite; }
        .auth-float-b { animation: authFloat 7s ease-in-out infinite 1s; }

        @keyframes authDrift {
            0%, 100% { transform: translate(0, 0) scale(1); }
            50%      { transform: translate(20px, -12px) scale(1.06); }
        }
        .auth-blob { animation: authDrift 18s ease-in-out infinite; }

        @media (prefers-reduced-motion: reduce) {
            .auth-anim, .auth-float, .auth-float-b, .auth-blob { animation: none; }
        }
    </style>

    {{-- ===== Kolom form ===== --}}
    <div class="min-h-screen lg:min-h-[calc(100vh-1.5rem)] flex flex-col px-5 sm:px-10 py-5 sm:py-7">
        <div class="auth-anim flex items-center justify-between">
            <a href="/" class="group flex items-center gap-2.5" aria-label="Tosellba">
                <span class="w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center transition-transform duration-300 group-hover:rotate-[-8deg]">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round">
                        <path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>
                    </svg>
                </span>
                <span class="font-extrabold text-[21px] tracking-[-0.03em]">Tosellba<span class="text-forest-600">.</span></span>
            </a>
            @isset($topAction)
                {{ $topAction }}
            @else
                <a href="/" class="h-10 px-4 rounded-full border border-forest-900/10 bg-white/70 hover:bg-white text-[13px] font-medium text-forest-900/70 hover:text-forest-900 flex items-center gap-1.5 transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M11 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Beranda
                </a>
            @endisset
        </div>

        <main class="flex-1 flex items-center justify-center py-10">
            <div class="w-full max-w-[400px]">
                {{ $slot }}
            </div>
        </main>

        <div class="auth-anim auth-anim-6 flex flex-wrap items-center justify-between gap-2 text-[12px] text-forest-900/45">
            <span>© {{ date('Y') }} Tosellba</span>
            <span class="flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
                Koneksi terenkripsi
            </span>
        </div>
    </div>

    {{-- ===== Panel kanan (desktop) ===== --}}
    @isset($aside)
        <aside class="hidden lg:flex relative overflow-hidden rounded-[32px] bg-forest-900 text-white">
            <div class="absolute inset-0 auth-grid"></div>
            <div class="absolute -top-32 -right-24 w-[26rem] h-[26rem] rounded-full bg-zest/15 blur-3xl auth-blob"></div>
            <div class="absolute -bottom-32 -left-24 w-96 h-96 rounded-full bg-forest-600/50 blur-3xl auth-blob" style="animation-delay: -9s;"></div>

            <div class="relative w-full flex flex-col justify-center px-12 xl:px-16 py-14">
                {{ $aside }}
            </div>
        </aside>
    @endisset
</div>

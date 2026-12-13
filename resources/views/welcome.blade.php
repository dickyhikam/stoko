@php
    // Konten yang bisa diubah dari Admin → Landing Page (bawaan = isi awal, lihat App\Support\Site)
    $hero  = \App\Support\Site::get('hero');
    $stats = \App\Support\Site::get('stats');
    $seo   = \App\Support\Site::get('seo');
    $faqs  = \App\Support\Site::faqs();
    $testimonials = \App\Support\Site::testimonials();
    $w1 = preg_split('/\s+/', trim($hero['title_1']));
    $w2 = preg_split('/\s+/', trim($hero['title_2']));
@endphp
<x-layouts.base :title="$seo['title']">
@push('head')
    <meta name="description" content="{{ $seo['description'] }}">
    <meta property="og:title" content="{{ $seo['title'] }}">
    <meta property="og:description" content="{{ $seo['description'] }}">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ url('/') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@endpush

<div class="min-h-screen flex flex-col overflow-x-hidden bg-canvas font-display text-forest-900">

    {{-- ===== STYLES KHUSUS LANDING ===== --}}
    <style>
        /* Hero: hijau tua yang memudar ke canvas di bawah */
        .hero-bg {
            background: linear-gradient(180deg, #0c2629 0%, #12353a 38%, #3a5f63 70%, #f5f6f2 100%);
        }

        /* Grid garis halus di hero, memudar ke bawah */
        .grid-lines {
            background-image:
                linear-gradient(rgba(255,255,255,.045) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255,255,255,.045) 1px, transparent 1px);
            background-size: 64px 64px;
            -webkit-mask-image: linear-gradient(180deg, #000 0%, transparent 70%);
                    mask-image: linear-gradient(180deg, #000 0%, transparent 70%);
        }

        /* Pattern titik untuk panel gelap */
        .dot-pattern {
            background-image: radial-gradient(rgba(205, 240, 101, .14) 1px, transparent 1px);
            background-size: 18px 18px;
        }

        /* Sorotan menu header: muncul dengan memudar, pindah menu dengan bergeser */
        .nav-pill { transition: opacity .3s ease; }
        .nav-pill.is-on { opacity: 1; }
        .nav-pill.is-gliding { transition: opacity .3s ease, transform .55s cubic-bezier(.22,1,.36,1), width .55s cubic-bezier(.22,1,.36,1); }
        @media (prefers-reduced-motion: reduce) { .nav-pill, .nav-pill.is-gliding { transition: none; } }

        /* Scroll-reveal: default sembunyi, dibuka via .is-visible (set oleh JS) */
        .reveal {
            opacity: 0;
            transform: translateY(18px);
            transition: opacity .8s cubic-bezier(.22,1,.36,1), transform .8s cubic-bezier(.22,1,.36,1);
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
            transition: transform .3s cubic-bezier(.22,1,.36,1), box-shadow .3s ease, background-color .3s ease, border-color .3s ease;
        }
        .lift:hover {
            transform: translateY(-4px);
            box-shadow: 0 24px 48px -12px rgba(12, 38, 41, .18);
        }

        /* Elemen melayang di hero */
        @keyframes floaty {
            0%   { transform: translateY(0); }
            50%  { transform: translateY(-8px); }
            100% { transform: translateY(0); }
        }
        .floaty-a { animation: floaty 5s ease-in-out infinite; }
        .floaty-b { animation: floaty 6s ease-in-out infinite .8s; }

        /* Glow lime pelan */
        @keyframes drift {
            0%   { transform: translate(0, 0) scale(1); }
            50%  { transform: translate(24px, -12px) scale(1.08); }
            100% { transform: translate(0, 0) scale(1); }
        }
        .blob-a { animation: drift 16s ease-in-out infinite; }
        .blob-b { animation: drift 20s ease-in-out infinite reverse; }

        /* Cycle data di phone mockup — auto-rotate state */
        .cycle > * { opacity: 0; transition: opacity .5s ease; position: absolute; inset: 0; }
        .cycle > .is-active { opacity: 1; position: relative; }

        @keyframes pulse-ring {
            0%   { box-shadow: 0 0 0 0 rgba(205, 240, 101, .6); }
            70%  { box-shadow: 0 0 0 8px rgba(205, 240, 101, 0); }
            100% { box-shadow: 0 0 0 0 rgba(205, 240, 101, 0); }
        }
        .live-dot { animation: pulse-ring 2s infinite; }

        @media (prefers-reduced-motion: reduce) {
            .reveal { opacity: 1; transform: none; transition: none; }
            .floaty-a, .floaty-b, .blob-a, .blob-b, .live-dot { animation: none; }
        }
        /* ===== Lapisan animasi premium ===== */
        /* Reveal lebih halus: naik + blur memudar */
        .reveal { filter: blur(6px); transition-property: opacity, transform, filter; }
        .reveal.is-visible { filter: blur(0); }

        /* Judul muncul per kata dari balik "masker" */
        .words > .w { display: inline-block; overflow: hidden; vertical-align: top; padding-bottom: .08em; margin-bottom: -.08em; }
        .words > .w > span { display: inline-block; transform: translateY(105%); animation: wordUp .9s cubic-bezier(.22,1,.36,1) forwards; animation-delay: calc(var(--i) * 70ms + 150ms); }
        @keyframes wordUp { to { transform: translateY(0); } }

        /* Kata bergulir: toko → warung → ... */
        .rotator { display: inline-grid; vertical-align: bottom; overflow: hidden; height: 1.35em; }
        .rotator > span { grid-area: 1 / 1; transform: translateY(110%); opacity: 0; transition: transform .6s cubic-bezier(.22,1,.36,1), opacity .6s; white-space: nowrap; }
        .rotator > span.on { transform: translateY(0); opacity: 1; }
        .rotator > span.out { transform: translateY(-110%); opacity: 0; }

        /* Aurora berputar pelan + sorotan mengikuti kursor */
        @property --a { syntax: '<angle>'; inherits: false; initial-value: 0deg; }
        .aurora { position: absolute; inset: -30%; background: conic-gradient(from var(--a) at 60% 40%, rgba(205,240,101,0), rgba(205,240,101,.18), rgba(39,90,96,.35), rgba(205,240,101,0) 60%); filter: blur(60px); animation: auroraSpin 22s linear infinite; }
        @keyframes auroraSpin { to { --a: 360deg; } }
        .spotlight { position: absolute; inset: 0; pointer-events: none; background: radial-gradient(600px circle at var(--mx, 50%) var(--my, 30%), rgba(205,240,101,.10), transparent 60%); }

        /* Marquee jenis usaha */
        @keyframes marquee { to { transform: translateX(-50%); } }
        .marquee-track { animation: marquee 38s linear infinite; }
        .marquee:hover .marquee-track { animation-play-state: paused; }

        /* Kartu miring 3D + kilau */
        [data-tilt] { transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)); transition: transform .5s cubic-bezier(.22,1,.36,1), box-shadow .3s; }
        [data-tilt].tilting { transition: transform .08s linear; }
        /* Kartu juga punya .reveal (transform translate) — gabungkan supaya miringnya tetap jalan */
        .reveal.is-visible[data-tilt] { transform: perspective(1000px) rotateX(var(--rx, 0deg)) rotateY(var(--ry, 0deg)); }
        [data-tilt] > .glare { position: absolute; inset: 0; border-radius: inherit; pointer-events: none; opacity: 0; transition: opacity .3s; background: radial-gradient(420px circle at var(--gx, 50%) var(--gy, 50%), rgba(255,255,255,.16), transparent 55%); z-index: 1; }
        [data-tilt].tilting > .glare { opacity: 1; }

        /* Tombol magnetik */
        [data-magnetic] { transition: transform .35s cubic-bezier(.22,1,.36,1), background-color .2s; }

        /* ===== Harga: bingkai bercahaya berputar, checklist muncul bertahap, kilau tombol ===== */
        @property --beam { syntax: '<angle>'; inherits: false; initial-value: 0deg; }
        .price-beam { position: relative; isolation: isolate; }
        .price-beam::before { content: ''; position: absolute; inset: 0; border-radius: inherit; z-index: -1;
            background: conic-gradient(from var(--beam), transparent 0 62%, rgba(205,240,101,.15) 72%, #cdf065 82%, transparent 92%);
            animation: beamSpin 6s linear infinite; }
        @keyframes beamSpin { to { --beam: 360deg; } }
        @keyframes plItem { from { opacity: 0; transform: translateX(-8px); } to { opacity: 1; transform: none; } }
        .reveal.is-visible .pl-item { animation: plItem .5s cubic-bezier(.22,1,.36,1) backwards; animation-delay: calc(var(--i) * 55ms + .45s); }
        .shine::after { content: ''; position: absolute; inset: 0; pointer-events: none; transform: translateX(-120%) skewX(-20deg);
            background: linear-gradient(90deg, transparent, rgba(255,255,255,.55), transparent); animation: shineSweep 4.5s ease-in-out infinite 1.5s; }
        @keyframes shineSweep { 0%, 70% { transform: translateX(-120%) skewX(-20deg); } 100% { transform: translateX(220%) skewX(-20deg); } }
        /* ===== CTA akhir: judul naik per kata saat terlihat ===== */
        .cta-words .w { display: inline-block; overflow: hidden; vertical-align: top; padding-bottom: .08em; margin-bottom: -.08em; }
        .cta-words .w > span { display: inline-block; transform: translateY(105%); transition: transform .9s cubic-bezier(.22,1,.36,1); transition-delay: calc(var(--i) * 70ms + .1s); }
        .cta-words.is-visible .w > span { transform: none; }
        /* ===== Footer ===== */
        .foot-link { position: relative; transition: color .2s; }
        .foot-link::after { content: ''; position: absolute; left: 0; right: 0; bottom: -2px; height: 1px; background: #cdf065; transform: scaleX(0); transform-origin: left; transition: transform .3s cubic-bezier(.22,1,.36,1); }
        .foot-link:hover { color: #cdf065; }
        .foot-link:hover::after { transform: scaleX(1); }
        .foot-mark { background: linear-gradient(180deg, rgba(205,240,101,.22), rgba(205,240,101,0) 85%); -webkit-background-clip: text; background-clip: text; color: transparent; }
        @media (prefers-reduced-motion: reduce) {
            .price-beam::before, .shine::after, .reveal.is-visible .pl-item { animation: none; }
            .cta-words .w > span { transform: none; transition: none; }
        }

        /* ===== Angka: garis sparkline tergambar berurutan saat panel terlihat ===== */
        .st-spark { stroke-dasharray: 1; stroke-dashoffset: 1; transition: stroke-dashoffset 1.2s cubic-bezier(.65,0,.35,1); transition-delay: calc(var(--i) * .15s + .3s); }
        .reveal.is-visible .st-spark { stroke-dashoffset: 0; }
        .st-cell { transition: background-color .3s; }
        .st-cell:hover { background-color: rgba(255,255,255,.03); }
        @media (prefers-reduced-motion: reduce) { .st-spark { stroke-dashoffset: 0; transition: none; } }

        /* ===== Cara kerja: garis tergambar & titik menyala berurutan saat terlihat (.fx-run), demo berulang ===== */
        .ck-line   { transform: scaleX(0); transition: transform 1.6s cubic-bezier(.65,0,.35,1) .2s; }
        .ck-line-v { transform: scaleY(0); transition: transform .8s cubic-bezier(.65,0,.35,1); transition-delay: calc(var(--i) * .8s + .3s); }
        .fx-run .ck-line, .fx-run .ck-line-v { transform: none; }
        .ck-dot { transition: background-color .4s, color .4s, border-color .4s, box-shadow .5s; transition-delay: calc(var(--i) * .8s + .2s); }
        .fx-run .ck-dot { background: #cdf065; border-color: #0c2629; color: #0c2629; box-shadow: 0 0 0 6px rgba(205,240,101,.35); }
        @keyframes ckLoop { 0% { opacity: 0; } 4%, 93% { opacity: 1; } 100% { opacity: 0; } }
        .ck-loop { animation: ckLoop 6s infinite; }
        /* 1. Form terisi */
        .ck-type { display: inline-block; overflow: hidden; white-space: nowrap; width: 0; border-right: 1.5px solid transparent; line-height: 1.3; }
        @keyframes ckType1 { 0%, 6% { width: 0; } 30%, 100% { width: 15ch; } }
        @keyframes ckType2 { 0%, 34% { width: 0; } 56%, 100% { width: 14ch; } }
        @keyframes ckCaret1 { 0%, 32% { border-color: #0c2629; } 33%, 100% { border-color: transparent; } }
        @keyframes ckCaret2 { 0%, 33% { border-color: transparent; } 34%, 60% { border-color: #0c2629; } 61%, 100% { border-color: transparent; } }
        .ck-type-1 { animation: ckType1 6s steps(15, end) infinite, ckCaret1 6s step-end infinite; }
        .ck-type-2 { animation: ckType2 6s steps(14, end) infinite, ckCaret2 6s step-end infinite; }
        @keyframes ckBtn { 0%, 62% { transform: none; background: #0c2629; color: #cdf065; } 65% { transform: scale(.94); background: #0c2629; color: #cdf065; } 69%, 100% { transform: none; background: #16a34a; color: #fff; } }
        .ck-btn { background: #0c2629; color: #cdf065; animation: ckBtn 6s infinite; }
        @keyframes ckOut { 0%, 64% { opacity: 1; transform: none; } 68%, 100% { opacity: 0; transform: translateY(-8px); } }
        @keyframes ckIn  { 0%, 64% { opacity: 0; transform: translateY(8px); } 68%, 100% { opacity: 1; transform: none; } }
        .ck-out { animation: ckOut 6s cubic-bezier(.22,1,.36,1) infinite; }
        .ck-in  { opacity: 0; animation: ckIn 6s cubic-bezier(.22,1,.36,1) infinite; }
        /* 2. Pilih jenis usaha */
        @keyframes ckCursor { 0% { left: 50%; top: 125%; opacity: 0; } 8% { opacity: 1; } 18%, 26% { left: 26%; top: 34%; } 48%, 58% { left: 74%; top: 34%; } 82% { left: 60%; top: 120%; opacity: 1; } 90%, 100% { left: 50%; top: 125%; opacity: 0; } }
        @keyframes ckClick { 0%, 21%, 27%, 52%, 58%, 100% { transform: scale(1); } 24%, 55% { transform: scale(.75); } }
        .ck-cursor { animation: ckCursor 6s cubic-bezier(.45,0,.25,1) infinite, ckClick 6s infinite; }
        @keyframes ckPickA { 0%, 23% { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.12); color: rgba(255,255,255,.7); } 26%, 53% { background: #cdf065; border-color: #cdf065; color: #0c2629; } 56%, 100% { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.12); color: rgba(255,255,255,.7); } }
        @keyframes ckPickB { 0%, 54% { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.12); color: rgba(255,255,255,.7); } 57%, 88% { background: #cdf065; border-color: #cdf065; color: #0c2629; } 92%, 100% { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.12); color: rgba(255,255,255,.7); } }
        .ck-pick-a { animation: ckPickA 6s infinite; }
        .ck-pick-b { animation: ckPickB 6s infinite; }
        @keyframes ckCapA { 0%, 24% { opacity: 0; transform: translateY(4px); } 28%, 52% { opacity: 1; transform: none; } 55%, 100% { opacity: 0; } }
        @keyframes ckCapB { 0%, 55% { opacity: 0; transform: translateY(4px); } 59%, 87% { opacity: 1; transform: none; } 91%, 100% { opacity: 0; } }
        .ck-cap-a { opacity: 0; animation: ckCapA 6s infinite; }
        .ck-cap-b { opacity: 0; animation: ckCapB 6s infinite; }
        /* 3. Transaksi pertama */
        @keyframes ckRing { 0%, 5% { stroke-dashoffset: 164; } 32%, 100% { stroke-dashoffset: 0; } }
        @keyframes ckTick { 0%, 32% { stroke-dashoffset: 22; } 42%, 100% { stroke-dashoffset: 0; } }
        @keyframes ckAmount { 0%, 36% { opacity: 0; transform: translateY(6px); } 44%, 100% { opacity: 1; transform: none; } }
        @keyframes ckChip { 0%, 50% { opacity: 0; transform: translateY(10px) scale(.95); } 58%, 100% { opacity: 1; transform: none; } }
        .ck-ring { stroke-dashoffset: 164; animation: ckRing 6s cubic-bezier(.65,0,.35,1) infinite; }
        .ck-tick { stroke-dashoffset: 22; animation: ckTick 6s ease-out infinite; }
        .ck-amount { opacity: 0; animation: ckAmount 6s cubic-bezier(.22,1,.36,1) infinite; }
        .ck-chip { opacity: 0; animation: ckChip 6s cubic-bezier(.22,1,.36,1) infinite; }
        @media (prefers-reduced-motion: reduce) {
            .ck-line, .ck-line-v { transform: none; transition: none; }
            .ck-dot { transition: none; }
            .fx-card [class*="ck-"] { animation: none !important; }
            .ck-type-1 { width: 15ch; } .ck-type-2 { width: 14ch; }
            .ck-in, .ck-amount, .ck-chip, .ck-cap-a { opacity: 1; transform: none; } .ck-out { opacity: 0; }
            .ck-ring, .ck-tick { stroke-dashoffset: 0; } .ck-cursor { display: none; }
        }

        /* ===== Testimoni: kutipan muncul kata per kata, bar waktu menggeser sorotan ===== */
        .tm-slide { visibility: hidden; transition: visibility 0s .5s; }
        .tm-slide.is-on { visibility: visible; transition-delay: 0s; }
        .tm-slide .tw { display: inline-block; opacity: 0; transform: translateY(.45em); filter: blur(6px);
            transition: opacity .25s, transform .25s, filter .25s; }
        .tm-slide.is-on .tw { opacity: 1; transform: none; filter: blur(0);
            transition: opacity .6s cubic-bezier(.22,1,.36,1), transform .6s cubic-bezier(.22,1,.36,1), filter .6s;
            transition-delay: calc(var(--i) * 22ms + 120ms); }
        .tm-author { opacity: 0; transform: translateY(10px); transition: opacity .25s, transform .25s; }
        .tm-slide.is-on .tm-author { opacity: 1; transform: none; transition: opacity .6s .45s, transform .6s cubic-bezier(.22,1,.36,1) .45s; }
        @keyframes tmFill { from { transform: scaleX(0); } to { transform: scaleX(1); } }
        .tm-bar { animation: tmFill 7s linear forwards; }
        .tm-bar.is-paused { animation-play-state: paused; }
        @keyframes tmStar { 0% { transform: scale(.4) rotate(-30deg); opacity: 0; } 70% { transform: scale(1.2); } 100% { transform: none; } }
        .reveal.is-visible .tm-star { animation: tmStar .5s cubic-bezier(.22,1,.36,1) both; animation-delay: calc(var(--i) * 80ms + .35s); }
        @media (prefers-reduced-motion: reduce) {
            .tm-slide .tw, .tm-author { transition: none !important; transform: none; filter: none; }
            .tm-bar, .reveal.is-visible .tm-star { animation: none; }
        }

        /* ===== Fitur: bento dengan mini demo. Animasi jalan hanya saat kartunya terlihat (.fx-run, diatur JS) ===== */
        .fx-card:not(.fx-run) * { animation-play-state: paused; }
        /* Kasir: item masuk satu per satu, total naik, lalu lunas (siklus 6 dtk) */
        @keyframes fxRow1 { 0%, 4%  { opacity: 0; transform: translateX(14px); } 9%, 90%  { opacity: 1; transform: none; } 96%, 100% { opacity: 0; transform: none; } }
        @keyframes fxRow2 { 0%, 27% { opacity: 0; transform: translateX(14px); } 32%, 90% { opacity: 1; transform: none; } 96%, 100% { opacity: 0; transform: none; } }
        @keyframes fxRow3 { 0%, 50% { opacity: 0; transform: translateX(14px); } 55%, 90% { opacity: 1; transform: none; } 96%, 100% { opacity: 0; transform: none; } }
        .fx-row { opacity: 0; animation: fxRow1 6s cubic-bezier(.22,1,.36,1) infinite; }
        .fx-row:nth-child(2) { animation-name: fxRow2; }
        .fx-row:nth-child(3) { animation-name: fxRow3; }
        @keyframes fxTap { 0%, 100% { transform: scale(1); box-shadow: none; } 3% { transform: scale(.9); } 7% { transform: scale(1); box-shadow: 0 0 0 4px rgba(205,240,101,.6); } 14% { box-shadow: 0 0 0 0 rgba(205,240,101,0); } }
        .fx-tap { animation: fxTap 6s ease-out var(--d, 0s) infinite; }
        @keyframes fxTotal1 { 0%, 4%  { opacity: 0; transform: translateY(8px); } 9%, 27%  { opacity: 1; transform: none; } 31%, 100% { opacity: 0; transform: translateY(-8px); } }
        @keyframes fxTotal2 { 0%, 27% { opacity: 0; transform: translateY(8px); } 32%, 50% { opacity: 1; transform: none; } 54%, 100% { opacity: 0; transform: translateY(-8px); } }
        @keyframes fxTotal3 { 0%, 50% { opacity: 0; transform: translateY(8px); } 55%, 90% { opacity: 1; transform: none; } 96%, 100% { opacity: 0; transform: none; } }
        .fx-total { opacity: 0; animation: fxTotal1 6s cubic-bezier(.22,1,.36,1) infinite; }
        .fx-total:nth-child(2) { animation-name: fxTotal2; }
        .fx-total:nth-child(3) { animation-name: fxTotal3; }
        @keyframes fxPaid { 0%, 62% { opacity: 0; transform: scale(.85); } 67% { opacity: 1; transform: scale(1.05); } 71%, 90% { opacity: 1; transform: scale(1); } 96%, 100% { opacity: 0; transform: scale(1); } }
        .fx-paid { opacity: 0; animation: fxPaid 6s cubic-bezier(.22,1,.36,1) infinite; }
        @keyframes fxLive { 50% { opacity: .3; } }
        .fx-live { animation: fxLive 1.2s steps(2) infinite; }
        /* Metode bayar: sorotan berpindah Tunai → QRIS → TF → Kartu */
        @keyframes fxPill { 0%, 20% { transform: translateX(0); } 25%, 45% { transform: translateX(100%); } 50%, 70% { transform: translateX(200%); } 75%, 95% { transform: translateX(300%); } 100% { transform: translateX(0); } }
        .fx-pill { animation: fxPill 6s cubic-bezier(.65,0,.35,1) infinite; }
        @keyframes fxPl1 { 0%, 21% { color: #cdf065; } 24%, 97% { color: #0c2629; } 100% { color: #cdf065; } }
        @keyframes fxPl2 { 0%, 21% { color: #0c2629; } 24%, 46% { color: #cdf065; } 49%, 100% { color: #0c2629; } }
        @keyframes fxPl3 { 0%, 46% { color: #0c2629; } 49%, 71% { color: #cdf065; } 74%, 100% { color: #0c2629; } }
        @keyframes fxPl4 { 0%, 71% { color: #0c2629; } 74%, 96% { color: #cdf065; } 99%, 100% { color: #0c2629; } }
        .fx-pl-1 { color: #cdf065; animation: fxPl1 6s infinite; }
        .fx-pl-2 { animation: fxPl2 6s infinite; }
        .fx-pl-3 { animation: fxPl3 6s infinite; }
        .fx-pl-4 { animation: fxPl4 6s infinite; }
        @keyframes fxScan { 0%, 100% { top: 8%; } 50% { top: 88%; } }
        .fx-scan { animation: fxScan 2.4s ease-in-out infinite; }
        /* Struk keluar dari printer */
        @keyframes fxFeed { 0% { transform: translateY(-100%); opacity: 1; } 45%, 85% { transform: translateY(0); opacity: 1; } 95%, 100% { transform: translateY(0); opacity: 0; } }
        .fx-feed { transform: translateY(-100%); animation: fxFeed 4.5s cubic-bezier(.3,.7,.25,1) infinite; }
        /* Denah: meja berganti kosong → dipesan → terisi */
        @keyframes fxTable {
            0%, 30%   { background: #fff; border-color: rgba(12,38,41,.18); color: #0c2629; }
            36%, 63%  { background: #f0f9ff; border-color: #7dd3fc; color: #075985; }
            69%, 96%  { background: #fffbeb; border-color: #fcd34d; color: #78350f; }
            100%      { background: #fff; border-color: rgba(12,38,41,.18); color: #0c2629; }
        }
        .fx-table { background: #fff; border-color: rgba(12,38,41,.18); animation: fxTable 7s ease-in-out var(--d, 0s) infinite; }
        /* HPP ikut harga baru */
        @keyframes fxHppOld { 0%, 40% { transform: translateY(0); opacity: 1; } 48%, 92% { transform: translateY(-110%); opacity: 0; } 100% { transform: translateY(0); opacity: 1; } }
        @keyframes fxHppNew { 0%, 40% { transform: translateY(110%); opacity: 0; } 48%, 92% { transform: translateY(0); opacity: 1; } 100% { transform: translateY(110%); opacity: 0; } }
        .fx-hpp-old { animation: fxHppOld 5s cubic-bezier(.22,1,.36,1) infinite; }
        .fx-hpp-new { transform: translateY(110%); animation: fxHppNew 5s cubic-bezier(.22,1,.36,1) infinite; }
        @keyframes fxBadge { 0%, 38% { transform: scale(1); } 44% { transform: scale(1.15); } 50%, 100% { transform: scale(1); } }
        .fx-badge { animation: fxBadge 5s ease-out infinite; }
        /* Timer shift berjalan */
        @keyframes fxDigits { to { transform: translateY(-100%); } }
        .fx-digits { animation: fxDigits 60s steps(6) infinite; }
        .fx-digits-fast { animation: fxDigits 10s steps(10) infinite; }
        /* Stok berkurang */
        @keyframes fxDrain { 0% { transform: scaleX(.9); } 70%, 90% { transform: scaleX(.18); } 100% { transform: scaleX(.9); } }
        @keyframes fxDrainSlow { 0% { transform: scaleX(.95); } 70%, 90% { transform: scaleX(.62); } 100% { transform: scaleX(.95); } }
        .fx-drain { transform: scaleX(.9); animation: fxDrain 5s cubic-bezier(.45,0,.55,1) infinite; }
        .fx-drain-slow { transform: scaleX(.95); animation: fxDrainSlow 5s cubic-bezier(.45,0,.55,1) infinite; }
        @keyframes fxLow { 0%, 55% { opacity: 0; transform: scale(.8); } 62%, 90% { opacity: 1; transform: scale(1); } 100% { opacity: 0; } }
        .fx-low { opacity: 0; animation: fxLow 5s ease-out infinite; }
        /* Bahan pindah gudang → dapur */
        @keyframes fxMove { 0% { left: -6px; opacity: 0; } 15% { opacity: 1; } 85% { opacity: 1; } 100% { left: calc(100% - 6px); opacity: 0; } }
        .fx-move { animation: fxMove 2.2s ease-in-out infinite; }

        @media (prefers-reduced-motion: reduce) {
            .fx-card * { animation: none !important; }
            .fx-row, .fx-paid, .fx-low { opacity: 1; transform: none; }
            .fx-total { opacity: 0; } .fx-total:nth-child(3) { opacity: 1; }
            .fx-feed { transform: none; }
            .fx-hpp-old { opacity: 0; } .fx-hpp-new { transform: none; opacity: 1; }
        }

        /* Garis coret harga ditarik saat terlihat */
        .strike-draw { position: relative; text-decoration: none !important; }
        .strike-draw::after { content: ''; position: absolute; left: -2px; right: -2px; top: 52%; height: 2px; background: currentColor; transform: scaleX(0); transform-origin: left; transition: transform .7s cubic-bezier(.22,1,.36,1); }
        .strike-draw.drawn::after { transform: scaleX(1); }

        /* Progress scroll */
        #scroll-progress { transform-origin: left; transform: scaleX(0); }

        /* Ikon kartu ikut bergerak saat disorot */
        .lift svg { transition: transform .35s cubic-bezier(.22,1,.36,1); }
        .lift:hover svg { transform: scale(1.08) rotate(-4deg); }

        @media (prefers-reduced-motion: reduce) {
            .reveal { filter: none; }
            .words > .w > span { animation: none; transform: none; }
            .aurora, .marquee-track { animation: none; }
            [data-tilt], [data-magnetic] { transform: none !important; }
            .strike-draw::after { transform: scaleX(1); transition: none; }
        }

        /* Garis pindai di kartu "Arahkan kamera" */
        .scan-line { top: 18%; animation: scan-move 2.4s ease-in-out infinite alternate; }
        @keyframes scan-move { to { top: 80%; } }
        @media (prefers-reduced-motion: reduce) { .scan-line { animation: none; top: 50%; } }
    </style>

    @php
        $check = '<path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/>';
        $arrow = '<path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>';
        // Label jenis usaha di kartu fitur (section Bedanya & Fitur)
        $bizTag = fn ($for) => collect($for)->map(fn ($f) => '<span class="text-[10px] font-semibold px-2 py-0.5 rounded-full '.($f === 'warung' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800').'">'.ucfirst($f).'</span>')->implode('');
        $bizTagDark = fn ($for) => collect($for)->map(fn ($f) => '<span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-white/10 text-white/70">'.ucfirst($f).'</span>')->implode('');
    @endphp

    <div id="scroll-progress" class="fixed top-0 inset-x-0 h-[3px] z-50 bg-zest"></div>

    {{-- ===== HEADER ===== --}}
    @php
        $navLinks = [
            'untuk-siapa' => 'Untuk Siapa',
            'beda'       => 'Bedanya',
            'cara-kerja' => 'Cara Kerja',
            'fitur'      => 'Fitur',
            'harga'      => 'Harga',
            'tanya'      => 'Tanya Jawab',
        ];
    @endphp
    <header x-data="landingHeader(@js(array_keys($navLinks)))"
            @scroll.window.throttle.50ms="onScroll()"
            @resize.window.debounce.150ms="movePill(false)"
            @keydown.escape.window="open = false"
            class="fixed top-0 inset-x-0 z-40 px-3 sm:px-5 transition-[padding] duration-300"
            :class="scrolled ? 'pt-2' : 'pt-3 sm:pt-5'">
        <div class="relative max-w-6xl mx-auto" @click.outside="open = false">
            <div class="flex items-center justify-between gap-3 rounded-full border pl-2 pr-2 transition-all duration-300"
                 :class="scrolled || open
                    ? 'h-[60px] bg-forest-950/80 border-white/10 backdrop-blur-xl shadow-2xl shadow-black/25'
                    : 'h-[68px] bg-white/[0.04] border-white/10 backdrop-blur-md'">

                {{-- Logo --}}
                <a href="/" class="group flex items-center gap-2.5 pl-1 text-white" aria-label="Tosellba">
                    <span class="relative w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center shadow-lg shadow-zest/20 transition-transform duration-300 group-hover:rotate-[-8deg]">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round">
                            <path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/>
                        </svg>
                    </span>
                    <span class="font-extrabold text-[21px] tracking-[-0.03em]">Tosellba<span class="text-zest">.</span></span>
                </a>

                {{-- Nav desktop dengan penanda section aktif --}}
                <nav x-ref="nav" class="relative hidden lg:flex items-center gap-0.5 text-[14px] font-medium">
                    {{-- Satu sorotan untuk semua menu: bergeser & melebar ke menu aktif (lihat movePill) --}}
                    <span aria-hidden="true" class="nav-pill absolute left-0 inset-y-0 rounded-full bg-white/10 pointer-events-none opacity-0"
                          :class="{ 'is-on': pill.on, 'is-gliding': pill.glide }"
                          :style="{ width: pill.w + 'px', transform: `translateX(${pill.x}px)` }">
                        <span class="absolute left-1/2 -translate-x-1/2 bottom-[3px] h-1 w-1 rounded-full bg-zest"></span>
                    </span>
                    @foreach($navLinks as $id => $label)
                        <a href="#{{ $id }}"
                           class="relative px-4 py-2 rounded-full transition-colors duration-300"
                           :class="active === '{{ $id }}' ? 'text-white' : 'text-white/65 hover:text-white'"
                           :aria-current="active === '{{ $id }}' ? 'true' : null">{{ $label }}</a>
                    @endforeach
                </nav>

                {{-- Aksi --}}
                <div class="flex items-center gap-1.5">
                    @auth
                        <a href="{{ route('dashboard') }}" class="group tap h-11 pl-5 pr-1.5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold gap-3 transition">
                            Buka Toko
                            <span class="w-8 h-8 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                <svg class="w-3.5 h-3.5 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">{!! $arrow !!}</svg>
                            </span>
                        </a>
                    @else
                        <a href="{{ route('login') }}" class="hidden sm:inline-flex items-center tap h-11 px-4 rounded-full text-sm font-medium text-white/80 hover:text-white hover:bg-white/10 transition">Masuk</a>
                        <a href="{{ route('register') }}" class="group tap h-11 pl-5 pr-1.5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold gap-3 transition">
                            Daftar Gratis
                            <span class="w-8 h-8 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                <svg class="w-3.5 h-3.5 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">{!! $arrow !!}</svg>
                            </span>
                        </a>
                    @endauth

                    {{-- Toggle menu mobile --}}
                    <button type="button" @click="open = !open"
                            class="lg:hidden tap w-11 h-11 rounded-full bg-white/10 hover:bg-white/15 text-white flex items-center justify-center transition"
                            :aria-expanded="open.toString()" aria-label="Menu">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
                            <path x-show="!open" d="M4 8h16M4 16h10"/>
                            <path x-show="open" x-cloak d="M6 6l12 12M18 6 6 18"/>
                        </svg>
                    </button>
                </div>
            </div>

            {{-- Panel menu mobile --}}
            <div x-show="open" x-cloak
                 x-transition:enter="transition ease-out duration-200"
                 x-transition:enter-start="opacity-0 -translate-y-2 scale-[.98]"
                 x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                 x-transition:leave="transition ease-in duration-150"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0 -translate-y-2"
                 class="lg:hidden absolute inset-x-0 top-full mt-2 rounded-[28px] bg-forest-950/95 border border-white/10 backdrop-blur-xl shadow-2xl shadow-black/30 p-2 origin-top">
                @foreach($navLinks as $id => $label)
                    <a href="#{{ $id }}" @click="open = false"
                       class="flex items-center justify-between px-4 py-3.5 rounded-2xl text-[15px] font-medium transition-colors"
                       :class="active === '{{ $id }}' ? 'bg-white/10 text-white' : 'text-white/75 hover:bg-white/5 hover:text-white'">
                        {{ $label }}
                        <svg class="w-4 h-4 text-zest -rotate-45" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                    </a>
                @endforeach
                @guest
                    <div class="mt-2 pt-2 border-t border-white/10">
                        <a href="{{ route('login') }}" class="tap w-full h-12 rounded-2xl text-white/85 hover:bg-white/5 text-[15px] font-medium transition">Masuk ke akun</a>
                    </div>
                @endguest
            </div>
        </div>
    </header>

    <main class="flex-1">

        {{-- ===== HERO ===== --}}
        <section class="relative overflow-hidden hero-bg" data-spotlight>
            <div class="absolute inset-0 overflow-hidden pointer-events-none"><div class="aurora"></div></div>
            <div class="absolute inset-0 grid-lines"></div>
            <div class="spotlight"></div>
            <div class="absolute -top-32 left-1/3 w-[28rem] h-[28rem] rounded-full bg-zest/10 blur-3xl blob-a"></div>
            <div class="absolute top-40 -right-24 w-96 h-96 rounded-full bg-forest-600/40 blur-3xl blob-b"></div>

            <div class="relative max-w-6xl mx-auto px-5 pt-32 md:pt-40">
                <div class="md:grid md:grid-cols-[1.05fr_1fr] md:gap-10 md:items-center">

                    {{-- Kolom kiri --}}
                    <div class="text-white">
                        <h1 class="text-[38px] sm:text-[48px] md:text-[58px] leading-[1.04] font-bold tracking-[-0.025em]">
                            <span class="sr-only">{{ $hero['title_1'] }} {{ $hero['title_2'] }}</span>
                            <span class="words" aria-hidden="true">@foreach($w1 as $i => $w)<span class="w"><span style="--i: {{ $i }}">{{ $w }}</span></span> @endforeach</span><br aria-hidden="true">
                            <span class="words" aria-hidden="true">@foreach($w2 as $i => $w)<span class="w"><span style="--i: {{ $i + count($w1) }}" class="{{ $hero['highlight'] !== '' && str_contains($w, $hero['highlight']) ? 'text-zest' : '' }}">{{ $w }}</span></span> @endforeach</span>
                        </h1>

                        <p class="reveal reveal-2 mt-6 text-[16px] md:text-[17px] text-white/70 max-w-lg leading-relaxed">
                            {{ $hero['subtitle'] }}
                        </p>

                        <div class="reveal reveal-2 mt-4 text-[15px] text-white/60 flex items-center gap-2">
                            Cocok untuk
                            <span class="rotator font-semibold text-zest" data-rotator>
                                @foreach($hero['rotator'] as $w)
                                    <span class="{{ $loop->first ? 'on' : '' }}">{{ $w }}</span>
                                @endforeach
                            </span>
                        </div>

                        <div class="reveal reveal-3 mt-8 flex flex-wrap items-center gap-4">
                            <a href="{{ route('register') }}"
                               data-magnetic
                               class="group tap h-[52px] pl-6 pr-1.5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 font-semibold gap-4 shadow-xl shadow-zest/20 transition">
                                Coba Gratis {{ \App\Support\PlanLimits::trialDays() }} Hari
                                <span class="w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                    <svg class="w-4 h-4 transition-transform group-hover:translate-x-0.5 -rotate-45 group-hover:rotate-0 duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                                </span>
                            </a>
                            <a href="#cara-kerja" class="group flex items-center gap-3 text-sm font-medium text-white/85 hover:text-white transition">
                                <span class="w-[52px] h-[52px] rounded-full bg-white text-forest-900 flex items-center justify-center group-hover:scale-105 transition-transform">
                                    <svg class="w-4 h-4 ml-0.5" viewBox="0 0 24 24" fill="currentColor"><path d="M7 5v14l12-7z"/></svg>
                                </span>
                                Lihat Caranya
                            </a>
                        </div>

                        {{-- Fakta produk, bukan jumlah pengguna/rating (belum ada datanya) --}}
                        <div class="reveal reveal-4 mt-10 flex flex-wrap items-center gap-x-8 gap-y-5">
                            <div class="flex items-center gap-3">
                                <span class="text-3xl font-bold">{{ \App\Support\PlanLimits::trialDays() }} hari</span>
                                <span class="text-xs text-white/60 leading-snug">Coba gratis<br>semua fitur</span>
                            </div>
                            <div class="hidden xs:block w-px h-12 bg-white/15"></div>
                            <div class="flex items-center gap-3">
                                <span class="text-3xl font-bold">Rp 0</span>
                                <span class="text-xs text-white/60 leading-snug">Tanpa kartu kredit,<br>tanpa sales</span>
                            </div>
                        </div>
                    </div>

                    {{-- Kolom kanan: dua phone mockup miring --}}
                    <div class="reveal reveal-2 relative mt-16 md:mt-0 h-[520px] sm:h-[580px]" data-parallax="-0.08">

                        {{-- Phone belakang (dekoratif) --}}
                        <div class="hidden sm:block absolute left-1/2 top-24 translate-x-[-4%] rotate-[16deg] w-[230px] rounded-[40px] bg-[#0a0f10] p-2.5 shadow-2xl shadow-black/40 ring-1 ring-white/10" aria-hidden="true">
                            <div class="rounded-[32px] bg-forest-800 h-[460px] overflow-hidden p-4 pt-10">
                                <div class="text-[10px] text-white/50">Laporan · Minggu Ini</div>
                                <div class="text-white text-lg font-bold mt-0.5">Rp 8.420.000</div>
                                <div class="mt-4 flex items-end gap-1.5 h-20">
                                    @foreach([40, 60, 35, 75, 90, 70, 100] as $h)
                                        <div class="flex-1 rounded-t {{ $loop->last ? 'bg-zest' : 'bg-white/15' }}" style="height: {{ $h }}%"></div>
                                    @endforeach
                                </div>
                                <div class="mt-4 space-y-2">
                                    @foreach(['Indomie Goreng', 'Teh Pucuk', 'Aqua 600ml', 'Gula 1kg'] as $item)
                                        <div class="rounded-xl bg-white/5 px-3 py-2.5 flex justify-between text-[11px] text-white/70">
                                            <span>{{ $item }}</span><span class="text-zest">↑</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>

                        {{-- Phone depan (hidup) --}}
                        <div x-data="phoneCycle()" x-init="start()"
                             class="absolute left-1/2 -translate-x-1/2 sm:-translate-x-[78%] top-0 sm:rotate-[8deg] z-10 w-[258px]">
                            <div class="relative rounded-[44px] bg-[#0a0f10] p-2.5 shadow-2xl shadow-black/50 ring-1 ring-white/10">
                                <div class="absolute top-4 left-1/2 -translate-x-1/2 w-20 h-5 bg-[#0a0f10] rounded-full z-10"></div>

                                <div class="rounded-[36px] bg-white overflow-hidden h-[500px] flex flex-col">
                                    {{-- Header lime --}}
                                    <div class="bg-zest px-4 pt-10 pb-5 rounded-b-[28px]">
                                        <div class="flex items-center justify-between">
                                            <div class="flex items-center gap-2">
                                                <div class="w-7 h-7 rounded-lg bg-forest-900 text-zest flex items-center justify-center text-[11px] font-bold">B</div>
                                                <div class="text-[12px] font-bold text-forest-900 leading-tight">Toko Berkah</div>
                                            </div>
                                            <span class="text-[9px] px-2 py-0.5 rounded-full bg-forest-900 text-zest font-semibold">Trial: 12h</span>
                                        </div>
                                        <div class="mt-4 text-[10px] text-forest-900/60 font-medium" x-text="['Penjualan Hari Ini', 'Pesanan Warung', 'Total Minggu Ini'][state]"></div>
                                        <div class="text-[26px] font-extrabold text-forest-900 tracking-tight leading-tight"
                                             x-text="[formatRp(salesToday), 'Rp 21.000', 'Rp 8.420.000'][state]"></div>
                                    </div>

                                    {{-- Cycling content --}}
                                    <div class="flex-1 p-4 relative">
                                        <div class="cycle relative h-full">

                                            {{-- State 1: Beranda --}}
                                            <div :class="state === 0 && 'is-active'">
                                                <div class="grid grid-cols-2 gap-2">
                                                    <div class="rounded-2xl bg-canvas p-3">
                                                        <div class="text-[9px] text-forest-900/50 font-medium">Transaksi</div>
                                                        <div class="text-lg font-bold mt-0.5" x-text="txCount"></div>
                                                    </div>
                                                    <div class="rounded-2xl bg-amber-50 p-3">
                                                        <div class="text-[9px] text-amber-700 font-medium">Stok Menipis</div>
                                                        <div class="text-lg font-bold mt-0.5">4</div>
                                                    </div>
                                                </div>
                                                <div class="mt-3 text-[10px] text-forest-900/50 font-semibold">Barang Laris</div>
                                                <div class="mt-2 space-y-1.5 text-[11px]">
                                                    @foreach([['Indomie Goreng', 42], ['Teh Pucuk 350ml', 31], ['Aqua 600ml', 28]] as $b)
                                                        <div class="flex items-center justify-between rounded-xl border border-forest-900/5 px-3 py-2">
                                                            <span class="font-medium">{{ $b[0] }}</span>
                                                            <span class="text-[10px] px-1.5 rounded-md bg-zest-soft text-forest-800 font-semibold">{{ $b[1] }}</span>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>

                                            {{-- State 2: Kasir warung (F&B) --}}
                                            <div :class="state === 1 && 'is-active'">
                                                <div class="flex gap-1.5">
                                                    <span class="px-2 py-1 rounded-full bg-forest-900 text-white text-[9px] font-semibold">Makan di sini</span>
                                                    <span class="px-2 py-1 rounded-full bg-canvas text-[9px] font-semibold text-forest-900/60">Meja 3</span>
                                                </div>
                                                <div class="mt-3 space-y-1.5">
                                                    @foreach([['Mie Ayam', '+ Level 3, Bakso', 'Rp 15.000'], ['Es Teh Manis', '', 'Rp 4.000'], ['Kerupuk', '', 'Rp 2.000']] as $c)
                                                        <div class="rounded-xl border border-forest-900/5 px-3 py-2 flex justify-between items-center">
                                                            <div>
                                                                <div class="text-[11px] font-semibold">{{ $c[0] }}</div>
                                                                @if($c[1])<div class="text-[9px] text-forest-900/50">{{ $c[1] }}</div>@endif
                                                            </div>
                                                            <div class="text-[11px] font-bold">{{ $c[2] }}</div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="mt-3 grid grid-cols-[1fr_auto] gap-1.5">
                                                    <div class="h-9 rounded-full bg-forest-900 text-white text-[11px] font-semibold flex items-center justify-center">Uang pas</div>
                                                    <div class="h-9 px-3 rounded-full bg-zest text-forest-900 text-[11px] font-bold flex items-center justify-center">QRIS</div>
                                                </div>
                                            </div>

                                            {{-- State 3: Laporan --}}
                                            <div :class="state === 2 && 'is-active'">
                                                <div class="rounded-2xl bg-canvas p-3">
                                                    <div class="text-[9px] text-forest-900/50 font-medium mb-2">Penjualan per Hari</div>
                                                    <div class="flex items-end gap-1.5 h-16">
                                                        @foreach([40, 60, 35, 75, 90, 70, 100] as $h)
                                                            <div class="flex-1 rounded-t {{ $loop->last ? 'bg-forest-900' : 'bg-forest-900/20' }}" style="height: {{ $h }}%"></div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                                <div class="mt-2 rounded-2xl bg-zest-soft p-3 flex justify-between items-center">
                                                    <span class="text-[10px] text-forest-800 font-medium">Untung</span>
                                                    <span class="text-[12px] font-bold">Rp 1.890.000</span>
                                                </div>
                                                <div class="mt-2 text-[10px] text-forest-900/50 text-center">156 transaksi minggu ini</div>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Bottom nav demo --}}
                                    <div class="border-t border-forest-900/5 px-3 py-2 grid grid-cols-3 text-center text-[9px] font-medium">
                                        @foreach(['Beranda', 'Jual', 'Laporan'] as $n => $label)
                                            <button type="button" @click="state = {{ $n }}; restart()"
                                                    :class="state === {{ $n }} ? 'text-forest-900' : 'text-forest-900/35'" class="transition-colors">
                                                <span class="block mx-auto mb-1 h-1 rounded-full transition-all duration-300"
                                                      :class="state === {{ $n }} ? 'w-5 bg-zest' : 'w-1 bg-forest-900/20'"></span>
                                                {{ $label }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Chip transaksi --}}
                        <div class="floaty-a hidden sm:flex absolute left-0 lg:left-2 top-[46%] z-20 items-center gap-2.5 bg-white rounded-2xl shadow-2xl shadow-black/20 px-3.5 py-2.5">
                            <div class="w-9 h-9 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6">{!! $check !!}</svg>
                            </div>
                            <div>
                                <div class="text-[10px] text-forest-900/50">Transaksi baru</div>
                                <div class="text-[13px] font-bold">+Rp 18.500</div>
                            </div>
                        </div>

                        {{-- Kartu lime kanan bawah --}}
                        <div class="floaty-b absolute right-0 sm:right-4 bottom-10 z-20 rounded-3xl bg-zest text-forest-900 px-6 py-5 shadow-2xl shadow-black/25 text-center">
                            <div class="text-[34px] font-extrabold leading-none">{{ \App\Support\PlanLimits::trialDays() }}<span class="text-xl"> hari</span></div>
                            <div class="mt-1.5 text-[11px] font-medium">Coba gratis<br>semua fitur</div>
                        </div>
                    </div>
                </div>

                {{-- Strip highlight (setengah di atas gradient) --}}
                <div class="relative mt-14 md:mt-6 pb-16 grid lg:grid-cols-[300px_1fr] gap-4">
                    <a href="#cara-kerja" class="reveal group relative overflow-hidden rounded-[28px] bg-forest-700 p-6 min-h-[180px] flex flex-col justify-end text-white">
                        <div class="absolute inset-0 dot-pattern"></div>
                        <div class="absolute -top-10 -right-10 w-40 h-40 rounded-full bg-zest/25 blur-2xl group-hover:bg-zest/40 transition"></div>
                        <div class="absolute top-6 left-6 w-11 h-11 rounded-2xl bg-white/10 backdrop-blur flex items-center justify-center">
                            <x-icon name="clock" class="w-5 h-5 text-zest" stroke="2" />
                        </div>
                        <div class="relative">
                            <div class="text-lg font-bold">Bagaimana caranya?</div>
                            <div class="mt-1 text-xs text-white/70 flex items-center gap-1.5 group-hover:text-zest transition">
                                Kurang dari 5 menit sampai jualan
                                <svg class="w-3.5 h-3.5 group-hover:translate-x-1 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                            </div>
                        </div>
                    </a>

                    <div class="reveal reveal-1 rounded-[28px] bg-forest-900 p-3 grid sm:grid-cols-3 gap-2 shadow-2xl shadow-forest-900/20">
                        @foreach([
                            ['cart', 'Kasir Cepat', 'Scan barcode di toko, tap menu di warung. Struk langsung jadi.'],
                            ['package', 'Stok & Menu Rapi', 'Stok barang turun sendiri; menu warung lengkap dengan topping & level.'],
                            ['chart', 'Untung Jelas', 'Penjualan & estimasi untung harian, sekali lihat.'],
                        ] as $i => $h)
                            <div class="rounded-[22px] p-5 transition-colors hover:bg-white/5 {{ $i === 0 ? 'bg-white/5' : '' }} {{ $i > 0 ? 'sm:border-l sm:border-white/5 sm:rounded-l-none' : '' }}">
                                <div class="w-11 h-11 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                    <x-icon :name="$h[0]" class="w-[22px] h-[22px]" />
                                </div>
                                <div class="mt-4 text-white font-bold text-[17px]">{{ $h[1] }}</div>
                                <div class="mt-1.5 text-[13px] text-white/60 leading-relaxed">{{ $h[2] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== MARQUEE jenis usaha ===== --}}
        <section class="marquee relative overflow-hidden py-6 border-y border-forest-900/5 bg-white/60" aria-label="Cocok untuk berbagai usaha">
            <div class="absolute inset-y-0 left-0 w-24 bg-gradient-to-r from-canvas to-transparent z-10 pointer-events-none"></div>
            <div class="absolute inset-y-0 right-0 w-24 bg-gradient-to-l from-canvas to-transparent z-10 pointer-events-none"></div>
            <div class="marquee-track flex w-max gap-3">
                @for($r = 0; $r < 2; $r++)
                    @foreach([['store', 'Toko Madura'], ['soup', 'Seblak prasmanan'], ['package', 'Toko sembako'], ['utensils', 'Mie ayam & bakso'], ['flame', 'Ayam geprek'], ['stores', 'Warung kelontong'], ['receipt', 'Kedai kopi'], ['cart', 'Minimarket kecil']] as [$ic, $label])
                        <span class="shrink-0 inline-flex items-center gap-2.5 h-12 px-5 rounded-full bg-white border border-forest-900/5 text-[15px] font-semibold text-forest-900/70" @if($r) aria-hidden="true" @endif>
                            <x-icon :name="$ic" class="w-5 h-5 text-forest-700" />
                            {{ $label }}
                        </span>
                    @endforeach
                @endfor
            </div>
        </section>

        {{-- ===== UNTUK SIAPA: toko vs warung ===== --}}
        <section id="untuk-siapa" class="px-5 pt-20 md:pt-24">
            <div class="max-w-6xl mx-auto">
                <div class="text-center max-w-2xl mx-auto">
                    <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Untuk Siapa</span>
                    <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Satu aplikasi, dua jenis usaha</h2>
                    <p class="reveal reveal-2 mt-4 text-forest-900/60">Pilih saat daftar. Menu, istilah, dan alur kasir menyesuaikan usaha Anda.</p>
                </div>

                <div class="mt-12 grid lg:grid-cols-2 gap-5">
                    {{-- Toko --}}
                    <div data-tilt class="relative reveal reveal-1 rounded-[32px] bg-white border border-forest-900/5 p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-center gap-4">
                            <span class="w-14 h-14 rounded-2xl bg-sky-100 text-sky-800 flex items-center justify-center">
                                <x-icon name="store" class="w-7 h-7" />
                            </span>
                            <div>
                                <div class="text-[22px] font-bold leading-tight">Toko & Kelontong</div>
                                <div class="text-[13px] text-forest-900/55">Toko Madura, sembako, minimarket kecil</div>
                            </div>
                        </div>

                        {{-- Mini mock: daftar stok --}}
                        <div class="mt-6 rounded-2xl bg-canvas p-4">
                            <div class="flex items-center justify-between text-[11px] font-semibold text-forest-900/50">
                                <span>Stok barang</span><span>Hari ini</span>
                            </div>
                            <div class="mt-2 space-y-1.5">
                                @foreach([['Indomie Goreng', '48 pcs', ''], ['Gula 1kg', '3 pcs', 'Menipis'], ['Aqua 600ml', '0 pcs', 'Habis']] as [$n, $q, $tag])
                                    <div class="flex items-center justify-between rounded-xl bg-white px-3 py-2 text-[13px]">
                                        <span class="font-medium">{{ $n }}</span>
                                        <span class="flex items-center gap-2">
                                            @if($tag)
                                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded {{ $tag === 'Habis' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700' }}">{{ $tag }}</span>
                                            @endif
                                            <span class="text-forest-900/60">{{ $q }}</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <ul class="mt-6 space-y-2.5 flex-1">
                            @foreach(['Scan barcode, stok berkurang otomatis', 'Peringatan stok menipis & barang mau expired', 'Pembelian ke supplier & stok opname', 'Catat hutang pelanggan (bon)', 'Bayar tunai, QRIS, transfer, atau kartu'] as $item)
                                <li class="flex items-start gap-2.5 text-[14px]">
                                    <span class="mt-0.5 w-5 h-5 shrink-0 rounded-full bg-zest-soft text-forest-800 flex items-center justify-center">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2">{!! $check !!}</svg>
                                    </span>
                                    {{ $item }}
                                </li>
                            @endforeach
                        </ul>

                        <a href="{{ route('register', ['usaha' => 'retail']) }}" class="group tap mt-8 h-12 pl-6 pr-1.5 rounded-full bg-forest-900 hover:bg-forest-800 text-white text-sm font-semibold justify-between gap-3 transition">
                            Daftar sebagai Toko
                            <span class="w-9 h-9 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                            </span>
                        </a>
                    </div>

                    {{-- Warung --}}
                    <div data-tilt class="reveal reveal-2 relative overflow-hidden rounded-[32px] bg-forest-900 text-white p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div class="absolute inset-0 dot-pattern opacity-60"></div>
                        <div class="absolute -top-20 -right-20 w-64 h-64 rounded-full bg-zest/15 blur-3xl"></div>

                        <div class="relative flex items-center gap-4">
                            <span class="w-14 h-14 rounded-2xl bg-zest text-forest-900 flex items-center justify-center">
                                <x-icon name="soup" class="w-7 h-7" />
                            </span>
                            <div>
                                <div class="text-[22px] font-bold leading-tight">Warung Makan & Minuman</div>
                                <div class="text-[13px] text-white/55">Seblak, mie ayam, bakso, geprek, es teh & kopi</div>
                            </div>
                        </div>

                        {{-- Mini mock: pesanan dengan pilihan + mangkuk --}}
                        <div class="relative mt-6 rounded-2xl bg-white/5 border border-white/10 p-4">
                            <div class="flex items-center justify-between text-[11px] font-semibold text-white/50">
                                <span>Pesanan · Meja 3</span>
                                <span class="px-2 py-0.5 rounded-full bg-amber-400 text-forest-900">Mangkuk 1</span>
                            </div>
                            <div class="mt-2 space-y-1.5">
                                @foreach([['Racikan Seblak', 'Level 3 · Kuah kental', 'Rp 5.000'], ['Bakso Ikan × 2', '', 'Rp 4.000'], ['Kerupuk Mawar × 3', '', 'Rp 3.000']] as [$n, $sub, $p])
                                    <div class="flex items-center justify-between rounded-xl bg-white/5 px-3 py-2 text-[13px]">
                                        <span>
                                            <span class="block font-medium">{{ $n }}</span>
                                            @if($sub)<span class="block text-[11px] text-white/50">{{ $sub }}</span>@endif
                                        </span>
                                        <span class="text-white/80">{{ $p }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <ul class="relative mt-6 space-y-2.5 flex-1">
                            @foreach(['Topping, level pedas & kuah dengan harga tambahan', 'Mode prasmanan: tap topping per mangkuk', 'Denah meja, kursi & reservasi tamu', 'Belanja bahan, gudang & HPP menu otomatis', 'Bayar QRIS, struk via WhatsApp'] as $item)
                                <li class="flex items-start gap-2.5 text-[14px] text-white/85">
                                    <span class="mt-0.5 w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2">{!! $check !!}</svg>
                                    </span>
                                    {{ $item }}
                                </li>
                            @endforeach
                        </ul>

                        <a href="{{ route('register', ['usaha' => 'fnb']) }}" class="relative group tap mt-8 h-12 pl-6 pr-1.5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold justify-between gap-3 transition">
                            Daftar sebagai Warung
                            <span class="w-9 h-9 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                            </span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== MASALAH (gaya "About") ===== --}}
        <section class="px-5 py-20 md:py-24">
            <div class="max-w-6xl mx-auto grid md:grid-cols-2 gap-12 items-center">

                {{-- Visual: buku tulis vs Tosellba --}}
                <div class="reveal relative">
                    <div class="relative overflow-hidden rounded-[32px] bg-forest-900 aspect-[5/4] p-8">
                        <div class="absolute inset-0 dot-pattern"></div>
                        <div class="absolute -bottom-16 -left-16 w-64 h-64 rounded-full bg-zest/20 blur-3xl"></div>

                        {{-- Halaman buku tulis --}}
                        <div class="absolute left-[8%] top-[12%] w-[52%] rotate-[-6deg] rounded-2xl bg-[#fbf8ef] p-5 shadow-2xl shadow-black/30"
                             style="background-image: repeating-linear-gradient(180deg, transparent 0 22px, rgba(37,99,235,.12) 22px 23px);">
                            <div class="text-[11px] font-semibold text-forest-900/70">Catatan 14/10</div>
                            <div class="mt-3 space-y-[7px] text-[12px] text-forest-900/70 italic">
                                <div class="line-through decoration-rose-500/70">Indomie sisa 3? 5?</div>
                                <div class="line-through decoration-rose-500/70">Kopi — lupa catat</div>
                                <div class="line-through decoration-rose-500/70">Bon Bu Siti ±20rb</div>
                                <div class="line-through decoration-rose-500/70">Untung kira-kira…</div>
                            </div>
                        </div>

                        {{-- Kartu Tosellba --}}
                        <div class="absolute right-[7%] bottom-[10%] w-[54%] rotate-[4deg] rounded-2xl bg-white p-5 shadow-2xl shadow-black/30">
                            <div class="flex items-center justify-between">
                                <div class="text-[11px] font-bold">Stok hari ini</div>
                                <span class="text-[9px] px-2 py-0.5 rounded-full bg-zest text-forest-900 font-bold">Otomatis</span>
                            </div>
                            <div class="mt-3 space-y-2 text-[11px]">
                                @foreach([['Indomie Goreng', '48 pcs'], ['Kopi Kapal Api', '22 pcs'], ['Gula 1kg', '3 pcs']] as $st)
                                    <div class="flex justify-between">
                                        <span class="text-forest-900/70">{{ $st[0] }}</span>
                                        <span class="font-bold {{ $loop->last ? 'text-amber-600' : '' }}">{{ $st[1] }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-3 pt-3 border-t border-forest-900/5 flex justify-between text-[11px]">
                                <span class="text-forest-900/60">Untung</span>
                                <span class="font-bold">Rp 412.000</span>
                            </div>
                        </div>
                    </div>

                    <div class="hidden sm:flex absolute -bottom-6 -right-4 md:-right-6 items-center gap-3 rounded-2xl bg-zest px-5 py-4 shadow-xl">
                        <div class="text-2xl font-extrabold">&lt;1</div>
                        <div class="text-[11px] font-semibold leading-tight">menit<br>setup toko</div>
                    </div>
                </div>

                {{-- Teks --}}
                <div>
                    <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Masalah yang biasa</span>
                    <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">
                        Buku catatan usaha bocor di mana-mana?
                    </h2>
                    <p class="reveal reveal-2 mt-4 text-forest-900/60 leading-relaxed">Catatan tercecer, stok hilang nggak ketahuan, kasir baru bingung di hari pertama. Tosellba menyelesaikan ini.</p>

                    <div class="mt-8 space-y-6">
                        @foreach([
                            ['notebook', 'Catat di buku, kelewat satu', 'Habis ramai, lupa nulis. Sore harinya stok ngambang—nggak tahu sisa berapa.'],
                            ['chart', 'Untung gak ketahuan jelas', 'Modal masuk, uang keluar. Akhirnya cuma "kira-kira".'],
                            ['users', 'Kasir baru butuh seminggu belajar', 'Anaknya bantu sebentar pun bingung. Akhirnya yang jaga harus owner sendiri.'],
                        ] as $i => $p)
                            <div class="reveal reveal-{{ $i + 2 }} flex gap-4">
                                <div class="w-12 h-12 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                    <x-icon :name="$p[0]" class="w-[22px] h-[22px]" />
                                </div>
                                <div>
                                    <div class="font-bold text-[17px]">{{ $p[1] }}</div>
                                    <div class="mt-1 text-sm text-forest-900/60 leading-relaxed">{{ $p[2] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="reveal reveal-5 mt-9 rounded-full bg-forest-900 p-1.5 pl-5 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-2.5 text-[13px] text-white/85 leading-snug">
                            <span class="w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2">{!! $check !!}</svg>
                            </span>
                            Pindah dari buku tulis, cukup 5 menit.
                        </div>
                        <a href="{{ route('register') }}" class="tap h-10 px-5 shrink-0 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold transition">Coba Gratis</a>
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== BEDANYA: hal yang jarang ada di aplikasi kasir lain ===== --}}
        @php $bedaPrice = \App\Support\PlanLimits::pricing('lengkap')['price']; @endphp
        <section id="beda" class="relative scroll-mt-24 px-5 pb-20 md:pb-24">
            <div class="max-w-6xl mx-auto">
                <div class="md:flex md:items-end md:justify-between gap-10">
                    <div class="max-w-2xl">
                        <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Bedanya Tosellba</span>
                        <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Dibuat untuk warung &amp; toko kecil, bukan restoran besar</h2>
                    </div>
                    <p class="reveal reveal-2 mt-4 md:mt-0 max-w-sm text-forest-900/60 leading-relaxed">Tosellba dimulai dari warung seblak dan toko kelontong. Yang diutamakan: hal yang sehari-hari bikin repot di sana.</p>
                </div>

                <div class="mt-12 grid md:grid-cols-2 gap-4">

                    {{-- 1. Offline --}}
                    <div data-tilt class="reveal fx-card relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div aria-hidden="true" class="absolute inset-0 dot-pattern opacity-40 pointer-events-none"></div>
                        <div aria-hidden="true" class="absolute -top-24 -right-16 w-72 h-72 rounded-full bg-zest/15 blur-3xl pointer-events-none"></div>
                        <div class="relative flex items-start justify-between gap-3">
                            <span class="w-12 h-12 rounded-2xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="wifi-off" class="w-6 h-6" /></span>
                            <div class="flex gap-1">{!! $bizTagDark(['warung']) !!}</div>
                        </div>
                        <h3 class="relative mt-5 text-[22px] font-bold tracking-[-0.01em]">Internet putus, tetap jualan</h3>
                        <p class="relative mt-1.5 text-[14px] text-white/60 leading-relaxed">Sinyal hilang di jam ramai? Kasir tetap jalan. Transaksi disimpan di HP lalu terkirim sendiri saat internet kembali, tanpa tercatat dua kali.</p>
                        <div class="relative mt-6 rounded-2xl bg-white/[0.06] border border-white/10 p-4">
                            <div class="flex items-center justify-between text-[12px]">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-400/15 text-amber-300 font-semibold"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span> Offline</span>
                                <span class="text-white/45">2 belum terkirim</span>
                            </div>
                            <div class="mt-3 space-y-2 text-[13px]">
                                @foreach([['12.04', 'Mie ayam ×2', 'Rp 30.000', true], ['12.06', 'Es teh ×3', 'Rp 15.000', false], ['12.09', 'Seblak level 3', 'Rp 18.000', false]] as [$t, $item, $amt, $sent])
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="min-w-0 truncate"><b class="tabular-nums text-white/50 font-semibold mr-1.5">{{ $t }}</b>{{ $item }}</span>
                                        <span class="shrink-0 flex items-center gap-2">
                                            <b>{{ $amt }}</b>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $sent ? 'bg-zest text-forest-900' : 'bg-white/10 text-white/70' }}">{{ $sent ? 'Terkirim' : 'Di HP' }}</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- 2. Kenali barang dari kamera --}}
                    <div data-tilt class="reveal reveal-1 fx-card relative overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-12 h-12 rounded-2xl bg-canvas text-forest-800 flex items-center justify-center"><x-icon name="camera" class="w-6 h-6" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko']) !!}</div>
                        </div>
                        <h3 class="mt-5 text-[22px] font-bold tracking-[-0.01em]">Barang tanpa barcode? Arahkan kamera</h3>
                        <p class="mt-1.5 text-[14px] text-forest-900/60 leading-relaxed">Ajari kamera mengenali gorengan, rokok ketengan, atau barang curah. Kasir tinggal arahkan HP dan pilih tebakan yang benar. Foto barang tidak diunggah.</p>
                        <div class="mt-6 flex items-center gap-4">
                            <div class="relative w-28 h-28 shrink-0 rounded-2xl bg-gradient-to-br from-amber-100 to-amber-200 overflow-hidden">
                                <span class="absolute inset-0 flex items-center justify-center text-[30px] font-extrabold text-amber-800" aria-hidden="true">PI</span>
                                @foreach(['top-2 left-2 border-t-2 border-l-2 rounded-tl-lg', 'top-2 right-2 border-t-2 border-r-2 rounded-tr-lg', 'bottom-2 left-2 border-b-2 border-l-2 rounded-bl-lg', 'bottom-2 right-2 border-b-2 border-r-2 rounded-br-lg'] as $corner)
                                    <span class="absolute w-5 h-5 border-forest-900 {{ $corner }}"></span>
                                @endforeach
                                <span class="absolute inset-x-3 h-0.5 bg-zest shadow-[0_0_12px_2px_rgba(205,240,101,0.9)] scan-line"></span>
                            </div>
                            <div class="min-w-0 flex-1 space-y-2">
                                <div class="rounded-xl bg-canvas px-3 py-2 text-[13px] flex items-center justify-between gap-2">
                                    <span class="font-semibold truncate">Pastel isi</span><span class="text-[11px] font-bold text-forest-700">92%</span>
                                </div>
                                <div class="rounded-xl bg-canvas/60 px-3 py-2 text-[13px] flex items-center justify-between gap-2 text-forest-900/50">
                                    <span class="truncate">Risoles</span><span class="text-[11px] font-bold">61%</span>
                                </div>
                                <div class="h-9 rounded-full bg-forest-900 text-white text-[12px] font-semibold flex items-center justify-center">Masuk keranjang</div>
                            </div>
                        </div>
                    </div>

                    {{-- 3. Prasmanan --}}
                    <div data-tilt class="reveal fx-card relative overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-12 h-12 rounded-2xl bg-canvas text-forest-800 flex items-center justify-center"><x-icon name="soup" class="w-6 h-6" /></span>
                            <div class="flex gap-1">{!! $bizTag(['warung']) !!}</div>
                        </div>
                        <h3 class="mt-5 text-[22px] font-bold tracking-[-0.01em]">Prasmanan tanpa hitung manual</h3>
                        <p class="mt-1.5 text-[14px] text-forest-900/60 leading-relaxed">Tap topping yang diambil pembeli, pilih level dan kuah, total langsung keluar. Satu pesanan bisa beberapa mangkuk, dapur dapat rinciannya.</p>
                        <div class="mt-6 rounded-2xl bg-canvas p-4">
                            <div class="flex items-center gap-1.5 text-[11px] font-bold">
                                <span class="px-2 py-0.5 rounded-full bg-amber-400 text-forest-900">Mangkuk 1</span>
                                <span class="px-2 py-0.5 rounded-full bg-white text-forest-900/50">Mangkuk 2</span>
                                <span class="ml-auto text-forest-900/50 font-semibold">Level 3 · Kuah</span>
                            </div>
                            <div class="mt-3 grid grid-cols-3 gap-2">
                                @foreach([['Kerupuk', 2], ['Bakso', 3], ['Sosis', 1]] as [$top, $n])
                                    <div class="relative rounded-xl bg-white px-2 py-3 text-center text-[12px] font-semibold">
                                        {{ $top }}
                                        <span class="absolute -top-1.5 -right-1.5 w-5 h-5 rounded-full bg-forest-900 text-zest text-[10px] font-bold flex items-center justify-center">{{ $n }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <div class="mt-3 flex items-baseline justify-between text-[13px]">
                                <span class="text-forest-900/55">Total</span><span class="text-[18px] font-extrabold tracking-tight">Rp 18.000</span>
                            </div>
                        </div>
                    </div>

                    {{-- 4. Satu harga --}}
                    <div data-tilt class="reveal reveal-1 fx-card relative overflow-hidden rounded-[28px] bg-zest p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-12 h-12 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="layers" class="w-6 h-6" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko', 'warung']) !!}</div>
                        </div>
                        <h3 class="mt-5 text-[22px] font-bold tracking-[-0.01em]">Semua fitur, satu harga</h3>
                        <p class="mt-1.5 text-[14px] text-forest-900/70 leading-relaxed">Tidak ada paket bertingkat atau biaya tambahan per fitur. Trial habis pun kasir tetap jalan di Paket Gratis, bukan dikunci.</p>
                        <div class="mt-6 rounded-2xl bg-white/70 p-4">
                            <div class="flex items-baseline gap-1.5">
                                <span class="text-[30px] font-extrabold tracking-[-0.03em]">Rp {{ number_format($bedaPrice, 0, ',', '.') }}</span>
                                <span class="text-[13px] font-semibold text-forest-900/55">/bulan per outlet</span>
                            </div>
                            <div class="mt-3 grid sm:grid-cols-2 gap-x-3 gap-y-1.5 text-[12px] font-semibold">
                                @foreach(['Pesan dari meja (QR)', 'HPP menu otomatis', 'Harga ojol otomatis', 'Kasir tanpa batas'] as $inc)
                                    <span class="flex items-center gap-1.5">
                                        <span class="w-4 h-4 shrink-0 rounded-full bg-forest-900 text-zest flex items-center justify-center"><svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5">{!! $check !!}</svg></span>
                                        {{ $inc }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Bukti kecil --}}
                <div class="reveal mt-4 grid sm:grid-cols-3 gap-3">
                    @foreach([
                        ['phone', 'Tanpa install', 'Buka dari browser HP, bisa dipasang ke layar utama.'],
                        ['qr', 'Pembeli tanpa aplikasi', 'Scan QR di meja, pesan dari HP sendiri.'],
                        ['users', 'Kasir baru langsung bisa', 'Tombol besar, istilah sehari-hari, ada panduan di layar.'],
                    ] as [$ic, $title, $desc])
                        <div class="flex items-start gap-3.5 rounded-[20px] bg-white border border-forest-900/5 p-4">
                            <span class="w-10 h-10 shrink-0 rounded-xl bg-canvas text-forest-800 flex items-center justify-center"><x-icon :name="$ic" class="w-5 h-5" /></span>
                            <span class="min-w-0">
                                <span class="block font-bold text-[15px]">{{ $title }}</span>
                                <span class="block mt-0.5 text-[13px] text-forest-900/55 leading-snug">{{ $desc }}</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== ANGKA: panel gelap, sparkline tergambar & angka naik saat terlihat ===== --}}
        @php $sparks = ['2,20 14,15 26,17 38,9 50,11 62,3', '2,12 14,18 26,8 38,14 50,5 62,9', '2,21 14,19 26,14 38,15 50,8 62,4', '2,16 14,10 26,13 38,6 50,9 62,2']; @endphp
        <section class="px-5 pb-20 md:pb-24">
            <div class="reveal max-w-6xl mx-auto relative overflow-hidden rounded-[32px] bg-forest-900 text-white" data-spotlight>
                <div class="spotlight"></div>
                <div aria-hidden="true" class="absolute inset-0 dot-pattern opacity-50"></div>
                <div aria-hidden="true" class="absolute -bottom-32 -left-20 w-96 h-96 rounded-full bg-forest-600/40 blur-3xl"></div>
                <div class="relative grid grid-cols-2 md:grid-cols-4">
                    @foreach($stats as $i => $st)
                        <div class="st-cell group relative p-6 md:p-8 border-white/10 {{ $i % 2 === 0 ? 'border-r' : '' }} {{ $loop->last ? 'md:border-r-0' : 'md:border-r' }} {{ $i < 2 ? 'border-b md:border-b-0' : '' }}" style="--i: {{ $i }}">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[11px] font-bold tracking-[0.2em] text-white/30">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                <svg aria-hidden="true" class="w-16 h-6 text-zest" viewBox="0 0 64 24" fill="none">
                                    <polyline class="st-spark" pathLength="1" points="{{ $sparks[$i % 4] }}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                                </svg>
                            </div>
                            <div class="mt-6 text-[40px] md:text-[56px] font-extrabold leading-none tracking-[-0.03em] whitespace-nowrap">
                                <span data-count="{{ (int) $st['value'] }}">{{ number_format((int) $st['value'], 0, ',', '.') }}</span><span class="text-[22px] md:text-[28px] text-zest ml-1 align-top">{{ $st['suffix'] }}</span>
                            </div>
                            <p class="mt-3 text-[13px] text-white/55 leading-relaxed max-w-[220px]">{{ $st['label'] }}</p>
                            <span aria-hidden="true" class="absolute left-6 right-6 md:left-8 md:right-8 bottom-0 h-[3px] rounded-full bg-zest origin-left scale-x-0 group-hover:scale-x-100 transition-transform duration-500 ease-[cubic-bezier(.22,1,.36,1)]"></span>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- ===== CARA KERJA: garis penghubung tergambar saat terlihat + mini demo tiap langkah ===== --}}
        <section id="cara-kerja" class="px-5 py-20 md:py-24 bg-white">
            <div class="max-w-6xl mx-auto">
                <div class="md:flex md:items-end md:justify-between gap-10">
                    <div class="max-w-xl">
                        <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Cara Kerja</span>
                        <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">3 langkah, langsung jualan</h2>
                    </div>
                    <div class="reveal reveal-2 mt-5 md:mt-0 max-w-sm">
                        <p class="text-forest-900/60 leading-relaxed">Dari daftar sampai transaksi pertama—rata-rata kurang dari 5 menit.</p>
                    </div>
                </div>

                <div class="fx-card relative mt-12 md:mt-14">
                    {{-- Garis penghubung desktop; di HP tiap langkah punya potongan garis sendiri --}}
                    <div aria-hidden="true" class="hidden md:block absolute top-6 left-[16.66%] right-[16.66%] h-[3px] -mt-px rounded-full bg-forest-900/[0.07] overflow-hidden">
                        <div class="ck-line h-full rounded-full bg-gradient-to-r from-zest to-forest-700 origin-left"></div>
                    </div>

                    <div class="grid md:grid-cols-3 gap-6">
                        @foreach([
                            ['01', 'Daftar gratis', 'Cuma butuh email & nomor HP. Tidak ada kartu kredit, tidak ada form panjang.'],
                            ['02', 'Pilih jenis usaha', 'Toko atau warung makan. Toko bisa import barang dari Excel; warung bisa atur level pedas & topping.'],
                            ['03', 'Mulai jualan', 'Buka menu Jual: scan barang atau tap menu, terima bayar, kirim struk. Selesai.'],
                        ] as $i => $step)
                            <div class="reveal reveal-{{ $i + 1 }} relative flex md:flex-col gap-4 md:gap-0">
                                @unless($loop->last)
                                    <div aria-hidden="true" class="md:hidden absolute left-[22.5px] top-12 -bottom-6 w-[3px] bg-forest-900/[0.07] overflow-hidden">
                                        <div class="ck-line-v w-full h-full bg-gradient-to-b from-zest to-forest-700 origin-top" style="--i: {{ $i }}"></div>
                                    </div>
                                @endunless
                                <div class="md:flex md:justify-center shrink-0">
                                    <span class="ck-dot relative z-10 w-12 h-12 rounded-full bg-white border-[3px] border-forest-900/10 text-forest-900/40 flex items-center justify-center text-sm font-extrabold tabular-nums" style="--i: {{ $i }}">{{ $step[0] }}</span>
                                </div>
                                <div class="lift group flex-1 min-w-0 md:mt-6 rounded-[28px] bg-canvas p-2">
                                    <div class="relative overflow-hidden rounded-[22px] bg-forest-900 h-48 flex items-center justify-center">
                                        <div class="absolute inset-0 dot-pattern opacity-70"></div>
                                        <div class="absolute -top-12 -right-12 w-40 h-40 rounded-full bg-zest/15 blur-2xl group-hover:bg-zest/30 transition"></div>

                                        @if($i === 0)
                                            {{-- Form daftar terisi sendiri --}}
                                            <div class="ck-loop relative w-[78%] max-w-[230px] rounded-2xl bg-white p-3 text-[10px] shadow-xl shadow-black/20">
                                                <div class="font-semibold text-forest-900/50">Email</div>
                                                <div class="mt-1 h-7 rounded-lg bg-canvas px-2 flex items-center font-mono text-[11px] text-forest-900"><span class="ck-type ck-type-1">warung@bunda.id</span></div>
                                                <div class="mt-2 font-semibold text-forest-900/50">No. HP</div>
                                                <div class="mt-1 h-7 rounded-lg bg-canvas px-2 flex items-center font-mono text-[11px] text-forest-900"><span class="ck-type ck-type-2">0812 3456 7890</span></div>
                                                <div class="ck-btn relative mt-3 h-8 rounded-full text-[11px] font-bold overflow-hidden">
                                                    <span class="ck-out absolute inset-0 flex items-center justify-center">Daftar gratis</span>
                                                    <span class="ck-in absolute inset-0 flex items-center justify-center gap-1">
                                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">{!! $check !!}</svg> Akun siap
                                                    </span>
                                                </div>
                                            </div>
                                        @elseif($i === 1)
                                            {{-- Kursor memilih toko lalu warung --}}
                                            <div class="relative w-[84%] max-w-[260px]">
                                                <div class="grid grid-cols-2 gap-2.5">
                                                    @foreach([['ck-pick-a', 'store', 'Toko'], ['ck-pick-b', 'soup', 'Warung']] as [$cls, $ic, $lbl])
                                                        <div class="{{ $cls }} rounded-2xl border p-3 flex flex-col items-center gap-1.5 text-[12px] font-bold">
                                                            <x-icon :name="$ic" class="w-6 h-6" />{{ $lbl }}
                                                        </div>
                                                    @endforeach
                                                </div>
                                                <div class="relative mt-3 h-4 text-center text-[11px] text-white/60">
                                                    <span class="ck-cap-a absolute inset-0">Barang · Stok · Barcode</span>
                                                    <span class="ck-cap-b absolute inset-0">Menu · Meja · Dapur</span>
                                                </div>
                                                <svg class="ck-cursor absolute w-5 h-5 -ml-1 -mt-1 drop-shadow-lg" viewBox="0 0 24 24"><path d="M4 3l15 7-6.5 2L10 19z" fill="#fff" stroke="#0c2629" stroke-width="1.6" stroke-linejoin="round"/></svg>
                                            </div>
                                        @else
                                            {{-- Transaksi pertama lunas --}}
                                            <div class="ck-loop relative flex flex-col items-center">
                                                <svg class="w-16 h-16 -rotate-90" viewBox="0 0 60 60">
                                                    <circle cx="30" cy="30" r="26" fill="none" stroke="rgba(255,255,255,.1)" stroke-width="4"/>
                                                    <circle class="ck-ring" cx="30" cy="30" r="26" fill="none" stroke="#cdf065" stroke-width="4" stroke-linecap="round" stroke-dasharray="164"/>
                                                </svg>
                                                <svg class="absolute top-0 w-16 h-16 p-[18px] text-zest" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path class="ck-tick" d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="22"/></svg>
                                                <div class="ck-amount mt-2.5 text-white font-extrabold text-[18px] leading-none">Rp 25.000</div>
                                                <div class="ck-amount mt-1 text-[11px] text-white/50">Transaksi pertama · Lunas</div>
                                                <div class="ck-chip mt-3 inline-flex items-center gap-1.5 rounded-full bg-white/10 border border-white/10 px-2.5 py-1 text-[10px] font-semibold text-white/80">
                                                    <x-icon name="message" class="w-3.5 h-3.5 text-zest" /> Struk terkirim ke WhatsApp
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="p-5">
                                        <div class="font-bold text-lg">{{ $step[1] }}</div>
                                        <div class="mt-1.5 text-sm text-forest-900/60 leading-relaxed">{{ $step[2] }}</div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== FITUR: bento hidup + daftar lengkap ===== --}}
        <section id="fitur" class="relative px-5 py-20 md:py-24 overflow-hidden">
            <div aria-hidden="true" class="pointer-events-none absolute -top-40 left-1/2 -translate-x-1/2 w-[900px] h-[500px] rounded-full bg-zest/10 blur-3xl"></div>
            <div class="relative max-w-6xl mx-auto">
                <div class="md:flex md:items-end md:justify-between gap-10">
                    <div class="max-w-xl">
                        <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Fitur</span>
                        <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Semua yang usaha Anda butuhkan</h2>
                    </div>
                    <div class="reveal reveal-2 mt-5 md:mt-0 max-w-sm">
                        <p class="text-forest-900/60 leading-relaxed">Tidak kelebihan, tidak kurang. Fitur menyesuaikan jenis usaha yang Anda pilih saat daftar.</p>
                        <a href="{{ route('register') }}" class="tap mt-5 h-11 px-5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-sm font-semibold gap-2 transition">
                            Coba Semua Fitur
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                        </a>
                    </div>
                </div>


                {{-- ===== Bento: 8 sorotan dengan mini demo bergerak (jalan saat terlihat) ===== --}}
                <div class="mt-12 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4">

                    {{-- 1. Kasir & mode kasir --}}
                    <div data-tilt class="reveal fx-card relative sm:col-span-2 lg:col-span-4 lg:row-span-2 overflow-hidden rounded-[28px] bg-forest-900 text-white p-6 md:p-8 flex flex-col">
                        <span class="glare"></span>
                        <div aria-hidden="true" class="absolute inset-0 dot-pattern opacity-40 pointer-events-none"></div>
                        <div aria-hidden="true" class="absolute -top-24 -right-16 w-72 h-72 rounded-full bg-zest/15 blur-3xl pointer-events-none"></div>
                        <div class="relative flex items-start justify-between gap-3">
                            <span class="w-12 h-12 rounded-2xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="zap" class="w-6 h-6" /></span>
                            <div class="flex gap-1">{!! $bizTagDark(['toko', 'warung']) !!}</div>
                        </div>
                        <h3 class="relative mt-5 text-[24px] md:text-[28px] font-bold leading-tight tracking-[-0.02em]">Kasir cepat, layar fokus</h3>
                        <p class="relative mt-2 max-w-md text-[14px] text-white/60 leading-relaxed">Scan atau tap, terima bayar, selesai. Akun kasir langsung masuk layar khusus transaksi: kartu barang bisa diperbesar, timer shift berjalan, hanya aktif di satu perangkat.</p>

                        {{-- Mini kasir --}}
                        <div class="relative mt-6 flex-1 grid grid-cols-[1.15fr_1fr] gap-3 min-h-[220px]">
                            <div class="flex flex-col gap-2.5 min-w-0">
                                <div class="h-9 shrink-0 rounded-xl bg-white/[0.06] border border-white/10 flex items-center gap-2 px-3 text-[12px] text-white/45">
                                    <x-icon name="search" class="w-4 h-4 shrink-0" /><span class="truncate">Cari atau scan barcode</span>
                                    <x-icon name="barcode" class="w-4 h-4 ml-auto shrink-0 text-zest" />
                                </div>
                                <div class="flex gap-1.5 text-[11px] font-semibold overflow-hidden">
                                    @foreach(['Semua', 'Mie', 'Minuman', 'Kopi', 'Roti'] as $c)
                                        <span class="shrink-0 px-2.5 py-1 rounded-full {{ $loop->first ? 'bg-zest text-forest-900' : 'bg-white/[0.06] text-white/60' }}">{{ $c }}</span>
                                    @endforeach
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    @foreach([['IG', 'bg-zest-soft text-forest-800', '.12s'], ['AQ', 'bg-sky-100 text-sky-800', '1.5s'], ['TB', 'bg-violet-100 text-violet-800', null], ['KP', 'bg-amber-100 text-amber-800', '2.88s'], ['GL', 'bg-rose-100 text-rose-800', null], ['SR', 'bg-emerald-100 text-emerald-800', null]] as [$mono, $tone, $tap])
                                        <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-2">
                                            <div class="{{ $tap ? 'fx-tap' : '' }} aspect-[16/10] rounded-xl {{ $tone }} flex items-center justify-center text-[15px] font-extrabold" @if($tap) style="--d: {{ $tap }}" @endif>{{ $mono }}</div>
                                            <div class="mt-1.5 h-1.5 w-3/4 rounded-full bg-white/15"></div>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="mt-auto flex flex-wrap gap-1.5 text-[11px] font-semibold text-white/70">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/[0.06] border border-white/10"><span class="live-dot w-1.5 h-1.5 rounded-full bg-zest"></span>Shift 02:14</span>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/[0.06] border border-white/10"><x-icon name="lock" class="w-3 h-3" />1 perangkat</span>
                                </div>
                            </div>
                            <div class="rounded-2xl bg-white text-forest-900 p-3.5 flex flex-col">
                                <div class="flex items-center justify-between text-[12px] font-bold">Pesanan <span class="fx-live w-2 h-2 rounded-full bg-emerald-500"></span></div>
                                <ul class="mt-2 space-y-1.5 text-[12px]">
                                    @foreach([['Indomie Goreng', '3.500'], ['Aqua 600 ml', '4.000'], ['Kopi Kapal Api', '2.000']] as [$n, $p])
                                        <li class="fx-row flex justify-between gap-2 rounded-lg bg-canvas px-2 py-1.5"><span class="truncate">{{ $n }}</span><b>{{ $p }}</b></li>
                                    @endforeach
                                </ul>
                                <div class="mt-auto pt-2 border-t border-dashed border-forest-900/15 flex items-baseline justify-between">
                                    <span class="text-[11px] text-forest-900/55">Total</span>
                                    <span class="relative h-6 w-24 text-right font-extrabold text-[17px]">
                                        @foreach(['Rp 3.500', 'Rp 7.500', 'Rp 9.500'] as $t)<span class="fx-total absolute right-0">{{ $t }}</span>@endforeach
                                    </span>
                                </div>
                                <div class="fx-paid mt-2 h-8 rounded-full bg-forest-900 text-zest text-[12px] font-bold flex items-center justify-center gap-1.5 whitespace-nowrap">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">{!! $check !!}</svg> Lunas<span class="hidden sm:inline"> · kembali Rp 500</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 2. Metode bayar --}}
                    <div data-tilt class="reveal reveal-1 fx-card relative lg:col-span-2 overflow-hidden rounded-[28px] bg-zest text-forest-900 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="card" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko', 'warung']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">QRIS, transfer & kartu</h3>
                        <p class="mt-1 text-[13px] text-forest-900/65 leading-relaxed">Atur sendiri cara bayar. Rekening tampil di kasir, tinggal salin.</p>
                        <div class="mt-4 relative grid grid-cols-4 gap-0 p-1 rounded-full bg-forest-900/10 text-[10px] font-bold">
                            <span class="fx-pill absolute top-1 bottom-1 left-1 w-[calc(25%-2px)] rounded-full bg-forest-900"></span>
                            @foreach(['Tunai', 'QRIS', 'TF', 'Kartu'] as $i => $m)
                                <span class="fx-pl-{{ $i + 1 }} relative z-10 h-7 flex items-center justify-center">{{ $m }}</span>
                            @endforeach
                        </div>
                        <div class="mt-3 relative mx-auto w-24 h-24 rounded-2xl bg-white p-2 overflow-hidden">
                            <x-icon name="qr" class="w-full h-full text-forest-900" stroke="1.6" />
                            <span class="fx-scan absolute inset-x-1 h-0.5 rounded-full bg-emerald-500 shadow-[0_0_8px_2px_rgba(16,185,129,.6)]"></span>
                        </div>
                    </div>

                    {{-- 3. Struk --}}
                    <div data-tilt class="reveal reveal-2 fx-card relative lg:col-span-2 overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="receipt" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko', 'warung']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">Struk sesuai toko</h3>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">Printer 58/80 mm dengan logo & QR Instagram, atau kirim lewat WhatsApp.</p>
                        <div class="mt-4 mx-auto w-36">
                            {{-- Kertas di depan badan printer dan terpotong tepat di tengah celah (h-6 / 2 = -mt-3), jadi tampak keluar dari celah --}}
                            <div class="h-6 rounded-lg bg-gradient-to-b from-slate-100 to-slate-300 shadow-md flex items-center justify-center"><span class="w-[88%] h-2 rounded-full bg-forest-950"></span></div>
                            <div class="relative z-10 -mt-3 mx-auto w-[78%] h-36 overflow-hidden">
                                <span class="absolute inset-x-0 top-0 z-10 h-3 bg-gradient-to-b from-forest-950/60 via-forest-950/15 to-transparent pointer-events-none"></span>
                                <div class="fx-feed absolute inset-x-0 top-0 bg-white border border-t-0 border-forest-900/10 rounded-b-md px-2 pt-5 pb-2 space-y-1 shadow-sm">
                                    <div class="mx-auto w-6 h-6 rounded-full bg-forest-900"></div>
                                    <div class="h-1 w-2/3 mx-auto rounded bg-forest-900/50"></div>
                                    <div class="border-t border-dashed border-forest-900/30"></div>
                                    @foreach([80, 60, 70] as $w)<div class="flex justify-between"><span class="h-1 rounded bg-forest-900/25" style="width: {{ $w }}%"></span><span class="h-1 w-3 rounded bg-forest-900/25"></span></div>@endforeach
                                    <div class="flex justify-between"><span class="h-1.5 w-8 rounded bg-forest-900/70"></span><span class="h-1.5 w-6 rounded bg-forest-900/70"></span></div>
                                    <div class="mx-auto w-7 h-7 rounded bg-[repeating-linear-gradient(90deg,#0c2629_0_2px,transparent_2px_4px)]"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- 4. Denah meja & reservasi --}}
                    <div data-tilt class="reveal reveal-1 fx-card relative sm:col-span-2 lg:col-span-3 overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center"><x-icon name="layers" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['warung']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">Denah meja & reservasi</h3>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">Susun letak meja & kursi per area. Kosong, dipesan, terisi kelihatan sekilas.</p>
                        <div class="mt-4 rounded-2xl bg-canvas p-4 [background-image:radial-gradient(rgba(12,38,41,.1)_1px,transparent_1px)] [background-size:14px_14px]">
                            <div class="grid grid-cols-4 gap-x-5 gap-y-6 place-items-center">
                                @foreach([[2, 0], [4, -2], [2, -4], [6, -1], [2, -3], [4, -5], [2, -0.5], [4, -2.5]] as $i => [$seats, $delay])
                                    <div class="relative py-2 px-2">
                                        <div class="absolute inset-x-2 -top-0.5 flex justify-around">@for($c = 0; $c < intdiv($seats, 2); $c++)<span class="w-2.5 h-1.5 rounded-sm bg-forest-900/20"></span>@endfor</div>
                                        <div class="fx-table {{ $seats > 4 ? 'w-[4.5rem]' : 'w-12' }} h-10 rounded-xl border-2 flex items-center justify-center text-[10px] font-bold" style="--d: {{ $delay }}s">{{ $i + 1 }}</div>
                                        <div class="absolute inset-x-2 -bottom-0.5 flex justify-around">@for($c = 0; $c < intdiv($seats, 2); $c++)<span class="w-2.5 h-1.5 rounded-sm bg-forest-900/20"></span>@endfor</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="mt-3 flex gap-3 text-[11px] text-forest-900/55">
                            <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full border border-forest-900/30"></span>Kosong</span>
                            <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-sky-400"></span>Dipesan</span>
                            <span class="flex items-center gap-1"><span class="w-2 h-2 rounded-full bg-amber-400"></span>Terisi</span>
                        </div>
                    </div>

                    {{-- 5. Belanja bahan & HPP --}}
                    <div data-tilt class="reveal reveal-2 fx-card relative sm:col-span-2 lg:col-span-3 overflow-hidden rounded-[28px] bg-forest-950 text-white p-6 flex flex-col">
                        <span class="glare"></span>
                        <div aria-hidden="true" class="absolute -bottom-24 -left-16 w-64 h-64 rounded-full bg-forest-600/40 blur-3xl pointer-events-none"></div>
                        <div class="relative flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-white/[0.08] border border-white/10 text-zest flex items-center justify-center"><x-icon name="cart" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTagDark(['warung']) !!}</div>
                        </div>
                        <h3 class="relative mt-4 text-[18px] font-bold">Belanja bahan & HPP otomatis</h3>
                        <p class="relative mt-1 text-[13px] text-white/55 leading-relaxed">Catat belanja di pasar atau pesan ke supplier. Harga per gram & HPP menu ikut harga terbaru.</p>
                        <div class="relative mt-4 space-y-2 text-[12px]">
                            <div class="rounded-2xl bg-white/[0.06] border border-white/10 p-3 flex items-center justify-between gap-3">
                                <span><span class="block font-semibold">Bawang merah · 2 × 1 kg</span><span class="text-white/45">Pasar Wonokromo</span></span>
                                <span class="text-right"><b class="block">Rp 70.000</b><span class="fx-badge inline-flex mt-0.5 px-1.5 rounded-full bg-rose-400/20 text-rose-200 text-[10px] font-bold">Rp 35/g · naik 17%</span></span>
                            </div>
                            <div class="rounded-2xl bg-zest text-forest-900 p-3 flex items-center justify-between">
                                <span class="font-semibold">HPP Nasi Goreng</span>
                                <span class="relative h-5 w-20 text-right font-extrabold text-[15px] overflow-hidden">
                                    <span class="fx-hpp-old absolute right-0">Rp 6.450</span>
                                    <span class="fx-hpp-new absolute right-0">Rp 6.800</span>
                                </span>
                            </div>
                        </div>
                    </div>

                    {{-- 6. Shift kasir --}}
                    <div data-tilt class="reveal reveal-1 fx-card relative lg:col-span-2 overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="clock" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko', 'warung']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">Shift kasir</h3>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">Modal laci dicatat. Saat tutup, selisih uang langsung kelihatan.</p>
                        <div class="mt-4 flex items-center justify-between rounded-2xl bg-forest-900 text-white px-4 py-3">
                            <span class="flex items-center gap-2 text-[12px] text-white/60"><span class="live-dot w-2 h-2 rounded-full bg-zest"></span>Shift</span>
                            <span class="font-mono text-[18px] font-bold tabular-nums flex">02:14:<span class="h-[1.4em] overflow-hidden inline-block"><span class="fx-digits block leading-[1.4em]">@for($n = 0; $n < 6; $n++)<span class="block">{{ $n }}</span>@endfor</span></span><span class="h-[1.4em] overflow-hidden inline-block"><span class="fx-digits-fast block leading-[1.4em]">@for($n = 0; $n < 10; $n++)<span class="block">{{ $n }}</span>@endfor</span></span></span>
                        </div>
                        <div class="mt-2 rounded-2xl bg-zest-soft text-forest-800 px-4 py-2.5 text-[12px] font-semibold flex justify-between"><span>Uang di laci</span><span>Pas ✓</span></div>
                    </div>

                    {{-- 7. Stok & peringatan --}}
                    <div data-tilt class="reveal reveal-2 fx-card relative lg:col-span-2 overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-sky-100 text-sky-800 flex items-center justify-center"><x-icon name="package" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['toko']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">Stok jalan sendiri</h3>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">Turun tiap terjual. Barang menipis & mau expired ketahuan duluan.</p>
                        <div class="mt-4 space-y-2.5 text-[12px]">
                            @foreach([['Indomie Goreng', 'fx-drain-slow'], ['Gula 1 kg', 'fx-drain']] as [$n, $cls])
                                <div>
                                    <div class="flex justify-between font-semibold"><span>{{ $n }}</span>@if($cls === 'fx-drain')<span class="fx-low px-1.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold">Menipis</span>@endif</div>
                                    <div class="mt-1 h-2 rounded-full bg-forest-900/[0.07] overflow-hidden"><div class="{{ $cls }} h-full rounded-full origin-left {{ $cls === 'fx-drain' ? 'bg-amber-400' : 'bg-forest-700' }}"></div></div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    {{-- 8. Gudang & hitung sisa --}}
                    <div data-tilt class="reveal reveal-3 fx-card relative sm:col-span-2 lg:col-span-2 overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-6 flex flex-col">
                        <span class="glare"></span>
                        <div class="flex items-start justify-between gap-3">
                            <span class="w-11 h-11 rounded-2xl bg-amber-100 text-amber-800 flex items-center justify-center"><x-icon name="clipboard" class="w-5 h-5" /></span>
                            <div class="flex gap-1">{!! $bizTag(['warung']) !!}</div>
                        </div>
                        <h3 class="mt-4 text-[18px] font-bold">Gudang & hitung sisa</h3>
                        <p class="mt-1 text-[13px] text-forest-900/60 leading-relaxed">Keluarkan bahan ke dapur, hitung sisa saat tutup. Susut ketahuan dalam rupiah.</p>
                        <div class="mt-4 flex items-center gap-2 text-[11px] font-semibold">
                            <span class="flex-1 rounded-2xl bg-canvas px-3 py-2.5 text-center">Gudang<span class="block text-[15px] font-extrabold">3 kg</span></span>
                            <span class="relative w-10 h-1 rounded-full bg-forest-900/10"><span class="fx-move absolute top-1/2 -mt-1.5 w-3 h-3 rounded-full bg-zest border-2 border-forest-900"></span></span>
                            <span class="flex-1 rounded-2xl bg-canvas px-3 py-2.5 text-center">Dapur<span class="block text-[15px] font-extrabold">1 kg</span></span>
                        </div>
                        <div class="mt-2 rounded-2xl bg-rose-50 text-rose-700 px-4 py-2.5 text-[12px] font-semibold flex justify-between"><span>Susut hari ini</span><span>−Rp 2.000</span></div>
                    </div>
                </div>

                {{-- ===== Fitur lainnya: filter dengan indikator bergeser ===== --}}
                @php
                    $more = [
                        ['for' => ['warung'], 'icon' => 'flame', 'title' => 'Topping, level & kuah', 'desc' => 'Pilihan menu berharga tambahan, wajib atau opsional.'],
                        ['for' => ['warung'], 'icon' => 'soup', 'title' => 'Mode prasmanan', 'desc' => 'Tap topping per mangkuk, tahan untuk mengurangi.'],
                        ['for' => ['warung'], 'icon' => 'utensils', 'title' => 'Makan di sini / bungkus', 'desc' => 'Jenis pesanan plus nama pembeli atau nomor meja.'],
                        ['for' => ['warung'], 'icon' => 'qr', 'title' => 'Pesan dari meja (QR)', 'desc' => 'Pembeli scan QR di meja dan pesan sendiri.'],
                        ['for' => ['warung'], 'icon' => 'flame', 'title' => 'Papan pesanan dapur', 'desc' => 'Menunggu, dimasak, siap. Dapur tidak ketinggalan pesanan.'],
                        ['for' => ['warung'], 'icon' => 'truck', 'title' => 'Harga ojol otomatis', 'desc' => 'Harga GoFood/GrabFood naik sendiri sesuai persen.'],
                        ['for' => ['warung'], 'icon' => 'wifi-off', 'title' => 'Tetap jalan offline', 'desc' => 'Transaksi disimpan di HP, terkirim sendiri saat internet kembali.'],
                        ['for' => ['toko'], 'icon' => 'barcode', 'title' => 'Barcode & pembelian', 'desc' => 'Scan masuk keranjang. Catat restok dan stok opname.'],
                        ['for' => ['toko'], 'icon' => 'camera', 'title' => 'Kenali barang dari kamera', 'desc' => 'Barang tanpa barcode cukup diarahkan ke kamera HP.'],
                        ['for' => ['warung'], 'icon' => 'notebook', 'title' => 'Bahan & resep', 'desc' => 'Stok bahan berkurang sendiri per porsi sesuai resep.'],
                        ['for' => ['toko'], 'icon' => 'alert', 'title' => 'Peringatan expired', 'desc' => 'Barang yang mau kedaluwarsa muncul duluan di dashboard.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'wallet', 'title' => 'Hutang pelanggan', 'desc' => 'Catat bon, cicilan dialokasi otomatis.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'truck', 'title' => 'Supplier & pesanan', 'desc' => 'Pesan ke supplier lewat WhatsApp, cek barang saat datang.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'chart', 'title' => 'Laporan harian', 'desc' => 'Penjualan, terlaris, dan rincian per metode bayar.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'users', 'title' => 'Kasir & admin', 'desc' => 'Tambah orang untuk bantu jaga, akses sesuai peran.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'undo', 'title' => 'Batalkan transaksi', 'desc' => 'Salah input? Batalkan dengan alasan, stok kembali.'],
                        ['for' => ['toko', 'warung'], 'icon' => 'stores', 'title' => 'Multi outlet', 'desc' => 'Semua cabang dari satu akun, tagihan per outlet.'],
                    ];
                @endphp
                <div class="mt-16" x-data="{
                        tab: 'semua', ind: { l: 0, w: 0 },
                        pick(t, el) { this.tab = t; this.ind = { l: el.offsetLeft, w: el.offsetWidth }; },
                     }" x-init="$nextTick(() => ind = { l: $refs.first.offsetLeft, w: $refs.first.offsetWidth })">
                    <div class="reveal flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h3 class="text-[22px] md:text-[26px] font-bold tracking-[-0.02em]">Dan masih banyak lagi</h3>
                            <p class="mt-1 text-[14px] text-forest-900/55">Pilih jenis usaha untuk melihat fitur yang relevan.</p>
                        </div>
                        <div class="relative inline-flex p-1 rounded-full bg-white border border-forest-900/5 shadow-sm">
                            <span class="absolute top-1 bottom-1 rounded-full bg-forest-900 transition-all duration-300 ease-[cubic-bezier(.22,1,.36,1)]" :style="`left: ${ind.l}px; width: ${ind.w}px`"></span>
                            @foreach(['semua' => 'Semua', 'toko' => 'Toko', 'warung' => 'Warung'] as $k => $l)
                                <button type="button" @if($loop->first) x-ref="first" @endif @click="pick('{{ $k }}', $el)"
                                        class="relative z-10 h-10 px-5 rounded-full text-[14px] font-semibold transition-colors duration-300"
                                        :class="tab === '{{ $k }}' ? 'text-white' : 'text-forest-900/55 hover:text-forest-900'">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-6 grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach($more as $i => $f)
                            <div x-show="tab === 'semua' || @js($f['for']).includes(tab)"
                                 x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-2 scale-[0.98]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                 style="transition-delay: {{ ($i % 6) * 35 }}ms"
                                 class="lift group flex items-start gap-3.5 rounded-[20px] bg-white border border-forest-900/5 p-4 hover:border-forest-900/15">
                                <span class="w-10 h-10 shrink-0 rounded-xl bg-canvas text-forest-800 flex items-center justify-center group-hover:bg-zest transition-colors duration-300"><x-icon :name="$f['icon']" class="w-5 h-5" /></span>
                                <span class="min-w-0">
                                    <span class="flex items-center gap-1.5"><span class="font-bold text-[15px]">{{ $f['title'] }}</span></span>
                                    <span class="block mt-0.5 text-[13px] text-forest-900/55 leading-snug">{{ $f['desc'] }}</span>
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== TESTIMONI: sorotan berganti otomatis + daftar pengguna ===== --}}
        @if($testimonials->isNotEmpty())
        @php
            $tAvg = round($testimonials->avg('rating'), 1);
            $star = '<path d="m12 2 2.7 5.6 6.2.9-4.5 4.3 1.1 6.1L12 17l-5.5 2.9 1.1-6.1L3.1 9.5l6.2-.9z"/>';
        @endphp
        <section class="relative overflow-hidden px-5 py-20 md:py-24 bg-forest-900 text-white" data-spotlight>
            <div class="spotlight"></div>
            <div class="absolute inset-0 dot-pattern opacity-60"></div>
            <div class="absolute -top-24 right-0 w-96 h-96 rounded-full bg-zest/10 blur-3xl blob-a"></div>
            <div class="absolute -bottom-32 -left-20 w-[28rem] h-[28rem] rounded-full bg-forest-600/40 blur-3xl blob-b"></div>

            <div class="relative max-w-6xl mx-auto" x-data="testimonialCycle({{ $testimonials->count() }})">
                <div class="md:flex md:items-end md:justify-between gap-10">
                    <div class="max-w-xl">
                        <span class="reveal inline-flex text-xs font-semibold text-zest bg-zest/10 border border-zest/30 px-3.5 py-1.5 rounded-full">Kata Pengguna</span>
                        <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Cerita dari pemakai Tosellba</h2>
                        <p class="reveal reveal-2 mt-4 max-w-md text-white/60 leading-relaxed">Ditulis sendiri oleh pemilik toko dan warung, dengan izin mereka.</p>
                    </div>

                    {{-- Ringkasan rating --}}
                    <div class="reveal reveal-3 mt-8 md:mt-0 inline-flex items-center gap-5 rounded-[24px] bg-white/[0.06] border border-white/10 backdrop-blur px-5 py-4">
                        <div>
                            <div class="flex items-baseline gap-1">
                                <span class="text-[40px] font-extrabold leading-none tracking-[-0.03em]">{{ number_format($tAvg, 1, ',', '.') }}</span>
                                <span class="text-white/40 text-sm font-semibold">/ 5</span>
                            </div>
                            <div class="mt-1.5 flex gap-0.5 text-zest">
                                @for($s = 0; $s < 5; $s++)
                                    <svg class="tm-star w-4 h-4 {{ $s < round($tAvg) ? '' : 'opacity-25' }}" style="--i: {{ $s }}" viewBox="0 0 24 24" fill="currentColor">{!! $star !!}</svg>
                                @endfor
                            </div>
                        </div>
                        <div class="h-12 w-px bg-white/10"></div>
                        <div>
                            <div class="flex -space-x-2">
                                @foreach($testimonials->take(4) as $t)
                                    <span class="w-8 h-8 rounded-full ring-2 ring-forest-900 flex items-center justify-center text-xs font-bold {{ $loop->even ? 'bg-white text-forest-900' : 'bg-zest text-forest-900' }}">{{ $t['initial'] }}</span>
                                @endforeach
                            </div>
                            <div class="mt-1.5 text-xs text-white/55">{{ $testimonials->count() }} pengguna bercerita</div>
                        </div>
                    </div>
                </div>

                <div class="mt-12 grid lg:grid-cols-5 gap-4" @mouseenter="hover = true" @mouseleave="hover = false">
                    {{-- Sorotan: kutipan muncul kata per kata --}}
                    <div class="reveal lg:col-span-3 relative overflow-hidden rounded-[28px] bg-zest text-forest-900 p-7 md:p-10 flex flex-col min-h-[340px]">
                        <svg aria-hidden="true" class="absolute -bottom-10 -right-6 w-56 h-56 rotate-180 text-forest-900/[0.06]" viewBox="0 0 24 24" fill="currentColor"><path d="M9.5 6C6.5 6 4 8.6 4 11.8V18h6v-6H7c0-1.9 1.2-3.2 2.5-3.2zm10 0c-3 0-5.5 2.6-5.5 5.8V18h6v-6h-3c0-1.9 1.2-3.2 2.5-3.2z"/></svg>
                        <div class="relative flex items-center justify-between">
                            <svg class="w-10 h-10" viewBox="0 0 24 24" fill="currentColor"><path d="M9.5 6C6.5 6 4 8.6 4 11.8V18h6v-6H7c0-1.9 1.2-3.2 2.5-3.2zm10 0c-3 0-5.5 2.6-5.5 5.8V18h6v-6h-3c0-1.9 1.2-3.2 2.5-3.2z"/></svg>
                            <span class="font-mono text-sm font-bold tabular-nums text-forest-900/50"><span x-text="String(active + 1).padStart(2, '0')">01</span> / {{ str_pad($testimonials->count(), 2, '0', STR_PAD_LEFT) }}</span>
                        </div>

                        <div class="relative mt-6 flex-1 grid grid-cols-1">
                            @foreach($testimonials as $i => $t)
                                <figure class="tm-slide [grid-area:1/1] min-w-0 flex flex-col" :class="active === {{ $i }} && 'is-on'" :aria-hidden="active !== {{ $i }}">
                                    <blockquote class="text-[20px] md:text-[26px] font-semibold leading-[1.35] tracking-[-0.01em]">
                                        <span class="sr-only">"{{ trim($t['quote']) }}"</span>
                                        <span aria-hidden="true">@foreach(preg_split('/\s+/', '"'.trim($t['quote']).'"') as $w => $word)<span class="tw" style="--i: {{ min($w, 40) }}">{{ $word }}</span> @endforeach</span>
                                    </blockquote>
                                    <figcaption class="tm-author mt-auto pt-8 flex items-center gap-3.5">
                                        <span class="w-12 h-12 rounded-full bg-forest-900 text-zest flex items-center justify-center text-lg font-bold">{{ $t['initial'] }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-bold">{{ $t['name'] }}</span>
                                            <span class="block text-sm text-forest-900/60 truncate">{{ $t['business'] }}{{ $t['since'] ? ' · '.$t['since'] : '' }}</span>
                                        </span>
                                        <span class="ml-auto hidden sm:flex gap-0.5">
                                            @for($s = 0; $s < 5; $s++)
                                                <svg class="w-4 h-4 {{ $s < $t['rating'] ? '' : 'opacity-25' }}" viewBox="0 0 24 24" fill="currentColor">{!! $star !!}</svg>
                                            @endfor
                                        </span>
                                    </figcaption>
                                </figure>
                            @endforeach
                        </div>

                        @if($testimonials->count() > 1)
                            <div class="relative mt-7 flex items-center gap-2">
                                <button type="button" @click="go(active - 1)" aria-label="Sebelumnya" class="tap w-11 h-11 rounded-full border border-forest-900/20 hover:bg-forest-900 hover:text-zest transition">
                                    <svg class="w-4 h-4 rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                                </button>
                                <button type="button" @click="go(active + 1)" aria-label="Berikutnya" class="tap w-11 h-11 rounded-full bg-forest-900 text-zest hover:scale-105 transition">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                                </button>
                                <div class="ml-3 flex gap-1.5 lg:hidden">
                                    @foreach($testimonials as $i => $t)
                                        <button type="button" @click="go({{ $i }})" aria-label="Testimoni {{ $i + 1 }}"
                                                class="h-1.5 rounded-full transition-all duration-500" :class="active === {{ $i }} ? 'w-7 bg-forest-900' : 'w-1.5 bg-forest-900/25'"></button>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>

                    {{-- Daftar pengguna: yang aktif punya bar waktu; habis = pindah otomatis --}}
                    <div class="hidden lg:flex lg:col-span-2 flex-col gap-2.5">
                        @foreach($testimonials as $i => $t)
                            <div class="reveal reveal-{{ min($i + 1, 6) }} flex-1">
                            <button type="button" @click="go({{ $i }})"
                                    class="w-full h-full relative overflow-hidden text-left rounded-[22px] border p-4 flex items-center gap-3.5 transition-colors duration-300"
                                    :class="active === {{ $i }} ? 'bg-white/[0.09] border-zest/40' : 'bg-white/[0.03] border-white/10 hover:bg-white/[0.06]'">
                                <span class="w-11 h-11 shrink-0 rounded-full flex items-center justify-center font-bold transition-colors duration-300"
                                      :class="active === {{ $i }} ? 'bg-zest text-forest-900' : 'bg-white/10 text-white/80'">{{ $t['initial'] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block font-bold text-sm">{{ $t['name'] }}</span>
                                    <span class="block text-xs text-white/50 truncate">{{ $t['business'] }}</span>
                                </span>
                                <svg class="w-4 h-4 shrink-0 text-zest transition duration-300" :class="active === {{ $i }} ? 'opacity-100 translate-x-0' : 'opacity-0 -translate-x-2'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                                <span class="absolute left-0 bottom-0 h-[3px] w-full bg-white/5">
                                    <template x-if="active === {{ $i }}">
                                        <span class="tm-bar block h-full bg-zest origin-left" :class="(hover || !seen) && 'is-paused'" @animationend="go(active + 1)"></span>
                                    </template>
                                </span>
                            </button>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Bar waktu untuk layar kecil (daftar disembunyikan) --}}
                @if($testimonials->count() > 1)
                    <div class="lg:hidden mt-3 h-[3px] rounded-full bg-white/10 overflow-hidden">
                        <template x-for="k in [active]" :key="k">
                            <span class="tm-bar block h-full bg-zest origin-left" :class="(hover || !seen) && 'is-paused'" @animationend="if (!wide) go(active + 1)"></span>
                        </template>
                    </div>
                @endif
            </div>
        </section>
        @endif

        {{-- ===== HARGA: satu paket + trial ===== --}}
        @php
            $pricing = \App\Support\PlanLimits::pricing('lengkap');
            $freePlan = \App\Support\PlanLimits::plan(\App\Support\PlanLimits::FREE);
        @endphp
        <section id="harga" class="px-5 py-20 md:py-24">
            <div class="max-w-5xl mx-auto">
                <div class="text-center max-w-2xl mx-auto">
                    <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Harga</span>
                    <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Mulai gratis, upgrade saat makin ramai</h2>
                    <p class="reveal reveal-2 mt-4 text-forest-900/60">Coba semua fitur {{ \App\Support\PlanLimits::trialDays() }} hari. Setelah itu kasir tetap bisa dipakai gratis, tanpa batas waktu.</p>
                </div>

                <div class="mt-12 grid md:grid-cols-[0.85fr_1.15fr] gap-4 md:items-stretch">
                    {{-- Trial --}}
                    <div class="reveal reveal-1 lift rounded-[28px] bg-white border border-forest-900/5 p-7 flex flex-col">
                        <div class="font-bold text-lg">Gratis</div>
                        <p class="mt-1.5 text-sm text-forest-900/60">Untuk toko kecil yang dijaga sendiri.</p>
                        <div class="mt-6 flex items-baseline gap-1">
                            <span class="text-[38px] font-extrabold tracking-tight leading-none">Rp 0</span>
                            <span class="text-sm text-forest-900/50">/selamanya</span>
                        </div>
                        <ul class="mt-6 pt-6 space-y-3 flex-1 border-t border-forest-900/5">
                            @foreach([
                                'Trial '.\App\Support\PlanLimits::trialDays().' hari semua fitur',
                                'Lalu kasir tetap gratis, scan barcode & QRIS',
                                '1 pengguna · '.($freePlan['limits']['products'] ?? 150).' barang/menu',
                                'Laporan '.($freePlan['limits']['history_days'] ?? 30).' hari terakhir · ada iklan',
                                'Semua data penjualan tetap bisa diunduh',
                                'Tanpa kartu kredit',
                            ] as $item)
                                <li class="flex items-start gap-2.5 text-sm">
                                    <span class="mt-0.5 w-[18px] h-[18px] shrink-0 rounded-full bg-zest-soft text-forest-800 flex items-center justify-center">
                                        <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5">{!! $check !!}</svg>
                                    </span>
                                    {{ $item }}
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('register') }}" class="tap mt-8 h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-sm gap-2 transition">
                            Mulai Gratis
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                        </a>
                    </div>

                    {{-- Paket Lengkap: bingkai bercahaya berputar --}}
                    <div class="reveal reveal-2 price-beam rounded-[30px] p-[1.5px] bg-forest-900 shadow-2xl shadow-forest-900/25">
                    <div data-tilt class="relative h-full overflow-hidden rounded-[28px] bg-forest-900 text-white p-7 md:p-9 flex flex-col">
                        <span class="glare"></span>
                        <div class="absolute inset-0 dot-pattern opacity-50 pointer-events-none"></div>
                        <div class="absolute -top-20 -right-16 w-64 h-64 rounded-full bg-zest/15 blur-3xl pointer-events-none"></div>

                        <div class="relative flex items-center justify-between gap-3">
                            <div class="font-bold text-lg">Paket Lengkap</div>
                            @if($pricing['discounted'])
                                <span class="px-3 py-1 rounded-full bg-zest text-forest-900 text-[11px] font-bold tracking-wide uppercase">{{ $pricing['label'] }}</span>
                            @endif
                        </div>
                        <p class="relative mt-1.5 text-sm text-white/60">Semua fitur, tanpa batas — untuk toko maupun warung.</p>

                        <x-plan-price plan="lengkap" dark animate class="relative mt-6" />

                        <ul class="relative mt-6 pt-6 grid sm:grid-cols-2 gap-x-6 gap-y-3 flex-1 border-t border-white/10">
                            @foreach(['Barang/menu tanpa batas', 'Kasir & admin tanpa batas', 'Topping, prasmanan & QRIS', 'Stok, pembelian & opname', 'Diskon & hutang pelanggan', 'Struk dengan logo & QR', 'Denah meja & reservasi', 'Belanja bahan, gudang & HPP', 'Laporan & analisa usaha', 'Tanpa iklan, bisa tambah outlet'] as $item)
                                <li class="pl-item flex items-start gap-2.5 text-sm text-white/85" style="--i: {{ $loop->index }}">
                                    <span class="mt-0.5 w-[18px] h-[18px] shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                        <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5">{!! $check !!}</svg>
                                    </span>
                                    {{ $item }}
                                </li>
                            @endforeach
                        </ul>

                        <a href="{{ route('register') }}" class="shine group tap relative overflow-hidden mt-8 h-12 pl-6 pr-1.5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-sm justify-between gap-3 transition">
                            Mulai Gratis, Bayar Nanti
                            <span class="w-9 h-9 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                            </span>
                        </a>
                    </div>
                    </div>
                </div>

                <p class="mt-8 text-center text-xs text-forest-900/50">
                    @if($pricing['discounted'])
                        {{ $pricing['label'] }} berlaku untuk pembayaran s.d. {{ $pricing['until']->translatedFormat('j F Y') }} dan tetap berlaku saat perpanjang.
                    @endif
                    Tagihan per outlet. Tidak ada kontrak, berhenti kapan saja.
                </p>
            </div>
        </section>

        {{-- ===== FAQ: kolom kiri lengket, cari pertanyaan, jawaban terbuka halus ===== --}}
        <section id="tanya" class="px-5 py-20 md:py-24 bg-white">
            <div class="max-w-6xl mx-auto grid md:grid-cols-[0.8fr_1.2fr] gap-10 md:gap-16 items-start"
                 x-data="{
                    open: 0, q: '', all: false, limit: 6,
                    texts: @js($faqs->map(fn ($f) => mb_strtolower($f['q'].' '.$f['a']))->values()),
                    has(i) { const t = this.q.toLowerCase().trim(); return t === '' || this.texts[i].includes(t); },
                    {{-- Daftar dipendekkan supaya tidak memanjang saat FAQ bertambah; pencarian tetap ke semua pertanyaan --}}
                    shown(i) { return this.has(i) && (this.all || this.q.trim() !== '' || i < this.limit); },
                    get hidden() { return this.q.trim() === '' && ! this.all ? Math.max(0, this.texts.length - this.limit) : 0; },
                    get none() { return this.q.trim() !== '' && ! this.texts.some((_, i) => this.has(i)); },
                 }">
                <div class="md:sticky md:top-28">
                    <span class="reveal inline-flex text-xs font-semibold text-forest-800 bg-zest-soft border border-zest px-3.5 py-1.5 rounded-full">Tanya Jawab</span>
                    <h2 class="reveal reveal-1 mt-5 text-[30px] md:text-[42px] font-bold leading-[1.1] tracking-[-0.02em]">Pertanyaan yang sering masuk</h2>

                    <label class="reveal reveal-2 mt-6 relative flex items-center">
                        <x-icon name="search" class="absolute left-4 w-4 h-4 text-forest-900/40" />
                        <input type="search" x-model.debounce.150ms="q" placeholder="Cari, misal: resep, struk, kasir…" aria-label="Cari pertanyaan"
                               class="w-full h-12 pl-11 pr-4 rounded-full bg-canvas border border-transparent text-[14px] placeholder:text-forest-900/40 focus:outline-none focus:border-forest-900/20 focus:bg-white transition">
                    </label>
                    <div class="reveal reveal-2 mt-3 flex flex-wrap gap-1.5">
                        @foreach(['harga', 'resep', 'struk', 'kasir', 'stok', 'data'] as $topic)
                            <button type="button" @click="q = q === '{{ $topic }}' ? '' : '{{ $topic }}'"
                                    class="h-8 px-3 rounded-full text-[12.5px] font-semibold transition-colors"
                                    :class="q === '{{ $topic }}' ? 'bg-forest-900 text-white' : 'bg-canvas text-forest-900/60 hover:text-forest-900'">{{ ucfirst($topic) }}</button>
                        @endforeach
                    </div>

                    <div class="reveal reveal-3 mt-6 hidden md:block rounded-[24px] bg-forest-900 p-6 text-white relative overflow-hidden">
                        <div class="absolute -bottom-10 -right-10 w-40 h-40 rounded-full bg-zest/20 blur-2xl"></div>
                        <div class="relative w-11 h-11 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" stroke-linejoin="round"/></svg>
                        </div>
                        <div class="relative mt-4 font-bold text-lg">Masih ragu?</div>
                        <p class="relative mt-1 text-sm text-white/60 leading-relaxed">Coba langsung {{ \App\Support\PlanLimits::trialDays() }} hari, gratis. Kalau nggak cocok, tinggal berhenti.</p>
                        <a href="{{ route('register') }}" class="relative mt-5 inline-flex items-center gap-1.5 text-sm font-semibold text-zest hover:gap-2.5 transition-all">
                            Mulai sekarang
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                        </a>
                    </div>

                    <div class="reveal reveal-4 mt-3 hidden md:flex items-start gap-3.5 rounded-[24px] bg-zest-soft border border-zest p-5">
                        <span class="w-10 h-10 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="lock" class="w-[18px] h-[18px]" /></span>
                        <div class="text-sm">
                            <div class="font-bold">Data & resep Anda terlindungi</div>
                            <p class="mt-1 text-forest-900/65 leading-relaxed">Resep dan takaran tetap milik Anda, tidak dijual dan tidak dibagikan.</p>
                            <div class="mt-2.5 flex flex-wrap gap-x-4 gap-y-1 font-semibold">
                                <a href="{{ route('legal.terms') }}#kerahasiaan" class="underline underline-offset-4 decoration-forest-900/30 hover:decoration-forest-900">Syarat & Ketentuan</a>
                                <a href="{{ route('legal.privacy') }}" class="underline underline-offset-4 decoration-forest-900/30 hover:decoration-forest-900">Kebijakan Privasi</a>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="space-y-3">
                    @foreach($faqs as $i => $faq)
                        <div x-show="shown({{ $i }})"
                             x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
                            <div class="reveal reveal-{{ ($i % 3) + 1 }}">
                            <div class="relative rounded-[20px] overflow-hidden transition-colors duration-300"
                                 :class="open === {{ $i }} ? 'bg-forest-900 text-white' : 'bg-canvas hover:bg-forest-900/[0.05]'">
                                <span class="absolute left-0 top-5 bottom-5 w-[3px] rounded-r-full bg-zest origin-top transition-transform duration-500"
                                      :class="open === {{ $i }} ? 'scale-y-100' : 'scale-y-0'"></span>
                                <button type="button" @click="open = open === {{ $i }} ? null : {{ $i }}" :aria-expanded="open === {{ $i }}"
                                        class="tap w-full text-left pl-6 pr-5 py-5 flex items-center justify-between gap-4">
                                    <span class="flex items-baseline gap-3.5">
                                        <span class="text-[11px] font-bold tabular-nums transition-colors" :class="open === {{ $i }} ? 'text-zest' : 'text-forest-900/30'">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                        <span class="font-semibold text-[15px]">{{ $faq['q'] }}</span>
                                    </span>
                                    <span class="w-8 h-8 shrink-0 rounded-full flex items-center justify-center transition-colors duration-300"
                                          :class="open === {{ $i }} ? 'bg-zest text-forest-900' : 'bg-white text-forest-900'">
                                        <svg :class="open === {{ $i }} ? 'rotate-45' : ''" class="w-4 h-4 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                    </span>
                                </button>
                                <div x-show="open === {{ $i }}" x-collapse>
                                    <div class="faq-answer pl-[3.4rem] pr-6 pb-5 -mt-1 text-sm text-white/65 leading-relaxed whitespace-pre-line">{{ $faq['a'] }}</div>
                                </div>
                            </div>
                            </div>
                        </div>
                    @endforeach
                    @if($faqs->count() > 6)
                        <button type="button" x-show="hidden" @click="all = true"
                                class="tap group w-full h-14 rounded-[20px] border border-dashed border-forest-900/15 hover:border-forest-900/30 hover:bg-canvas text-[14px] font-semibold flex items-center justify-center gap-2 transition-colors">
                            <span>Lihat <span x-text="hidden"></span> pertanyaan lainnya</span>
                            <x-icon name="chevron-down" class="w-4 h-4 transition-transform group-hover:translate-y-0.5" stroke="2.4" />
                        </button>
                        <button type="button" x-show="all && q.trim() === ''" x-cloak @click="all = false; if (open !== null && open >= limit) open = null; $el.closest('section').scrollIntoView({ behavior: 'smooth' })"
                                class="tap w-full h-12 rounded-[20px] text-[13px] font-semibold text-forest-900/55 hover:text-forest-900 flex items-center justify-center gap-2">
                            Ringkas lagi <x-icon name="chevron-down" class="w-4 h-4 rotate-180" stroke="2.4" />
                        </button>
                    @endif
                    <div x-show="none" x-cloak
                         class="rounded-[20px] border border-dashed border-forest-900/15 px-6 py-8 text-center text-sm text-forest-900/55">
                        Belum ada jawaban untuk "<span x-text="q"></span>". Tanyakan langsung ke
                        <a href="mailto:{{ config('mail.from.address') }}" class="font-semibold text-forest-900 underline underline-offset-4">{{ config('mail.from.address') }}</a>.
                    </div>
                </div>
            </div>
        </section>

        {{-- ===== FINAL CTA ===== --}}
        <section class="px-5 py-20 md:py-24">
            <div class="relative max-w-6xl mx-auto overflow-hidden rounded-[36px] bg-forest-900 px-6 py-16 md:px-16 md:py-20">
                <div class="absolute inset-0 grid-lines opacity-80"></div>
                <div class="absolute -top-24 -right-16 w-96 h-96 rounded-full bg-zest/20 blur-3xl blob-a"></div>
                <div class="absolute -bottom-24 -left-16 w-80 h-80 rounded-full bg-forest-600/60 blur-3xl blob-b"></div>

                {{-- Notifikasi kecil mengambang (dekorasi) --}}
                <div aria-hidden="true" class="hidden lg:block">
                    <div class="floaty-a absolute top-8 right-[31%] flex items-center gap-2 rounded-2xl bg-white/95 text-forest-900 pl-2 pr-3.5 py-2 shadow-xl text-[12px] font-semibold rotate-[-4deg]">
                        <span class="w-7 h-7 rounded-xl bg-emerald-500 text-white flex items-center justify-center"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3">{!! $check !!}</svg></span>
                        Lunas · Rp 18.500
                    </div>
                    <div class="floaty-b absolute bottom-8 right-[36%] flex items-center gap-2 rounded-2xl bg-white/10 border border-white/15 backdrop-blur text-white pl-2 pr-3.5 py-2 text-[12px] font-semibold rotate-[3deg]">
                        <span class="w-7 h-7 rounded-xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="layers" class="w-3.5 h-3.5" /></span>
                        Meja 3 · dipesan 19.00
                    </div>
                </div>

                <div class="relative md:flex md:items-center md:justify-between gap-10 text-white">
                    <div class="max-w-xl">
                        <h2 class="reveal cta-words text-[32px] md:text-[48px] font-bold leading-[1.05] tracking-[-0.025em]">
                            @foreach(['Tutup', 'buku', 'tulis', 'Anda.'] as $w => $word)<span class="w"><span style="--i: {{ $w }}">{{ $word }}</span></span> @endforeach<br>
                            @foreach(['Mulai', 'gratis', 'sekarang.'] as $w => $word)<span class="w"><span class="text-zest" style="--i: {{ $w + 4 }}">{{ $word }}</span></span> @endforeach
                        </h2>
                        <p class="reveal reveal-1 mt-5 text-white/65 text-lg">
                            {{ \App\Support\PlanLimits::trialDays() }} hari gratis penuh, tanpa kartu kredit. Setup di bawah satu menit.
                        </p>
                        <div class="reveal reveal-2 mt-6 flex flex-wrap gap-x-6 gap-y-2 text-sm text-white/75">
                            @foreach(['Tanpa kartu kredit', 'Setup 1 menit', 'Bisa stop kapan saja'] as $b)
                                <span class="flex items-center gap-2">
                                    <span class="w-[18px] h-[18px] shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                                        <svg class="w-2.5 h-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5">{!! $check !!}</svg>
                                    </span>
                                    {{ $b }}
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="reveal reveal-3 mt-10 md:mt-0 flex flex-col gap-3 shrink-0">
                        <a href="{{ route('register') }}" data-magnetic
                           class="shine group tap relative overflow-hidden h-14 pl-7 pr-2 rounded-full bg-zest hover:bg-zest-hover text-forest-900 font-semibold gap-5 shadow-xl shadow-zest/20">
                            Daftar Toko Anda
                            <span class="w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                                <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                            </span>
                        </a>
                        <a href="{{ route('login') }}" class="tap h-14 px-7 rounded-full border border-white/15 hover:bg-white/10 text-white font-medium transition">
                            Sudah Punya Akun
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </main>

    {{-- ===== FOOTER ===== --}}
    <footer class="relative overflow-hidden bg-forest-950 text-white/55 px-5 pt-16 md:pt-20">
        <div aria-hidden="true" class="absolute inset-0 dot-pattern opacity-30"></div>
        <div aria-hidden="true" class="absolute -top-40 left-1/2 -translate-x-1/2 w-[800px] h-[400px] rounded-full bg-zest/[0.06] blur-3xl"></div>

        <div class="relative max-w-6xl mx-auto grid grid-cols-2 md:grid-cols-12 gap-10">
            <div class="col-span-2 md:col-span-5">
                <a href="/" class="group inline-flex items-center gap-2.5 text-white" aria-label="Tosellba">
                    <span class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center shadow-lg shadow-zest/20 transition-transform duration-300 group-hover:rotate-[-8deg]">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
                    </span>
                    <span class="font-extrabold text-[21px] tracking-[-0.03em]">Tosellba<span class="text-zest">.</span></span>
                </a>
                <p class="mt-5 text-sm max-w-sm leading-relaxed">Aplikasi kasir untuk toko kelontong dan warung makan Indonesia. Catat jualan, stok, resep, dan meja dari satu HP.</p>
                <div class="mt-5 flex flex-wrap gap-2 text-[12px] font-semibold">
                    <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/[0.05] border border-white/10 text-white/70"><x-icon name="lock" class="w-3.5 h-3.5 text-zest" /> Resep & data tetap milik Anda</span>
                    <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full bg-white/[0.05] border border-white/10 text-white/70"><x-icon name="card" class="w-3.5 h-3.5 text-zest" /> Pembayaran via Midtrans</span>
                </div>
            </div>
            <div class="md:col-span-2">
                <div class="text-white text-sm font-semibold mb-4">Produk</div>
                <ul class="space-y-2.5 text-sm">
                    @foreach(['untuk-siapa' => 'Untuk Siapa', 'cara-kerja' => 'Cara Kerja', 'fitur' => 'Fitur', 'harga' => 'Harga', 'tanya' => 'Tanya Jawab'] as $id => $label)
                        <li><a href="#{{ $id }}" class="foot-link">{{ $label }}</a></li>
                    @endforeach
                </ul>
            </div>
            <div class="md:col-span-2">
                <div class="text-white text-sm font-semibold mb-4">Akun</div>
                <ul class="space-y-2.5 text-sm">
                    <li><a href="{{ route('register') }}" class="foot-link">Daftar gratis</a></li>
                    <li><a href="{{ route('login') }}" class="foot-link">Masuk</a></li>
                </ul>
                <div class="text-white text-sm font-semibold mt-7 mb-4">Legal</div>
                <ul class="space-y-2.5 text-sm">
                    <li><a href="{{ route('legal.terms') }}" class="foot-link">Syarat & Ketentuan</a></li>
                    <li><a href="{{ route('legal.privacy') }}" class="foot-link">Kebijakan Privasi</a></li>
                </ul>
            </div>
            <div class="col-span-2 md:col-span-3">
                <div class="text-white text-sm font-semibold mb-4">Hubungi kami</div>
                <a href="mailto:{{ config('mail.from.address') }}" class="group flex items-center gap-3 rounded-2xl bg-white/[0.05] border border-white/10 p-3 hover:bg-white/[0.08] transition">
                    <span class="w-10 h-10 shrink-0 rounded-xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="mail" class="w-[18px] h-[18px]" /></span>
                    <span class="min-w-0">
                        <span class="block text-[12px] text-white/45">Email</span>
                        <span class="block text-sm font-semibold text-white truncate">{{ config('mail.from.address') }}</span>
                    </span>
                </a>
                <button type="button" onclick="window.scrollTo({ top: 0, behavior: 'smooth' })"
                        class="mt-3 group inline-flex items-center gap-2 text-sm font-semibold text-white/70 hover:text-zest transition">
                    <span class="w-9 h-9 rounded-full border border-white/15 flex items-center justify-center group-hover:border-zest transition">
                        <svg class="w-4 h-4 -rotate-90 group-hover:-translate-y-0.5 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                    </span>
                    Kembali ke atas
                </button>
            </div>
        </div>

        <div class="relative max-w-6xl mx-auto mt-14 pt-6 border-t border-white/10 flex flex-col sm:flex-row justify-between gap-3 text-xs">
            <span>© {{ date('Y') }} Tosellba. Dibuat di Indonesia.</span>
            <span>Dirancang untuk toko kecil. Diuji di toko sungguhan.</span>
        </div>

        {{-- Wordmark besar, naik saat terlihat --}}
        <div aria-hidden="true" class="reveal relative max-w-6xl mx-auto mt-6 -mb-[0.22em] select-none text-center font-extrabold tracking-[-0.06em] leading-[0.8] text-[22vw] lg:text-[250px] foot-mark">Tosellba.</div>
    </footer>
</div>

{{-- ===== SCRIPTS: reveal on scroll + phone cycle ===== --}}
<script>
    // Header: state scroll, section aktif (scrollspy), sorotan menu yang bergeser, dan gulir halus ke section
    function landingHeader(ids) {
        return {
            scrolled: false,
            open: false,
            active: '',
            pill: { x: 0, w: 0, on: false, glide: false },
            target: null,       // section tujuan selama gulir dari klik menu
            idle: null,
            init() {
                this.$watch('active', () => this.movePill());
                this.onScroll();
                document.fonts?.ready.then(() => this.movePill(false));   // lebar teks berubah setelah font termuat

                // Semua tautan ke section di halaman ini (menu, tombol hero, footer)
                document.addEventListener('click', (e) => {
                    const link = e.target.closest?.('a[href^="#"]');
                    if (!link || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
                    const el = document.getElementById(link.getAttribute('href').slice(1));
                    if (!el) return;
                    e.preventDefault();
                    this.goTo(el);
                });
            },
            goTo(el) {
                // Sorotan langsung menuju menu tujuan, tidak mampir ke menu yang dilewati
                if (ids.includes(el.id)) this.target = this.active = el.id;
                if (location.hash !== '#' + el.id) history.pushState(null, '', '#' + el.id);
                const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
                el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
                this.settle();
            },
            onScroll() {
                this.scrolled = window.scrollY > 24;
                if (this.target) return this.settle();
                this.spy();
            },
            // Gulir berhenti (sampai, atau dihentikan pengguna): menu aktif kembali mengikuti posisi halaman
            settle() {
                clearTimeout(this.idle);
                this.idle = setTimeout(() => { this.target = null; this.spy(); }, 180);
            },
            // Section aktif = yang terakhir melewati 45% tinggi layar
            spy() {
                if (window.scrollY < 200) { this.active = ''; return; }
                const line = innerHeight * .45;
                this.active = ids.filter(id => document.getElementById(id)?.getBoundingClientRect().top <= line).pop() ?? '';
            },
            movePill(glide = true) {
                const link = this.active && this.$refs.nav.querySelector(`a[href="#${this.active}"]`);
                if (!link) { this.pill.on = false; return; }
                // Baru muncul: langsung di tempatnya. Sudah tampil: bergeser dari menu sebelumnya.
                this.pill = { x: link.offsetLeft, w: link.offsetWidth, on: true, glide: glide && this.pill.on };
            },
        };
    }

    // Testimoni: sorotan pindah saat bar waktu habis (animationend); berhenti saat di-hover / di luar layar
    function testimonialCycle(count) {
        return {
            active: 0,
            hover: false,
            seen: false,
            wide: window.matchMedia('(min-width: 1024px)').matches,
            init() {
                matchMedia('(min-width: 1024px)').addEventListener('change', e => this.wide = e.matches);
                if (!('IntersectionObserver' in window)) { this.seen = true; return; }
                new IntersectionObserver(([e]) => this.seen = e.isIntersecting, { threshold: .35 }).observe(this.$el);
            },
            go(i) { this.active = (i + count) % count; },
        };
    }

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

    // Mini demo di kartu Fitur: jalan saat terlihat, berhenti saat keluar layar (hemat baterai)
    (function () {
        const cards = document.querySelectorAll('.fx-card');
        if (!('IntersectionObserver' in window)) {
            cards.forEach(el => el.classList.add('fx-run'));
            return;
        }
        const io = new IntersectionObserver((entries) => {
            entries.forEach(entry => entry.target.classList.toggle('fx-run', entry.isIntersecting));
        }, { threshold: 0.2 });
        cards.forEach(el => io.observe(el));
    })();

    // Animasi tambahan — mati kalau pengguna memilih "kurangi gerakan"
    (function () {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches;

        // Progress scroll + parallax (satu listener, dibatasi rAF)
        const bar = document.getElementById('scroll-progress');
        const parallax = [...document.querySelectorAll('[data-parallax]')];
        let ticking = false;
        const onScroll = () => {
            const max = document.documentElement.scrollHeight - innerHeight;
            bar.style.transform = `scaleX(${max > 0 ? scrollY / max : 0})`;
            if (!reduce) parallax.forEach(el => el.style.translate = `0 ${Math.round(scrollY * parseFloat(el.dataset.parallax))}px`);
            ticking = false;
        };
        addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(onScroll); } }, { passive: true });
        onScroll();

        // Kata bergulir
        document.querySelectorAll('[data-rotator]').forEach(box => {
            const items = [...box.children];
            if (reduce || items.length < 2) return;
            let i = 0;
            setInterval(() => {
                const prev = items[i];
                prev.classList.remove('on'); prev.classList.add('out');
                setTimeout(() => prev.classList.remove('out'), 650);
                i = (i + 1) % items.length;
                items[i].classList.add('on');
            }, 2200);
        });

        // Sorotan kursor di hero
        if (fine && !reduce) document.querySelectorAll('[data-spotlight]').forEach(sec => {
            sec.addEventListener('pointermove', e => {
                const r = sec.getBoundingClientRect();
                sec.style.setProperty('--mx', `${e.clientX - r.left}px`);
                sec.style.setProperty('--my', `${e.clientY - r.top}px`);
            });
        });

        // Kartu miring 3D + kilau
        if (fine && !reduce) document.querySelectorAll('[data-tilt]').forEach(card => {
            card.addEventListener('pointermove', e => {
                const r = card.getBoundingClientRect();
                const x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
                card.classList.add('tilting');
                card.style.setProperty('--ry', `${(x - .5) * 6}deg`);
                card.style.setProperty('--rx', `${(.5 - y) * 6}deg`);
                card.style.setProperty('--gx', `${x * 100}%`);
                card.style.setProperty('--gy', `${y * 100}%`);
            });
            card.addEventListener('pointerleave', () => {
                card.classList.remove('tilting');
                card.style.setProperty('--rx', '0deg');
                card.style.setProperty('--ry', '0deg');
            });
        });

        // Tombol magnetik
        if (fine && !reduce) document.querySelectorAll('[data-magnetic]').forEach(btn => {
            btn.addEventListener('pointermove', e => {
                const r = btn.getBoundingClientRect();
                btn.style.transform = `translate(${(e.clientX - r.left - r.width / 2) * .15}px, ${(e.clientY - r.top - r.height / 2) * .25}px)`;
            });
            btn.addEventListener('pointerleave', () => btn.style.transform = '');
        });

        // Angka naik & harga turun saat terlihat
        const animateNumber = (el, from, to, fmt, dur = 1400) => {
            if (reduce) { el.textContent = fmt(to); return; }
            const t0 = performance.now();
            const step = now => {
                const t = Math.min(1, (now - t0) / dur), e = 1 - Math.pow(1 - t, 3);
                el.textContent = fmt(Math.round(from + (to - from) * e));
                if (t < 1) requestAnimationFrame(step);
            };
            requestAnimationFrame(step);
        };
        const rp = n => 'Rp ' + n.toLocaleString('id-ID');
        const once = new IntersectionObserver(entries => entries.forEach(en => {
            if (!en.isIntersecting) return;
            const el = en.target;
            once.unobserve(el);
            if (el.dataset.count) animateNumber(el, 0, parseInt(el.dataset.count, 10), n => n.toLocaleString('id-ID'));
            if (el.dataset.priceFrom) {
                el.closest('[data-price-wrap]')?.querySelector('.strike-draw')?.classList.add('drawn');
                if (!reduce) el.textContent = rp(+el.dataset.priceFrom);
                setTimeout(() => animateNumber(el, +el.dataset.priceFrom, +el.dataset.priceTo, rp, 1100), 600);
            }
        }), { threshold: .6 });
        document.querySelectorAll('[data-count], [data-price-from]').forEach(el => once.observe(el));
    })();
</script>
</x-layouts.base>

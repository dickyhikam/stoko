{{--
    Layout halaman error. Sengaja berdiri sendiri: CSS inline, tanpa @vite, tanpa query DB,
    tanpa Livewire — supaya tetap tampil walau aset belum di-build atau server sedang bermasalah.
--}}
@php
    $code = trim($__env->yieldContent('code')) ?: '500';
    // Yang sudah masuk kembali ke aplikasinya (atau panel admin), bukan ke halaman depan. Lihat App\Support\ErrorPage.
    $home = \App\Support\ErrorPage::home((int) $code);
    $help = \App\Support\ErrorPage::help((int) $code);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0c2629">
    <title>@yield('title') · Tosellba</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    @include('partials.font')
    <style>
        :root { --forest: #0c2629; --forest-2: #123236; --forest-3: #275a60; --zest: #cdf065; --zest-2: #bfe24f; --canvas: #f5f6f2; }
        * { box-sizing: border-box; margin: 0; }
        html, body { height: 100%; }
        body {
            font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            background: var(--forest); color: #fff; -webkit-font-smoothing: antialiased;
            min-height: 100vh; display: flex; flex-direction: column; overflow-x: hidden; position: relative;
        }
        header, main, footer { position: relative; z-index: 1; }
        header { padding: 22px 24px; display: flex; align-items: center; justify-content: space-between; max-width: 1120px; width: 100%; margin: 0 auto; }
        .brand { display: inline-flex; align-items: center; gap: 10px; color: #fff; text-decoration: none; font-weight: 800; font-size: 20px; letter-spacing: -.03em; }
        .brand-mark { width: 38px; height: 38px; border-radius: 50%; background: var(--zest); color: var(--forest); display: grid; place-items: center; }
        .brand-dot { color: var(--zest); }

        main { flex: 1; display: grid; place-items: center; padding: 24px; }
        .card { width: 100%; max-width: 560px; text-align: center; }
        .code { font-weight: 800; letter-spacing: -.05em; line-height: .9; font-size: clamp(88px, 22vw, 150px); color: var(--zest); }

        .icon { width: 64px; height: 64px; border-radius: 16px; margin: 18px auto 0; display: grid; place-items: center;
            background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.1); color: var(--zest); }
        .icon svg { width: 30px; height: 30px; }
        h1 { margin-top: 22px; font-size: clamp(26px, 5vw, 36px); line-height: 1.12; letter-spacing: -.025em; font-weight: 700; }
        .msg { margin: 12px auto 0; max-width: 440px; color: rgba(255,255,255,.65); font-size: 16px; line-height: 1.6; }
        .detail { margin: 14px auto 0; display: inline-block; padding: 8px 14px; border-radius: 10px; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.1); font-size: 13px; color: rgba(255,255,255,.8); }

        .actions { margin-top: 30px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; }
        .btn { height: 52px; padding: 0 24px; border-radius: 12px; display: inline-flex; align-items: center; gap: 10px; font: inherit; font-weight: 600; font-size: 15px;
            text-decoration: none; cursor: pointer; border: 0; transition: transform .15s, background .2s, border-color .2s; }
        .btn:active { transform: scale(.97); }
        .btn-primary { background: var(--zest); color: var(--forest); padding-right: 6px; }
        .btn-primary:hover { background: var(--zest-2); }
        .btn-primary .arrow { width: 40px; height: 40px; border-radius: 8px; background: var(--forest); color: var(--zest); display: grid; place-items: center; }
        .btn-ghost { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.18); }
        .btn-ghost:hover { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.3); }

        footer { padding: 22px 24px; text-align: center; font-size: 12px; color: rgba(255,255,255,.4); }
        footer code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: rgba(255,255,255,.55); }
        footer a { color: rgba(255,255,255,.75); text-decoration: underline; text-underline-offset: 3px; }
        footer a:hover { color: #fff; }

        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }
    </style>
</head>
<body>
    <header>
        <a href="{{ $home }}" class="brand" aria-label="Tosellba">
            <span class="brand-mark">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
            </span><span>Tosellba<span class="brand-dot">.</span></span>
        </a>
    </header>

    <main>
        <div class="card">
            <div class="code" aria-hidden="true">{{ $code }}</div>
            <div class="icon" aria-hidden="true">@yield('icon')</div>
            <h1>@yield('title')</h1>
            <p class="msg">@yield('message')</p>
            @hasSection('detail')
                <div class="detail">@yield('detail')</div>
            @endif
            <div class="actions">
                @hasSection('actions')
                    @yield('actions')
                @else
                    <a href="{{ $home }}" class="btn btn-primary">Ke Beranda
                        <span class="arrow"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </a>
                    <button type="button" class="btn btn-ghost" onclick="history.length > 1 ? history.back() : location.href='{{ $home }}'">Kembali</button>
                @endif
            </div>
        </div>
    </main>

    <footer>Kode error <code>{{ $code }}</code> · Butuh bantuan? @if($help)<a href="{{ $help[0] }}" data-error-help>{{ $help[1] }}</a>@else Hubungi tim Tosellba.@endif</footer>
</body>
</html>

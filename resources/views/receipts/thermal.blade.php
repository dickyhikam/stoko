<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Struk {{ $sale->invoice_number }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2629">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700&display=swap" rel="stylesheet">
    <style>
        /* Optimasi untuk thermal printer 58/80 mm (58 mm: lebar cetak ~48 mm = ~32 char) */
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Courier New', 'Menlo', monospace;
            font-size: 12px;
            line-height: 1.35;
            color: #000;
        }
        @include('receipts.partials.style', ['paper' => $receipt['paper']])

        /* ===== Layar saja: meja gelap, celah printer, kertas keluar ===== */
        @media screen {
            body {
                min-height: 100vh;
                background: radial-gradient(ellipse at 50% 0%, #1b4247 0%, #0c2629 55%, #071a1c 100%);
                font-family: 'Courier New', 'Menlo', monospace;
            }
            body::before {
                content: ''; position: fixed; inset: 0; pointer-events: none;
                background-image: linear-gradient(rgba(255,255,255,.04) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.04) 1px, transparent 1px);
                background-size: 48px 48px;
                -webkit-mask-image: radial-gradient(ellipse at 50% 20%, #000, transparent 70%); mask-image: radial-gradient(ellipse at 50% 20%, #000, transparent 70%);
            }

            .toolbar {
                position: sticky; top: 0; z-index: 10;
                display: flex; justify-content: center; flex-wrap: wrap; gap: 8px;
                padding: 14px 16px;
                background: rgba(7, 26, 28, .72);
                backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
                border-bottom: 1px solid rgba(255,255,255,.08);
                font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;
            }
            .btn {
                height: 44px; padding: 0 18px; border-radius: 999px; border: 0;
                display: inline-flex; align-items: center; gap: 8px;
                font: inherit; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer;
                transition: transform 140ms cubic-bezier(.22,1,.36,1), background-color 160ms ease, border-color 160ms ease;
            }
            .btn:active { transform: scale(.97); }
            .btn svg { width: 18px; height: 18px; }
            .btn-primary { background: #cdf065; color: #0c2629; border: 1px solid #cdf065; }
            .btn-primary:hover { background: #bfe24f; }
            .btn-ghost { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.18); }
            .btn-ghost:hover { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.3); }

            /* Pilihan cara cetak (Android): dialog cetak browser / printer Bluetooth lewat RawBT */
            .printer-mode { width: 100%; display: flex; justify-content: center; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 12px; color: rgba(255,255,255,.6); }
            .seg { display: inline-flex; padding: 3px; border-radius: 999px; background: rgba(255,255,255,.08); }
            .seg button { height: 30px; padding: 0 12px; border: 0; border-radius: 999px; background: transparent; color: rgba(255,255,255,.7); font: inherit; font-weight: 600; cursor: pointer; }
            .seg button[aria-pressed="true"] { background: #fff; color: #0c2629; }
            .printer-mode a { color: #cdf065; }
            [hidden] { display: none !important; }

            .stage { display: flex; flex-direction: column; align-items: center; padding: 40px 16px 72px; }
            @media (min-width: 480px) { .stage { zoom: 1.3; } }

            /* Celah printer (logam) */
            .printer {
                position: relative; z-index: 1;
                width: calc({{ $receipt['paper'] }}mm + 64px); height: 34px; border-radius: 12px;
                background: linear-gradient(180deg, #f4f6f7 0%, #d5dbde 45%, #aeb7bc 100%);
                box-shadow: 0 10px 24px rgba(0,0,0,.35), inset 0 1px 0 rgba(255,255,255,.9), inset 0 -1px 0 rgba(0,0,0,.15);
                display: flex; align-items: center; justify-content: center;
            }
            .printer::before {
                content: ''; width: calc({{ $receipt['paper'] }}mm + 10px); height: 9px; border-radius: 6px;
                background: linear-gradient(180deg, #050d0e, #1c2a2d);
                box-shadow: inset 0 2px 3px rgba(0,0,0,.8), 0 1px 0 rgba(255,255,255,.7);
            }
            .led {
                position: absolute; right: 11px; top: 50%; width: 5px; height: 5px; margin-top: -2.5px; border-radius: 50%;
                background: #cdf065; box-shadow: 0 0 6px #cdf065;
            }
            .printing .led { animation: blink 160ms steps(2) infinite; }
            @keyframes blink { 50% { opacity: .25; } }

            /* Kertas: terpotong di celah, lalu turun keluar */
            .feed {
                position: relative; z-index: 2; margin-top: -17px;
                clip-path: inset(0 -60px -80px -60px);
                filter: drop-shadow(0 18px 22px rgba(0,0,0,.35));
            }
            .receipt {
                position: relative;
                animation: feed 1100ms cubic-bezier(.3,.7,.25,1) both;
            }
            .reprint .receipt { animation: feed 700ms cubic-bezier(.3,.7,.25,1) both; }
            @keyframes feed { from { transform: translateY(-100%); } to { transform: translateY(0); } }
            /* Bayangan tipis di bawah celah supaya kertas terlihat keluar dari dalam */
            .receipt::before {
                content: ''; position: absolute; left: 0; right: 0; top: 0; height: 26px;
                background: linear-gradient(180deg, rgba(0,0,0,.45) 0, rgba(0,0,0,.12) 5px, transparent 26px);
                pointer-events: none;
            }
            /* Ujung kertas bergerigi */
            .receipt::after {
                content: ''; position: absolute; left: 0; right: 0; bottom: -7px; height: 8px; background: #fff;
                -webkit-mask: linear-gradient(135deg, #000 50%, transparent 50%) 0 0 / 8px 8px repeat-x, linear-gradient(-135deg, #000 50%, transparent 50%) 0 0 / 8px 8px repeat-x;
                        mask: linear-gradient(135deg, #000 50%, transparent 50%) 0 0 / 8px 8px repeat-x, linear-gradient(-135deg, #000 50%, transparent 50%) 0 0 / 8px 8px repeat-x;
            }

            .hint { margin-top: 26px; font-family: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif; font-size: 11px; color: rgba(255,255,255,.45); text-align: center; }

            @media (prefers-reduced-motion: reduce) {
                .receipt, .reprint .receipt, .printing .led { animation: none; }
            }
        }

        @media print {
            html, body { background: #fff; }
            .toolbar, .printer, .hint { display: none; }
            .receipt {
                width: 100%;
                max-width: none;
                margin: 0;
                padding: 0;
            }
            @page {
                size: {{ $receipt['paper'] }}mm auto;
                margin: 2mm;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="btn btn-primary" data-print>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Cetak Struk
        </button>
        <a href="{{ \App\Support\ReceiptText::whatsappUrl($sale, $tenant) }}" target="_blank" rel="noopener" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>
            Kirim WA
        </a>
        <a href="{{ url()->previous() }}" class="btn btn-ghost">Tutup</a>
        <div class="printer-mode" id="printer-mode" hidden>
            Cetak lewat
            <span class="seg" role="group" aria-label="Cara cetak di HP ini">
                <button type="button" data-mode="browser">Dialog cetak</button>
                <button type="button" data-mode="rawbt">Printer Bluetooth</button>
            </span>
            <span id="rawbt-hint" hidden>Butuh aplikasi <a href="https://play.google.com/store/apps/details?id=ru.a402d.rawbtprinter" target="_blank" rel="noopener">RawBT</a> yang sudah terhubung ke printer.</span>
        </div>
    </div>

    <main class="stage printing" id="stage">
    <div class="printer" aria-hidden="true"><span class="led"></span></div>
    <div class="feed">
    <div class="receipt">
        @include('receipts.partials.body')
    </div>
    </div>
    <p class="hint">Pratinjau struk {{ $receipt['paper'] }} mm</p>
    </main>

    <script>
        // Printer Bluetooth lewat RawBT (Android): kunci & format sama dengan resources/js/receipt-printer.js
        const ESCPOS = @js($escpos);
        const KEY = 'tosellba.printer';
        const android = /Android/i.test(navigator.userAgent);
        const getMode = () => { try { return android && localStorage.getItem(KEY) === 'rawbt' ? 'rawbt' : 'browser'; } catch (e) { return 'browser'; } };
        const printReceipt = () => getMode() === 'rawbt'
            ? (location.href = 'intent:base64,' + ESCPOS + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;')
            : window.print();

        if (android) {
            const box = document.getElementById('printer-mode');
            const paint = () => {
                box.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.mode === getMode())));
                document.getElementById('rawbt-hint').hidden = getMode() !== 'rawbt';
            };
            box.hidden = false;
            box.addEventListener('click', (e) => {
                const mode = e.target.closest('[data-mode]')?.dataset.mode;
                if (! mode) return;
                try { localStorage.setItem(KEY, mode); } catch (err) {}
                paint();
            });
            paint();
        }

        // Kertas keluar dulu (animasi), baru dialog cetak muncul. Tanpa animasi (reduced motion) langsung cetak.
        const stage = document.getElementById('stage');
        const paper = stage.querySelector('.receipt');
        const reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;
        const afterFeed = (fn) => {
            if (reduced) return fn();
            let done = false;
            const run = () => { if (! done) { done = true; stage.classList.remove('printing'); fn(); } };
            paper.addEventListener('animationend', run, { once: true });
            setTimeout(run, 1400); // cadangan kalau animationend tidak terpicu
        };

        afterFeed(() => {
            // Auto-trigger print dialog kalau diakses via ?auto=1
            if (new URLSearchParams(location.search).get('auto') === '1') printReceipt();
        });

        document.querySelector('[data-print]').addEventListener('click', () => {
            if (reduced) return printReceipt();
            stage.classList.remove('reprint');
            void paper.offsetWidth; // mulai ulang animasi
            stage.classList.add('reprint', 'printing');
            afterFeed(printReceipt);
        });
    </script>
</body>
</html>

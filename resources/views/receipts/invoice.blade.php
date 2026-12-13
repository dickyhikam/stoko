{{-- Invoice rapi untuk pelanggan: dibagikan sebagai gambar / PDF atau dicetak A5.
     Gambar & PDF dibuat di browser dari elemen #invoice (SVG foreignObject -> canvas), tanpa library:
     karena itu semua gaya invoice ada di <style id="invoice-css"> dan gambar memakai data URI. --}}
@php
    $fileBase = 'invoice-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $sale->invoice_number);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $sale->invoice_number }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#e9ece4">
    <style id="invoice-css">
        * { box-sizing: border-box; }
        @include('receipts.partials.invoice-style')

        /* ===== Layar saja ===== */
        @media screen {
            body { margin: 0; min-height: 100vh; background: #e9ece4; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; }
            .toolbar { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; padding: 12px; background: rgba(233,236,228,.85); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px); border-bottom: 1px solid rgba(12,38,41,.08); }
            .btn { height: 42px; padding: 0 16px; border-radius: 999px; border: 1px solid rgba(12,38,41,.15); background: #fff; color: #0c2629; display: inline-flex; align-items: center; gap: 7px; font: inherit; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; }
            .btn:active { transform: scale(.97); }
            .btn:disabled { opacity: .5; cursor: progress; }
            .btn svg { width: 17px; height: 17px; }
            .btn-primary { background: #0c2629; color: #fff; border-color: #0c2629; }
            .stage { padding: 16px 12px 48px; }
            .status { text-align: center; font-size: 12px; color: #5d6b6c; min-height: 18px; margin: 10px 0 0; }
        }

        @media print {
            @page { size: A5; margin: 10mm; }
            html, body { margin: 0; background: #fff; }
            .toolbar, .status { display: none; }
            .invoice { max-width: none; border: 0; border-radius: 0; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="btn btn-primary" data-share="png" disabled>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m21 15-5-5L5 21"/></svg>
            Bagikan Gambar
        </button>
        <button type="button" class="btn" data-share="pdf" disabled>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13h8M8 17h5"/></svg>
            Bagikan PDF
        </button>
        <button type="button" class="btn" onclick="window.print()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Cetak
        </button>
        <a href="{{ route('sales.detail', $sale->id) }}" class="btn">Tutup</a>
    </div>

    <main class="stage">
    @include('receipts.partials.invoice-body')
    <p class="status" id="status" role="status"></p>
    </main>

    <script>
    (() => {
        const FILE = @js($fileBase);
        const SCALE = 2;      // gambar 2× supaya tajam di layar HP
        const PAD = 16;       // tepi di sekeliling kartu invoice pada gambar
        const node = document.getElementById('invoice');
        const status = document.getElementById('status');
        const buttons = document.querySelectorAll('[data-share]');
        let ready = null;     // { png: Blob, pdf: Blob }

        // Elemen invoice + CSS-nya dijadikan SVG foreignObject, lalu digambar ke canvas.
        async function render() {
            const width = Math.ceil(node.getBoundingClientRect().width) + 2 * PAD;
            const height = Math.ceil(node.getBoundingClientRect().height) + 2 * PAD;

            const wrap = document.createElement('div');
            wrap.setAttribute('style', `width:${width}px;height:${height}px;padding:${PAD}px;background:#e9ece4;`);
            const css = document.createElement('style');
            css.textContent = document.getElementById('invoice-css').textContent;
            wrap.append(css, node.cloneNode(true));

            const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}">`
                + `<foreignObject x="0" y="0" width="100%" height="100%">${new XMLSerializer().serializeToString(wrap)}</foreignObject></svg>`;
            const img = new Image();
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
            await img.decode();

            const canvas = document.createElement('canvas');
            canvas.width = width * SCALE;
            canvas.height = height * SCALE;
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#e9ece4';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.scale(SCALE, SCALE);
            ctx.drawImage(img, 0, 0, width, height);

            const blob = (type, q) => new Promise((ok, fail) => canvas.toBlob((b) => b ? ok(b) : fail(new Error('toBlob')), type, q));
            const jpeg = new Uint8Array(await (await blob('image/jpeg', 0.92)).arrayBuffer());

            return { png: await blob('image/png'), pdf: pdfFromJpeg(jpeg, canvas.width, canvas.height) };
        }

        // PDF satu halaman berisi gambar JPEG (lebar A5), ditulis langsung tanpa library.
        function pdfFromJpeg(jpeg, pxW, pxH) {
            const W = 420, H = +(W * pxH / pxW).toFixed(2);
            const enc = new TextEncoder();
            const parts = [], offsets = [];
            let len = 0;
            const put = (x) => { const b = typeof x === 'string' ? enc.encode(x) : x; parts.push(b); len += b.length; };
            const obj = (n, write) => { offsets[n] = len; put(`${n} 0 obj\n`); write(); put('\nendobj\n'); };
            const draw = `q ${W} 0 0 ${H} 0 0 cm /Im0 Do Q`;

            put('%PDF-1.4\n');
            obj(1, () => put('<< /Type /Catalog /Pages 2 0 R >>'));
            obj(2, () => put('<< /Type /Pages /Kids [3 0 R] /Count 1 >>'));
            obj(3, () => put(`<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${W} ${H}] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>`));
            obj(4, () => {
                put(`<< /Type /XObject /Subtype /Image /Width ${pxW} /Height ${pxH} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${jpeg.length} >>\nstream\n`);
                put(jpeg);
                put('\nendstream');
            });
            obj(5, () => put(`<< /Length ${draw.length} >>\nstream\n${draw}\nendstream`));
            const xref = len;
            put('xref\n0 6\n0000000000 65535 f \n' + [1, 2, 3, 4, 5].map((n) => String(offsets[n]).padStart(10, '0') + ' 00000 n \n').join(''));
            put(`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`);

            return new Blob(parts, { type: 'application/pdf' });
        }

        // Menu bagikan HP (WhatsApp, dsb.); kalau tidak didukung (laptop), file diunduh.
        async function share(kind) {
            const blob = ready[kind];
            const file = new File([blob], `${FILE}.${kind}`, { type: blob.type });
            try {
                if (navigator.canShare?.({ files: [file] })) {
                    await navigator.share({ files: [file], title: file.name });
                    return;
                }
            } catch (e) {
                if (e?.name === 'AbortError') return;   // pengguna menutup menu bagikan
            }
            const a = document.createElement('a');
            a.href = URL.createObjectURL(blob);
            a.download = file.name;
            document.body.append(a);
            a.click();
            a.remove();
            setTimeout(() => URL.revokeObjectURL(a.href), 10000);
        }

        // Disiapkan saat halaman dibuka: menu bagikan harus dipanggil langsung saat tombol ditekan.
        status.textContent = 'Menyiapkan gambar & PDF…';
        (document.fonts?.ready ?? Promise.resolve())
            .then(render)
            .then((files) => {
                ready = files;
                buttons.forEach((b) => { b.disabled = false; });
                status.textContent = '';
            })
            .catch(() => {
                status.textContent = 'Browser ini tidak bisa membuat gambar. Pakai tombol Cetak, lalu pilih “Simpan sebagai PDF”.';
            });

        buttons.forEach((b) => b.addEventListener('click', () => ready && share(b.dataset.share)));
    })();
    </script>
</body>
</html>

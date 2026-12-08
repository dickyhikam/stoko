{{-- Invoice rapi untuk pelanggan: dibagikan sebagai gambar / PDF atau dicetak A5.
     Gambar & PDF dibuat di browser dari elemen #invoice (SVG foreignObject -> canvas), tanpa library:
     karena itu semua gaya invoice ada di <style id="invoice-css"> dan gambar memakai data URI. --}}
@php
    $rp = fn ($v) => 'Rp'.number_format((int) $v, 0, ',', '.');
    $billTo = $sale->customer?->name ?: ($sale->customer_label ?: 'Pelanggan umum');
    $fileBase = 'invoice-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $sale->invoice_number);
    $footer = trim((string) ($tenant->receipt_footer ?? ''));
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
        .invoice {
            --ink: #0c2629; --muted: #5d6b6c; --line: #e3e6df; --soft: #f1f3ec;
            width: 100%; max-width: 560px; margin: 0 auto; background: #fff; color: var(--ink);
            border-radius: 18px; overflow: hidden; border: 1px solid var(--line);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            font-size: 13px; line-height: 1.45;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        .invoice .head { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 22px; background: var(--soft); border-bottom: 1px solid var(--line); }
        .invoice .brand { display: flex; align-items: center; gap: 12px; min-width: 0; }
        .invoice .logo { max-height: 56px; max-width: 150px; object-fit: contain; display: block; }
        .invoice .mark { width: 44px; height: 44px; border-radius: 12px; background: var(--ink); color: #cdf065; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 20px; flex-shrink: 0; }
        .invoice .shop { font-weight: 800; font-size: 17px; letter-spacing: -.01em; line-height: 1.2; }
        .invoice .shop-sub { font-size: 11px; color: var(--muted); margin-top: 2px; }
        .invoice .title { font-size: 13px; font-weight: 700; letter-spacing: .28em; flex-shrink: 0; }
        .invoice .body { padding: 20px 22px 8px; }
        .invoice .parties { display: flex; justify-content: space-between; gap: 16px; }
        .invoice .label { font-size: 10.5px; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); }
        .invoice .strong { font-weight: 700; font-size: 14px; margin-top: 6px; word-break: break-word; }
        .invoice .small { font-size: 11.5px; color: var(--muted); margin-top: 3px; }
        .invoice .right { text-align: right; }
        .invoice .pill { display: inline-block; margin-top: 18px; padding: 6px 14px; border-radius: 999px; border: 1.5px solid; font-weight: 700; font-size: 12px; letter-spacing: .02em; }
        .invoice .pill.green { color: #1f7a4d; border-color: #1f7a4d; background: #eefaf3; }
        .invoice .pill.amber { color: #a15c00; border-color: #d98e1f; background: #fff7e8; }
        .invoice .pill.red { color: #b4232c; border-color: #d9434c; background: #fff0f1; }
        .invoice .meta { margin-top: 12px; display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 11.5px; color: var(--muted); }
        .invoice .meta b { color: var(--ink); font-weight: 600; }
        .invoice .void { margin-top: 14px; padding: 10px 12px; border-radius: 10px; background: #fff0f1; color: #b4232c; font-size: 12px; }
        .invoice table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        .invoice th { background: var(--soft); text-align: right; font-size: 11.5px; font-weight: 700; padding: 10px 8px; border-bottom: 2px solid var(--line); white-space: nowrap; }
        .invoice th:first-child, .invoice td:first-child { text-align: left; }
        .invoice td { text-align: right; padding: 11px 8px; vertical-align: top; border-bottom: 1px solid var(--line); font-size: 12.5px; white-space: nowrap; }
        .invoice td:first-child { white-space: normal; word-break: break-word; }
        .invoice td.qty, .invoice th.qty { text-align: center; }
        .invoice .note { display: block; font-size: 11px; color: var(--muted); margin-top: 2px; }
        .invoice .group td { background: #fafbf8; font-size: 11px; font-weight: 700; color: var(--muted); padding: 6px 8px; }
        .invoice .sum { margin: 14px 0 0 auto; width: 100%; max-width: 360px; }
        .invoice .row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; padding: 7px 0; }
        .invoice .row .k { font-size: 11px; letter-spacing: .05em; text-transform: uppercase; color: var(--muted); }
        .invoice .row .v { font-weight: 700; font-size: 14px; white-space: nowrap; }
        .invoice .row .v.due { color: #a15c00; }
        .invoice .total { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin: 8px 0; padding: 16px 18px; background: var(--ink); color: #fff; border-radius: 4px; }
        .invoice .total .k { font-size: 12px; letter-spacing: .06em; text-transform: uppercase; }
        .invoice .total .v { font-size: 21px; font-weight: 800; white-space: nowrap; }
        .invoice .foot { margin: 18px 22px 0; padding: 16px 0 20px; border-top: 1px solid var(--line); text-align: center; font-size: 12.5px; }
        .invoice .foot .msg { white-space: pre-line; }
        .invoice .qr { width: 96px; height: 96px; margin: 12px auto 4px; }
        .invoice .qr svg { width: 100%; height: 100%; display: block; }
        .invoice .made { margin-top: 10px; font-size: 10.5px; color: var(--muted); }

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
    <div class="invoice" id="invoice">
        <div class="head">
            <div class="brand">
                @if($logo)
                    <img class="logo" src="{{ $logo }}" alt="{{ $tenant->name }}">
                @else
                    <div class="mark">{{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}</div>
                @endif
                <div style="min-width: 0;">
                    @unless($logo)<div class="shop">{{ $tenant->name }}</div>@endunless
                    @if($receipt['header_note'] !== '')<div class="shop-sub">{{ $receipt['header_note'] }}</div>@endif
                    @if($receipt['show_address'] && $tenant->address)<div class="shop-sub">{{ $tenant->address }}</div>@endif
                    @if($receipt['show_phone'] && $tenant->phone)<div class="shop-sub">{{ $tenant->phone }}</div>@endif
                </div>
            </div>
            <div class="title">INVOICE</div>
        </div>

        <div class="body">
            <div class="parties">
                <div>
                    <div class="label">Ditagihkan kepada</div>
                    <div class="strong">{{ $billTo }}</div>
                    @if($sale->customer?->phone)<div class="small">{{ $sale->customer->phone }}</div>@endif
                </div>
                <div class="right">
                    <div class="label">Nomor invoice</div>
                    <div class="strong">{{ $sale->invoice_number }}</div>
                    <div class="small">Tanggal: {{ $sale->created_at->translatedFormat('d M Y, H:i') }}</div>
                </div>
            </div>

            <span class="pill {{ $bill['tone'] }}">{{ $bill['label'] }}</span>

            <div class="meta">
                @if($sale->orderLabel())<span>{{ $sale->orderLabel() }}@if($sale->customer_label && $sale->customer) · <b>{{ $sale->customer_label }}</b>@endif</span>@endif
                @if($receipt['show_cashier'] && $sale->user)<span>Kasir: <b>{{ $sale->user->name }}</b></span>@endif
                @unless($sale->isOpen())<span>Pembayaran: <b>{{ \App\Models\Sale::paymentLabel($sale->payment_method) }}</b></span>@endunless
            </div>

            @if($sale->isVoid())
                <div class="void"><b>Transaksi dibatalkan.</b>@if($sale->void_reason) Alasan: {{ $sale->void_reason }}@endif</div>
            @endif

            <table>
                <thead>
                    <tr><th>Produk</th><th class="qty">Qty</th><th>Harga</th><th>Jumlah</th></tr>
                </thead>
                <tbody>
                    @foreach(\App\Support\ReceiptText::groups($sale) as $groupNo => $items)
                        @if($groupNo > 0)
                            <tr class="group"><td colspan="4">Mangkuk {{ $groupNo }}</td></tr>
                        @endif
                        @foreach($items as $item)
                            <tr>
                                <td>
                                    {{ $item->product_name }}
                                    @foreach($item->modifiers as $m)
                                        <span class="note">+ {{ $m->name }}{{ $m->quantity > 1 ? ' ×'.$m->quantity : '' }}</span>
                                    @endforeach
                                    @if($item->note)<span class="note">Catatan: {{ $item->note }}</span>@endif
                                </td>
                                <td class="qty">{{ $item->quantity }}</td>
                                <td>{{ $rp($item->selling_price) }}</td>
                                <td>{{ $rp($item->subtotal) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>

            <div class="sum">
                <div class="row"><span class="k">Subtotal</span><span class="v">{{ $rp($sale->subtotal_amount ?: $sale->total_amount) }}</span></div>
                @if(($sale->discount_amount ?? 0) > 0)
                    <div class="row"><span class="k">Diskon{{ $sale->discount_note ? ' ('.$sale->discount_note.')' : '' }}</span><span class="v">-{{ $rp($sale->discount_amount) }}</span></div>
                @endif
                <div class="total"><span class="k">Total tagihan</span><span class="v">{{ $rp($sale->total_amount) }}</span></div>
                @unless($sale->isVoid())
                    <div class="row"><span class="k">Sudah dibayar</span><span class="v">{{ $rp($bill['paid']) }}</span></div>
                    @if($sale->change_amount > 0)
                        <div class="row"><span class="k">Kembalian</span><span class="v">{{ $rp($sale->change_amount) }}</span></div>
                    @endif
                    <div class="row"><span class="k">Sisa tagihan</span><span class="v {{ $bill['due'] > 0 ? 'due' : '' }}">{{ $rp($bill['due']) }}</span></div>
                    @if($receipt['show_customer'] && $sale->customer && $sale->points_earned > 0)
                        <div class="row"><span class="k">Poin didapat</span><span class="v">+{{ number_format($sale->points_earned, 0, ',', '.') }}</span></div>
                    @endif
                @endunless
            </div>
        </div>

        <div class="foot">
            <div class="msg">{{ $footer !== '' ? $footer : 'Terima kasih sudah belanja di '.$tenant->name }}</div>
            @if($qrSvg)
                <div class="qr">{!! $qrSvg !!}</div>
                @if($receipt['qr_label'] !== '')<div class="small">{{ $receipt['qr_label'] }}</div>@endif
            @endif
            @unless(\App\Support\PlanLimits::can($tenant, 'clean_receipt'))
                <div class="made">Dibuat dengan Tosellba · tosellba.com</div>
            @endunless
        </div>
    </div>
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

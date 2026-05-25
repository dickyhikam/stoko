<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Struk {{ $sale->invoice_number }}</title>
    <style>
        /* Optimasi untuk thermal printer 58mm (lebar cetak ~48mm = ~32 char) */
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            font-family: 'Courier New', 'Menlo', monospace;
            font-size: 12px;
            line-height: 1.35;
            color: #000;
            background: #f1f5f9;
        }
        .receipt {
            width: 58mm;
            max-width: 58mm;
            margin: 16px auto;
            padding: 8mm 4mm;
            background: #fff;
        }
        .center { text-align: center; }
        .right { text-align: right; }
        .bold { font-weight: 700; }
        .lg { font-size: 14px; }
        .sm { font-size: 10px; }
        .hr {
            border: 0;
            border-top: 1px dashed #000;
            margin: 6px 0;
        }
        .row {
            display: flex;
            justify-content: space-between;
            gap: 6px;
        }
        .row .l { flex: 1; word-break: break-word; }
        .row .r { white-space: nowrap; }
        .item-name { font-weight: 600; }

        .toolbar {
            position: sticky;
            top: 0;
            text-align: center;
            padding: 12px;
            background: #f8fafc;
            border-bottom: 1px solid rgba(15,23,42,0.08);
        }
        .toolbar button, .toolbar a {
            display: inline-block;
            padding: 10px 18px;
            background: #16a34a;
            color: #fff;
            border: 0;
            border-radius: 8px;
            font-weight: 600;
            font-family: inherit;
            font-size: 14px;
            cursor: pointer;
            text-decoration: none;
            margin: 0 4px;
        }
        .toolbar a.secondary {
            background: #fff;
            color: #0f172a;
            border: 1px solid rgba(15,23,42,0.12);
        }

        @media print {
            html, body { background: #fff; }
            .toolbar { display: none; }
            .receipt {
                width: 100%;
                margin: 0;
                padding: 0;
            }
            @page {
                size: 58mm auto;
                margin: 2mm;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button onclick="window.print()">Cetak Struk</button>
        <a href="{{ url()->previous() }}" class="secondary">Tutup</a>
    </div>

    <div class="receipt">
        {{-- Header --}}
        <div class="center bold lg">{{ $tenant->name }}</div>
        @if($tenant->address)
            <div class="center sm">{{ $tenant->address }}</div>
        @endif
        @if($tenant->phone)
            <div class="center sm">{{ $tenant->phone }}</div>
        @endif

        <hr class="hr">

        {{-- Info transaksi --}}
        <div class="row sm">
            <span class="l">No</span>
            <span class="r">{{ $sale->invoice_number }}</span>
        </div>
        <div class="row sm">
            <span class="l">Tanggal</span>
            <span class="r">{{ $sale->created_at->translatedFormat('d/m/Y H:i') }}</span>
        </div>
        @if($sale->user)
            <div class="row sm">
                <span class="l">Kasir</span>
                <span class="r">{{ $sale->user->name }}</span>
            </div>
        @endif

        <hr class="hr">

        {{-- Items --}}
        @foreach($sale->items as $item)
            <div class="item-name">{{ $item->product_name }}</div>
            <div class="row sm">
                <span class="l">{{ $item->quantity }} × {{ number_format($item->selling_price, 0, ',', '.') }}</span>
                <span class="r">{{ number_format($item->subtotal, 0, ',', '.') }}</span>
            </div>
        @endforeach

        <hr class="hr">

        {{-- Subtotal & diskon --}}
        @if(($sale->discount_amount ?? 0) > 0)
            <div class="row">
                <span class="l">Subtotal</span>
                <span class="r">{{ number_format($sale->subtotal_amount ?: $sale->total_amount, 0, ',', '.') }}</span>
            </div>
            <div class="row">
                <span class="l">Diskon</span>
                <span class="r">-{{ number_format($sale->discount_amount, 0, ',', '.') }}</span>
            </div>
            @if($sale->discount_note)
                <div class="sm">({{ $sale->discount_note }})</div>
            @endif
        @endif

        <div class="row bold lg">
            <span class="l">TOTAL</span>
            <span class="r">{{ number_format($sale->total_amount, 0, ',', '.') }}</span>
        </div>

        <hr class="hr">

        {{-- Bayar --}}
        <div class="row">
            <span class="l">Bayar ({{ ucfirst($sale->payment_method) }})</span>
            <span class="r">{{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
        </div>
        @if($sale->change_amount > 0)
            <div class="row">
                <span class="l">Kembali</span>
                <span class="r">{{ number_format($sale->change_amount, 0, ',', '.') }}</span>
            </div>
        @endif

        <hr class="hr">

        @php
            $footer = trim((string) ($tenant->receipt_footer ?? ''));
        @endphp
        @if($footer !== '')
            {{-- Custom footer dari Pengaturan Toko --}}
            <div class="center sm" style="white-space: pre-line;">{{ $footer }}</div>
        @else
            {{-- Default footer --}}
            <div class="center sm">Terima kasih</div>
            <div class="center sm">Sampai jumpa lagi</div>
        @endif
    </div>

    <script>
        // Auto-trigger print dialog kalau diakses via ?auto=1
        if (new URLSearchParams(location.search).get('auto') === '1') {
            window.addEventListener('load', () => setTimeout(() => window.print(), 200));
        }
    </script>
</body>
</html>

{{-- Kartu invoice: $sale, $tenant, $receipt (ReceiptSettings), $bill (ReceiptController::bill), $logo, $qrSvg. --}}
@php
    $rp = fn ($v) => 'Rp'.number_format((int) $v, 0, ',', '.');
    $billTo = $sale->customer?->name ?: ($sale->customer_label ?: 'Pelanggan umum');
    $footer = trim((string) ($tenant->receipt_footer ?? ''));
@endphp
<div class="invoice" id="invoice">
    <div class="head">
        <div class="brand">
            @if($logo)
                <img class="logo" src="{{ $logo }}" alt="{{ $tenant->name }}">
            @else
                <div class="mark">{{ mb_strtoupper(mb_substr($tenant->name, 0, 1)) }}</div>
            @endif
            <div style="min-width: 0;">
                <div class="shop">{{ $tenant->name }}</div>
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
            <div>
                <div class="label">Nomor invoice</div>
                <div class="strong nowrap">{{ $sale->invoice_number }}</div>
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
            {{-- Urutan sengaja: yang sudah dibayar & jadwal kirim dulu, ditutup total dan sisa tagihan.
                 'Sudah dibayar' = nilai bersih (bukan uang yang diserahkan), jadi kembalian hanya ada di struk kertas. --}}
            @unless($sale->isVoid())
                <div class="row"><span class="k">Sudah dibayar</span><span class="v">{{ $rp($bill['paid']) }}</span></div>
            @endunless
            @if($sale->delivery_at)
                <div class="row"><span class="k">Pengiriman</span><span class="v">{{ $sale->delivery_at->translatedFormat('d M Y, H:i') }}</span></div>
            @endif
            <div class="row"><span class="k">Subtotal</span><span class="v">{{ $rp($sale->subtotal_amount ?: $sale->total_amount) }}</span></div>
            @if(($sale->discount_amount ?? 0) > 0)
                <div class="row"><span class="k">Diskon{{ $sale->discount_note ? ' ('.$sale->discount_note.')' : '' }}</span><span class="v">-{{ $rp($sale->discount_amount) }}</span></div>
            @endif
            <div class="total"><span class="k">Total tagihan</span><span class="v">{{ $rp($sale->total_amount) }}</span></div>
            @unless($sale->isVoid())
                <div class="row"><span class="k">Sisa tagihan</span><span class="v {{ $bill['due'] > 0 ? 'due' : '' }}">{{ $rp($bill['due']) }}</span></div>
                @if($receipt['show_customer'] && $sale->customer && $sale->points_earned > 0)
                    <div class="row"><span class="k">Poin didapat</span><span class="v">+{{ number_format($sale->points_earned, 0, ',', '.') }}</span></div>
                @endif
            @endunless
        </div>

        @if($sale->order_note)
            <div class="order-note">
                <div class="h">Catatan pesanan</div>
                <div class="t">{{ $sale->order_note }}</div>
            </div>
        @endif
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

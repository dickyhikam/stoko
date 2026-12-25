{{-- Isi struk thermal: dipakai halaman cetak & pratinjau Atur Struk.
     Butuh $sale, $tenant, $receipt (ReceiptSettings::effective / isi form), $logoUrl, $qrSvg. --}}

{{-- Header --}}
@if($logoUrl)
    <img class="logo" src="{{ $logoUrl }}" alt="">
@endif
<div class="center bold lg">{{ $tenant->name }}</div>
@if($receipt['header_note'] !== '')
    <div class="center sm">{{ $receipt['header_note'] }}</div>
@endif
@if($receipt['show_address'] && $tenant->address)
    <div class="center sm">{{ $tenant->address }}</div>
@endif
@if($receipt['show_phone'] && $tenant->phone)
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
@if($receipt['show_cashier'] && $sale->user)
    <div class="row sm">
        <span class="l">Kasir</span>
        <span class="r">{{ $sale->user->name }}</span>
    </div>
@endif
@if(($receipt['show_customer'] || $sale->owes()) && $sale->customer)
    <div class="row sm">
        <span class="l">Pelanggan</span>
        <span class="r">{{ $sale->customer->name }}</span>
    </div>
@endif
@if($sale->order_type || $sale->customer_label)
    <div class="row sm">
        <span class="l">{{ $sale->orderLabel() ?? 'Pesanan' }}</span>
        <span class="r">{{ $sale->customer_label }}</span>
    </div>
@endif

@if($sale->isVoid())
    <div class="center bold">*** DIBATALKAN ***</div>
@endif

<hr class="hr">

{{-- Items (dikelompokkan per mangkuk untuk prasmanan) --}}
@foreach(\App\Support\ReceiptText::groups($sale) as $groupNo => $items)
    @if($groupNo > 0)
        <div class="bold sm">— Mangkuk {{ $groupNo }} —</div>
    @endif
    @foreach($items as $item)
        <div class="item-name">{{ $item->product_name }}</div>
        @foreach($item->modifiers as $m)
            <div class="sm">&nbsp;&nbsp;+ {{ $m->name }}{{ $m->quantity > 1 ? ' x'.$m->quantity : '' }}</div>
        @endforeach
        @if($item->note)
            <div class="sm">&nbsp;&nbsp;* {{ $item->note }}</div>
        @endif
        <div class="row sm">
            <span class="l">{{ $item->quantity }} × {{ number_format($item->selling_price, 0, ',', '.') }}</span>
            <span class="r">{{ number_format($item->subtotal, 0, ',', '.') }}</span>
        </div>
    @endforeach
@endforeach

<hr class="hr">

@if($receipt['show_item_count'])
    <div class="row sm">
        <span class="l">Jumlah barang</span>
        <span class="r">{{ $sale->items->sum('quantity') }}</span>
    </div>
@endif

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
    <span class="l">Bayar ({{ \App\Models\Sale::paymentLabel($sale->payment_method) }})</span>
    <span class="r">{{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
</div>
@if($sale->change_amount > 0)
    <div class="row">
        <span class="l">Kembali</span>
        <span class="r">{{ number_format($sale->change_amount, 0, ',', '.') }}</span>
    </div>
@endif
{{-- Sisa hutang selalu dicetak: bukti untuk yang ngebon --}}
@if($sale->owes())
    <div class="row">
        <span class="l">Sisa hutang</span>
        <span class="r">{{ number_format($sale->debt_amount, 0, ',', '.') }}</span>
    </div>
@endif
@if($receipt['show_customer'] && $sale->customer && ! $sale->isVoid() && $sale->points_earned > 0)
    <div class="row sm">
        <span class="l">Poin didapat</span>
        <span class="r">+{{ number_format($sale->points_earned, 0, ',', '.') }}</span>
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
@if($qrSvg)
    <div class="qr">{!! $qrSvg !!}</div>
    @if($receipt['qr_label'] !== '')
        <div class="center sm">{{ $receipt['qr_label'] }}</div>
    @endif
@endif
@unless(\App\Support\PlanLimits::can($tenant, 'clean_receipt'))
    {{-- Paket Gratis: merek kecil di bawah struk --}}
    <div class="center sm" style="margin-top: 6px; opacity: .7;">Dibuat dengan Tosellba · tosellba.com</div>
@endunless

{{-- Laporan penjualan siap cetak A4. "Simpan sebagai PDF" lewat dialog cetak browser. Data: App\Support\SalesReport::build. --}}
@php
    $rp = fn ($n) => number_format((int) $n, 0, ',', '.');
    $period = \App\Support\SalesReport::periodLabel($start, $end);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0c2629">
    <title>Laporan penjualan {{ $tenant->name }} · {{ $period }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f5f6f2; color: #0c2629; font: 13px/1.45 ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif; }
        .toolbar { position: sticky; top: 0; z-index: 1; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; padding: 12px 16px; background: #0c2629; }
        .btn { height: 42px; padding: 0 18px; border-radius: 10px; border: 1px solid rgba(255,255,255,.2); background: transparent; color: #fff; font: inherit; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; cursor: pointer; }
        .btn-primary { background: #cdf065; border-color: #cdf065; color: #0c2629; }
        .page { max-width: 210mm; margin: 24px auto; padding: 14mm 12mm; background: #fff; border-radius: 16px; box-shadow: 0 10px 40px -12px rgba(12,38,41,.25); }
        h1 { margin: 0; font-size: 22px; letter-spacing: -.01em; }
        h2 { margin: 22px 0 8px; font-size: 14px; }
        .muted { color: rgba(12,38,41,.55); }
        .cards { margin-top: 16px; display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .card { border: 1px solid rgba(12,38,41,.1); border-radius: 12px; padding: 10px 12px; }
        .card b { display: block; margin-top: 2px; font-size: 16px; }
        .note { margin-top: 10px; padding: 8px 12px; border-radius: 10px; background: #fff7e6; color: #7a4b00; font-size: 12px; }
        .cols { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid rgba(12,38,41,.08); text-align: left; vertical-align: top; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .03em; color: rgba(12,38,41,.55); background: #f5f6f2; }
        td.n, th.n { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tr.void td { color: rgba(12,38,41,.4); text-decoration: line-through; }
        tfoot td { font-weight: 700; border-bottom: 0; }
        @media (max-width: 640px) { .cards { grid-template-columns: repeat(2, 1fr); } .cols { grid-template-columns: 1fr; } .page { margin: 0; border-radius: 0; padding: 16px; } }
        @media screen and (max-width: 640px) { table { display: block; overflow-x: auto; } }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .page { margin: 0; padding: 0; max-width: none; box-shadow: none; border-radius: 0; }
            tr { break-inside: avoid; }
            @page { size: A4; margin: 12mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="btn btn-primary" onclick="window.print()">Cetak / Simpan PDF</button>
        <a href="{{ route('reports.excel', request()->query()) }}" class="btn">Unduh Excel</a>
        <a href="{{ route('reports') }}" class="btn">Tutup</a>
    </div>

    <main class="page">
        <h1>Laporan penjualan</h1>
        <div class="muted">{{ $tenant->name }} · {{ $period }} · dibuat {{ now()->translatedFormat('j M Y H:i') }}</div>
        @if($clipped)
            <div class="note">{{ \App\Support\PlanLimits::label('gratis') }}: hanya transaksi mulai {{ $historyFrom->translatedFormat('j M Y') }}. Data lebih lama tetap tersimpan dan bisa diunduh lengkap lewat Excel.</div>
        @endif

        <div class="cards">
            <div class="card"><span class="muted">Total penjualan</span><b>Rp {{ $rp($total) }}</b></div>
            <div class="card"><span class="muted">Transaksi</span><b>{{ $rp($count) }}</b></div>
            <div class="card"><span class="muted">{{ $term }} terjual</span><b>{{ $rp($itemsSold) }}</b></div>
            <div class="card"><span class="muted">Estimasi untung</span><b>{{ $profit === null ? '–' : ($profit < 0 ? '−' : '').'Rp '.$rp(abs($profit)) }}</b></div>
        </div>
        <div class="muted" style="margin-top: 6px; font-size: 12px;">
            Rata-rata Rp {{ $rp($average) }} per transaksi · diskon Rp {{ $rp($discount) }}@if($voidCount) · {{ $voidCount }} transaksi dibatalkan (tidak dihitung)@endif
            @if($profit === null) · untung tidak dihitung karena harga modal belum diisi @endif
        </div>

        <div class="cols">
            <section>
                <h2>Metode bayar</h2>
                <table>
                    <thead><tr><th>Metode</th><th class="n">Transaksi</th><th class="n">Total</th></tr></thead>
                    <tbody>
                        @forelse($byPayment as $method => $row)
                            <tr><td>{{ \App\Models\Sale::paymentLabel($method) }}</td><td class="n">{{ $row['count'] }}</td><td class="n">{{ $rp($row['total']) }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="muted">Belum ada transaksi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
            @if($byOrderType->isNotEmpty())
                <section>
                    <h2>Jenis pesanan</h2>
                    <table>
                        <thead><tr><th>Jenis</th><th class="n">Transaksi</th><th class="n">Total</th></tr></thead>
                        <tbody>
                            @foreach($byOrderType as $label => $row)
                                <tr><td>{{ $label }}</td><td class="n">{{ $row['count'] }}</td><td class="n">{{ $rp($row['total']) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif
        </div>

        <h2>{{ $term }} terlaris</h2>
        <table>
            <thead><tr><th>{{ $term }}</th><th class="n">Terjual</th><th class="n">Penjualan</th>@if($profit !== null)<th class="n">Untung</th>@endif</tr></thead>
            <tbody>
                @forelse($products->take(20) as $p)
                    <tr><td>{{ $p['name'] }}</td><td class="n">{{ $rp($p['qty']) }}</td><td class="n">{{ $rp($p['amount']) }}</td>@if($profit !== null)<td class="n">{{ $rp($p['profit']) }}</td>@endif</tr>
                @empty
                    <tr><td colspan="4" class="muted">Belum ada {{ mb_strtolower($term) }} terjual.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if($profit !== null && $discount > 0)
            <div class="muted" style="margin-top: 4px; font-size: 11px;">Untung per {{ mb_strtolower($term) }} belum dikurangi diskon. Estimasi untung di atas sudah.</div>
        @endif
        @if($products->count() > 20)
            <div class="muted" style="margin-top: 4px; font-size: 11px;">20 teratas dari {{ $products->count() }}. Daftar lengkap ada di file Excel.</div>
        @endif

        <h2>Transaksi</h2>
        @if(\App\Support\BusinessType::allows('fnb_cashier'))
            <div class="muted" style="margin-bottom: 4px; font-size: 11px;">{{ \App\Support\SalesReport::RULE }}</div>
        @endif
        <table>
            <thead><tr><th>Waktu</th><th>No.</th><th>Kasir</th><th>Keterangan</th><th>Bayar</th><th class="n">Total</th></tr></thead>
            <tbody>
                @forelse($sales as $s)
                    <tr class="{{ $s->isVoid() ? 'void' : '' }}">
                        <td>{{ $s->reportedAt()->translatedFormat($start->isSameDay($end) ? 'H:i' : 'j M H:i') }}</td>
                        <td>{{ $s->invoice_number }}</td>
                        <td>{{ $s->user?->name }}</td>
                        <td>{{ collect([$s->orderLabel(), $s->diningTable?->name, $s->customer_label, $s->customer?->name, $s->paidAnotherDay() ? 'Dipesan '.$s->created_at->translatedFormat('j M') : null, $s->isVoid() ? 'Batal: '.$s->void_reason : null])->filter()->implode(' · ') }}</td>
                        <td>{{ \App\Models\Sale::paymentLabel($s->payment_method) }}</td>
                        <td class="n">{{ $rp($s->total_amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Belum ada transaksi di periode ini.</td></tr>
                @endforelse
            </tbody>
            @if($count)
                <tfoot><tr><td colspan="5">Total ({{ $count }} transaksi selesai)</td><td class="n">{{ $rp($total) }}</td></tr></tfoot>
            @endif
        </table>
    </main>
</body>
</html>

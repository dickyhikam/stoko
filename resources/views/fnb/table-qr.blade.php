<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR Meja · {{ $tenant->name }}</title>
    <style>
        /* Kartu A6-ish: 2 kolom di A4, dipotong lalu ditempel di meja */
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #0c2629; background: #f1f5f9; }
        .bar { display: flex; gap: 8px; justify-content: center; padding: 16px; }
        .bar button { height: 40px; padding: 0 18px; border-radius: 10px; border: 0; background: #0c2629; color: #fff; font-weight: 600; cursor: pointer; }
        .sheet { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(90mm, 100%), 1fr)); gap: 8mm; max-width: 200mm; margin: 0 auto 24px; padding: 0 8mm; }
        .card { background: #fff; border: 1px dashed #94a3b8; border-radius: 6mm; padding: 8mm 6mm; text-align: center; break-inside: avoid; }
        .store { font-size: 13px; font-weight: 600; opacity: .7; }
        .table { font-size: 30px; font-weight: 800; letter-spacing: -.02em; margin-top: 2mm; }
        .qr { width: 52mm; height: 52mm; margin: 5mm auto; }
        .qr svg { width: 100%; height: 100%; }
        .hint { font-size: 14px; font-weight: 600; }
        .sub { font-size: 11px; opacity: .6; margin-top: 1mm; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .sheet { padding: 0; }
        }
    </style>
</head>
<body>
    <div class="bar">
        <button type="button" onclick="window.print()">Cetak</button>
    </div>
    <div class="sheet">
        @foreach($cards as $card)
            <div class="card">
                <div class="store">{{ $tenant->name }}</div>
                <div class="table">{{ $card['name'] }}</div>
                <div class="qr">{!! $card['svg'] !!}</div>
                <div class="hint">Scan untuk lihat menu & pesan</div>
                <div class="sub">Bayar di kasir {{ \App\Support\PaymentMethods::guestQrisUrl($tenant) ? 'atau QRIS ' : '' }}setelah pesan</div>
            </div>
        @endforeach
    </div>
</body>
</html>

{{-- Gaya isi struk thermal. $scope: awalan selector saat dipakai sebagai pratinjau di halaman aplikasi,
     supaya kelas pendek (.row, .sm, …) tidak bentrok dengan gaya aplikasi. Lebar = ukuran kertas. --}}
@php $s = $scope ?? ''; @endphp
{{ $s }} .receipt {
    box-sizing: border-box;
    width: {{ $paper }}mm;
    max-width: {{ $paper }}mm;
    padding: 8mm 4mm;
    background: #fff;
    color: #000;
    font-family: 'Courier New', 'Menlo', monospace;
    font-size: 12px;
    line-height: 1.35;
    text-align: left;
}
{{ $s }} .receipt * { box-sizing: border-box; }
{{ $s }} .receipt .center { text-align: center; }
{{ $s }} .receipt .right { text-align: right; }
{{ $s }} .receipt .bold { font-weight: 700; }
{{ $s }} .receipt .lg { font-size: 14px; }
{{ $s }} .receipt .sm { font-size: 10px; }
{{ $s }} .receipt .hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
{{ $s }} .receipt .row { display: flex; justify-content: space-between; gap: 6px; }
{{-- Kanan mengalah dulu (nama panjang turun baris per kata), tapi angka tidak pernah terpotong --}}
{{ $s }} .receipt .row .l { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; }
{{ $s }} .receipt .row .r { flex: 0 1000 auto; max-width: 65%; text-align: right; overflow-wrap: break-word; }
{{ $s }} .receipt .item-name { font-weight: 600; }
{{ $s }} .receipt .logo { display: block; margin: 0 auto 6px; max-width: 60%; max-height: 18mm; object-fit: contain; filter: grayscale(1) contrast(1.15); }
{{ $s }} .receipt .qr { width: 26mm; height: 26mm; margin: 8px auto 4px; }
{{ $s }} .receipt .qr svg { display: block; width: 100%; height: 100%; }

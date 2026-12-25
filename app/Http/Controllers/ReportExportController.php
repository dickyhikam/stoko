<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Support\BusinessType;
use App\Support\SalesReport;
use App\Support\TenantContext;
use App\Support\XlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Laporan penjualan: unduh Excel untuk pembukuan, atau halaman cetak (simpan PDF lewat browser). */
class ReportExportController extends Controller
{
    /** Excel = data mentah milik usaha: riwayat lengkap di semua paket (batas Paket Gratis hanya untuk layar laporan). */
    public function excel(Request $request)
    {
        return $this->download($this->report($request, planLimit: false));
    }

    /**
     * Usaha yang paketnya habis (terkunci) tetap bisa mengambil data penjualannya.
     * Owner saja, dari halaman paket habis. Bawaan: 12 bulan terakhir; bisa memilih rentang lain.
     */
    public function archive(Request $request)
    {
        abort_if(TenantContext::current()?->isSuspended(), 403, 'Usaha ini sedang disuspend.');

        if (! $request->filled('period')) {
            $request->merge(['period' => 'custom', 'from' => now()->subDays(SalesReport::MAX_DAYS)->toDateString(), 'to' => now()->toDateString()]);
        }

        return $this->download($this->report($request, planLimit: false));
    }

    private function download(array $r)
    {
        $term = BusinessType::term('product');
        $tenant = TenantContext::current();

        $summary = [
            [XlsxWriter::bold('Laporan penjualan'), $tenant->name],
            ['Periode', SalesReport::periodLabel($r['start'], $r['end'])],
            ['Dibuat', now()],
        ];
        if ($r['clipped']) {
            $summary[] = ['Catatan', \App\Support\PlanLimits::label(\App\Support\PlanLimits::FREE).': hanya transaksi mulai '.$r['historyFrom']->translatedFormat('j M Y')];
        }
        if (BusinessType::allows('fnb_cashier')) {
            $summary[] = ['Catatan', SalesReport::RULE];
        }
        array_push($summary,
            [],
            ['Total penjualan', XlsxWriter::bold($r['total'])],
            ['Jumlah transaksi', $r['count']],
            ['Rata-rata per transaksi', $r['average']],
            ['Total diskon', $r['discount']],
            [$term.' terjual', $r['itemsSold']],
            ['Estimasi untung', $r['profit'] ?? 'Harga modal belum diisi'],
            ['Transaksi dibatalkan', $r['voidCount']],
            [],
            [XlsxWriter::bold('Metode bayar'), XlsxWriter::bold('Transaksi'), XlsxWriter::bold('Total')],
        );
        foreach ($r['byPayment'] as $method => $row) {
            $summary[] = [Sale::paymentLabel($method), $row['count'], $row['total']];
        }
        if ($r['byOrderType']->isNotEmpty()) {
            $summary[] = [];
            $summary[] = [XlsxWriter::bold('Jenis pesanan'), XlsxWriter::bold('Transaksi'), XlsxWriter::bold('Total')];
            foreach ($r['byOrderType'] as $label => $row) {
                $summary[] = [$label, $row['count'], $row['total']];
            }
        }

        // Warung: tagihan "bayar nanti" bisa dipesan di hari lain, jadi waktu pesannya ditulis juga
        $ordered = BusinessType::allows('fnb_cashier');
        // Generator: barisnya dibaca & ditulis satu per satu, tidak pernah ditampung semua di memori
        $sales = function () use ($r, $ordered) {
            yield array_map([XlsxWriter::class, 'bold'], [
                'Tanggal', 'No. transaksi', 'Kasir', 'Pelanggan', 'Meja / nama', 'Jenis pesanan', 'Metode bayar', 'Subtotal', 'Diskon', 'Total', 'Dibayar', 'Kembali', 'Hutang', 'Status', 'Alasan batal',
                ...$ordered ? ['Waktu pesan'] : [],
            ]);
            foreach ($r['sales'] as $s) {
                yield [
                    $s->reportedAt(), $s->invoice_number, $s->user?->name, $s->customer?->name,
                    trim(($s->diningTable?->name ?? '').' '.($s->customer_label ?? '')),
                    $s->orderLabel(), Sale::paymentLabel($s->payment_method),
                    (int) $s->subtotal_amount, (int) $s->discount_amount, (int) $s->total_amount,
                    (int) $s->paid_amount, (int) $s->change_amount, (int) $s->debt_amount,
                    $s->isVoid() ? 'Dibatalkan' : 'Selesai', $s->void_reason,
                    ...$ordered ? [$s->created_at] : [],
                ];
            }
        };

        // Diskon diberikan per transaksi, jadi untung per baris/barang adalah angka sebelum diskon
        $margin = $r['discount'] > 0 ? 'Untung sebelum diskon' : 'Untung';
        $items = function () use ($r, $term, $margin) {
            yield array_map([XlsxWriter::class, 'bold'], ['Tanggal', 'No. transaksi', $term, 'Pilihan / catatan', 'Jumlah', 'Harga satuan', 'Subtotal', 'Modal satuan', $margin]);
            foreach ($r['items'] as $i) {
                $extra = $i->modifiers->map(fn ($m) => $m->name.($m->quantity > 1 ? ' x'.$m->quantity : ''))->push($i->note)->filter()->implode(', ');
                yield [
                    $i->sold_at, $i->invoice_number, $i->product_name, $extra,
                    (int) $i->quantity, (int) $i->selling_price, (int) $i->subtotal, (int) $i->purchase_price,
                    (int) (($i->selling_price - $i->purchase_price) * $i->quantity),
                ];
            }
        };

        $products = [array_map([XlsxWriter::class, 'bold'], [$term, 'Terjual', 'Penjualan', $margin])];
        foreach ($r['products'] as $p) {
            $products[] = [$p['name'], $p['qty'], $p['amount'], $p['profit']];
        }

        $path = tempnam(sys_get_temp_dir(), 'lap');
        (new XlsxWriter)
            ->sheet('Ringkasan', $summary, [26, 30, 16])
            ->sheet('Transaksi', $sales(), [17, 20, 16, 18, 18, 15, 14, 12, 10, 12, 12, 10, 10, 12, 28, 17], freeze: true)
            ->sheet('Rincian '.Str::lower($term), $items(), [17, 20, 28, 30, 9, 13, 13, 13, 22], freeze: true)
            ->sheet($term.' terlaris', $products, [30, 10, 14, 22], freeze: true)
            ->save($path);

        $name = 'penjualan-'.Str::slug($tenant->name).'-'.$r['start']->format('Ymd').($r['start']->isSameDay($r['end']) ? '' : '-'.$r['end']->format('Ymd')).'.xlsx';

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function print(Request $request)
    {
        return view('reports.print', $this->report($request) + [
            'tenant' => TenantContext::current(),
            'term'   => BusinessType::term('product'),
        ]);
    }

    private function report(Request $request, bool $planLimit = true): array
    {
        $data = $request->validate([
            'period' => ['nullable', 'in:'.implode(',', array_keys(SalesReport::PERIODS))],
            'from'   => ['nullable', 'date_format:Y-m-d'],
            'to'     => ['nullable', 'date_format:Y-m-d'],
        ]);

        return SalesReport::build(...[...SalesReport::range($data['period'] ?? 'today', $data['from'] ?? null, $data['to'] ?? null), $planLimit]);
    }
}

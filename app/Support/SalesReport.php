<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Data laporan penjualan untuk diunduh (Excel) atau dicetak (simpan PDF).
 * Hitungannya sama dengan halaman Laporan: total dari transaksi selesai, void & tagihan
 * belum dibayar tidak dihitung, dan batas riwayat paket tetap berlaku. Tanggalnya = tanggal dibayar (Sale::scopePaidBetween).
 */
class SalesReport
{
    public const PERIODS = [
        'today'      => 'Hari ini',
        'week'       => 'Minggu ini',
        'month'      => 'Bulan ini',
        'last_month' => 'Bulan lalu',
        'custom'     => 'Pilih tanggal',
    ];

    public const MAX_DAYS = 366;

    /** Ditulis di Laporan, cetakan, dan Excel warung. */
    public const RULE = 'Tagihan "bayar nanti" dihitung di hari dibayarnya, sama dengan Shift.';

    private const CHUNK = 500;

    /** Dijumlahkan dulu, baru dikurangi: kolomnya unsigned, jadi (jual - beli) per baris error di MySQL kalau ada yang dijual di bawah modal. */
    private const MARGIN = 'SUM(sale_items.selling_price * sale_items.quantity) - SUM(sale_items.purchase_price * sale_items.quantity)';

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(string $period, ?string $from = null, ?string $to = null): array
    {
        $range = match ($period) {
            'week'       => [now()->startOfWeek(), now()->endOfWeek()],
            'month'      => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'custom'     => [Carbon::parse($from ?: 'today')->startOfDay(), Carbon::parse($to ?: 'today')->endOfDay()],
            default      => [now()->startOfDay(), now()->endOfDay()],
        };
        if ($range[1]->lt($range[0])) {
            $range = [$range[1]->copy()->startOfDay(), $range[0]->copy()->endOfDay()];
        }
        // Paling lama MAX_DAYS hari kalender, dihitung dari hari terakhir (layar Unduh memberi tahu saat rentangnya dipotong)
        $earliest = $range[1]->copy()->subDays(self::MAX_DAYS - 1)->startOfDay();
        if ($range[0]->lt($earliest)) {
            $range[0] = $earliest;
        }

        return $range;
    }

    /**
     * @param  bool  $planLimit  false = abaikan batas riwayat paket. Dipakai unduhan Excel:
     *                           data mentah milik usaha tidak pernah dikunci, yang dibatasi hanya layar laporan.
     */
    public static function build(Carbon $start, Carbon $end, bool $planLimit = true): array
    {
        // Paket dengan batas riwayat: transaksi lebih lama tidak ikut (datanya tetap tersimpan)
        $historyFrom = $planLimit ? PlanLimits::historyFrom(TenantContext::current()) : null;
        $clipped = $historyFrom && $start->lt($historyFrom);
        $from = $clipped ? $historyFrom->copy() : $start;

        // Angkanya dijumlahkan database dan barisnya dibaca bertahap: arsip setahun bisa puluhan ribu transaksi
        $sales = fn () => Sale::listedBetween($from, $end);
        $completed = fn () => $sales()->where('status', Sale::STATUS_COMPLETED);
        $items = fn () => SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', TenantContext::id())
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.paid_at', [$from, $end]);

        $sum = $completed()->toBase()->selectRaw('COUNT(*) as trx, SUM(total_amount) as total, SUM(discount_amount) as discount')->first();
        $total = (int) $sum->total;
        $count = (int) $sum->trx;

        return [
            'start'       => $start,
            'end'         => $end,
            'clipped'     => $clipped,
            'historyFrom' => $historyFrom,
            'sales'       => $sales()->where('status', '!=', Sale::STATUS_OPEN)
                ->with(['user:id,name', 'customer:id,name', 'diningTable:id,name'])
                ->orderByRaw('COALESCE(paid_at, created_at)')->orderBy('id')->lazy(self::CHUNK),
            'items'       => self::lines($completed),
            'total'       => $total,
            'count'       => $count,
            'average'     => $count ? (int) round($total / $count) : 0,
            'discount'    => (int) $sum->discount,
            'itemsSold'   => (int) $items()->sum('sale_items.quantity'),
            // Tanpa harga modal (menu warung biasanya 0) estimasi untung menyesatkan
            'profit'      => $items()->where('sale_items.purchase_price', '>', 0)->exists()
                ? (self::profit([TenantContext::id()], $from, $end)[TenantContext::id()] ?? 0) : null,
            'voidCount'   => $sales()->where('status', Sale::STATUS_VOID)->count(),
            'byPayment'   => self::byPayment($from, $end),
            'byOrderType' => $completed()->selectRaw('order_type, channel, COUNT(*) as trx, SUM(total_amount) as total')
                ->groupBy('order_type', 'channel')->get()->filter(fn ($s) => $s->orderLabel())->groupBy(fn ($s) => $s->orderLabel())
                ->map(fn ($g) => ['count' => (int) $g->sum('trx'), 'total' => (int) $g->sum('total')])->sortByDesc('total'),
            // Untung per barang belum dikurangi diskon: diskon diberikan per transaksi, bukan per barang
            'products'    => $items()->toBase()
                ->selectRaw('sale_items.product_name as name, SUM(sale_items.quantity) as qty, SUM(sale_items.subtotal) as amount, '.self::MARGIN.' as profit')
                ->groupBy('sale_items.product_name')->orderByDesc('qty')->orderBy('name')->get()
                ->map(fn ($p) => ['name' => $p->name, 'qty' => (int) $p->qty, 'amount' => (int) $p->amount, 'profit' => (int) $p->profit]),
        ];
    }

    /** Baris barang terjual, urut waktu transaksi, bersama transaksinya. @return LazyCollection<int, SaleItem> */
    private static function lines(callable $completed): LazyCollection
    {
        return LazyCollection::make(function () use ($completed) {
            foreach ($completed()->with('items.modifiers:id,sale_item_id,name,quantity')->orderBy('paid_at')->orderBy('id')->lazy(self::CHUNK) as $sale) {
                foreach ($sale->items as $item) {
                    yield $item->setAttribute('invoice_number', $sale->invoice_number)->setAttribute('sold_at', $sale->reportedAt());
                }
            }
        });
    }

    /**
     * Untung = (harga jual − harga beli) × jumlah, dikurangi diskon & tukar poin (tercatat di transaksinya, bukan di barisnya).
     * Dipakai Beranda, Laporan, Semua cabang, Excel, dan cetak supaya angkanya selalu sama.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, int>  [tenant_id => untung]
     */
    public static function profit(array $tenantIds, Carbon $from, Carbon $to): array
    {
        $margin = SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.tenant_id', $tenantIds)->where('sales.status', Sale::STATUS_COMPLETED)->whereBetween('sales.paid_at', [$from, $to])
            ->selectRaw('sales.tenant_id, '.self::MARGIN.' as profit')->groupBy('sales.tenant_id')->pluck('profit', 'tenant_id');
        $discount = Sale::withoutGlobalScopes()->completed()->whereIn('tenant_id', $tenantIds)->paidBetween($from, $to)
            ->selectRaw('tenant_id, SUM(discount_amount) as discount')->groupBy('tenant_id')->pluck('discount', 'tenant_id');

        return $margin->map(fn ($m, $id) => (int) $m - (int) ($discount[$id] ?? 0))->all();
    }

    /**
     * Seberapa lengkap harga modal pada penjualan periode ini. Tanpa harga modal, untung = omzet dan menyesatkan.
     *
     * @param  list<int>  $tenantIds
     * @return array<int, array{priced:int, missing:int}>  [tenant_id => baris bermodal, jumlah barang/menu terjual yang belum bermodal]
     */
    public static function costGaps(array $tenantIds, Carbon $from, Carbon $to): array
    {
        return SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.tenant_id', $tenantIds)->where('sales.status', Sale::STATUS_COMPLETED)->whereBetween('sales.paid_at', [$from, $to])
            ->selectRaw('sales.tenant_id, SUM(CASE WHEN sale_items.purchase_price > 0 THEN 1 ELSE 0 END) as priced, '
                .'COUNT(DISTINCT CASE WHEN sale_items.purchase_price > 0 THEN NULL ELSE sale_items.product_name END) as missing')
            ->groupBy('sales.tenant_id')->toBase()->get()
            ->mapWithKeys(fn ($r) => [(int) $r->tenant_id => ['priced' => (int) $r->priced, 'missing' => (int) $r->missing]])->all();
    }

    /**
     * Penjualan per metode bayar untuk toko yang sedang dibuka. Uang muka transaksi hutang dihitung sebagai tunai dan
     * hanya sisanya yang hutang, sama dengan Shift. Transaksi seperti itu terhitung di kedua metode.
     *
     * @return Collection<string, array{count:int, total:int}>  [metode => ...], terbesar dulu
     */
    public static function byPayment(Carbon $from, Carbon $to): Collection
    {
        $completed = fn () => Sale::completed()->paidBetween($from, $to);
        $rows = $completed()->toBase()->selectRaw('payment_method, COUNT(*) as trx, SUM(total_amount) as total')
            ->groupBy('payment_method')->get()
            ->mapWithKeys(fn ($r) => [$r->payment_method => ['count' => (int) $r->trx, 'total' => (int) $r->total]])->all();

        if (isset($rows['hutang'])) {
            $debts = $completed()->where('payment_method', 'hutang')->withSum('payments', 'amount')
                ->select(['id', 'payment_method', 'paid_amount', 'change_amount'])->lazyById(self::CHUNK);
            foreach ($debts as $sale) {
                if (($cash = $sale->cashAtCheckout()) > 0) {
                    $rows['tunai'] ??= ['count' => 0, 'total' => 0];
                    $rows['tunai']['count']++;
                    $rows['tunai']['total'] += $cash;
                    $rows['hutang']['total'] -= $cash;
                }
            }
        }

        return collect($rows)->sortByDesc('total');
    }

    public static function periodLabel(Carbon $start, Carbon $end): string
    {
        return $start->isSameDay($end)
            ? $start->translatedFormat('j F Y')
            : $start->translatedFormat('j M Y').' – '.$end->translatedFormat('j M Y');
    }
}

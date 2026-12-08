<?php

namespace App\Support;

use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Data laporan penjualan untuk diunduh (Excel) atau dicetak (simpan PDF).
 * Hitungannya sama dengan halaman Laporan: total dari transaksi selesai, void & tagihan
 * belum dibayar tidak dihitung, dan batas riwayat paket tetap berlaku.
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
        if ($range[0]->diffInDays($range[1]) > self::MAX_DAYS) {
            $range[0] = $range[1]->copy()->subDays(self::MAX_DAYS)->startOfDay();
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

        /** @var Collection<int, Sale> $sales */
        $sales = Sale::with(['user:id,name', 'customer:id,name', 'diningTable:id,name'])
            ->whereBetween('created_at', [$from, $end])->where('status', '!=', Sale::STATUS_OPEN)
            ->orderBy('created_at')->get();
        $completed = $sales->where('status', Sale::STATUS_COMPLETED);

        $items = SaleItem::with('modifiers:id,sale_item_id,name,quantity')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', TenantContext::id())
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$from, $end])
            ->orderBy('sales.created_at')
            ->get(['sale_items.*', 'sales.invoice_number', 'sales.created_at as sold_at']);

        $total = (int) $completed->sum('total_amount');
        $count = $completed->count();
        $profit = (int) $items->sum(fn ($i) => ($i->selling_price - $i->purchase_price) * $i->quantity);
        $group = fn ($g) => ['count' => $g->count(), 'total' => (int) $g->sum('total_amount')];

        return [
            'start'       => $start,
            'end'         => $end,
            'clipped'     => $clipped,
            'historyFrom' => $historyFrom,
            'sales'       => $sales,
            'items'       => $items,
            'total'       => $total,
            'count'       => $count,
            'average'     => $count ? intdiv($total, $count) : 0,
            'discount'    => (int) $completed->sum('discount_amount'),
            'itemsSold'   => (int) $items->sum('quantity'),
            // Tanpa harga modal (menu warung biasanya 0) estimasi untung menyesatkan
            'profit'      => $items->contains(fn ($i) => $i->purchase_price > 0) ? $profit : null,
            'voidCount'   => $sales->where('status', Sale::STATUS_VOID)->count(),
            'byPayment'   => $completed->groupBy('payment_method')->map($group)->sortByDesc('total'),
            'byOrderType' => $completed->filter(fn ($s) => $s->orderLabel())->groupBy(fn ($s) => $s->orderLabel())->map($group)->sortByDesc('total'),
            'products'    => $items->groupBy('product_name')->map(fn ($g, $name) => [
                'name'   => $name,
                'qty'    => (int) $g->sum('quantity'),
                'amount' => (int) $g->sum('subtotal'),
                'profit' => (int) $g->sum(fn ($i) => ($i->selling_price - $i->purchase_price) * $i->quantity),
            ])->sortByDesc('qty')->values(),
        ];
    }

    public static function periodLabel(Carbon $start, Carbon $end): string
    {
        return $start->isSameDay($end)
            ? $start->translatedFormat('j F Y')
            : $start->translatedFormat('j M Y').' – '.$end->translatedFormat('j M Y');
    }
}

<?php

namespace App\Support;

use App\Models\BusinessCost;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Ingredient;
use App\Models\IngredientCountItem;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RecipeItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleItemModifier;
use App\Models\SalesChannel;
use App\Models\StockMovement;
use App\Models\StockOpnameItem;
use App\Models\Tenant;
use App\Services\RecipeService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Analisa usaha satu bulan: omzet sampai laba bersih, minimal jualan, balik modal, dan ke mana uangnya.
 * Barang/menu dihitung BusinessItems, jam ramai BusinessHours, kalimat kesimpulan & sarannya BusinessAdvice.
 *
 * Angka diambil dari transaksi selesai (void & tagihan belum dibayar tidak ikut, sama dengan Laporan).
 * Biaya rutin, modal awal, dan potongan ojol diisi pemilik. Yang dihitung hanya toko yang sedang dibuka.
 */
final class BusinessAnalysis
{
    /** Hari jualan penuh paling sedikit sebelum untung/rugi dan perkiraannya disimpulkan. */
    public const MIN_DAYS = 5;

    /** Balik modal & batas ambil uang menunggu sebulan data: minggu-minggu pertama biasanya belum menggambarkan hari biasa. */
    public const PACE_DAYS = 30;

    /** Kalau lebih dari 10% penjualan belum punya harga modal, untung/rugi belum bisa dipastikan. */
    public const MAX_UNKNOWN = .10;

    /** Menu & jam ramai bulan berjalan dilihat dari 30 hari terakhir, supaya awal bulan tidak kosong. */
    public const WINDOW = 30;

    /** Penjualan sebelum jam 5 pagi dianggap lanjutan buka semalam. */
    public const NIGHT_ENDS = 5;

    /**
     * Modal satu satuan: harga modal saat terjual. Dua pengecualian memakai harga modal sekarang:
     * terjual sebelum harga modalnya diisi (supaya untungnya tidak dibesar-besarkan), dan modal salah ketik yang sudah dibetulkan
     * (modal lamanya jauh di atas harga jual, yang sekarang di bawahnya; batasnya sama dengan BusinessItems::typos).
     */
    public const COST = '(CASE WHEN products.purchase_price > 0 AND products.purchase_price < sale_items.selling_price AND sale_items.purchase_price >= sale_items.selling_price * 1.3 THEN products.purchase_price
        WHEN sale_items.purchase_price > 0 THEN sale_items.purchase_price ELSE COALESCE(products.purchase_price, 0) END)';

    /** Modalnya sudah diketahui? Barang yang sudah dihapus dilihat dari catatan penjualannya. */
    private const KNOWN = '(COALESCE(products.purchase_price, 0) > 0 OR (products.id IS NULL AND sale_items.purchase_price > 0))';

    private bool $fnb;

    /** Hari pertama yang dihitung: penjualan pertama, atau batas riwayat paket. */
    private Carbon $first;

    /** Hari terakhir yang dihitung. */
    private Carbon $last;

    /** Riwayat terpotong batas paket: yang terkumpul sebelum itu tidak diketahui. */
    private bool $clipped = false;

    /** @var array<string, array<string, array<string, int|float>>>  [bulan][tanggal] => angka; hari tanpa penjualan tidak ada */
    private array $days = [];

    /** @var array<string, array<string, array{sales:int, trx:int, fee:float}>>  [bulan][kode aplikasi ojol] */
    private array $ojol = [];

    /** @var array<string, int>  [bulan] => rupiah */
    private array $shrink = [];

    /** @var Collection<string, BusinessCost> */
    private Collection $costLists;

    /** @var Collection<string, SalesChannel> */
    private Collection $channels;

    private function __construct(private readonly Tenant $tenant) {}

    /**
     * Analisa toko yang sedang dibuka.
     *
     * @param  ?string  $month  "2026-12"; kosong atau tidak ada datanya = bulan terakhir yang ada penjualannya
     * @return array<string, mixed>|null  null = belum ada penjualan sama sekali
     */
    public static function month(?string $month = null): ?array
    {
        $self = new self(TenantContext::current());

        return $self->load() ? $self->build($month) : null;
    }

    /** Jumlah hari kalender, hari pertama & terakhir ikut. */
    public static function daysBetween(Carbon $from, Carbon $to): int
    {
        return (int) round($from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay())) + 1;
    }

    /** Baris barang/menu dari transaksi selesai dalam rentang waktu, lengkap dengan data barangnya sekarang. */
    public static function sold(Carbon $from, Carbon $to): Builder
    {
        return SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.tenant_id', TenantContext::id())->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->toBase();
    }

    /** Baca penjualan & modal per hari sejak penjualan pertama. */
    private function load(): bool
    {
        $first = Sale::completed()->min('created_at');
        if (! $first) {
            return false;
        }
        $this->fnb = BusinessType::isFnb($this->tenant);
        $this->first = Carbon::parse($first)->startOfDay();
        $limit = PlanLimits::historyFrom($this->tenant);
        if ($limit && $this->first->lt($limit)) {
            [$this->first, $this->clipped] = [$limit->copy()->startOfDay(), true];
        }
        // Hari ini baru dihitung setelah ada penjualannya: pagi sebelum buka tidak dianggap hari tanpa pembeli
        $this->last = Sale::completed()->where('created_at', '>=', today())->exists() ? today() : today()->subDay();
        $range = [$this->first, $this->last->copy()->endOfDay()];

        $this->costLists = BusinessCost::all()->keyBy('month');
        $this->channels = BusinessType::allows('channel_prices', $this->tenant) ? SalesChannel::all()->keyBy('code') : collect();
        $bag = $this->bagCost();

        foreach (Sale::completed()->whereBetween('created_at', $range)
            ->selectRaw("SUBSTR(created_at, 1, 10) as d, channel, COUNT(*) as trx, MAX(SUBSTR(created_at, 12, 2)) as hour, SUM(total_amount) as total, SUM(discount_amount) as discount, SUM(CASE WHEN order_type = 'takeaway' THEN 1 ELSE 0 END) as bags")
            ->groupBy('d', 'channel')->orderBy('d')->toBase()->get() as $r) {
            $m = substr($r->d, 0, 7);
            $day = $this->days[$m][$r->d] ?? ['open' => 0, 'sales' => 0, 'discount' => 0, 'trx' => 0, 'fee' => 0.0, 'hpp' => 0.0, 'items' => 0, 'known' => 0];
            $fee = $r->channel ? (int) $r->total * ($this->channels[$r->channel]->commission_percent ?? 20) / 100 : 0;
            // Warung malam: pembeli lewat tengah malam masih bagian dari buka kemarin, bukan hari buka baru
            $before = Carbon::parse($r->d)->subDay()->toDateString();
            $tail = (int) $r->hour < self::NIGHT_ENDS && isset($this->days[substr($before, 0, 7)][$before]);
            $day['open'] = max($day['open'], $tail ? 0 : 1);
            $day['sales'] += (int) $r->total;
            $day['discount'] += (int) $r->discount;
            $day['trx'] += (int) $r->trx;
            $day['fee'] += $fee;
            $day['hpp'] += (int) $r->bags * $bag;
            $this->days[$m][$r->d] = $day;
            if ($r->channel) {
                $sum = $this->ojol[$m][$r->channel] ?? ['sales' => 0, 'trx' => 0, 'fee' => 0.0];
                $this->ojol[$m][$r->channel] = ['sales' => $sum['sales'] + (int) $r->total, 'trx' => $sum['trx'] + (int) $r->trx, 'fee' => $sum['fee'] + $fee];
            }
        }
        if ($this->days === []) {
            return false;   // semua penjualannya lebih lama dari batas riwayat paket
        }
        foreach (self::sold($this->first, $this->last)
            ->selectRaw('SUBSTR(sales.created_at, 1, 10) as d, SUM(sale_items.quantity * '.self::COST.') as hpp, SUM(sale_items.subtotal) as items, SUM(CASE WHEN '.self::KNOWN.' THEN sale_items.subtotal ELSE 0 END) as known')
            ->groupBy('d')->get() as $r) {
            $day = &$this->days[substr($r->d, 0, 7)][$r->d];
            $day = ['hpp' => $day['hpp'] + (int) $r->hpp, 'items' => (int) $r->items, 'known' => (int) $r->known] + $day;
            unset($day);
        }
        $this->shrink = $this->fnb ? $this->lostIngredients($range) : $this->lostGoods($range);

        return true;
    }

    /** Biaya kemasan satu pesanan bungkus (mis. 1 kresek). Kemasan per menu sudah ikut di modal menunya. */
    private function bagCost(): float
    {
        $bags = $this->fnb ? RecipeService::orderPackaging($this->tenant) : [];

        return $bags === [] ? 0.0 : (float) Ingredient::whereIn('id', array_keys($bags))->get()->sum(fn ($i) => $i->unitCost() * $bags[$i->id]);
    }

    /**
     * Bahan yang habis di luar resep (terbuang, basi, takaran kelebihan) menurut hitung sisa & hitung ulang stok.
     * Per bahan dijumlah dulu sebulan, jadi salah hitung yang dibetulkan tidak dianggap hilang. Kelebihan stok biasanya
     * belanja yang tidak dicatat, jadi tidak mengurangi susut bahan lain.
     *
     * @return array<string, int>
     */
    private function lostIngredients(array $range): array
    {
        $net = [];
        foreach (IngredientCountItem::query()->join('fnb_ingredient_counts', 'fnb_ingredient_counts.id', '=', 'fnb_ingredient_count_items.count_id')
            ->where('fnb_ingredient_counts.tenant_id', $this->tenant->id)->whereBetween('fnb_ingredient_counts.created_at', $range)
            ->selectRaw('SUBSTR(fnb_ingredient_counts.created_at, 1, 7) as m, ingredient_id, SUM((counted - expected) * unit_cost) as v')
            ->groupBy('m', 'ingredient_id')->toBase()->get() as $r) {
            $net[$r->m][$r->ingredient_id] = (float) $r->v;
        }
        $recounts = IngredientMovement::where('type', 'adjust')->where('note', RecipeService::RECOUNT)->whereBetween('created_at', $range)
            ->selectRaw('SUBSTR(created_at, 1, 7) as m, ingredient_id, SUM(quantity) as q')->groupBy('m', 'ingredient_id')->toBase()->get();
        $costs = $recounts->isEmpty() ? collect() : Ingredient::whereIn('id', $recounts->pluck('ingredient_id'))->get()->keyBy('id')->map->unitCost();
        foreach ($recounts as $r) {
            $net[$r->m][$r->ingredient_id] = ($net[$r->m][$r->ingredient_id] ?? 0) + $r->q * ($costs[$r->ingredient_id] ?? 0);
        }
        if ($net === []) {
            return [];
        }
        // Ada menu yang modalnya diketik sendiri: bahan yang tidak ada di resep mana pun sudah termasuk di situ, jangan dihitung dua kali
        if (Product::active()->where('purchase_price', '>', 0)->whereDoesntHave('recipeItems', fn ($q) => $q->where('takeaway_only', false))->exists()) {
            $inRecipes = RecipeItem::whereIn('product_id', Product::select('id'))->distinct()->pluck('ingredient_id')->flip()->all() + RecipeService::orderPackaging($this->tenant);
            $net = array_map(fn ($rows) => array_intersect_key($rows, $inRecipes), $net);
        }

        return array_map(fn ($rows) => (int) round(-array_sum(array_filter($rows, fn ($v) => $v < 0))), $net);
    }

    /**
     * Barang hilang menurut stok opname (kurang dikurangi lebih) ditambah stok keluar yang dicatat sendiri (rusak, kedaluwarsa, dipakai).
     *
     * @return array<string, int>
     */
    private function lostGoods(array $range): array
    {
        $lost = [];
        // Selisih bisa minus sedangkan harga modal unsigned: dikalikan langsung, MySQL menolak (error 1690). Karena itu ABS + CASE
        foreach (StockOpnameItem::query()->join('stock_opnames', 'stock_opnames.id', '=', 'stock_opname_items.stock_opname_id')
            ->join('products', 'products.id', '=', 'stock_opname_items.product_id')
            ->where('stock_opnames.tenant_id', $this->tenant->id)->where('stock_opnames.status', 'posted')->whereBetween('stock_opnames.posted_at', $range)
            ->selectRaw('SUBSTR(stock_opnames.posted_at, 1, 7) as m, SUM(CASE WHEN difference < 0 THEN ABS(difference) * products.purchase_price ELSE 0 END) as less, SUM(CASE WHEN difference > 0 THEN ABS(difference) * products.purchase_price ELSE 0 END) as more')
            ->groupBy('m')->toBase()->get() as $r) {
            $lost[$r->m] = max(0, (int) $r->less - (int) $r->more);
        }
        foreach (StockMovement::query()->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->where('stock_movements.type', 'out')->whereNull('stock_movements.reference_id')->whereBetween('stock_movements.created_at', $range)
            ->selectRaw('SUBSTR(stock_movements.created_at, 1, 7) as m, SUM(ABS(stock_movements.quantity) * products.purchase_price) as v')
            ->groupBy('m')->toBase()->get() as $r) {
            $lost[$r->m] = ($lost[$r->m] ?? 0) + (int) $r->v;
        }

        return $lost;
    }

    /** @return array<string, mixed> */
    private function build(?string $month): array
    {
        $months = array_keys($this->days);
        $i = array_search($month, $months, true);
        $i = $i === false ? count($months) - 1 : $i;
        $all = array_map(fn ($m) => $this->statement($m), $months);
        $s = $all[$i];
        // Menu, stok, dan jam ramai: bulan itu, atau 30 hari terakhir untuk bulan berjalan
        $from = $s['running'] ? $this->last->copy()->subDays(self::WINDOW - 1)->max($this->first) : $s['from'];
        $before = $all[$i - 1] ?? null;
        $pace = $this->pace($all);
        $inWindow = array_filter(array_keys(array_merge(...array_values($this->days))), fn ($d) => $d >= $from->toDateString() && $d <= $s['to']->toDateString() && $d < today()->toDateString());

        $a = [
            'fnb'       => $this->fnb,
            'newest'    => $i === count($months) - 1,
            'prevMonth' => $months[$i - 1] ?? null,
            'nextMonth' => $months[$i + 1] ?? null,
            'clipped'   => $this->clipped,
            'window'    => ['from' => $from, 'to' => $s['to'], 'days' => self::daysBetween($from, $s['to'])],
            'ready'     => count($inWindow) >= self::MIN_DAYS,   // cukup hari untuk menilai laris tidaknya barang
            'coverage'  => $this->coverage($s),
            'trend'     => $before && $before['perDay'] > 0 && min($s['fullOpen'], $before['fullOpen']) >= self::MIN_DAYS
                ? ['month' => $before['month'], 'perDay' => $before['perDay'], 'percent' => ($s['perDay'] / $before['perDay'] - 1) * 100] : null,
            'items'     => BusinessItems::between($from, $s['to'], $this->channels),
            'hours'     => BusinessHours::between($from, $s['to']),
            'extras'    => $this->extras($s),
            'gap'       => $this->gap($s),
            'pace'      => $pace,
            'paceFrom'  => array_slice($all, -3)[0]['from'],
            'payback'   => $this->payback($all, $pace),
            'cash'      => $this->cash($s),
            'history'   => $this->clipped ? [] : array_slice($all, -6),   // bulan yang terpotong batas paket akan terlihat turun
            'debt'      => Customer::where('debt_balance', '>', 0)->selectRaw('COUNT(*) as people, COALESCE(SUM(debt_balance), 0) as total')->toBase()->first(),
        ] + $s;

        return $a + BusinessAdvice::from($a);
    }

    /**
     * Laba rugi satu bulan. Bulan berjalan: biaya baru dihitung sampai hari terakhir yang ada datanya.
     *
     * @return array<string, mixed>
     */
    private function statement(string $month): array
    {
        $rows = $this->days[$month];
        $start = Carbon::parse($month.'-01');
        $end = $start->copy()->endOfMonth()->startOfDay();
        $from = $this->first->gt($start) ? $this->first : $start;
        $to = $this->last->lt($end) ? $this->last : $end;
        $running = $end->gte(today());
        $days = self::daysBetween($from, $to);
        $planDays = self::daysBetween($from, $end);

        // Hari ini belum selesai: ikut di jumlah, tapi tidak di rata-rata & perkiraan, supaya pagi hari tidak terlihat sepi
        $full = array_filter($rows, fn ($d) => $d < today()->toDateString(), ARRAY_FILTER_USE_KEY);
        $fullDays = $days - ($to->isToday() ? 1 : 0);
        $open = array_sum(array_column($rows, 'open'));
        $fullOpen = array_sum(array_column($full, 'open'));
        $planOpen = max(1, $open, $fullDays > 0 ? $fullOpen / $fullDays * $planDays : $planDays);
        $sum = fn (string $key, ?array $in = null) => array_sum(array_column($in ?? $rows, $key));
        // hpp & fee dibulatkan dulu, supaya angka yang tampil kalau dijumlah ulang tetap pas
        $profit = fn (?array $in = null) => $sum('sales', $in) - (int) round($sum('hpp', $in)) - (int) round($sum('fee', $in));
        [$sales, $gross, $fullGross] = [$sum('sales'), $profit(), $profit($full)];

        $items = BusinessCost::pick($this->costLists, $month);
        $costs = [];
        $steady = $fullGross;   // laba hari-hari yang sudah selesai, tanpa biaya sekali saja: dasar perkiraan balik modal
        foreach ($items ?? [] as $item) {
            $monthly = BusinessCost::monthly($item, $start->daysInMonth, $planOpen);
            // Bulan pertama: sewa & gaji hanya dihitung sejak toko mulai berjualan
            [$amount, $plan, $done] = match ($item['period']) {
                'once'  => [$item['amount'], $item['amount'], 0],
                'day'   => [$item['amount'] * $open, $monthly, $item['amount'] * $fullOpen],
                default => [$monthly * $days / $start->daysInMonth, $monthly * $planDays / $start->daysInMonth, $monthly * $fullDays / $start->daysInMonth],
            };
            $steady -= $done;
            $costs[] = ['kind' => $item['kind'], 'name' => $item['name'], 'period' => $item['period'], 'amount' => (int) round($amount), 'full' => (int) round($plan), 'monthly' => (int) round($monthly)];
        }
        if ($shrink = $this->shrink[$month] ?? 0) {
            $steady -= $shrink;
            $costs[] = ['kind' => 'shrink', 'name' => $this->fnb ? 'Bahan susut atau terpakai di luar resep' : 'Barang hilang, rusak, atau dikeluarkan', 'period' => null, 'amount' => $shrink, 'full' => $shrink, 'monthly' => $shrink];
        }
        usort($costs, fn ($a, $b) => $b['full'] <=> $a['full']);
        $cost = array_sum(array_column($costs, 'amount'));
        $fullCost = array_sum(array_column($costs, 'full'));

        $net = $gross - $cost;
        $rate = $sales > 0 ? $gross / $sales : 0.0;
        $unknown = $sum('items') > 0 ? 1 - $sum('known') / $sum('items') : 0.0;
        // Hari ini tidak ikut dirata-rata, kecuali hasilnya sudah melebihi hari biasa: kelebihannya sudah pasti didapat
        $average = $fullDays > 0 ? $fullGross / $fullDays : 0;
        $extra = $to->isToday() ? max(0, $gross - $fullGross - $average) : 0;
        $forecast = $running && $fullOpen >= self::MIN_DAYS ? (int) round($average * $planDays + $extra) - $fullCost : null;

        return [
            'month'   => $start, 'key' => $month, 'from' => $from, 'to' => $to, 'running' => $running, 'partial' => $from->gt($start),
            'days'    => $days, 'planDays' => $planDays, 'openDays' => $open, 'fullDays' => $fullDays, 'fullOpen' => $fullOpen,
            'sales'   => $sales, 'discount' => $sum('discount'), 'trx' => $sum('trx'), 'basket' => (int) round($sales / $sum('trx')),
            'hpp'     => (int) round($sum('hpp')), 'fee' => (int) round($sum('fee')), 'ojol' => $this->ojol[$month] ?? [],
            'gross'   => $gross, 'fullGross' => $fullGross, 'extra' => $extra, 'rate' => $rate, 'unknown' => $unknown,
            'filled'  => $items !== null, 'costs' => $costs, 'cost' => $cost, 'fullCost' => $fullCost, 'shrink' => $shrink,
            'once'    => array_values(array_filter($costs, fn ($c) => $c['period'] === 'once')),
            'net'     => $net, 'steady' => $steady, 'forecast' => $forecast,
            // Rata-rata omzet per hari buka, dan minimalnya supaya tidak rugi
            'perDay'  => $fullOpen > 0 ? $sum('sales', $full) / $fullOpen : $sales / max(1, $open),
            'need'    => $rate > 0 && $fullCost > 0 ? (int) ceil($fullCost / $rate / $planOpen) : null,
            'rows'    => $rows,
            'verdict' => match (true) {
                $unknown > self::MAX_UNKNOWN => 'unsure',     // harga modal banyak yang kosong
                $items === null              => 'unfilled',   // biaya belum pernah diisi
                $fullOpen < self::MIN_DAYS   => 'early',
                $running                     => $forecast >= 0 ? 'up' : 'down',
                default                      => $net >= 0 ? 'profit' : 'loss',
            },
        ];
    }

    /** Sejak tanggal berapa laba kotor menutup biaya sebulan penuh, atau kira-kira kapan. */
    private function coverage(array $s): ?array
    {
        if (! $s['filled'] || $s['fullCost'] <= 0 || $s['verdict'] === 'unsure') {
            return null;
        }
        $sum = 0;
        $date = null;
        foreach ($s['rows'] as $d => $r) {
            $sum += $r['sales'] - $r['hpp'] - $r['fee'];
            $date = round($sum) >= $s['fullCost'] ? ($date ?? Carbon::parse($d)) : null;   // sempat tertutup lalu turun lagi: cari tanggal berikutnya
        }
        $done = $date !== null;
        if (! $done && $s['forecast'] !== null && $s['fullGross'] > 0) {
            $more = (int) ceil(($s['fullCost'] - $s['fullGross'] - $s['extra']) / ($s['fullGross'] / $s['fullDays']));
            $guess = $s['from']->copy()->addDays($s['fullDays'] - 1 + $more)->max(today());
            $date = $guess->isSameMonth($s['month']) ? $guess : null;   // null = belum tertutup sampai akhir bulan
        }

        return ['done' => $done, 'date' => $date, 'percent' => (int) max(0, min(100, floor($s['gross'] / $s['fullCost'] * 100))), 'left' => max(0, $s['fullCost'] - $s['gross'])];
    }

    /** Laba bersih rata-rata sebulan dari 3 bulan terakhir (hari yang sudah selesai saja, tanpa biaya sekali saja). */
    private function pace(array $all): ?int
    {
        $recent = array_slice($all, -3);
        $days = array_sum(array_column($recent, 'fullDays'));
        $sure = collect($recent)->every(fn ($s) => $s['filled'] && $s['verdict'] !== 'unsure');

        return $sure && $days >= self::PACE_DAYS ? (int) round(array_sum(array_column($recent, 'steady')) / $days * 30) : null;
    }

    /**
     * Balik modal dari laba bersih yang terkumpul sejak penjualan pertama, per hari ini (tidak ikut bulan yang dilihat).
     * Bulan tanpa penjualan tercatat tidak ikut: tidak diketahui tokonya tutup atau hanya tidak dicatat.
     *
     * @return array{state:string, capital:int, back:int, percent:int, from:Carbon, since:?Carbon, months:?int}|null  null = modal awal belum diisi
     */
    private function payback(array $all, ?int $pace): ?array
    {
        $capital = (int) $this->tenant->startup_capital;
        if ($capital <= 0) {
            return null;
        }
        $back = 0;
        $since = null;
        foreach ($all as $s) {
            $back += $s['net'];
            $since = $back >= $capital ? ($since ?? $s['month']) : null;
        }

        return [
            'state' => match (true) {
                $this->clipped                                          => 'clipped',
                ! $all[0]['filled']                                     => 'unfilled',
                in_array('unsure', array_column($all, 'verdict'), true) => 'unsure',
                $pace === null                                          => 'soon',
                $since !== null                                         => 'done',
                $pace <= 0                                              => 'never',
                default                                                 => 'months',
            },
            'capital' => $capital, 'back' => $back, 'percent' => (int) max(0, min(100, floor($back / $capital * 100))),
            'from'    => $this->first, 'since' => $since, 'months' => $pace > 0 ? max(0, (int) ceil(($capital - $back) / $pace)) : null,
        ];
    }

    /**
     * Laba bukan uang di tangan: sebagian bisa jadi stok atau masih dihutang pembeli.
     *
     * @return array{stock:int, debt:int, left:int}|null  null = belanjanya (hampir) tidak dicatat, jadi tidak bisa ditelusuri
     */
    private function cash(array $s): ?array
    {
        if (! in_array($s['verdict'], ['up', 'down', 'profit', 'loss'], true)) {
            return null;
        }
        $range = [$s['from'], $s['to']->copy()->endOfDay()];
        if ($this->unrecorded($range) > $s['hpp'] * .05) {
            return null;
        }
        $bought = (int) ($this->fnb
            ? IngredientPurchase::active()->where('status', 'received')->whereDate('purchased_on', '>=', $range[0])->whereDate('purchased_on', '<=', $range[1])->sum('total')
            : Purchase::where('status', 'posted')->whereBetween('posted_at', $range)->sum('total_amount'));
        if ($bought < $s['hpp'] * .5) {
            return null;
        }
        // Sisa hutang di nota berkurang tiap dicicil, jadi hutang barunya = sisa sekarang + cicilan untuk nota itu
        $credit = (int) Sale::completed()->whereBetween('created_at', $range)->sum('debt_amount')
            + (int) CustomerPayment::whereHas('sale', fn ($q) => $q->completed()->whereBetween('created_at', $range))->sum('amount');
        $debt = $credit - (int) CustomerPayment::whereBetween('created_at', $range)->sum('amount');
        $stock = $bought - $s['hpp'] - $s['shrink'];

        return ['stock' => $stock, 'debt' => $debt, 'left' => $s['net'] - $stock - $debt];
    }

    /** Nilai stok masuk yang ditambah langsung tanpa nota belanja: uang yang dibayar tidak diketahui. */
    private function unrecorded(array $range): float
    {
        if ($this->fnb) {
            $in = IngredientMovement::where('type', 'in')->whereNull('sale_id')->where('note', RecipeService::BOUGHT)->whereBetween('created_at', $range)
                ->selectRaw('ingredient_id, SUM(quantity) as q')->groupBy('ingredient_id')->toBase()->pluck('q', 'ingredient_id');

            return $in->isEmpty() ? 0.0 : (float) Ingredient::whereIn('id', $in->keys())->get()->sum(fn ($i) => $i->unitCost() * $in[$i->id]);
        }

        return (float) StockMovement::query()->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->where('stock_movements.type', 'in')->whereNull('stock_movements.reference_id')->whereBetween('stock_movements.created_at', $range)
            ->selectRaw('SUM(ABS(stock_movements.quantity) * products.purchase_price) as v')->toBase()->value('v');
    }

    /** Penjualan dari pilihan tambahan (topping, ukuran): belum ada harga modalnya, jadi seluruhnya terhitung untung. */
    private function extras(array $s): int
    {
        return ! $this->fnb ? 0 : (int) SaleItemModifier::query()->join('sale_items', 'sale_items.id', '=', 'sale_item_modifiers.sale_item_id')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            // Harga dasar Rp 0 = harganya memang di pilihan ukuran, dan modalnya sudah dihitung
            ->whereRaw('NOT (COALESCE(products.selling_price, 0) = 0 AND COALESCE(products.purchase_price, 0) > 0)')
            ->where('sales.tenant_id', $this->tenant->id)->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.created_at', [$s['from'], $s['to']->copy()->endOfDay()])
            ->selectRaw('SUM(sale_item_modifiers.price * sale_item_modifiers.quantity * sale_items.quantity) as v')->toBase()->value('v');
    }

    /**
     * Jeda terpanjang tanpa penjualan tercatat, kalau sampai seminggu atau lebih.
     *
     * @return array{0:Carbon, 1:Carbon}|null
     */
    private function gap(array $s): ?array
    {
        $gap = null;
        $next = $s['from'];
        foreach ([...array_keys($s['rows']), $s['to']->copy()->addDay()->toDateString()] as $d) {
            $day = Carbon::parse($d);
            $length = self::daysBetween($next, $day) - 1;
            if ($length >= max(7, ($gap[2] ?? 0) + 1)) {
                $gap = [$next, $day->copy()->subDay(), $length];
            }
            $next = $day->copy()->addDay();
        }

        return $gap ? [$gap[0], $gap[1]] : null;
    }
}

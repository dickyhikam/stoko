<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductChannelPrice;
use App\Models\Sale;
use App\Models\SalesChannel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Barang/menu untuk Analisa usaha: dikelompokkan menurut laris tidaknya dan besar untungnya.
 * Untung per barang memakai harga jual & harga modal sekarang, karena sarannya juga untuk sekarang.
 */
final class BusinessItems
{
    /** Harganya ditentukan pabrik atau pemerintah: percuma disarankan naik harga, ganti supplier, atau promo. */
    private const FIXED_PRICE = '/rokok|minyakita|\blpg\b|elpiji|\bsphp\b/i';

    /** Stok yang baru habis setelah 3 bulan dianggap uang mandek, kalau nilainya lumayan. */
    private const STUCK_DAYS = 90;
    private const STUCK_VALUE = 50_000;

    /** Barang baru belum dinilai: dua minggu pertama belum menggambarkan laku tidaknya. */
    private const TRIAL_DAYS = 14;

    /**
     * @param  Collection<string, SalesChannel>  $channels
     * @return array<string, mixed>
     */
    public static function between(Carbon $from, Carbon $to, Collection $channels): array
    {
        $fnb = BusinessType::isFnb();
        $days = BusinessAnalysis::daysBetween($from, $to);
        $rows = self::rows($from, $to, $days);

        $sellers = $rows->filter(fn ($r) => $r['active'] && $r['qty'] > 0 && $r['price'] > 0);
        // Patokan hanya dari yang modalnya wajar: satu harga modal salah ketik tidak boleh menggeser penilaian barang lain
        $healthy = $sellers->filter(fn ($r) => $r['cost'] > 0 && $r['unit'] >= 0);
        $turnover = $healthy->sum(fn ($r) => $r['price'] * $r['qty']);
        $margin = $turnover > 0 ? $healthy->sum(fn ($r) => $r['unit'] * $r['qty']) / $turnover : 0.0;
        $limit = $fnb ? min(.45, max(.30, $margin * .65)) : min(.15, max(.04, $margin * .6));
        $avgQty = (float) $sellers->avg('qty');
        $avgProfit = (float) $healthy->avg('profit');
        $totalProfit = $healthy->sum('profit');
        // Toko: untung rokok tidak bisa dibandingkan dengan untung minuman, jadi patokannya kategori yang sama
        $category = $healthy->groupBy('category_id')->filter(fn ($g) => $g->count() >= 3)->map->median('margin');

        $group = fn ($r) => match (true) {
            $r['qty'] > 0 && $r['price'] <= 0  => 'skip',
            $r['qty'] > 0 && $r['cost'] <= 0   => 'unknown',   // nonaktif juga: modalnya tetap dibutuhkan untuk hitungan bulan itu
            ! $r['active']                     => 'skip',
            $r['qty'] === 0                    => $days >= self::TRIAL_DAYS && ! $r['new'] && ($fnb || $r['stock'] > 0) ? 'idle' : 'skip',
            $r['unit'] < 0                     => 'loss',
            $r['qty'] >= $avgQty * .7 && ($fnb
                ? $r['margin'] < $limit && ($r['cost'] / (1 - $limit) - $r['price']) * $r['qty'] >= $totalProfit * .01
                : ! $r['fixed'] && $r['margin'] < ($category[$r['category_id']] ?? 0) * .7) => 'thin',
            // Beras sekarung jarang dibeli tapi untungnya besar: laris dilihat dari jumlah atau dari rupiahnya
            $r['qty'] >= $avgQty * .5 || $r['profit'] >= $avgProfit => ! $fnb && $r['margin'] < $limit ? 'draw' : 'star',
            default                            => $r['margin'] >= $margin && ! $r['fixed'] ? 'promo' : 'slow',
        };
        $groups = $rows->groupBy($group)->forget('skip');
        $sort = fn (string $key, string $by) => ($groups[$key] ?? collect())->sortByDesc($by)->values();

        $top = $fnb ? self::priciest($sort('loss', 'qty')->concat($sort('thin', 'qty'))->pluck('id')) : collect();
        $loss = $sort('loss', 'qty')->map(fn ($r) => $r + ['top' => $top[$r['id']] ?? null]);
        $thin = $sort('thin', 'qty')->map(fn ($r) => $r + [
            'top'   => $top[$r['id']] ?? null,
            'raise' => $fnb ? self::raise($r, $limit, $days) : null,
            'peers' => $category[$r['category_id']] ?? null,
        ])->sortByDesc(fn ($r) => $r['raise']['gain'] ?? 0)->values();
        $idle = $sort('idle', 'stockValue');

        return [
            'margin' => $margin,
            'groups' => array_filter([
                'loss' => $loss, 'thin' => $thin, 'star' => $sort('star', 'profit'), 'draw' => $sort('draw', 'profit'),
                'promo' => $sort('promo', 'margin'), 'slow' => $sort('slow', 'profit'), 'idle' => $idle, 'unknown' => $sort('unknown', 'amount'),
            ], fn ($g) => $g->isNotEmpty()),
            'best'   => ['names' => $healthy->sortByDesc('profit')->take(3)->pluck('name')->all(), 'share' => $totalProfit > 0 ? $healthy->sortByDesc('profit')->take(3)->sum('profit') / $totalProfit : 0.0, 'of' => $healthy->count()],
            'typos'  => self::typos($loss),
            'stuck'  => $fnb ? collect() : self::stuck($idle->concat($rows->filter(fn ($r) => $r['active'] && $r['qty'] > 0 && ! $r['new'] && $days >= self::TRIAL_DAYS
                && $r['cover'] >= self::STUCK_DAYS && $r['stockValue'] >= self::STUCK_VALUE))),
            'stock'  => $fnb ? null : self::stock($rows, $days),
            'addon'  => self::addon($rows, $from, $to, $days),
            'ojol'   => self::ojol($sellers, $channels),
        ];
    }

    /** @return Collection<int, array<string, mixed>> semua barang aktif, ditambah yang nonaktif kalau terjual di rentang ini */
    private static function rows(Carbon $from, Carbon $to, int $days): Collection
    {
        $sold = BusinessAnalysis::sold($from, $to)->whereNotNull('products.id')
            ->selectRaw('products.id as id, SUM(sale_items.quantity) as qty, SUM(sale_items.subtotal) as amount, SUM(sale_items.quantity * '.BusinessAnalysis::COST.') as cost,
                COUNT(DISTINCT sale_items.sale_id) as baskets, MAX(CASE WHEN sale_items.group_no IS NULL THEN 0 ELSE 1 END) as grouped,
                SUM(CASE WHEN sales.channel IS NULL THEN sale_items.subtotal ELSE 0 END) as direct, SUM(CASE WHEN sales.channel IS NULL THEN sale_items.quantity ELSE 0 END) as direct_qty')
            ->groupBy('products.id')->get()->keyBy('id');

        $fnb = BusinessType::isFnb();

        return Product::with(['category:id,name', ...$fnb ? ['modifierGroups.modifiers'] : []])->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $sold->keys()))
            ->get(['id', 'name', 'category_id', 'selling_price', 'purchase_price', 'stock', 'track_stock', 'is_active', 'created_at'])
            ->map(function ($p) use ($sold, $from, $to, $days, $fnb) {
                $s = $sold[$p->id] ?? null;
                $qty = (int) ($s->qty ?? 0);
                $cost = (int) $p->purchase_price;
                // Harga dasarnya Rp 0 karena harganya di pilihan ukuran: pakai harga jual rata-rata
                $price = $p->selling_price > 0 ? ($fnb ? self::cheapest($p) : (int) $p->selling_price) : ($s && $s->direct_qty > 0 ? (int) round($s->direct / $s->direct_qty) : 0);
                // Barang yang baru ada di tengah rentang: lakunya dibagi hari sejak ia ada, bukan seluruh rentang
                $soldDays = $p->created_at?->gt($from) ? max(1, min($days, BusinessAnalysis::daysBetween($p->created_at, $to))) : $days;
                $stock = $p->track_stock ? max(0, (int) $p->stock) : 0;

                return [
                    'id'      => $p->id, 'name' => $p->name, 'category_id' => (int) $p->category_id, 'category' => $p->category?->name, 'active' => (bool) $p->is_active,
                    'price'   => $price, 'cost' => $cost, 'unit' => $price - $cost, 'margin' => $price > 0 ? ($price - $cost) / $price : 0.0, 'list' => (int) $p->selling_price,
                    'qty'     => $qty, 'amount' => (int) ($s->amount ?? 0), 'profit' => (int) ($s->amount ?? 0) - (int) ($s->cost ?? 0),
                    'baskets' => (int) ($s->baskets ?? 0), 'grouped' => (bool) ($s->grouped ?? false),
                    'stock'   => $stock, 'stockValue' => $stock * $cost, 'cover' => $qty > 0 ? $stock / ($qty / $soldDays) : null,
                    'new'     => $p->created_at && ($p->created_at->gt($to->copy()->subDays(self::TRIAL_DAYS)) || ($qty === 0 && $p->created_at->gt($from->copy()->endOfDay()))),
                    'fixed'   => (bool) preg_match(self::FIXED_PRICE, $p->name.' '.$p->category?->name),
                ];
            })->toBase();
    }

    /** Bahan termahal di resep tiap menu. @return Collection<int, array{id:int, name:string, share:float, pack:string}>  [product_id => bahan] */
    private static function priciest(Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : Product::with('recipeItems.ingredient')->whereIn('id', $ids)->get()->mapWithKeys(function ($p) {
            if (! $p->costFromRecipe()) {
                return [];   // modalnya diisi sendiri; harga kemasannya bukan penyebab modal mahal
            }
            $costs = $p->recipeItems->where('takeaway_only', false)->filter(fn ($r) => $r->ingredient)->map(fn ($r) => [$r->ingredient, $r->quantity * $r->ingredient->unitCost()]);
            $best = $costs->sortByDesc(1)->first();

            return $best && $best[1] > 0 ? [$p->id => [
                'id' => $best[0]->id, 'name' => $best[0]->name, 'share' => $best[1] / $costs->sum(1),
                'pack' => BusinessAdvice::rp($best[0]->pack_price).' per '.number_format($best[0]->pack_size, 0, ',', '.').' '.$best[0]->unit,
            ]] : [];
        });
    }

    /**
     * Harga yang membuat untungnya cukup lagi (dibulatkan ke Rp 500) dan tambahan untungnya sebulan kalau pembelinya tetap.
     *
     * @return array{price:int, step:int, gain:int}|null  null = naiknya lebih dari 20%, lebih masuk akal mengurangi takaran
     */
    private static function raise(array $r, float $limit, int $days): ?array
    {
        $price = (int) ceil($r['cost'] / (1 - $limit) / 500) * 500;
        $step = $price - $r['price'];

        return $step > 0 && $step <= $r['price'] * .2 ? ['price' => $price, 'step' => $step, 'gain' => (int) round($step * $r['qty'] / $days * 30)] : null;
    }

    /**
     * Dijual jauh di bawah modal, atau beberapa menu rugi karena bahan yang sama: hampir selalu harga yang salah ketik, bukan rugi sungguhan.
     *
     * @return list<array{ingredient:?array, items:list<array>}>
     */
    private static function typos(Collection $loss): array
    {
        $out = [];
        foreach ($loss->groupBy(fn ($r) => ($r['top']['share'] ?? 0) > .5 ? 'bahan-'.$r['top']['id'] : 'menu-'.$r['id']) as $g) {
            $big = $g->contains(fn ($r) => $r['cost'] >= $r['price'] * 1.3);
            if ($big || $g->count() > 1) {
                $shared = ($g->first()['top']['share'] ?? 0) > .5;
                $out[] = ['ingredient' => $shared ? $g->first()['top'] : null, 'items' => $g->values()->all()];
            }
        }

        return $out;
    }

    /** Barang tanpa harga modal tidak bisa dinilai, dan sisa recehan tidak perlu diributkan. */
    private static function stuck(Collection $rows): Collection
    {
        $rows = $rows->where('stockValue', '>', 0)->sortByDesc('stockValue')->values();

        return $rows->sum('stockValue') >= self::STUCK_VALUE ? $rows : collect();
    }

    /**
     * Harga paling murah yang bisa dibeli: harga menu ditambah pilihan wajib yang termurah (ukuran, potongan ayam).
     * Pilihan yang boleh dilewati tidak ikut.
     */
    private static function cheapest(Product $p): int
    {
        return (int) $p->selling_price + (int) $p->modifierGroups->sum(fn ($g) => $g->modifiers->where('is_active', true)->pluck('price')->sort()->take($g->minRequired())->sum());
    }

    /** Uang yang ada di rak, dan cukup untuk berapa hari jualan. @return array{value:int, days:?int}|null */
    private static function stock(Collection $rows, int $days): ?array
    {
        $value = (int) $rows->sum('stockValue');
        $perDay = $rows->where('stock', '>', 0)->sum(fn ($r) => $r['cost'] * $r['qty']) / $days;

        return $value > 0 ? ['value' => $value, 'days' => $perDay > 0 ? (int) round($value / $perDay) : null] : null;
    }

    /**
     * Pelengkap murah yang paling layak ditawarkan ke pembeli lain (es teh, air mineral): bukan jualan utama,
     * harganya kecil dibanding belanja rata-rata, dan sudah terbukti ada yang beli.
     *
     * @return array{name:string, share:float, gain:int}|null
     */
    private static function addon(Collection $rows, Carbon $from, Carbon $to, int $days): ?array
    {
        $sales = Sale::completed()->paidBetween($from->copy()->startOfDay(), $to->copy()->endOfDay())->selectRaw('COUNT(*) as n, SUM(total_amount) as total')->toBase()->first();
        if ((int) $sales->n < 100) {
            return null;
        }
        $categories = $rows->groupBy('category_id')->map->sum('amount')->sortDesc();
        $main = $categories->count() > 1 ? $categories->keys()->first() : null;
        $best = $rows->filter(fn ($r) => $r['active'] && ! $r['grouped'] && ! $r['fixed'] && $r['cost'] > 0 && $r['unit'] > 0 && $r['category_id'] !== $main
            && $r['price'] <= $sales->total / $sales->n * .35 && $r['baskets'] >= $sales->n * .05 && $r['baskets'] < $sales->n * .5)
            ->sortByDesc(fn ($r) => $r['unit'] * $r['baskets'])->first();

        // Tambahan untung kalau 10 dari tiap 100 pembeli ikut membeli
        return $best ? ['name' => $best['name'], 'share' => $best['baskets'] / $sales->n, 'gain' => (int) round($sales->n * .1 * $best['unit'] / $days * 30)] : null;
    }

    /**
     * Aplikasi ojol yang uang sampainya lebih kecil daripada jual langsung, dihitung dari harga yang benar-benar dipakai
     * (kenaikan persen yang sudah dibulatkan, atau harga pas per menu).
     *
     * @return array<string, array{name:string, ratio:float, item:string, direct:int, price:int, received:int, markup:int}>
     */
    private static function ojol(Collection $sellers, Collection $channels): array
    {
        $menu = $sellers->where('list', '>', 0)->sortByDesc('qty');
        $active = $channels->where('is_active', true);
        if ($menu->isEmpty() || $active->isEmpty()) {
            return [];
        }
        $fixed = ProductChannelPrice::whereIn('product_id', $menu->pluck('id'))->get()->groupBy('channel')->map->pluck('price', 'product_id');
        $out = [];
        foreach ($active as $code => $c) {
            $keep = 1 - $c->commission_percent / 100;
            $priced = $menu->map(fn ($r) => $r + ['ojol' => (int) ($fixed[$code][$r['id']] ?? $c->markup($r['list']))]);
            $ratio = $priced->sum(fn ($r) => $r['ojol'] * $r['qty']) * $keep / $priced->sum(fn ($r) => $r['list'] * $r['qty']);
            $example = $priced->first(fn ($r) => $r['ojol'] * $keep < $r['list']);
            if ($ratio < .98 && $example) {
                $out[$code] = [
                    'name'  => $c->name, 'ratio' => $ratio, 'item' => $example['name'], 'direct' => $example['list'], 'price' => $example['ojol'],
                    'received' => (int) round($example['ojol'] * $keep), 'markup' => (int) ceil(round((1 / $keep - 1) * 100, 6)),
                ];
            }
        }

        return $out;
    }
}

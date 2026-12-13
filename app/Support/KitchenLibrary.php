<?php

namespace App\Support;

use App\Models\Ingredient;
use App\Models\Product;
use App\Services\RecipeService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Bahan & kemasan umum, takaran dapur, dan contoh resep (config/fnb_library.php). Semua angka perkiraan, untuk diubah pemilik. */
class KitchenLibrary
{
    /** @return list<string> */
    public static function names(string $kind = 'bahan'): array
    {
        return array_keys(config($kind === 'kemasan' ? 'fnb_library.packaging' : 'fnb_library.ingredients'));
    }

    /**
     * Cari bahan umum dari nama yang diketik (termasuk nama lain: "gula", "es", "minyak").
     *
     * @return ?array{name:string, kind:string, unit:string, pack_size:int, pack_price:int, min_stock:int, measures:array<string, int|float>}
     */
    public static function find(string $name): ?array
    {
        $q = self::normalize($name);
        foreach ($q === '' ? [] : config('fnb_library.ingredients') + config('fnb_library.packaging') as $key => $r) {
            if ($q === self::normalize($key) || in_array($q, $r[5], true)) {
                return ['name' => $key, 'kind' => isset(config('fnb_library.packaging')[$key]) ? 'kemasan' : 'bahan', 'unit' => $r[0], 'pack_size' => $r[1], 'pack_price' => $r[2], 'min_stock' => $r[3], 'measures' => $r[4]];
            }
        }

        return null;
    }

    /** Takaran yang ditawarkan untuk satu bahan: milik bahan itu kalau dikenal, ditambah takaran umum satuannya. */
    public static function measuresFor(string $name, string $unit): array
    {
        $known = self::find($name);

        return ($known && $known['unit'] === $unit ? $known['measures'] : []) + (config('fnb_library.measures')[$unit] ?? []);
    }

    /**
     * Contoh resep 1 porsi, bahan lalu kemasannya (takeaway = hanya saat dibungkus).
     *
     * @return ?array<string, array{quantity:int|float, measure:?string, takeaway:bool}>
     */
    public static function recipeFor(string $menu): ?array
    {
        $name = self::normalize($menu);
        foreach (config('fnb_library.recipes') as $pattern => $rows) {
            if (preg_match($pattern, $name)) {
                $packaging = config('fnb_library.takeaway')[$rows['bungkus'] ?? ''] ?? [];
                unset($rows['bungkus']);

                return array_map(fn ($r) => ['quantity' => $r[0], 'measure' => $r[1], 'takeaway' => false], $rows)
                    + array_map(fn ($q) => ['quantity' => $q, 'measure' => null, 'takeaway' => true], $packaging);
            }
        }

        return null;
    }

    /**
     * Rencana mengisi resep dari contoh: menu yang cocok, dan bahan yang belum ada.
     * Bahan yang sudah dipunya warung dipakai apa adanya (harga & takarannya tidak diubah).
     *
     * @param  Collection<int, Product>  $menus
     * @param  bool  $perOrder  sertakan kemasan tiap pesanan bungkus (1 kresek)
     * @return array{menus: list<array{id:int, name:string, rows:array}>, new: array<string, array>}
     */
    public static function plan(Collection $menus, bool $perOrder = false): array
    {
        $have = self::owned();
        $plan = ['menus' => [], 'new' => []];
        foreach ($menus as $menu) {
            if (! $rows = self::recipeFor($menu->name)) {
                continue;
            }
            $plan['menus'][] = ['id' => $menu->id, 'name' => $menu->name, 'rows' => $rows];
            foreach (array_keys($rows) as $name) {
                if (! isset($have[$name])) {
                    $plan['new'][$name] = self::find($name);
                }
            }
        }
        foreach ($perOrder ? array_keys(config('fnb_library.per_order')) : [] as $name) {
            if (! isset($have[$name])) {
                $plan['new'][$name] = self::find($name);
            }
        }

        return $plan;
    }

    /**
     * Simpan contoh resep ke menu. $prices: harga kemasan yang sudah disesuaikan pemilik.
     *
     * @param  Collection<int, Product>  $menus
     * @param  array<string, int>  $prices
     * @param  bool  $perOrder  atur juga kemasan tiap pesanan bungkus (1 kresek)
     * @return int jumlah menu yang terisi
     */
    public static function apply(Collection $menus, array $prices = [], bool $perOrder = false): int
    {
        return DB::transaction(function () use ($menus, $prices, $perOrder) {
            $plan = self::plan($menus, $perOrder);
            foreach ($plan['new'] as $name => $i) {
                Ingredient::create([
                    'name' => $name, 'kind' => $i['kind'], 'unit' => $i['unit'], 'pack_size' => $i['pack_size'],
                    'pack_price' => max(0, $prices[$name] ?? $i['pack_price']), 'min_stock' => $i['min_stock'],
                    'measures' => self::toRows($i['measures']),
                ]);
            }

            $have = self::owned();
            $done = 0;
            foreach ($plan['menus'] as $m) {
                $rows = [];
                foreach ($m['rows'] as $name => $r) {
                    $ing = $have[$name] ?? null;
                    $lib = self::find($name);
                    if (! $ing || $ing->unit !== $lib['unit']) {
                        continue;   // bahan sejenis dicatat dengan satuan lain: biarkan pemilik yang mengisi
                    }
                    if ($r['measure'] && $ing->measureSize($r['measure']) === null) {
                        $ing->update(['measures' => [...($ing->measures ?? []), ['name' => $r['measure'], 'size' => $lib['measures'][$r['measure']]]]]);
                    }
                    $rows[$ing->id] = $r;
                }
                if ($rows) {
                    app(RecipeService::class)->saveRecipe($menus->firstWhere('id', $m['id']), $rows);
                    $done++;
                }
            }
            if ($perOrder) {
                app(RecipeService::class)->saveOrderPackaging(collect(config('fnb_library.per_order'))
                    ->mapWithKeys(fn ($qty, $name) => [$have[$name]->id => $qty])->all());
            }

            return $done;
        });
    }

    /** @param array<string, int|float> $measures */
    public static function toRows(array $measures): array
    {
        return collect($measures)->map(fn ($size, $name) => ['name' => $name, 'size' => $size])->values()->all();
    }

    /** Bahan warung ini, dikenali sebagai bahan umum. @return array<string, Ingredient> */
    private static function owned(): array
    {
        $have = [];
        foreach (Ingredient::orderBy('id')->get() as $i) {
            if ($lib = self::find($i->name)) {
                // Nama yang persis sama menang atas nama lain
                if (! isset($have[$lib['name']]) || self::normalize($i->name) === self::normalize($lib['name'])) {
                    $have[$lib['name']] = $i;
                }
            }
        }

        return $have;
    }

    private static function normalize(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', preg_replace('/\(.*?\)/', '', mb_strtolower($name))));
    }
}

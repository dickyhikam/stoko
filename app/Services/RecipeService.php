<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Support\BusinessType;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Resep & bahan warung: HPP menu dihitung dari bahan, stok bahan berkurang saat menu terjual.
 */
class RecipeService
{
    /** Catatan stok dari tombol "Hitung ulang"; selisihnya ikut dihitung sebagai susut di Analisa usaha. */
    public const RECOUNT = 'Hitung ulang stok';

    /** Catatan bawaan "+ Stok": belanja tanpa nota belanja. */
    public const BOUGHT = 'Belanja bahan';

    /** HPP 1 porsi dari resep (dibulatkan ke rupiah), belum termasuk kemasan yang hanya dipakai saat dibungkus. */
    public function costOf(Product $product): int
    {
        return $this->sumCost($product, takeaway: false);
    }

    /** Biaya kemasan tambahan per porsi kalau menu ini dibungkus. */
    public function takeawayCostOf(Product $product): int
    {
        return $this->sumCost($product, takeaway: true);
    }

    private function sumCost(Product $product, bool $takeaway): int
    {
        $product->loadMissing('recipeItems.ingredient');

        return (int) round($product->recipeItems->where('takeaway_only', $takeaway)->sum(fn ($r) => $r->quantity * ($r->ingredient?->unitCost() ?? 0)));
    }

    /**
     * Simpan resep (ganti semua baris) lalu salin HPP ke harga modal menu,
     * supaya laporan untung memakai biaya bahan.
     *
     * @param  array<int, int|array{quantity:int|float, measure?:?string, takeaway?:bool}>  $rows  [ingredient_id => jumlah dalam satuan bahan,
     *                                                                         atau jumlah + takaran ("2 sdm"); takeaway = hanya saat dibungkus]
     */
    public function saveRecipe(Product $product, array $rows): int
    {
        $rows = array_filter(array_map(fn ($r) => is_array($r) ? $r : ['quantity' => (int) $r], $rows), fn ($r) => (float) $r['quantity'] > 0);
        $ingredients = Ingredient::whereIn('id', array_keys($rows))->get()->keyBy('id');
        if ($ingredients->count() !== count($rows)) {
            throw new RuntimeException('Bahan tidak ditemukan');
        }

        return DB::transaction(function () use ($product, $rows, $ingredients) {
            $product->recipeItems()->delete();
            foreach ($rows as $ingredientId => $r) {
                $size = $ingredients[$ingredientId]->measureSize($r['measure'] ?? null);
                $qty = min((float) $r['quantity'], $size ? 99_999 : 1_000_000);
                $product->recipeItems()->create([
                    'ingredient_id' => $ingredientId,
                    'quantity'      => self::toUnit($qty, $size),
                    'measure'       => $size ? $r['measure'] : null,
                    'measure_qty'   => $size ? $qty : null,
                    'takeaway_only' => (bool) ($r['takeaway'] ?? false),
                ]);
            }
            $product->unsetRelation('recipeItems');

            return $this->syncCost($product);
        });
    }

    /** Takaran → satuan bahan (bulat, minimal 1 supaya bahan sedikit seperti sejumput garam tetap tercatat). */
    public static function toUnit(float $qty, ?float $size): int
    {
        return max(1, min(1_000_000, (int) round($qty * ($size ?? 1))));
    }

    /**
     * Isi takaran bahan diubah (mis. 1 gelas es jadi 180 gram): jumlah di semua resep yang memakainya ikut berubah.
     *
     * @param  array<string, string>  $renamed  [nama lama => nama baru]
     */
    public function syncMeasures(Ingredient $ingredient, array $renamed = []): void
    {
        foreach ($ingredient->recipeItems()->whereNotNull('measure')->get() as $item) {
            $name = $renamed[$item->measure] ?? $item->measure;
            $size = $ingredient->measureSize($name);
            $item->update($size
                ? ['measure' => $name, 'quantity' => self::toUnit($item->measure_qty, $size)]
                : ['measure' => null, 'measure_qty' => null]);   // takaran dihapus: jumlah terakhir tetap, ditulis dalam satuan bahan
        }
    }

    public function syncCost(Product $product): int
    {
        $product->unsetRelation('recipeItems');
        $cost = $this->costOf($product);
        // Resep yang isinya cuma kemasan bungkus tidak menghapus harga modal yang diisi sendiri
        if ($product->recipeItems->where('takeaway_only', false)->isNotEmpty()) {
            $product->forceFill(['purchase_price' => $cost])->save();
        }

        return $cost;
    }

    /** Harga bahan berubah → HPP semua menu yang memakainya ikut berubah. */
    public function syncCostsUsing(Ingredient $ingredient): void
    {
        Product::whereHas('recipeItems', fn ($q) => $q->where('ingredient_id', $ingredient->id))
            ->get()->each(fn ($p) => $this->syncCost($p));
    }

    /** Tambah stok dari belanja bahan; harga kemasan terakhir jadi dasar HPP. */
    public function restock(Ingredient $ingredient, int $qty, int $totalPrice, ?string $note = null): void
    {
        if ($qty <= 0) {
            throw new RuntimeException('Jumlah harus lebih dari 0');
        }
        DB::transaction(function () use ($ingredient, $qty, $totalPrice, $note) {
            // Mode gudang & dapur: belanja masuk gudang dulu
            $storeroom = \App\Support\Storeroom::enabled();
            $ingredient->increment($storeroom ? 'storeroom_stock' : 'stock', $qty);
            if ($totalPrice > 0) {
                // Isi kemasan tetap (mis. 1 kantong 10 kg) walau belinya 3 kantong; yang berubah harganya
                $pack = $ingredient->pack_size > 1 ? $ingredient->pack_size : $qty;
                $ingredient->forceFill(['pack_size' => $pack, 'pack_price' => (int) round($totalPrice / $qty * $pack)])->save();
            }
            $this->move($ingredient, 'in', $qty, $note ?: self::BOUGHT, null, $storeroom ? 'storeroom' : 'kitchen');
        });
        if ($totalPrice > 0) {
            $this->syncCostsUsing($ingredient);
        }
    }

    /** Hitung ulang stok fisik (opname bahan). */
    public function adjust(Ingredient $ingredient, int $counted, ?string $note = null): void
    {
        DB::transaction(function () use ($ingredient, $counted, $note) {
            $diff = $counted - $ingredient->stock;
            if ($diff === 0) {
                return;
            }
            $ingredient->forceFill(['stock' => $counted])->save();
            $this->move($ingredient, 'adjust', $diff, $note ?: self::RECOUNT);
        });
    }

    /**
     * Menu terjual: kurangi bahan sesuai resep × qty. Pesanan bungkus juga memakai kemasannya.
     * Dipanggil di transaksi DB SaleService.
     */
    public function consume(Sale $sale): void
    {
        if (! BusinessType::allows('recipes')) {
            return;
        }
        $takeaway = $sale->order_type === 'takeaway';
        $usage = $takeaway ? self::orderPackaging() : [];
        foreach ($sale->items()->with('product.recipeItems')->get() as $item) {
            foreach ($item->product?->recipeItems ?? [] as $r) {
                if ($takeaway || ! $r->takeaway_only) {
                    $usage[$r->ingredient_id] = ($usage[$r->ingredient_id] ?? 0) + $r->quantity * $item->quantity;
                }
            }
        }
        $this->apply($sale, array_map(fn ($q) => -$q, $usage), 'out', 'Terjual '.$sale->invoice_number);
    }

    /** Transaksi dibatalkan: yang dikembalikan persis yang dulu terpakai, walau resepnya sudah diubah. */
    public function restore(Sale $sale): void
    {
        $used = IngredientMovement::where('sale_id', $sale->id)->where('type', 'out')
            ->selectRaw('ingredient_id, SUM(quantity) as qty')->groupBy('ingredient_id')->pluck('qty', 'ingredient_id');
        $this->apply($sale, $used->map(fn ($q) => -(int) $q)->all(), 'in', 'Batal '.$sale->invoice_number);
    }

    /**
     * Kemasan per pesanan bungkus, berapa pun isinya (mis. 1 kresek).
     *
     * @return array<int, int>  [ingredient_id => jumlah]
     */
    public static function orderPackaging(?Tenant $tenant = null): array
    {
        $tenant ??= TenantContext::current();

        return array_filter(array_map('intval', (array) (($tenant?->fnb_settings ?? [])['order_packaging'] ?? [])), fn ($q) => $q > 0);
    }

    /** @param array<int, int> $rows [ingredient_id => jumlah] */
    public function saveOrderPackaging(array $rows): void
    {
        $tenant = TenantContext::current();
        $rows = array_filter(array_map('intval', $rows), fn ($q) => $q > 0);
        $rows = array_intersect_key($rows, Ingredient::whereIn('id', array_keys($rows))->pluck('id', 'id')->all());
        $tenant->forceFill(['fnb_settings' => array_merge((array) $tenant->fnb_settings, ['order_packaging' => $rows])])->save();
    }

    /** @param array<int, int> $changes [ingredient_id => jumlah bertanda] */
    private function apply(Sale $sale, array $changes, string $type, string $note): void
    {
        foreach (Ingredient::whereIn('id', array_keys($changes))->lockForUpdate()->get() as $ing) {
            $ing->increment('stock', $changes[$ing->id]);
            $this->move($ing, $type, $changes[$ing->id], $note, $sale->id);
        }
    }

    private function move(Ingredient $ingredient, string $type, int $qty, string $note, ?int $saleId = null, string $location = 'kitchen'): void
    {
        IngredientMovement::create([
            'ingredient_id' => $ingredient->id, 'type' => $type, 'location' => $location, 'quantity' => $qty,
            'note' => mb_substr($note, 0, 150), 'sale_id' => $saleId, 'user_id' => Auth::id(),
        ]);
    }
}

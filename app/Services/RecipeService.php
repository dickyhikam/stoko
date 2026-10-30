<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Support\BusinessType;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Resep & bahan warung: HPP menu dihitung dari bahan, stok bahan berkurang saat menu terjual.
 */
class RecipeService
{
    /** HPP 1 porsi dari resep (dibulatkan ke rupiah). */
    public function costOf(Product $product): int
    {
        $product->loadMissing('recipeItems.ingredient');

        return (int) round($product->recipeItems->sum(fn ($r) => $r->quantity * ($r->ingredient?->unitCost() ?? 0)));
    }

    /**
     * Simpan resep (ganti semua baris) lalu salin HPP ke harga modal menu,
     * supaya laporan untung memakai biaya bahan.
     *
     * @param  array<int, int>  $rows  [ingredient_id => quantity]
     */
    public function saveRecipe(Product $product, array $rows): int
    {
        $rows = array_filter(array_map('intval', $rows), fn ($q) => $q > 0);
        $valid = Ingredient::whereIn('id', array_keys($rows))->pluck('id')->all();
        if (count($valid) !== count($rows)) {
            throw new RuntimeException('Bahan tidak ditemukan');
        }

        return DB::transaction(function () use ($product, $rows) {
            $product->recipeItems()->delete();
            foreach ($rows as $ingredientId => $qty) {
                $product->recipeItems()->create(['ingredient_id' => $ingredientId, 'quantity' => min($qty, 1_000_000)]);
            }
            $product->unsetRelation('recipeItems');

            return $this->syncCost($product);
        });
    }

    public function syncCost(Product $product): int
    {
        $product->unsetRelation('recipeItems');
        $cost = $this->costOf($product);
        if ($product->recipeItems->isNotEmpty()) {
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
                $ingredient->forceFill(['pack_size' => $qty, 'pack_price' => $totalPrice])->save();
            }
            $this->move($ingredient, 'in', $qty, $note ?: 'Belanja bahan', null, $storeroom ? 'storeroom' : 'kitchen');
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
            $this->move($ingredient, 'adjust', $diff, $note ?: 'Hitung ulang stok');
        });
    }

    /** Menu terjual: kurangi bahan sesuai resep × qty. Dipanggil di transaksi DB SaleService. */
    public function consume(Sale $sale): void
    {
        $this->applySale($sale, -1, 'out', 'Terjual '.$sale->invoice_number);
    }

    /** Transaksi dibatalkan: bahan dikembalikan. */
    public function restore(Sale $sale): void
    {
        if (IngredientMovement::where('sale_id', $sale->id)->where('type', 'out')->exists()) {
            $this->applySale($sale, 1, 'in', 'Batal '.$sale->invoice_number);
        }
    }

    private function applySale(Sale $sale, int $sign, string $type, string $note): void
    {
        if (! BusinessType::allows('recipes')) {
            return;
        }
        $usage = [];
        foreach ($sale->items()->with('product.recipeItems')->get() as $item) {
            foreach ($item->product?->recipeItems ?? [] as $r) {
                $usage[$r->ingredient_id] = ($usage[$r->ingredient_id] ?? 0) + $r->quantity * $item->quantity;
            }
        }
        foreach (Ingredient::whereIn('id', array_keys($usage))->lockForUpdate()->get() as $ing) {
            $qty = $usage[$ing->id];
            $ing->increment('stock', $sign * $qty);
            $this->move($ing, $type, $sign * $qty, $note, $sale->id);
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

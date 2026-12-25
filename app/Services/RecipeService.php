<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Support\BusinessType;
use App\Support\Limits;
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
     * @param  array<int, int|float|array{quantity:int|float, measure?:?string, takeaway?:bool}>  $rows  [ingredient_id => jumlah dalam satuan bahan,
     *                                                                         atau jumlah + takaran ("2 sdm"); takeaway = hanya saat dibungkus]
     */
    public function saveRecipe(Product $product, array $rows): int
    {
        $rows = array_filter(array_map(fn ($r) => is_array($r) ? $r : ['quantity' => (float) $r], $rows), fn ($r) => (float) $r['quantity'] > 0);
        $ingredients = Ingredient::whereIn('id', array_keys($rows))->get()->keyBy('id');
        if ($ingredients->count() !== count($rows)) {
            throw new RuntimeException('Bahan tidak ditemukan');
        }

        return DB::transaction(function () use ($product, $rows, $ingredients) {
            $product->recipeItems()->delete();
            foreach ($rows as $ingredientId => $r) {
                $size = $ingredients[$ingredientId]->measureSize($r['measure'] ?? null);
                $qty = min((float) $r['quantity'], $size ? 99_999 : Limits::PER_PORTION);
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

    /** Takaran → satuan bahan, boleh pecahan (2 iris lemon = 0,34 buah). Minimal 0,01 supaya sejumput garam tetap tercatat. */
    public static function toUnit(float $qty, ?float $size): float
    {
        return max(0.01, min(Limits::PER_PORTION, round($qty * ($size ?? 1), 2)));
    }

    /**
     * Isi takaran bahan diubah (mis. 1 gelas es jadi 180 gram): jumlah di semua resep yang memakainya ikut berubah.
     *
     * @param  array<string, ?string>  $renamed  [nama lama => nama baru; null = takarannya dihapus]
     * @return int  berapa resep yang jumlah bahannya berubah
     */
    public function syncMeasures(Ingredient $ingredient, array $renamed = []): int
    {
        $changed = 0;
        foreach ($ingredient->recipeItems()->whereNotNull('measure')->get() as $item) {
            $name = array_key_exists($item->measure, $renamed) ? $renamed[$item->measure] : $item->measure;
            $size = $ingredient->measureSize($name);
            $before = (float) $item->quantity;
            $item->update($size
                ? ['measure' => $name, 'quantity' => self::toUnit($item->measure_qty, $size)]
                : ['measure' => null, 'measure_qty' => null]);   // takaran dihapus: jumlah terakhir tetap, ditulis dalam satuan bahan
            $changed += (float) $item->quantity !== $before ? 1 : 0;
        }

        return $changed;
    }

    public function syncCost(Product $product): int
    {
        $product->unsetRelation('recipeItems');
        $cost = $this->costOf($product);
        // Resep yang isinya cuma kemasan tidak menghapus harga modal yang diisi sendiri
        if ($product->costFromRecipe()) {
            $product->forceFill(['purchase_price' => min($cost, Limits::PRICE)])->saveQuietly();   // hitungan otomatis, bukan perubahan oleh orang: tidak masuk Catatan perubahan
        }

        return $cost;
    }

    /** Harga bahan berubah → HPP semua menu yang memakainya ikut berubah. */
    public function syncCostsUsing(Ingredient $ingredient): void
    {
        Product::whereHas('recipeItems', fn ($q) => $q->where('ingredient_id', $ingredient->id))
            ->get()->each(fn ($p) => $this->syncCost($p));
    }

    /**
     * Hapus bahan: keluar dari semua resep (HPP menunya dihitung ulang) dan dari daftar, tapi riwayat belanja,
     * hitung sisa, dan keluar-masuknya tetap ada. Namanya diberi tanda supaya nama aslinya bisa dipakai lagi.
     */
    public function deleteIngredient(Ingredient $ingredient): void
    {
        DB::transaction(function () use ($ingredient) {
            $products = Product::whereHas('recipeItems', fn ($q) => $q->where('ingredient_id', $ingredient->id))->get();
            $ingredient->recipeItems()->delete();
            $packs = self::orderPackaging();
            if (isset($packs[$ingredient->id])) {
                unset($packs[$ingredient->id]);
                $this->saveOrderPackaging($packs);
            }
            $products->each(fn ($p) => $this->syncCost($p));

            $name = mb_substr($ingredient->name, 0, 55).' (dihapus)';
            if (Ingredient::withTrashed()->where('name', $name)->exists()) {
                $name = mb_substr($ingredient->name, 0, 55).' (dihapus #'.$ingredient->id.')';
            }
            $ingredient->forceFill(['name' => $name])->save();
            $ingredient->delete();
        });
    }

    /** Tambah stok dari belanja bahan; harga kemasan terakhir jadi dasar HPP. */
    public function restock(Ingredient $ingredient, int $qty, int $totalPrice, ?string $note = null): void
    {
        if ($qty <= 0) {
            throw new RuntimeException('Jumlah harus lebih dari 0');
        }
        // Isi kemasan tetap (mis. 1 kantong 10 kg) walau belinya 3 kantong; yang berubah harganya
        $pack = $ingredient->pack_size > 1 ? $ingredient->pack_size : $qty;
        $packPrice = (int) round(min(Limits::PACK_PRICE + 1, $totalPrice / $qty * $pack));
        if ($packPrice > Limits::PACK_PRICE) {
            throw new RuntimeException('Harganya jadi lebih dari Rp '.Limits::show(Limits::PACK_PRICE).' per kemasan. Cek lagi jumlah dan harganya.');
        }
        DB::transaction(function () use ($ingredient, $qty, $totalPrice, $note, $pack, $packPrice) {
            // Mode gudang & dapur: belanja masuk gudang dulu
            $storeroom = \App\Support\Storeroom::enabled();
            self::ensureFits($ingredient, $qty, $storeroom);
            $ingredient->increment($storeroom ? 'storeroom_stock' : 'stock', $qty);
            if ($totalPrice > 0) {
                $ingredient->forceFill(['pack_size' => $pack, 'pack_price' => $packPrice])->save();
            }
            $this->move($ingredient, 'in', $qty, $note ?: self::BOUGHT, null, $storeroom ? 'storeroom' : 'kitchen');
        });
        if ($totalPrice > 0) {
            $this->syncCostsUsing($ingredient);
        }
    }

    /** Tolak penambahan yang membuat stok bahan melewati batas, dengan pesan yang menyebut bahannya. */
    public static function ensureFits(Ingredient $ingredient, int $qty, bool $storeroom): void
    {
        if ($qty > Limits::STOCK || ($storeroom ? $ingredient->storeroom_stock : $ingredient->stock) + $qty > Limits::STOCK) {
            throw new RuntimeException('Stok '.$ingredient->name.' jadi terlalu besar. Cek lagi jumlah dan isi per kemasannya.');
        }
    }

    /** Hitung ulang stok fisik (opname bahan). */
    public function adjust(Ingredient $ingredient, int $counted, ?string $note = null): void
    {
        DB::transaction(function () use ($ingredient, $counted, $note) {
            $ing = Ingredient::lockForUpdate()->findOrFail($ingredient->id);   // stok terbaru: bisa saja baru terjual
            $diff = $counted - $ing->stock;
            if ($diff === 0) {
                return;
            }
            $ing->forceFill(['stock' => $counted, 'used_fraction' => 0])->save();
            $this->move($ing, 'adjust', $diff, $note ?: self::RECOUNT);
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
        $this->apply($sale, $usage, 'out', 'Terjual '.$sale->invoice_number);
    }

    /** Transaksi dibatalkan: yang dikembalikan persis yang dulu terpakai, walau resepnya sudah diubah. */
    public function restore(Sale $sale): void
    {
        $used = IngredientMovement::where('sale_id', $sale->id)->where('type', 'out')
            ->selectRaw('ingredient_id, SUM('.IngredientMovement::EXACT.') as qty')->groupBy('ingredient_id')->pluck('qty', 'ingredient_id');
        $this->apply($sale, $used->map(fn ($q) => (float) $q)->all(), 'in', 'Batal '.$sale->invoice_number);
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

    /**
     * Potong (atau kembalikan) stok karena pesanan. Stok selalu bulat: pecahan dikumpulkan di `used_fraction`
     * dan baru memotong stok setelah genap. 0,34 lemon per gelas = 1 lemon tiap 3 gelas, bukan 1 lemon tiap gelas.
     *
     * @param  array<int, int|float>  $usage  [ingredient_id => pemakaian; minus = dikembalikan]
     */
    private function apply(Sale $sale, array $usage, string $type, string $note): void
    {
        foreach (Ingredient::whereIn('id', array_keys($usage))->lockForUpdate()->get() as $ing) {
            $exact = round((float) $usage[$ing->id], 2);
            $open = round($ing->used_fraction + $exact, 2);
            $whole = (int) floor($open);
            $ing->increment('stock', -$whole, ['used_fraction' => round($open - $whole, 2)]);
            $this->move($ing, $type, -$whole, $note, $sale, exact: $exact === (float) $whole ? null : -$exact);
        }
    }

    private function move(Ingredient $ingredient, string $type, int $qty, string $note, ?Sale $sale = null, string $location = 'kitchen', ?float $exact = null): void
    {
        IngredientMovement::create([
            'ingredient_id' => $ingredient->id, 'type' => $type, 'location' => $location, 'quantity' => $qty, 'exact_quantity' => $exact,
            'note' => mb_substr($note, 0, 150), 'sale_id' => $sale?->id,
            // Terjual: kasir transaksinya (pesanan dari meja: kosong). Selain itu, termasuk pembatalan: yang sedang masuk
            'user_id' => $sale && $type === 'out' ? $sale->user_id : Auth::id(),
        ]);
    }
}

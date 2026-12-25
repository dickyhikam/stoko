<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resep boleh memakai pecahan satuan (2 iris lemon = 0,34 buah). Stok bahan tetap bulat: pecahan yang terpakai
 * dikumpulkan di `used_fraction` dan baru memotong stok setelah genap satu satuan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fnb_recipe_items', fn (Blueprint $table) => $table->decimal('quantity', 10, 2)->change());
        Schema::table('fnb_ingredients', fn (Blueprint $table) => $table->decimal('used_fraction', 4, 2)->default(0)->after('storeroom_stock'));
        // Pemakaian persisnya, hanya diisi kalau beda dari yang memotong stok (`quantity`)
        Schema::table('fnb_ingredient_movements', fn (Blueprint $table) => $table->decimal('exact_quantity', 12, 2)->nullable()->after('quantity'));

        $this->restoreRoundedRecipes();

        // Susut = jumlah yang kurang saja; dulu kelebihan bahan lain ikut menutupinya
        DB::table('fnb_ingredient_counts')->chunkById(500, function ($counts) {
            $loss = DB::table('fnb_ingredient_count_items')->whereIn('count_id', $counts->pluck('id'))->whereColumn('counted', '<', 'expected')
                ->groupBy('count_id')->selectRaw('count_id, SUM(ROUND((expected - counted) * unit_cost)) as v')->pluck('v', 'count_id');
            foreach ($counts as $c) {
                $value = -(int) ($loss[$c->id] ?? 0);
                if ($value !== (int) $c->loss_value) {
                    DB::table('fnb_ingredient_counts')->where('id', $c->id)->update(['loss_value' => $value]);
                }
            }
        });
    }

    /** Takaran yang dulu dibulatkan (2 iris jadi 1 buah) dihitung ulang, lalu HPP menunya ikut dibetulkan. */
    private function restoreRoundedRecipes(): void
    {
        $exact = [];   // [recipe_item_id => jumlah yang benar]
        $products = [];
        DB::table('fnb_recipe_items')->join('fnb_ingredients', 'fnb_ingredients.id', '=', 'fnb_recipe_items.ingredient_id')
            ->whereNotNull('fnb_recipe_items.measure')->whereNotNull('fnb_recipe_items.measure_qty')->orderBy('fnb_recipe_items.id')
            ->select('fnb_recipe_items.id', 'product_id', 'quantity', 'measure', 'measure_qty', 'measures')
            ->each(function ($r) use (&$exact, &$products) {
                $size = (float) (collect(json_decode((string) $r->measures, true))->firstWhere('name', $r->measure)['size'] ?? 0);
                $qty = max(0.01, round((float) $r->measure_qty * $size, 2));
                // Beda di bawah 5% hanya sisa pembulatan (1/3 gelas tersimpan 0,33), bukan takaran yang salah
                if ($size > 0 && abs($qty - (float) $r->quantity) > (float) $r->quantity * .05) {
                    $exact[$r->id] = $qty;
                    $products[$r->product_id] = true;
                }
            });

        foreach (array_chunk(array_keys($products), 200) as $ids) {
            $rows = DB::table('fnb_recipe_items')->join('fnb_ingredients', 'fnb_ingredients.id', '=', 'fnb_recipe_items.ingredient_id')
                ->whereIn('product_id', $ids)->where('takeaway_only', false)->whereNull('fnb_ingredients.deleted_at')
                ->get(['fnb_recipe_items.id', 'product_id', 'quantity', 'kind', 'pack_size', 'pack_price'])->groupBy('product_id');
            foreach ($rows as $productId => $items) {
                $cost = fn (bool $fixed) => (int) round($items->sum(fn ($i) => ($fixed ? $exact[$i->id] ?? $i->quantity : $i->quantity) * $i->pack_price / max(1, $i->pack_size)));
                if ($items->contains(fn ($i) => $i->kind !== 'kemasan')) {
                    // Modal yang sudah diganti sendiri sesudah resepnya disimpan tidak disentuh
                    DB::table('products')->where('id', $productId)->where('purchase_price', $cost(false))->update(['purchase_price' => $cost(true)]);
                }
            }
        }
        foreach ($exact as $id => $qty) {
            DB::table('fnb_recipe_items')->where('id', $id)->update(['quantity' => $qty]);
        }
    }

    public function down(): void
    {
        DB::table('fnb_recipe_items')->where('quantity', '<', 1)->update(['quantity' => 1]);
        Schema::table('fnb_recipe_items', fn (Blueprint $table) => $table->unsignedInteger('quantity')->change());
        Schema::table('fnb_ingredients', fn (Blueprint $table) => $table->dropColumn('used_fraction'));
        Schema::table('fnb_ingredient_movements', fn (Blueprint $table) => $table->dropColumn('exact_quantity'));
    }
};

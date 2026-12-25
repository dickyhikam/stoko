<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Stok sesudah gerakan. Untuk jenis adjust sekaligus tanda bahwa quantity = selisih bertanda;
        // baris "Set" lama (kosong) menyimpan stok barunya di quantity, dan selisihnya tidak bisa dihitung lagi.
        Schema::table('stock_movements', fn (Blueprint $table) => $table->integer('stock_after')->nullable()->after('quantity'));

        // Stok gudang minus hanya berasal dari pembatalan belanja yang dulu salah mengurangi gudang:
        // kekurangannya dipindah ke dapur, totalnya tetap.
        foreach (DB::table('fnb_ingredients')->where('storeroom_stock', '<', 0)->orderBy('id')->get(['id', 'tenant_id', 'storeroom_stock']) as $ing) {
            $qty = (int) $ing->storeroom_stock;
            DB::table('fnb_ingredients')->where('id', $ing->id)->update(['stock' => DB::raw('stock + ('.$qty.')'), 'storeroom_stock' => 0]);
            foreach (['storeroom' => -$qty, 'kitchen' => $qty] as $location => $move) {
                DB::table('fnb_ingredient_movements')->insert([
                    'tenant_id' => $ing->tenant_id, 'ingredient_id' => $ing->id, 'type' => 'transfer', 'location' => $location,
                    'quantity' => $move, 'note' => 'Perbaikan stok gudang minus', 'created_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('stock_movements', fn (Blueprint $table) => $table->dropColumn('stock_after'));
    }
};

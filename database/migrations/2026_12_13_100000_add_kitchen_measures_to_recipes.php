<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kemasan (cup, box, kertas nasi) dicatat seperti bahan dengan kind = 'kemasan'; baris resep takeaway_only
 * hanya dipakai saat pesanan dibungkus.
 * Takaran dapur (sdm, centong, gelas, ...): resep ditulis seperti cara orang menakar,
 * `quantity` tetap dalam satuan bahan (gram/ml/pcs) dan jadi dasar HPP & stok.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fnb_ingredients', function (Blueprint $table) {
            $table->string('kind', 10)->default('bahan')->after('name');  // bahan | kemasan
            $table->json('measures')->nullable()->after('unit');          // [{"name":"sdm","size":13}] = isi 1 takaran dalam satuan bahan
        });
        Schema::table('fnb_recipe_items', function (Blueprint $table) {
            $table->string('measure', 30)->nullable()->after('quantity'); // null = ditulis langsung dalam satuan bahan
            $table->decimal('measure_qty', 8, 2)->nullable()->after('measure');
            $table->boolean('takeaway_only')->default(false)->after('measure_qty');
        });

        // Kemasan yang selama ini dicatat sebagai bahan
        DB::table('fnb_ingredients')->where('unit', 'pcs')->whereIn('name', [
            'Cup plastik', 'Cup', 'Gelas plastik', 'Sedotan', 'Sendok plastik', 'Kertas nasi', 'Box makan', 'Styrofoam', 'Kantong plastik', 'Kresek',
        ])->update(['kind' => 'kemasan']);
    }

    public function down(): void
    {
        Schema::table('fnb_ingredients', fn (Blueprint $table) => $table->dropColumn(['kind', 'measures']));
        Schema::table('fnb_recipe_items', fn (Blueprint $table) => $table->dropColumn(['measure', 'measure_qty', 'takeaway_only']));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * - Bahan yang dihapus hanya disembunyikan: dulu riwayat belanja, hitung sisa, dan keluar-masuknya ikut terhapus permanen.
 * - Harga bahan sebelum belanja disimpan di baris belanjanya, supaya membatalkan belanja bisa mengembalikannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fnb_ingredients', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('fnb_ingredient_purchase_items', function (Blueprint $table) {
            $table->unsignedInteger('prev_pack_size')->nullable()->after('pack_price');
            $table->unsignedInteger('prev_pack_price')->nullable()->after('prev_pack_size');
        });
    }

    public function down(): void
    {
        Schema::table('fnb_ingredient_purchase_items', fn (Blueprint $table) => $table->dropColumn(['prev_pack_size', 'prev_pack_price']));
        Schema::table('fnb_ingredients', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};

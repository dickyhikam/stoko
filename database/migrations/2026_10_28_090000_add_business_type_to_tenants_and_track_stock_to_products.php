<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Default `retail` supaya semua toko Stoko lama tetap berjalan seperti biasa
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('business_type', 20)->default('retail')->after('slug');
        });

        // Menu F&B biasanya dibuat saat dipesan, jadi stoknya tidak dihitung.
        // Default `true` supaya barang retail yang ada tetap dicek stoknya.
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('track_stock')->default(true)->after('stock');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('business_type');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('track_stock');
        });
    }
};

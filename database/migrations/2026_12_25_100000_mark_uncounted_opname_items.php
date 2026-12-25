<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Baris opname yang belum diisi jumlah fisiknya: ikut tersimpan di draft, tapi stoknya tidak disentuh saat diposting. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('stock_opname_items', fn (Blueprint $table) => $table->boolean('counted')->default(true)->after('difference'));
    }

    public function down(): void
    {
        Schema::table('stock_opname_items', fn (Blueprint $table) => $table->dropColumn('counted'));
    }
};

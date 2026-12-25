<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pembelian dan opname yang sudah diposting bisa dibatalkan; harga beli sebelumnya disimpan supaya bisa dikembalikan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', fn (Blueprint $t) => $t->unsignedInteger('previous_price')->nullable()->after('purchase_price'));
        Schema::table('purchases', fn (Blueprint $t) => $t->timestamp('canceled_at')->nullable()->after('posted_at'));
        Schema::table('stock_opnames', fn (Blueprint $t) => $t->timestamp('canceled_at')->nullable()->after('posted_at'));
    }

    public function down(): void
    {
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn('previous_price'));
        Schema::table('purchases', fn (Blueprint $t) => $t->dropColumn('canceled_at'));
        Schema::table('stock_opnames', fn (Blueprint $t) => $t->dropColumn('canceled_at'));
    }
};

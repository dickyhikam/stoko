<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('stock_opname_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_opname_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('product_name');
            $table->integer('expected_stock');  // sistem
            $table->integer('actual_stock');    // hasil hitung fisik
            $table->integer('difference');      // actual - expected
            $table->timestamps();
            $table->index('stock_opname_id');
        });
    }

    public function down(): void { Schema::dropIfExists('stock_opname_items'); }
};

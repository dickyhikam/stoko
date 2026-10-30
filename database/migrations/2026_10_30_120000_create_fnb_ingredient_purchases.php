<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Belanja bahan warung: satu kali belanja (pasar/toko atau supplier) berisi beberapa bahan.
        // Harga per kemasan terakhir jadi dasar HPP menu (lihat RecipeService).
        Schema::create('fnb_ingredient_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('purchased_on');
            $table->string('source', 10);                           // pasar | supplier
            $table->string('place', 80);                            // nama pasar/toko/supplier
            $table->string('note', 200)->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('voided_at')->nullable();             // dibatalkan: stok dikembalikan
            $table->timestamps();
            $table->index(['tenant_id', 'purchased_on'], 'fnb_ing_pur_tenant_date_index');
        });

        Schema::create('fnb_ingredient_purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained('fnb_ingredient_purchases')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('fnb_ingredients')->cascadeOnDelete();
            $table->unsignedInteger('packs');                       // jumlah kemasan dibeli
            $table->unsignedInteger('pack_size');                   // isi per kemasan (satuan bahan: gram/ml/pcs)
            $table->unsignedInteger('pack_price');                  // harga per kemasan
            $table->unsignedInteger('subtotal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_ingredient_purchase_items');
        Schema::dropIfExists('fnb_ingredient_purchases');
    }
};

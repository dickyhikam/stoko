<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Sidik jari visual" barang untuk scan tanpa barcode: vektor embedding (float32,
 * base64) dari model MobileNet di HP. Fotonya sendiri tidak disimpan.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('product_visuals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('dim');
            $table->text('vector');               // base64 float32, sudah dinormalisasi
            $table->string('source', 10)->default('teach'); // teach | confirm
            $table->timestamps();
            $table->index(['tenant_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_visuals');
    }
};

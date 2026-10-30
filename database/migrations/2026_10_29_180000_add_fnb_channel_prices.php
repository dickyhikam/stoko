<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harga ojol (docs/SPEC.md bagian 5.4): kenaikan otomatis per kanal + harga pas per menu.
 * Tabel khusus warung → awalan `fnb_`.
 */
return new class extends Migration {
    public function up(): void
    {
        // Pengaturan per kanal ojol: aktif + naik berapa persen + dibulatkan ke atas kelipatan berapa
        Schema::create('fnb_channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);                                   // gofood | grabfood | shopeefood
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('markup_percent')->default(0);
            $table->unsignedInteger('round_to')->default(500);
            $table->timestamps();
            $table->unique(['tenant_id', 'code']);
        });

        // Harga pas per menu per kanal (menimpa hitungan persen). Ikut tenant lewat produk.
        Schema::create('fnb_product_channel_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 20);
            $table->unsignedInteger('price');
            $table->timestamps();
            $table->unique(['product_id', 'channel']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('channel', 20)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('channel');
        });
        Schema::dropIfExists('fnb_product_channel_prices');
        Schema::dropIfExists('fnb_channels');
    }
};

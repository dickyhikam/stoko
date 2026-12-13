<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Analisa usaha: biaya rutin & modal awal yang diisi pemilik, dan potongan tiap aplikasi ojol. */
return new class extends Migration
{
    public function up(): void
    {
        // Satu baris = daftar biaya yang berlaku mulai bulan itu sampai ada baris bulan yang lebih baru
        Schema::create('business_costs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->char('month', 7);       // 2026-12
            $table->json('items');          // [{kind, name, amount, period}]
            $table->timestamps();
            $table->unique(['tenant_id', 'month']);
        });

        Schema::table('tenants', fn (Blueprint $table) => $table->unsignedBigInteger('startup_capital')->nullable()->after('fnb_settings'));
        Schema::table('fnb_channels', fn (Blueprint $table) => $table->unsignedTinyInteger('commission_percent')->default(20)->after('markup_percent'));
    }

    public function down(): void
    {
        Schema::table('fnb_channels', fn (Blueprint $table) => $table->dropColumn('commission_percent'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('startup_capital'));
        Schema::dropIfExists('business_costs');
    }
};

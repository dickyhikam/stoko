<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Metode bayar yang dipakai kasir (QRIS, transfer + daftar rekening, kartu). Tunai selalu aktif.
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('payment_settings')->nullable()->after('qris_image_path');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('payment_settings');
        });
    }
};

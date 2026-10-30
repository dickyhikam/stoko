<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Gambar QRIS statis milik usaha, ditampilkan di kasir saat pembeli bayar QRIS
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('qris_image_path')->nullable()->after('receipt_footer');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('qris_image_path');
        });
    }
};

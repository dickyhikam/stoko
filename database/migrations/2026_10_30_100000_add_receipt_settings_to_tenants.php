<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Atur isi struk (fitur berbayar): saklar info, teks atas, ukuran kertas, QR, dan logo
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('receipt_settings')->nullable()->after('receipt_footer');
            $table->string('receipt_logo_path')->nullable()->after('receipt_settings');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['receipt_settings', 'receipt_logo_path']);
        });
    }
};

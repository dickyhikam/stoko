<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 3: pembayaran langganan lewat Midtrans Snap (halaman bayar Midtrans + webhook). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('redirect_url')->nullable()->after('snap_token');
            $table->string('payment_type', 40)->nullable()->after('redirect_url');   // qris, gopay, bank_transfer, ...
            $table->string('gateway_status', 30)->nullable()->after('payment_type'); // transaction_status terakhir dari Midtrans
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['redirect_url', 'payment_type', 'gateway_status']);
        });
    }
};

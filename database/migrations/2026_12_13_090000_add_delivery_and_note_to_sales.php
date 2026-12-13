<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jadwal & status kirim serta catatan pesanan: opsional, tampil di invoice kalau diisi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('order_note', 300)->nullable()->after('fulfillment_status');
            $table->dateTime('delivery_at')->nullable()->after('order_note');                 // jadwal kirim
            $table->string('delivery_status', 20)->nullable()->after('delivery_at');          // preparing | ready | shipped | delivered
            $table->dateTime('delivery_status_at')->nullable()->after('delivery_status');     // kapan status terakhir diubah
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['order_note', 'delivery_at', 'delivery_status', 'delivery_status_at']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ID transaksi buatan HP kasir (mode offline). Kiriman ulang dengan ID yang sama
 * mengembalikan transaksi yang sudah tersimpan, bukan membuat transaksi ganda.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('invoice_number');
            $table->unique(['tenant_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });
    }
};

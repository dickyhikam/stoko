<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2 F&B (docs/SPEC.md bagian 5.4): meja + self-order QR + papan pesanan.
 * Tabel khusus warung memakai awalan `fnb_`. Kolom baru di `sales` punya default,
 * jadi transaksi lama & POS retail tidak berubah.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('fnb_dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 30);
            // Token di URL QR; bisa diganti kalau QR lama perlu dimatikan
            $table->string('qr_token', 40)->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('dining_table_id')->nullable()->after('customer_label')->constrained('fnb_dining_tables')->nullOnDelete();
            $table->string('source', 20)->default('cashier')->after('dining_table_id');     // cashier | self_order
            $table->string('fulfillment_status', 20)->nullable()->after('status');           // waiting | preparing | ready | served
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dining_table_id');
            $table->dropColumn(['source', 'fulfillment_status']);
        });

        Schema::dropIfExists('fnb_dining_tables');
    }
};

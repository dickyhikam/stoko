<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 1 F&B (docs/SPEC.md bagian 5.1 & 5.2). Semua kolom baru punya default
 * supaya data dan alur retail yang ada tidak berubah.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            // grid = tombol menu biasa; prasmanan = grid topping tap-untuk-tambah per mangkuk
            $table->string('display_mode', 20)->default('grid')->after('name');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('name');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->string('order_type', 20)->nullable()->after('customer_id');      // dine_in | takeaway
            $table->string('customer_label', 60)->nullable()->after('order_type');   // nama / no. meja / antrian
            $table->string('status', 20)->default('completed')->after('is_paid_off'); // completed | void
            $table->string('void_reason', 200)->nullable()->after('status');
            $table->foreignId('voided_by')->nullable()->after('void_reason')->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable()->after('voided_by');
            $table->index(['tenant_id', 'status', 'created_at']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->string('note', 150)->nullable()->after('subtotal');
            $table->unsignedSmallInteger('group_no')->nullable()->after('note');
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_required')->default(false);
            $table->unsignedSmallInteger('min_select')->default(0);
            $table->unsignedSmallInteger('max_select')->nullable(); // null = bebas
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('price')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('product_modifier_group', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->primary(['product_id', 'modifier_group_id']);
        });

        Schema::create('sale_item_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('modifier_id')->nullable()->constrained()->nullOnDelete();
            // Snapshot: mengubah menu tidak mengubah transaksi lama
            $table->string('name');
            $table->unsignedInteger('price')->default(0);
            $table->unsignedSmallInteger('quantity')->default(1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_item_modifiers');
        Schema::dropIfExists('product_modifier_group');
        Schema::dropIfExists('modifiers');
        Schema::dropIfExists('modifier_groups');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['note', 'group_no']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'status', 'created_at']);
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['order_type', 'customer_label', 'status', 'void_reason', 'voided_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });

        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('display_mode');
        });
    }
};

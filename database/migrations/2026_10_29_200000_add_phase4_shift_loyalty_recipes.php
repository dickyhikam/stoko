<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4 (docs/SPEC.md bagian 5.6): shift kasir, member & poin, resep/HPP bahan warung.
 * Tabel bersama tanpa awalan; tabel khusus warung memakai `fnb_`.
 */
return new class extends Migration {
    public function up(): void
    {
        // Siapa yang menerima uang & kapan — dasar hitung uang laci per shift
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('is_paid_off');
            $table->foreignId('paid_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
            $table->unsignedInteger('points_earned')->default(0)->after('discount_note');
            $table->unsignedInteger('points_redeemed')->default(0)->after('points_earned');
        });

        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->unsignedInteger('opening_cash')->default(0);
            $table->timestamp('closed_at')->nullable();
            $table->unsignedInteger('expected_cash')->nullable();   // dihitung saat tutup
            $table->unsignedInteger('closing_cash')->nullable();    // uang yang dihitung kasir
            $table->string('note', 200)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'user_id', 'closed_at']);
        });

        Schema::create('loyalty_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(false);
            $table->unsignedInteger('earn_per')->default(10000);   // belanja Rp sekian = 1 poin
            $table->unsignedInteger('point_value')->default(100);  // 1 poin = potongan Rp sekian
            $table->unsignedInteger('min_redeem')->default(10);    // minimal poin sekali tukar
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('points')->default(0)->after('debt_balance');
        });

        Schema::create('customer_point_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->integer('points');                  // + dapat, − tukar / batal
            $table->string('type', 20);                 // earn | redeem | reverse | adjust
            $table->string('note', 150)->nullable();
            $table->timestamps();
        });

        Schema::create('fnb_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('unit', 10)->default('gram');           // gram | ml | pcs
            // Harga beli terakhir per kemasan (mis. 1000 gram = Rp 14.000) → harga per satuan
            $table->unsignedInteger('pack_size')->default(1);
            $table->unsignedInteger('pack_price')->default(0);
            $table->integer('stock')->default(0);                  // boleh minus: resep jarang persis
            $table->unsignedInteger('min_stock')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('fnb_recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('fnb_ingredients')->cascadeOnDelete();
            $table->unsignedInteger('quantity');                   // dalam satuan bahan per 1 porsi
            $table->timestamps();
            $table->unique(['product_id', 'ingredient_id']);
        });

        Schema::create('fnb_ingredient_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('fnb_ingredients')->cascadeOnDelete();
            $table->string('type', 10);                            // in | out | adjust
            $table->integer('quantity');                           // bertanda: + masuk, − keluar
            $table->string('note', 150)->nullable();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'ingredient_id', 'created_at'], 'fnb_ing_mov_tenant_ingredient_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_ingredient_movements');
        Schema::dropIfExists('fnb_recipe_items');
        Schema::dropIfExists('fnb_ingredients');
        Schema::dropIfExists('customer_point_logs');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('points'));
        Schema::dropIfExists('loyalty_programs');
        Schema::dropIfExists('cashier_shifts');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('paid_by');
            $table->dropColumn(['paid_at', 'points_earned', 'points_redeemed']);
        });
    }
};

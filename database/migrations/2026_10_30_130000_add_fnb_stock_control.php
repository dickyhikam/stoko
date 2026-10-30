<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Gudang & dapur: kalau dinyalakan, belanja masuk gudang dan resep memotong stok dapur (`stock`)
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('fnb_settings')->nullable()->after('payment_settings');
        });
        Schema::table('fnb_ingredients', function (Blueprint $table) {
            $table->integer('storeroom_stock')->default(0)->after('stock');
        });
        Schema::table('fnb_ingredient_movements', function (Blueprint $table) {
            $table->string('location', 10)->default('kitchen')->after('type');   // kitchen | storeroom
        });

        // Pesanan supplier: permintaan → dipesan → diterima (dicek per baris)
        Schema::table('fnb_ingredient_purchases', function (Blueprint $table) {
            $table->string('status', 10)->default('received')->after('source');  // requested | ordered | received
            $table->foreignId('supplier_id')->nullable()->after('status')->constrained()->nullOnDelete();
            $table->boolean('to_storeroom')->default(false)->after('total');      // stok masuk gudang saat diterima
            $table->timestamp('ordered_at')->nullable()->after('to_storeroom');
            $table->timestamp('received_at')->nullable()->after('ordered_at');
        });
        Schema::table('fnb_ingredient_purchase_items', function (Blueprint $table) {
            $table->unsignedInteger('ordered_packs')->nullable()->after('ingredient_id');
            $table->string('received_note', 150)->nullable()->after('subtotal');  // mis. kurang 1, layu
        });

        // Hitung sisa saat tutup: stok sistem vs hitungan fisik → susut
        Schema::create('fnb_ingredient_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->integer('loss_value')->default(0);     // total selisih dalam rupiah (negatif = susut)
            $table->timestamps();
            $table->index(['tenant_id', 'created_at'], 'fnb_ing_cnt_tenant_created_index');
        });
        Schema::create('fnb_ingredient_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('count_id')->constrained('fnb_ingredient_counts')->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('fnb_ingredients')->cascadeOnDelete();
            $table->integer('expected');                   // stok dapur menurut sistem
            $table->integer('counted');
            $table->integer('used_today')->default(0);     // terpakai menurut resep hari itu (konteks)
            $table->decimal('unit_cost', 12, 4)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_ingredient_count_items');
        Schema::dropIfExists('fnb_ingredient_counts');
        Schema::table('fnb_ingredient_purchase_items', fn (Blueprint $t) => $t->dropColumn(['ordered_packs', 'received_note']));
        Schema::table('fnb_ingredient_purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_id');
            $table->dropColumn(['status', 'to_storeroom', 'ordered_at', 'received_at']);
        });
        Schema::table('fnb_ingredient_movements', fn (Blueprint $t) => $t->dropColumn('location'));
        Schema::table('fnb_ingredients', fn (Blueprint $t) => $t->dropColumn('storeroom_stock'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('fnb_settings'));
    }
};

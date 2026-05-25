<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_amount')->default(0)->after('total_amount');
            $table->unsignedInteger('discount_amount')->default(0)->after('subtotal_amount');
            $table->string('discount_note')->nullable()->after('discount_amount');
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedInteger('discount_amount')->default(0)->after('quantity');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['subtotal_amount', 'discount_amount', 'discount_note']);
        });
        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }
};

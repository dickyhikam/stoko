<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->unsignedInteger('debt_amount')->default(0)->after('change_amount');
            $table->boolean('is_paid_off')->default(true)->after('debt_amount');
            $table->index(['tenant_id', 'is_paid_off']);
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['debt_amount', 'is_paid_off']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Denah meja: area (Dalam/Teras/...), jumlah kursi, bentuk, posisi di kanvas (satuan kanvas 1000 × 640)
        Schema::table('fnb_dining_tables', function (Blueprint $table) {
            $table->string('area', 40)->default('Utama')->after('name');
            $table->unsignedTinyInteger('seats')->default(4)->after('area');
            $table->string('shape', 10)->default('square')->after('seats');   // square | rect | round
            $table->unsignedSmallInteger('pos_x')->nullable()->after('shape');  // null = disusun otomatis
            $table->unsignedSmallInteger('pos_y')->nullable()->after('pos_x');
        });

        Schema::create('fnb_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dining_table_id')->nullable()->constrained('fnb_dining_tables')->nullOnDelete();
            $table->string('guest_name', 80);
            $table->string('phone', 20)->nullable();
            $table->unsignedSmallInteger('party_size')->default(2);
            $table->dateTime('reserved_at');
            $table->string('status', 10)->default('booked');   // booked | seated | done | cancelled | no_show
            $table->string('note', 200)->nullable();
            $table->timestamp('seated_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['tenant_id', 'reserved_at'], 'fnb_resv_tenant_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fnb_reservations');
        Schema::table('fnb_dining_tables', fn (Blueprint $t) => $t->dropColumn(['area', 'seats', 'shape', 'pos_x', 'pos_y']));
    }
};

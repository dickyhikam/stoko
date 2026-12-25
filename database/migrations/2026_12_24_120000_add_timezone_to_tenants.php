<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zona waktu per usaha: WIB, WITA, atau WIT (App\Support\TimeZone). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('timezone', 40)->nullable()->after('longitude');   // kosong = ikut APP_TIMEZONE
        });

        // Ketiganya mencatat kapan sesuatu terjadi, jadi harus ikut bergeser saat zona waktunya diganti: hanya TIMESTAMP yang begitu.
        // reserved_at & delivery_at tetap DATETIME: isinya jam yang diketik orang, jam 19.00 tetap jam 19.00.
        Schema::table('cashier_shifts', function (Blueprint $table) {
            // useCurrent: tanpa nilai bawaan, MySQL 5.7 mengubah isinya setiap baris disimpan
            $table->timestamp('opened_at')->useCurrent()->change();
        });
        Schema::table('sales', function (Blueprint $table) {
            $table->timestamp('drawer_at')->nullable()->change();
            $table->timestamp('delivery_status_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dateTime('drawer_at')->nullable()->change();
            $table->dateTime('delivery_status_at')->nullable()->change();
        });
        Schema::table('cashier_shifts', fn (Blueprint $table) => $table->dateTime('opened_at')->change());
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('timezone'));
    }
};

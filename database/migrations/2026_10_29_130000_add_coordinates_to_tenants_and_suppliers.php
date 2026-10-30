<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Titik peta untuk alamat toko & supplier (dipilih lewat peta OpenStreetMap). */
return new class extends Migration {
    public function up(): void
    {
        foreach (['tenants', 'suppliers'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->decimal('latitude', 10, 7)->nullable()->after('address');
                $t->decimal('longitude', 10, 7)->nullable()->after('latitude');
            });
        }
    }

    public function down(): void
    {
        foreach (['tenants', 'suppliers'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['latitude', 'longitude']));
        }
    }
};

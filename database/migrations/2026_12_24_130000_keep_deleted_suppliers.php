<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Supplier yang dihapus hilang dari daftar pilihan, tapi namanya tetap terbaca di pembelian lama. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('suppliers', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        Schema::table('suppliers', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};

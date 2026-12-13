<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Logo di profil toko/warung. Struk & invoice memakainya kalau tidak ada logo khusus struk (receipt_logo_path). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->string('logo_path')->nullable()->after('name'));
    }

    public function down(): void
    {
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn('logo_path'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panduan pengguna baru: tur singkat yang sudah dilihat & daftar "Mulai di sini" yang disembunyikan.
 * {"tours": {"pos": "2026-10-30T10:00:00+07:00"}, "hidden_checklist": [12]}
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('guide')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('guide');
        });
    }
};

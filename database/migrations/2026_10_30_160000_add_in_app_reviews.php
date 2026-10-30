<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penilaian dari dalam aplikasi: pemilik usaha diminta menilai Tosellba setelah
 * beberapa waktu pemakaian, dan diingatkan lagi berkala sampai benar-benar menilai.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('testimonials', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('tenant_id')->constrained()->nullOnDelete(); // pemilik yang menilai
            $table->string('source', 10)->nullable()->after('user_id');      // invite | app | null (ditulis admin)
            $table->boolean('publishable')->default(true)->after('source');  // pemilik mengizinkan tampil di situs
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('review_snoozed_at')->nullable(); // terakhir menekan "Nanti saja"
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('review_snoozed_at');
        });
        Schema::table('testimonials', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['source', 'publishable']);
        });
    }
};

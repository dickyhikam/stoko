<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode voucher langganan dari tim Tosellba untuk pemilik usaha:
 * potongan persen / rupiah, atau gratis langganan beberapa hari.
 * Voucher dihitung terpakai lewat payment lunas yang memakainya.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('type', 12);                          // percent | amount | free_days
            $table->unsignedInteger('value');                    // persen, rupiah, atau jumlah hari
            $table->string('plan', 30)->nullable();              // null = semua paket berbayar
            $table->unsignedInteger('max_uses')->nullable();     // null = tanpa batas
            $table->boolean('new_only')->default(false);         // hanya yang belum pernah berlangganan
            $table->string('email', 120)->nullable();            // khusus satu akun pemilik
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('note', 160)->nullable();             // catatan internal tim
            $table->timestamps();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('voucher_id')->nullable()->after('plan')->constrained()->nullOnDelete();
            $table->unsignedInteger('discount')->default(0)->after('amount');   // potongan voucher (rupiah)
            $table->unsignedSmallInteger('days')->default(30)->after('discount'); // masa aktif yang didapat
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['discount', 'days']);
        });
        Schema::dropIfExists('vouchers');
    }
};

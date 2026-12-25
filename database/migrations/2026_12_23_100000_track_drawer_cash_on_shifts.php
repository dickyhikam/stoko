<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Uang laci dicatat ke shift yang benar-benar memegang uangnya: pelunasan hutang, pembatalan, dan transaksi offline susulan. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('cashier_shifts', function (Blueprint $table) {
            // timestamp wajib-isi di MySQL 5.7/MariaDB lama ikut berubah setiap baris disimpan; datetime tidak
            $table->dateTime('opened_at')->change();
            // Bisa minus: uang yang dikembalikan lebih besar dari uang awal + tunai masuk
            $table->bigInteger('expected_cash')->nullable()->change();
            // Bagian expected_cash dari transaksi offline yang baru terkirim setelah shift ditutup
            $table->unsignedInteger('late_cash')->default(0)->after('expected_cash');
        });

        Schema::table('sales', function (Blueprint $table) {
            // Kapan uangnya dihitung ke laci, kalau berbeda dari paid_at (transaksi offline di luar jam shift mana pun)
            $table->dateTime('drawer_at')->nullable()->after('paid_by');
            // Uang tunai yang dikembalikan saat batal, dan laci asalnya (kosong = tidak diambil dari laci)
            $table->unsignedInteger('refund_cash')->nullable()->after('voided_at');
            $table->foreignId('refund_shift_id')->nullable()->after('refund_cash')->constrained('cashier_shifts')->nullOnDelete();
        });

        Schema::table('customer_payments', function (Blueprint $table) {
            // Laci yang menerima uang pelunasan (kosong = tidak masuk laci, mis. transfer)
            $table->foreignId('cashier_shift_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('cashier_shift_id'));
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refund_shift_id');
            $table->dropColumn(['drawer_at', 'refund_cash']);
        });
        // opened_at & expected_cash sengaja tidak dikembalikan ke tipe lama: bisa merusak isinya
        Schema::table('cashier_shifts', fn (Blueprint $table) => $table->dropColumn('late_cash'));
    }
};

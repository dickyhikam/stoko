<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Akun bisa ditangguhkan Super Admin (tidak bisa masuk sampai diaktifkan lagi)
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('current_tenant_id');
            $table->string('suspended_reason', 255)->nullable()->after('suspended_at');
        });

        // Log aktivitas tahu objeknya (toko/akun mana) supaya bisa ditampilkan per halaman
        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->string('subject_type', 40)->nullable()->after('subject');
            $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropColumn(['subject_type', 'subject_id']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['suspended_at', 'suspended_reason']);
        });
    }
};

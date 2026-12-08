<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan masalah dari dalam aplikasi (halaman Bantuan) + balasan tim Tosellba (panel admin).
 * Konteks (halaman, peran, paket, perangkat) diisi otomatis supaya tim tidak perlu bertanya bolak-balik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20);                     // bayar | kasir | printer | laporan | akun | lainnya
            $table->string('subject', 120);                     // potongan pesan pertama, untuk daftar
            $table->string('status', 10)->default('open');      // open | answered | closed
            $table->json('context')->nullable();
            $table->timestamp('last_admin_reply_at')->nullable();
            $table->timestamp('seen_at')->nullable();           // pelapor terakhir membuka halaman Bantuan
            $table->timestamps();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('admins')->nullOnDelete();
            $table->text('body');
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
    }
};

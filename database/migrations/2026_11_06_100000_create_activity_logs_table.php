<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catatan perubahan per usaha: siapa mengubah harga/menu, menyesuaikan stok, atau membatalkan transaksi.
 * Diisi otomatis oleh App\Observers\ActivityObserver. Tidak bisa diubah atau dihapus dari aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);             // product.updated | product.deleted | sale.voided | stock.changed
            $table->string('subject_type', 40);       // product | ingredient | sale
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_label', 150);     // nama/no. transaksi saat kejadian (tetap terbaca walau datanya dihapus)
            $table->json('changes')->nullable();      // {"selling_price": [12000, 13000]} atau detail kejadian
            $table->string('note', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['tenant_id', 'created_at']);
            $table->index(['tenant_id', 'subject_type', 'subject_id']);
        });

        // Riwayat stok toko belum menyimpan pelakunya (riwayat bahan warung sudah)
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('reference_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
        Schema::dropIfExists('activity_logs');
    }
};

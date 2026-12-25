<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Laporan menghitung penjualan pada hari uangnya diterima (paid_at), sama dengan Shift. */
return new class extends Migration {
    public function up(): void
    {
        // Transaksi sebelum ada shift belum punya paid_at; saat itu semuanya dibayar di tempat
        DB::table('sales')->where('status', 'completed')->whereNull('paid_at')->update(['paid_at' => DB::raw('created_at')]);

        Schema::table('sales', function (Blueprint $table) {
            // created_at ikut: tagihan yang belum dibayar dicari dengan (paid_at kosong, created_at di periode ini)
            $table->index(['tenant_id', 'paid_at', 'created_at']);
        });
    }

    public function down(): void
    {
        // Isi paid_at dibiarkan: tidak bisa dibedakan lagi mana yang tadinya kosong
        Schema::table('sales', fn (Blueprint $table) => $table->dropIndex(['tenant_id', 'paid_at', 'created_at']));
    }
};

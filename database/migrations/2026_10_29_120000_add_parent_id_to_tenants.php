<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Toko pusat & cabang: cabang menunjuk ke toko pusatnya (parent_id), pusat = null.
 * Selalu satu tingkat (cabang tidak punya cabang).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->foreignId('parent_id')->nullable()->after('owner_user_id')->constrained('tenants')->nullOnDelete();
        });

        // Data lama: onboarding hanya membuat toko pertama, toko tambahan selalu lewat
        // "Tambah outlet". Jadi toko pertama tiap pemilik = pusat, sisanya cabangnya.
        $owners = DB::table('tenants')->select('owner_user_id')->groupBy('owner_user_id')->havingRaw('count(*) > 1')->pluck('owner_user_id');
        foreach ($owners as $ownerId) {
            $ids = DB::table('tenants')->where('owner_user_id', $ownerId)->orderBy('id')->pluck('id');
            DB::table('tenants')->whereIn('id', $ids->slice(1))->update(['parent_id' => $ids->first()]);
        }
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');
        });
    }
};

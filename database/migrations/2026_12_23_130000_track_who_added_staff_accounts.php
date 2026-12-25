<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Pemilik yang membuatkan akun karyawan ini. Akun yang sudah dilepas dari semua toko
        // hanya boleh dipasang lagi oleh pemilik yang sama, supaya akun orang lain tidak bisa diambil alih.
        Schema::table('users', fn (Blueprint $table) => $table->foreignId('added_by_user_id')->nullable()->after('current_tenant_id')
            ->constrained('users')->nullOnDelete());

        // Karyawan lama: pemilik toko tempat mereka terdaftar (akun pemilik toko sendiri tidak ditandai)
        $rows = DB::table('tenant_users')->join('tenants', 'tenants.id', '=', 'tenant_users.tenant_id')
            ->whereIn('tenant_users.role', ['admin', 'kasir'])->orderBy('tenant_users.id')
            ->get(['tenant_users.user_id', 'tenants.owner_user_id']);
        $owners = DB::table('tenants')->pluck('owner_user_id')->flip();
        foreach ($rows->unique('user_id') as $row) {
            if ($row->owner_user_id && ! isset($owners[$row->user_id]) && $row->owner_user_id !== $row->user_id) {
                DB::table('users')->where('id', $row->user_id)->update(['added_by_user_id' => $row->owner_user_id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('added_by_user_id'));
    }
};

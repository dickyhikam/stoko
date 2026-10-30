<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin Tosellba pindah dari users (flag is_super_admin) ke tabel admins
 * dengan guard sendiri. Akun & log aktivitas lama ikut dipindah.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('admins', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        // Hash kata sandi ikut dipindah, jadi admin tetap masuk dengan sandi lama
        $old = DB::table('users')->where('is_super_admin', true)->get();
        foreach ($old as $u) {
            DB::table('admins')->insert([
                'name'       => $u->name,
                'email'      => $u->email,
                'password'   => $u->password,
                'created_at' => $u->created_at,
                'updated_at' => now(),
            ]);
        }

        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->foreignId('admin_id')->nullable()->after('id')->constrained('admins')->nullOnDelete();
        });
        foreach ($old as $u) {
            DB::table('admin_activity_logs')->where('user_id', $u->id)->update([
                'admin_id' => DB::table('admins')->where('email', $u->email)->value('id'),
            ]);
        }
        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        // site_settings.updated_by: id user lama → id admin (hitung dulu supaya id tidak bertabrakan)
        $settingAdmin = DB::table('site_settings')->whereNotNull('updated_by')->get(['id', 'updated_by'])
            ->mapWithKeys(fn ($row) => [$row->id => DB::table('admins')->where('email', $old->firstWhere('id', $row->updated_by)?->email)->value('id')]);
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropForeign(['updated_by']);
        });
        foreach ($settingAdmin as $settingId => $adminId) {
            DB::table('site_settings')->where('id', $settingId)->update(['updated_by' => $adminId]);
        }
        Schema::table('site_settings', function (Blueprint $table) {
            $table->foreign('updated_by')->references('id')->on('admins')->nullOnDelete();
        });

        // Akun lama yang tidak tergabung di toko mana pun dihapus; yang sempat
        // jadi anggota toko tetap ada sebagai user biasa (data transaksinya aman).
        DB::table('users')
            ->whereIn('id', $old->pluck('id'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('tenant_users')->whereColumn('tenant_users.user_id', 'users.id'))
            ->delete();

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_super_admin');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false)->after('current_tenant_id');
        });
        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
        Schema::table('site_settings', function (Blueprint $table) {
            $table->dropForeign(['updated_by']);
        });

        $settingAdmin = DB::table('site_settings')->whereNotNull('updated_by')->pluck('updated_by', 'id');
        $userIdByAdmin = [];
        foreach (DB::table('admins')->get() as $a) {
            $userId = DB::table('users')->where('email', $a->email)->value('id')
                ?? DB::table('users')->insertGetId([
                    'name'       => $a->name,
                    'email'      => $a->email,
                    'password'   => $a->password,
                    'created_at' => $a->created_at,
                    'updated_at' => now(),
                ]);
            DB::table('users')->where('id', $userId)->update(['is_super_admin' => true]);
            DB::table('admin_activity_logs')->where('admin_id', $a->id)->update(['user_id' => $userId]);
            $userIdByAdmin[$a->id] = $userId;
        }
        foreach ($settingAdmin as $settingId => $adminId) {
            DB::table('site_settings')->where('id', $settingId)->update(['updated_by' => $userIdByAdmin[$adminId] ?? null]);
        }
        Schema::table('site_settings', function (Blueprint $table) {
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
        });

        Schema::table('admin_activity_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('admin_id');
        });
        Schema::dropIfExists('admins');
    }
};

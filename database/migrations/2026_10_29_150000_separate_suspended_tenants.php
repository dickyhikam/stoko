<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Suspend admin dulu disimpan sebagai subscription_status = expired, sama dengan masa aktif
 * habis. Sekarang masa aktif habis bisa turun ke Paket Gratis, jadi suspend butuh status
 * sendiri. Toko yang aksi admin terakhirnya "tenant.suspend" dipindah ke status suspended.
 */
return new class extends Migration {
    public function up(): void
    {
        $last = DB::table('admin_activity_logs')->where('subject_type', 'tenant')
            ->whereIn('action', ['tenant.suspend', 'tenant.activate', 'tenant.extend_trial'])
            ->orderBy('id')->get(['subject_id', 'action'])
            ->groupBy('subject_id')->map(fn ($rows) => $rows->last()->action);

        $ids = $last->filter(fn ($a) => $a === 'tenant.suspend')->keys();
        if ($ids->isNotEmpty()) {
            DB::table('tenants')->whereIn('id', $ids)->where('subscription_status', 'expired')
                ->update(['subscription_status' => 'suspended']);
        }
    }

    public function down(): void
    {
        DB::table('tenants')->where('subscription_status', 'suspended')->update(['subscription_status' => 'expired']);
    }
};

<?php

use App\Support\Site;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            // Email "paket habis" yang belum terkirim (free | expired) dan kapan paketnya habis
            $table->string('lapse_notice', 10)->nullable()->after('subscription_ends_at');
            $table->timestamp('lapsed_at')->nullable()->after('lapse_notice');
            // Pengingat sebelum paket habis sudah diurus sampai tanggal ini
            $table->date('reminders_checked_on')->nullable()->after('lapsed_at');
        });

        // Harga normal saat tagihan dibuat: yang dibayar di bawahnya = harga perkenalan yang terkunci untuk toko itu
        Schema::table('payments', fn (Blueprint $table) => $table->unsignedInteger('normal_price')->nullable()->after('discount'));

        if (! DB::table('payments')->where('status', 'paid')->exists()) {
            return;
        }
        // Pembayaran lama: hanya yang cocok dengan harga promo yang dikenal, sama seperti aturan sebelumnya
        $site = Site::get('promo');
        $plan = config('plans.plans.lengkap', []);
        $normal = (int) ($site['normal'] ?? $plan['price'] ?? 0);
        $promos = array_filter([(int) ($site['price'] ?? 0), (int) ($plan['promo']['price'] ?? 0)], fn ($p) => $p > 0 && $p < $normal);
        foreach (array_unique($promos) as $promo) {
            DB::table('payments')->where('plan', 'lengkap')->whereRaw('amount + discount = ?', [$promo])->update(['normal_price' => $normal]);
        }
    }

    public function down(): void
    {
        Schema::table('payments', fn (Blueprint $table) => $table->dropColumn('normal_price'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['lapse_notice', 'lapsed_at', 'reminders_checked_on']));
    }
};

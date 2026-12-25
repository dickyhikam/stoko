<?php

namespace Tests\Qc;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\Voucher;
use App\Notifications\MovedToFreePlan;
use App\Notifications\SubscriptionExpired;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use App\Support\Site;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC paket & langganan — batch A.
 * Setiap test LULUS = perilaku bermasalah itu MASIH ADA (test menegaskan perilaku yang sekarang terjadi).
 */
class QcLanggananATest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();
        config([
            'services.payments.demo_enabled' => true,
            'services.midtrans.enabled' => false,
            'services.duitku.enabled' => false,
            'services.qiospay.enabled' => false,
        ]);
    }

    /** A1. Toko yang disuspend Super Admin bisa membuka checkout dan "membeli" pembukaan suspend. */
    public function test_A1_toko_disuspend_aktif_lagi_setelah_bayar(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => Tenant::SUSPENDED, 'subscription_ends_at' => now()->addDays(10)])->save();
        TenantContext::clear();

        // Aplikasi terkunci…
        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->actingAs($owner)->get('/paket-habis')->assertOk()->assertSee('sedang disuspend');
        // …tapi halaman bayar tetap terbuka
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Tandai Sudah Bayar');

        Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])->call('markPaidDemo');

        $tenant->refresh();
        $this->assertSame('active', $tenant->subscription_status, 'suspend terangkat oleh pembayaran');
        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertOk();
    }

    /** A1b. Sama lewat webhook gateway sungguhan (Midtrans): tagihan dibuat, toko disuspend, webhook lunas mengangkat suspend. */
    public function test_A1b_webhook_lunas_mengangkat_suspend(): void
    {
        config(['services.midtrans.enabled' => true, 'services.midtrans.server_key' => 'SB-key', 'services.payments.demo_enabled' => false]);
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 't', 'redirect_url' => 'https://x.test/snap'])]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_status' => Tenant::SUSPENDED])->save();
        TenantContext::clear();

        // Suspended, tetap bisa membuat tagihan baru
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Lanjut Bayar');
        $payment = Payment::withoutGlobalScopes()->firstOrFail();
        TenantContext::clear();

        $gross = $payment->amount.'.00';
        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $payment->order_id.'200'.$gross.'SB-key'),
        ])->assertOk();

        $this->assertSame('active', $tenant->fresh()->subscription_status);
    }

    /** A2. Voucher "sekali per akun" bisa dipakai berkali-kali: buka link voucher 2x → 2 tagihan berdiskon, dua-duanya bisa dibayar. */
    public function test_A2_voucher_sekali_pakai_terpakai_dua_kali_lewat_dua_tagihan_pending(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $v = Voucher::create(['code' => 'HEMAT50', 'type' => 'percent', 'value' => 50, 'max_uses' => 1]);

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')->assertOk()->assertSee('Rp 17.500');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')->assertOk()->assertSee('Rp 17.500');

        $pending = Payment::where('status', 'pending')->where('voucher_id', $v->id)->get();
        $this->assertCount(2, $pending, 'tiap buka link voucher membuat tagihan baru, yang lama tidak dibatalkan');

        $svc = app(PaymentService::class);
        $pending->each(fn ($p) => $svc->markPaid($p));

        $this->assertSame(2, $v->redemptions()->count(), 'kuota 1 & sekali-per-akun: terpakai 2x oleh akun yang sama');
        $this->assertSame([17500, 17500], Payment::where('status', 'paid')->pluck('amount')->all());
        $this->assertEqualsWithDelta(60, now()->diffInDays($tenant->fresh()->subscription_ends_at), 1);
    }

    /** A3. Kuota voucher (max_uses) jebol: dua pemilik membuat tagihan sebelum ada yang lunas, dua-duanya dapat potongan. */
    public function test_A3_kuota_voucher_jebol_oleh_tagihan_pending(): void
    {
        $v = Voucher::create(['code' => 'SATU', 'type' => 'percent', 'value' => 50, 'max_uses' => 1]);
        $svc = app(PaymentService::class);

        [, $a] = $this->makeUserWithTenant('owner');
        $pa = $svc->createCheckout($a, 'lengkap', $v);
        [, $b] = $this->makeUserWithTenant('owner');
        $pb = $svc->createCheckout($b, 'lengkap', $v);
        $this->assertSame([17500, 17500], [$pa->amount, $pb->amount]);

        // Pelunasan datang dari webhook gateway (tanpa TenantContext)
        TenantContext::clear();
        $svc->markPaid($pa);
        $svc->markPaid($pb);

        $this->assertSame(2, $v->redemptions()->count());
        $this->assertSame('used_up', $v->fresh()->state());
    }

    /** A4. Janji "harga perkenalan tetap berlaku saat perpanjang" putus saat admin mematikan / mengganti promo. */
    public function test_A4_harga_terkunci_hilang_saat_admin_mematikan_atau_mengubah_promo(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $svc = app(PaymentService::class);
        $svc->markPaid($svc->createCheckout($tenant, 'lengkap'));   // bayar Rp 35.000 saat promo

        // Promo lewat tanggal: harga tetap terkunci (benar)
        config(['plans.plans.lengkap.promo.until' => now()->subDay()->toDateString()]);
        $this->assertSame(35000, PlanLimits::price('lengkap', $tenant->fresh()));

        // Admin mengosongkan "Harga promo" (form: "kosong = tanpa promo") → disimpan sebagai price 0
        Site::put('promo', ['normal' => 50000, 'price' => 0, 'until' => null, 'label' => null]);
        $this->assertSame(50000, PlanLimits::price('lengkap', $tenant->fresh()), 'pelanggan lama sekarang ditagih harga normal');

        // Admin membuat promo baru dengan harga lain yang sudah lewat tanggalnya → kunci juga tidak cocok lagi
        Site::put('promo', ['normal' => 50000, 'price' => 30000, 'until' => now()->subDay()->toDateString(), 'label' => 'Promo Lebaran']);
        $this->assertSame(50000, PlanLimits::price('lengkap', $tenant->fresh()));
        $this->assertSame(50000, $svc->createCheckout($tenant->fresh(), 'lengkap')->amount);
    }

    /** A5. Email "pindah ke Paket Gratis" / "paket habis" tidak pernah terkirim kalau toko dibuka sebelum cron 06:00. */
    public function test_A5_email_paket_habis_tidak_terkirim_kalau_middleware_lebih_dulu(): void
    {
        Notification::fake();

        // Usaha pertama: Lengkap habis → turun ke Gratis saat pemilik membuka aplikasi
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subHour()]);
        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertOk();
        $this->assertSame('gratis', $tenant->fresh()->subscription_plan);

        // Cabang: habis → terkunci saat dibuka
        $cabang = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-qc', 'owner_user_id' => $owner->id, 'parent_id' => $tenant->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subHour()]);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $cabang->id])->save();
        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->assertSame('expired', $cabang->fresh()->subscription_status);

        TenantContext::clear();
        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertNotSentTo($owner, MovedToFreePlan::class);
        Notification::assertNotSentTo($owner, SubscriptionExpired::class);
        Notification::assertNothingSent();
    }
}

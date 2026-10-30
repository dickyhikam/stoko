<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();
    }

    public function test_create_checkout_membuat_payment_pending(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'lengkap');

        $this->assertSame('pending', $payment->status);
        $this->assertSame('lengkap', $payment->plan);
        $this->assertSame(35000, $payment->amount); // harga perkenalan (promo s.d. 31 Des 2026)
        $this->assertSame($tenant->id, $payment->tenant_id);
        $this->assertStringStartsWith('ORD-', $payment->order_id);
    }

    public function test_create_checkout_paket_trial_dilarang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(PaymentService::class)->createCheckout($tenant, 'trial');
    }

    public function test_checkout_demo_ditolak_jika_demo_dan_gateway_produksi_tidak_aktif(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        config([
            'services.payments.demo_enabled' => false,
            'services.midtrans.enabled' => false,
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(PaymentService::class)->createCheckout($tenant, 'lengkap');
    }

    public function test_mark_paid_aktivasi_paket_dan_set_subscription_ends_at(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(1)]);

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'lengkap');
        $service->markPaid($payment);

        $tenant->refresh();
        $payment->refresh();

        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('lengkap', $tenant->subscription_plan);
        $this->assertSame('active', $tenant->subscription_status);
        $this->assertNull($tenant->trial_ends_at);
        $this->assertTrue($tenant->subscription_ends_at->isFuture());
        $this->assertEqualsWithDelta(30, now()->diffInDays($tenant->subscription_ends_at), 1);
    }

    public function test_halaman_checkout_dapat_diakses_dan_membuat_payment(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)
            ->get('/billing/checkout?plan=lengkap')
            ->assertOk()
            ->assertSee('Lengkap')
            ->assertSee('Rp 35.000')
            ->assertSee('Rp 50.000');

        $this->assertSame(1, Payment::where('tenant_id', $tenant->id)->count());
    }

    public function test_owner_tandai_lunas_demo_mengaktifkan_paket(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'trial', 'trial_ends_at' => now()->subDay(), 'subscription_status' => 'expired']);

        Livewire::actingAs($owner)
            ->test('billing.checkout', ['plan' => 'lengkap'])
            ->call('markPaidDemo')
            ->assertRedirect(route('dashboard'));

        $tenant->refresh();
        $this->assertSame('lengkap', $tenant->subscription_plan);
        $this->assertSame('active', $tenant->subscription_status);
    }

    public function test_halaman_expired_menampilkan_paket_berbayar(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_status' => 'expired']);

        $this->actingAs($owner)
            ->get('/paket-habis')
            ->assertOk()
            ->assertSee('Paket Lengkap')
            ->assertSee('Rp 35.000')
            ->assertDontSee('Coba Gratis');
    }

    public function test_riwayat_pembayaran_menampilkan_payment(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'lengkap');
        $service->markPaid($payment);

        $this->actingAs($owner)
            ->get('/lainnya/riwayat-bayar')
            ->assertOk()
            ->assertSee($payment->order_id)
            ->assertSee('Lunas');
    }

    public function test_riwayat_pembayaran_menampilkan_batas_bayar_dan_kedaluwarsa(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $baru = $service->createCheckout($tenant, 'lengkap');
        $lama = $service->createCheckout($tenant, 'lengkap');
        $lama->forceFill(['created_at' => now()->subHours(\App\Models\Payment::EXPIRES_HOURS + 1)])->save();

        $this->assertTrue($baru->fresh()->isAwaitingPayment());
        $this->assertTrue($lama->fresh()->isExpired());
        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertOk()
            ->assertSee('Menunggu bayar')
            ->assertSeeText('Bayar sebelum '.$baru->fresh()->expiresAt()->translatedFormat('j M, H:i'))
            ->assertSee('Kedaluwarsa');
    }

    public function test_lanjut_bayar_memakai_tagihan_lama_yang_masih_berlaku(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')
            ->assertSee(route('billing.checkout', ['plan' => 'lengkap', 'order' => $payment->order_id]));

        Livewire::withQueryParams(['plan' => 'lengkap', 'order' => $payment->order_id])->actingAs($owner)
            ->test('billing.checkout')->assertSet('payment.id', $payment->id)->assertSee($payment->order_id);
        $this->assertSame(1, \App\Models\Payment::count());

        // Lewat batas waktu: tagihan baru dibuat
        $payment->forceFill(['created_at' => now()->subDays(2)])->save();
        Livewire::withQueryParams(['plan' => 'lengkap', 'order' => $payment->order_id])->actingAs($owner)
            ->test('billing.checkout')->assertNotSet('payment.id', $payment->id);
        $this->assertSame(2, \App\Models\Payment::count());
    }

    public function test_payment_terikat_pada_tenant_scope(): void
    {
        [$ownerA, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        app(PaymentService::class)->createCheckout($tenantA, 'lengkap');

        [$ownerB, $tenantB] = $this->makeUserWithTenant('owner', 'Toko B');
        // context sekarang tenantB — tidak boleh lihat payment Toko A
        $this->assertSame(0, Payment::count());

        \App\Support\TenantContext::set($tenantA, 'owner');
        $this->assertSame(1, Payment::count());
    }
}

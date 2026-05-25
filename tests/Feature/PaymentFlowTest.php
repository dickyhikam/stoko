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

    public function test_create_checkout_membuat_payment_pending(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'basic');

        $this->assertSame('pending', $payment->status);
        $this->assertSame('basic', $payment->plan);
        $this->assertSame(25000, $payment->amount);
        $this->assertSame($tenant->id, $payment->tenant_id);
        $this->assertStringStartsWith('ORD-', $payment->order_id);
    }

    public function test_create_checkout_paket_trial_dilarang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(PaymentService::class)->createCheckout($tenant, 'trial');
    }

    public function test_mark_paid_aktivasi_paket_dan_set_subscription_ends_at(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(1)]);

        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'pro');
        $service->markPaid($payment);

        $tenant->refresh();
        $payment->refresh();

        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('pro', $tenant->subscription_plan);
        $this->assertSame('active', $tenant->subscription_status);
        $this->assertNull($tenant->trial_ends_at);
        $this->assertTrue($tenant->subscription_ends_at->isFuture());
        $this->assertEqualsWithDelta(30, now()->diffInDays($tenant->subscription_ends_at), 1);
    }

    public function test_halaman_checkout_dapat_diakses_dan_membuat_payment(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)
            ->get('/billing/checkout?plan=basic')
            ->assertOk()
            ->assertSee('Basic')
            ->assertSee('Rp 25.000');

        $this->assertSame(1, Payment::where('tenant_id', $tenant->id)->count());
    }

    public function test_owner_tandai_lunas_demo_mengaktifkan_paket(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'trial', 'trial_ends_at' => now()->subDay(), 'subscription_status' => 'expired']);

        Livewire::actingAs($owner)
            ->test('billing.checkout', ['plan' => 'pro'])
            ->call('markPaidDemo')
            ->assertRedirect(route('dashboard'));

        $tenant->refresh();
        $this->assertSame('pro', $tenant->subscription_plan);
        $this->assertSame('active', $tenant->subscription_status);
    }

    public function test_halaman_expired_menampilkan_paket_berbayar(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_status' => 'expired']);

        $this->actingAs($owner)
            ->get('/paket-habis')
            ->assertOk()
            ->assertSee('Basic')
            ->assertSee('Pro')
            ->assertSee('Premium')
            ->assertDontSee('Coba Gratis');
    }

    public function test_riwayat_pembayaran_menampilkan_payment(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'basic');
        $service->markPaid($payment);

        $this->actingAs($owner)
            ->get('/lainnya/riwayat-bayar')
            ->assertOk()
            ->assertSee($payment->order_id)
            ->assertSee('Lunas');
    }

    public function test_payment_terikat_pada_tenant_scope(): void
    {
        [$ownerA, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        app(PaymentService::class)->createCheckout($tenantA, 'basic');

        [$ownerB, $tenantB] = $this->makeUserWithTenant('owner', 'Toko B');
        // context sekarang tenantB — tidak boleh lihat payment Toko A
        $this->assertSame(0, Payment::count());

        \App\Support\TenantContext::set($tenantA, 'owner');
        $this->assertSame(1, Payment::count());
    }
}

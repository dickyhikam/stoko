<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_selama_promo_harga_perkenalan(): void
    {
        $this->travelTo('2026-12-31 23:00:00');
        [, $tenant] = $this->makeUserWithTenant('owner');

        $p = PlanLimits::pricing('lengkap', $tenant);
        $this->assertSame(35000, $p['price']);
        $this->assertSame(50000, $p['normal']);
        $this->assertTrue($p['discounted']);
        $this->assertSame(35000, app(PaymentService::class)->createCheckout($tenant, 'lengkap')->amount);
    }

    public function test_setelah_promo_toko_baru_bayar_harga_normal(): void
    {
        $this->travelTo('2027-01-01 00:00:01');
        [, $tenant] = $this->makeUserWithTenant('owner');

        $this->assertSame(50000, PlanLimits::price('lengkap', $tenant));
        $this->assertFalse(PlanLimits::pricing('lengkap', $tenant)['discounted']);
        $this->assertSame(50000, app(PaymentService::class)->createCheckout($tenant, 'lengkap')->amount);
    }

    public function test_toko_yang_bayar_saat_promo_tetap_harga_perkenalan(): void
    {
        $this->travelTo('2026-12-15');
        [, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $service->markPaid($service->createCheckout($tenant, 'lengkap'));

        $this->travelTo('2027-03-01');
        $p = PlanLimits::pricing('lengkap', $tenant);
        $this->assertSame(35000, $p['price']);
        $this->assertTrue($p['locked']);
        $this->assertSame(35000, $service->createCheckout($tenant, 'lengkap')->amount);
    }

    public function test_tanggal_promo_bisa_diatur_lewat_config(): void
    {
        config(['plans.plans.lengkap.promo.until' => '2026-01-31']);
        $this->travelTo('2026-10-28');
        $this->assertSame(50000, PlanLimits::price('lengkap'));
    }

    public function test_paket_trial_gratis_dan_lengkap(): void
    {
        $this->assertSame(['trial', 'gratis', 'lengkap'], array_keys(PlanLimits::plans()));
        $this->assertSame(['lengkap'], array_keys(PlanLimits::paidPlans()));
        $this->assertSame([], array_filter(PlanLimits::plan('lengkap')['limits'], fn ($v) => $v !== null));
        $this->assertNotContains(false, PlanLimits::plan('lengkap')['features']);
    }
}

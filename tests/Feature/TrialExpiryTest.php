<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrialExpiryTest extends TestCase
{
    use RefreshDatabase;

    public function test_toko_dengan_trial_masih_aktif_bisa_akses_aplikasi(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->addDays(7),
        ]);

        $this->actingAs($user)->get('/beranda')->assertOk();
    }

    public function test_toko_dengan_trial_habis_diarahkan_ke_billing_expired(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->subDay(),
        ]);

        $this->actingAs($user)->get('/beranda')->assertRedirect(route('billing.expired'));
        $tenant->refresh();
        $this->assertSame('expired', $tenant->subscription_status);
    }

    public function test_toko_dengan_paket_berbayar_aktif_bisa_akses(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'     => 'basic',
            'subscription_status'   => 'active',
            'subscription_ends_at'  => now()->addDays(20),
        ]);

        $this->actingAs($user)->get('/beranda')->assertOk();
    }

    public function test_toko_dengan_paket_berbayar_habis_diarahkan_ke_billing_expired(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'    => 'basic',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->subDay(),
        ]);

        $this->actingAs($user)->get('/beranda')->assertRedirect(route('billing.expired'));
    }

    public function test_halaman_billing_tetap_dapat_diakses_saat_expired(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'expired',
            'trial_ends_at'       => now()->subDays(2),
        ]);

        $this->actingAs($user)->get('/paket-habis')->assertOk();
        $this->actingAs($user)->get('/billing/checkout?plan=basic')->assertOk();
    }

    public function test_trial_days_left_dihitung_benar(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan' => 'trial',
            'trial_ends_at'     => now()->addDays(5)->endOfDay(),
        ]);

        $this->assertSame(5, $tenant->fresh()->trialDaysLeft());
    }

    public function test_dashboard_menampilkan_badge_trial_ketika_aktif(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan' => 'trial',
            'trial_ends_at'     => now()->addDays(10),
        ]);

        $this->actingAs($user)->get('/beranda')
            ->assertSee('Trial:', false);
    }

    public function test_dashboard_menampilkan_peringatan_trial_hampir_habis(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan' => 'trial',
            'trial_ends_at'     => now()->addDays(2),
        ]);

        $this->actingAs($user)->get('/beranda')
            ->assertSee('Naikkan paket');
    }
}

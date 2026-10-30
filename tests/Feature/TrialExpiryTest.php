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

    public function test_toko_dengan_trial_habis_turun_ke_paket_gratis(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->subDay(),
        ]);

        $this->actingAs($user)->get('/beranda')->assertOk()->assertSee('Paket Gratis');
        $this->assertSame('gratis', $tenant->fresh()->subscription_plan);
    }

    public function test_usaha_kedua_dengan_trial_habis_tetap_terkunci(): void
    {
        [$user, $first] = $this->makeUserWithTenant('owner');
        $second = \App\Models\Tenant::create([
            'name' => 'Usaha Kedua', 'slug' => 'usaha-kedua', 'owner_user_id' => $user->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->subDay(),
        ]);
        \App\Models\TenantUser::create(['tenant_id' => $second->id, 'user_id' => $user->id, 'role' => 'owner']);
        $user->forceFill(['current_tenant_id' => $second->id])->save();
        \App\Support\TenantContext::clear();

        $this->actingAs($user)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->assertSame('expired', $second->fresh()->subscription_status);
    }

    public function test_toko_dengan_paket_berbayar_aktif_bisa_akses(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'     => 'lengkap',
            'subscription_status'   => 'active',
            'subscription_ends_at'  => now()->addDays(20),
        ]);

        $this->actingAs($user)->get('/beranda')->assertOk();
    }

    public function test_toko_dengan_paket_berbayar_habis_turun_ke_paket_gratis(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'    => 'lengkap',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->subDay(),
        ]);

        $this->actingAs($user)->get('/beranda')->assertOk();
        $this->assertTrue($tenant->fresh()->isFree());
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
        $this->actingAs($user)->get('/billing/checkout?plan=lengkap')->assertOk();
    }

    public function test_halaman_paket_habis_redirect_ke_beranda_saat_paket_aktif(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'    => 'lengkap',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->addDays(10),
        ]);

        $this->actingAs($user)->get('/paket-habis')->assertRedirect(route('dashboard'));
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
            ->assertSee('Trial 10 hari')
            ->assertSee('Trial berakhir 10 hari lagi');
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

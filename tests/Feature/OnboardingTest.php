<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_onboarding_butuh_login(): void
    {
        $this->get('/onboarding')->assertRedirect(route('login'));
    }

    public function test_onboarding_alur_lengkap_membuat_toko_dan_set_owner(): void
    {
        $user = User::create(['name' => 'Pak A', 'email' => 'pa@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->set('name', 'Toko Berkah')
            ->set('phone', '0812-1')
            ->set('address', 'Jl. Mawar')
            ->call('next')
            ->assertSet('step', 2)
            ->set('plan', 'basic')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $tenant = Tenant::where('name', 'Toko Berkah')->first();
        $this->assertNotNull($tenant);
        $this->assertSame('basic', $tenant->subscription_plan);
        $this->assertSame($user->id, $tenant->owner_user_id);

        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => 'owner',
        ]);

        $user->refresh();
        $this->assertSame($tenant->id, $user->current_tenant_id);
    }

    public function test_onboarding_validasi_nama_toko(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->set('name', '')
            ->call('next')
            ->assertHasErrors('name');
    }

    public function test_paket_trial_default(): void
    {
        $user = User::create(['name' => 'Y', 'email' => 'y@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->set('name', 'Trial Toko')
            ->call('next')
            ->call('submit');

        $this->assertDatabaseHas('tenants', [
            'name' => 'Trial Toko',
            'subscription_plan' => 'trial',
            'subscription_status' => 'trial',
        ]);
    }
}

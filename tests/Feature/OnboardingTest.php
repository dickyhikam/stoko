<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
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
            ->call('chooseType', 'retail')
            ->set('name', 'Toko Berkah')
            ->set('phone', '0812-1')
            ->set('address', 'Jl. Mawar')
            ->call('next')
            ->assertSet('step', 3)
            ->set('plan', 'lengkap')
            ->call('submit')
            ->assertRedirect(route('billing.checkout', ['plan' => 'lengkap']));

        // Paket berbayar belum aktif sebelum dibayar — toko mulai dari trial
        $tenant = Tenant::where('name', 'Toko Berkah')->first();
        $this->assertNotNull($tenant);
        $this->assertSame('trial', $tenant->subscription_plan);
        $this->assertSame('trial', $tenant->subscription_status);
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
            ->call('chooseType', 'retail')
            ->set('name', '')
            ->call('next')
            ->assertHasErrors('name');
    }

    public function test_user_yang_sudah_punya_toko_tidak_bisa_onboarding_lagi(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->assertRedirect(route('dashboard'));

    }

    public function test_submit_ditolak_kalau_toko_sudah_dibuat_di_tab_lain(): void
    {
        $user = User::create(['name' => 'Z', 'email' => 'z@x.test', 'password' => 'password']);

        $component = Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->call('chooseType', 'retail')
            ->set('name', 'Toko Kedua')
            ->call('next');

        // Toko pertama keburu dibuat (tab lain / double submit)
        $first = Tenant::create(['name' => 'Toko Pertama', 'slug' => 'toko-pertama', 'owner_user_id' => $user->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);
        TenantUser::create(['tenant_id' => $first->id, 'user_id' => $user->id, 'role' => 'owner']);

        $component->call('submit')->assertRedirect(route('dashboard'));
        $this->assertDatabaseMissing('tenants', ['name' => 'Toko Kedua']);
    }

    public function test_jenis_usaha_wajib_dipilih(): void
    {
        $user = User::create(['name' => 'W', 'email' => 'w@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->call('next')
            ->assertHasErrors('businessType')
            ->call('chooseType', 'bengkel')
            ->assertHasErrors('businessType')
            ->assertSet('step', 1);
    }

    public function test_onboarding_fnb_menyimpan_jenis_usaha_tanpa_contoh_menu(): void
    {
        $user = User::create(['name' => 'Bu Sri', 'email' => 'sri@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->call('chooseType', 'fnb')
            ->assertSet('step', 2)
            ->set('name', 'Warung Bu Sri')
            ->call('next')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $tenant = Tenant::where('name', 'Warung Bu Sri')->first();
        $this->assertSame('fnb', $tenant->business_type);

        // Warung baru mulai kosong, pemilik isi menu sendiri
        TenantContext::set($tenant);
        $this->assertSame(0, Product::count());
        $this->assertSame(0, Category::count());
    }

    public function test_onboarding_retail_tanpa_contoh_barang(): void
    {
        $user = User::create(['name' => 'Pak B', 'email' => 'b@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->call('chooseType', 'retail')
            ->set('name', 'Toko Pak B')
            ->call('next')
            ->call('submit');

        $tenant = Tenant::where('name', 'Toko Pak B')->first();
        $this->assertSame('retail', $tenant->business_type);
        TenantContext::set($tenant);
        $this->assertSame(0, Product::count());
    }

    public function test_pilihan_jenis_usaha_dari_landing_dibawa_ke_onboarding(): void
    {
        $this->get('/daftar?usaha=fnb')->assertOk();
        $this->assertSame('fnb', session('preferred_business_type'));

        $user = User::create(['name' => 'Bu Ani', 'email' => 'ani@x.test', 'password' => 'password']);
        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->assertSet('businessType', 'fnb')
            ->assertSet('step', 2);

        $this->get('/daftar?usaha=bengkel');
        $this->assertNull(session('preferred_business_type'));
    }

    public function test_paket_trial_default(): void
    {
        $user = User::create(['name' => 'Y', 'email' => 'y@x.test', 'password' => 'password']);

        Livewire::actingAs($user)
            ->test('onboarding.create-store')
            ->call('chooseType', 'retail')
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

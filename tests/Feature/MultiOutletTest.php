<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MultiOutletTest extends TestCase
{
    use RefreshDatabase;

    private function makePremiumOwner(): array
    {
        $r = $this->makeUserWithTenant('owner', 'Outlet Utama');
        $r[1]->update(['subscription_plan' => 'premium', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        return $r;
    }

    public function test_premium_owner_dapat_akses_halaman_tambah_outlet(): void
    {
        [$user] = $this->makePremiumOwner();

        $this->actingAs($user)
            ->get('/lainnya/outlet-baru')
            ->assertOk()
            ->assertSee('Tambah Outlet');
    }

    public function test_paket_bukan_premium_tidak_bisa_akses_tambah_outlet(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'pro', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $this->actingAs($user)
            ->get('/lainnya/outlet-baru')
            ->assertForbidden();
    }

    public function test_kasir_tidak_bisa_akses_tambah_outlet(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['subscription_plan' => 'premium', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        // role:owner middleware → 403
        $this->actingAs($user)
            ->get('/lainnya/outlet-baru')
            ->assertForbidden();
    }

    public function test_buat_outlet_baru_membuat_tenant_dan_pivot_owner(): void
    {
        [$user, $existing] = $this->makePremiumOwner();

        Livewire::actingAs($user)
            ->test('outlets.create')
            ->set('name', 'Cabang Kedua')
            ->set('address', 'Jl. Anggrek')
            ->call('save')
            ->assertRedirect(route('dashboard'));

        $newTenant = Tenant::where('name', 'Cabang Kedua')->first();
        $this->assertNotNull($newTenant);
        $this->assertSame($user->id, $newTenant->owner_user_id);
        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $newTenant->id,
            'user_id'   => $user->id,
            'role'      => 'owner',
        ]);

        // Outlet baru ikut paket utama
        $this->assertSame('premium', $newTenant->subscription_plan);

        // Current tenant berpindah ke outlet baru
        $this->assertSame($newTenant->id, $user->fresh()->current_tenant_id);
    }

    public function test_switcher_hanya_tampil_jika_user_punya_lebih_dari_satu_toko(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        // 1 toko → switcher tidak menampilkan dropdown (no "Ketuk untuk ganti")
        Livewire::actingAs($user)
            ->test('layout.tenant-switcher')
            ->assertDontSee('Ketuk untuk ganti');

        // Tambah tenant kedua
        $second = Tenant::create([
            'name' => 'Toko Lain',
            'slug' => 'toko-lain-x',
            'owner_user_id' => $user->id,
        ]);
        TenantUser::create(['tenant_id' => $second->id, 'user_id' => $user->id, 'role' => 'owner']);

        Livewire::actingAs($user)
            ->test('layout.tenant-switcher')
            ->assertSee('Ketuk untuk ganti')
            ->assertSee('Toko Lain');
    }

    public function test_switch_tenant_mengubah_current_tenant_id(): void
    {
        [$user, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        $tenantB = Tenant::create([
            'name' => 'Toko B',
            'slug' => 'toko-b-x',
            'owner_user_id' => $user->id,
        ]);
        TenantUser::create(['tenant_id' => $tenantB->id, 'user_id' => $user->id, 'role' => 'owner']);

        Livewire::actingAs($user)
            ->test('layout.tenant-switcher')
            ->call('switchTo', $tenantB->id)
            ->assertRedirect(route('dashboard'));

        $this->assertSame($tenantB->id, $user->fresh()->current_tenant_id);
    }

    public function test_user_tidak_bisa_switch_ke_toko_yang_bukan_miliknya(): void
    {
        [$userA, $tenantA] = $this->makeUserWithTenant('owner');
        [$userB, $tenantB] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($userA)
            ->test('layout.tenant-switcher')
            ->call('switchTo', $tenantB->id)
            ->assertDispatched('toast');

        // current_tenant_id tetap tenantA
        $this->assertSame($tenantA->id, $userA->fresh()->current_tenant_id);
    }

    public function test_data_outlet_terpisah_setelah_buat_outlet_baru(): void
    {
        [$user, $outletA] = $this->makePremiumOwner();

        // Buat 1 barang di outlet A
        \App\Models\Product::create(['name' => 'A-Indomie', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);

        // Buat outlet B
        Livewire::actingAs($user)
            ->test('outlets.create')
            ->set('name', 'Outlet B')
            ->call('save');

        $outletB = Tenant::where('name', 'Outlet B')->first();

        // Set context ke B → tidak melihat barang A
        \App\Support\TenantContext::set($outletB, 'owner');
        $this->assertSame(0, \App\Models\Product::count());

        // Kembali ke A → masih ada
        \App\Support\TenantContext::set($outletA, 'owner');
        $this->assertSame(1, \App\Models\Product::count());
    }

    public function test_menu_more_menampilkan_tambah_outlet_hanya_pada_paket_premium(): void
    {
        // Pro: tidak ada
        [$proOwner, $proTenant] = $this->makeUserWithTenant('owner');
        $proTenant->update(['subscription_plan' => 'pro', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $this->actingAs($proOwner)
            ->get('/lainnya')
            ->assertOk()
            ->assertDontSee('Tambah Outlet');

        // Premium: tampil
        [$premOwner, $premTenant] = $this->makePremiumOwner();
        $this->actingAs($premOwner)
            ->get('/lainnya')
            ->assertOk()
            ->assertSee('Tambah Outlet');
    }
}

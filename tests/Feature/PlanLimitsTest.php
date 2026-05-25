<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlanLimitsTest extends TestCase
{
    use RefreshDatabase;

    public function test_basic_dibatasi_2_kasir(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'basic', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        // tambah 2 kasir → harus berhasil
        foreach (range(1, 2) as $i) {
            Livewire::actingAs($owner)
                ->test('more.users')
                ->set('name', "Kasir $i")
                ->set('email', "kasir$i@x.test")
                ->set('password', 'rahasia123')
                ->set('role', 'kasir')
                ->call('add')
                ->assertHasNoErrors();
        }

        $this->assertSame(2, TenantUser::where(['tenant_id' => $tenant->id, 'role' => 'kasir'])->count());

        // kasir ke-3 harus ditolak
        Livewire::actingAs($owner)
            ->test('more.users')
            ->set('name', 'Kasir Ke3')
            ->set('email', 'kasir3@x.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add')
            ->assertDispatched('toast');

        $this->assertSame(2, TenantUser::where(['tenant_id' => $tenant->id, 'role' => 'kasir'])->count());
    }

    public function test_pro_dibatasi_5_kasir(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'pro', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        // langsung buat 5 kasir manual
        for ($i = 1; $i <= 5; $i++) {
            $u = User::create(['name' => "K$i", 'email' => "k$i@x.test", 'password' => 'password']);
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => 'kasir']);
        }

        // kasir ke-6 harus ditolak
        Livewire::actingAs($owner)
            ->test('more.users')
            ->set('name', 'K6')
            ->set('email', 'k6@x.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add')
            ->assertDispatched('toast');

        $this->assertSame(5, TenantUser::where(['tenant_id' => $tenant->id, 'role' => 'kasir'])->count());
    }

    public function test_premium_unlimited_kasir(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'premium', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        for ($i = 1; $i <= 10; $i++) {
            $u = User::create(['name' => "K$i", 'email' => "k$i@x.test", 'password' => 'password']);
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => 'kasir']);
        }

        // ke-11 lewat livewire → harus berhasil (premium unlimited)
        Livewire::actingAs($owner)
            ->test('more.users')
            ->set('name', 'K11')
            ->set('email', 'k11@x.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add')
            ->assertHasNoErrors();

        $this->assertSame(11, TenantUser::where(['tenant_id' => $tenant->id, 'role' => 'kasir'])->count());
    }

    public function test_trial_dibatasi_100_barang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(10)]);

        // bypass component, langsung create 100 barang
        for ($i = 1; $i <= 100; $i++) {
            Product::create(['name' => "P$i", 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        }

        // ke-101 via livewire → harus ditolak
        Livewire::actingAs($owner)
            ->test('products.index')
            ->call('openCreate')
            ->set('name', 'P101')
            ->set('unit', 'pcs')
            ->set('purchase_price', 1)
            ->set('selling_price', 2)
            ->set('stock', 1)
            ->set('min_stock', 0)
            ->call('save')
            ->assertDispatched('toast');

        $this->assertSame(100, Product::count());
    }
}

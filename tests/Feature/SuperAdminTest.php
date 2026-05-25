<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): User
    {
        return User::create([
            'name'           => 'Admin Stoko',
            'email'          => 'admin@stoko.test',
            'password'       => 'password',
            'is_super_admin' => true,
        ]);
    }

    public function test_super_admin_bisa_akses_admin_dashboard(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Dashboard');
    }

    public function test_owner_biasa_tidak_bisa_akses_admin(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/admin')->assertForbidden();
        $this->actingAs($owner)->get('/admin/tenants')->assertForbidden();
    }

    public function test_guest_tidak_bisa_akses_admin(): void
    {
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_admin_login_diarahkan_ke_admin_dashboard(): void
    {
        $admin = $this->makeAdmin();
        $admin->update(['password' => 'pwd-admin']);

        Livewire::test('auth.login')
            ->set('email', 'admin@stoko.test')
            ->set('password', 'pwd-admin')
            ->call('submit')
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_dashboard_menampilkan_total_toko_dan_distribusi_paket(): void
    {
        $admin = $this->makeAdmin();
        [$o1, $t1] = $this->makeUserWithTenant('owner', 'A');
        [$o2, $t2] = $this->makeUserWithTenant('owner', 'B');
        $t2->update(['subscription_plan' => 'pro', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Total Toko')
            ->assertSee('Distribusi Paket')
            ->assertSee('MRR Estimasi');
    }

    public function test_dashboard_mrr_dihitung_dari_toko_aktif_berbayar(): void
    {
        $admin = $this->makeAdmin();
        [$o1, $t1] = $this->makeUserWithTenant('owner');
        $t1->update(['subscription_plan' => 'basic', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        [$o2, $t2] = $this->makeUserWithTenant('owner');
        $t2->update(['subscription_plan' => 'pro', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        // expired tidak masuk MRR
        [$o3, $t3] = $this->makeUserWithTenant('owner');
        $t3->update(['subscription_plan' => 'pro', 'subscription_status' => 'expired']);
        // trial tidak masuk MRR
        [$o4, $t4] = $this->makeUserWithTenant('owner');

        $c = Livewire::actingAs($admin)->test('admin.dashboard');

        $this->assertSame(25000 + 49000, $c->viewData('mrr'));
        $this->assertSame(3, $c->viewData('active'));    // basic + pro + trial
        $this->assertSame(1, $c->viewData('expired'));
    }

    public function test_admin_dapat_lihat_daftar_semua_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $a] = $this->makeUserWithTenant('owner', 'Toko Aaa');
        [, $b] = $this->makeUserWithTenant('owner', 'Toko Bbb');

        $this->actingAs($admin)->get('/admin/tenants')
            ->assertOk()
            ->assertSee('Toko Aaa')
            ->assertSee('Toko Bbb');
    }

    public function test_admin_dapat_filter_tenant_expired(): void
    {
        $admin = $this->makeAdmin();
        [, $a] = $this->makeUserWithTenant('owner', 'Toko Aktif');
        $a->update(['subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(10)]);
        [, $b] = $this->makeUserWithTenant('owner', 'Toko Expired');
        $b->update(['subscription_status' => 'expired']);

        Livewire::actingAs($admin)
            ->test('admin.tenants')
            ->set('filter', 'expired')
            ->assertSee('Toko Expired')
            ->assertDontSee('Toko Aktif');
    }

    public function test_admin_dapat_search_tenant_by_email_owner(): void
    {
        $admin = $this->makeAdmin();
        [$o, $t] = $this->makeUserWithTenant('owner', 'Toko Findme');
        $o->update(['email' => 'pakbudi@toko.test']);

        Livewire::actingAs($admin)
            ->test('admin.tenants')
            ->set('search', 'pakbudi')
            ->assertSee('Toko Findme');
    }

    public function test_admin_dapat_buka_detail_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner', 'Toko Detail');

        $this->actingAs($admin)->get("/admin/tenants/{$t->id}")
            ->assertOk()
            ->assertSee('Toko Detail')
            ->assertSee('Info Toko')
            ->assertSee('Aksi Admin');
    }

    public function test_admin_dapat_suspend_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');
        $t->update(['subscription_status' => 'active']);

        Livewire::actingAs($admin)
            ->test('admin.tenant-detail', ['id' => $t->id])
            ->call('suspend')
            ->assertDispatched('toast');

        $this->assertSame('expired', $t->fresh()->subscription_status);
    }

    public function test_admin_dapat_aktifkan_ulang_tenant_yang_expired(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');
        $t->update(['subscription_status' => 'expired']);

        Livewire::actingAs($admin)
            ->test('admin.tenant-detail', ['id' => $t->id])
            ->call('activate');

        $t->refresh();
        $this->assertSame('active', $t->subscription_status);
        $this->assertTrue($t->subscription_ends_at->isFuture());
    }

    public function test_admin_dapat_perpanjang_trial(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');
        $t->update(['subscription_status' => 'expired', 'trial_ends_at' => now()->subDays(2)]);

        Livewire::actingAs($admin)
            ->test('admin.tenant-detail', ['id' => $t->id])
            ->call('extendTrial', 14);

        $t->refresh();
        $this->assertSame('trial', $t->subscription_plan);
        $this->assertSame('trial', $t->subscription_status);
        $this->assertEqualsWithDelta(14, now()->diffInDays($t->trial_ends_at), 1);
    }

    public function test_detail_tenant_menampilkan_metrik_usage(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');

        // Buat data dalam scope tenant
        \App\Support\TenantContext::set($t, 'owner');
        \App\Models\Product::create(['name' => 'A', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);

        app(PaymentService::class)->createCheckout($t, 'basic');

        $c = Livewire::actingAs($admin)->test('admin.tenant-detail', ['id' => $t->id]);
        $this->assertSame(1, $c->viewData('productsCount'));
        $this->assertSame(1, $c->viewData('payments')->count());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'name'     => 'Super Admin Tosellba',
            'email'    => 'admin@stoko.test',
            'password' => 'password',
        ]);
    }

    public function test_super_admin_bisa_akses_admin_dashboard(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('Dashboard');
    }

    public function test_owner_biasa_tidak_bisa_akses_admin(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        // Bagi selain admin, panel tidak dikenali: depan panel ke form masuk admin, sisanya 404
        $this->actingAs($owner)->get('/admin')->assertRedirect(route('admin.login'));
        $this->actingAs($owner)->get('/admin/tenants')->assertNotFound();
        $this->actingAs($owner)->get('/admin/tenants/1')->assertNotFound();
    }

    public function test_guest_ke_depan_panel_diarahkan_ke_login_admin_selain_itu_404(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/tenants')->assertNotFound();
        $this->get('/admin/log')->assertNotFound();
        $this->post('/admin/keluar')->assertNotFound();
    }

    public function test_session_admin_tidak_berlaku_di_app_toko(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin, 'admin');
        Auth::shouldUse('web'); // request baru selalu mulai dari guard default

        $this->get('/beranda')->assertRedirect(route('login'));
        $this->get('/onboarding')->assertRedirect(route('login'));
    }

    public function test_akun_admin_tidak_bisa_masuk_lewat_login_toko(): void
    {
        $this->makeAdmin();

        Livewire::test('auth.login')
            ->set('email', 'admin@stoko.test')
            ->set('password', 'password')
            ->call('submit')
            ->assertHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_akun_toko_tidak_bisa_masuk_lewat_login_admin(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        Livewire::test('admin.login')
            ->set('email', $owner->email)
            ->set('password', 'password')
            ->call('submit')
            ->assertHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_admin_login_diarahkan_ke_admin_dashboard(): void
    {
        $this->makeAdmin();

        Livewire::test('admin.login')
            ->set('email', 'admin@stoko.test')
            ->set('password', 'password')
            ->call('submit')
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated('admin');
    }

    public function test_login_admin_dibatasi_setelah_5_kali_salah(): void
    {
        $this->makeAdmin();

        $c = Livewire::test('admin.login')->set('email', 'admin@stoko.test')->set('password', 'salah');
        foreach (range(1, 5) as $_) {
            $c->call('submit');
        }
        $c->set('password', 'password')->call('submit')->assertHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_admin_yang_sudah_login_buka_form_masuk_diarahkan_ke_panel(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->get('/admin/masuk')->assertRedirect(route('admin.dashboard'));
    }

    public function test_admin_keluar(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->post('/admin/keluar')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_ip_allowlist_menyembunyikan_panel_dari_ip_lain(): void
    {
        $admin = $this->makeAdmin();
        config(['app.admin_allowed_ips' => ['10.0.0.0/24']]);

        $this->actingAs($admin, 'admin')->get('/admin')->assertNotFound();
        $this->get('/admin/masuk')->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.7'])
            ->actingAs($admin, 'admin')->get('/admin')->assertOk();
    }

    public function test_dashboard_menampilkan_total_toko_dan_distribusi_paket(): void
    {
        $admin = $this->makeAdmin();
        [$o1, $t1] = $this->makeUserWithTenant('owner', 'A');
        [$o2, $t2] = $this->makeUserWithTenant('owner', 'B');
        $t2->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        $this->actingAs($admin, 'admin')->get('/admin')
            ->assertOk()
            ->assertSee('Total Toko')
            ->assertSee('Distribusi Paket')
            ->assertSee('MRR Estimasi');
    }

    public function test_dashboard_mrr_dihitung_dari_toko_aktif_berbayar(): void
    {
        $this->withActivePromo();
        $admin = $this->makeAdmin();
        [$o1, $t1] = $this->makeUserWithTenant('owner');
        $t1->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        [$o2, $t2] = $this->makeUserWithTenant('owner');
        $t2->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        foreach ([$t1, $t2] as $t) {
            \App\Models\Payment::create(['tenant_id' => $t->id, 'order_id' => 'T-'.$t->id, 'plan' => 'lengkap', 'amount' => 35000, 'days' => 30,
                'status' => 'paid', 'gateway' => 'demo', 'paid_at' => now()]);
        }
        // expired tidak masuk MRR
        [$o3, $t3] = $this->makeUserWithTenant('owner');
        $t3->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'expired']);
        // trial tidak masuk MRR
        [$o4, $t4] = $this->makeUserWithTenant('owner');

        $c = Livewire::actingAs($admin, 'admin')->test('admin.dashboard');

        $this->assertSame(35000 + 35000, $c->viewData('mrr')); // 2 toko aktif × harga perkenalan
        $this->assertSame(3, $c->viewData('active'));    // 2 berbayar + trial
        $this->assertSame(1, $c->viewData('expired'));
    }

    public function test_admin_dapat_lihat_daftar_semua_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $a] = $this->makeUserWithTenant('owner', 'Toko Aaa');
        [, $b] = $this->makeUserWithTenant('owner', 'Toko Bbb');

        $this->actingAs($admin, 'admin')->get('/admin/tenants')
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

        Livewire::actingAs($admin, 'admin')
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

        Livewire::actingAs($admin, 'admin')
            ->test('admin.tenants')
            ->set('search', 'pakbudi')
            ->assertSee('Toko Findme');
    }

    public function test_admin_dapat_buka_detail_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner', 'Toko Detail');

        $this->actingAs($admin, 'admin')->get("/admin/tenants/{$t->id}")
            ->assertOk()
            ->assertSee('Toko Detail')
            ->assertSee('Info toko')
            ->assertSee('Langganan')
            ->assertSee('Yang bisa diakses')
            ->assertSee('Pengguna toko');
    }

    public function test_detail_tenant_menampilkan_karyawan_dan_outlet_lain(): void
    {
        $admin = $this->makeAdmin();
        [$owner, $t] = $this->makeUserWithTenant('owner', 'Toko Utama');
        $kasir = User::create(['name' => 'Kasir Rina', 'email' => 'rina@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $t->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        Tenant::create(['name' => 'Cabang Dua', 'slug' => 'cabang-dua', 'owner_user_id' => $owner->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);

        $this->actingAs($admin, 'admin')->get("/admin/tenants/{$t->id}")
            ->assertOk()
            ->assertSee('Kasir Rina')
            ->assertSee('Cabang Dua')
            ->assertSee('Outlet lain milik pemilik ini');
    }

    public function test_aksi_admin_pada_toko_tercatat_di_log(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner', 'Toko Dicatat');

        Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $t->id])->call('suspend');

        $this->assertTrue(AdminActivityLog::where('action', 'tenant.suspend')
            ->where('subject', 'Toko Dicatat')->where('admin_id', $admin->id)->exists());
    }

    public function test_halaman_pendaftar_menampilkan_pemilik_dan_yang_belum_buat_toko(): void
    {
        $admin = $this->makeAdmin();
        [$owner] = $this->makeUserWithTenant('owner', 'Toko Pak Budi');
        $owner->update(['name' => 'Pak Budi']);
        User::create(['name' => 'Calon Owner', 'email' => 'calon@x.test', 'password' => 'password']);
        [$staffOwner, $t] = $this->makeUserWithTenant('owner', 'Toko Lain');
        $kasir = User::create(['name' => 'Kasir Bukan Pendaftar', 'email' => 'k@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $t->id, 'user_id' => $kasir->id, 'role' => 'kasir']);

        $this->actingAs($admin, 'admin')->get('/admin/pendaftar')
            ->assertOk()
            ->assertSee('Pak Budi')
            ->assertSee('Toko Pak Budi')
            ->assertSee('Calon Owner')
            ->assertSee('Belum buat toko')
            ->assertDontSee('Kasir Bukan Pendaftar');

        Livewire::actingAs($admin, 'admin')->test('admin.owners')
            ->set('filter', 'no_store')
            ->assertSee('Calon Owner')
            ->assertDontSee('Pak Budi');
    }

    public function test_detail_pendaftar_menampilkan_toko_dan_karyawan(): void
    {
        $admin = $this->makeAdmin();
        [$owner, $t] = $this->makeUserWithTenant('owner', 'Warung Sari');
        $staff = User::create(['name' => 'Admin Dewi', 'email' => 'dewi@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $t->id, 'user_id' => $staff->id, 'role' => 'admin']);

        $this->actingAs($admin, 'admin')->get("/admin/pendaftar/{$owner->id}")
            ->assertOk()
            ->assertSee('Warung Sari')
            ->assertSee('Admin Dewi')
            ->assertSee('Admin Toko');
    }

    public function test_halaman_paket_menampilkan_batas_dan_fitur(): void
    {
        $this->actingAs($this->makeAdmin(), 'admin')->get('/admin/paket')
            ->assertOk()
            ->assertSee('Coba Gratis')
            ->assertSee('Lengkap')
            ->assertSee('Multi outlet')
            ->assertSee('Maks. 150')
            ->assertSee('Tanpa batas');
    }

    public function test_admin_dapat_suspend_tenant(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');
        $t->update(['subscription_status' => 'active']);

        Livewire::actingAs($admin, 'admin')
            ->test('admin.tenant-detail', ['id' => $t->id])
            ->call('suspend')
            ->assertDispatched('toast');

        // Status sendiri: tidak boleh ikut turun ke Paket Gratis saat masa aktifnya habis
        $this->assertSame('suspended', $t->fresh()->subscription_status);
        $this->assertFalse($t->fresh()->isActive());
    }

    public function test_admin_dapat_aktifkan_ulang_tenant_yang_expired(): void
    {
        $admin = $this->makeAdmin();
        [, $t] = $this->makeUserWithTenant('owner');
        $t->update(['subscription_status' => 'expired']);

        Livewire::actingAs($admin, 'admin')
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

        Livewire::actingAs($admin, 'admin')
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

        app(PaymentService::class)->createCheckout($t, 'lengkap');

        $c = Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $t->id]);
        $this->assertSame(1, $c->viewData('productsCount'));
        $this->assertSame(1, $c->viewData('payments')->count());
    }

    public function test_ip_allowlist_juga_berlaku_untuk_aksi_livewire(): void
    {
        $persistent = app(\Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware::class)->getPersistentMiddleware();
        $this->assertContains(\App\Http\Middleware\RestrictAdminIp::class, $persistent);
        $this->assertContains(\App\Http\Middleware\EnsureSuperAdmin::class, $persistent);
    }
}

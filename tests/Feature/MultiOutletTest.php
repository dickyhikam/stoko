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
        $r[1]->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        return $r;
    }

    public function test_premium_owner_dapat_akses_halaman_tambah_outlet(): void
    {
        [$user] = $this->makePremiumOwner();

        $this->actingAs($user)
            ->get('/lainnya/outlet-baru')
            ->assertOk()
            ->assertSee('Tambah Cabang');
    }

    public function test_paket_bukan_premium_tidak_bisa_akses_tambah_outlet(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $this->actingAs($user)
            ->get('/lainnya/outlet-baru')
            ->assertForbidden();
    }

    public function test_kasir_tidak_bisa_akses_tambah_outlet(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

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
        $this->assertSame('lengkap', $newTenant->subscription_plan);

        // Current tenant berpindah ke outlet baru
        $this->assertSame($newTenant->id, $user->fresh()->current_tenant_id);
    }

    public function test_switcher_hanya_tampil_jika_user_punya_lebih_dari_satu_toko(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        // 1 toko → hanya usaha yang sedang dibuka, tanpa tombol pindah
        Livewire::actingAs($user)
            ->test('layout.tenant-switcher')
            ->assertSee('Aktif')
            ->assertSeeHtml('wire:click="switchTo('.$user->current_tenant_id.')" type="button" disabled');

        // Tambah tenant kedua
        $second = Tenant::create([
            'name' => 'Toko Lain',
            'slug' => 'toko-lain-x',
            'owner_user_id' => $user->id,
        ]);
        TenantUser::create(['tenant_id' => $second->id, 'user_id' => $user->id, 'role' => 'owner']);

        Livewire::actingAs($user)
            ->test('layout.tenant-switcher')
            ->assertSeeHtml('wire:click="switchTo('.$second->id.')"')
            ->assertDontSeeHtml('wire:click="switchTo('.$second->id.')" type="button" disabled')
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
            ->set('copyCatalog', false)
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
        $proTenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $this->actingAs($proOwner)
            ->get('/lainnya')
            ->assertOk()
            ->assertDontSee('Tambah Cabang');

        // Premium: tampil
        [$premOwner, $premTenant] = $this->makePremiumOwner();
        $this->actingAs($premOwner)
            ->get('/lainnya')
            ->assertOk()
            ->assertSee('Tambah Cabang')->assertSee('Tambah Usaha Baru');
    }

    public function test_rail_menampilkan_semua_toko_dan_bisa_pindah(): void
    {
        [$owner, $a] = $this->makeUserWithTenant('owner', 'Toko Pusat');
        $b = \App\Models\Tenant::create(['name' => 'Warung Cabang', 'slug' => 'warung-cabang', 'owner_user_id' => $owner->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(5)]);
        \App\Models\TenantUser::create(['tenant_id' => $b->id, 'user_id' => $owner->id, 'role' => 'owner']);

        $this->actingAs($owner)->get('/beranda')->assertOk()
            ->assertSee('Toko Pusat')->assertSee('Warung Cabang')->assertSee('klik untuk pindah');

        \Livewire\Livewire::actingAs($owner)->test('layout.tenant-switcher', ['variant' => 'rail'])
            ->call('switchTo', $b->id)->assertRedirect(route('dashboard'));
        $this->assertSame($b->id, $owner->fresh()->current_tenant_id);
    }

    public function test_tidak_bisa_pindah_ke_toko_orang_lain(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        [, $other] = $this->makeUserWithTenant('owner', 'Toko Orang');

        \Livewire\Livewire::actingAs($owner)->test('layout.tenant-switcher', ['variant' => 'rail'])
            ->call('switchTo', $other->id)->assertDispatched('toast');
        $this->assertNotSame($other->id, $owner->fresh()->current_tenant_id);
    }

    public function test_cabang_menempel_ke_pusat_dan_ikut_jenis_usaha(): void
    {
        [$user, $pusat] = $this->makePremiumOwner();
        $pusat->update(['business_type' => 'fnb']);
        \App\Support\TenantContext::set($pusat->fresh(), 'owner');

        Livewire::actingAs($user)->test('outlets.create')->set('name', 'Cabang 1')->set('copyCatalog', false)->call('save');
        $c1 = Tenant::where('name', 'Cabang 1')->first();
        $this->assertSame($pusat->id, $c1->parent_id);
        $this->assertSame('fnb', $c1->business_type);

        // Membuat cabang dari dalam cabang tetap menempel ke pusat (satu tingkat)
        \App\Support\TenantContext::set($c1, 'owner');
        Livewire::actingAs($user)->test('outlets.create')->set('name', 'Cabang 2')->set('copyCatalog', false)->call('save');
        $this->assertSame($pusat->id, Tenant::where('name', 'Cabang 2')->value('parent_id'));
    }

    public function test_trial_cabang_ikut_tanggal_akhir_trial_pusat(): void
    {
        [$user, $pusat] = $this->makeUserWithTenant('owner');
        $pusat->update(['trial_ends_at' => now()->addDays(5)]);
        config(['plans.plans.trial.features.multi_outlet' => true]);
        \App\Support\TenantContext::set($pusat->fresh(), 'owner');

        Livewire::actingAs($user)->test('outlets.create')->set('name', 'Cabang Trial')->set('copyCatalog', false)->call('save');

        $c = Tenant::where('name', 'Cabang Trial')->first();
        $this->assertTrue($c->trial_ends_at->isSameDay(now()->addDays(5)));
        $this->travel(6)->days();
        $this->assertFalse($c->fresh()->isActive());
    }

    public function test_salin_barang_dan_kategori_ke_cabang(): void
    {
        [$user, $pusat] = $this->makePremiumOwner();
        $cat = \App\Models\Category::create(['name' => 'Minuman']);
        \App\Models\Product::create(['name' => 'Teh Botol', 'category_id' => $cat->id, 'unit' => 'pcs', 'purchase_price' => 3000, 'selling_price' => 5000, 'stock' => 24, 'min_stock' => 0]);

        Livewire::actingAs($user)->test('outlets.create')->set('name', 'Cabang Salin')->set('copyCatalog', true)->set('withStock', false)->call('save');

        $c = Tenant::where('name', 'Cabang Salin')->first();
        $copy = \App\Models\Product::withoutGlobalScopes()->where('tenant_id', $c->id)->first();
        $copyCat = \App\Models\Category::withoutGlobalScopes()->find($copy->category_id);
        $this->assertSame('Teh Botol', $copy->name);
        $this->assertSame(0, $copy->stock);
        $this->assertSame(5000, (int) $copy->selling_price);
        $this->assertSame($c->id, $copyCat->tenant_id);
        $this->assertSame('Minuman', $copyCat->name);
        $this->assertSame(1, \App\Models\Product::withoutGlobalScopes()->where('tenant_id', $pusat->id)->count());
    }

    public function test_karyawan_cabang_lain_bisa_ditambahkan_tanpa_akun_baru(): void
    {
        [$owner, $pusat] = $this->makePremiumOwner();
        $kasir = User::create(['name' => 'Rina', 'email' => 'rina@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $pusat->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $cabang = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-x', 'owner_user_id' => $owner->id, 'parent_id' => $pusat->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $owner->id, 'role' => 'owner']);
        \App\Support\TenantContext::set($cabang, 'owner');

        Livewire::actingAs($owner)->test('more.users')->assertSee('Karyawan di cabang')->assertSee('Rina')
            ->call('addExisting', $kasir->id, 'kasir');

        $this->assertTrue(TenantUser::where('tenant_id', $cabang->id)->where('user_id', $kasir->id)->where('role', 'kasir')->exists());
        $this->assertSame(1, User::where('email', 'rina@x.test')->count());
    }

    public function test_tidak_bisa_menarik_karyawan_toko_orang_lain(): void
    {
        [$owner, $pusat] = $this->makePremiumOwner();
        [, $lain] = $this->makeUserWithTenant('owner', 'Toko Orang');
        $orang = User::create(['name' => 'Bukan Karyawan', 'email' => 'x@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $lain->id, 'user_id' => $orang->id, 'role' => 'kasir']);
        \App\Support\TenantContext::set($pusat, 'owner');

        Livewire::actingAs($owner)->test('more.users')->assertDontSee('Bukan Karyawan')
            ->call('addExisting', $orang->id, 'kasir')->assertDispatched('toast');

        $this->assertFalse(TenantUser::where('tenant_id', $pusat->id)->where('user_id', $orang->id)->exists());
    }

    public function test_laporan_semua_cabang_hanya_toko_sendiri(): void
    {
        [$owner, $pusat] = $this->makePremiumOwner();
        $cabang = Tenant::create(['name' => 'Cabang Laporan', 'slug' => 'cabang-l', 'owner_user_id' => $owner->id, 'parent_id' => $pusat->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $owner->id, 'role' => 'owner']);
        [, $lain] = $this->makeUserWithTenant('owner', 'Toko Saingan');
        \App\Support\TenantContext::set($pusat, 'owner');

        $this->actingAs($owner)->get('/laporan/cabang')->assertOk()
            ->assertSee('Outlet Utama')->assertSee('Cabang Laporan')->assertDontSee('Toko Saingan');
    }

    public function test_kasir_tidak_bisa_buka_laporan_semua_cabang(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/laporan/cabang')->assertForbidden();
    }

    public function test_tambah_usaha_baru_terpisah_dengan_jenis_sendiri(): void
    {
        [$user, $pusat] = $this->makePremiumOwner();

        Livewire::actingAs($user)->test('outlets.business')
            ->call('save')->assertHasErrors('businessType')
            ->set('businessType', 'fnb')->set('name', 'Warung Seblak')
            ->call('save')->assertHasNoErrors();

        $w = Tenant::where('name', 'Warung Seblak')->first();
        $this->assertNull($w->parent_id);
        $this->assertSame('fnb', $w->business_type);
        $this->assertSame($user->id, $w->owner_user_id);
        $this->assertTrue($w->subscription_ends_at->equalTo($pusat->fresh()->subscription_ends_at));
        $this->assertSame($w->id, $user->fresh()->current_tenant_id);
    }

    public function test_usaha_baru_salin_katalog_hanya_dari_usaha_sendiri_yang_sejenis(): void
    {
        [$other, $lain] = $this->makePremiumOwner();
        \App\Models\Product::create(['tenant_id' => $lain->id, 'name' => 'Barang Orang', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5]);
        [$user, $pusat] = $this->makePremiumOwner();
        \App\Models\Product::create(['tenant_id' => $pusat->id, 'name' => 'Indomie Goreng', 'unit' => 'pcs', 'purchase_price' => 3000, 'selling_price' => 3500, 'stock' => 40]);

        $c = Livewire::actingAs($user)->test('outlets.business')
            ->call('chooseType', 'retail')->set('name', 'Toko Kedua')->call('next')
            ->assertSee('Salin dari Outlet Utama')
            ->set('starter', 'copy:'.$lain->id)->call('save')->assertHasErrors('starter')
            ->set('starter', 'copy:'.$pusat->id)->call('save')->assertHasNoErrors()
            ->assertSet('step', 4)->assertSee('Toko Kedua siap dibuka');

        $baru = Tenant::where('name', 'Toko Kedua')->first();
        $items = \App\Models\Product::withoutGlobalScopes()->where('tenant_id', $baru->id)->get();
        $this->assertSame(['Indomie Goreng'], $items->pluck('name')->all());
        $this->assertSame(0, $items->first()->stock);
    }

    public function test_warung_baru_mulai_kosong_tanpa_contoh_menu(): void
    {
        [$user] = $this->makePremiumOwner();

        Livewire::actingAs($user)->test('outlets.business')
            ->call('chooseType', 'fnb')->assertSet('starter', 'empty')
            ->set('name', 'Warung Kosong')->set('starter', 'sample')->call('save')->assertHasErrors('starter')
            ->set('starter', 'empty')->call('save')->assertHasNoErrors();

        $id = Tenant::where('name', 'Warung Kosong')->value('id');
        $this->assertSame(0, \App\Models\Product::withoutGlobalScopes()->where('tenant_id', $id)->count());
    }

    public function test_tambah_usaha_butuh_owner_dan_paket_multi_outlet(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/lainnya/usaha-baru')->assertForbidden();

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/lainnya/usaha-baru')->assertForbidden();
    }

    public function test_salin_barang_ke_cabang_menghormati_batas_paket(): void
    {
        [$user, $pusat] = $this->makePremiumOwner();
        foreach (range(1, 4) as $n) {
            \App\Models\Product::create(['name' => "Barang $n", 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        }
        config(['plans.plans.lengkap.limits.products' => 2]);

        Livewire::actingAs($user)->test('outlets.create')->set('name', 'Cabang Terbatas')->set('copyCatalog', true)->call('save');

        $c = Tenant::where('name', 'Cabang Terbatas')->first();
        $this->assertSame(2, \App\Models\Product::withoutGlobalScopes()->where('tenant_id', $c->id)->count());
    }
}

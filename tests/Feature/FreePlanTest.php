<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Admin;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\PlanLimits;
use App\Support\ReceiptText;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FreePlanTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: User, 1: Tenant} */
    private function freeOwner(): array
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);

        return [$owner, $tenant->fresh()];
    }

    private function addStaff(Tenant $tenant, string $role): User
    {
        $u = User::create(['name' => 'Staf '.$role, 'email' => $role.uniqid().'@example.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => $role]);
        $u->forceFill(['current_tenant_id' => $tenant->id])->save();

        return $u;
    }

    public function test_paket_gratis_hanya_untuk_usaha_pertama_bukan_cabang(): void
    {
        [$owner, $pusat] = $this->makeUserWithTenant('owner');
        $cabang = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-x', 'owner_user_id' => $owner->id, 'parent_id' => $pusat->id]);
        $usahaKedua = Tenant::create(['name' => 'Usaha 2', 'slug' => 'usaha-2', 'owner_user_id' => $owner->id]);

        $this->assertTrue($pusat->qualifiesForFree());
        $this->assertFalse($cabang->qualifiesForFree());
        $this->assertFalse($usahaKedua->qualifiesForFree());
    }

    public function test_karyawan_tidak_bisa_masuk_toko_paket_gratis_tapi_owner_bisa(): void
    {
        [$owner, $tenant] = $this->freeOwner();
        $kasir = $this->addStaff($tenant, 'kasir');
        TenantContext::clear();

        $this->actingAs($owner)->get('/beranda')->assertOk();
        $this->actingAs($kasir)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->actingAs($kasir)->get('/paket-habis')->assertOk()->assertSee('tidak memuat akun kasir')->assertSee('naik ke Paket Lengkap');

        // Setelah upgrade, kasir langsung bisa masuk lagi
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_ends_at' => now()->addMonth()]);
        $this->actingAs($kasir)->get('/beranda')->assertOk();
    }

    public function test_paket_gratis_tidak_bisa_menambah_kasir(): void
    {
        [$owner] = $this->freeOwner();

        Livewire::actingAs($owner)->test('more.users')
            ->set('name', 'Kasir Baru')->set('email', 'baru@example.test')->set('password', 'password123')->set('role', 'kasir')
            ->call('add')
            ->assertDispatched('toast', type: 'warning');
        $this->assertFalse(User::where('email', 'baru@example.test')->exists());
    }

    public function test_supplier_terkunci_dan_owner_diarahkan_ke_halaman_paket(): void
    {
        [$owner] = $this->freeOwner();

        $this->actingAs($owner)->get('/supplier')->assertRedirect(route('more.plan', ['fitur' => 'stock_tools']));
        $this->actingAs($owner)->get(route('more.plan', ['fitur' => 'stock_tools']))
            ->assertOk()->assertSee('Supplier, pembelian &amp; opname ada di Paket Lengkap', false);
        $this->actingAs($owner)->get('/beranda')->assertSee('Ada di Paket Lengkap');
    }

    public function test_kenali_barang_dari_kamera_terkunci_di_paket_gratis(): void
    {
        [$owner] = $this->freeOwner();

        Livewire::actingAs($owner)->test('sales.pos')->call('recognize', base64_encode(str_repeat("\0", 512)))->assertForbidden();
    }

    public function test_struk_paket_gratis_memuat_merek_tosellba(): void
    {
        [$owner, $tenant] = $this->freeOwner();
        $sale = Sale::create(['invoice_number' => 'INV-1', 'user_id' => $owner->id, 'total_amount' => 1000, 'paid_amount' => 1000]);

        $this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertOk()->assertSee('Dibuat dengan Tosellba');
        $this->assertStringContainsString('Dibuat dengan Tosellba', ReceiptText::make($sale, $tenant));

        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_ends_at' => now()->addMonth()]);
        TenantContext::set($tenant->fresh(), 'owner');
        $this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertDontSee('Dibuat dengan Tosellba');
    }

    public function test_transaksi_lebih_dari_30_hari_tetap_bisa_dibuka(): void
    {
        [$owner] = $this->freeOwner();
        $old = Sale::create(['invoice_number' => 'INV-OLD', 'user_id' => $owner->id, 'total_amount' => 5000, 'paid_amount' => 5000]);
        $old->forceFill(['created_at' => now()->subDays(45), 'paid_at' => now()->subDays(45)])->save();

        // Batas 30 hari hanya untuk layar laporan; satu transaksi lama tetap bisa dilihat
        $this->actingAs($owner)->get(route('sales.detail', $old->id))->assertOk()->assertSee('INV-OLD');
        $this->assertTrue(Sale::whereKey($old->id)->exists());
        $this->assertTrue(PlanLimits::historyFrom(TenantContext::current())->isSameDay(now()->subDays(29)));
    }

    public function test_paket_gratis_tidak_bisa_di_checkout(): void
    {
        [$owner] = $this->freeOwner();
        config(['services.payments.demo_enabled' => true]);

        $this->actingAs($owner)->get('/billing/checkout?plan=gratis')->assertStatus(422);
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
    }

    public function test_iklan_tampil_di_paket_gratis_dan_tidak_di_paket_lengkap(): void
    {
        $ad = Ad::create(['advertiser' => 'Grosir Uji', 'title' => 'Promo minyak goreng', 'url' => 'https://example.com/promo',
            'placements' => ['dashboard'], 'audience' => 'all']);
        [$owner, $tenant] = $this->freeOwner();

        $this->actingAs($owner)->get('/beranda')->assertOk()->assertSee('Promo minyak goreng')->assertSee('Hapus iklan');
        $this->assertSame(1, $ad->fresh()->impressions);

        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_ends_at' => now()->addMonth()]);
        $this->actingAs($owner)->get('/beranda')->assertOk()->assertDontSee('Promo minyak goreng');
    }

    public function test_iklan_hanya_untuk_jenis_usaha_dan_jadwalnya(): void
    {
        Ad::create(['advertiser' => 'A', 'title' => 'Iklan warung', 'url' => 'https://example.com', 'placements' => ['dashboard'], 'audience' => 'fnb']);
        Ad::create(['advertiser' => 'B', 'title' => 'Iklan kedaluwarsa', 'url' => 'https://example.com', 'placements' => ['dashboard'], 'audience' => 'all', 'ends_at' => now()->subDay()]);
        [$owner] = $this->freeOwner(); // toko retail

        $this->actingAs($owner)->get('/beranda')->assertOk()
            ->assertDontSee('Iklan warung')->assertDontSee('Iklan kedaluwarsa')
            // Tanpa iklan yang cocok: promo paket sendiri
            ->assertSee('Tambah kasir, stok');
    }

    public function test_klik_iklan_dihitung_sekali_lalu_diarahkan_ke_pengiklan(): void
    {
        $ad = Ad::create(['advertiser' => 'Grosir Uji', 'title' => 'Promo', 'url' => 'https://example.com/promo', 'placements' => ['dashboard'], 'audience' => 'all']);
        [$owner] = $this->freeOwner();

        $this->actingAs($owner)->get(route('ads.click', $ad))->assertRedirect('https://example.com/promo');
        $this->actingAs($owner)->get(route('ads.click', $ad))->assertRedirect('https://example.com/promo');
        $this->assertSame(1, $ad->fresh()->clicks);

        $ad->update(['is_active' => false]);
        $this->actingAs($owner)->get(route('ads.click', $ad))->assertNotFound();
    }

    public function test_admin_membuat_iklan_dan_link_harus_http(): void
    {
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@stoko.test', 'password' => 'password']);

        Livewire::actingAs($admin, 'admin')->test('admin.ads')
            ->call('open')
            ->set('form.advertiser', 'Grosir Uji')->set('form.title', 'Promo gula')->set('form.url', 'javascript:alert(1)')
            ->call('save')->assertHasErrors('form.url')
            ->set('form.url', 'https://example.com/gula')->set('form.placements', ['dashboard', 'tidak-ada'])
            ->call('save')->assertHasErrors('form.placements.1')
            ->set('form.placements', ['dashboard'])
            ->call('save')->assertHasNoErrors();

        $ad = Ad::first();
        $this->assertSame(['dashboard'], $ad->placements);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'ad.create']);
    }
}

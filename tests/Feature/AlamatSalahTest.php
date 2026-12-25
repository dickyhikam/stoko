<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Alamat salah ketik / tautan terpotong = "tidak ditemukan", bukan galat server: KT-13, BR-24, SP-5, AD-13, LP-14, DP-13, PB-6. */
class AlamatSalahTest extends TestCase
{
    use RefreshDatabase;

    public function test_id_bukan_angka_dijawab_404(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        foreach (['/jual/%s', '/jual/%s/struk', '/jual/%s/struk.png', '/jual/%s/invoice', '/barang/%s/ubah', '/pelanggan/%s', '/pembelian/%s', '/pembelian/%s/ubah', '/opname/%s', '/opname/%s/ubah'] as $path) {
            foreach (['abc', '12x', '99999999999999999999999', '999999'] as $id) {
                TenantContext::clear();
                $this->assertSame(404, $this->actingAs($owner)->get(sprintf($path, $id))->getStatusCode(), sprintf($path, $id));
            }
        }
    }

    public function test_id_bukan_angka_di_warung_dan_panel_admin_dijawab_404(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        TenantContext::clear();
        $this->actingAs($owner)->get('/bahan/belanja/abc/terima')->assertNotFound();

        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => 'password']);
        foreach (['/admin/tenants/abc', '/admin/pendaftar/abc', '/admin/tenants/999999'] as $path) {
            $this->actingAs($admin, 'admin')->get($path)->assertNotFound();
        }
    }

    public function test_tab_dan_periode_yang_tidak_dikenal_kembali_ke_awal(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($owner)->test('reports.index')->set('range', 'xyz')->assertOk()->assertSet('range', 'today')->assertSee('Hari ini');

        $tenant->update(['business_type' => 'fnb']);
        TenantContext::clear();
        foreach (['?tab=stok', '?tab=RESEP', '?tab=', '?tab[]=x'] as $query) {
            $this->actingAs($owner)->get('/bahan'.$query)->assertOk()->assertSee('+ Bahan');
            TenantContext::clear();
        }
        $this->actingAs($owner)->get('/bahan?tab=kemasan')->assertOk()->assertSee('+ Kemasan');
    }

    public function test_parameter_berbentuk_daftar_diabaikan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        foreach (['/bantuan?dari[]=x', '/billing/selesai?order_id[]=x', '/billing/checkout?plan[]=x&order[]=y&voucher[]=z', '/barang?q[]=x', '/lainnya/paket?fitur[]=x', '/laporan/analisa?bulan[]=x', '/laporan/cabang?period[]=x'] as $path) {
            TenantContext::clear();
            $status = $this->actingAs($owner)->get($path)->getStatusCode();
            $this->assertLessThan(500, $status, $path);
        }
        auth()->logout();
        $this->get('/reset-password/abc?email[]=x')->assertOk();
        $this->assertLessThan(500, $this->get('/daftar?usaha[]=x')->getStatusCode());
    }
}

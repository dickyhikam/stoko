<?php

namespace Tests\Feature;

use App\Support\BusinessType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_lama_default_retail(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');

        $this->assertSame('retail', $tenant->fresh()->business_type);
        $this->assertSame('Barang', BusinessType::term('product'));
        $this->assertTrue(BusinessType::allows('purchases'));
    }

    public function test_istilah_dan_modul_fnb(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        $this->assertSame('Menu', BusinessType::term('product', $tenant));
        $this->assertSame('Warung', BusinessType::term('store', $tenant));
        $this->assertFalse(BusinessType::allows('purchases', $tenant));
        $this->assertFalse(BusinessType::allows('opname', $tenant));
    }

    public function test_nilai_tidak_dikenal_dianggap_retail(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->business_type = 'bengkel';

        $this->assertSame('retail', BusinessType::of($tenant));
    }

    public function test_fnb_tidak_bisa_buka_modul_stok_gudang(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        foreach (['/pembelian', '/pembelian/baru', '/opname', '/laporan/riwayat-stok'] as $url) {
            $this->actingAs($user)->get($url)->assertNotFound();
        }
        // Supplier dipakai warung untuk pesanan bahan
        $this->actingAs($user)->get('/supplier')->assertOk();
        // Modul umum tetap bisa
        $this->actingAs($user)->get('/laporan')->assertOk();
        $this->actingAs($user)->get('/barang')->assertOk()->assertSee('Menu');
    }

    public function test_menu_lainnya_fnb_menyembunyikan_supplier_dan_opname(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        $this->actingAs($user)->get('/lainnya')
            ->assertOk()
            ->assertSee('Supplier')            // dipakai untuk pesanan bahan
            ->assertDontSee('Stok Opname')
            ->assertSee('Pengaturan Warung');
    }

    public function test_retail_tetap_bisa_buka_modul_stok_gudang(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        $this->actingAs($user)->get('/pembelian')->assertOk();
        $this->actingAs($user)->get('/opname')->assertOk();
        $this->actingAs($user)->get('/lainnya')->assertSee('Supplier');
    }
}

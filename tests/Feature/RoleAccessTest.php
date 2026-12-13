<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_bisa_akses_halaman_pengaturan_dan_paket(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        $this->actingAs($user)->get('/lainnya/pengaturan')->assertOk();
        $this->actingAs($user)->get('/lainnya/pengguna')->assertOk();
        $this->actingAs($user)->get('/lainnya/paket')->assertOk();
    }

    public function test_kasir_tidak_bisa_akses_halaman_owner_only(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $this->actingAs($user)->get('/lainnya/pengaturan')->assertForbidden();
        $this->actingAs($user)->get('/lainnya/pengguna')->assertForbidden();
        $this->actingAs($user)->get('/lainnya/paket')->assertForbidden();
    }

    public function test_admin_tidak_bisa_akses_halaman_owner_only(): void
    {
        [$user] = $this->makeUserWithTenant('admin');

        $this->actingAs($user)->get('/lainnya/pengaturan')->assertForbidden();
    }

    public function test_admin_bisa_akses_halaman_operasional(): void
    {
        [$user] = $this->makeUserWithTenant('admin');

        $this->actingAs($user)->get('/barang')->assertOk();
        $this->actingAs($user)->get('/pelanggan')->assertOk();
        $this->actingAs($user)->get('/supplier')->assertOk();
        $this->actingAs($user)->get('/pembelian')->assertOk();
        $this->actingAs($user)->get('/opname')->assertOk();
        $this->actingAs($user)->get('/laporan')->assertOk();
    }

    public function test_kasir_hanya_bisa_akses_halaman_kerja_kasir(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $this->actingAs($user)->get('/beranda')->assertOk();
        $this->actingAs($user)->get('/jual')->assertOk();
        $this->actingAs($user)->get('/barang')->assertForbidden();
        $this->actingAs($user)->get('/pelanggan')->assertForbidden();
        $this->actingAs($user)->get('/supplier')->assertForbidden();
        $this->actingAs($user)->get('/pembelian')->assertForbidden();
        $this->actingAs($user)->get('/opname')->assertForbidden();
        $this->actingAs($user)->get('/laporan')->assertForbidden();
        $this->actingAs($user)->get('/lainnya')->assertOk();
    }

    public function test_menu_lainnya_kasir_tidak_menampilkan_menu_operasional_admin(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $this->actingAs($user)
            ->get('/lainnya')
            ->assertOk()
            ->assertDontSee('Pelanggan')
            ->assertDontSee('Supplier')
            ->assertDontSee('Pembelian')
            ->assertDontSee('Stok Opname')
            ->assertDontSee('Paket Langganan');
    }

    public function test_bottom_nav_kasir_tidak_menampilkan_barang_dan_laporan(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $this->actingAs($user)
            ->get('/beranda')
            ->assertOk()
            ->assertSee('Jual')
            ->assertSee('Akun')  // mode kasir: profil & keluar ada di panel Akun, bukan halaman Lainnya
            ->assertDontSee('href="http://stoko.test/barang"', false)
            ->assertDontSee('Laporan')
            ->assertDontSee('Kelola Barang');
    }

    public function test_bottom_nav_admin_tetap_menampilkan_menu_operasional(): void
    {
        [$user] = $this->makeUserWithTenant('admin');

        $this->actingAs($user)
            ->get('/beranda')
            ->assertOk()
            ->assertSee('Barang')
            ->assertSee('Laporan')
            ->assertSee('Kelola Barang');
    }

    public function test_pembayaran_langganan_hanya_untuk_owner(): void
    {
        foreach (['admin', 'kasir'] as $role) {
            [$user] = $this->makeUserWithTenant($role);

            $this->actingAs($user)->get('/billing/checkout?plan=lengkap')->assertForbidden();
            $this->actingAs($user)->get('/lainnya/riwayat-bayar')->assertForbidden();
        }

        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertOk();
    }

    public function test_laporan_jadi_grup_sendiri_di_sidebar(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->actingAs($user)->get('/beranda');

        $groups = collect(\App\Support\AppNav::groups('owner'));
        $this->assertSame(['reports', 'reports.analysis'], collect($groups->firstWhere('key', 'reports')['items'])->pluck('route')->all());
        $this->assertNotContains('reports', collect($groups->firstWhere('key', 'sales')['items'])->pluck('route')->all());
        $this->assertNull(collect(\App\Support\AppNav::groups('kasir'))->firstWhere('key', 'reports'));
    }
}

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

    public function test_kasir_tetap_bisa_akses_halaman_kerja_harian(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $this->actingAs($user)->get('/beranda')->assertOk();
        $this->actingAs($user)->get('/barang')->assertOk();
        $this->actingAs($user)->get('/jual')->assertOk();
        $this->actingAs($user)->get('/laporan')->assertOk();
        $this->actingAs($user)->get('/lainnya')->assertOk();
    }
}

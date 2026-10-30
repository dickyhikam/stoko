<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();
    }

    public function test_landing_dapat_diakses_publik(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Tutup buku tulis', false)
            ->assertSee('Daftar Gratis');
    }

    public function test_landing_menampilkan_fitur_dan_harga(): void
    {
        $this->get('/')
            ->assertSee('Semua yang usaha Anda butuhkan')
            ->assertSee('Toko & Kelontong', false)
            ->assertSee('Warung Makan & Minuman', false)
            ->assertSee('Paket Lengkap')
            ->assertSee('Rp 50.000')   // harga normal dicoret
            ->assertSee('Rp 35.000')   // harga perkenalan
            ->assertDontSee('Premium');
    }

    public function test_landing_menampilkan_section_cara_kerja_dan_testimoni(): void
    {
        $this->get('/')
            ->assertSee('Cara Kerja')
            ->assertSee('Pak Madun')
            ->assertSee('Tanya Jawab');
    }

    public function test_landing_tombol_arahkan_ke_register_dan_login(): void
    {
        $res = $this->get('/');
        $res->assertSee(route('register'));
        $res->assertSee(route('login'));
    }
}

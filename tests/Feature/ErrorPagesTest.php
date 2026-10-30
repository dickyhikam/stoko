<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_404_berbahasa_indonesia_tanpa_pesan_teknis(): void
    {
        $this->get('/halaman-yang-tidak-ada')
            ->assertNotFound()
            ->assertSee('Halaman tidak ditemukan')
            ->assertSee('Ke Beranda')
            ->assertDontSee('could not be found');
    }

    public function test_403_menampilkan_alasan_dari_aplikasi(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');

        $this->actingAs($kasir)->get('/lainnya/pengaturan')
            ->assertForbidden()
            ->assertSee('Akses ditolak untuk halaman ini.');
    }

    public function test_500_tidak_membocorkan_detail_error(): void
    {
        config(['app.debug' => false]);
        Route::get('/_uji-error', fn () => throw new \RuntimeException('SQLSTATE rahasia password=xyz'));

        $this->get('/_uji-error')
            ->assertStatus(500)
            ->assertSee('Ada yang salah di server kami')
            ->assertDontSee('SQLSTATE')
            ->assertDontSee('password=xyz');
    }

    public function test_503_dan_429_dan_419(): void
    {
        config(['app.debug' => false]);
        Route::get('/_uji-503', fn () => abort(503));
        Route::get('/_uji-419', fn () => abort(419));
        Route::get('/_uji-429', fn () => throw new \Illuminate\Http\Exceptions\ThrottleRequestsException(headers: ['Retry-After' => 90]));

        $this->get('/_uji-503')->assertStatus(503)->assertSee('Sedang dalam perbaikan');
        $this->get('/_uji-419')->assertStatus(419)->assertSee('Sesi Anda sudah habis')->assertSee('Masuk lagi');
        $this->get('/_uji-429')->assertStatus(429)->assertSee('Terlalu banyak permintaan')->assertSee('Coba lagi dalam 2 menit');
    }

    public function test_kode_lain_memakai_halaman_cadangan(): void
    {
        config(['app.debug' => false]);
        Route::get('/_uji-418', fn () => abort(418));

        $this->get('/_uji-418')->assertStatus(418)->assertSee('Ada yang tidak beres')->assertSee('418');
    }

    public function test_halaman_error_tidak_bergantung_aset_vite(): void
    {
        $html = $this->get('/halaman-yang-tidak-ada')->getContent();
        $this->assertStringNotContainsString('/build/assets/', $html);
        $this->assertStringNotContainsString('@vite', $html);
    }
}

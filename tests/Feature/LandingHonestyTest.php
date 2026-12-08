<?php

namespace Tests\Feature;

use App\Models\Testimonial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Landing hanya memuat klaim yang bisa dibuktikan. Positioning Tosellba = "angka yang bisa dipercaya",
 * jadi tidak ada jumlah pengguna, kecepatan, atau testimoni yang dikarang (lihat replica/fixes.md).
 */
class LandingHonestyTest extends TestCase
{
    use RefreshDatabase;

    public function test_tidak_ada_klaim_tanpa_data_atau_testimoni_karangan(): void
    {
        $this->get('/')->assertOk()
            ->assertDontSee('500+')
            ->assertDontSee('Toko aktif')
            ->assertDontSee('Rata-rata waktu satu transaksi')
            ->assertDontSee('Gabung bersama mereka')
            ->assertDontSee('Sudah dipakai banyak toko')
            ->assertDontSee('Pak Madun')
            ->assertDontSee('Bu Susi')
            ->assertDontSee('Mas Adi')
            ->assertDontSee('Kata Pengguna');   // bagian testimoni tersembunyi sampai ada yang asli
    }

    public function test_halaman_masuk_dan_daftar_tanpa_klaim_jumlah_pengguna(): void
    {
        $this->get(route('login'))->assertOk()->assertDontSee('500+')->assertSee('Kasir tetap jalan saat internet putus');
        $this->get(route('register'))->assertOk()->assertDontSee('500+')->assertDontSee('Bergabung dengan');
    }

    public function test_angka_di_landing_adalah_fakta_produk(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Trial gratis semua fitur, tanpa kartu kredit.')
            ->assertSee('Semua fitur dalam satu harga, tanpa biaya plugin atau per kasir.')
            ->assertSee('Riwayat penjualan bisa diunduh ke Excel kapan saja, juga saat paket habis.')
            ->assertSee('Langsung dibuka di browser HP Android, tanpa pasang aplikasi.')
            ->assertSee('Tanpa kartu kredit');
    }

    public function test_testimoni_asli_yang_disetujui_tampil(): void
    {
        Testimonial::create([
            'name' => 'Bu Sri', 'business' => 'Warung Seblak, Sleman', 'quote' => 'Pesanan prasmanan jadi cepat dihitung.',
            'rating' => 5, 'status' => Testimonial::APPROVED, 'is_active' => true, 'publishable' => true,
        ]);

        $this->get('/')->assertOk()->assertSee('Kata Pengguna')->assertSee('Pesanan prasmanan jadi cepat dihitung.');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Testimonial;
use App\Support\Site;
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
            ->assertDontSee('5 menit')->assertDontSee('1 menit')->assertDontSee('satu menit')->assertDontSee('Diuji di toko')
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
            ->assertSee('Trial gratis fitur berbayar untuk satu outlet, tanpa kartu kredit.')
            ->assertSee('Semua fitur dalam satu harga, tanpa biaya plugin atau per kasir.')
            ->assertSee('Riwayat penjualan bisa diunduh ke Excel kapan saja, juga saat paket habis.')
            ->assertSee('Langsung dibuka di browser HP. Aplikasi tambahan hanya untuk cetak Bluetooth.')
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

    public function test_halaman_masuk_daftar_dan_lupa_sandi_tanpa_testimoni_kecepatan_atau_janji_backup(): void
    {
        foreach (['login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertDontSee('Pak Madun')->assertDontSee('3 detik')->assertDontSee('30 detik')->assertDontSee('1 menit')
                ->assertDontSee('Backup');
        }
    }

    public function test_mitra_pembayaran_mengikuti_gateway_yang_aktif(): void
    {
        $pages = [route('welcome'), route('legal.terms'), route('legal.privacy')];
        config(['services.qiospay.enabled' => false, 'services.duitku.enabled' => false, 'services.midtrans.enabled' => false]);
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertDontSee('Midtrans')->assertDontSee('Duitku')->assertDontSee('QiosPay');
        }

        config(['services.duitku.enabled' => true, 'services.midtrans.enabled' => true]);   // Duitku didahulukan
        foreach ($pages as $url) {
            $this->get($url)->assertOk()->assertSee('Duitku')->assertDontSee('Midtrans');
        }
    }

    public function test_alamat_pengirim_email_tidak_dipakai_sebagai_kontak(): void
    {
        config(['mail.from.address' => 'no-reply@pengirim.test']);
        foreach ([route('welcome'), route('legal.terms'), route('legal.privacy')] as $url) {
            $this->get($url)->assertOk()->assertDontSee('no-reply@pengirim.test')->assertDontSee('mailto:', false);
        }
        $this->get(route('legal.privacy'))->assertSee('Lainnya › Bantuan')->assertDontSee('diselenggarakan oleh');

        Site::put('contact', ['email' => 'halo@tosellba.test', 'company' => 'CV Contoh & Rekan', 'address' => 'Jl. Melati 1, Surabaya']);
        foreach ([route('welcome'), route('legal.terms'), route('legal.privacy')] as $url) {
            $this->get($url)->assertOk()->assertSee('mailto:halo@tosellba.test', false);
        }
        $this->get(route('legal.terms'))->assertSee('CV Contoh & Rekan, Jl. Melati 1, Surabaya');
        $this->get(route('legal.privacy'))->assertSee('diselenggarakan oleh CV Contoh & Rekan');
    }

    public function test_cetak_bluetooth_disebut_tanpa_logo_dan_butuh_rawbt(): void
    {
        $this->get('/')->assertOk()->assertSee('lewat aplikasi RawBT')->assertSee('printer Bluetooth mencetak nama usaha tanpa logo')
            ->assertDontSee('dengan logo & QR Instagram');

        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('more.receipt'))->assertOk()->assertSee('mencetak nama usaha tanpa logo');
    }
}

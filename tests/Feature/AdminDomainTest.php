<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Testimonial;
use App\Support\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Subdomain panel (ADMIN_DOMAIN) tidak ikut melayani halaman toko, dan tautan dari panel memakai alamat utama. */
class AdminDomainTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://admin.tosellba.test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.admin_domain' => 'admin.tosellba.test', 'app.url' => 'http://tosellba.test']);
    }

    public function test_halaman_toko_di_domain_panel_diarahkan_ke_alamat_utama(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        // Sudah login sebagai pemilik toko sekalipun
        $this->actingAs($owner)->get(self::PANEL.'/beranda')->assertRedirect('http://tosellba.test/beranda');
        $this->get(self::PANEL.'/laporan?range=week')->assertRedirect('http://tosellba.test/laporan?range=week');
        $this->get(self::PANEL.'/testimoni/abc123')->assertRedirect('http://tosellba.test/testimoni/abc123');
        $this->get(self::PANEL.'/daftar')->assertRedirect('http://tosellba.test/daftar');

        // Di alamat utama tetap seperti biasa, huruf besar di domain panel tidak jadi celah
        $this->get('http://tosellba.test/beranda')->assertOk();
        $this->get('http://ADMIN.tosellba.test/beranda')->assertRedirect('http://tosellba.test/beranda');
    }

    public function test_kirim_data_ke_route_toko_lewat_domain_panel_ditolak(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->post(self::PANEL.'/mode-kasir')->assertNotFound();
        $this->assertFalse((bool) session('cashier_mode'));
        $this->post('http://tosellba.test/mode-kasir')->assertRedirect();
    }

    public function test_tidak_berputar_kalau_app_url_salah_isi_dan_mati_kalau_domain_panel_kosong(): void
    {
        config(['app.url' => self::PANEL]);
        $this->get(self::PANEL.'/daftar')->assertNotFound();

        config(['app.admin_domain' => null]);
        $this->get(self::PANEL.'/daftar')->assertOk();
    }

    public function test_tautan_undangan_testimoni_memakai_alamat_utama(): void
    {
        $this->assertSame('http://tosellba.test/testimoni/tok', Site::url('testimonial.submit', 'tok'));
        $this->assertSame('http://tosellba.test/', Site::url('welcome'));

        $admin = Admin::create(['name' => 'Tim Tosellba', 'email' => 'tim@tosellba.test', 'password' => bcrypt('rahasia-sekali')]);
        $page = Livewire::actingAs($admin, 'admin')->test('admin.testimonials')->call('createInvite');
        $this->assertSame('http://tosellba.test/testimoni/'.Testimonial::latest('id')->value('invite_token'), $page->get('inviteUrl'));
    }

    public function test_jejak_halaman_tidak_tampil_di_beranda(): void
    {
        [$owner] = $this->makeUserWithTenant('owner', 'Toko Uji Jejak');
        $crumb = 'class="text-forest-900/50 hover:text-forest-900 truncate max-w-[200px]"';

        $this->actingAs($owner)->get('http://tosellba.test/beranda')->assertOk()->assertDontSee($crumb, false);
        $this->get('http://tosellba.test/laporan')->assertOk()->assertSee($crumb, false);
    }
}

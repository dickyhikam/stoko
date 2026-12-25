<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\Faq;
use App\Models\Testimonial;
use App\Models\User;
use App\Support\PlanLimits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLandingTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'password']);
    }

    public function test_hanya_super_admin_yang_bisa_membuka(): void
    {
        $admin = $this->admin();
        foreach (['/admin/landing', '/admin/faq', '/admin/testimoni', '/admin/log'] as $url) {
            $this->actingAs($admin, 'admin')->get($url)->assertOk();
        }

        $this->app['auth']->forgetGuards(); // lepas login admin, lanjut sebagai owner toko
        [$owner] = $this->makeUserWithTenant('owner');
        foreach (['/admin/landing', '/admin/faq', '/admin/testimoni', '/admin/log'] as $url) {
            $this->actingAs($owner, 'web')->get($url)->assertNotFound();
        }
    }

    public function test_ubah_hero_dan_angka_tampil_di_landing_dan_tercatat(): void
    {
        $admin = $this->admin();

        Livewire::actingAs($admin, 'admin')->test('admin.landing')
            ->set('hero.title_1', 'Jualan makin rapi.')
            ->set('rotatorText', "warung bakso\ntoko pakan")
            ->call('saveHero')->assertHasNoErrors()
            ->set('tab', 'stats')
            ->set('stats.0.value', 120)
            ->set('stats.0.label', 'Warung sudah mencoba.')
            ->call('saveStats')->assertHasNoErrors();

        $this->get('/')->assertOk()
            ->assertSee('Jualan makin rapi.')
            ->assertSee('warung bakso')
            ->assertSee('Warung sudah mencoba.')
            ->assertDontSee('<span class="sr-only">Tutup buku tulis.', false); // judul hero lama ("Tutup buku tulis Anda." di CTA bawah tetap)

        $this->assertTrue(AdminActivityLog::where('action', 'landing.hero')->where('admin_id', $admin->id)->exists());
    }

    public function test_seo_masuk_ke_meta(): void
    {
        Livewire::actingAs($this->admin(), 'admin')->test('admin.landing')
            ->set('seo.title', 'Tosellba — Kasir Warung')
            ->set('seo.description', 'Kasir HP untuk warung makan dan toko kelontong.')
            ->call('saveSeo')->assertHasNoErrors();

        $this->get('/')->assertSee('<title>Tosellba — Kasir Warung</title>', false)
            ->assertSee('content="Kasir HP untuk warung makan dan toko kelontong."', false);
    }

    public function test_faq_salin_bawaan_ubah_urut_sembunyi(): void
    {
        $c = Livewire::actingAs($this->admin(), 'admin')->test('admin.faqs')->call('importDefaults');
        $this->assertGreaterThan(3, Faq::count());

        $first = Faq::orderBy('sort_order')->first();
        $c->call('open', $first->id)->set('question', 'Pertanyaan baru yang diubah?')->call('save')->assertHasNoErrors();
        $c->call('move', $first->id, 1);
        $this->assertSame(1, $first->fresh()->sort_order);

        $second = Faq::orderBy('sort_order')->skip(2)->first();
        $c->call('toggle', $second->id);

        $this->get('/')->assertSee('Pertanyaan baru yang diubah?')->assertDontSee($second->question);
    }

    public function test_alur_undangan_testimoni_sampai_tampil(): void
    {
        $admin = $this->admin();
        [, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');

        $c = Livewire::actingAs($admin, 'admin')->test('admin.testimonials')
            ->set('inviteTenantId', $tenant->id)
            ->call('createInvite');
        $t = Testimonial::firstOrFail();
        $this->assertSame('Warung Bu Sri', $t->business);
        $c->assertSet('inviteUrl', route('testimonial.submit', $t->invite_token));

        // Pelanggan mengisi (tanpa login) — wajib setuju ditampilkan
        auth()->logout();
        $form = Livewire::test('testimonial-submit', ['token' => $t->invite_token])
            ->set('name', 'Bu Sri')
            ->set('quote', 'Sejak pakai Tosellba, pesanan seblak nggak pernah salah hitung lagi.')
            ->call('submit')->assertHasErrors('consent')
            ->set('consent', true)
            ->call('submit')->assertHasNoErrors()->assertSet('done', true);

        $t->refresh();
        $this->assertSame(Testimonial::PENDING, $t->status);
        $this->assertNotNull($t->submitted_at);
        // Belum disetujui → bagian testimoni belum tampil (tidak ada testimoni contoh)
        $this->get('/')->assertDontSee('pesanan seblak nggak pernah salah hitung')->assertDontSee('Kata Pengguna');

        Livewire::actingAs($admin, 'admin')->test('admin.testimonials')->call('approve', $t->id);
        $this->get('/')->assertSee('pesanan seblak nggak pernah salah hitung')->assertSee('Kata Pengguna');

        // Link tidak bisa dipakai dua kali
        auth()->logout();
        $this->get(route('testimonial.submit', $t->invite_token))->assertOk()->assertSee('Link tidak berlaku');
    }

    public function test_bagian_testimoni_bisa_disembunyikan(): void
    {
        Livewire::actingAs($this->admin(), 'admin')->test('admin.landing')
            ->set('showTestimonials', false)->call('saveTestimonials');

        $this->get('/')->assertDontSee('Pak Madun')->assertDontSee('Kata Pengguna');
    }

    public function test_token_asal_ditolak(): void
    {
        $this->get('/testimoni/token-ngawur')->assertOk()->assertSee('Link tidak berlaku');
    }

    public function test_email_kontak_dan_penyelenggara_diatur_dari_panel(): void
    {
        $this->actingAs($this->admin(), 'admin');
        $page = Livewire::test('admin.landing')->set('tab', 'contact')->assertSee('Nama penyelenggara');

        $page->set('contact.email', 'bukan email')->set('contact.address', 'Jl. Melati 1')->call('saveContact')
            ->assertHasErrors(['contact.email', 'contact.company']);
        $this->assertNull(\App\Support\Site::contactEmail());

        $page->set('contact.email', ' halo@tosellba.test ')->set('contact.company', 'CV Contoh')->call('saveContact')->assertHasNoErrors();
        $this->assertSame('halo@tosellba.test', \App\Support\Site::contactEmail());
        $this->assertSame('CV Contoh, Jl. Melati 1', \App\Support\Site::operator());
    }
}

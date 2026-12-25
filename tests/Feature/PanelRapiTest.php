<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\Faq;
use App\Models\Testimonial;
use App\Support\Ads;
use App\Support\Announcement;
use App\Support\Site;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/** Temuan QC kelompok Rendah di panel admin: AD-9 sampai AD-12. */
class PanelRapiTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::first() ?? Admin::create(['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => 'rahasia-panjang']);
    }

    private function page(string $name, array $params = [])
    {
        return Livewire::actingAs($this->admin(), 'admin')->test("admin.$name", $params);
    }

    private function feedback(array $attributes = []): Testimonial
    {
        return Testimonial::create($attributes + [
            'name' => 'Bu Sri', 'business' => 'Warung Sri', 'quote' => 'Laporannya susah dibaca di HP.', 'rating' => 2,
            'status' => Testimonial::PENDING, 'is_active' => false, 'publishable' => false, 'source' => 'app', 'submitted_at' => now(),
        ]);
    }

    // ---- AD-9 ----

    public function test_catatan_permintaan_lambat_tidak_memuat_kode_rahasia(): void
    {
        $file = sys_get_temp_dir().'/tosellba-slow-'.uniqid().'.log';
        config(['logging.channels.slow' => ['driver' => 'single', 'path' => $file, 'level' => 'info'], 'logging.slow_request_ms' => 0]);
        $invite = Testimonial::invite();

        $this->get('/reset-password/token-rahasia-123?email=pemilik@uji.test')->assertOk();
        $this->get(route('testimonial.submit', $invite->invite_token))->assertOk();
        $this->get('/alamat/yang-tidak-ada/rahasia-456')->assertNotFound();

        $log = (string) @file_get_contents($file);
        @unlink($file);
        foreach (['token-rahasia-123', $invite->invite_token, 'pemilik@uji.test', 'rahasia-456'] as $secret) {
            $this->assertStringNotContainsString($secret, $log);
        }
        // Halamannya tetap bisa dikenali
        $this->assertStringContainsString('{token}', $log);
        $this->assertStringContainsString('"route":"testimonial.submit"', $log);
    }

    // ---- AD-10 ----

    public function test_masukan_yang_dibaca_tidak_masuk_tab_ditolak(): void
    {
        $note = $this->feedback(['name' => 'Bu Wati']);
        $refused = $this->feedback(['name' => 'Pak Joko', 'publishable' => true]);
        // Yang ditandai dibaca sebelum perbaikan tersimpan sebagai "rejected"
        $old = $this->feedback(['name' => 'Bu Lama', 'status' => Testimonial::REJECTED]);

        $page = $this->page('testimonials')->assertSee('Tandai sudah dibaca');
        $page->call('markRead', $note->id)->call('reject', $refused->id);
        $this->assertSame([Testimonial::READ, Testimonial::REJECTED], [$note->fresh()->status, $refused->fresh()->status]);

        $this->assertSame(['review' => 0, 'approved' => 0, 'waiting' => 0, 'read' => 2, 'rejected' => 1], $page->viewData('counts')->all());
        $page->set('filter', 'read')->assertSee('Bu Wati')->assertSee('Bu Lama')->assertDontSee('Pak Joko');
        $page->set('filter', 'rejected')->assertSee('Pak Joko')->assertDontSee('Bu Wati');

        $log = AdminActivityLog::orderBy('id')->get();
        $this->assertSame(['Tandai masukan dibaca', 'Tolak testimoni'], $log->map->label()->all());

        // Testimoni yang boleh tampil tidak bisa hanya "dibaca"
        $page->call('markRead', $refused->id)->assertNotFound();
        $this->assertSame(Testimonial::REJECTED, $refused->fresh()->status);
    }

    // ---- AD-11 ----

    public function test_masuk_gagal_dan_keluar_panel_tercatat(): void
    {
        $this->admin();
        Livewire::test('admin.login')->set('email', 'admin@uji.test')->set('password', 'salah')->call('submit')->assertHasErrors('email');
        Livewire::test('admin.login')->set('email', 'admin@uji.test')->set('password', 'rahasia-panjang')->call('submit')->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $log = AdminActivityLog::orderBy('id')->get();
        $this->assertSame(['admin.login_failed', 'admin.login', 'admin.logout'], $log->pluck('action')->all());
        $this->assertSame([null, $this->admin()->id, $this->admin()->id], $log->pluck('admin_id')->all());
        $this->assertNotNull($log[0]->ip);
        $this->assertStringNotContainsString('salah', $log->toJson());
        $this->page('activity')->assertOk()->assertSee('Gagal masuk panel')->assertSee('Masuk panel')->assertSee('Keluar panel');
    }

    public function test_menebak_dengan_banyak_email_dari_satu_tempat_berhenti(): void
    {
        $this->admin();
        foreach (range(1, 20) as $i) {
            Livewire::test('admin.login')->set('email', "coba$i@uji.test")->set('password', 'salah')->call('submit')->assertSee('Email atau kata sandi salah');
        }
        Livewire::test('admin.login')->set('email', 'admin@uji.test')->set('password', 'rahasia-panjang')->call('submit')->assertSee('Terlalu banyak percobaan masuk');
        $this->assertFalse(Auth::guard('admin')->check());
        // Yang ditolak batas tidak menambah catatan
        $this->assertSame(20, AdminActivityLog::where('action', 'admin.login_failed')->count());

        $this->travel(6)->minutes();
        Livewire::test('admin.login')->set('email', 'admin@uji.test')->set('password', 'rahasia-panjang')->call('submit')->assertRedirect(route('admin.dashboard'));
    }

    public function test_semua_aksi_yang_dicatat_punya_label(): void
    {
        $code = '';
        foreach ([app_path(), resource_path('views'), base_path('routes')] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code .= $file->getExtension() === 'php' ? file_get_contents($file->getPathname())."\n" : '';
            }
        }
        preg_match_all('/AdminActivityLog::record\(([^,]+),/', $code, $calls);
        preg_match_all('/Site::put\([^;]*?, \'([a-z_]+\.[a-z_]+)\'\)/', $code, $settings);
        preg_match_all('/\'([a-z_]+\.[a-z_]+)\'/', implode("\n", $calls[1]), $direct);
        $actions = array_unique([...$direct[1], ...$settings[1]]);
        $this->assertGreaterThan(35, count($actions));

        foreach ($actions as $action) {
            $this->assertNotSame($action, (new AdminActivityLog(['action' => $action]))->label(), "Aksi $action belum punya label");
        }
        $this->assertStringContainsString('rose', AdminActivityLog::tone('admin.login_failed'));
    }

    // ---- AD-12: pengumuman ----

    public function test_memperbaiki_tulisan_pengumuman_tidak_mengubah_lama_tampilnya(): void
    {
        $this->travelTo('2026-12-25 10:00');
        $this->page('support')->assertSet('announcementFor', '3h')->assertDontSee('Tetap sampai')
            ->set('announcementText', 'QRIS sedang gangunan')->set('announcementFor', 'today')->call('saveAnnouncement')->assertHasNoErrors();
        $until = Announcement::current()['until'];

        $page = $this->page('support')->assertSet('announcementFor', Announcement::KEEP)->assertSee('Tetap sampai 25 Des, 23:59')->assertSee('Hapus pengumuman ini dari semua toko?');
        $page->set('announcementText', 'QRIS sedang gangguan')->call('saveAnnouncement')->assertHasNoErrors();
        $this->assertSame(['QRIS sedang gangguan', $until], [Announcement::current()['text'], Announcement::current()['until']]);

        // Yang "sampai dihapus" juga tetap begitu, dan lamanya masih bisa sengaja diganti
        $page->set('announcementFor', 'forever')->call('saveAnnouncement');
        $this->page('support')->assertSee('Tetap sampai dihapus')->set('announcementText', 'QRIS masih gangguan')->call('saveAnnouncement');
        $this->assertNull(Announcement::current()['until']);
        $page->set('announcementFor', '1h')->call('saveAnnouncement');
        $this->assertSame('2026-12-25T11:00', substr(Announcement::current()['until'], 0, 16));

        // Habis waktunya selagi halaman terbuka: tidak diam-diam menjadi "selamanya"
        $page->assertSet('announcementFor', Announcement::KEEP);
        $this->travel(2)->hours();
        Cache::flush();
        $page->call('saveAnnouncement')->assertHasNoErrors();
        $this->assertSame('2026-12-25T15:00', substr(Announcement::current()['until'], 0, 16));

        $page->call('clearAnnouncement')->assertSet('announcementFor', '3h');
        $this->assertNull(Announcement::current());
    }

    // ---- AD-12: testimoni ----

    public function test_undangan_berikutnya_tidak_membawa_toko_sebelumnya(): void
    {
        [, $a] = $this->makeUserWithTenant('owner', 'Toko Anggrek');
        TenantContext::clear();
        $page = $this->page('testimonials')->call('openInvite')->set('inviteTenantId', $a->id)->assertSee('Kosongkan')->call('createInvite');
        $page->assertSet('inviteUrl', fn ($url) => str_contains($url, '/testimoni/'));
        $page->call('openInvite')->assertSet('inviteTenantId', null)->assertSet('inviteUrl', null)->assertDontSee('Kosongkan')->call('createInvite');
        $this->assertSame([$a->id, null], Testimonial::orderBy('id')->pluck('tenant_id')->all());

        // Pilihan yang keliru bisa dilepas sebelum linknya dibuat
        $page->call('openInvite')->set('inviteTenantId', $a->id)->set('inviteTenantId', null)->assertDontSee('Kosongkan')->call('createInvite');
        $this->assertNull(Testimonial::latest('id')->first()->tenant_id);
    }

    public function test_link_undangan_berakhir_setelah_30_hari(): void
    {
        $invite = Testimonial::invite();
        $url = route('testimonial.submit', $invite->invite_token);
        $this->travel(29)->days();
        $this->get($url)->assertOk()->assertSee('Ceritakan pengalaman Anda');
        $form = Livewire::test('testimonial-submit', ['token' => $invite->invite_token])
            ->set('name', 'Bu Sri')->set('business', 'Warung Sri')->set('quote', 'Sekarang tutup toko jadi lebih cepat.')->set('consent', true);

        $this->travel(2)->days();
        $this->get($url)->assertOk()->assertSee('Link tidak berlaku')->assertSee('lewat 30 hari')->assertDontSee('Ceritakan pengalaman Anda');
        $form->call('submit')->assertNotFound();
        $this->assertNull($invite->fresh()->submitted_at);
        $this->page('testimonials')->set('filter', 'waiting')->assertSee('Sudah lewat 30 hari, buat link baru')->assertDontSee('Salin link');

        // Undangan baru tetap bisa diisi sampai selesai
        $fresh = Testimonial::invite();
        Livewire::test('testimonial-submit', ['token' => $fresh->invite_token])
            ->set('name', 'Bu Sri')->set('business', 'Warung Sri')->set('quote', 'Sekarang tutup toko jadi lebih cepat.')->set('consent', true)
            ->call('submit')->assertHasNoErrors()->assertSee('Terima kasih!');
        $this->get(route('testimonial.submit', $fresh->invite_token))->assertSee('Link tidak berlaku');
    }

    public function test_daftar_testimoni_dibagi_per_halaman(): void
    {
        foreach (range(1, 21) as $i) {
            $this->feedback(['name' => 'Penulis '.str_pad($i, 2, '0', STR_PAD_LEFT)]);
        }
        $page = $this->page('testimonials')->assertSee('Penulis 21')->assertDontSee('Penulis 01');
        $page->call('setPage', 2)->assertSee('Penulis 01')->assertDontSee('Penulis 21');

        // Isi halaman terakhir habis: kembali ke halaman yang ada isinya
        $page->call('markRead', Testimonial::orderBy('id')->value('id'))->assertSee('Penulis 21')->assertDontSee('Tidak ada testimoni di sini');
        $page->set('filter', 'read')->assertSee('Penulis 01');
    }

    // ---- AD-12: landing, FAQ, iklan ----

    public function test_kata_berwarna_harus_ada_di_judul_baris_dua(): void
    {
        $page = $this->page('landing')->set('hero.title_2', 'Untung jelas.');
        foreach (['Untung jelas', 'untung', 'laris'] as $wrong) {
            $page->set('hero.highlight', $wrong)->call('saveHero')->assertHasErrors('hero.highlight')->assertSee('Tulis satu kata yang ada di judul baris 2');
        }
        foreach (['jelas', ' Untung ', ''] as $right) {
            $page->set('hero.highlight', $right)->call('saveHero')->assertHasNoErrors();
            $this->assertSame(trim($right), Site::get('hero')['highlight']);
        }
    }

    public function test_bagian_tanya_jawab_hilang_kalau_semua_faq_disembunyikan(): void
    {
        $this->get('/')->assertOk()->assertSee('#tanya', false)->assertSee('Tanya Jawab');
        $page = $this->page('faqs')->call('importDefaults')->assertDontSee('Semua pertanyaan disembunyikan');
        Faq::query()->update(['is_active' => false]);
        Auth::guard('admin')->logout();
        $this->get('/')->assertOk()->assertDontSee('#tanya', false)->assertDontSee('id="tanya"', false)->assertDontSee('Tanya Jawab');
        $this->page('faqs')->assertSee('Semua pertanyaan disembunyikan');

        Faq::query()->limit(1)->update(['is_active' => true]);
        $this->get('/')->assertSee('id="tanya"', false);
    }

    public function test_jumlah_toko_penerima_iklan_mengikuti_paket_yang_menayangkannya(): void
    {
        foreach (['gratis', 'gratis', 'lengkap', 'trial'] as $plan) {
            [, $t] = $this->makeUserWithTenant('owner');
            $t->update(['subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => $plan === 'lengkap' ? now()->addMonth() : null]);
        }
        TenantContext::clear();
        $shown = fn () => \App\Models\Tenant::all()->filter(fn ($t) => $t->isActive() && Ads::shouldShow($t))->count();
        $this->assertSame([2, 2], [$this->page('ads')->assertSee('Tayang di toko Paket Gratis')->viewData('audience'), $shown()]);

        Site::put('plans', ['trial_days' => null, 'plans' => ['trial' => ['features' => ['no_ads' => false]]]]);
        $this->assertSame([3, 3], [$this->page('ads')->viewData('audience'), $shown()]);
        Site::put('plans', ['trial_days' => null, 'plans' => ['gratis' => ['features' => ['no_ads' => true]]]]);
        $this->assertSame([0, 0], [$this->page('ads')->assertSee('Tidak tayang di mana pun')->viewData('audience'), $shown()]);
    }
}

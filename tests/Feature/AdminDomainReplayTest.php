<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\SupportTicket;
use App\Support\Announcement;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

/**
 * Aplikasi di-boot dengan ADMIN_DOMAIN terisi (mode produksi menurut SPEC),
 * bukan lewat config() setelah boot seperti AdminDomainTest. Jadi route panel benar-benar terikat domain.
 *
 * Yang diuji: snapshot komponen admin yang diputar ulang ke endpoint Livewire di DOMAIN UTAMA.
 */
class AdminDomainReplayTest extends TestCase
{
    use RefreshDatabase;

    private const PANEL = 'http://admin.tosellba.test';
    private const MAIN = 'http://tosellba.test';

    protected function setUp(): void
    {
        $this->setEnv('ADMIN_DOMAIN', 'admin.tosellba.test');
        parent::setUp();
        config(['app.url' => self::MAIN]);
        // Tes ini memeriksa status 404/200, bukan halaman debug
        config(['app.debug' => false]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->setEnv('ADMIN_DOMAIN', '');
    }

    private function setEnv(string $key, string $value): void
    {
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv("$key=$value");
    }

    private function makeAdmin(): Admin
    {
        return Admin::create(['name' => 'Tim Tosellba', 'email' => 'tim@tosellba.test', 'password' => 'rahasia-sekali-123']);
    }

    /** Ambil snapshot komponen halaman (atribut wire:snapshot pertama) dari HTML. */
    private function snapshotFrom(string $html, string $component): string
    {
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $m);
        foreach ($m[1] as $raw) {
            $json = html_entity_decode($raw, ENT_QUOTES);
            if ((json_decode($json, true)['memo']['name'] ?? null) === $component) {
                return $json;
            }
        }
        $this->fail("Snapshot $component tidak ditemukan di halaman");
    }

    private function becomeGuest(): void
    {
        // Request berikutnya tanpa login apa pun (guard admin & web kosong)
        Auth::guard('admin')->forgetUser();
        Auth::guard('web')->forgetUser();
        $this->app['auth']->forgetGuards();
        Auth::shouldUse('web');
        $this->flushSession();
        TenantContext::clear();
    }

    private function livewire(string $base, string $snapshot, array $calls, array $updates = [])
    {
        return $this->withHeaders(['X-Livewire' => '1'])->postJson($base.EndpointResolver::updatePath(), [
            'components' => [[
                'snapshot' => $snapshot,
                'updates'  => $updates,
                'calls'    => array_map(fn ($c) => ['path' => '', 'method' => $c[0], 'params' => $c[1] ?? []], $calls),
            ]],
        ]);
    }

    public function test_kontrol_route_panel_benar_benar_terikat_domain(): void
    {
        $admin = $this->makeAdmin();

        $this->assertSame('admin.tosellba.test', config('app.admin_domain'));
        // Panel hanya ada di subdomain
        $this->get(self::PANEL.'/masuk')->assertOk()->assertSee('Masuk panel admin');
        $this->get(self::PANEL.'/')->assertRedirect(self::PANEL.'/masuk');
        $this->get(self::MAIN.'/admin')->assertNotFound();
        $this->get(self::MAIN.'/tenants')->assertNotFound();
        $this->get(self::MAIN.'/masuk')->assertOk()->assertDontSee('Masuk panel admin');
        $this->actingAs($admin, 'admin')->get(self::PANEL.'/tenants')->assertOk()->assertSee('Daftar Toko');
    }

    public function test_snapshot_admin_diputar_ulang_di_domain_utama_tanpa_login_melewati_guard_dan_ip_allowlist(): void
    {
        $admin = $this->makeAdmin();
        [, $tenant] = $this->makeUserWithTenant('owner', 'Toko Korban');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(200)]);
        TenantContext::clear();

        // 1. Admin sah membuka halaman detail toko di panel → HTML memuat snapshot bertanda tangan
        $html = $this->actingAs($admin, 'admin')->get(self::PANEL.'/tenants/'.$tenant->id)->assertOk()->getContent();
        $snapshot = $this->snapshotFrom($html, 'admin.tenant-detail');

        // 2. Akun admin dihapus (mis. karyawan keluar), panel dikunci ke IP kantor, tidak ada yang login
        $admin->delete();
        config(['app.admin_allowed_ips' => ['10.0.0.0/24']]);
        $this->becomeGuest();

        // Kontrol: lewat domain panel, snapshot yang sama ditolak (404)
        $this->livewire(self::PANEL, $snapshot, [['suspend']])->assertNotFound();
        $this->assertSame('active', $tenant->fresh()->subscription_status);

        // 3. Snapshot yang sama dikirim ke endpoint Livewire di DOMAIN UTAMA, tanpa login, dari IP luar
        $res = $this->livewire(self::MAIN, $snapshot, [['suspend']]);


        // Yang BENAR: ditolak. Tes ini gagal kalau celahnya ada.
        $this->assertNotSame('suspended', $tenant->fresh()->subscription_status,
            'Toko berhasil disuspend lewat domain utama tanpa login admin (guard super_admin & IP allowlist terlewati)');
    }

    public function test_snapshot_bantuan_admin_dipakai_akun_toko_biasa_di_domain_utama(): void
    {
        $admin = $this->makeAdmin();
        [$victimOwner, $victim] = $this->makeUserWithTenant('owner', 'Toko Korban');
        $ticket = SupportTicket::open($victim, $victimOwner, 'bayar', 'Rahasia: nomor rekening saya 123456789', ['page' => '/beranda']);
        TenantContext::clear();

        $html = $this->actingAs($admin, 'admin')->get(self::PANEL.'/bantuan')->assertOk()->getContent();
        $snapshot = $this->snapshotFrom($html, 'admin.support');

        // Penyerang: akun toko biasa (daftar sendiri), admin sudah tidak login
        $this->becomeGuest();
        [$attacker] = $this->makeUserWithTenant('owner', 'Toko Penyerang');
        TenantContext::clear();

        $res = $this->actingAs($attacker)->livewire(self::MAIN, $snapshot,
            [['select', [$ticket->id]], ['saveAnnouncement']],
            ['announcementText' => 'Transfer biaya langganan ke rekening 999 a.n. Penipu']);

        $this->assertStringNotContainsString('nomor rekening saya', $res->getContent());
        Announcement::forget();

        $this->assertNull(Announcement::current(), 'Akun toko biasa berhasil memasang pengumuman ke semua toko lewat snapshot admin');
    }

    /** Tidak bergantung pada route atau domain: komponen admin sendiri menolak tanpa login admin atau dari IP luar. */
    public function test_komponen_admin_menolak_tanpa_login_dan_dari_ip_luar(): void
    {
        $admin = $this->makeAdmin();
        [, $tenant] = $this->makeUserWithTenant('owner');
        TenantContext::clear();
        $page = \Livewire\Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $tenant->id]);

        config(['app.admin_allowed_ips' => ['10.0.0.0/24']]);
        $page->call('suspend')->assertNotFound();
        config(['app.admin_allowed_ips' => []]);
        $this->becomeGuest();
        $page->call('suspend')->assertNotFound();
        $this->assertSame('trial', $tenant->fresh()->subscription_status);

        // Kontrol: dengan login admin tombolnya tetap bekerja
        \Livewire\Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('suspend')->assertOk();
        $this->assertSame('suspended', $tenant->fresh()->subscription_status);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\Testimonial;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

/**
 * QC panel admin, mode bawaan phpunit (ADMIN_DOMAIN kosong, panel di /admin).
 * Setiap test "bukti_*" LULUS = masalahnya terbukti ada. Test "kontrol_*" LULUS = bagian itu aman.
 */
class AdminQcTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::create(['name' => 'QC Admin', 'email' => 'qc@admin.test', 'password' => 'password-panjang-12']);
    }

    public function test_bukti_perpanjang_trial_menghapus_masa_berbayar(): void
    {
        $admin = $this->admin();
        [, $tenant] = $this->makeUserWithTenant('owner', 'Toko Sudah Bayar');
        $tenant->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'trial_ends_at' => null, 'subscription_ends_at' => now()->addDays(200)])->save();
        TenantContext::clear();

        Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('extendTrial', 14);

        $tenant->refresh();
        fwrite(STDERR, "\n[perpanjang trial toko berbayar] paket: {$tenant->subscription_plan} | langganan sampai: ".var_export($tenant->subscription_ends_at?->toDateString(), true)." | trial sampai: {$tenant->trial_ends_at->toDateString()}\n");
        $this->assertSame('trial', $tenant->subscription_plan);
        $this->assertNull($tenant->subscription_ends_at);
        $this->assertTrue($tenant->trial_ends_at->lt(now()->addDays(15)));
    }

    public function test_bukti_jumlah_hari_perpanjang_trial_bisa_diisi_bebas_dari_browser(): void
    {
        $admin = $this->admin();
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['trial_ends_at' => now()->addDays(5)])->save();
        TenantContext::clear();

        Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('extendTrial', -30);
        $tenant->refresh();
        fwrite(STDERR, "\n[extendTrial(-30)] trial sampai: {$tenant->trial_ends_at->toDateString()} (hari ini ".now()->toDateString().")\n");
        $this->assertTrue($tenant->trial_ends_at->isPast());

        Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('extendTrial', 36500);
        fwrite(STDERR, "[extendTrial(36500)] trial sampai: {$tenant->refresh()->trial_ends_at->toDateString()}\n");
        $this->assertTrue($tenant->trial_ends_at->gt(now()->addYears(90)));
    }

    public function test_bukti_angka_dashboard_dobel_dan_mrr_menghitung_toko_yang_tidak_bayar(): void
    {
        $admin = $this->admin();
        // 1 toko trial yang sudah habis, 1 toko trial yang disuspend, 1 toko "demo" (Lengkap tanpa tanggal, tidak pernah bayar)
        [, $a] = $this->makeUserWithTenant('owner', 'Trial Habis');
        $a->forceFill(['subscription_status' => 'expired', 'trial_ends_at' => now()->subDays(3)])->save();
        [, $b] = $this->makeUserWithTenant('owner', 'Trial Disuspend');
        $b->forceFill(['subscription_status' => Tenant::SUSPENDED, 'trial_ends_at' => now()->addDays(5)])->save();
        [, $c] = $this->makeUserWithTenant('owner', 'Toko Demo');
        $c->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'trial_ends_at' => null, 'subscription_ends_at' => null])->save();
        TenantContext::clear();

        $d = Livewire::actingAs($admin, 'admin')->test('admin.dashboard');
        $row = ['total' => $d->viewData('tenants')->count(), 'active' => $d->viewData('active'), 'expired' => $d->viewData('expired'),
            'trial' => $d->viewData('trial'), 'free' => $d->viewData('free'), 'paying' => $d->viewData('paying'), 'mrr' => $d->viewData('mrr')];
        fwrite(STDERR, "\n[dashboard, 3 toko, 0 pembayaran] ".json_encode($row)."\n");

        $this->assertSame(3, $row['total']);
        $this->assertSame(2, $row['trial']);
        $this->assertSame(2, $row['expired']);                       // dua toko yang sama dihitung lagi
        $this->assertGreaterThan($row['total'], $row['paying'] + $row['trial'] + $row['free'] + $row['expired']);
        $this->assertSame(1, $row['paying']);
        $this->assertGreaterThan(0, $row['mrr']);                    // padahal tidak ada satu pun pembayaran

        $list = Livewire::actingAs($admin, 'admin')->test('admin.tenants')->set('filter', 'trial');
        fwrite(STDERR, "[daftar toko saring 'trial'] html memuat 'Trial Habis': ".(str_contains($list->html(), 'Trial Habis') ? 'YA' : 'TIDAK')."\n");
    }

    public function test_bukti_teks_objek_log_lebih_panjang_dari_kolom_120(): void
    {
        $admin = $this->admin();
        $text = str_pad('Server sedang dirawat malam ini, kasir tetap bisa dipakai tanpa internet. ', 150, 'x');

        Livewire::actingAs($admin, 'admin')->test('admin.support')
            ->set('announcementText', $text)->set('announcementFor', '1h')->call('saveAnnouncement')->assertHasNoErrors();

        $log = AdminActivityLog::where('action', 'announcement.set')->first();
        fwrite(STDERR, "\n[log pengumuman] panjang subject yang dikirim ke kolom varchar(120): ".mb_strlen($log->subject)."\n");
        $this->assertGreaterThan(120, mb_strlen($log->subject));
    }

    public function test_bukti_kotak_masuk_bantuan_hanya_100_laporan_terbaru(): void
    {
        $admin = $this->admin();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        foreach (range(1, 105) as $i) {
            $t = SupportTicket::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'category' => 'bug', 'subject' => "Laporan $i", 'status' => 'open']);
            $t->forceFill(['created_at' => now()->subDays(200 - $i), 'updated_at' => now()->subDays(200 - $i)])->saveQuietly();
        }
        TenantContext::clear();

        $c = Livewire::actingAs($admin, 'admin')->test('admin.support')->set('status', 'open');
        $shown = $c->viewData('tickets');
        $open = SupportTicket::withoutGlobalScope('tenant')->where('status', 'open')->count();
        fwrite(STDERR, "\n[bantuan] belum dibalas di database: $open | yang tampil: ".$shown->count().' | laporan tertua (Laporan 1) tampil: '.($shown->contains('subject', 'Laporan 1') ? 'YA' : 'TIDAK')."\n");
        $this->assertSame(105, $open);
        $this->assertCount(100, $shown);
        $this->assertFalse($shown->contains('subject', 'Laporan 1'));
    }

    public function test_bukti_log_request_lambat_menyimpan_token_link(): void
    {
        $log = sys_get_temp_dir().'/qc-slow-'.uniqid().'.log';
        config(['logging.channels.slow' => ['driver' => 'single', 'path' => $log, 'level' => 'info'], 'logging.slow_request_ms' => 0]);
        $t = Testimonial::invite();

        $this->get('/testimoni/'.$t->invite_token)->assertOk();
        $this->get('/reset-password/TOKEN-RAHASIA-RESET?email=a@b.test');

        $content = (string) @file_get_contents($log);
        @unlink($log);
        fwrite(STDERR, "\n[slow log] token undangan tertulis: ".(str_contains($content, $t->invite_token) ? 'YA' : 'TIDAK').' | token reset sandi tertulis: '.(str_contains($content, 'TOKEN-RAHASIA-RESET') ? 'YA' : 'TIDAK')."\n");
        $this->assertStringContainsString($t->invite_token, $content);
    }

    public function test_bukti_trusted_proxies_bintang_membuat_batas_ip_admin_bisa_dipalsukan(): void
    {
        $this->admin();
        config(['app.admin_allowed_ips' => ['10.0.0.0/24']]);

        $before = $this->get('/admin/masuk', ['X-Forwarded-For' => '10.0.0.5'])->getStatusCode();
        TrustProxies::at('*');
        try {
            $after = $this->get('/admin/masuk', ['X-Forwarded-For' => '10.0.0.5'])->getStatusCode();
        } finally {
            TrustProxies::flushState();
        }
        fwrite(STDERR, "\n[batas IP 10.0.0.0/24, pengunjung 127.0.0.1 kirim X-Forwarded-For: 10.0.0.5] tanpa trust: $before | TRUSTED_PROXIES=*: $after\n");
        $this->assertSame(404, $before);
        $this->assertSame(200, $after);
    }

    public function test_bukti_sesi_admin_tetap_hidup_setelah_sandi_diganti(): void
    {
        $admin = $this->admin();
        $key = Auth::guard('admin')->getName();

        $this->withSession([$key => $admin->id])->get('/admin')->assertOk();
        $admin->forceFill(['password' => 'sandi-baru-yang-lain-99'])->save();   // sama seperti admin:create untuk email yang sudah ada
        $this->app['auth']->forgetGuards();
        $status = $this->withSession([$key => $admin->id])->get('/admin')->getStatusCode();
        fwrite(STDERR, "\n[sesi admin lama setelah sandi diganti] status /admin: $status\n");
        $this->assertSame(200, $status);
    }

    public function test_kontrol_id_toko_bukan_angka_tidak_500(): void
    {
        $admin = $this->admin();
        $s = $this->actingAs($admin, 'admin')->get('/admin/tenants/abc')->getStatusCode();
        $s2 = $this->actingAs($admin, 'admin')->get('/admin/pendaftar/abc')->getStatusCode();
        fwrite(STDERR, "\n[/admin/tenants/abc] $s | [/admin/pendaftar/abc] $s2\n");
        $this->assertLessThan(500, $s);
        $this->assertLessThan(500, $s2);
    }

    public function test_kontrol_mode_prefix_snapshot_admin_ditolak_untuk_tamu(): void
    {
        $admin = $this->admin();
        [, $tenant] = $this->makeUserWithTenant('owner', 'Toko Korban');
        TenantContext::clear();

        $html = $this->actingAs($admin, 'admin')->get('/admin/tenants/'.$tenant->id)->assertOk()->getContent();
        preg_match_all('/wire:snapshot="([^"]+)"/', $html, $m);
        $snapshot = null;
        foreach ($m[1] as $raw) {
            $json = html_entity_decode($raw, ENT_QUOTES);
            if ((json_decode($json, true)['memo']['name'] ?? null) === 'admin.tenant-detail') {
                $snapshot = $json;
            }
        }
        $this->assertNotNull($snapshot);

        Auth::guard('admin')->forgetUser();
        $this->app['auth']->forgetGuards();
        Auth::shouldUse('web');
        $this->flushSession();

        $res = $this->withHeaders(['X-Livewire' => '1'])->postJson(EndpointResolver::updatePath(), ['components' => [[
            'snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'suspend', 'params' => []]],
        ]]]);
        fwrite(STDERR, "\n[mode /admin, replay tamu] status: ".$res->getStatusCode().' | status toko: '.$tenant->refresh()->subscription_status."\n");
        $this->assertNotSame(Tenant::SUSPENDED, $tenant->subscription_status);
    }
}

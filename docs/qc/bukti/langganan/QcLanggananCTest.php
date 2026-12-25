<?php

namespace Tests\Qc;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\TrialEndingSoon;
use App\Services\PaymentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * QC paket & langganan — batch C (konfirmasi hal-hal yang sebelumnya baru ditelusuri).
 * Test bertanda "MASALAH" LULUS = perilaku bermasalah itu MASIH ADA.
 * Test bertanda "OK" LULUS = perilaku sudah benar.
 */
class QcLanggananCTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();
        config([
            'services.payments.demo_enabled' => false,
            'services.midtrans.enabled' => false,
            'services.duitku.enabled' => false,
            'services.qiospay.enabled' => false,
        ]);
    }

    private function useQiospay(): void
    {
        config(['services.qiospay.enabled' => true, 'services.qiospay.api_key' => 'qp_test_x',
            'services.qiospay.webhook_secret' => 'whsec_test_x', 'services.qiospay.base_url' => 'https://my.qiospay.com']);
    }

    /** Gateway QiosPay palsu: POST = tagihan baru; GET = status menurut $statusOf[reference] (bawaan pending). */
    private function fakeQiospay(array &$statusOf): void
    {
        $n = 0;
        Http::fake(function ($request) use (&$n, &$statusOf) {
            if ($request->method() === 'POST') {
                $n++;

                return Http::response(['data' => ['id' => 'inv_'.$n, 'pay_url' => 'https://my.qiospay.com/pay/inv_'.$n, 'status' => 'pending']]);
            }
            $ref = basename(parse_url($request->url(), PHP_URL_PATH));
            $p = Payment::withoutGlobalScopes()->where('reference', $ref)->firstOrFail();

            return Http::response(['data' => ['ref_id' => $p->order_id, 'amount' => $p->amount, 'status' => $statusOf[$ref] ?? 'pending']]);
        });
    }

    /** C1 (MASALAH). QiosPay: tagihan lama ternyata sudah lunas → halaman checkout diam-diam membuat tagihan BARU. */
    public function test_C1_qiospay_tagihan_lama_sudah_lunas_malah_dibuat_tagihan_baru(): void
    {
        $this->useQiospay();
        $status = [];
        $this->fakeQiospay($status);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
        $first = Payment::firstOrFail();
        $this->assertSame(['pending', 'inv_1'], [$first->status, $first->reference]);

        // Pemilik sudah scan & bayar; callback belum sampai. Ia membuka lagi "Bayar Paket" (tombol kembali / tab lain).
        $status['inv_1'] = 'paid';
        $res = $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();

        $this->assertSame('paid', $first->fresh()->status, 'tagihan pertama tersinkron lunas');
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
        $this->assertSame(2, Payment::withoutGlobalScopes()->count(), 'tagihan kedua dibuat');
        $second = Payment::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame(['pending', 'inv_2'], [$second->status, $second->reference]);
        $res->assertSee($second->order_id)
            ->assertSee('https://my.qiospay.com/pay/inv_2', false)   // tombol bayar untuk tagihan baru
            ->assertDontSee('Pembayaran berhasil')
            ->assertDontSee('Melanjutkan tagihan');
    }

    /** C2 (OK). Kasir & admin tidak bisa membuka halaman penagihan; tidak ada tagihan yang terbuat. */
    public function test_C2_kasir_dan_admin_ditolak_di_halaman_penagihan(): void
    {
        config(['services.payments.demo_enabled' => true]);
        [, $tenant] = $this->makeUserWithTenant('owner');
        foreach (['kasir', 'admin'] as $role) {
            $u = User::create(['name' => 'Staf '.$role, 'email' => $role.'@qc.test', 'password' => 'password']);
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => $role]);
            $u->forceFill(['current_tenant_id' => $tenant->id])->save();
            foreach (['/billing/checkout?plan=lengkap', '/lainnya/riwayat-bayar', '/lainnya/paket', '/paket-habis/unduh', '/billing/selesai?order_id=X'] as $url) {
                TenantContext::clear();
                $this->actingAs($u)->get($url)->assertForbidden();
            }
        }
        $this->assertSame(0, Payment::withoutGlobalScopes()->count());
    }

    /** C3 (MASALAH, kecil). QR QiosPay yang kedaluwarsa tampil sebagai "Gagal", bukan "Kedaluwarsa", di Riwayat Pembayaran. */
    public function test_C3_qris_qiospay_kedaluwarsa_ditulis_gagal(): void
    {
        $this->useQiospay();
        $status = [];
        $this->fakeQiospay($status);
        [$owner] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
        $p = Payment::firstOrFail();
        $status['inv_1'] = 'expired';
        $this->actingAs($owner)->get('/billing/selesai?order_id='.$p->order_id)->assertOk();
        $this->assertSame(['failed', 'expired'], [$p->fresh()->status, $p->fresh()->gateway_status]);
        $this->assertFalse($p->fresh()->isExpired(), 'model menganggapnya bukan kedaluwarsa');

        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertOk()->assertSee('Gagal')->assertDontSee('Kedaluwarsa');
    }

    /**
     * C4 (MASALAH kalau Duitku asli memakai rumus pustaka resminya). Rumus tanda tangan aplikasi ≠ rumus di
     * pustaka resmi duitkupg/duitku-php (Duitku/Pop.php): createInvoice = sha256(merchantCode+timestamp+apiKey),
     * callback = md5(merchantCode+amount+merchantOrderId+apiKey), cek status = md5(merchantCode+merchantOrderId+apiKey).
     */
    public function test_C4_rumus_tanda_tangan_duitku_berbeda_dari_pustaka_resmi(): void
    {
        config(['services.duitku.enabled' => true, 'services.duitku.merchant_code' => 'DS12345', 'services.duitku.api_key' => 'duitku-key', 'services.duitku.sandbox' => true]);
        Http::fake([
            'api-sandbox.duitku.com/*' => Http::response(['statusCode' => '00', 'reference' => 'R1', 'paymentUrl' => 'https://sandbox.duitku.com/x']),
            'sandbox.duitku.com/*'     => Http::response(['statusCode' => '01', 'amount' => '35000']),
        ]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
        $p = Payment::firstOrFail();
        $this->assertSame(['duitku', 'pending'], [$p->gateway, $p->status]);

        // 1) Header createInvoice yang dikirim aplikasi bukan sha256 polos seperti pustaka resmi
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/merchant/createInvoice')) {
                return false;
            }
            $ts = $request->header('x-duitku-timestamp')[0];
            $sig = $request->header('x-duitku-signature')[0];

            return $sig === hash_hmac('sha256', 'DS12345'.$ts, 'duitku-key')
                && $sig !== hash('sha256', 'DS12345'.$ts.'duitku-key');
        });

        // 2) Callback lunas yang ditandatangani dengan rumus pustaka resmi (md5) DITOLAK aplikasi
        $official = md5('DS12345'.$p->amount.$p->order_id.'duitku-key');
        $this->post('/billing/duitku/callback', [
            'merchantCode' => 'DS12345', 'amount' => (string) $p->amount, 'merchantOrderId' => $p->order_id,
            'resultCode' => '00', 'reference' => 'R1', 'paymentCode' => 'SP', 'signature' => $official,
        ])->assertStatus(403);
        $this->assertSame('pending', $p->fresh()->status);
        $this->assertSame('trial', $tenant->fresh()->subscription_plan);

        // 3) Cek status: tanda tangan yang dikirim juga bukan md5 pustaka resmi
        $this->actingAs($owner)->get('/billing/selesai?merchantOrderId='.$p->order_id)->assertOk();
        Http::assertSent(function ($request) use ($p) {
            if (! str_contains($request->url(), 'transactionStatus')) {
                return false;
            }

            return $request['signature'] === hash_hmac('sha256', 'DS12345'.$p->order_id, 'duitku-key')
                && $request['signature'] !== md5('DS12345'.$p->order_id.'duitku-key');
        });
    }

    /** C5 (MASALAH, kecil). Toko trial yang disuspend tetap dikirimi email "trial segera berakhir". */
    public function test_C5_toko_disuspend_tetap_dapat_pengingat_trial(): void
    {
        Notification::fake();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_status' => 'suspended', 'trial_ends_at' => now()->addDays(3)])->save();
        TenantContext::clear();

        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentTo($owner, TrialEndingSoon::class);
    }

    /** C6. Jalan memutar saat outlet aktif terkunci: halaman yang memakai layout aplikasi masih menampilkan outlet lain. */
    public function test_C6_jalan_memutar_pindah_outlet_saat_terkunci(): void
    {
        [$owner, $pusat] = $this->makeUserWithTenant('owner', 'Pusat Aktif Jaya');
        $pusat->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)])->save();
        $cabang = Tenant::create(['name' => 'Cabang Habis', 'slug' => 'cabang-habis-c6', 'owner_user_id' => $owner->id, 'parent_id' => $pusat->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $cabang->id])->save();
        TenantContext::clear();

        $this->actingAs($owner)->get('/paket-habis')->assertOk()->assertDontSee('Pusat Aktif Jaya');
        $riwayat = $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertOk();
        $bantuan = $this->actingAs($owner)->get('/bantuan')->assertOk();
        fwrite(STDERR, "\n[C6] riwayat-bayar menampilkan outlet lain: ".(str_contains($riwayat->getContent(), 'Pusat Aktif Jaya') ? 'YA' : 'TIDAK')
            .' | bantuan menampilkan outlet lain: '.(str_contains($bantuan->getContent(), 'Pusat Aktif Jaya') ? 'YA' : 'TIDAK')."\n");
        $this->assertTrue(true);
    }

    /** C7 (MASALAH, kecil). Perintah dijalankan dua kali di hari yang sama → pengingat perpanjang terkirim dua kali. */
    public function test_C7_pengingat_terkirim_dobel_kalau_cron_jalan_dua_kali(): void
    {
        Notification::fake();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(7)])->save();
        TenantContext::clear();

        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentToTimes($owner, SubscriptionEndingSoon::class, 2);
    }

    /** C9 (MASALAH, kecil). Gateway menolak membuat tagihan: pesan khususnya tidak tampil, dan tiap "Coba lagi" menambah baris "Gagal". */
    public function test_C9_gagal_buat_tagihan_pesannya_umum_dan_riwayat_menumpuk(): void
    {
        config(['services.midtrans.enabled' => true, 'services.midtrans.server_key' => 'SB-Mid-server-test', 'services.midtrans.is_production' => false]);
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['error_messages' => ['down']], 503)]);
        [$owner] = $this->makeUserWithTenant('owner');

        foreach ([1, 2, 3] as $i) {
            $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertStatus(502)
                ->assertSee('Layanan sedang bermasalah')
                ->assertDontSee('Halaman pembayaran belum bisa dibuka');
        }
        $this->assertSame(3, Payment::where('status', 'failed')->count());
    }

    /** C8 (kurang pas). Bayar saat trial masih 10 hari: sisa trial hangus, masa aktif = 30 hari dari hari bayar. */
    public function test_C8_sisa_trial_hangus_saat_bayar_lebih_awal(): void
    {
        config(['services.payments.demo_enabled' => true]);
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['trial_ends_at' => now()->addDays(10)])->save();

        $service = app(PaymentService::class);
        $service->markPaid($service->createCheckout($tenant->fresh(), 'lengkap'));

        $ends = $tenant->fresh()->subscription_ends_at;
        $this->assertTrue($ends->between(now()->addDays(29), now()->addDays(31)), 'berakhir ~30 hari dari sekarang, bukan 40');
        $this->assertNull($tenant->fresh()->trial_ends_at);
    }
}

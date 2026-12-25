<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Providers\AppServiceProvider;
use App\Services\PaymentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Uang langganan & keamanan: temuan QC PL-4, 5, 8, 9, 10, 14, 15, AD-7, AD-8. (UM-2: TrustedProxiesEnvTest) */
class LanggananAmanTest extends TestCase
{
    use RefreshDatabase;

    /** Jawaban API status gateway: 'paid' | 'pending' | 'expired' | 'down' */
    private string $remote = 'pending';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();   // harga Paket Lengkap Rp 35.000
        $this->useGateway('demo');
    }

    private function useGateway(string $gateway): void
    {
        config([
            'services.payments.demo_enabled' => $gateway === 'demo',
            'services.midtrans.enabled' => $gateway === 'midtrans', 'services.midtrans.server_key' => 'SB-key', 'services.midtrans.is_production' => false,
            'services.duitku.enabled' => $gateway === 'duitku', 'services.duitku.merchant_code' => 'D1', 'services.duitku.api_key' => 'dk', 'services.duitku.sandbox' => true,
            'services.qiospay.enabled' => $gateway === 'qiospay', 'services.qiospay.api_key' => 'qp', 'services.qiospay.webhook_secret' => 'whsec_x', 'services.qiospay.base_url' => 'https://my.qiospay.com',
        ]);
    }

    private function fakeGateways(): void
    {
        $n = 0;
        Http::fake(function ($request) use (&$n) {
            $url = $request->url();
            if (str_contains($url, 'snap/v1')) {
                return Http::response(['token' => 't'.++$n, 'redirect_url' => 'https://x.test/snap'.$n]);
            }
            if (str_contains($url, 'createInvoice')) {
                return Http::response(['statusCode' => '00', 'reference' => 'R'.++$n, 'paymentUrl' => 'https://x.test/duitku'.$n]);
            }
            if (str_ends_with($url, '/v1/invoices')) {
                return Http::response(['data' => ['id' => 'inv_'.++$n, 'pay_url' => 'https://x.test/qios'.$n, 'status' => 'pending']]);
            }
            if ($this->remote === 'down') {
                throw new ConnectionException('timeout');
            }
            $p = Payment::withoutGlobalScopes()->where('reference', basename($url))->first() ?? Payment::withoutGlobalScopes()->latest('id')->first();

            return match ($p->gateway) {
                'qiospay'  => Http::response(['data' => ['ref_id' => $p->order_id, 'amount' => $p->amount, 'status' => $this->remote]]),
                'duitku'   => Http::response(['amount' => (string) $p->amount, 'statusCode' => ['paid' => '00', 'pending' => '01', 'expired' => '02'][$this->remote]]),
                'midtrans' => Http::response(['gross_amount' => $p->amount.'.00', 'transaction_status' => ['paid' => 'settlement', 'pending' => 'pending', 'expired' => 'expire'][$this->remote]]),
            };
        });
    }

    private function voucher(array $attrs = []): Voucher
    {
        return Voucher::create($attrs + ['code' => 'HEMAT50', 'type' => 'percent', 'value' => 50]);
    }

    private function service(): PaymentService
    {
        return app(PaymentService::class);
    }

    // ---- Voucher (PL-4, PL-5) ----

    public function test_link_voucher_dibuka_dua_kali_memakai_tagihan_yang_sama(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->voucher(['max_uses' => 1]);

        foreach ([1, 2] as $_) {
            $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')->assertOk()->assertSee('Rp 17.500');
        }

        $this->assertSame(1, Payment::count());
    }

    public function test_pasang_lepas_pasang_voucher_tidak_menambah_tagihan_berdiskon(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $v = $this->voucher();

        $c = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])
            ->set('code', 'HEMAT50')->call('applyVoucher');
        $discounted = $c->get('payment')->id;
        $c->call('removeVoucher')->set('code', 'HEMAT50')->call('applyVoucher')->assertHasNoErrors();

        $this->assertSame($discounted, $c->get('payment')->id);
        $this->assertSame(1, Payment::where('voucher_id', $v->id)->count());
        $this->assertSame([$discounted], Payment::where('status', 'pending')->pluck('id')->all());
    }

    public function test_link_voucher_mengganti_tagihan_biasa_yang_masih_menunggu(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->voucher();
        $plain = $this->service()->createCheckout($tenant, 'lengkap');

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')->assertOk();

        $this->assertSame('cancelled', $plain->fresh()->status);
        $this->assertSame([17500], Payment::where('status', 'pending')->pluck('amount')->all());
    }

    public function test_kuota_dan_sekali_per_akun_menghitung_tagihan_yang_belum_dibayar(): void
    {
        [$ownerA, $a] = $this->makeUserWithTenant('owner');
        [$ownerB, $b] = $this->makeUserWithTenant('owner');
        $branch = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-y', 'owner_user_id' => $ownerA->id, 'parent_id' => $a->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);
        $v = $this->voucher(['max_uses' => 1]);
        $open = $this->voucher(['code' => 'BEBAS']);
        $bill = $this->service()->createCheckout($a, 'lengkap', $v);
        $this->service()->createCheckout($a, 'lengkap', $open);

        // Usaha lain milik akun yang sama
        try {
            $this->service()->createCheckout($branch, 'lengkap', $open);
            $this->fail('Voucher sekali per akun lolos lewat cabang.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('usaha Anda yang lain', $e->getMessage());
        }

        // Pemilik lain: kuota sedang dipakai. Halaman tetap terbuka dengan harga biasa dan alasannya
        TenantContext::set($b, 'owner');
        $this->actingAs($ownerB)->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')
            ->assertOk()->assertSee('Kuota voucher ini sedang dipakai')->assertSee('Rp 35.000')->assertDontSee('Rp 17.500');

        // Batas bayar lewat → jatahnya kembali. Yang lunas tetap menghabiskan kuota
        $this->travel(25)->hours();
        $second = $this->service()->createCheckout($b, 'lengkap', $v);
        $this->assertSame(17500, $second->amount);
        $this->service()->markPaid($second);
        $this->assertSame('used_up', $v->fresh()->state());
        $this->assertNotSame($bill->id, $second->id);
    }

    public function test_voucher_pelanggan_baru_tidak_ditawarkan_lagi_setelah_ada_pembayaran(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $branch = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-z', 'owner_user_id' => $owner->id, 'parent_id' => $tenant->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);
        $promo = $this->service()->createCheckout($branch, 'lengkap', $this->voucher(['new_only' => true]));
        $plain = $this->service()->createCheckout($tenant, 'lengkap');

        $this->service()->markPaid($plain);

        $this->assertSame('cancelled', Payment::withoutGlobalScopes()->find($promo->id)->status);
    }

    public function test_gateway_gagal_tidak_menyandera_voucher(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $this->useGateway('qiospay');
        $v = $this->voucher(['max_uses' => 1]);
        $down = true;
        Http::fake(function () use (&$down) {
            return $down ? Http::response([], 500) : Http::response(['data' => ['id' => 'inv_9', 'pay_url' => 'https://x.test/9']]);
        });

        try {
            $this->service()->createCheckout($tenant, 'lengkap', $v);
            $this->fail('Seharusnya 502.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
        $down = false;
        $this->assertSame('pending', $this->service()->createCheckout($tenant, 'lengkap', $v)->status);
    }

    public function test_qr_qiospay_bervoucher_yang_kedaluwarsa_dibuatkan_baru(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $this->useGateway('qiospay');
        $this->fakeGateways();
        $v = $this->voucher();
        $first = $this->service()->createCheckout($tenant, 'lengkap', $v);

        $this->remote = 'expired';
        $second = $this->service()->createCheckout($tenant, 'lengkap', $v);

        $this->assertSame(['failed', 'pending'], [$first->fresh()->status, $second->status]);
        $this->assertNotSame($first->id, $second->id);
    }

    // ---- Webhook & cek status (PL-8, PL-9, PL-10, PL-15) ----

    public function test_webhook_ditolak_kalau_kunci_kosong(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $make = fn (string $gateway) => Payment::create(['tenant_id' => $tenant->id, 'order_id' => 'ORD-'.$gateway, 'plan' => 'lengkap',
            'amount' => 35000, 'discount' => 0, 'days' => 30, 'status' => 'failed', 'gateway' => $gateway]);
        [$m, $d] = [$make('midtrans'), $make('duitku')];
        config(['services.midtrans.enabled' => true, 'services.midtrans.server_key' => '', 'services.duitku.enabled' => true, 'services.duitku.api_key' => '']);

        $midtrans = ['order_id' => $m->order_id, 'status_code' => '200', 'gross_amount' => '35000.00', 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $m->order_id.'20035000.00')];
        $duitku = ['merchantCode' => 'D1', 'amount' => '35000', 'merchantOrderId' => $d->order_id, 'resultCode' => '00',
            'signature' => hash_hmac('sha256', 'D135000'.$d->order_id, '')];

        $this->postJson('/billing/midtrans/notification', $midtrans)->assertNotFound();
        $this->post('/billing/duitku/callback', $duitku)->assertNotFound();
        $this->assertNull($this->service()->handleNotification($midtrans));
        $this->assertNull($this->service()->handleDuitkuCallback($duitku));
        $this->assertSame(['failed', 'failed'], [$m->fresh()->status, $d->fresh()->status]);
    }

    public function test_status_gateway_tidak_menjawab_halaman_tetap_menunggu_dan_tagihan_tidak_ditutup(): void
    {
        foreach (['midtrans' => 'order_id', 'duitku' => 'merchantOrderId', 'qiospay' => 'order_id'] as $gateway => $param) {
            $this->useGateway($gateway);
            $this->fakeGateways();
            $this->remote = 'pending';
            [$owner, $tenant] = $this->makeUserWithTenant('owner');
            $payment = $this->service()->createCheckout($tenant, 'lengkap');

            $this->remote = 'down';
            $this->actingAs($owner)->get("/billing/selesai?$param=".$payment->order_id)->assertOk();

            // Lewat batas bayar, tapi gateway masih mati: bisa saja sudah dibayar, jadi jangan ditutup dulu
            $this->travel(25)->hours();
            $this->artisan('payments:sync')->assertSuccessful();
            $this->assertSame('pending', $payment->fresh()->status, $gateway);

            $this->remote = 'paid';
            $this->artisan('payments:sync')->assertSuccessful();
            $this->assertSame('paid', $payment->fresh()->status, $gateway);
            $this->travelBack();
        }
    }

    public function test_gateway_mati_terus_akhirnya_tagihan_ditutup(): void
    {
        $this->useGateway('midtrans');
        $this->fakeGateways();
        [, $tenant] = $this->makeUserWithTenant('owner');
        $payment = $this->service()->createCheckout($tenant, 'lengkap');

        $this->remote = 'down';
        $this->travel(73)->hours();
        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_ganti_gateway_tidak_menelantarkan_tagihan_lama(): void
    {
        $this->fakeGateways();
        [, $a] = $this->makeUserWithTenant('owner');
        $this->useGateway('duitku');
        $viaCallback = $this->service()->createCheckout($a, 'lengkap');
        [, $b] = $this->makeUserWithTenant('owner');
        $this->useGateway('midtrans');
        $viaSync = $this->service()->createCheckout($b, 'lengkap');

        $this->useGateway('qiospay');
        TenantContext::clear();
        $this->post('/billing/duitku/callback', ['merchantCode' => 'D1', 'amount' => '35000', 'merchantOrderId' => $viaCallback->order_id,
            'resultCode' => '00', 'signature' => hash_hmac('sha256', 'D135000'.$viaCallback->order_id, 'dk')])->assertOk();
        $this->remote = 'paid';
        $this->travel(5)->minutes();
        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame(['paid', 'paid'], [$viaCallback->fresh()->status, $viaSync->fresh()->status]);
        $this->assertSame('lengkap', $b->fresh()->subscription_plan);
    }

    public function test_checkout_dibuka_lagi_setelah_lunas_di_qiospay_menuju_halaman_status(): void
    {
        $this->useGateway('qiospay');
        $this->fakeGateways();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = $this->service()->createCheckout($tenant, 'lengkap');

        $this->remote = 'paid';
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')
            ->assertRedirect(route('billing.finish', ['order_id' => $payment->order_id]));

        $this->assertSame(1, Payment::withoutGlobalScopes()->count());
        $this->assertSame('paid', $payment->fresh()->status);
    }

    // ---- Pengaturan server (PL-14, AD-7, AD-8) ----

    public function test_mode_demo_selalu_mati_di_produksi(): void
    {
        $old = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null, $_ENV['PAYMENT_DEMO_ENABLED'] ?? null, $_SERVER['PAYMENT_DEMO_ENABLED'] ?? null];
        $demo = function (string $env) {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $env;
            $_ENV['PAYMENT_DEMO_ENABLED'] = $_SERVER['PAYMENT_DEMO_ENABLED'] = 'true';

            return (require base_path('config/services.php'))['payments']['demo_enabled'];
        };
        try {
            $this->assertTrue($demo('local'));
            $this->assertFalse($demo('production'));
        } finally {
            [$_ENV['APP_ENV'], $_SERVER['APP_ENV'], $_ENV['PAYMENT_DEMO_ENABLED'], $_SERVER['PAYMENT_DEMO_ENABLED']] = $old;
            foreach (['APP_ENV', 'PAYMENT_DEMO_ENABLED'] as $k) {
                if ($_ENV[$k] === null) unset($_ENV[$k]);
                if ($_SERVER[$k] === null) unset($_SERVER[$k]);
            }
        }
    }

    public function test_seeder_menolak_di_produksi(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->app->make(\Database\Seeders\DatabaseSeeder::class)->run();
            $this->fail('Seeder seharusnya menolak.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('admin:create', $e->getMessage());
        } finally {
            $this->app['env'] = 'testing';
        }
        $this->assertSame(0, Admin::count());
    }

    public function test_akun_demo_di_luar_komputer_lokal_bersandi_acak(): void
    {
        $this->app['env'] = 'staging';
        try {
            $this->artisan('demo:create', ['--days' => 2])->assertSuccessful();
        } finally {
            $this->app['env'] = 'testing';
        }
        $user = \App\Models\User::where('email', \Database\Seeders\DemoAccountSeeder::OWNER)->firstOrFail();
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('password', $user->password));
    }

    public function test_proxy_bintang_diabaikan_sehingga_ip_tidak_bisa_dipalsukan(): void
    {
        config(['app.admin_allowed_ips' => ['10.0.0.0/24']]);
        $status = fn () => $this->get('/admin/masuk', ['X-Forwarded-For' => '10.0.0.5'])->getStatusCode();
        try {
            foreach (['*', '**', '0.0.0.0/0', '::/0', 'REMOTE_ADDR', 'ngawur'] as $open) {
                AppServiceProvider::trustProxies([$open]);
                $this->assertSame(404, $status(), $open);
            }
            AppServiceProvider::trustProxies(['*', '127.0.0.0/8']);   // proxy yang jelas tetap dipakai
            $this->assertSame(200, $status());
        } finally {
            TrustProxies::flushState();
        }
    }
}

<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Langganan dibayar lewat QiosPay (QRIS + kode unik) + callback bertanda tangan. */
class QiospayPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'qp_test_abc123';
    private const SECRET = 'whsec_test_rahasia';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.qiospay.enabled' => true,
            'services.qiospay.api_key' => self::KEY,
            'services.qiospay.webhook_secret' => self::SECRET,
            'services.qiospay.base_url' => 'https://my.qiospay.com',
            'services.duitku.enabled' => true,   // QiosPay tetap diutamakan
            'services.midtrans.enabled' => false,
            'services.payments.demo_enabled' => false,
        ]);
    }

    private function invoice(Payment|array $p, string $status = 'pending', array $extra = []): array
    {
        [$ref, $amount] = $p instanceof Payment ? [$p->order_id, $p->amount] : $p;

        return $extra + ['id' => 'inv_9f1c', 'ref_id' => $ref, 'status' => $status, 'amount' => $amount, 'unique_code' => 123,
            'total_amount' => $amount + 123, 'pay_url' => 'https://my.qiospay.com/pay/inv_9f1c', 'expires_at' => now()->addHour()->toIso8601String()];
    }

    private function checkout(): array
    {
        Http::fake(['my.qiospay.com/v1/invoices' => fn ($r) => Http::response(['data' => $this->invoice([$r['ref_id'], $r['amount']])], 201)]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        return [$owner, $tenant, $payment];
    }

    private function sendCallback(array $event, ?string $secret = null, ?int $t = null): TestResponse
    {
        $body = json_encode($event);
        $t ??= time();
        $sig = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secret ?? self::SECRET);

        return $this->call('POST', '/billing/qiospay/callback', [], [], [], ['HTTP_X_QIOSPAY_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);
    }

    public function test_checkout_membuat_tagihan_qiospay(): void
    {
        [, , $payment] = $this->checkout();

        $this->assertSame('qiospay', $payment->gateway);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('inv_9f1c', $payment->reference);
        $this->assertSame('https://my.qiospay.com/pay/inv_9f1c', $payment->redirect_url);
        Http::assertSent(fn ($r) => $r->url() === 'https://my.qiospay.com/v1/invoices'
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $r['ref_id'] === $payment->order_id
            && $r['amount'] === $payment->amount
            && $r['callback_url'] === route('billing.qiospay.callback')
            && str_contains($r['redirect_url'], $payment->order_id));
    }

    public function test_gagal_membuat_tagihan_ditandai_gagal(): void
    {
        Http::fake(['my.qiospay.com/*' => Http::response(['error' => ['code' => 'UNAUTHORIZED', 'message' => 'API key salah']], 401)]);
        [, $tenant] = $this->makeUserWithTenant('owner');

        try {
            app(PaymentService::class)->createCheckout($tenant, 'lengkap');
            $this->fail('Seharusnya gagal');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
        $this->assertSame('failed', Payment::first()->status);
    }

    public function test_callback_lunas_mengaktifkan_paket(): void
    {
        [, $tenant, $payment] = $this->checkout();

        $this->sendCallback(['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice($payment, 'paid')])
            ->assertOk()->assertJson(['ok' => true, 'status' => 'paid']);

        $this->assertSame('paid', $payment->fresh()->status);
        $tenant->refresh();
        $this->assertSame('lengkap', $tenant->subscription_plan);
        $this->assertSame('active', $tenant->subscription_status);

        // Kiriman ulang tidak menambah masa aktif dua kali
        $ends = $tenant->subscription_ends_at;
        $this->sendCallback(['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice($payment, 'paid')])->assertOk();
        $this->assertEquals($ends, $tenant->fresh()->subscription_ends_at);
    }

    public function test_callback_palsu_atau_basi_ditolak(): void
    {
        [, , $payment] = $this->checkout();
        $event = ['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice($payment, 'paid')];

        $this->sendCallback($event, 'whsec_test_salah')->assertStatus(401);
        $this->sendCallback($event, null, time() - 3600)->assertStatus(401);        // timestamp kedaluwarsa
        $this->call('POST', '/billing/qiospay/callback', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($event))->assertStatus(401);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_event_sandbox_ditolak_dengan_secret_live(): void
    {
        config(['services.qiospay.webhook_secret' => 'whsec_live_rahasia']);
        [, , $payment] = $this->checkout();

        $this->sendCallback(['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice($payment, 'paid')], 'whsec_live_rahasia')
            ->assertStatus(401);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_nominal_berbeda_tidak_langsung_lunas_dan_dicek_ke_qiospay(): void
    {
        [, , $payment] = $this->checkout();
        Http::fake(['my.qiospay.com/v1/invoices/*' => Http::response(['data' => $this->invoice($payment, 'pending')])]);

        $this->sendCallback(['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice($payment, 'paid', ['amount' => 1000])])->assertOk();
        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://my.qiospay.com/v1/invoices/inv_9f1c');
    }

    public function test_callback_untuk_tagihan_lain_diabaikan(): void
    {
        $this->sendCallback(['type' => 'invoice.paid', 'mode' => 'test', 'data' => $this->invoice(['ORDER-LAIN', 5000], 'paid')])
            ->assertOk()->assertJson(['ok' => true, 'status' => null]);
    }

    /** Satu fake untuk buat tagihan & cek status; status yang dijawab QiosPay diatur lewat $this->remote. */
    private string $remote = 'pending';

    private function fakeQiospay(): void
    {
        Http::fake(function ($r) {
            $ref = $r->method() === 'POST' ? $r['ref_id'] : Payment::where('reference', basename($r->url()))->latest('id')->value('order_id');
            $amount = $r->method() === 'POST' ? $r['amount'] : Payment::where('order_id', $ref)->value('amount');

            return Http::response(['data' => $this->invoice([$ref, $amount], $r->method() === 'POST' ? 'pending' : $this->remote)]);
        });
    }

    public function test_cek_status_lunas_dan_kedaluwarsa(): void
    {
        $this->fakeQiospay();
        [, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'lengkap');

        $this->remote = 'expired';
        $this->assertSame('failed', $service->syncStatus($payment)->status);

        $second = $service->createCheckout($tenant, 'lengkap');
        $this->remote = 'paid';
        $this->assertSame('paid', $service->syncStatus($second)->status);
        $this->assertSame('active', $tenant->fresh()->subscription_status);
    }

    public function test_tagihan_yang_kedaluwarsa_di_qiospay_tidak_dilanjutkan(): void
    {
        $this->fakeQiospay();
        [, $tenant] = $this->makeUserWithTenant('owner');
        $service = app(PaymentService::class);
        $payment = $service->createCheckout($tenant, 'lengkap');

        $this->assertTrue($service->resumable($tenant, 'lengkap')?->is($payment));

        $this->remote = 'expired';
        $this->assertNull($service->resumable($tenant, 'lengkap'));
        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_callback_mati_kalau_qiospay_tidak_aktif(): void
    {
        config(['services.qiospay.enabled' => false]);
        $this->sendCallback(['type' => 'invoice.paid', 'data' => []])->assertNotFound();
    }
}

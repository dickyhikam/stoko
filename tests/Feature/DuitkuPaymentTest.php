<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Langganan dibayar lewat Duitku POP + callback. */
class DuitkuPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = 'DS12345';
    private const KEY = 'duitku-api-key-test';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.duitku.enabled' => true,
            'services.duitku.merchant_code' => self::CODE,
            'services.duitku.api_key' => self::KEY,
            'services.duitku.sandbox' => true,
            'services.midtrans.enabled' => false,
            'services.payments.demo_enabled' => false,
        ]);
    }

    private function checkout(): array
    {
        Http::fake(['api-sandbox.duitku.com/*' => Http::response([
            'merchantCode' => self::CODE, 'reference' => 'DS1234525ABCDE', 'statusCode' => '00', 'statusMessage' => 'SUCCESS',
            'paymentUrl' => 'https://sandbox.duitku.com/topup/topupdirectv2.aspx?ref=DS1234525ABCDE',
        ])]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        return [$owner, $tenant, $payment];
    }

    private function sendCallback(Payment $payment, array $override = []): \Illuminate\Testing\TestResponse
    {
        $data = $override + ['merchantCode' => self::CODE, 'amount' => (string) $payment->amount, 'merchantOrderId' => $payment->order_id,
            'resultCode' => '00', 'paymentCode' => 'SP', 'reference' => 'DS1234525ABCDE'];
        $data['signature'] ??= hash_hmac('sha256', $data['merchantCode'].$data['amount'].$data['merchantOrderId'], self::KEY);

        return $this->post('/billing/duitku/callback', $data);
    }

    public function test_checkout_membuat_invoice_duitku_dengan_signature_benar(): void
    {
        [, , $payment] = $this->checkout();

        $this->assertSame('duitku', $payment->gateway);
        $this->assertSame('DS1234525ABCDE', $payment->reference);
        $this->assertStringContainsString('sandbox.duitku.com', $payment->redirect_url);
        Http::assertSent(function ($r) use ($payment) {
            $ts = $r->header('x-duitku-timestamp')[0];

            return $r->url() === 'https://api-sandbox.duitku.com/api/merchant/createInvoice'
                && $r->header('x-duitku-merchantcode')[0] === self::CODE
                && $r->header('x-duitku-signature')[0] === hash_hmac('sha256', self::CODE.$ts, self::KEY)
                && $r['merchantOrderId'] === $payment->order_id
                && $r['paymentAmount'] === $payment->amount
                && $r['expiryPeriod'] === Payment::EXPIRES_HOURS * 60
                && $r['callbackUrl'] === route('billing.duitku.callback')
                && $r['returnUrl'] === route('billing.finish');
        });
    }

    public function test_invoice_gagal_payment_ditandai_gagal(): void
    {
        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['Message' => 'Invalid signature'], 401)]);
        [, $tenant] = $this->makeUserWithTenant('owner');

        try {
            app(PaymentService::class)->createCheckout($tenant, 'lengkap');
            $this->fail('Seharusnya abort 502');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
        $this->assertSame('failed', Payment::first()->status);
    }

    public function test_callback_valid_mengaktifkan_paket(): void
    {
        [, $tenant, $payment] = $this->checkout();

        $this->sendCallback($payment)->assertOk();

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('SP', $payment->payment_type);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
        $this->assertTrue($tenant->fresh()->subscription_ends_at->isFuture());

        // Callback ulang (Duitku retry) tidak menambah masa aktif dua kali
        $ends = $tenant->fresh()->subscription_ends_at;
        $this->sendCallback($payment)->assertOk();
        $this->assertTrue($ends->equalTo($tenant->fresh()->subscription_ends_at));
    }

    public function test_callback_palsu_atau_nominal_beda_ditolak(): void
    {
        [, , $payment] = $this->checkout();

        $this->sendCallback($payment, ['signature' => str_repeat('a', 64)])->assertForbidden();
        $this->sendCallback($payment, ['merchantCode' => 'DLAIN'])->assertForbidden();
        $this->sendCallback($payment, ['amount' => '1000'])->assertForbidden();   // signature cocok, nominal tidak
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_callback_gagal_dipastikan_lewat_cek_status(): void
    {
        [, , $payment] = $this->checkout();
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '02'])]);

        $this->sendCallback($payment, ['resultCode' => '01'])->assertOk();

        $this->assertSame('failed', $payment->fresh()->status);
        Http::assertSent(fn ($r) => $r->url() === 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus'
            && $r['signature'] === hash_hmac('sha256', self::CODE.$payment->order_id, self::KEY));
    }

    public function test_kembali_dari_duitku_cek_status_sekali(): void
    {
        [$owner, , $payment] = $this->checkout();
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '00'])]);

        $this->actingAs($owner)
            ->get('/billing/selesai?merchantOrderId='.$payment->order_id.'&resultCode=00&reference=DS1234525ABCDE')
            ->assertOk()->assertSee('Pembayaran berhasil');
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_sync_duitku_hanya_saat_tagihan_kedaluwarsa(): void
    {
        [, , $payment] = $this->checkout();
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '01'])]);

        $payment->forceFill(['created_at' => now()->subHour()])->save();
        $this->artisan('payments:sync')->assertSuccessful();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'transactionStatus'));

        $payment->forceFill(['created_at' => now()->subHours(Payment::EXPIRES_HOURS + 1)])->save();
        $this->artisan('payments:sync')->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'transactionStatus'));
        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_callback_ditolak_kalau_kunci_duitku_kosong(): void
    {
        [, , $payment] = $this->checkout();
        config(['services.duitku.api_key' => null]);

        $this->sendCallback($payment)->assertNotFound();
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_halaman_bayar_membuka_popup_duitku(): void
    {
        [$owner, , $payment] = $this->checkout();

        // Halaman penuh (bukan Livewire::test): script @assets dirender di <head>
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&order='.$payment->order_id)->assertOk()
            ->assertSee('https://app-sandbox.duitku.com/lib/js/duitku.js', false)
            ->assertSee('checkout.process', false)
            ->assertSee('DS1234525ABCDE', false)
            ->assertSee($payment->redirect_url, false);
    }

    public function test_metode_bayar_bisa_dikunci_ke_qris(): void
    {
        [, , $payment] = $this->checkout();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'createInvoice') && ! isset($r['paymentMethod']));

        config(['services.duitku.payment_method' => 'SP']);
        [$owner, , $qris] = $this->checkout();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'createInvoice') && $r['merchantOrderId'] === $qris->order_id && $r['paymentMethod'] === 'SP');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&order='.$qris->order_id)->assertSee('Bayar dengan QRIS');
    }
}

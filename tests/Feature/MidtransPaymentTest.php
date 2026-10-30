<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Fase 3: langganan dibayar lewat Midtrans Snap + webhook. */
class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.midtrans.enabled' => true,
            'services.midtrans.server_key' => 'SB-Mid-server-test',
            'services.midtrans.is_production' => false,
            'services.payments.demo_enabled' => false,
        ]);
    }

    private function sign(string $orderId, string $code, string $gross): string
    {
        return hash('sha512', $orderId.$code.$gross.'SB-Mid-server-test');
    }

    private function checkout(): array
    {
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-123', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-123'])]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        return [$owner, $tenant, $payment];
    }

    public function test_checkout_membuat_transaksi_snap(): void
    {
        [, , $payment] = $this->checkout();

        $this->assertSame('midtrans', $payment->gateway);
        $this->assertSame('snap-123', $payment->snap_token);
        $this->assertStringContainsString('snap-123', $payment->redirect_url);
        Http::assertSent(fn ($r) => $r['transaction_details']['order_id'] === $payment->order_id
            && $r['transaction_details']['gross_amount'] === $payment->amount
            && $r['expiry'] === ['unit' => 'hours', 'duration' => \App\Models\Payment::EXPIRES_HOURS]
            && str_starts_with($r->header('Authorization')[0], 'Basic '));
    }

    public function test_snap_gagal_payment_ditandai_gagal(): void
    {
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['error_messages' => ['x']], 401)]);
        [, $tenant] = $this->makeUserWithTenant('owner');

        try {
            app(PaymentService::class)->createCheckout($tenant, 'lengkap');
            $this->fail('Harus gagal');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
        $this->assertSame('failed', Payment::first()->status);
    }

    public function test_webhook_settlement_bertanda_tangan_benar_mengaktifkan_paket(): void
    {
        [, $tenant, $payment] = $this->checkout();
        TenantContext::clear();
        $gross = $payment->amount.'.00';

        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross,
            'transaction_status' => 'settlement', 'payment_type' => 'qris', 'fraud_status' => 'accept',
            'signature_key' => $this->sign($payment->order_id, '200', $gross),
        ])->assertOk();

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('qris', $payment->payment_type);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
        $this->assertTrue($tenant->fresh()->subscription_ends_at->isFuture());

        // Webhook terkirim ulang: masa aktif tidak bertambah dua kali
        $ends = $tenant->fresh()->subscription_ends_at;
        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross,
            'transaction_status' => 'settlement', 'signature_key' => $this->sign($payment->order_id, '200', $gross),
        ])->assertOk();
        $this->assertTrue($ends->equalTo($tenant->fresh()->subscription_ends_at));
    }

    public function test_webhook_tanda_tangan_salah_atau_nominal_beda_ditolak(): void
    {
        [, , $payment] = $this->checkout();
        TenantContext::clear();

        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $payment->amount.'.00',
            'transaction_status' => 'settlement', 'signature_key' => 'palsu',
        ])->assertForbidden();

        $gross = '1000.00';
        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross,
            'transaction_status' => 'settlement', 'signature_key' => $this->sign($payment->order_id, '200', $gross),
        ])->assertForbidden();

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_webhook_expire_menandai_gagal(): void
    {
        [, , $payment] = $this->checkout();
        TenantContext::clear();
        $gross = $payment->amount.'.00';

        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '407', 'gross_amount' => $gross,
            'transaction_status' => 'expire', 'signature_key' => $this->sign($payment->order_id, '407', $gross),
        ])->assertOk();

        $this->assertSame('failed', $payment->fresh()->status);
    }

    public function test_halaman_selesai_cek_status_ke_midtrans(): void
    {
        [$owner, $tenant, $payment] = $this->checkout();
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response([
            'order_id' => $payment->order_id, 'transaction_status' => 'settlement', 'gross_amount' => $payment->amount.'.00',
            'payment_type' => 'gopay', 'fraud_status' => 'accept', 'status_code' => '200',
        ])]);

        $this->actingAs($owner)->get('/billing/selesai?order_id='.$payment->order_id)->assertOk()->assertSee('Pembayaran berhasil');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
    }

    public function test_command_sync_menutup_pending_lama(): void
    {
        [, , $payment] = $this->checkout();
        TenantContext::clear();
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404'], 404)]);
        $payment->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('failed', $payment->fresh()->status);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Sudah bayar tapi tidak aktif" & "disuruh bayar lagi": keluhan nomor 3 di riset pesaing (replica/fixes.md #3).
 * Pembayaran tidak boleh dobel, dan pembayaran yang sudah masuk harus selalu mengaktifkan paket.
 */
class PaymentTrustTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = 'DS12345';
    private const KEY = 'duitku-api-key-test';

    private function useDuitku(): void
    {
        config([
            'services.duitku.enabled' => true, 'services.duitku.merchant_code' => self::CODE,
            'services.duitku.api_key' => self::KEY, 'services.duitku.sandbox' => true,
            'services.midtrans.enabled' => false, 'services.payments.demo_enabled' => false,
        ]);
        Http::fake(['api-sandbox.duitku.com/*' => Http::response([
            'merchantCode' => self::CODE, 'reference' => 'DSREF', 'statusCode' => '00',
            'paymentUrl' => 'https://sandbox.duitku.com/topup/topupdirectv2.aspx?ref=DSREF',
        ])]);
    }

    private function useMidtrans(): void
    {
        config([
            'services.midtrans.enabled' => true, 'services.midtrans.server_key' => 'SB-Mid-server-test',
            'services.midtrans.is_production' => false, 'services.duitku.enabled' => false, 'services.payments.demo_enabled' => false,
        ]);
    }

    public function test_buka_checkout_lagi_memakai_tagihan_yang_sama(): void
    {
        $this->useDuitku();
        [$owner] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertDontSee('Melanjutkan tagihan');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Melanjutkan tagihan');

        // Satu tagihan saja: pemilik yang sudah transfer tidak diberi nomor bayar baru
        $this->assertSame(1, Payment::count());
        Http::assertSentCount(1);
    }

    public function test_tagihan_kedaluwarsa_tidak_dipakai_ulang(): void
    {
        $this->useDuitku();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        app(PaymentService::class)->createCheckout($tenant, 'lengkap')
            ->forceFill(['created_at' => now()->subHours(Payment::EXPIRES_HOURS + 1)])->save();

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertDontSee('Melanjutkan tagihan');
        $this->assertSame(2, Payment::count());
    }

    public function test_order_yang_diganti_tapi_tetap_dibayar_diaktifkan_oleh_sync(): void
    {
        $this->useMidtrans();
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 't', 'redirect_url' => 'https://x.test/snap'])]);
        [, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        app(PaymentService::class)->cancel($payment);
        $payment->forceFill(['created_at' => now()->subMinutes(20)])->save();

        // Webhook terlewat; pembeli ternyata membayar order lama itu
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response([
            'order_id' => $payment->order_id, 'transaction_status' => 'settlement', 'gross_amount' => (string) $payment->amount, 'fraud_status' => 'accept',
        ])]);
        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
        $this->assertTrue($tenant->fresh()->subscription_ends_at->isFuture());
    }

    public function test_order_duitku_yang_diganti_dicek_sekali_setelah_kedaluwarsa(): void
    {
        $this->useDuitku();
        [, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        app(PaymentService::class)->cancel($payment);
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '01'])]);

        // Belum kedaluwarsa: Duitku melarang cek otomatis berulang
        $this->artisan('payments:sync')->assertSuccessful();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'transactionStatus'));

        Payment::whereKey($payment->id)->update(['created_at' => now()->subHours(Payment::EXPIRES_HOURS + 1), 'updated_at' => now()->subHours(Payment::EXPIRES_HOURS + 1)]);
        $this->artisan('payments:sync')->assertSuccessful();
        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame(1, collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'transactionStatus'))->count());
        $this->assertSame('cancelled', $payment->fresh()->status);
    }

    public function test_pemilik_bisa_minta_cek_status_duitku_dengan_batas(): void
    {
        $this->useDuitku();
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::sequence()
            ->push(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '01'])
            ->push(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '01'])
            ->push(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '00'])]);
        $statusCalls = fn () => collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'transactionStatus'))->count();

        $this->actingAs($owner);
        $page = Livewire::withQueryParams(['merchantOrderId' => $payment->order_id])->test('billing.finish')
            ->assertSee('Saya sudah bayar');                 // mount = cek ke-1
        $page->call('recheck')->assertSee('Belum ada konfirmasi');   // cek ke-2
        $page->call('recheck')->assertSee('Tunggu');               // ditahan: maksimal sekali per menit
        $this->assertSame(2, $statusCalls());

        $this->travel(61)->seconds();
        $page->call('recheck')->assertSee('Pembayaran berhasil');  // cek ke-3
        $this->assertSame('paid', $payment->fresh()->status);
    }

    public function test_bantuan_wa_muncul_kalau_lama_tertunda(): void
    {
        $this->useDuitku();
        config(['services.support.whatsapp' => '0812-3456-7890']);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        Http::fake(['sandbox.duitku.com/webapi/*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '01'])]);

        $this->actingAs($owner)->get('/billing/selesai?merchantOrderId='.$payment->order_id)->assertOk()->assertDontSee('wa.me/6281234567890');

        $payment->forceFill(['created_at' => now()->subMinutes(20)])->save();
        $this->actingAs($owner)->get('/billing/selesai?merchantOrderId='.$payment->order_id)->assertOk()
            ->assertSee('wa.me/6281234567890', false)->assertSee(rawurlencode($payment->order_id), false);
    }
}

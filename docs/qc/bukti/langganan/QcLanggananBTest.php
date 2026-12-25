<?php

namespace Tests\Qc;

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\BranchService;
use App\Services\PaymentService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/**
 * QC paket & langganan — batch B (gateway, webhook, cron).
 * Setiap test LULUS = perilaku bermasalah itu MASIH ADA.
 */
class QcLanggananBTest extends TestCase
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

    private function useMidtrans(?string $key = 'SB-Mid-server-test'): void
    {
        config(['services.midtrans.enabled' => true, 'services.midtrans.server_key' => $key, 'services.midtrans.is_production' => false]);
    }

    private function useDuitku(?string $code = 'DS12345', ?string $key = 'duitku-key'): void
    {
        config(['services.duitku.enabled' => true, 'services.duitku.merchant_code' => $code, 'services.duitku.api_key' => $key, 'services.duitku.sandbox' => true]);
    }

    /** B1. Midtrans timeout saat membuat tagihan → tagihan "pending" tanpa halaman bayar, dan dipakai ulang terus selama 24 jam. */
    public function test_B1_timeout_midtrans_membuat_checkout_macet_24_jam(): void
    {
        $this->useMidtrans();
        [$owner] = $this->makeUserWithTenant('owner');

        Http::fake(['app.sandbox.midtrans.com/*' => Http::failedConnection()]);
        try {
            $this->withoutExceptionHandling()->actingAs($owner)->get('/billing/checkout?plan=lengkap');
            $this->fail('seharusnya melempar ConnectionException');
        } catch (ConnectionException $e) {
            // halaman galat 500 untuk pemilik
        }
        $this->withExceptionHandling();

        $stuck = Payment::firstOrFail();
        $this->assertSame(['pending', null], [$stuck->status, $stuck->redirect_url]);

        // Midtrans sudah normal lagi, pemilik mencoba lagi
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 't', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/t'])]);
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()
            ->assertSee('Melanjutkan tagihan')
            ->assertSee('Pembayaran online sedang disiapkan')
            ->assertDontSee('Lanjut Bayar');
        $this->assertSame(1, Payment::count(), 'tidak ada tagihan baru: yang rusak dipakai ulang');

        // payments:sync tidak menutupnya sebelum 24 jam (status API Midtrans menjawab 404 untuk order yang tak pernah dibuat)
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404'], 404)]);
        $stuck->forceFill(['created_at' => now()->subHours(23)])->save();
        TenantContext::clear();
        $this->artisan('payments:sync')->assertSuccessful();
        $this->assertSame('pending', $stuck->fresh()->status);
    }

    /** B1b. Sama untuk Duitku. */
    public function test_B1b_timeout_duitku_membuat_checkout_macet(): void
    {
        $this->useDuitku();
        [$owner] = $this->makeUserWithTenant('owner');

        Http::fake(['api-sandbox.duitku.com/*' => Http::failedConnection()]);
        try {
            $this->withoutExceptionHandling()->actingAs($owner)->get('/billing/checkout?plan=lengkap');
            $this->fail('seharusnya melempar ConnectionException');
        } catch (ConnectionException $e) {
        }
        $this->withExceptionHandling();

        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['statusCode' => '00', 'reference' => 'R1', 'paymentUrl' => 'https://sandbox.duitku.com/x'])]);
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()
            ->assertSee('Pembayaran online sedang disiapkan')->assertDontSee('Lanjut Bayar');
        $this->assertSame(1, Payment::count());
    }

    /** B2. MIDTRANS_ENABLED=true tapi server key kosong: siapa pun bisa memalsukan notifikasi lunas. */
    public function test_B2_webhook_midtrans_bisa_dipalsukan_kalau_server_key_kosong(): void
    {
        $this->useMidtrans(null);
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['error_messages' => ['Access denied']], 401)]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        // Pemilik membuka checkout: Snap menolak (kunci kosong), tagihan tercatat "failed" dan Order ID-nya terlihat di Riwayat Pembayaran
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertStatus(502);
        $payment = Payment::firstOrFail();
        $this->assertSame('failed', $payment->status);
        $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertSee($payment->order_id);

        // Tanda tangan bisa dihitung tanpa rahasia apa pun
        TenantContext::clear();
        $gross = $payment->amount.'.00';
        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $payment->order_id.'200'.$gross),
        ])->assertOk();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
    }

    /** B2b. Sama untuk Duitku: api key & merchant code kosong. */
    public function test_B2b_callback_duitku_bisa_dipalsukan_kalau_api_key_kosong(): void
    {
        $this->useDuitku(null, null);
        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['Message' => 'Invalid'], 401)]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertStatus(502);
        $payment = Payment::firstOrFail();

        TenantContext::clear();
        $this->post('/billing/duitku/callback', [
            'merchantCode' => '', 'amount' => (string) $payment->amount, 'merchantOrderId' => $payment->order_id, 'resultCode' => '00',
            'signature' => hash_hmac('sha256', ''.$payment->amount.$payment->order_id, ''),
        ])->assertOk();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
    }

    /** B3. API status Midtrans timeout → halaman "Status Pembayaran" galat 500 (padahal pembayaran bisa saja sudah masuk). */
    public function test_B3_halaman_status_bayar_galat_saat_api_status_timeout(): void
    {
        $this->useMidtrans();
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 't', 'redirect_url' => 'https://x.test/snap'])]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        Http::fake(['api.sandbox.midtrans.com/*' => Http::failedConnection()]);
        $this->actingAs($owner)->get('/billing/selesai?order_id='.$payment->order_id)->assertStatus(500);
    }

    /** B3b. Duitku: cek status di mount() tanpa try/catch. */
    public function test_B3b_halaman_status_bayar_duitku_galat_saat_timeout(): void
    {
        $this->useDuitku();
        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['statusCode' => '00', 'reference' => 'R1', 'paymentUrl' => 'https://sandbox.duitku.com/x'])]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');

        Http::fake(['sandbox.duitku.com/webapi/*' => Http::failedConnection()]);
        $this->actingAs($owner)->get('/billing/selesai?merchantOrderId='.$payment->order_id)->assertStatus(500);
    }

    /** B4. Gateway lama dimatikan saat masih ada tagihan pending: callback ditolak 404 dan payments:sync tidak pernah mengeceknya. */
    public function test_B4_ganti_gateway_membuat_pembayaran_lama_tidak_pernah_aktif(): void
    {
        $this->useDuitku();
        Http::fake(['api-sandbox.duitku.com/*' => Http::response(['statusCode' => '00', 'reference' => 'R1', 'paymentUrl' => 'https://sandbox.duitku.com/x'])]);
        [, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        TenantContext::clear();

        // Operator pindah ke QiosPay dan mematikan Duitku
        config(['services.duitku.enabled' => false, 'services.qiospay.enabled' => true, 'services.qiospay.api_key' => 'k', 'services.qiospay.webhook_secret' => 'whsec_x']);

        // Pemilik membayar VA Duitku yang sudah diterimanya → callback lunas dari Duitku
        $this->post('/billing/duitku/callback', [
            'merchantCode' => 'DS12345', 'amount' => (string) $payment->amount, 'merchantOrderId' => $payment->order_id, 'resultCode' => '00',
            'signature' => hash_hmac('sha256', 'DS12345'.$payment->amount.$payment->order_id, 'duitku-key'),
        ])->assertNotFound();

        // Cron cadangan juga melewatinya, bahkan setelah kedaluwarsa
        Http::fake(['*' => Http::response(['merchantOrderId' => $payment->order_id, 'amount' => (string) $payment->amount, 'statusCode' => '00'])]);
        $payment->forceFill(['created_at' => now()->subHours(30)])->save();
        $this->artisan('payments:sync')->assertSuccessful();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('trial', $tenant->fresh()->subscription_plan);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'transactionStatus'));
    }

    /** B5. "1 outlet = 1 langganan": cabang baru mewarisi seluruh sisa masa aktif pusat tanpa bayar. */
    public function test_B5_cabang_baru_mewarisi_masa_aktif_pusat_berapa_pun_lamanya(): void
    {
        [$owner, $pusat] = $this->makeUserWithTenant('owner');
        $pusat->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(360)]);   // bayar 12 bulan di muka

        $svc = app(BranchService::class);
        $branches = collect(range(1, 5))->map(fn ($i) => $svc->create($owner, $pusat->fresh(), ['name' => "Cabang $i"]));

        foreach ($branches as $b) {
            $this->assertSame('lengkap', $b->subscription_plan);
            $this->assertEqualsWithDelta(360, now()->diffInDays($b->subscription_ends_at), 1);
        }
        $this->assertSame(0, Payment::withoutGlobalScopes()->whereIn('tenant_id', $branches->pluck('id'))->count(), '5 cabang × 12 bulan tanpa satu pun tagihan');
    }

    /** B6. Outlet yang sedang dibuka habis paketnya: halaman Paket Habis tidak memberi cara pindah ke outlet lain yang masih aktif. */
    public function test_B6_paket_habis_tidak_ada_jalan_pindah_outlet(): void
    {
        [$owner, $pusat] = $this->makeUserWithTenant('owner', 'Pusat Aktif Jaya');
        $pusat->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);
        $cabang = Tenant::create(['name' => 'Cabang Habis', 'slug' => 'cabang-habis', 'owner_user_id' => $owner->id, 'parent_id' => $pusat->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $cabang->id])->save();
        TenantContext::clear();

        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->actingAs($owner)->get('/paket-habis')->assertOk()
            ->assertSee('Cabang Habis')
            ->assertDontSee('Pusat Aktif Jaya');   // tidak ada daftar/tautan outlet lain

        // Kasir yang bekerja di dua outlet sama saja: hanya bisa "Cek lagi" atau "Keluar"
        $kasir = User::create(['name' => 'Kasir Dua Outlet', 'email' => 'k2@example.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $pusat->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        TenantUser::create(['tenant_id' => $cabang->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $kasir->forceFill(['current_tenant_id' => $cabang->id])->save();
        TenantContext::clear();
        $this->actingAs($kasir)->get('/paket-habis')->assertOk()->assertDontSee('Pusat Aktif Jaya');
    }

    /** B7. Satu email gagal terkirim menghentikan subscriptions:process: toko berikutnya tidak diproses & tidak dapat pengingat. */
    public function test_B7_satu_email_gagal_menghentikan_cron_langganan(): void
    {
        Mail::extend('boom', fn () => new class extends AbstractTransport {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection to SMTP server timed out');
            }

            public function __toString(): string
            {
                return 'boom://';
            }
        });
        config(['mail.default' => 'boom', 'mail.mailers.boom' => ['transport' => 'boom']]);

        [, $first] = $this->makeUserWithTenant('owner');
        $first->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);
        [$ownerB, $pusatB] = $this->makeUserWithTenant('owner');
        $second = Tenant::create(['name' => 'Cabang B', 'slug' => 'cabang-b', 'owner_user_id' => $ownerB->id, 'parent_id' => $pusatB->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);
        TenantContext::clear();

        try {
            $this->artisan('subscriptions:process')->run();
            $this->fail('perintah seharusnya berhenti dengan exception');
        } catch (\Symfony\Component\Mailer\Exception\TransportExceptionInterface $e) {
            $this->assertStringContainsString('SMTP', $e->getMessage());
        }

        $this->assertSame('gratis', $first->fresh()->subscription_plan);            // toko pertama sempat diproses
        $this->assertSame('active', $second->fresh()->subscription_status);          // toko setelahnya tidak tersentuh
    }

    /** (Di luar area, satu baris di laporan) Admin "Aktifkan" cabang yang trial-nya habis: langsung terkunci lagi. */
    public function test_X1_admin_aktifkan_cabang_trial_habis_langsung_terkunci_lagi(): void
    {
        [$owner, $pusat] = $this->makeUserWithTenant('owner');
        $usaha2 = Tenant::create(['name' => 'Usaha Kedua', 'slug' => 'usaha-kedua-qc', 'owner_user_id' => $owner->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'expired', 'trial_ends_at' => now()->subDays(3)]);
        TenantUser::create(['tenant_id' => $usaha2->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $usaha2->id])->save();
        TenantContext::clear();

        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@qc.test', 'password' => 'password']);
        Livewire::actingAs($admin, 'admin')->test('admin.tenant-detail', ['id' => $usaha2->id])->call('activate');
        $this->assertSame('active', $usaha2->fresh()->subscription_status);
        $this->assertTrue($usaha2->fresh()->subscription_ends_at->isFuture());

        auth('admin')->logout();
        TenantContext::clear();
        $this->actingAs($owner)->get('/beranda')->assertRedirect(route('billing.expired'));
        $this->assertSame('expired', $usaha2->fresh()->subscription_status);
    }
}

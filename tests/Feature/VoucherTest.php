<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Kode voucher langganan: potongan persen/rupiah dan gratis beberapa hari. */
class VoucherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();   // harga Paket Lengkap Rp 35.000
        config(['services.payments.demo_enabled' => true, 'services.midtrans.enabled' => false]);
    }

    private function voucher(array $attrs = []): Voucher
    {
        return Voucher::create($attrs + ['code' => 'HEMAT50', 'type' => 'percent', 'value' => 50]);
    }

    public function test_potongan_persen_dan_rupiah_dihitung_dari_harga_paket(): void
    {
        $this->assertSame(['discount' => 17500, 'amount' => 17500, 'days' => 30], $this->voucher()->quote(35000));
        $this->assertSame(['discount' => 35000, 'amount' => 0, 'days' => 30], (new Voucher(['type' => 'amount', 'value' => 50000]))->quote(35000));
        $this->assertSame(['discount' => 0, 'amount' => 0, 'days' => 60], (new Voucher(['type' => 'free_days', 'value' => 60]))->quote(35000));
    }

    public function test_checkout_dengan_kode_dari_link_memotong_tagihan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $v = $this->voucher();

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap&voucher=hemat50')
            ->assertOk()->assertSee('HEMAT50')->assertSee('Rp 17.500');

        $payment = Payment::latest('id')->first();
        $this->assertSame([17500, 17500, $v->id], [$payment->amount, $payment->discount, $payment->voucher_id]);

        app(PaymentService::class)->markPaid($payment);
        $this->assertSame(1, $v->redemptions()->count());
    }

    public function test_pasang_dan_lepas_voucher_mengganti_order(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->voucher();

        $c = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap']);
        $first = $c->get('payment');
        $this->assertSame(35000, $first->amount);

        $c->set('code', 'salah')->call('applyVoucher')->assertHasErrors('code');
        $c->set('code', ' hemat50 ')->call('applyVoucher')->assertHasNoErrors();
        $this->assertSame('cancelled', $first->fresh()->status);
        $this->assertSame(17500, $c->get('payment')->amount);

        $c->call('removeVoucher');
        $this->assertSame(35000, $c->get('payment')->amount);
        $this->assertNull($c->get('payment')->voucher_id);
    }

    public function test_voucher_gratis_hari_mengaktifkan_paket_tanpa_bayar(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_status' => 'expired', 'trial_ends_at' => now()->subDay()]);
        config(['services.payments.demo_enabled' => false]);    // tidak perlu gateway sama sekali
        Voucher::create(['code' => 'GRATIS60', 'type' => 'free_days', 'value' => 60]);

        $c = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])
            ->set('code', 'GRATIS60')->call('applyVoucher')
            ->assertSet('payment', null)->assertSee('Aktifkan Paket Lengkap 60 Hari');
        $c->call('activateFree')->assertRedirect(route('more.plan'));

        $tenant->refresh();
        $this->assertSame('lengkap', $tenant->subscription_plan);
        $this->assertTrue($tenant->isActive());
        $this->assertEqualsWithDelta(60, now()->diffInDays($tenant->subscription_ends_at), 1);
        $p = Payment::where('status', 'paid')->first();
        $this->assertSame(['voucher', 0, 60], [$p->gateway, $p->amount, $p->days]);
    }

    public function test_satu_voucher_hanya_sekali_per_akun_pemilik_termasuk_outlet_lain(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $v = Voucher::create(['code' => 'GRATIS30', 'type' => 'free_days', 'value' => 30]);
        app(PaymentService::class)->createCheckout($tenant, 'lengkap', $v);

        $branch = Tenant::create(['name' => 'Cabang', 'slug' => 'cabang-x', 'owner_user_id' => $owner->id, 'parent_id' => $tenant->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);

        $this->expectException(ValidationException::class);
        app(PaymentService::class)->createCheckout($branch, 'lengkap', $v);
    }

    public function test_syarat_voucher_kuota_masa_berlaku_email_dan_pelanggan_baru(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $svc = app(\App\Services\VoucherService::class);
        $msg = fn (Voucher $v) => $svc->problem($v, $tenant, 'lengkap');

        $this->assertStringContainsString('tidak berlaku', $msg($this->voucher(['code' => 'A1-OFF', 'is_active' => false])));
        $this->assertStringContainsString('tidak berlaku', $msg($this->voucher(['code' => 'A2-END', 'ends_at' => now()->subDay()])));
        $this->assertStringContainsString('mulai', $msg($this->voucher(['code' => 'A3-SOON', 'starts_at' => now()->addDays(3)])));
        $this->assertStringContainsString('akun lain', $msg($this->voucher(['code' => 'A4-MAIL', 'email' => 'orang@lain.test'])));
        $this->assertNull($msg($this->voucher(['code' => 'A5-MINE', 'email' => strtoupper($owner->email)])));

        // Kuota habis oleh pemilik lain
        [, $other] = $this->makeUserWithTenant('owner');
        $quota = $this->voucher(['code' => 'A6-ONE', 'type' => 'free_days', 'value' => 7, 'max_uses' => 1]);
        app(PaymentService::class)->createCheckout($other, 'lengkap', $quota);
        TenantContext::set($tenant, 'owner');
        $this->assertStringContainsString('Kuota', $msg($quota));

        // Sudah pernah berlangganan → voucher pelanggan baru ditolak
        $newOnly = $this->voucher(['code' => 'A7-NEW', 'new_only' => true]);
        $this->assertNull($msg($newOnly));
        $pay = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        app(PaymentService::class)->markPaid($pay);
        $this->assertStringContainsString('belum pernah berlangganan', $msg($newOnly));
    }

    public function test_harga_perkenalan_tetap_terkunci_setelah_bayar_pakai_voucher(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $svc = app(PaymentService::class);
        $svc->markPaid($svc->createCheckout($tenant, 'lengkap', $this->voucher()));

        config(['plans.plans.lengkap.promo.until' => now()->subDay()->toDateString()]);   // promo selesai
        $this->assertSame(35000, PlanLimits::price('lengkap', $tenant->fresh()));

        // Voucher gratis (Rp 0) tidak ikut mengunci harga perkenalan
        [, $other] = $this->makeUserWithTenant('owner');
        config(['plans.plans.lengkap.promo.until' => now()->addYear()->toDateString()]);
        $svc->createCheckout($other, 'lengkap', $this->voucher(['code' => 'GRATIS', 'type' => 'amount', 'value' => 99000]));
        config(['plans.plans.lengkap.promo.until' => now()->subDay()->toDateString()]);
        $this->assertSame(50000, PlanLimits::price('lengkap', $other->fresh()));
    }

    public function test_kolom_voucher_di_halaman_paket_mengarah_ke_checkout(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->voucher();

        Livewire::actingAs($owner)->test('billing.voucher')
            ->set('code', 'nggak-ada')->call('redeem')->assertHasErrors('code')
            ->set('code', 'hemat50')->call('redeem')
            ->assertRedirect(route('billing.checkout', ['plan' => 'lengkap', 'voucher' => 'HEMAT50']));

        $this->actingAs($owner)->get(route('more.plan'))->assertOk()->assertSee('Punya kode voucher?');
    }

    public function test_super_admin_membuat_dan_mengelola_voucher(): void
    {
        $admin = Admin::create(['name' => 'Admin', 'email' => 'admin@stoko.test', 'password' => 'password']);
        $this->actingAs($admin, 'admin');
        $this->get(route('admin.vouchers'))->assertOk()->assertSee('Belum ada voucher');

        Livewire::test('admin.vouchers')->call('open')
            ->set('form.code', 'promo_ok')->call('save')->assertHasErrors('form.code')
            ->set('form.code', 'promo-nov')->set('form.type', 'amount')->set('form.value', 500)->call('save')->assertHasErrors('form.value')
            ->set('form.value', 10000)->set('form.max_uses', 100)->call('save')->assertHasNoErrors();

        $v = Voucher::firstWhere('code', 'PROMO-NOV');
        $this->assertSame(['amount', 10000, 100], [$v->type, $v->value, $v->max_uses]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'voucher.create']);

        // Sudah dipakai → tidak bisa dihapus, kode tidak bisa diganti
        [, $tenant] = $this->makeUserWithTenant('owner');
        $svc = app(PaymentService::class);
        $svc->markPaid($svc->createCheckout($tenant, 'lengkap', $v));
        TenantContext::clear();

        Livewire::test('admin.vouchers')->call('open', $v->id)->set('form.code', 'GANTI')->call('save')->assertHasNoErrors();
        $this->assertSame('PROMO-NOV', $v->fresh()->code);
        Livewire::test('admin.vouchers')->call('delete', $v->id)->assertStatus(422);
        $this->assertNotNull($v->fresh());
    }

    public function test_pemilik_toko_tidak_bisa_membuka_panel_voucher(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/admin/voucher')->assertNotFound();
    }
}

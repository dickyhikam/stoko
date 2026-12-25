<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Models\Voucher;
use App\Notifications\TrialEndingSoon;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use App\Support\Site;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/** Temuan QC kelompok Rendah di paket & pembayaran: PL-16 sampai PL-25. */
class LanggananRapiTest extends TestCase
{
    use RefreshDatabase;

    /** Gateway palsu sedang gangguan? */
    private bool $down = false;

    /** Status tagihan QiosPay menurut gateway palsu. */
    private string $remote = 'pending';

    private int $bills = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withActivePromo();
        config([
            'services.payments.demo_enabled' => true,
            'services.midtrans' => ['enabled' => false, 'server_key' => 'SB-Mid-server-test', 'is_production' => false],
            'services.duitku.enabled' => false,
            'services.qiospay' => ['enabled' => false, 'api_key' => 'qp_test_x', 'webhook_secret' => 'whsec_test_x', 'base_url' => 'https://my.qiospay.com'],
        ]);
    }

    private function useGateway(string $gateway): void
    {
        config(["services.$gateway.enabled" => true, 'services.payments.demo_enabled' => false]);
        Http::fake(function ($request) use ($gateway) {
            if ($request->method() === 'POST') {
                $n = ++$this->bills;
                if ($this->down) {
                    return Http::response(['error_messages' => ['gangguan']], 503);
                }

                return $gateway === 'midtrans'
                    ? Http::response(['token' => "snap-$n", 'redirect_url' => "https://bayar.test/$n"])
                    : Http::response(['data' => ['id' => "inv_$n", 'pay_url' => "https://bayar.test/$n", 'status' => 'pending']]);
            }
            $bill = Payment::withoutGlobalScopes()->where('reference', basename(parse_url($request->url(), PHP_URL_PATH)))->first();

            return $bill ? Http::response(['data' => ['ref_id' => $bill->order_id, 'amount' => $bill->amount, 'status' => $this->remote]]) : Http::response([], 404);
        });
    }

    private function voucher(array $attributes = []): Voucher
    {
        return Voucher::create($attributes + ['code' => 'HEMAT50', 'type' => 'percent', 'value' => 50, 'is_active' => true]);
    }

    private function admin(): Admin
    {
        return Admin::first() ?? Admin::create(['name' => 'Admin', 'email' => 'admin@uji.test', 'password' => 'rahasia-panjang']);
    }

    private function midtransNotice(Payment $payment, string $status): void
    {
        $gross = $payment->amount.'.00';
        $this->postJson('/billing/midtrans/notification', [
            'order_id' => $payment->order_id, 'status_code' => '200', 'gross_amount' => $gross, 'transaction_status' => $status, 'payment_type' => 'qris',
            'signature_key' => hash('sha512', $payment->order_id.'200'.$gross.'SB-Mid-server-test'),
        ])->assertOk();
    }

    // ---- PL-16 ----

    public function test_sisa_trial_ikut_dihitung_saat_bayar_lebih_awal(): void
    {
        $this->travelTo('2026-12-25 10:00');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['trial_ends_at' => now()->addDays(10)])->save();

        // Pemilik diberi tahu sebelum menekan tombol, dengan tanggal yang benar-benar dipakai
        $this->actingAs($owner)->get('/lainnya/paket')->assertOk()->assertSee('Sisa trial 10 hari tidak hilang')->assertSee('3 Februari 2027');
        $page = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])
            ->assertSeeText('Kalau dibayar hari ini, paket aktif sampai 3 Februari 2027, sudah termasuk sisa trial Anda.');
        $page->call('markPaidDemo');

        $this->assertSame('2027-02-03', $tenant->fresh()->subscription_ends_at->toDateString());
        $this->assertNull($tenant->fresh()->trial_ends_at);

        // Perpanjangan disambung seperti biasa; trial yang sudah lewat tidak menambah apa-apa
        $this->assertSame('2027-03-05', $tenant->fresh()->paidUntil()->toDateString());
        $lapsed = new Tenant(['subscription_plan' => 'trial', 'trial_ends_at' => now()->subDay()]);
        $this->assertSame('2027-01-24', $lapsed->paidUntil()->toDateString());
        TenantContext::set($tenant->fresh(), 'owner');
        $this->actingAs($owner)->get('/lainnya/paket')->assertDontSee('Sisa trial');
    }

    // ---- PL-17 ----

    public function test_gateway_gangguan_pesannya_di_halaman_bayar_dan_riwayat_tidak_menumpuk(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        foreach (['midtrans', 'qiospay'] as $gateway) {
            Payment::query()->delete();
            Http::swap(new \Illuminate\Http\Client\Factory);
            config(['services.midtrans.enabled' => false, 'services.qiospay.enabled' => false]);
            $this->useGateway($gateway);
            $this->down = true;

            foreach ([1, 2, 3] as $i) {
                $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()
                    ->assertSee('Halaman pembayaran belum bisa dibuka')->assertSee('Coba lagi')->assertDontSee('Lanjut Bayar');
            }
            $failed = Payment::sole();
            $this->assertSame('failed', $failed->status);
            $this->get('/lainnya/riwayat-bayar')->assertOk()->assertSee('Belum ada pembayaran')->assertDontSee($failed->order_id);

            // Pulih: baris yang sama dipakai, dengan nomor order dan batas bayar baru
            $this->travel(3)->hours();
            $page = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])->assertSee('Coba lagi');
            $this->down = false;
            $page->call('retryBill')->assertSet('gatewayDown', false)->assertSee('Lanjut Bayar')->assertDontSee('Halaman pembayaran belum bisa dibuka');
            $bill = Payment::sole();
            $this->assertSame([$failed->id, 'pending', 50000], [$bill->id, $bill->status, $bill->normal_price]);
            $this->assertNotSame($failed->order_id, $bill->order_id);
            $this->assertTrue($bill->expiresAt()->gt(now()->addHours(23)));
            $this->get('/lainnya/riwayat-bayar')->assertSee($bill->order_id)->assertSee('Menunggu bayar');
        }
    }

    public function test_voucher_saat_gateway_gangguan_tidak_menghilangkan_tagihan_yang_masih_bisa_dibayar(): void
    {
        $this->voucher();
        $this->useGateway('midtrans');
        [$owner] = $this->makeUserWithTenant('owner');
        $page = Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap']);
        $old = Payment::sole();

        $this->down = true;
        $page->set('code', 'HEMAT50')->call('applyVoucher')->assertHasErrors('code')->assertSet('voucherId', null)
            ->assertSee('Voucher belum bisa dipasang')->assertSee($old->order_id)->assertSee('Lanjut Bayar');
        $this->assertSame('pending', $old->fresh()->status);

        $this->down = false;
        $page->call('applyVoucher')->assertHasNoErrors()->assertSee('HEMAT50');
        $discounted = Payment::where('status', 'pending')->sole();
        $this->assertNotNull($discounted->voucher_id);

        $this->down = true;
        $page->call('removeVoucher')->assertDispatched('toast', type: 'error')->assertSee('HEMAT50')->assertSee($discounted->order_id);
        $this->assertSame('pending', $discounted->fresh()->status);
        $this->down = false;
        $page->call('removeVoucher')->assertSet('voucherId', null)->assertSet('code', '')->assertHasNoErrors();
        $this->assertSame('cancelled', $discounted->fresh()->status);
    }

    // ---- PL-18 ----

    public function test_tombol_kembali_di_bayar_paket_selalu_ke_halaman_paket(): void
    {
        $this->voucher();
        [$owner] = $this->makeUserWithTenant('owner');
        $link = '<a href="'.route('more.plan').'" aria-label="Kembali ke Paket Langganan"';

        $this->actingAs($owner)->from('/billing/checkout?plan=lengkap')->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee($link, false);
        Livewire::actingAs($owner)->test('billing.checkout', ['plan' => 'lengkap'])->set('code', 'HEMAT50')->call('applyVoucher')->assertSeeHtml($link);
    }

    // ---- PL-19 ----

    public function test_tebakan_kode_voucher_dibatasi_per_akun(): void
    {
        $this->voucher();
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $box = Livewire::test('billing.voucher');
        $checkout = Livewire::test('billing.checkout', ['plan' => 'lengkap']);

        foreach (range(1, 4) as $i) {
            $box->set('code', "TEBAK$i")->call('redeem')->assertHasErrors('code')->assertSee('Kode voucher tidak ditemukan');
            $checkout->set('code', "TEBAK$i")->call('applyVoucher')->assertHasErrors('code')->assertSee('Kode voucher tidak ditemukan');
        }
        // Menebak lewat alamat halaman ikut dihitung
        $this->get('/billing/checkout?plan=lengkap&voucher=TEBAK5')->assertSee('Kode voucher tidak ditemukan');
        $this->get('/billing/checkout?plan=lengkap&voucher=TEBAK6')->assertSee('Kode voucher tidak ditemukan');

        // Jatah habis di semua jalan, juga untuk kode yang benar
        $box->set('code', 'HEMAT50')->call('redeem')->assertHasErrors('code')->assertNoRedirect()->assertSee('Coba lagi dalam 10 menit');
        $checkout->set('code', 'HEMAT50')->call('applyVoucher')->assertHasErrors('code')->assertSet('voucherId', null);
        $this->get('/billing/checkout?plan=lengkap&voucher=HEMAT50')->assertSee('Terlalu banyak kode yang tidak berlaku');

        // Akun lain tidak ikut terkena, dan setelah 10 menit bisa lagi
        [$other] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($other)->test('billing.voucher')->set('code', 'HEMAT50')->call('redeem')->assertHasNoErrors()->assertRedirect();
        $this->travel(11)->minutes();
        TenantContext::set($owner->currentTenant(), 'owner');
        Livewire::actingAs($owner)->test('billing.voucher')->set('code', 'HEMAT50')->call('redeem')->assertHasNoErrors()->assertRedirect();
    }

    public function test_kode_yang_benar_tidak_menghabiskan_jatah(): void
    {
        $this->voucher();
        [$owner] = $this->makeUserWithTenant('owner');
        foreach (range(1, 12) as $i) {
            Livewire::actingAs($owner)->test('billing.voucher')->set('code', 'HEMAT50')->call('redeem')->assertHasNoErrors();
        }
    }

    // ---- PL-20 ----

    public function test_jatah_kasir_dan_admin_ditampilkan_terpisah(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        foreach (['a', 'b', 'c'] as $n) {
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => User::factory()->create()->id, 'role' => 'kasir']);
        }
        $page = Livewire::actingAs($owner)->test('more.plan');
        $usage = collect($page->viewData('usage'))->mapWithKeys(fn ($u) => [$u[1] => [$u[2], $u[3]]]);
        $this->assertSame([3, 2], $usage['Kasir']);
        $this->assertSame([0, 1], $usage['Admin']);
        $this->assertArrayNotHasKey('Kasir & admin', $usage->all());
        $page->assertSee('1 karyawan belum bisa masuk');

        // Paket Gratis dan Lengkap: keduanya nol atau tanpa batas, cukup satu baris
        $page->assertSee('Hanya pemilik')->assertSee('Tanpa batas');
        Site::put('plans', ['trial_days' => null, 'plans' => ['gratis' => ['limits' => ['kasir' => 1]], 'lengkap' => ['limits' => ['admin' => 5]]]]);
        Livewire::actingAs($owner)->test('more.plan')->assertSee('1 kasir, 0 admin')->assertSee('kasir tanpa batas, 5 admin');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active']);
        Site::put('plans', ['trial_days' => null, 'plans' => []]);
        TenantContext::set($tenant->fresh(), 'owner');
        $this->assertSame(['Kasir & admin', 3, null], array_slice(Livewire::actingAs($owner)->test('more.plan')->viewData('usage')[0], 1));
    }

    // ---- PL-21 ----

    public function test_qris_qiospay_yang_habis_waktu_ditulis_kedaluwarsa(): void
    {
        $this->useGateway('qiospay');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
        $this->remote = 'expired';
        $bill = Payment::sole();
        $this->get('/billing/selesai?order_id='.$bill->order_id)->assertOk();

        $this->assertSame(['failed', 'expired'], [$bill->fresh()->status, $bill->fresh()->gateway_status]);
        $this->get('/lainnya/riwayat-bayar')->assertSee('Kedaluwarsa')->assertDontSee('Gagal')
            ->assertSee('Kode bayarnya sudah lewat batas waktu')->assertDontSee('Tidak dibayar sampai');
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->assertSee('Kedaluwarsa');

        // Yang ditolak bank tetap "Gagal", juga setelah lewat sehari
        $denied = new Payment(['status' => 'failed', 'gateway' => 'midtrans', 'gateway_status' => 'deny']);
        $denied->created_at = now()->subDays(2);
        $this->assertFalse($denied->isExpired());
        $denied->gateway_status = 'pending';
        $this->assertTrue($denied->isExpired());
    }

    // ---- PL-22 ----

    public function test_pesan_batas_memakai_istilah_usaha_dan_nama_paket_yang_berlaku(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Warung Uji');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'business_type' => 'fnb', 'trial_ends_at' => null]);
        $this->assertSame('Batas menu Paket Gratis adalah 150. Naikkan paket untuk menambah lagi.', PlanLimits::limitMessage($tenant, 'products'));
        $tenant->business_type = 'retail';
        $this->assertStringContainsString('Batas barang Paket', PlanLimits::limitMessage($tenant, 'products'));

        Site::put('plans', ['trial_days' => null, 'plans' => ['lengkap' => ['name' => 'Juara'], 'gratis' => ['name' => 'Dasar']]]);
        $this->assertSame('Paket Dasar hanya untuk pemilik. Naikkan ke Paket Juara untuk menambah kasir.', PlanLimits::limitMessage($tenant, 'kasir'));
        TenantContext::clear();
        foreach (['/beranda', '/pelanggan', '/lainnya/pengaturan', '/lainnya/paket', '/laporan?dari=2020-01-01&sampai=2020-12-31', '/'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('Paket Lengkap')->assertDontSee('Paket Gratis');
        }
        $this->get('/')->assertSee('Paket Juara')->assertSee('Paket Dasar');
    }

    public function test_karyawan_yang_kehilangan_kursi_membaca_alasan_yang_benar(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner', 'Toko Kursi');
        $staff = collect(range(1, 2))->map(function ($i) use ($tenant) {
            $u = User::factory()->create(['current_tenant_id' => $tenant->id]);
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => 'kasir']);

            return $u;
        });
        Site::put('plans', ['trial_days' => null, 'plans' => ['trial' => ['limits' => ['kasir' => 1]]]]);
        TenantContext::clear();
        $this->actingAs($staff[1])->get('/paket-habis')->assertOk()
            ->assertSeeText('hanya memuat 1 kasir, dan semuanya sudah terisi')->assertSeeText('naik ke Paket Lengkap atau mengurangi akun kasir yang lain')->assertDontSee('hanya untuk pemilik');

        // Sudah di paket berbayar: tidak disuruh naik ke paket yang sama
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);
        Site::put('plans', ['trial_days' => null, 'plans' => ['lengkap' => ['limits' => ['kasir' => 1]]]]);
        TenantContext::clear();
        $this->get('/paket-habis')->assertOk()->assertSeeText('Minta pemilik mengurangi akun kasir yang lain')->assertDontSeeText('naik ke Paket');
    }

    public function test_teks_mode_demo_tidak_menyebut_gateway_yang_tidak_ada(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Mode demo')->assertDontSee('Xendit');
    }

    // ---- PL-23 ----

    public function test_toko_trial_yang_disuspend_tidak_dikirimi_pengingat(): void
    {
        Notification::fake();
        [$suspended, $a] = $this->makeUserWithTenant('owner');
        $a->forceFill(['subscription_status' => Tenant::SUSPENDED, 'trial_ends_at' => now()->addDays(3)])->save();
        [$running, $b] = $this->makeUserWithTenant('owner');
        $b->forceFill(['trial_ends_at' => now()->addDays(3)])->save();
        TenantContext::clear();

        $this->artisan('subscriptions:process')->assertSuccessful();
        Notification::assertSentTo($running, TrialEndingSoon::class);
        Notification::assertNotSentTo($suspended, TrialEndingSoon::class);
    }

    // ---- PL-24 ----

    public function test_simpan_paket_hanya_menyimpan_yang_diubah(): void
    {
        $edit = fn () => Livewire::actingAs($this->admin(), 'admin')->test('admin.plans')->call('edit');
        $edit()->set('form.plans.lengkap.name', 'Juara')->set('form.plans.gratis.limits.products.value', 100)->set('form.plans.gratis.features.discount', false)
            ->call('save')->assertHasNoErrors()
            ->assertSee('bawaan: Lengkap')->assertSee('bawaan 150')->assertSee('(bawaan nyala)');
        $this->assertSame(['trial_days' => null, 'plans' => [
            'gratis' => ['limits' => ['products' => 100], 'features' => ['discount' => false]], 'lengkap' => ['name' => 'Juara'],
        ]], Site::get('plans'));

        // Bawaan diubah di kode: yang tidak disentuh admin ikut berubah, yang diubah admin tetap
        config(['plans.trial_days' => 14, 'plans.plans.gratis.limits.products' => 200, 'plans.plans.gratis.limits.history_days' => 60, 'plans.plans.gratis.features.self_order' => true]);
        $free = PlanLimits::plan('gratis');
        $this->assertSame([100, 60, true, false, 14], [$free['limits']['products'], $free['limits']['history_days'], $free['features']['self_order'], $free['features']['discount'], PlanLimits::trialDays()]);

        // Dikembalikan ke angka bawaan lewat formulir = kembali ikut kode
        $edit()->set('form.plans.lengkap.name', 'Lengkap')->set('form.plans.gratis.limits.products.value', 200)->set('form.plans.gratis.features.discount', true)
            ->set('form.plans.gratis.desc', '')->call('save')
            ->assertHasNoErrors()->assertDontSee('Kembalikan bawaan')->assertDontSee('diubah dari panel ini');
        $this->assertSame([], Site::get('plans')['plans']);
    }

    public function test_salinan_penuh_dari_versi_lama_ditandai_lalu_dirapikan_saat_disimpan(): void
    {
        // Yang tersimpan sebelum perbaikan: semua batas & fitur, walau hanya namanya yang diganti
        $full = collect(config('plans.plans'))->map(fn ($p) => array_intersect_key($p, array_flip(['name', 'desc', 'limits', 'features'])))->all();
        Site::put('plans', ['trial_days' => 30, 'plans' => $full]);
        config(['plans.plans.gratis.limits.products' => 200]);
        $this->assertSame(150, PlanLimits::plan('gratis')['limits']['products']);

        $page = Livewire::actingAs($this->admin(), 'admin')->test('admin.plans')->assertSee('bawaan 200')->assertSee('Kembalikan bawaan');
        $page->call('edit')->call('save')->assertHasNoErrors();
        $this->assertSame(['gratis' => ['limits' => ['products' => 150]]], Site::get('plans')['plans']);
    }

    public function test_simpan_harga_hanya_menyimpan_yang_diubah(): void
    {
        Livewire::actingAs($this->admin(), 'admin')->test('admin.plans')->call('edit')->set('form.promo.label', 'Promo awal')->call('save')->assertHasNoErrors();
        $this->assertSame(['normal' => null, 'price' => null, 'until' => null, 'label' => 'Promo awal'], Site::get('promo'));

        config(['plans.plans.lengkap.price' => 60000, 'plans.plans.lengkap.promo.price' => 40000]);
        $p = PlanLimits::pricing('lengkap');
        $this->assertSame([40000, 60000, 'Promo awal'], [$p['price'], $p['normal'], $p['label']]);
    }

    // ---- PL-25 ----

    public function test_refund_midtrans_dicatat_dan_ditandai_di_panel(): void
    {
        $this->useGateway('midtrans');
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Refund');
        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk();
        $bill = Payment::sole();
        TenantContext::clear();
        $this->midtransNotice($bill, 'settlement');
        $dashboard = fn () => Livewire::actingAs($this->admin(), 'admin')->test('admin.dashboard');
        $this->assertSame([35000, 0], [$dashboard()->viewData('paid30d'), $dashboard()->viewData('todo')['refunded']]);

        $this->midtransNotice($bill, 'refund');
        // "Lunas" yang terkirim ulang tidak menghapus catatannya
        $this->midtransNotice($bill, 'settlement');
        $this->assertSame(['paid', 'refund'], [$bill->fresh()->status, $bill->fresh()->gateway_status]);
        // Paket tidak dicabut otomatis, tim yang memutuskan
        $this->assertTrue($tenant->fresh()->isActive());
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);

        $this->assertSame([0, 1], [$dashboard()->viewData('paid30d'), $dashboard()->viewData('todo')['refunded']]);
        $dashboard()->assertSee('Uang dikembalikan, paket masih aktif');
        [, $other] = $this->makeUserWithTenant('owner', 'Toko Lain');
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenants')->set('filter', 'refunded')->assertSee('Toko Refund')->assertDontSee('Toko Lain');
        $detail = Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id]);
        $detail->assertSee('Dikembalikan')->assertSee('Uang paketnya sudah dikembalikan')->assertDontSee('Lunas');
        TenantContext::clear();
        $this->actingAs($owner, 'web')->get('/lainnya/riwayat-bayar')->assertSee('Dikembalikan')->assertDontSee('Lunas');

        // Sudah ditangani: disuspend, jadi tidak perlu tindakan lagi
        $detail->call('suspend');
        $this->assertSame(0, $dashboard()->viewData('todo')['refunded']);
    }

    public function test_batal_dan_refund_sebagian_setelah_lunas(): void
    {
        $this->useGateway('midtrans');
        foreach (['cancel' => 0, 'chargeback' => 0, 'partial_refund' => 35000] as $status => $received) {
            Payment::query()->delete();
            [$owner, $tenant] = $this->makeUserWithTenant('owner');
            $bill = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
            TenantContext::clear();
            $this->midtransNotice($bill, 'settlement');
            $this->midtransNotice($bill, $status);
            $this->assertTrue($bill->fresh()->isRefunded(), $status);
            $this->assertSame($received, (int) Payment::withoutGlobalScopes()->received()->sum('amount'), $status);
            $this->assertSame(1, Tenant::whereRefunded()->whereKey($tenant->id)->count(), $status);
            $page = $this->actingAs($owner)->get('/lainnya/riwayat-bayar')->assertSee('Dikembalikan')->assertDontSee('Lunas');
            $received ? $page->assertSee('Dikembalikan sebagian') : $page->assertDontSee('Dikembalikan sebagian');
            TenantContext::clear();
        }

        // Batal sebelum dibayar tetap tagihan gagal biasa
        [, $tenant] = $this->makeUserWithTenant('owner');
        $bill = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        TenantContext::clear();
        $this->midtransNotice($bill, 'cancel');
        $this->assertSame(['failed', false], [$bill->fresh()->status, $bill->fresh()->isRefunded()]);
    }
}

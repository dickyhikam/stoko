<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\DiningTable;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Uang di kasir: temuan QC KT-7, KT-8, KT-9, KT-21, KT-26, WD-16, BR-21, SP-14. */
class UangKasirTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private Tenant $tenant;
    private ShiftService $shifts;
    private SaleService $sales;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-01 08:00:00');
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner', 'Toko Uji');
        $this->kasir = $this->member('Ana');
        $this->shifts = app(ShiftService::class);
        $this->sales = app(SaleService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function member(string $name): User
    {
        $u = User::create(['name' => $name, 'email' => Str::lower(Str::random(8)).'@uji.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $this->tenant->id, 'user_id' => $u->id, 'role' => 'kasir']);
        $u->forceFill(['current_tenant_id' => $this->tenant->id])->save();

        return $u;
    }

    private function as(User $user): void
    {
        TenantContext::set($this->tenant, $user->is($this->owner) ? 'owner' : 'kasir');
        $this->actingAs($user);
    }

    private function product(int $price, array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Barang '.uniqid(), 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => 50, 'min_stock' => 0]);
    }

    private function sell(Product $p, int $paid, array $meta = [], int $qty = 1): Sale
    {
        return $this->sales->checkout([['product_id' => $p->id, 'qty' => $qty]], $paid, $meta);
    }

    private function expected(CashierShift $shift): int
    {
        return $this->shifts->summary($shift->fresh())['expected'];
    }

    // ---- KT-7: pelunasan hutang ----

    public function test_pelunasan_hutang_masuk_laci_yang_menerima_uangnya(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $this->as($this->kasir);
        $ana = $this->shifts->open($this->kasir, 100000);
        $this->sell($this->product(100000), 20000, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertSame(120000, $this->expected($ana));

        // Pemilik punya laci sendiri: bawaannya masuk ke sana
        $this->as($this->owner);
        $own = $this->shifts->open($this->owner, 50000);
        Livewire::actingAs($this->owner)->test('customers.detail', ['id' => $c->id])->call('openPayment')
            ->assertSet('payDrawer', (string) $own->id)
            ->set('payAmount', 30000)->call('recordPayment')->assertHasNoErrors()
            // Uangnya diserahkan ke Ana
            ->call('openPayment')->set('payAmount', 10000)->set('payDrawer', (string) $ana->id)->call('recordPayment')
            // Transfer: tidak masuk laci siapa pun
            ->call('openPayment')->set('payAmount', 40000)->set('payDrawer', '')->call('recordPayment');

        $this->assertSame([130000, 80000], [$this->expected($ana), $this->expected($own)]);
        $sum = $this->shifts->summary($ana);
        $this->assertSame([20000, 10000, 80000], [$sum['cash'], $sum['repaid'], $sum['debt']]);
        $this->assertSame(0, (int) $c->fresh()->debt_balance);
        $this->actingAs($this->kasir)->get('/shift')->assertOk()->assertSee('Pelunasan hutang');
    }

    public function test_pelunasan_besoknya_masuk_shift_yang_sedang_jaga_dan_laci_tertutup_ditolak(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $this->as($this->kasir);
        $old = $this->shifts->open($this->kasir, 100000);
        $this->sell($this->product(100000), 20000, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->travelTo('2026-12-01 16:00:00');
        $this->shifts->close($old, 120000);

        $this->travelTo('2026-12-02 08:00:00');
        $today = $this->shifts->open($this->kasir, 100000);
        $this->as($this->owner);
        Livewire::actingAs($this->owner)->test('customers.detail', ['id' => $c->id])->call('openPayment')
            ->assertSet('payDrawer', (string) $today->id)->assertSee('Laci Ana')
            ->set('payDrawer', (string) $old->id)->call('recordPayment')->assertHasErrors('payDrawer')
            ->set('payDrawer', (string) $today->id)->call('recordPayment')->assertHasNoErrors();

        $this->assertSame([180000, 120000], [$this->expected($today), $this->expected($old)]);
        $this->assertSame(1, CustomerPayment::count());
    }

    // ---- KT-8: pembatalan ----

    public function test_batal_transaksi_shift_lama_mengurangi_laci_yang_dipilih(): void
    {
        $this->as($this->kasir);
        $p = $this->product(50000);
        $old = $this->shifts->open($this->kasir, 100000);
        [$a, $b] = [$this->sell($p, 50000), $this->sell($p, 50000)];
        $this->travelTo('2026-12-01 16:00:00');
        $this->shifts->close($old, 200000);

        $this->travelTo('2026-12-02 08:00:00');
        $today = $this->shifts->open($this->kasir, 20000);
        $this->as($this->owner);
        Livewire::actingAs($this->owner)->test('sales.detail', ['id' => $a->id])->call('openVoid')
            ->assertSet('refundDrawer', (string) $today->id)->assertSee('Rp 50.000 dikembalikan dari')
            ->set('voidReason', 'barang dikembalikan')->call('void')->assertHasNoErrors()->assertSee('dikembalikan dari laci Ana');
        // Salah input kemarin: tidak ada uang yang keluar hari ini
        Livewire::actingAs($this->owner)->test('sales.detail', ['id' => $b->id])->call('openVoid')
            ->set('refundDrawer', '')->set('voidReason', 'salah input')->call('void')->assertHasNoErrors();

        // 20.000 − 50.000: hitungan boleh minus dan shift tetap bisa ditutup
        $this->assertSame(-30000, $this->expected($today));
        $this->assertSame(-30000, (int) $this->shifts->close($today, 0)->fresh()->expected_cash);
        $this->assertSame(200000, (int) $old->fresh()->expected_cash);
    }

    public function test_batal_di_shift_yang_sama_tetap_netral_dan_non_tunai_tidak_menyentuh_laci(): void
    {
        $this->as($this->kasir);
        $p = $this->product(50000);
        $shift = $this->shifts->open($this->kasir, 100000);
        $cash = $this->sell($p, 70000);
        $qris = $this->sell($p, 50000, ['payment_method' => 'qris']);
        $this->assertSame(150000, $this->expected($shift));

        $this->sales->void($cash, 'salah input', $this->owner, '');
        $this->sales->void($qris, 'salah input', $this->owner);

        $sum = $this->shifts->summary($shift);
        $this->assertSame([100000, 50000, 50000, 0, 0], [$sum['expected'], $sum['cash'], $sum['refund'], $sum['qris'], $sum['count']]);
        $this->assertNull($qris->fresh()->refund_cash);
    }

    public function test_batal_hutang_yang_sudah_dicicil_mengembalikan_uang_muka_dan_cicilan(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $this->as($this->kasir);
        $shift = $this->shifts->open($this->kasir, 100000);
        $sale = $this->sell($this->product(100000), 20000, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->as($this->owner);
        Livewire::actingAs($this->owner)->test('customers.detail', ['id' => $c->id])->call('openPayment')->set('payAmount', 30000)->call('recordPayment');
        $this->assertSame(150000, $this->expected($shift));

        $this->sales->void($sale->fresh(), 'barang dikembalikan', $this->owner);

        $this->assertSame(100000, $this->expected($shift));
    }

    // ---- KT-9: transaksi offline ----

    private function offline(Product $p, int $hoursAgo): Sale
    {
        $now = now()->getTimestampMs();
        $res = $this->fnbCheckout($this->kasir, [['product_id' => $p->id, 'qty' => 1]],
            ['paid' => 30000, 'occurred_at' => $now - $hoursAgo * 3_600_000], offline: true, sentAt: $now);
        $this->assertTrue($res['ok'], json_encode($res));
        TenantContext::set($this->tenant, 'kasir');

        return Sale::findOrFail($res['sale']['id']);
    }

    public function test_transaksi_offline_susulan_menambah_shift_yang_sudah_tutup(): void
    {
        $this->as($this->kasir);
        $p = $this->product(30000);
        $old = $this->shifts->open($this->kasir, 100000);
        $this->travelTo('2026-12-01 12:00:00');
        $this->assertSame(30000, $this->shifts->close($old, 130000)->difference());

        $this->travelTo('2026-12-01 13:00:00');
        $new = $this->shifts->open($this->kasir, 130000);
        $this->offline($p, 3);

        $old = $old->fresh();
        $this->assertSame([130000, 30000, 0], [(int) $old->expected_cash, (int) $old->late_cash, $old->difference()]);
        $this->assertSame(130000, $this->expected($new));
        $this->actingAs($this->kasir)->get('/shift')->assertSee('transaksi offline yang baru terkirim');
    }

    public function test_waktu_offline_yang_dimundurkan_tetap_masuk_laci_shift_berjalan(): void
    {
        $this->as($this->kasir);
        $shift = $this->shifts->open($this->kasir, 100000);
        $this->travelTo('2026-12-01 12:00:00');

        $sale = $this->offline($this->product(30000), 5);
        $this->offline($this->product(30000), 1);

        $this->assertSame('2026-12-01 07:00', $sale->paid_at->format('Y-m-d H:i'));   // laporan tetap memakai waktu kejadian
        $this->assertSame(160000, $this->expected($shift));
    }

    // ---- KT-21: transaksi ganda ----

    public function test_proses_diulang_setelah_jawaban_hilang_tidak_membuat_transaksi_ganda(): void
    {
        $this->as($this->kasir);
        [$p, $q] = [$this->product(10000), $this->product(5000)];
        $c = Livewire::actingAs($this->kasir)->test('sales.pos')->call('addToCart', $p->id)->set('paid', 10000);
        $key = $c->get('cartKey');
        // Server sudah menyimpan, tetapi layar kasir masih memegang keranjang & ID yang sama
        $first = $this->sell($p, 10000, ['client_uuid' => $key]);

        $c->call('save')->assertSet('showSuccess', true)->assertSet('cart', []);
        $this->assertSame([1, 49], [Sale::count(), (int) $p->fresh()->stock]);
        $this->assertSame($first->id, $c->get('lastSale')['id']);

        // Transaksi berikutnya yang isinya sama persis tetap transaksi baru
        $this->assertNotSame($key, $c->get('cartKey'));
        $c->call('addToCart', $p->id)->set('paid', 10000)->call('save');
        $this->assertSame(2, Sale::count());

        // Keranjang ditambah barang setelah jawaban hilang: kasir diberi tahu, tidak hilang diam-diam
        $c->set('showSuccess', false)->call('addToCart', $p->id);
        $this->sell($p, 10000, ['client_uuid' => $c->get('cartKey')]);
        $c->call('addToCart', $q->id)->set('paid', 15000)->call('save')
            ->assertSet('showSuccess', false)->assertDispatched('toast', type: 'warning');
        $this->assertSame(3, Sale::count());
        $this->assertCount(2, $c->get('cart'));
        $c->call('remove', 0)->set('paid', 5000)->call('save')->assertSet('showSuccess', true);
        $this->assertSame([4, 5000], [Sale::count(), (int) Sale::latest('id')->first()->total_amount]);
    }

    public function test_keranjang_yang_dipindah_ke_kasir_darurat_dikenali_server(): void
    {
        $this->as($this->kasir);
        $p = $this->product(10000);
        $key = Livewire::actingAs($this->kasir)->test('sales.pos')->call('addToCart', $p->id)->set('paid', 10000)->get('cartKey');
        $this->sell($p, 10000, ['client_uuid' => $key]);

        $res = $this->fnbCheckout($this->kasir, [['product_id' => $p->id, 'qty' => 1]], ['uuid' => $key, 'paid' => 10000], offline: true);

        $this->assertTrue($res['ok']);
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());
    }

    // ---- WD-16: pesan dari meja ----

    public function test_pesanan_meja_yang_dikirim_ulang_tersimpan_sekali(): void
    {
        $this->tenant->update(['business_type' => 'fnb']);
        TenantContext::set($this->tenant->fresh(), 'owner');
        $menu = $this->product(13000, ['track_stock' => false]);
        [$t1, $t2] = [DiningTable::create(['name' => 'Meja 1']), DiningTable::create(['name' => 'Meja 2'])];
        auth()->logout();
        $items = [['product_id' => $menu->id, 'qty' => 2, 'note' => ' pedas ', 'modifiers' => []]];
        $uuid = (string) Str::uuid();
        $send = fn (DiningTable $t, array $items, ?string $id) => Livewire::test('self-order.menu', ['token' => $t->qr_token])
            ->call('placeOrder', $items, 'Budi', $id)->effects['returns'][0];

        // Kiriman ulang berkali-kali: tetap satu pesanan, dan tidak menghabiskan jatah pembatas
        foreach (range(1, 7) as $_) {
            $this->assertSame(['ok' => true], $send($t1, $items, $uuid));
        }
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());
        $this->assertSame([Sale::withoutGlobalScopes()->first()->id], session('self_orders'));

        // Isi diubah setelah terkirim → diberi tahu; ID milik meja lain → ditolak
        $changed = $send($t1, [['product_id' => $menu->id, 'qty' => 3]], $uuid);
        $this->assertFalse($changed['ok']);
        $this->assertStringContainsString('sudah masuk', $changed['message']);
        $this->assertFalse($send($t2, $items, $uuid)['ok']);
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());

        // ID baru, atau halaman lama tanpa ID, tetap jalan
        $this->assertTrue($send($t1, $items, (string) Str::uuid())['ok']);
        $this->assertTrue($send($t1, $items, null)['ok']);
        $this->assertSame(3, Sale::withoutGlobalScopes()->count());
    }

    // ---- BR-21: titik ribuan ----

    public function test_titik_ribuan_di_pembelian_opname_dan_tambah_cepat(): void
    {
        $this->as($this->owner);
        $p = $this->product(20000);

        Livewire::actingAs($this->owner)->test('purchases.create')->call('addProduct', $p->id)
            ->call('updateItem', 0, 'price', '15.000')->call('updateItem', 0, 'qty', '1.200')
            ->assertSet('items.0.price', 15000)->assertSet('items.0.qty', 1200)->assertSee('Rp 18.000.000')
            ->call('updateItem', 0, 'qty', '')->assertSet('items.0.qty', 1)
            ->call('updateItem', 0, 'price', 17500)->assertSet('items.0.price', 17500);

        Livewire::actingAs($this->owner)->test('opname.create')->call('addProduct', $p->id)
            ->call('setActual', 0, '1.200')->assertSet('items.0.actual', 1200)
            ->call('setActual', 0, '')->assertSet('items.0.counted', false)->assertSet('items.0.actual', 50);   // dikosongkan = belum dihitung, selisihnya nol
    }

    // ---- SP-14: poin ----

    public function test_poin_hutang_baru_diberikan_saat_lunas(): void
    {
        $this->as($this->owner);
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 10]);
        $c = Customer::create(['name' => 'Bu Tini']);
        $sale = $this->sell($this->product(100000), 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertSame(0, (int) $c->fresh()->points);

        $page = Livewire::actingAs($this->owner)->test('customers.detail', ['id' => $c->id]);
        $page->call('openPayment')->set('payAmount', 60000)->call('recordPayment');
        $this->assertSame(0, (int) $c->fresh()->points);
        $page->call('openPayment')->call('recordPayment');
        $this->assertSame([10, 10], [(int) $c->fresh()->points, (int) $sale->fresh()->points_earned]);
    }

    // ---- KT-26 ----

    public function test_jam_buka_shift_tidak_berubah_saat_ditutup(): void
    {
        $this->as($this->kasir);
        $shift = $this->shifts->open($this->kasir, 0);
        $this->travelTo('2026-12-01 16:00:00');
        $this->shifts->close($shift, 0);

        $this->assertSame('2026-12-01 08:00:00', $shift->fresh()->opened_at->format('Y-m-d H:i:s'));
    }
}

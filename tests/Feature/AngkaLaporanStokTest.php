<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IngredientPurchaseService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Services\StockControlService;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Angka laporan dan stok: temuan QC LP-2, LP-3, LP-8, BR-3, DP-3. */
class AngkaLaporanStokTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-02 10:00:00');
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner', 'Toko Uji');
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function product(string $name, int $buy, int $sell, int $stock = 100): Product
    {
        return Product::create(['name' => $name, 'unit' => 'pcs', 'purchase_price' => $buy, 'selling_price' => $sell, 'stock' => $stock, 'min_stock' => 0]);
    }

    public function test_rugi_ditampilkan_minus_di_semua_laporan(): void
    {
        $p = $this->product('Obral', 10000, 8000);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 8000);

        Livewire::test('dashboard.index')->assertSee('−Rp 2.000');
        Livewire::test('reports.index')->assertSee('−Rp 2.000')->assertSee('Margin −25%');
        Livewire::test('reports.branches')->assertSee('−Rp 2.000')->assertDontSee('Rp -2.000');
        $this->get(route('reports.print', ['period' => 'today']))->assertOk()->assertSee('−Rp 2.000')->assertDontSee('Rp -2.000');
    }

    public function test_untung_biasa_tetap_tanpa_tanda(): void
    {
        $p = $this->product('Gula', 8000, 10000);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000);

        Livewire::test('reports.index')->assertSee('Rp 2.000')->assertSee('Margin 20%')->assertDontSee('−Rp');
        Livewire::test('dashboard.index')->assertSee('Rp 2.000')->assertDontSee('−Rp');
    }

    public function test_uang_muka_hutang_masuk_tunai_dan_cicilan_tidak_mengubahnya(): void
    {
        $shift = app(ShiftService::class)->open($this->owner, 0);
        $p = $this->product('Beras', 7000, 10000);
        $c = Customer::create(['name' => 'Bu Tini']);
        $pos = app(SaleService::class);
        $pos->checkout([['product_id' => $p->id, 'qty' => 1]], 20000);                                    // tunai 10.000, kembali 10.000
        $debt = $pos->checkout([['product_id' => $p->id, 'qty' => 1]], 4000, ['customer_id' => $c->id, 'allow_debt' => true]);  // uang muka 4.000
        $this->assertSame('hutang', $debt->payment_method);

        $expected = ['tunai' => ['count' => 2, 'total' => 14000], 'hutang' => ['count' => 1, 'total' => 6000]];
        $this->assertSame($expected, SalesReport::byPayment(now()->startOfDay(), now()->endOfDay())->all());

        // Cicilan menaikkan paid_amount, tetapi bukan penjualan tunai hari itu
        Livewire::test('customers.detail', ['id' => $c->id])->set('payAmount', 1000)->call('recordPayment')->assertHasNoErrors();
        $this->assertSame(1000, (int) CustomerPayment::sum('amount'));
        $this->assertSame(5000, (int) $debt->fresh()->paid_amount);
        $this->assertSame($expected, SalesReport::byPayment(now()->startOfDay(), now()->endOfDay())->all());

        // Sama dengan Shift, dan jumlahnya tetap total penjualan
        $summary = app(ShiftService::class)->summary($shift->fresh());
        $this->assertSame([14000, 6000], [$summary['cash'], $summary['debt']]);
        $this->assertSame($expected, SalesReport::build(now()->startOfDay(), now()->endOfDay())['byPayment']->all());

        $methods = collect(Livewire::test('dashboard.index')->viewData('methods'))->pluck('total', 'key');
        $this->assertSame([14000, 6000], [$methods['tunai'], $methods['hutang']]);
        $this->assertSame($expected, Livewire::test('reports.index')->viewData('byPayment')->all());
    }

    public function test_metode_bayar_hanya_menghitung_toko_sendiri_dan_bukan_yang_batal(): void
    {
        $p = $this->product('Beras', 7000, 10000);
        $c = Customer::create(['name' => 'Bu Tini']);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 4000, ['customer_id' => $c->id, 'allow_debt' => true]);
        app(SaleService::class)->void($sale, 'Salah input', $this->owner);
        $this->assertSame([], SalesReport::byPayment(now()->startOfDay(), now()->endOfDay())->all());

        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 4000, ['customer_id' => $c->id, 'allow_debt' => true]);
        [$other] = $this->makeUserWithTenant('owner', 'Toko Lain');
        $this->actingAs($other);
        $this->assertSame([], SalesReport::byPayment(now()->startOfDay(), now()->endOfDay())->all());
    }

    public function test_set_stok_dan_opname_menyimpan_selisih_yang_sama_artinya(): void
    {
        $p = $this->product('Gula', 1, 2, 80);
        $set = fn (int $qty) => Livewire::test('products.index')->call('openStock', $p->id)
            ->set('stockType', 'adjust')->set('stockQty', $qty)->call('saveStock')->assertHasNoErrors();

        $set(50);
        $this->assertSame([-30, 50, 50], [StockMovement::sole()->quantity, StockMovement::sole()->stock_after, $p->fresh()->stock]);
        $set(50);   // sudah 50: tidak ada yang berubah, jadi tidak dicatat
        $this->assertSame(1, StockMovement::count());

        Livewire::test('opname.create')
            ->call('addProduct', $p->id)->call('setActual', 0, 47)->call('save', 'post');
        $this->assertSame(47, $p->fresh()->stock);

        Livewire::test('reports.stock-movements')->assertSee('−30')->assertSee('jadi 50')->assertSee('−3')->assertSee('jadi 47')->assertDontSee('+50');
        Livewire::test('reports.activity')->assertSee('−30 pcs, stok jadi 50 pcs')->assertSee('−3 pcs, stok jadi 47 pcs')->assertDontSee('disetel jadi');
    }

    public function test_catatan_lama_tetap_terbaca_benar(): void
    {
        $p = $this->product('Gula', 1, 2, 47);
        StockMovement::create(['product_id' => $p->id, 'type' => 'adjust', 'quantity' => 50]);
        StockMovement::create(['product_id' => $p->id, 'type' => 'adjust', 'quantity' => -3, 'note' => 'Opname SO-20261201-0001', 'reference_id' => 1]);
        $this->assertArrayNotHasKey('stock_after', ActivityLog::where('action', 'stock.changed')->first()->changes);

        Livewire::test('reports.stock-movements')->assertSee('Jadi 50')->assertDontSee('+50')->assertSee('−3');
        Livewire::test('reports.activity')->assertSee('Stok disetel jadi 50 pcs')->assertSee('−3 pcs penyesuaian')->assertDontSee('jadi -3');
    }

    public function test_batal_belanja_mengambil_dari_gudang_dulu_sisanya_dari_dapur(): void
    {
        $this->tenant->forceFill(['business_type' => 'fnb'])->save();
        TenantContext::set($this->tenant->fresh(), 'owner');
        $ctrl = app(StockControlService::class);
        $stock = fn (Ingredient $i) => [$i->fresh()->stock, $i->fresh()->storeroom_stock];

        // Sebagian sudah dikeluarkan ke dapur
        $ctrl->setStoreroom(true);
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'stock' => 300]);
        $buy = $this->buy($ayam);
        $ctrl->transfer($ayam->fresh(), 2000);
        app(IngredientPurchaseService::class)->void($buy->fresh());
        $this->assertSame([300, 0], $stock($ayam));
        $this->assertSame(['storeroom' => -1000, 'kitchen' => -2000],
            IngredientMovement::where('type', 'out')->orderBy('id')->pluck('quantity', 'location')->all());

        // Masih utuh di gudang: dapur tidak disentuh
        $ikan = Ingredient::create(['name' => 'Ikan', 'unit' => 'gram', 'stock' => 300]);
        app(IngredientPurchaseService::class)->void($this->buy($ikan)->fresh());
        $this->assertSame([300, 0], $stock($ikan));

        // Mode gudang dimatikan sebelum dibatalkan
        $teh = Ingredient::create(['name' => 'Teh', 'unit' => 'gram', 'stock' => 300]);
        $buy = $this->buy($teh);
        $ctrl->setStoreroom(false);
        app(IngredientPurchaseService::class)->void($buy->fresh());
        $this->assertSame([300, 0], $stock($teh));
    }

    private function buy(Ingredient $i): IngredientPurchase
    {
        return app(IngredientPurchaseService::class)->record(
            ['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $i->id, 'packs' => 3, 'pack_size' => 1000, 'pack_price' => 40000]]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\BusinessCost;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RecipeItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesChannel;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RecipeService;
use App\Support\BusinessAdvice;
use App\Support\BusinessAnalysis;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class BusinessAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    /** Toko buka tiap hari sejak 1 Juni; sekarang 16 Juni siang. Juni = 30 hari, jadi pembagiannya bulat. */
    private function open(string $type = 'toko', string $now = '2026-06-16 12:00'): void
    {
        $this->travelTo(Carbon::parse($now));
        [$this->user, $this->tenant] = $this->makeUserWithTenant('owner');
        $this->tenant->forceFill(['business_type' => $type, 'trial_ends_at' => now()->addDays(20)])->save();
    }

    private function product(string $name, int $price, int $cost, array $extra = []): Product
    {
        $p = Product::create($extra + ['name' => $name, 'selling_price' => $price, 'purchase_price' => $cost, 'stock' => 0, 'unit' => 'pcs', 'is_active' => true]);
        $p->forceFill(['created_at' => '2026-01-01'])->save();

        return $p;
    }

    private function sell(Product $product, int $qty, string $at, array $sale = [], ?int $cost = null): Sale
    {
        $total = $product->selling_price * $qty;
        $s = Sale::create($sale + [
            'invoice_number' => 'INV-'.uniqid(), 'total_amount' => $total, 'paid_amount' => $total, 'change_amount' => 0,
            'payment_method' => 'tunai', 'status' => Sale::STATUS_COMPLETED,
        ]);
        $s->forceFill(['created_at' => $at, 'paid_at' => $at])->save();
        SaleItem::create(['sale_id' => $s->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'purchase_price' => $cost ?? $product->purchase_price, 'selling_price' => $product->selling_price, 'quantity' => $qty, 'subtotal' => $total]);

        return $s;
    }

    /** Satu penjualan tiap hari jam 10 pagi. */
    private function daily(Product $product, int $qty, string $from, string $to, array $sale = []): void
    {
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $this->sell($product, $qty, $d->toDateString().' 10:00:00', $sale);
        }
    }

    private function costs(array $items, string $month = '2026-06'): void
    {
        BusinessCost::updateOrCreate(['month' => $month], ['items' => array_map(
            fn ($i) => ['kind' => $i[3] ?? 'other', 'name' => $i[0], 'amount' => $i[1], 'period' => $i[2]], $items)]);
    }

    private function titles(array $a, string $key = 'todos'): string
    {
        return implode(' | ', array_column($a[$key], 'title'));
    }

    // ===== Laba rugi =====

    public function test_laba_bersih_bulan_berjalan_biaya_dihitung_sampai_hari_ini(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-06-01', '2026-06-16');   // laba kotor 30.000 sehari
        $this->costs([['Sewa', 300_000, 'month'], ['Iuran', 1_000, 'day'], ['Pajak', 120_000, 'year'], ['Sampah', 7_000, 'week'], ['Etalase', 50_000, 'once']]);

        $a = BusinessAnalysis::month();

        $this->assertSame([1_600_000, 1_120_000, 480_000], [$a['sales'], $a['hpp'], $a['gross']]);
        $this->assertEquals(['Sewa' => 160_000, 'Etalase' => 50_000, 'Sampah' => 16_000, 'Iuran' => 16_000, 'Pajak' => 5_333], collect($a['costs'])->pluck('amount', 'name')->all());
        $this->assertSame(480_000 - 247_333, $a['net']);
        // Sebulan penuh: 300.000 + 30.000 + 10.000 + 30.000 + 50.000
        $this->assertSame(420_000, $a['fullCost']);
        // Hari ini belum selesai: perkiraan dari 15 hari penuh, 30.000 x 30 - 420.000
        $this->assertSame(480_000, $a['forecast']);
        $this->assertSame('up', $a['verdict']);
        $this->assertSame(100_000, (int) $a['perDay']);
        $this->assertSame((int) ceil(420_000 / .3 / 30), $a['need']);
        // 420.000 / 30.000 = hari ke-14
        $this->assertTrue($a['coverage']['done']);
        $this->assertSame('2026-06-14', $a['coverage']['date']->toDateString());
    }

    public function test_biaya_belum_tertutup_diperkirakan_tanggalnya(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-06-01', '2026-06-16');
        $this->costs([['Sewa', 600_000, 'month']]);

        $c = BusinessAnalysis::month()['coverage'];

        $this->assertFalse($c['done']);
        $this->assertSame('2026-06-20', $c['date']->toDateString());
        $this->assertSame([80, 120_000], [$c['percent'], $c['left']]);

        $this->costs([['Sewa', 3_000_000, 'month']]);
        $a = BusinessAnalysis::month();
        $this->assertNull($a['coverage']['date']);
        $this->assertSame('down', $a['verdict']);
        $this->assertStringContainsString('Arahnya rugi', $this->titles($a, 'results'));
        $this->assertStringContainsString('Perlu jualan', $this->titles($a));
    }

    public function test_bulan_pertama_biaya_hanya_sejak_mulai_jualan(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-05-22', '2026-06-16');
        $this->costs([['Sewa', 310_000, 'month']], '2026-05');

        $a = BusinessAnalysis::month('2026-05');

        $this->assertTrue($a['partial']);
        $this->assertSame([10, 10], [$a['days'], $a['planDays']]);
        $this->assertSame([100_000, 310_000], [$a['costs'][0]['amount'], $a['costs'][0]['monthly']]);
        $this->assertSame(200_000, $a['net']);
        $this->assertSame('profit', $a['verdict']);
    }

    public function test_pagi_sebelum_buka_hari_ini_tidak_dihitung(): void
    {
        $this->open(now: '2026-06-16 06:00');
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-06-01', '2026-06-15');
        $this->costs([['Sewa', 300_000, 'month']]);

        $a = BusinessAnalysis::month();

        $this->assertSame('2026-06-15', $a['to']->toDateString());
        $this->assertSame([15, 150_000], [$a['days'], $a['costs'][0]['amount']]);
        $this->assertSame(600_000, $a['forecast']);
    }

    public function test_transaksi_batal_dan_belum_dibayar_tidak_ikut(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->sell($p, 1, '2026-06-10 10:00:00');
        $this->sell($p, 5, '2026-06-10 11:00:00', ['status' => Sale::STATUS_VOID]);
        $this->sell($p, 5, '2026-06-10 12:00:00', ['status' => 'open']);

        $a = BusinessAnalysis::month();

        $this->assertSame([10_000, 7_000, 1], [$a['sales'], $a['hpp'], $a['trx']]);
    }

    public function test_terjual_sebelum_modal_diisi_memakai_modal_sekarang(): void
    {
        $this->open();
        $p = $this->product('Gula', 10_000, 8_000);
        $this->daily($p, 1, '2026-06-01', '2026-06-06');
        SaleItem::query()->update(['purchase_price' => 0]);

        $a = BusinessAnalysis::month();

        $this->assertSame(48_000, $a['hpp']);
        $this->assertSame(0.0, (float) $a['unknown']);
    }

    public function test_jual_di_bawah_modal_tidak_error_dan_laba_minus(): void
    {
        $this->open();
        $this->daily($this->product('Telur', 25_000, 27_000), 1, '2026-06-01', '2026-06-16');
        $this->costs([]);

        $a = BusinessAnalysis::month();

        $this->assertSame(-32_000, $a['net']);
        $this->assertStringContainsString('Telur dijual di bawah modal', $this->titles($a));
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Arahnya rugi');
        $this->actingAs($this->user)->get('/laporan')->assertOk();
        $this->actingAs($this->user)->get('/')->assertOk();
    }

    // ===== Warung =====

    public function test_potongan_ojol_dan_kresek_ikut_dipotong(): void
    {
        $this->open('fnb');
        $p = $this->product('Nasi Goreng', 20_000, 8_000);
        SalesChannel::create(['code' => 'gofood', 'is_active' => true, 'commission_percent' => 25]);
        $bag = Ingredient::create(['name' => 'Kresek', 'unit' => 'pcs', 'pack_size' => 100, 'pack_price' => 20_000, 'stock' => 100]);
        $this->tenant->forceFill(['fnb_settings' => ['order_packaging' => [$bag->id => 1]]])->save();

        $this->sell($p, 1, '2026-06-10 10:00:00');
        $this->sell($p, 1, '2026-06-10 11:00:00', ['channel' => 'gofood', 'order_type' => 'takeaway']);
        $this->sell($p, 1, '2026-06-10 12:00:00', ['channel' => 'shopeefood', 'order_type' => 'takeaway']);   // belum diatur: 20%

        $a = BusinessAnalysis::month();

        $this->assertSame(9_000, $a['fee']);
        $this->assertSame(24_000 + 400, $a['hpp']);
        $this->assertSame(60_000 - 9_000 - 24_400, $a['gross']);
    }

    public function test_saran_harga_ojol_yang_belum_menutup_potongan(): void
    {
        $this->open('fnb');
        $p = $this->product('Nasi Goreng', 20_000, 8_000);
        $this->daily($p, 2, '2026-06-01', '2026-06-16', ['channel' => 'gofood']);
        $channel = SalesChannel::create(['code' => 'gofood', 'is_active' => true, 'markup_percent' => 0, 'commission_percent' => 20]);

        $this->assertStringContainsString('belum menutup potongannya', $this->titles($a = BusinessAnalysis::month()));
        $this->assertSame([16_000, 25], [$a['items']['ojol']['gofood']['received'], $a['items']['ojol']['gofood']['markup']]);

        $channel->update(['markup_percent' => 25]);
        $this->assertStringNotContainsString('belum menutup potongannya', $this->titles(BusinessAnalysis::month()));
    }

    public function test_bahan_susut_dari_hitung_sisa_dan_hitung_ulang(): void
    {
        $this->open('fnb');
        $p = $this->product('Ayam Goreng', 20_000, 0);
        $chicken = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40_000, 'stock' => 10_000]);
        $oil = Ingredient::create(['name' => 'Minyak', 'unit' => 'ml', 'pack_size' => 1000, 'pack_price' => 20_000, 'stock' => 5_000]);
        RecipeItem::create(['product_id' => $p->id, 'ingredient_id' => $chicken->id, 'quantity' => 200]);
        $p->update(['purchase_price' => 8_000]);
        $this->daily($p, 2, '2026-06-01', '2026-06-16');
        $count = IngredientCount::create(['user_id' => $this->user->id, 'loss_value' => 0]);
        $count->items()->create(['ingredient_id' => $chicken->id, 'expected' => 1000, 'counted' => 500, 'used_today' => 0, 'unit_cost' => 40]);   // -20.000
        $count->items()->create(['ingredient_id' => $oil->id, 'expected' => 1000, 'counted' => 1500, 'used_today' => 0, 'unit_cost' => 20]);      // lebih: tidak menutup susut ayam
        app(RecipeService::class)->adjust($chicken, 9_900);   // hitung ulang: -100 gram = -4.000

        $a = BusinessAnalysis::month();

        $this->assertSame(24_000, $a['shrink']);
        $this->assertStringContainsString('Bahan susut', $this->titles($a));
    }

    // ===== Toko =====

    public function test_barang_hilang_dari_opname_dan_stok_keluar(): void
    {
        $this->open();
        $p = $this->product('Susu', 10_000, 8_000);
        $q = $this->product('Roti', 5_000, 4_000);
        $this->daily($p, 1, '2026-06-01', '2026-06-16');
        $opname = StockOpname::create(['reference_number' => 'SO-1', 'user_id' => $this->user->id, 'status' => 'posted', 'posted_at' => now()]);
        $opname->items()->create(['product_id' => $p->id, 'product_name' => 'Susu', 'expected_stock' => 5, 'actual_stock' => 2, 'difference' => -3]);   // -24.000
        $opname->items()->create(['product_id' => $q->id, 'product_name' => 'Roti', 'expected_stock' => 5, 'actual_stock' => 7, 'difference' => 2]);      // +8.000
        StockMovement::create(['product_id' => $q->id, 'type' => 'out', 'quantity' => 1, 'stock_before' => 7, 'stock_after' => 6, 'note' => 'kedaluwarsa', 'user_id' => $this->user->id]);   // -4.000

        $this->assertSame(20_000, BusinessAnalysis::month()['shrink']);
    }

    public function test_laba_ditelusuri_jadi_stok_dan_hutang(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 10, '2026-06-01', '2026-06-16');
        $this->costs([]);
        $this->assertNull(BusinessAnalysis::month()['cash']);   // belanja tidak dicatat: tidak bisa ditelusuri

        Purchase::create(['reference_number' => 'PB-1', 'user_id' => $this->user->id, 'status' => 'posted', 'posted_at' => now(), 'total_amount' => 1_300_000]);
        $customer = Customer::create(['name' => 'Bu Ani', 'debt_balance' => 60_000]);
        $sale = Sale::first();
        $sale->forceFill(['customer_id' => $customer->id, 'debt_amount' => 60_000])->save();
        CustomerPayment::create(['customer_id' => $customer->id, 'sale_id' => $sale->id, 'user_id' => $this->user->id, 'amount' => 40_000, 'payment_method' => 'tunai']);

        $cash = BusinessAnalysis::month()['cash'];

        // Kulakan 1.300.000 - modal terjual 1.120.000; hutang baru 100.000 - dicicil 40.000
        $this->assertSame(['stock' => 180_000, 'debt' => 60_000, 'left' => 240_000], $cash);
    }

    public function test_barang_mandek_dan_untung_tipis(): void
    {
        $this->open();
        $cat = Category::create(['name' => 'Minuman'])->id;
        foreach (['Teh' => 3_000, 'Kopi' => 3_000, 'Susu' => 3_000, 'Jus' => 3_800] as $name => $cost) {
            $this->daily($this->product($name, 4_000, $cost, ['category_id' => $cat]), 5, '2026-06-01', '2026-06-16');
        }
        $this->product('Payung', 60_000, 50_000, ['stock' => 10]);

        $a = BusinessAnalysis::month();

        $this->assertSame(['Jus'], $a['items']['groups']['thin']->pluck('name')->all());
        $this->assertSame(['Payung'], $a['items']['stuck']->pluck('name')->all());
        $this->assertStringContainsString('Stok Payung menumpuk', $this->titles($a));
    }

    // ===== Kesimpulan menunggu datanya cukup =====

    public function test_belum_disimpulkan_kalau_datanya_kurang(): void
    {
        $this->open();
        $this->assertNull(BusinessAnalysis::month());
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Belum ada penjualan');

        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 10, '2026-06-13', '2026-06-16');
        $this->assertSame('unfilled', BusinessAnalysis::month()['verdict']);
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Isi biaya bulanan')->assertDontSee('Arahnya untung');

        $this->costs([['Sewa', 300_000, 'month']]);
        $a = BusinessAnalysis::month();
        $this->assertSame(['early', null], [$a['verdict'], $a['forecast']]);
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Masih terlalu awal');

        $this->daily($this->product('Baru', 10_000, 0), 5, '2026-06-13', '2026-06-16');
        $a = BusinessAnalysis::month();
        $this->assertSame('unsure', $a['verdict']);
        $this->assertStringContainsString('1 barang belum ada harga modalnya', $this->titles($a));
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Isi harga modal');
    }

    public function test_salah_ketik_harga_modal_diminta_dicek(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-06-01', '2026-06-16');
        $this->daily($this->product('Kopi', 2_000, 18_000), 1, '2026-06-01', '2026-06-16');

        $a = BusinessAnalysis::month();

        $this->assertSame('Cek harga modal Kopi', $a['todos'][0]['title']);
        $this->assertStringNotContainsString('Kopi dijual di bawah modal', $this->titles($a));
    }

    public function test_salah_ketik_yang_sudah_dibetulkan_ikut_membetulkan_labanya(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-06-01', '2026-06-16');
        $kopi = $this->product('Kopi', 2_000, 18_000);
        $this->daily($kopi, 1, '2026-06-01', '2026-06-16');
        $this->assertSame(1_120_000 + 16 * 18_000, BusinessAnalysis::month()['hpp']);

        $kopi->update(['purchase_price' => 1_800]);

        $a = BusinessAnalysis::month();
        $this->assertSame([1_120_000 + 16 * 1_800, []], [$a['hpp'], $a['items']['typos']]);

        // Harga modal yang naik wajar tidak mengubah penjualan yang sudah lewat
        Product::where('name', 'Beras')->update(['purchase_price' => 8_000]);
        $this->assertSame(1_120_000 + 16 * 1_800, BusinessAnalysis::month()['hpp']);
    }

    public function test_hari_ini_sangat_ramai_perkiraannya_ikut_naik(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 10, '2026-06-01', '2026-06-15');
        $this->sell($p, 900, '2026-06-16 09:00:00');   // pesanan besar: laba kotor 2.700.000
        $this->costs([['Sewa', 3_000_000, 'month']]);

        $a = BusinessAnalysis::month();

        // 30 hari x 30.000 + kelebihan hari ini 2.670.000 - 3.000.000
        $this->assertSame([570_000, 'up', true], [$a['forecast'], $a['verdict'], $a['coverage']['done']]);
    }

    public function test_barang_tanpa_modal_dan_barang_baru_tidak_disebut_menumpuk(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-05-01', '2026-06-16');
        $this->product('Sabun', 5_000, 0, ['stock' => 40]);
        $new = $this->product('Sirup', 20_000, 15_000, ['stock' => 50]);   // 16 hari terjual 16: cukup 50 hari, bukan 94
        $new->forceFill(['created_at' => '2026-06-01'])->save();
        $this->daily($new, 1, '2026-06-01', '2026-06-16');

        $this->assertSame([], BusinessAnalysis::month()['items']['stuck']->pluck('name')->all());
    }

    public function test_uang_tidak_ditelusuri_kalau_ada_stok_masuk_tanpa_nota(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 10, '2026-06-01', '2026-06-16');
        $this->costs([]);
        Purchase::create(['reference_number' => 'PB-1', 'user_id' => $this->user->id, 'status' => 'posted', 'posted_at' => now(), 'total_amount' => 1_000_000]);
        $this->assertNotNull(BusinessAnalysis::month()['cash']);

        StockMovement::create(['product_id' => $p->id, 'type' => 'in', 'quantity' => 20, 'stock_before' => 0, 'stock_after' => 20, 'user_id' => $this->user->id]);
        $this->assertNull(BusinessAnalysis::month()['cash']);
    }

    public function test_warung_malam_lewat_tengah_malam(): void
    {
        $this->open('fnb');
        $p = $this->product('Nasi Goreng', 20_000, 8_000);
        // Buka jam 6 sore sampai 2 pagi, libur tiap Senin
        for ($d = Carbon::parse('2026-05-01'); $d->lte(Carbon::parse('2026-05-31')); $d->addDay()) {
            foreach ($d->isMonday() ? [] : [18, 19, 21, 22, 23, 24, 25] as $h) {
                $this->sell($p, 1, $d->copy()->addHours($h)->toDateTimeString());
            }
        }
        $this->costs([['Upah harian', 100_000, 'day']], '2026-05');

        $a = BusinessAnalysis::month('2026-05');

        $this->assertSame([27, 2_700_000], [$a['openDays'], $a['costs'][0]['amount']]);   // 31 hari - 4 Senin
        $this->assertNull($a['hours']['quiet']);
        $this->assertNull($a['hours']['days'][1] ?? null);
    }

    public function test_harga_menu_memakai_pilihan_wajib_termurah(): void
    {
        $this->open('fnb');
        $p = $this->product('Ayam', 5_000, 6_000);
        $size = ModifierGroup::create(['name' => 'Potongan', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $size->modifiers()->createMany([['name' => 'Dada', 'price' => 9_000, 'is_active' => true], ['name' => 'Sayap', 'price' => 7_000, 'is_active' => true]]);
        $extra = ModifierGroup::create(['name' => 'Topping', 'is_required' => false, 'min_select' => 0]);
        $extra->modifiers()->create(['name' => 'Keju', 'price' => 4_000, 'is_active' => true]);
        $p->modifierGroups()->attach([$size->id, $extra->id]);
        $this->daily($p, 2, '2026-06-01', '2026-06-16');

        $a = BusinessAnalysis::month();

        $this->assertArrayNotHasKey('loss', $a['items']['groups']);
        $this->assertSame(12_000, collect($a['items']['groups'])->flatten(1)->first()['price']);
    }

    // ===== Balik modal =====

    public function test_balik_modal(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 100, '2026-05-02', '2026-06-16');   // laba kotor 300.000 sehari, 45 hari penuh + hari ini
        $this->assertNull(BusinessAnalysis::month()['payback']);

        $this->tenant->update(['startup_capital' => 40_000_000]);
        TenantContext::set($this->tenant->fresh(), 'owner');
        $this->assertSame('unfilled', BusinessAnalysis::month()['payback']['state']);

        $this->costs([]);
        $a = BusinessAnalysis::month();
        $this->assertSame(9_000_000, $a['pace']);
        $this->assertSame(['months', 13_800_000, 34, 3], [$a['payback']['state'], $a['payback']['back'], $a['payback']['percent'], $a['payback']['months']]);
        $this->assertStringContainsString('Modal awal kembali sekitar 3 bulan lagi', $this->titles($a, 'results'));

        $this->tenant->update(['startup_capital' => 5_000_000]);
        TenantContext::set($this->tenant->fresh(), 'owner');
        $p = BusinessAnalysis::month()['payback'];
        $this->assertSame(['done', '2026-05'], [$p['state'], $p['since']->format('Y-m')]);

        $this->costs([['Sewa', 20_000_000, 'month']]);
        $this->assertSame('never', BusinessAnalysis::month()['payback']['state']);
    }

    public function test_balik_modal_menunggu_sebulan_jualan(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 100, '2026-06-01', '2026-06-16');
        $this->tenant->update(['startup_capital' => 1_000_000]);
        TenantContext::set($this->tenant->fresh(), 'owner');
        $this->costs([]);

        $a = BusinessAnalysis::month();

        $this->assertSame([null, 'soon'], [$a['pace'], $a['payback']['state']]);
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertSee('Muncul setelah sebulan jualan')->assertDontSee('Boleh diambil');
    }

    // ===== Bulan =====

    public function test_daftar_biaya_berlaku_mulai_bulannya(): void
    {
        $this->open();
        $this->costs([['Sewa', 100_000, 'month'], ['Etalase', 500_000, 'once']], '2026-04');
        $this->costs([['Sewa', 200_000, 'month']], '2026-06');
        $pick = fn ($m) => collect(BusinessCost::pick(BusinessCost::all()->keyBy('month'), $m))->pluck('amount', 'name')->all();

        $this->assertSame(['Sewa' => 100_000], $pick('2026-03'));   // sebelum daftar pertama: ikut daftar pertama, tanpa yang sekali saja
        $this->assertSame(['Sewa' => 100_000, 'Etalase' => 500_000], $pick('2026-04'));
        $this->assertSame(['Sewa' => 100_000], $pick('2026-05'));
        $this->assertSame(['Sewa' => 200_000], $pick('2026-07'));
        $this->assertNull(BusinessCost::pick(collect(), '2026-06'));
    }

    public function test_pindah_bulan_dan_bulan_yang_tidak_ada(): void
    {
        $this->open(now: '2026-07-31 12:00');   // tanggal 31: bulan sebelumnya tidak boleh meloncat
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 1, '2026-06-20', '2026-07-31');

        $a = BusinessAnalysis::month();
        $this->assertSame(['2026-07', '2026-06', null, true], [$a['key'], $a['prevMonth'], $a['nextMonth'], $a['newest']]);
        $a = BusinessAnalysis::month('2026-06');
        $this->assertSame(['2026-06', null, '2026-07', false], [$a['key'], $a['prevMonth'], $a['nextMonth'], $a['newest']]);

        foreach (['2020-01', 'ngawur', '2026-13', "2026-06' OR 1"] as $bad) {
            $this->assertSame('2026-07', BusinessAnalysis::month($bad)['key']);
        }
        $this->actingAs($this->user)->get('/laporan/analisa?bulan=ngawur')->assertOk()->assertSee('Juli 2026');
        $this->actingAs($this->user)->get('/laporan/analisa?bulan=2026-06')->assertOk()->assertSee('Juni 2026');
    }

    public function test_jeda_panjang_tanpa_catatan_diingatkan(): void
    {
        $this->open();
        $p = $this->product('Beras', 10_000, 7_000);
        $this->daily($p, 1, '2026-06-01', '2026-06-03');
        $this->daily($p, 1, '2026-06-12', '2026-06-16');

        $a = BusinessAnalysis::month();

        $this->assertSame(['2026-06-04', '2026-06-11'], [$a['gap'][0]->toDateString(), $a['gap'][1]->toDateString()]);
        $this->assertStringContainsString('Tidak ada penjualan tercatat 4-11 Juni', $this->titles($a, 'results'));
    }

    // ===== Akses =====

    public function test_data_toko_lain_tidak_ikut(): void
    {
        $this->open();
        $this->daily($this->product('Punya orang', 50_000, 10_000), 9, '2026-06-01', '2026-06-16');
        $this->costs([['Sewa orang', 999_000, 'month']]);

        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 1, '2026-06-10', '2026-06-16');

        $a = BusinessAnalysis::month();

        $this->assertSame([70_000, 49_000, false], [$a['sales'], $a['hpp'], $a['filled']]);
        $this->assertSame(['Beras'], collect($a['items']['groups'])->flatten(1)->pluck('name')->unique()->values()->all());
    }

    public function test_hanya_pemilik_yang_bisa_membuka(): void
    {
        $this->open();
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk();
        $this->actingAs($this->user)->get('/laporan')->assertOk()->assertSee(route('reports.analysis'));

        foreach (['admin', 'kasir'] as $role) {
            TenantUser::where('user_id', $this->user->id)->update(['role' => $role]);
            TenantContext::set($this->tenant->fresh(), $role);
            $this->actingAs($this->user)->get('/laporan/analisa')->assertForbidden();
            Livewire::actingAs($this->user)->test('reports.analysis')->assertForbidden();
            Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')->assertForbidden();
            Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('save')->assertForbidden();
        }
    }

    public function test_paket_gratis_diarahkan_ke_paket(): void
    {
        $this->open();
        $this->tenant->forceFill(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null])->save();
        TenantContext::set($this->tenant->fresh(), 'owner');

        $this->actingAs($this->user)->get('/laporan/analisa')->assertRedirect();
        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')->assertForbidden();
    }

    // ===== Form biaya =====

    public function test_isi_biaya_dan_modal(): void
    {
        $this->open('fnb');
        SalesChannel::create(['code' => 'gofood', 'is_active' => true]);

        Livewire::actingAs($this->user)->test('reports.analysis-costs')
            ->call('show', '2026-06')->assertSet('open', true)->assertSee('Gas LPG')
            ->set('rows.0.amount', '1.500.000')->set('rows.0.period', 'month')
            ->call('addRow')->call('addRow')
            ->set('rows.5.name', 'Iuran pasar')->set('rows.5.amount', '5.000')->set('rows.5.period', 'day')   // baris ke-7 dibiarkan kosong
            ->set('capital', '20.000.000')->set('commission.gofood', 25)
            ->call('save')->assertHasNoErrors()->assertSet('open', false)->assertDispatched('costs-saved');

        $this->assertEquals([
            ['kind' => 'rent', 'name' => 'Sewa tempat', 'amount' => 1_500_000, 'period' => 'month'],
            ['kind' => 'other', 'name' => 'Iuran pasar', 'amount' => 5_000, 'period' => 'day'],
        ], BusinessCost::sole()->items);
        $this->assertSame(20_000_000, (int) $this->tenant->fresh()->startup_capital);
        $this->assertSame(25, SalesChannel::firstWhere('code', 'gofood')->commission_percent);

        // Dibuka lagi: isiannya kembali, disimpan lagi tidak menambah baris
        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')
            ->assertSet('rows.0.amount', '1.500.000')->assertSet('rows.5.name', 'Iuran pasar')->assertSet('capital', '20.000.000')
            ->call('removeRow', 5)->set('capital', '')->call('save')->assertHasNoErrors();
        $this->assertCount(1, BusinessCost::sole()->items);
        $this->assertNull($this->tenant->fresh()->startup_capital);
    }

    public function test_hanya_isi_modal_awal_biayanya_tetap_belum_diisi(): void
    {
        $this->open();
        $this->daily($this->product('Beras', 10_000, 7_000), 10, '2026-05-02', '2026-06-16');

        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')->set('capital', '40.000.000')->call('save')->assertHasNoErrors();

        $this->assertSame(0, BusinessCost::count());
        TenantContext::set($this->tenant->fresh(), 'owner');
        $a = BusinessAnalysis::month();
        $this->assertSame(['unfilled', 'unfilled', null], [$a['verdict'], $a['payback']['state'], $a['pace']]);
        $this->actingAs($this->user)->get('/laporan/analisa')->assertOk()->assertDontSee('Pertahankan')->assertDontSee('Boleh diambil');
    }

    public function test_pindah_toko_di_tab_lain_isian_tidak_masuk_ke_toko_itu(): void
    {
        $this->open();
        $form = Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')->set('rows.0.amount', '1.000.000');

        $other = Tenant::create(['name' => 'Toko Dua', 'slug' => 'toko-dua', 'owner_user_id' => $this->user->id, 'subscription_plan' => 'trial', 'subscription_status' => 'trial', 'trial_ends_at' => now()->addDays(20)]);
        TenantContext::set($other, 'owner');

        $form->call('save')->assertStatus(409);   // App\Support\SnapshotGuard
        $this->assertSame(0, BusinessCost::withoutGlobalScopes()->count());
    }

    public function test_validasi_form_biaya(): void
    {
        $this->open('fnb');
        SalesChannel::create(['code' => 'gofood', 'is_active' => true]);

        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-06')
            ->set('rows.0.amount', '99.999.999.999')->set('rows.1.period', 'abad')->call('addRow')->set('rows.5.amount', '1.000')->set('commission.gofood', 90)
            ->call('save')->assertHasErrors(['rows.0.amount', 'rows.1.period', 'rows.5.name', 'commission.gofood'])->assertSet('open', true);
        $this->assertSame(0, BusinessCost::count());

        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', 'ngawur')->assertNotFound();
        Livewire::actingAs($this->user)->test('reports.analysis-costs')->call('show', '2026-07')->assertNotFound();   // bulan depan
    }

    public function test_angka_perkiraan_dibulatkan(): void
    {
        $plain = fn ($s) => str_replace("\u{A0}", ' ', $s);
        $this->assertSame('Rp 606.000', $plain(BusinessAdvice::about(606_312)));
        $this->assertSame('Rp 14.900.000', $plain(BusinessAdvice::about(14_927_198)));
        $this->assertSame('-Rp 1.500', $plain(BusinessAdvice::rp(-1_500)));
    }
}

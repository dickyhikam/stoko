<?php

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalesChannel;
use App\Models\StockMovement;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\BusinessAnalysis;
use App\Support\SalesReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC area Laporan. Setiap test LULUS kalau bug-nya masih ada (menegaskan perilaku yang salah sekarang).
 */
class LaporanAngkaQcTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $a = []): Product
    {
        return Product::create($a + ['name' => 'Beras 5kg', 'unit' => 'pcs', 'purchase_price' => 60000, 'selling_price' => 70000, 'stock' => 100, 'min_stock' => 0]);
    }

    /** #1 Diskon tidak mengurangi untung di mana pun kecuali Analisa usaha. */
    public function test_01_diskon_tidak_mengurangi_untung(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00'));
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product();
        // 2 x 70.000 = 140.000, diskon 15.000 → total 125.000; modal 120.000 → untung sebenarnya 5.000
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 125000, ['discount' => 15000]);
        $this->assertSame(125000, (int) $sale->total_amount);
        $this->assertSame(0, (int) SaleItem::first()->discount_amount);

        $lap = Livewire::actingAs($owner)->test('reports.index');
        $this->assertSame(125000, $lap->viewData('total'));
        $this->assertSame(20000, $lap->viewData('profit'));          // seharusnya 5.000
        $lap->assertSee('Margin 16%');                               // seharusnya 4%

        $this->assertSame(20000, Livewire::actingAs($owner)->test('dashboard.index')->viewData('profitToday'));
        $r = SalesReport::build(now()->startOfDay(), now()->endOfDay());
        $this->assertSame(20000, $r['profit']);
        $this->assertSame(15000, $r['discount']);
        $this->assertSame(20000, Livewire::actingAs($owner)->test('reports.branches')->viewData('sum')['profit']);
        $this->actingAs($owner)->get(route('reports.print', ['period' => 'today']))->assertOk()->assertSee('Rp 20.000');

        // Analisa usaha memakai total setelah diskon → 5.000. Dua halaman, dua angka laba kotor.
        $this->assertSame(5000, BusinessAnalysis::month()['gross']);
    }

    /** #1b Diskon 100%: Penjualan Rp 0 tapi "Untung" positif. */
    public function test_01b_diskon_penuh_untung_tetap_positif(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product();
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['discount' => 70000]);
        $lap = Livewire::actingAs($owner)->test('reports.index');
        $this->assertSame(0, $lap->viewData('total'));
        $this->assertSame(10000, $lap->viewData('profit'));   // sebenarnya rugi 60.000
    }

    /** #2 Untung minus: Laporan & Beranda menampilkan Rp 0, cetak & Semua cabang menampilkan minus. */
    public function test_02_untung_minus_disembunyikan_jadi_nol(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product(['purchase_price' => 10000, 'selling_price' => 8000]);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 8000);

        $lap = Livewire::actingAs($owner)->test('reports.index');
        $this->assertSame(-2000, $lap->viewData('profit'));
        $lap->assertSee('Margin 0%')->assertDontSee('-2.000');
        Livewire::actingAs($owner)->test('dashboard.index')->assertSeeHtml("run('profit', 0, 1400)");
        Livewire::actingAs($owner)->test('reports.branches')->assertSee('Rp -2.000');
        $this->actingAs($owner)->get(route('reports.print', ['period' => 'today']))->assertSee('Rp -2.000');
    }

    /** #3 Hutang dengan DP: DP tunai tidak tampil di "Tunai"; Shift menghitungnya sebagai tunai. */
    public function test_03_dp_hutang_tidak_masuk_tunai(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $shift = app(ShiftService::class)->open($owner, 0);
        $p = $this->product(['selling_price' => 10000, 'purchase_price' => 6000]);
        $c = Customer::create(['name' => 'Bu Tini']);
        $this->travel(1)->minutes();
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 4000, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->travel(1)->minutes();

        $by = Livewire::actingAs($owner)->test('reports.index')->viewData('byPayment');
        $this->assertSame(['hutang'], $by->keys()->all());
        $this->assertSame(10000, $by['hutang']['total']);            // 4.000 di antaranya uang tunai
        $m = Livewire::actingAs($owner)->test('dashboard.index')->viewData('methods')->keyBy('key');
        $this->assertSame(0, $m['tunai']['total']);
        $this->assertSame(10000, $m['hutang']['total']);

        $s = app(ShiftService::class)->summary($shift->fresh());
        $this->assertSame(4000, $s['cash']);
        $this->assertSame(6000, $s['debt']);
    }

    /** #4 Warung tanpa harga modal: Beranda & Semua cabang menampilkan untung = omzet, Laporan menyembunyikan. */
    public function test_04_beranda_untung_tanpa_harga_modal(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['business_type' => 'fnb'])->save();
        $this->actingAs($owner);
        $p = $this->product(['name' => 'Mie Ayam', 'purchase_price' => 0, 'selling_price' => 12000, 'track_stock' => false]);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 3]], 36000);

        $d = Livewire::actingAs($owner)->test('dashboard.index');
        $this->assertSame(36000, $d->viewData('totalToday'));
        $this->assertSame(36000, $d->viewData('profitToday'));
        $d->assertSee('Untung (perkiraan)');
        Livewire::actingAs($owner)->test('reports.index')->assertSee('Isi harga modal di menu');
        $this->assertSame(36000, Livewire::actingAs($owner)->test('reports.branches')->viewData('sum')['profit']);
    }

    /** #4b Sebagian barang tanpa modal: Laporan menampilkan untung tanpa peringatan. */
    public function test_04b_sebagian_tanpa_modal_tanpa_peringatan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $a = $this->product(['name' => 'A', 'purchase_price' => 900, 'selling_price' => 1000]);
        $b = $this->product(['name' => 'B', 'purchase_price' => 0, 'selling_price' => 99000]);
        app(SaleService::class)->checkout([['product_id' => $a->id, 'qty' => 1], ['product_id' => $b->id, 'qty' => 1]], 100000);
        $lap = Livewire::actingAs($owner)->test('reports.index');
        $this->assertSame(99100, $lap->viewData('profit'));
        $lap->assertSee('Margin 99%')->assertDontSee('Isi harga modal');
    }

    /** #5 Lebih dari 50 transaksi: yang lama tidak ada di daftar, tidak ada halaman berikutnya. */
    public function test_05_daftar_transaksi_hanya_50(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 20:00'));
        [$owner] = $this->makeUserWithTenant('owner');
        for ($i = 1; $i <= 60; $i++) {
            $s = Sale::create(['invoice_number' => sprintf('INV-T-%04d', $i), 'total_amount' => 1000, 'paid_amount' => 1000, 'change_amount' => 0, 'payment_method' => 'tunai']);
            $s->forceFill(['created_at' => now()->startOfDay()->addMinutes($i * 10)])->save();
        }
        $lap = Livewire::actingAs($owner)->test('reports.index');
        $this->assertCount(50, $lap->viewData('list'));
        $lap->assertSee('Menampilkan 50 transaksi terbaru dari 60')->assertDontSee('INV-T-0010')->assertSee('INV-T-0011');
        foreach (['week', 'month'] as $r) {
            $lap->set('range', $r)->assertDontSee('INV-T-0010');
        }
    }

    /** #10 Beranda +100% saat kemarin nol; Laporan tidak menampilkan apa-apa. */
    public function test_10_delta_dari_nol_beda(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Sale::create(['invoice_number' => 'INV-1', 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai']);
        $this->assertSame(100, Livewire::actingAs($owner)->test('dashboard.index')->viewData('delta'));
        $this->assertNull(Livewire::actingAs($owner)->test('reports.index')->viewData('delta'));
    }

    /** #11 "Paling laris 7 hari" memuat hari ke-8; grafik 7 hari tidak. */
    public function test_11_terlaris_7_hari_berisi_8_hari(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00'));
        [$owner] = $this->makeUserWithTenant('owner');
        $s = Sale::create(['invoice_number' => 'INV-OLD', 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai']);
        $s->forceFill(['created_at' => '2026-12-03 08:00:00'])->save();
        SaleItem::create(['sale_id' => $s->id, 'product_name' => 'Barang Lama', 'purchase_price' => 1, 'selling_price' => 5000, 'quantity' => 1, 'subtotal' => 5000]);
        $d = Livewire::actingAs($owner)->test('dashboard.index');
        $this->assertSame(['Barang Lama'], $d->viewData('top')->pluck('product_name')->all());
        $this->assertSame(0, array_sum($d->viewData('sparkData')));
    }

    /** #12 Pesanan ojol: di layar masuk "Bungkus", di Excel/cetak "GoFood". */
    public function test_12_jenis_pesanan_ojol_beda(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['business_type' => 'fnb'])->save();
        $this->actingAs($owner);
        SalesChannel::create(['code' => 'gofood', 'is_active' => true, 'markup_percent' => 0, 'commission_percent' => 20]);
        $p = $this->product(['name' => 'Mie', 'purchase_price' => 5000, 'selling_price' => 12000, 'track_stock' => false]);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['channel' => 'gofood']);
        $this->assertSame(['takeaway'], Livewire::actingAs($owner)->test('reports.index')->viewData('byOrderType')->keys()->all());
        $this->assertSame(['GoFood'], SalesReport::build(now()->startOfDay(), now()->endOfDay())['byOrderType']->keys()->all());
    }

    /** #13 Bayar nanti: dipesan kemarin, dibayar hari ini → masuk laporan kemarin; Shift hari ini menerima uangnya. */
    public function test_13_bayar_nanti_dihitung_di_tanggal_pesan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 21:00'));
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['business_type' => 'fnb'])->save();
        $this->actingAs($owner);
        $p = $this->product(['name' => 'Mie', 'purchase_price' => 5000, 'selling_price' => 12000, 'track_stock' => false]);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['pay_later' => true, 'customer_label' => 'Pak Budi']);

        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $shift = app(ShiftService::class)->open($owner, 0);
        $this->travel(1)->minutes();
        app(SaleService::class)->settle([$sale->id], 'tunai', 12000, $owner);
        $this->travel(1)->minutes();

        $this->assertSame(0, Livewire::actingAs($owner)->test('reports.index')->viewData('total'));
        $this->assertSame(0, Livewire::actingAs($owner)->test('dashboard.index')->viewData('totalToday'));
        $this->assertSame(12000, app(ShiftService::class)->summary($shift->fresh())['cash']);
        $y = SalesReport::build(Carbon::parse('2026-12-09')->startOfDay(), Carbon::parse('2026-12-09')->endOfDay());
        $this->assertSame(12000, $y['total']);   // laporan kemarin berubah setelah harinya lewat
    }

    /** #14 range tak dikenal → error 500 (Undefined array key). */
    public function test_14_range_tidak_divalidasi(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->expectExceptionMessageMatches('/Undefined array key "xyz"/');
        Livewire::actingAs($owner)->test('reports.index')->set('range', 'xyz');
    }

    /** #6 Stok diubah lewat form Ubah barang: tidak ada riwayat stok, tidak ada catatan perubahan. Harga beli juga. */
    public function test_06_ubah_stok_lewat_form_tidak_tercatat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product(['stock' => 50]);
        Livewire::actingAs($owner)->test('products.form', ['id' => $p->id])
            ->set('stock', 5)->set('purchase_price', 1000)->call('save')->assertHasNoErrors();
        $this->assertSame(5, (int) $p->fresh()->stock);
        $this->assertSame(1000, (int) $p->fresh()->purchase_price);
        $this->assertSame(0, StockMovement::count());
        $this->assertSame(0, ActivityLog::count());
        Livewire::actingAs($owner)->test('reports.activity')->set('range', 'all')->assertSee('Belum ada perubahan pada periode ini.');
    }

    /** #8 Opname: catatan menulis "Stok disetel jadi {selisih}", bukan stok akhirnya. */
    public function test_08_opname_ditulis_salah(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $a = $this->product(['name' => 'Gula', 'stock' => 10]);
        $b = $this->product(['name' => 'Kopi', 'stock' => 10]);
        Livewire::actingAs($owner)->test('opname.create')
            ->call('addProduct', $a->id)->call('addProduct', $b->id)
            ->call('setActual', 0, 12)->call('setActual', 1, 7)->call('save', 'post');
        $this->assertSame(12, (int) $a->fresh()->stock);
        $this->assertSame(7, (int) $b->fresh()->stock);
        Livewire::actingAs($owner)->test('reports.activity')
            ->assertSee('Stok disetel jadi 2 pcs')     // sebenarnya jadi 12
            ->assertSee('Stok disetel jadi -3 pcs');   // sebenarnya jadi 7
    }

    /** #16 Catatan stok berawalan "Penjualan " dilewati dari Catatan perubahan. */
    public function test_16_catatan_berawalan_penjualan_tidak_dicatat(): void
    {
        [$admin] = $this->makeUserWithTenant('admin');
        $p = $this->product(['stock' => 50]);
        Livewire::actingAs($admin)->test('products.index')
            ->call('openStock', $p->id)->set('stockType', 'out')->set('stockQty', 40)->set('stockNote', 'Penjualan grosir ke Bu Ani')->call('saveStock');
        $this->assertSame(10, (int) $p->fresh()->stock);
        $this->assertSame(1, StockMovement::count());
        $this->assertSame(0, ActivityLog::count());
        // pembanding: catatan lain tercatat
        Livewire::actingAs($admin)->test('products.index')
            ->call('openStock', $p->id)->set('stockType', 'out')->set('stockQty', 1)->set('stockNote', 'Rusak')->call('saveStock');
        $this->assertSame(1, ActivityLog::count());
    }
}

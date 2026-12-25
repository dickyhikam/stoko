<?php

namespace Tests\Feature;

use App\Models\BusinessCost;
use App\Models\Customer;
use App\Models\CustomerPointLog;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\IngredientPurchaseService;
use App\Services\LoyaltyService;
use App\Services\RecipeService;
use App\Support\BusinessAnalysis;
use App\Support\BusinessHours;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptImage;
use App\Support\ReceiptSettings;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Angka dan tulisan yang benar menurut kode tapi membuat orang salah paham: struk, poin, laporan, bahan, form barang.
 * Temuan QC SP-6, SP-7, SP-9, SP-10, SP-16, LP-10, LP-11, LP-12, LP-18, DP-16, DP-17, DP-18, DP-20, BR-16.
 */
class AngkaMenyesatkanTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner', 'Toko Uji');
        $this->actingAs($this->owner);
    }

    private function warung(): void
    {
        $this->tenant->update(['business_type' => 'fnb']);
        TenantContext::set($this->tenant->fresh(), 'owner');
    }

    private function gratis(): void
    {
        $this->tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        TenantContext::set($this->tenant->fresh(), 'owner');
    }

    private function sale(array $data = [], string $item = 'Gula', ?string $at = null): Sale
    {
        $sale = Sale::create($data + ['invoice_number' => 'INV-'.uniqid(), 'subtotal_amount' => 20000, 'total_amount' => 20000, 'paid_amount' => 20000,
            'change_amount' => 0, 'payment_method' => 'tunai', 'status' => Sale::STATUS_COMPLETED, 'user_id' => $this->owner->id]);
        if ($at) {
            $sale->forceFill(['created_at' => $at, 'paid_at' => $at])->save();
        }
        SaleItem::create(['sale_id' => $sale->id, 'product_name' => $item, 'purchase_price' => 5000, 'selling_price' => 20000, 'quantity' => 1, 'subtotal' => 20000]);

        return $sale->fresh();
    }

    private function bon(): Sale
    {
        $customer = Customer::create(['name' => 'Bu Rina', 'debt_balance' => 15000]);

        return $this->sale(['customer_id' => $customer->id, 'payment_method' => 'hutang', 'paid_amount' => 5000, 'debt_amount' => 15000, 'is_paid_off' => false]);
    }

    // ===== Struk & invoice =====

    public function test_gambar_struk_memuat_qr_di_atas_keterangannya(): void
    {
        $this->tenant->update(['receipt_settings' => ['qr_url' => 'https://contoh.test/ulasan', 'qr_label' => 'Scan untuk ulasan']]);
        $escpos = ReceiptEscPos::make($this->sale(), $this->tenant->fresh());
        $lines = ReceiptImage::lines($escpos);

        $at = collect($lines)->search(fn ($l) => isset($l['qr']));
        $this->assertNotFalse($at);
        $this->assertSame('https://contoh.test/ulasan', $lines[$at]['qr']);
        $this->assertSame('Scan untuk ulasan', collect($lines)->slice($at + 1)->first(fn ($l) => $l['text'] !== '')['text']);

        // Gambarnya bertambah tinggi sebesar kotak QR, dan isinya memang tergambar di tengah
        $this->tenant->update(['receipt_settings' => ['qr_url' => '', 'qr_label' => '']]);
        $plain = getimagesizefromstring(ReceiptImage::png(ReceiptEscPos::make($this->sale(), $this->tenant->fresh()), 32));
        $withQr = getimagesizefromstring(ReceiptImage::png($escpos, 32));
        $this->assertSame($plain[0], $withQr[0]);
        $this->assertGreaterThan($plain[1] + 100, $withQr[1]);
    }

    public function test_invoice_lunas_memakai_tanggal_pelunasan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $sale = $this->bon();
        $this->get(route('sales.invoice', $sale->id))->assertOk()->assertDontSee('LUNAS ·');

        $this->travelTo(Carbon::parse('2026-12-20 16:00'));
        Livewire::test('customers.detail', ['id' => $sale->customer_id])->set('payAmount', 15000)->call('recordPayment')->assertHasNoErrors();
        $this->assertSame(0, (int) $sale->fresh()->debt_amount);

        $this->get(route('sales.invoice', $sale->id))->assertOk()->assertSee('LUNAS · 20 Des 2026');
        $this->assertSame('2026-12-20', $sale->fresh()->settledAt()->toDateString());
        // Dibayar langsung: tetap tanggal bayarnya
        $this->assertSame('2026-12-20', $this->sale()->settledAt()->toDateString());
    }

    public function test_nilai_panjang_di_struk_turun_baris_dan_nama_emoji_diganti(): void
    {
        $label = 'Rombongan arisan RT 05 blok C depan masjid Al Ikhlas pesan lagi';
        $sale = $this->sale(['order_type' => 'takeaway', 'customer_label' => mb_substr($label, 0, 60)], '🍜');
        $texts = array_column(ReceiptImage::lines(ReceiptEscPos::make($sale, $this->tenant)), 'text');

        $this->assertLessThanOrEqual(32, max(array_map('strlen', $texts)));
        $this->assertStringContainsString(mb_substr($label, 0, 60), preg_replace('/\s+/', ' ', implode(' ', $texts)));
        $this->assertContains('Barang', $texts);

        $this->get(route('sales.receipt', $sale->id))->assertOk()->assertSee('overflow-wrap: break-word', false)->assertDontSee('white-space: nowrap', false);
    }

    public function test_sisa_hutang_selalu_dicetak_walau_saklar_pelanggan_mati(): void
    {
        $sale = $this->bon();
        $this->assertFalse(ReceiptSettings::effective($this->tenant)['show_customer']);

        $this->get(route('sales.receipt', $sale->id))->assertOk()->assertSeeInOrder(['Pelanggan', 'Bu Rina', 'Sisa hutang', '15.000']);
        $escpos = ReceiptEscPos::make($sale, $this->tenant);
        $this->assertMatchesRegularExpression('/Pelanggan +Bu Rina/', $escpos);
        $this->assertMatchesRegularExpression('/Sisa hutang +15\.000/', $escpos);

        // Tanpa hutang, saklarnya tetap menentukan
        $lunas = $this->sale(['customer_id' => $sale->customer_id, 'points_earned' => 2]);
        $this->get(route('sales.receipt', $lunas->id))->assertOk()->assertDontSee('Bu Rina')->assertDontSee('Poin didapat');
        $this->assertStringNotContainsString('Bu Rina', ReceiptEscPos::make($lunas, $this->tenant));

        // Transaksi batal tidak menagih siapa-siapa
        $sale->forceFill(['status' => Sale::STATUS_VOID])->save();
        $this->get(route('sales.receipt', $sale->id))->assertOk()->assertDontSee('Sisa hutang');
    }

    public function test_pratinjau_struk_di_paket_gratis_sama_dengan_yang_tercetak(): void
    {
        $this->tenant->update(['receipt_logo_path' => 'receipt-logos/logo-uji.png',
            'receipt_settings' => ['paper' => '80', 'qr_url' => 'https://contoh.test/ig', 'qr_label' => 'Ikuti kami']]);
        TenantContext::set($this->tenant->fresh(), 'owner');
        Livewire::test('more.receipt')->assertViewHas('preview', fn ($p) => $p['paper'] === '80')->assertViewHas('printLogo', true)
            ->assertSee('class="qr"', false)->assertDontSee('tercetak di paket Anda sekarang');

        $this->gratis();
        Livewire::test('more.receipt')->assertViewHas('preview', ReceiptSettings::effective($this->tenant->fresh()))->assertViewHas('printLogo', false)
            ->assertDontSee('class="qr"', false)->assertSee('tercetak di paket Anda sekarang')
            ->assertSet('receipt.paper', '80')->assertSee('logo-uji.png');   // yang tersimpan tidak hilang
    }

    // ===== Poin =====

    public function test_riwayat_poin_selalu_sama_dengan_saldo(): void
    {
        $customer = Customer::create(['name' => 'Bu Rina']);
        $loyalty = app(LoyaltyService::class);
        $this->assertSame(5, $loyalty->adjust($customer, 5, 'Bonus'));

        $page = Livewire::test('customers.detail', ['id' => $customer->id])->set('pointDelta', -100)->set('pointNote', 'Salah input')
            ->call('adjustPoints')->assertHasNoErrors()->assertDispatched('toast', message: 'Poinnya hanya 5, jadi sekarang 0');
        $this->assertSame(0, (int) $customer->fresh()->points);
        $this->assertSame([5, -5], CustomerPointLog::where('customer_id', $customer->id)->orderBy('id')->pluck('points')->map(fn ($p) => (int) $p)->all());

        // Sudah 0: tidak ada catatan kosong, dan alasannya disebut
        $page->set('pointDelta', -1)->set('pointNote', 'Lagi')->call('adjustPoints')->assertHasErrors('pointDelta');
        $this->assertSame(2, CustomerPointLog::where('customer_id', $customer->id)->count());

        // Transaksi dibatalkan setelah poinnya terpakai
        $sale = $this->sale(['customer_id' => $customer->id, 'points_earned' => 10]);
        $loyalty->adjust($customer, 4, 'Sisa');
        $loyalty->reverse($sale);
        $this->assertSame(0, (int) $customer->fresh()->points);
        $this->assertSame(0, (int) CustomerPointLog::where('customer_id', $customer->id)->sum('points'));
    }

    // ===== Laporan =====

    public function test_beranda_tidak_menulis_persen_dari_nol_dan_terlaris_tepat_7_hari(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 12:00'));
        $this->sale(item: 'Lama sekali', at: '2026-12-03 10:00:00');
        $this->sale(item: 'Hari pertama', at: '2026-12-04 10:00:00');
        $this->sale(item: 'Hari ini', at: '2026-12-10 09:00:00');

        Livewire::test('dashboard.index')->assertDontSee('vs kemarin')->assertSee('Hari pertama')->assertDontSee('Lama sekali');

        $this->sale(at: '2026-12-09 09:00:00');
        Livewire::test('dashboard.index')->assertSee('+0% vs kemarin');
    }

    public function test_jenis_pesanan_di_laporan_dipisah_per_aplikasi(): void
    {
        $this->warung();
        $this->sale(['order_type' => 'takeaway', 'channel' => 'gofood', 'payment_method' => 'gofood']);
        $this->sale(['order_type' => 'takeaway']);
        $this->sale(['order_type' => 'dine_in']);
        $this->sale();

        Livewire::test('reports.index')->assertViewHas('byOrderType', fn ($r) => $r->map(fn ($x) => $x['count'])->sortKeys()->all()
            === ['Bungkus' => 1, 'GoFood' => 1, 'Makan di sini' => 1]);
    }

    public function test_lapak_subuh_dihitung_buka_tiap_hari_dan_warung_malam_tetap_satu_hari(): void
    {
        $this->travelTo(Carbon::parse('2026-06-28 12:00'));
        $open = function (string $hour, int $days): array {
            Sale::query()->delete();
            for ($i = $days; $i >= 1; $i--) {
                $this->sale(at: today()->subDays($i)->toDateString()." $hour:30:00");
            }

            return BusinessAnalysis::month();
        };
        BusinessCost::create(['month' => '2026-06', 'items' => [['kind' => 'other', 'name' => 'Sewa', 'amount' => 100000, 'period' => 'month']]]);

        $this->assertSame(20, $open('03', 20)['openDays']);
        $this->assertSame(20, $open('05', 20)['openDays']);

        // Buka jam 20 sampai lewat tengah malam: penjualan jam 1 milik hari sebelumnya
        Sale::query()->delete();
        foreach ([20, 21, 22] as $d) {
            $this->sale(at: "2026-06-$d 21:00:00");
        }
        $this->sale(at: '2026-06-23 01:00:00');
        $this->assertSame(3, BusinessAnalysis::month()['openDays']);
    }

    public function test_hari_ramai_lapak_subuh_tidak_digeser_ke_hari_sebelumnya(): void
    {
        $this->travelTo(Carbon::parse('2026-06-28 12:00'));
        $rows = [];
        foreach (range(1, 21) as $i) {
            $day = today()->subDays($i);
            // Minggu paling ramai
            foreach (range(1, $day->isSunday() ? 12 : 5) as $n) {
                $rows[] = ['tenant_id' => $this->tenant->id, 'invoice_number' => "INV-$i-$n", 'total_amount' => 10000, 'paid_amount' => 10000, 'change_amount' => 0,
                    'payment_method' => 'tunai', 'status' => Sale::STATUS_COMPLETED, 'created_at' => $day->toDateString().' 03:30:00', 'paid_at' => $day->toDateString().' 03:30:00'];
            }
        }
        Sale::insert($rows);

        $hours = BusinessHours::between(today()->subDays(21), today());
        $this->assertSame(7, $hours['best']);
    }

    // ===== Belanja bahan & resep =====

    private function belanja(Ingredient $ing, int $price, string $date, int $packs = 1): IngredientPurchase
    {
        return app(IngredientPurchaseService::class)->record(['purchased_on' => $date, 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ing->id, 'packs' => $packs, 'pack_size' => 1000, 'pack_price' => $price]]);
    }

    private function ayam(): Ingredient
    {
        $this->warung();

        return Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 35000, 'stock' => 0]);
    }

    public function test_belanja_bertanggal_mundur_tidak_mengganti_harga_terbaru(): void
    {
        $ayam = $this->ayam();
        $baru = $this->belanja($ayam, 42000, today()->toDateString());
        $menu = Product::create(['name' => 'Ayam geprek', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 15000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        app(RecipeService::class)->saveRecipe($menu, [$ayam->id => 100]);

        Livewire::test('fnb.purchase-create')->set('source', 'pasar')->set('place', 'Pasar')->set('purchasedOn', today()->subWeek()->toDateString())
            ->set('rows.0.ingredient_id', $ayam->id)->set('rows.0.packs', 2)->set('rows.0.pack_price', 38000)->call('save')->assertHasNoErrors();
        $this->assertStringContainsString('Harga Ayam tidak diganti', session('toast')['message']);
        $this->assertSame([42000, 3000, 4200], [$ayam->fresh()->pack_price, $ayam->fresh()->stock, (int) $menu->fresh()->purchase_price]);

        // Yang baru dibatalkan: harga belanja lama itu yang dipakai. Dibatalkan juga: kembali ke harga awal
        $svc = app(IngredientPurchaseService::class);
        $lama = IngredientPurchase::latest('id')->first();
        $svc->void($baru);
        $this->assertSame([38000, 3800], [$ayam->fresh()->pack_price, (int) $menu->fresh()->purchase_price]);
        $svc->void($lama->fresh());
        $this->assertSame([35000, 0], [$ayam->fresh()->pack_price, $ayam->fresh()->stock]);
    }

    public function test_membatalkan_belanja_lama_tidak_mengubah_harga_dari_belanja_baru(): void
    {
        $ayam = $this->ayam();
        $lama = $this->belanja($ayam, 38000, today()->subWeek()->toDateString());
        $this->belanja($ayam, 42000, today()->toDateString());
        app(IngredientPurchaseService::class)->void($lama);
        $this->assertSame(42000, $ayam->fresh()->pack_price);

        // Harga yang sudah diubah sendiri juga dibiarkan
        $salah = $this->belanja($ayam->fresh(), 90000, today()->toDateString());
        $ayam->fresh()->update(['pack_price' => 43000]);
        app(IngredientPurchaseService::class)->void($salah);
        $this->assertSame(43000, $ayam->fresh()->pack_price);
    }

    public function test_pesanan_supplier_masuk_bulan_barangnya_datang(): void
    {
        $this->travelTo(Carbon::parse('2026-11-30 10:00'));
        $ayam = $this->ayam();
        $supplier = Supplier::create(['name' => 'CV Unggas']);
        $svc = app(IngredientPurchaseService::class);
        $order = $svc->order(['purchased_on' => '2026-11-29', 'supplier_id' => $supplier->id], [['ingredient_id' => $ayam->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 40000]], true);
        $this->assertSame('2026-11-29', $order->ordered_at->toDateString());

        $this->travelTo(Carbon::parse('2026-12-02 08:00'));
        $this->belanja($ayam->fresh(), 39000, '2026-12-01');
        Livewire::test('fnb.purchases')->assertViewHas('monthTotal', 39000)->assertDontSee('datang 2 Des 2026');
        Livewire::test('fnb.purchase-receive', ['id' => $order->id])->call('receive')->assertHasNoErrors();

        $this->assertSame('2026-12-02', $order->fresh()->purchased_on->toDateString());
        $this->assertSame(40000, $ayam->fresh()->pack_price);   // datang paling akhir, jadi harganya yang dipakai
        Livewire::test('fnb.purchases')->assertViewHas('monthTotal', 39000 + 80000)->assertSee('Dipesan 29 Nov 2026 · datang 2 Des 2026');
    }

    public function test_riwayat_bahan_bisa_disaring_dan_dilanjutkan(): void
    {
        $ayam = $this->ayam();
        $gula = Ingredient::create(['name' => 'Gula', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 0]);
        foreach (range(1, 130) as $i) {
            IngredientMovement::create(['ingredient_id' => $ayam->id, 'type' => 'out', 'location' => 'kitchen', 'quantity' => -1, 'note' => 'Terjual']);
        }
        IngredientMovement::create(['ingredient_id' => $gula->id, 'type' => 'in', 'location' => 'kitchen', 'quantity' => 5, 'note' => 'Masuk gula']);

        $page = Livewire::test('fnb.ingredients')->set('tab', 'riwayat')
            ->assertViewHas('movements', fn ($m) => $m->count() === 60)->assertSee('Tampilkan lebih banyak')
            ->call('moreHistory')->assertViewHas('movements', fn ($m) => $m->count() === 120)
            ->call('moreHistory')->assertViewHas('movements', fn ($m) => $m->count() === 131)->assertDontSee('Tampilkan lebih banyak')
            ->set('historyOf', $gula->id)->assertViewHas('movements', fn ($m) => $m->count() === 1)->assertSee('Masuk gula')
            ->set('historyOf', null)->assertViewHas('movements', fn ($m) => $m->count() === 60)->assertDontSee('(dapur)');

        $this->tenant->update(['fnb_settings' => ['storeroom' => true]]);
        TenantContext::set($this->tenant->fresh(), 'owner');
        $page->set('historyOf', $gula->id)->assertSee('Masuk gula (dapur)');
    }

    public function test_resep_dikosongkan_menyebut_modal_yang_tetap_dipakai(): void
    {
        $ayam = $this->ayam();
        $menu = Product::create(['name' => 'Ayam geprek', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 15000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        app(RecipeService::class)->saveRecipe($menu, [$ayam->id => 100]);

        Livewire::test('fnb.ingredients')->call('openRecipe', $menu->id)->call('removeRow', 0)->call('saveRecipe')
            ->assertDispatched('toast', message: 'Resep dikosongkan. Modal menu tetap Rp 3.500, bisa diganti di form menu');
        $this->assertSame(3500, (int) $menu->fresh()->purchase_price);
    }

    // ===== Form barang =====

    public function test_harga_jual_nol_ditanyakan_dulu(): void
    {
        $page = Livewire::test('products.form')->set('name', 'Gula')->call('save')->assertHasErrors('selling_price');
        $this->assertSame(0, Product::count());

        // Diisi lalu dikosongkan lagi: ditanyakan lagi
        $page->set('selling_price', 5000)->set('name', '')->call('save')->assertHasErrors('name')
            ->set('name', 'Gula')->set('selling_price', 0)->call('save')->assertHasErrors('selling_price')
            ->call('save')->assertHasNoErrors();
        $gratis = Product::sole();
        $this->assertSame(0, (int) $gratis->selling_price);

        // Yang memang sudah gratis tidak ditanya tiap kali diubah
        Livewire::test('products.form', ['id' => $gratis->id])->set('name', 'Gula sachet')->call('save')->assertHasNoErrors();
        $this->assertSame('Gula sachet', $gratis->fresh()->name);
    }

    public function test_harga_jual_di_bawah_harga_beli_ditulis_rugi(): void
    {
        Livewire::test('products.form')->set('purchase_price', 10000)->set('selling_price', 8000)
            ->assertSee('Rugi per pcs')->assertSee('Rp 2.000')->assertSee('Dari harga beli')->assertSee('−20%')->assertDontSee('Untung per')
            ->set('selling_price', 12000)->assertSee('Untung per pcs')->assertSee('Rp 2.000')->assertDontSee('−20%')->assertDontSee('Rugi per');
    }
}

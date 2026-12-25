<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientCountItem;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchaseItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\Tenant;
use App\Services\BranchService;
use App\Services\IngredientPurchaseService;
use App\Services\PaymentService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Temuan QC tingkat Tinggi (docs/qc) yang sudah diperbaiki. AD-1 ada di AdminDomainReplayTest. */
class QcTinggiTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Gula', 'unit' => 'pcs', 'purchase_price' => 60_000, 'selling_price' => 70_000, 'stock' => 10, 'track_stock' => true, 'min_stock' => 0]);
    }

    private function warung(): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Uji');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        return [$user, $tenant];
    }

    private function menu(string $name = 'Mie Ayam', int $price = 15_000): Product
    {
        return $this->product(['name' => $name, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false]);
    }

    private function buy(Ingredient $i, int $price, int $size = 1000)
    {
        return app(IngredientPurchaseService::class)->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $i->id, 'packs' => 1, 'pack_size' => $size, 'pack_price' => $price]]);
    }

    // ===== WD-2 =====

    public function test_wd2_galat_database_tidak_sampai_ke_pembeli(): void
    {
        [, $tenant] = $this->warung();
        $menu = $this->menu();
        $menu->update(['purchase_price' => 7500]);
        $table = DiningTable::create(['name' => 'Meja 1']);
        if (DB::getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Galatnya ditiru dengan trigger SQLite');
        }
        DB::unprepared("CREATE TRIGGER rusak BEFORE INSERT ON sale_items BEGIN SELECT RAISE(ABORT, 'rusak'); END");
        auth()->logout();
        TenantContext::clear();
        $key = 'self-order:'.$table->id.':127.0.0.1';
        RateLimiter::clear($key);

        $page = Livewire::test('self-order.menu', ['token' => $table->qr_token]);
        $r = $page->call('placeOrder', [['product_id' => $menu->id, 'qty' => 1]], 'Budi')->effects['returns'][0];

        $this->assertSame(['ok' => false, 'message' => 'Pesanan gagal dikirim. Coba lagi atau panggil pelayan.'], $r);
        $this->assertSame(1, RateLimiter::attempts($key));
        TenantContext::set($tenant, 'owner');
        $this->assertSame(0, Sale::count());
    }

    public function test_wd2_nomor_mangkuk_dibatasi(): void
    {
        $this->warung();
        $sale = app(SaleService::class)->checkout([['product_id' => $this->menu()->id, 'qty' => 1, 'group_no' => 70_000]], 15_000);
        $this->assertSame(99, (int) $sale->items()->value('group_no'));
    }

    // ===== AK-4 =====

    public function test_ak4_tab_lama_tidak_menimpa_toko_lain(): void
    {
        [$owner, $a] = $this->makeUserWithTenant('owner', 'Toko A');
        $a->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addYear(), 'phone' => '0811']);
        $b = app(BranchService::class)->createBusiness($owner, $a, ['name' => 'Toko B', 'business_type' => 'retail', 'phone' => '0822', 'address' => 'Jl. B']);
        TenantContext::set($a, 'owner');
        $lama = Livewire::actingAs($owner)->test('more.settings')->assertSet('name', 'Toko A');
        $pemilih = Livewire::actingAs($owner)->test('layout.tenant-switcher');

        TenantContext::set($b->fresh(), 'owner');
        $lama->call('save')->assertStatus(409);
        $this->assertSame(['Toko B', '0822'], [$b->fresh()->name, $b->fresh()->phone]);

        // Pemilih toko di tab lama tetap bisa dipakai untuk kembali, dan form yang dibuka ulang bisa disimpan
        $pemilih->call('switchTo', $a->id)->assertRedirect();
        Livewire::actingAs($owner)->test('more.settings')->set('phone', '0833')->call('save')->assertHasNoErrors();
        $this->assertSame('0833', $b->fresh()->phone);
    }

    // ===== PL-1 & PL-2 =====

    public function test_pl1_gateway_putus_tagihan_gagal_dan_bisa_dicoba_lagi(): void
    {
        $this->withActivePromo();
        foreach ([
            'midtrans' => [['services.midtrans.server_key' => 'k'], ['token' => 't', 'redirect_url' => 'https://bayar.test/x']],
            'duitku' => [['services.duitku.merchant_code' => 'D1', 'services.duitku.api_key' => 'k'], ['statusCode' => '00', 'reference' => 'R', 'paymentUrl' => 'https://bayar.test/x']],
        ] as $gateway => [$config, $ok]) {
            config(['services.payments.demo_enabled' => false, 'services.midtrans.enabled' => false, 'services.duitku.enabled' => false, 'services.qiospay.enabled' => false,
                "services.$gateway.enabled" => true] + $config);
            [$owner, $tenant] = $this->makeUserWithTenant('owner');
            $putus = true;
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(function () use (&$putus, $ok) {
                return $putus ? throw new \Illuminate\Http\Client\ConnectionException('timeout') : Http::response($ok);
            });

            $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Halaman pembayaran belum bisa dibuka')->assertDontSee('Lanjut Bayar');
            $this->assertSame(['failed'], Payment::where('tenant_id', $tenant->id)->pluck('status')->all(), $gateway);

            // Tagihan buntu dari versi lama (menggantung tanpa halaman bayar) juga tidak dilanjutkan
            Payment::where('tenant_id', $tenant->id)->update(['status' => 'pending']);
            $putus = false;
            $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertOk()->assertSee('Lanjut Bayar')->assertDontSee('Melanjutkan tagihan');
        }
    }

    public function test_pl2_membayar_tidak_mencabut_suspend(): void
    {
        config(['services.payments.demo_enabled' => true]);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $payment = app(PaymentService::class)->createCheckout($tenant, 'lengkap');
        $tenant->forceFill(['subscription_status' => Tenant::SUSPENDED])->save();

        $this->actingAs($owner)->get('/billing/checkout?plan=lengkap')->assertRedirect(route('billing.expired'));
        $this->assertSame(1, Payment::count());

        // Pembayaran yang telanjur masuk dicatat dan menambah masa aktif, tapi toko tetap disuspend
        app(PaymentService::class)->markPaid($payment);
        $tenant->refresh();
        $this->assertSame(['paid', Tenant::SUSPENDED, 'lengkap'], [$payment->fresh()->status, $tenant->subscription_status, $tenant->subscription_plan]);
        $this->assertEqualsWithDelta(30, now()->diffInDays($tenant->subscription_ends_at), 1);
    }

    public function test_pl2_cabut_suspend_tidak_memotong_masa_yang_sudah_dibayar(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => Tenant::SUSPENDED, 'subscription_ends_at' => now()->addDays(200)])->save();
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('activate');
        $this->assertSame('active', $tenant->fresh()->subscription_status);
        $this->assertEqualsWithDelta(200, now()->diffInDays($tenant->fresh()->subscription_ends_at), 1);
    }

    // ===== AD-2 =====

    private function admin(): Admin
    {
        return Admin::create(['name' => 'Tim', 'email' => 'tim@tosellba.test', 'password' => 'rahasia-sekali-123']);
    }

    public function test_ad2_perpanjang_trial_tidak_menghapus_masa_berbayar(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(200), 'trial_ends_at' => null])->save();
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])
            ->assertDontSee('Perpanjang trial 14 hari')->call('extendTrial');
        $this->assertSame('lengkap', $tenant->fresh()->subscription_plan);
        $this->assertEqualsWithDelta(200, now()->diffInDays($tenant->fresh()->subscription_ends_at), 1);
    }

    public function test_ad2_jumlah_hari_tidak_bisa_diatur_dari_browser(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill(['trial_ends_at' => now()->subDay()])->save();
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])
            ->assertSee('Perpanjang trial 14 hari')->call('extendTrial', 36500);
        $this->assertEqualsWithDelta(14, now()->diffInDays($tenant->fresh()->trial_ends_at), 1);
    }

    // ===== BR-1 =====

    public function test_br1_opname_menerapkan_selisih_bukan_menimpa_penjualan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $gula = $this->product();
        $opname = Livewire::actingAs($owner)->test('opname.create')->call('addProduct', $gula->id)->call('setActual', 0, 9);
        $gula->decrement('stock', 2);   // terjual selagi menghitung
        $opname->call('save', 'post');
        $this->assertSame(7, $gula->fresh()->stock);
        $this->assertSame(-1, (int) StockMovement::sole()->quantity);
    }

    public function test_br1_draft_diposting_belakangan_dan_hanya_sekali(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $gula = $this->product();
        Livewire::actingAs($owner)->test('opname.create')->call('addProduct', $gula->id)->call('setActual', 0, 9)->call('save', 'draft');
        $gula->decrement('stock', 5);
        $id = StockOpname::sole()->id;
        $tab1 = Livewire::actingAs($owner)->test('opname.show', ['id' => $id]);
        $tab1->call('post');
        $tab1->call('post');
        $this->assertSame(4, $gula->fresh()->stock);
        $this->assertSame(1, StockMovement::count());
        $this->assertSame('posted', StockOpname::sole()->status);
    }

    // ===== BR-2 & LP-6 =====

    public function test_br2_ubah_harga_tidak_mengembalikan_stok_lama(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $gula = $this->product();
        $form = Livewire::actingAs($owner)->test('products.form', ['id' => $gula->id]);
        $gula->decrement('stock', 2);
        $form->set('selling_price', 75_000)->call('save')->assertHasNoErrors();
        $this->assertSame([8, 75_000], [$gula->fresh()->stock, $gula->fresh()->selling_price]);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_br2_stok_yang_diganti_dan_stok_awal_tercatat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $gula = $this->product();
        $form = Livewire::actingAs($owner)->test('products.form', ['id' => $gula->id])->set('stock', 3);
        $gula->decrement('stock', 1);
        $form->call('save')->assertHasNoErrors();
        $this->assertSame(2, $gula->fresh()->stock);   // dikurangi 7, penjualan 1 tetap terhitung
        $m = StockMovement::sole();
        $this->assertSame(['out', 7, $owner->id], [$m->type, (int) $m->quantity, $m->user_id]);

        Livewire::actingAs($owner)->test('products.form')->set('name', 'Kopi')->set('selling_price', 1000)->set('stock', 40)->call('save')->assertHasNoErrors();
        $kopi = Product::firstWhere('name', 'Kopi');
        $this->assertSame(40, $kopi->stock);
        $this->assertSame(['in', 40, 'Stok awal'], array_values(StockMovement::where('product_id', $kopi->id)->sole()->only(['type', 'quantity', 'note'])));
    }

    public function test_lp6_stok_dan_harga_beli_masuk_catatan_perubahan_satu_kali(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $gula = $this->product();
        Livewire::actingAs($owner)->test('products.form', ['id' => $gula->id])
            ->set('stock', 5)->set('purchase_price', 50_000)->call('save')->assertHasNoErrors();
        $this->assertSame(['product.updated', 'stock.changed'], ActivityLog::orderBy('id')->pluck('action')->all());
        $this->assertSame(['purchase_price' => [60_000, 50_000]], ActivityLog::firstWhere('action', 'product.updated')->changes);
        Livewire::actingAs($owner)->test('reports.activity')->assertSee('Harga beli Rp 60.000 → Rp 50.000')->assertSee('−5 pcs keluar');
    }

    // ===== LP-1 =====

    public function test_lp1_diskon_mengurangi_untung_di_semua_tempat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 2]], 125_000, ['discount' => 15_000]);

        $this->assertSame(5000, Livewire::test('reports.index')->assertSee('Margin 4%')->viewData('profit'));
        $this->assertSame(5000, Livewire::test('dashboard.index')->viewData('profitToday'));
        $this->assertSame(5000, Livewire::test('reports.branches')->viewData('sum')['profit']);
        $this->assertSame(5000, SalesReport::build(now()->startOfDay(), now()->endOfDay())['profit']);
        $this->assertSame(5000, Livewire::test('sales.detail', ['id' => $sale->id])->viewData('profit'));
        $this->get(route('reports.print', ['period' => 'today']))->assertOk()->assertSee('Rp 5.000')->assertSee('belum dikurangi diskon');
    }

    public function test_lp1_diskon_transaksi_batal_tidak_ikut(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product();
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 70_000);
        app(SaleService::class)->void(app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 60_000, ['discount' => 10_000]), 'Salah', $owner);
        $this->assertSame([$tenant->id => 10_000], SalesReport::profit([$tenant->id], now()->startOfDay(), now()->endOfDay()));
    }

    // ===== WD-1 =====

    public function test_wd1_meja_dengan_tagihan_tidak_bisa_dinonaktifkan_dan_tagihannya_tidak_hilang(): void
    {
        [$owner] = $this->warung();
        $menu = $this->menu();
        $table = DiningTable::create(['name' => 'Meja 1']);
        $res = $this->fnbCheckout($owner, [['product_id' => $menu->id, 'qty' => 1]], ['table_id' => $table->id, 'later' => true]);
        $this->assertTrue($res['ok']);

        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('toggle', $table->id)->assertDispatched('toast', message: 'Masih ada tagihan belum dibayar di meja ini');
        $this->assertTrue($table->fresh()->is_active);

        // Sudah telanjur nonaktif: tagihannya tetap terlihat dan bisa dibuka
        $table->update(['is_active' => false]);
        Livewire::actingAs($owner)->test('fnb.tables')->assertSee('Meja 1 (nonaktif)')
            ->call('open', 's:'.$res['sale']['id'])->assertSee('15.000')
            ->call('pay', [$res['sale']['id']], 'tunai', 15_000)->assertHasNoErrors();
        $this->assertSame(0, Sale::open()->count());

        $table->update(['is_active' => true]);
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('toggle', $table->id);
        $this->assertFalse($table->fresh()->is_active);
    }

    // ===== DP-1 =====

    public function test_dp1_hapus_bahan_hpp_dihitung_ulang_dan_riwayat_tetap_ada(): void
    {
        [$owner] = $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40_000]);
        $mie = Ingredient::create(['name' => 'Mie', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20_000]);
        $menu = $this->menu();
        app(RecipeService::class)->saveRecipe($menu, [$ayam->id => 100, $mie->id => 100]);
        $this->buy($ayam, 40_000);
        app(StockControlService::class)->recordCount([$ayam->id => 500]);
        $moves = IngredientMovement::count();

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->call('deleteIngredient', $ayam->id)->assertHasNoErrors();

        $this->assertSame(2000, (int) $menu->fresh()->purchase_price);
        $this->assertSame([1, 1, $moves], [IngredientPurchaseItem::count(), IngredientCountItem::count(), IngredientMovement::count()]);
        $this->assertSame(['Mie'], Ingredient::pluck('name')->all());
        Livewire::actingAs($owner)->test('fnb.purchases')->assertSee('Ayam (dihapus)');
        Livewire::actingAs($owner)->test('fnb.counts')->assertOk();

        // Nama aslinya bisa dipakai lagi, dihapus lagi pun tidak bentrok
        $lagi = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram']);
        $page->call('deleteIngredient', $lagi->id)->assertHasNoErrors();
        Ingredient::create(['name' => 'Ayam', 'unit' => 'gram']);
        $this->assertSame(4, Ingredient::withTrashed()->count());
    }

    // ===== DP-2 =====

    public function test_dp2_batal_belanja_mengembalikan_harga(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30_000]);
        $menu = $this->menu();
        app(RecipeService::class)->saveRecipe($menu, [$bawang->id => 20]);
        $svc = app(IngredientPurchaseService::class);

        $svc->void($this->buy($bawang, 300_000));
        $this->assertSame([1000, 30_000, 600], [$bawang->fresh()->pack_size, $bawang->fresh()->pack_price, (int) $menu->fresh()->purchase_price]);

        // Dua belanja: yang pertama dibatalkan dulu, lalu yang kedua → kembali ke harga semula, bukan ke yang salah
        $salah = $this->buy($bawang, 300_000);
        $kedua = $this->buy($bawang, 32_000, 500);
        $svc->void($salah);
        $this->assertSame([500, 32_000], [$bawang->fresh()->pack_size, $bawang->fresh()->pack_price]);
        $svc->void($kedua);
        $this->assertSame([1000, 30_000, 0], [$bawang->fresh()->pack_size, $bawang->fresh()->pack_price, $bawang->fresh()->stock]);

        // Harga yang diubah sendiri sesudah belanja tidak ditimpa
        $belanja = $this->buy($bawang, 300_000);
        $bawang->fresh()->update(['pack_price' => 31_000]);
        $svc->void($belanja);
        $this->assertSame(31_000, $bawang->fresh()->pack_price);
    }

    public function test_dp2_bahan_ditulis_dua_kali_dalam_satu_belanja(): void
    {
        $this->warung();
        $b = Ingredient::create(['name' => 'Bawang', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30_000]);
        $line = fn ($price) => ['ingredient_id' => $b->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => $price];
        $svc = app(IngredientPurchaseService::class);
        $svc->void($svc->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'], [$line(40_000), $line(50_000)]));
        $this->assertSame([30_000, 0], [$b->fresh()->pack_price, $b->fresh()->stock]);
    }

    // ===== LP-7 =====

    public function test_lp7_excel_besar_hemat_memori_dan_isinya_lengkap(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $start = now()->subDays(100)->startOfDay();
        $sales = $items = [];
        for ($i = 1; $i <= 3000; $i++) {
            $at = $start->copy()->addMinutes($i * 40)->toDateTimeString();
            $sales[] = ['id' => $i, 'tenant_id' => $tenant->id, 'invoice_number' => 'INV-'.$i, 'user_id' => $owner->id, 'subtotal_amount' => 20_000, 'discount_amount' => 1000, 'total_amount' => 19_000,
                'paid_amount' => 19_000, 'change_amount' => 0, 'payment_method' => $i % 3 ? 'tunai' : 'qris', 'status' => 'completed', 'source' => 'cashier', 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at];
            foreach (['Teh', 'Kopi'] as $name) {
                $items[] = ['sale_id' => $i, 'product_name' => $name, 'purchase_price' => 6000, 'selling_price' => 10_000, 'quantity' => 1, 'subtotal' => 10_000];
            }
        }
        foreach (array_chunk($sales, 200) as $c) DB::table('sales')->insert($c);
        foreach (array_chunk($items, 400) as $c) DB::table('sale_items')->insert($c);
        unset($sales, $items);

        gc_collect_cycles();
        memory_reset_peak_usage();
        $base = memory_get_usage();
        $file = $this->actingAs($owner)->get(route('billing.export'))->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertLessThan(24 * 1048576, memory_get_peak_usage() - $base);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file));
        $sheet = fn ($n) => simplexml_load_string($zip->getFromName("xl/worksheets/sheet$n.xml"));
        $this->assertCount(3001, $sheet(2)->sheetData->row);
        $this->assertCount(6001, $sheet(3)->sheetData->row);
        $this->assertStringContainsString('<v>21000000</v>', $sheet(1)->asXML());   // untung: 3000 × (8.000 − 1.000)
        $this->assertStringContainsString('INV-3000', $sheet(3)->sheetData->row[6000]->asXML());
        $this->assertStringContainsString('Untung sebelum diskon', $sheet(3)->sheetData->row[0]->asXML());
    }
}

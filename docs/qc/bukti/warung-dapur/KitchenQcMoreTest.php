<?php

namespace Tests\Qc\WarungDapur;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Models\Supplier;
use App\Services\IngredientPurchaseService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC warung bagian dapur, lanjutan. Sama seperti KitchenQcTest: test LULUS = perilaku yang ditulis di sini
 * memang terjadi sekarang. Yang berawalan test_ok_ adalah hal yang dicek dan ternyata sudah benar.
 */
class KitchenQcMoreTest extends TestCase
{
    use RefreshDatabase;

    private function warung(string $role = 'owner'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung QC');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        return [$user, $tenant->fresh()];
    }

    private function menu(string $name, int $price = 10000, array $extra = []): Product
    {
        return Product::create($extra + ['name' => $name, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    public function test_sama_dengan_sistem_pada_stok_minus_membuat_hitungan_tidak_bisa_disimpan(): void
    {
        $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 17000, 'stock' => -120]);
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 800]);

        Livewire::test('fnb.count-create')
            ->set("counted.{$ayam->id}", 750)
            ->call('sameAsSystem', $gula->id)->assertSet("counted.{$gula->id}", -120)->assertSee('Cocok')
            ->call('save')
            ->assertHasErrors("counted.{$gula->id}")
            ->assertNoRedirect()
            ->assertDontSee('minimal');   // pesannya tidak punya tempat tampil di halaman (hanya jadi toast umum)
        $this->assertSame(0, IngredientCount::count());
        $this->assertSame(800, $ayam->fresh()->stock);
    }

    public function test_angka_sangat_besar_lolos_validasi_form_bahan(): void
    {
        [$owner] = $this->warung();

        // SQLite menerima; kolom MySQL unsignedInteger (maks 4.294.967.295) + strict mode akan menolak dengan error 1264 → halaman 500
        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient')
            ->set('name', 'Gula')->set('packSize', '1.000')->set('packPrice', '99.999.999.999')->set('minStock', '99.999.999.999')
            ->call('saveIngredient')->assertHasNoErrors();
        $this->assertSame(99999999999, Ingredient::firstWhere('name', 'Gula')->pack_price);
    }

    public function test_hitung_ulang_dengan_angka_minus_mengosongkan_stok(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 17000, 'stock' => 900]);

        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openStock', $gula->id, 'adjust')->set('qty', '-5')->call('saveStock')->assertHasNoErrors();
        $this->assertSame(0, $gula->fresh()->stock);
    }

    public function test_takaran_yang_dihapus_lalu_namanya_dipakai_takaran_lain_resep_ikut_berubah(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000,
            'measures' => [['name' => 'sdm', 'size' => 13], ['name' => 'sdt', 'size' => 4]]]);
        $teh = $this->menu('Es Teh');
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => ['quantity' => 2, 'measure' => 'sdm']]);   // 26 g

        // Hapus "sdm", lalu "sdt" diganti nama jadi "sdm"
        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient', $gula->id)
            ->call('removeMeasure', 0)->set('measures.0.name', 'sdm')->call('saveIngredient')->assertHasNoErrors();

        $row = $teh->recipeItems()->first();
        $this->assertSame(['sdm', 8], [$row->measure, $row->quantity]);   // resep 2 sdm (26 g) diam-diam jadi 8 g
    }

    public function test_isi_takaran_sangat_kecil_tersimpan_nol(): void
    {
        [$owner] = $this->warung();
        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient')
            ->set('name', 'Vanili')->set('unit', 'gram')->set('packSize', '100')
            ->call('addMeasure')->set('measures.0.name', 'tetes')->set('measures.0.size', '0,004')
            ->call('saveIngredient')->assertHasNoErrors();
        $v = Ingredient::firstWhere('name', 'Vanili');
        $this->assertSame(0.0, (float) $v->measures[0]['size']);
        $this->assertNull($v->measureSize('tetes'));
    }

    public function test_pesan_ke_supplier_tanpa_nomor_wa_tetap_bilang_dikirim(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000]);
        $order = app(IngredientPurchaseService::class)->order(['supplier_id' => Supplier::create(['name' => 'Pak Darto'])->id],
            [['ingredient_id' => $bawang->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 30000]], send: false);

        Livewire::test('fnb.purchases')->call('markOrdered', $order->id)
            ->assertDispatched('toast', message: 'Pesanan dikirim ke supplier');
        $this->assertSame('ordered', $order->fresh()->status);
    }

    public function test_riwayat_bahan_hanya_60_baris_terakhir(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 17000, 'stock' => 0]);
        foreach (range(1, 75) as $n) {
            IngredientMovement::create(['ingredient_id' => $gula->id, 'type' => 'in', 'quantity' => $n, 'note' => 'Masuk ke-'.$n]);
        }
        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->set('tab', 'riwayat');
        $this->assertCount(60, $page->viewData('movements'));
        $page->assertDontSee('Tampilkan lebih banyak');
    }

    public function test_kemasan_yang_sama_dua_kali_baris_kedua_dibuang_diam_diam(): void
    {
        [$owner] = $this->warung();
        $sendok = Ingredient::create(['name' => 'Sendok plastik', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 100, 'pack_price' => 10000, 'stock' => 100]);
        $bakso = $this->menu('Bakso');

        // 1 sendok selalu + 1 sendok tambahan saat dibungkus
        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $bakso->id)
            ->call('addPack')->set('packs.0.ingredient_id', $sendok->id)->set('packs.0.takeaway', false)
            ->call('addPack')->set('packs.1.ingredient_id', $sendok->id)->set('packs.1.takeaway', true)
            ->call('saveRecipe')->assertHasNoErrors();
        $this->assertSame(1, $bakso->recipeItems()->count());
        $this->assertFalse((bool) $bakso->recipeItems()->value('takeaway_only'));
    }

    public function test_hapus_kemasan_yang_dipakai_tiap_pesanan_meninggalkan_baris_kosong(): void
    {
        [$owner] = $this->warung();
        $kresek = Ingredient::create(['name' => 'Kantong kresek', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 8000]);
        app(RecipeService::class)->saveOrderPackaging([$kresek->id => 1]);
        TenantContext::set(TenantContext::current()->fresh(), 'owner');

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->set('tab', 'kemasan')->call('deleteIngredient', $kresek->id);
        $page->assertSet('orderPacks', [['ingredient_id' => $kresek->id, 'quantity' => 1]]);   // baris yatim tetap tampil
        $this->assertSame([$kresek->id => 1], RecipeService::orderPackaging(TenantContext::current()->fresh()));
    }

    // ---------- yang dicek dan sudah benar ----------

    public function test_ok_terima_dua_kali_ditolak(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000]);
        $order = app(IngredientPurchaseService::class)->order(['supplier_id' => Supplier::create(['name' => 'CV'])->id],
            [['ingredient_id' => $bawang->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 30000]], send: true);

        $tab1 = Livewire::test('fnb.purchase-receive', ['id' => $order->id]);
        $tab2 = Livewire::test('fnb.purchase-receive', ['id' => $order->id]);
        $tab1->call('receive')->assertRedirect(route('fnb.purchases'));
        $tab2->call('receive')->assertDispatched('toast', message: 'Pesanan ini sudah diterima atau dibatalkan');
        $this->assertSame(2000, $bawang->fresh()->stock);
        $this->get(route('fnb.purchases.receive', $order->id))->assertNotFound();
    }

    public function test_ok_batal_dua_kali_ditolak_dan_stok_tidak_dobel(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => 500]);
        $p = app(IngredientPurchaseService::class)->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $bawang->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 30000]]);
        $page = Livewire::test('fnb.purchases')->set('voidId', $p->id)->call('void');
        $page->set('voidId', $p->id)->call('void')->assertDispatched('toast', message: 'Belanja ini sudah dibatalkan');
        $this->assertSame(500, $bawang->fresh()->stock);
    }

    public function test_ok_jual_bungkus_bayar_nanti_dan_batal_mengembalikan_persis(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 100]);
        $cup = Ingredient::create(['name' => 'Cup plastik', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 15000, 'stock' => 5]);
        $kresek = Ingredient::create(['name' => 'Kantong kresek', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 8000, 'stock' => 5]);
        $teh = $this->menu('Es Teh', 5000);
        $svc = app(RecipeService::class);
        $svc->saveRecipe($teh, [$gula->id => 30, $cup->id => ['quantity' => 1, 'takeaway' => true]]);
        $svc->saveOrderPackaging([$kresek->id => 1]);
        TenantContext::set(TenantContext::current()->fresh(), 'owner');

        // Bayar nanti + bungkus, 2 baris menu yang sama (qty 3 + 2): bahan langsung terpakai, stok boleh minus
        $open = app(SaleService::class)->checkout(
            [['product_id' => $teh->id, 'qty' => 3], ['product_id' => $teh->id, 'qty' => 2]], 0,
            ['pay_later' => true, 'customer_label' => 'Bu Rina', 'order_type' => 'takeaway']);
        $this->assertSame([-50, 0, 4], [$gula->fresh()->stock, $cup->fresh()->stock, $kresek->fresh()->stock]);

        app(SaleService::class)->settle([$open->id], 'tunai', 25000, $owner);
        $this->assertSame([-50, 0, 4], [$gula->fresh()->stock, $cup->fresh()->stock, $kresek->fresh()->stock], 'melunasi tidak memotong bahan lagi');

        $svc->saveRecipe($teh, [$gula->id => 99]);
        app(SaleService::class)->void($open->fresh(), 'salah pesan', $owner);
        $this->assertSame([100, 5, 5], [$gula->fresh()->stock, $cup->fresh()->stock, $kresek->fresh()->stock]);
    }

    public function test_ok_kiriman_ulang_offline_tidak_memotong_bahan_dua_kali(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 1000]);
        $teh = $this->menu('Es Teh', 5000);
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => 30]);

        $uuid = (string) \Illuminate\Support\Str::uuid();
        foreach ([1, 2] as $try) {
            $res = $this->fnbCheckout($owner, [['product_id' => $teh->id, 'qty' => 2]], ['uuid' => $uuid, 'paid' => 10000, 'order_type' => 'dine_in'], offline: true, sentAt: now()->getTimestampMs());
            $this->assertTrue($res['ok']);
        }
        $this->assertSame(940, $gula->fresh()->stock);
    }

    public function test_ok_tanpa_fitur_berbayar_halaman_bahan_tetap_jalan_dan_halaman_kontrol_terkunci(): void
    {
        [$owner, $tenant] = $this->warung();
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        TenantContext::set($tenant->fresh(), 'owner');

        $this->get(route('fnb.ingredients'))->assertOk()->assertSee('Catat belanja');
        foreach (['fnb.purchases', 'fnb.purchases.create', 'fnb.storeroom', 'fnb.counts', 'fnb.counts.create'] as $route) {
            $this->get(route($route))->assertRedirect(route('more.plan', ['fitur' => 'ingredient_purchases']));
        }
    }
}

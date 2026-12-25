<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Support\KitchenLibrary;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Takaran dapur (sdm, gelas, centong), kemasan bungkus, dan contoh resep. */
class KitchenRecipeTest extends TestCase
{
    use RefreshDatabase;

    private function warung(): \App\Models\User
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Takaran');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        return $user;
    }

    private function menu(string $name, int $price = 10000, array $extra = []): Product
    {
        return Product::create($extra + ['name' => $name, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    private function gula(int $stock = 1000): Ingredient
    {
        return Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => $stock, 'measures' => [['name' => 'sdm', 'size' => 13], ['name' => 'sdt', 'size' => 4]]]);
    }

    private function es(int $stock = 10000): Ingredient
    {
        return Ingredient::create(['name' => 'Es batu', 'unit' => 'gram', 'pack_size' => 10000, 'pack_price' => 20000, 'stock' => $stock, 'measures' => [['name' => 'gelas', 'size' => 150]]]);
    }

    private function kemasan(string $name, int $packPrice, int $stock = 100): Ingredient
    {
        return Ingredient::create(['name' => $name, 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => $packPrice, 'stock' => $stock]);
    }

    // ---------- takaran ----------

    public function test_resep_dengan_takaran_menghitung_hpp_dan_mengurangi_stok(): void
    {
        $this->warung();
        [$gula, $es, $teh] = [$this->gula(), $this->es(), $this->menu('Es Teh')];

        $cost = app(RecipeService::class)->saveRecipe($teh, [
            $gula->id => ['quantity' => 2, 'measure' => 'sdm'],
            $es->id   => ['quantity' => 0.5, 'measure' => 'gelas'],
        ]);

        $this->assertSame(670, $cost);   // 26 gram × 20 + 75 gram × 2
        $this->assertSame(['Gula pasir 2 sdm', 'Es batu 0,5 gelas'], $teh->recipeItems()->with('ingredient')->get()->map->label()->all());

        app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 3]], 30000);
        $this->assertSame(1000 - 78, $gula->fresh()->stock);
        $this->assertSame(10000 - 225, $es->fresh()->stock);
    }

    public function test_isi_takaran_diubah_diganti_nama_atau_dihapus_resep_ikut_menyesuaikan(): void
    {
        $owner = $this->warung();
        [$gula, $teh] = [$this->gula(), $this->menu('Es Teh')];
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => ['quantity' => 2, 'measure' => 'sdm']]);

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient', $gula->id)
            ->assertSet('measures.0.name', 'sdm')->assertSet('measures.0.yield', '77')
            ->set('measures.0.name', 'sendok makan')->set('measures.0.size', '15')->call('saveIngredient')->assertHasNoErrors();
        $row = $teh->recipeItems()->first();
        $this->assertSame(['sendok makan', 2.0, 30.0], [$row->measure, $row->measure_qty, $row->quantity]);
        $this->assertSame(600, (int) $teh->fresh()->purchase_price);

        // Takaran dihapus: jumlah terakhir tetap, hanya ditulis dalam gram
        $page->call('openIngredient', $gula->id)->call('removeMeasure', 0)->call('saveIngredient')->assertHasNoErrors();
        $row = $teh->recipeItems()->with('ingredient')->first();
        $this->assertSame([null, 30.0, 'Gula pasir 30 gram'], [$row->measure, $row->quantity, $row->label()]);
    }

    public function test_isi_takaran_dan_satu_kemasan_jadi_berapa_saling_menghitung(): void
    {
        $owner = $this->warung();

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient')->call('pick', 'Es batu')
            ->assertSet('packSize', '10.000')->assertSet('measures.0.name', 'gelas')->assertSet('measures.0.size', '150')->assertSet('measures.0.yield', '67')
            ->assertSee('Angka ini perkiraan umum')
            ->set('measures.0.yield', '50')->assertSet('measures.0.size', '200')      // "1 kantong jadi 50 gelas"
            ->set('packSize', '5.000')->assertSet('measures.0.yield', '25')
            ->set('packPrice', '10.000')->set('stock', '20.000')->call('saveIngredient')->assertHasNoErrors();

        $es = Ingredient::firstWhere('name', 'Es batu');
        $this->assertSame([5000, 10000, 20000, 200.0], [$es->pack_size, $es->pack_price, $es->stock, $es->measureSize('gelas')]);
        $page->assertSee('≈ 100 gelas');
    }

    public function test_takaran_kembar_kosong_atau_sama_dengan_satuan_ditolak(): void
    {
        $owner = $this->warung();
        $gula = $this->gula();

        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient', $gula->id)
            ->set('measures.1.name', 'SDM')->call('saveIngredient')->assertHasErrors('measures.1.name')
            ->set('measures.1.name', 'gram')->call('saveIngredient')->assertHasErrors('measures.1.name')
            ->set('measures.1.name', 'sdt')->set('measures.1.size', '0')->call('saveIngredient')->assertHasErrors('measures.1.size');
        $this->assertSame(13.0, $gula->fresh()->measureSize('sdm'));
    }

    public function test_jumlah_di_resep_menerima_koma_dan_pecahan(): void
    {
        $owner = $this->warung();
        [$es, $teh] = [$this->es(), $this->menu('Es Teh')];

        foreach (['0,5' => 75, '1/2' => 75, '1 1/2' => 225, '1½' => 225, '2' => 300] as $typed => $grams) {
            Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $teh->id)
                ->set('rows.0.ingredient_id', $es->id)->set('rows.0.measure', 'gelas')->set('rows.0.quantity', (string) $typed)
                ->call('saveRecipe')->assertHasNoErrors();
            $this->assertSame((float) $grams, $teh->recipeItems()->value('quantity'), (string) $typed);
        }
    }

    // ---------- stok ----------

    public function test_tambah_stok_per_kemasan_dan_hitung_ulang_dalam_takaran(): void
    {
        $owner = $this->warung();
        $es = $this->es(0);

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')
            ->call('openStock', $es->id, 'restock')->assertSet('qtyIn', '@')
            ->set('qty', '2')->assertSee('= 20.000 gram')->assertSee('≈ 133 gelas')
            ->set('totalPrice', '50.000')->call('saveStock')->assertHasNoErrors();
        $es->refresh();
        $this->assertSame([20000, 10000, 25000], [$es->stock, $es->pack_size, $es->pack_price]);   // isi 1 kantong tetap, harganya jadi 25.000

        $page->call('openStock', $es->id, 'adjust')->assertSet('qtyIn', '')->set('qtyIn', 'gelas')->set('qty', '60')->call('saveStock')->assertHasNoErrors();
        $this->assertSame(9000, $es->fresh()->stock);

        // Teks bukan angka ditolak, tidak dianggap nol; nol sungguhan boleh (habis)
        $page->call('openStock', $es->id, 'adjust')->set('qty', 'habis')->call('saveStock')->assertHasErrors('qty');
        $this->assertSame(9000, $es->fresh()->stock);
        $page->set('qty', '0')->call('saveStock')->assertHasNoErrors();
        $this->assertSame(0, $es->fresh()->stock);
    }

    public function test_bahan_yang_stoknya_belum_pernah_diisi_tidak_disebut_hampir_habis(): void
    {
        $owner = $this->warung();
        $gula = $this->gula(0);
        $gula->update(['min_stock' => 500]);

        Livewire::actingAs($owner)->test('fnb.ingredients')->assertSee('Stok belum')->assertDontSee('Hampir habis')
            ->call('openStock', $gula->id, 'adjust')->set('qty', '100')->call('saveStock')
            ->assertSee('Hampir habis')->assertDontSee('Stok belum');
    }

    // ---------- kemasan ----------

    public function test_kemasan_terpakai_dan_masuk_modal_hanya_saat_dibungkus(): void
    {
        $this->warung();
        [$gula, $teh, $nasi] = [$this->gula(), $this->menu('Es Teh'), $this->menu('Nasi')];
        [$cup, $tisu, $kresek] = [$this->kemasan('Cup plastik', 15000), $this->kemasan('Tisu', 5000), $this->kemasan('Kantong kresek', 10000)];
        $svc = app(RecipeService::class);
        $svc->saveRecipe($teh, [
            $gula->id => ['quantity' => 1, 'measure' => 'sdm'],
            $cup->id  => ['quantity' => 1, 'takeaway' => true],
            $tisu->id => ['quantity' => 1, 'takeaway' => false],
        ]);
        $svc->saveOrderPackaging([$kresek->id => 1]);
        $this->assertSame([360, 300], [(int) $teh->fresh()->purchase_price, $svc->takeawayCostOf($teh->fresh())]);   // 13×20 + tisu 100; cup 300

        $sell = fn (array $meta, int $qty = 2) => app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => $qty], ['product_id' => $nasi->id, 'qty' => 1]], 100000, $meta);
        $stock = fn () => [$cup->fresh()->stock, $tisu->fresh()->stock, $kresek->fresh()->stock];

        $dineIn = $sell(['order_type' => 'dine_in']);
        $this->assertSame([100, 98, 100], $stock());
        $this->assertSame(360, (int) $dineIn->items->firstWhere('product_id', $teh->id)->purchase_price);

        $takeaway = $sell(['order_type' => 'takeaway']);
        $this->assertSame([98, 96, 99], $stock());   // cup per porsi, kresek sekali per pesanan
        $this->assertSame(660, (int) $takeaway->items->firstWhere('product_id', $teh->id)->purchase_price);
        $this->assertSame(0, (int) $takeaway->items->firstWhere('product_id', $nasi->id)->purchase_price);
        $this->assertSame(360, (int) $teh->fresh()->purchase_price, 'HPP menu sendiri tidak ikut naik');
    }

    public function test_pesanan_ojol_memakai_kemasan_bungkus(): void
    {
        $this->warung();
        [$teh, $cup] = [$this->menu('Es Teh', 10000), $this->kemasan('Cup plastik', 15000)];
        app(RecipeService::class)->saveRecipe($teh, [$cup->id => ['quantity' => 1, 'takeaway' => true]]);
        SalesChannel::where('code', 'gofood')->exists() || SalesChannel::create(['code' => 'gofood', 'name' => 'GoFood', 'is_active' => true]);
        SalesChannel::where('code', 'gofood')->update(['is_active' => true]);

        $sale = app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 2]], 0, ['channel' => 'gofood']);
        $this->assertSame('takeaway', $sale->order_type);
        $this->assertSame(98, $cup->fresh()->stock);
        $this->assertSame(0, (int) $sale->items->first()->purchase_price, 'Modal menunya belum diisi: harga cup jangan dikira modal menu');
    }

    public function test_batal_mengembalikan_yang_dulu_terpakai_walau_resep_sudah_diubah(): void
    {
        $owner = $this->warung();
        [$gula, $es, $cup, $teh] = [$this->gula(), $this->es(), $this->kemasan('Cup plastik', 15000), $this->menu('Es Teh')];
        $svc = app(RecipeService::class);
        $svc->saveRecipe($teh, [$gula->id => ['quantity' => 2, 'measure' => 'sdm'], $cup->id => ['quantity' => 1, 'takeaway' => true]]);
        $sale = app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 2]], 20000, ['order_type' => 'takeaway']);
        $this->assertSame([948, 98], [$gula->fresh()->stock, $cup->fresh()->stock]);

        $svc->saveRecipe($teh, [$es->id => ['quantity' => 1, 'measure' => 'gelas']]);
        app(SaleService::class)->void($sale, 'salah pesan', $owner);
        $this->assertSame([1000, 100, 10000], [$gula->fresh()->stock, $cup->fresh()->stock, $es->fresh()->stock]);
    }

    public function test_resep_berisi_kemasan_saja_tidak_menghapus_modal_yang_diisi_sendiri(): void
    {
        $this->warung();
        $cup = $this->kemasan('Cup plastik', 15000);
        $kopi = $this->menu('Kopi Titipan', 10000, ['purchase_price' => 6000]);

        app(RecipeService::class)->saveRecipe($kopi, [$cup->id => ['quantity' => 1, 'takeaway' => true]]);
        $this->assertSame(6000, (int) $kopi->fresh()->purchase_price);
    }

    public function test_kemasan_diatur_lewat_halaman(): void
    {
        $owner = $this->warung();
        [$gula, $teh] = [$this->gula(), $this->menu('Es Teh')];

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->set('tab', 'kemasan')
            ->call('openIngredient', null, 'kemasan')->assertDontSee('Takaran dapur')->call('pick', 'Cup plastik')
            ->set('stock', '100')->call('saveIngredient')->assertHasNoErrors();
        $cup = Ingredient::firstWhere('name', 'Cup plastik');
        $this->assertSame(['kemasan', 'pcs', 50, 100], [$cup->kind, $cup->unit, $cup->pack_size, $cup->stock]);

        $page->call('addOrderPack')->set('orderPacks.0.ingredient_id', $cup->id)->call('saveOrderPacks');
        $this->assertSame([$cup->id => 1], RecipeService::orderPackaging(TenantContext::current()->fresh()));

        $page->call('openRecipe', $teh->id)
            ->set('rows.0.ingredient_id', $gula->id)->assertSet('rows.0.measure', 'sdm')->set('rows.0.quantity', '1')
            ->call('addPack')->set('packs.0.ingredient_id', $cup->id)
            ->assertSee('Kalau dibungkus')->assertSee('Rp 560')
            ->call('saveRecipe')->assertHasNoErrors();
        $this->assertTrue((bool) $teh->recipeItems()->where('ingredient_id', $cup->id)->value('takeaway_only'));
        $this->assertSame(260, (int) $teh->fresh()->purchase_price);

        // Dibuka lagi: bahan dan kemasan kembali ke bagiannya masing-masing
        $page->call('openRecipe', $teh->id)->assertSet('rows.0.measure', 'sdm')->assertSet('rows.0.quantity', '1')->assertCount('rows', 1)
            ->assertSet('packs.0.ingredient_id', $cup->id)->assertSet('packs.0.takeaway', true);
    }

    // ---------- contoh resep ----------

    public function test_daftar_bahan_umum_dan_contoh_resep_saling_cocok(): void
    {
        $lib = config('fnb_library');
        foreach ($lib['ingredients'] + $lib['packaging'] as $name => [$unit, $size, $price, $min, $measures]) {
            $this->assertArrayHasKey($unit, Ingredient::UNITS, $name);
            $this->assertTrue($size > 0 && $price > 0 && $min > 0, $name);
            $this->assertSame([], array_filter($measures, fn ($s) => $s <= 0), $name);
        }
        $aliases = collect($lib['ingredients'] + $lib['packaging'])->flatMap(fn ($r, $name) => [mb_strtolower($name), ...$r[5]]);
        $this->assertSame([], $aliases->duplicates()->values()->all(), 'Nama lain dipakai dua bahan');

        foreach ($lib['recipes'] as $pattern => $rows) {
            $this->assertNotFalse(@preg_match($pattern, ''), $pattern);
            $this->assertContains($rows['bungkus'] ?? 'minuman', array_keys($lib['takeaway']), $pattern);
            unset($rows['bungkus']);
            foreach ($rows as $name => [$qty, $measure]) {
                $this->assertArrayHasKey($name, $lib['ingredients'], $pattern);
                $this->assertArrayHasKey($measure, $lib['ingredients'][$name][4], "$pattern: $name");
                $this->assertGreaterThan(0, $qty);
            }
        }
        foreach ([...array_merge(...array_values(array_map('array_keys', $lib['takeaway']))), ...array_keys($lib['per_order'])] as $name) {
            $this->assertArrayHasKey($name, $lib['packaging']);
        }
        $this->assertSame('Gula pasir', KitchenLibrary::find(' GULA (curah) ')['name']);
        $this->assertNull(KitchenLibrary::find('Kunci Inggris'));
    }

    public function test_isi_resep_dari_contoh_memakai_bahan_yang_sudah_ada(): void
    {
        $owner = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 16000, 'stock' => 700]);
        [$teh, $mie, $aneh] = [$this->menu('Es Teh Manis', 5000, ['purchase_price' => 1234]), $this->menu('Mie Ayam', 12000), $this->menu('Nagasari', 3000, ['purchase_price' => 900])];

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->set('tab', 'resep')
            ->assertSee('3 menu belum punya resep')->assertSee('Ada contoh takaran untuk 2 menu')
            ->call('openSamples')->assertSet('sampleIds', [$teh->id, $mie->id])
            ->assertSee('Gula pasir 2 sdm')->assertSee('1 kantong kresek tiap pesanan bungkus');
        $esKey = array_search('Es batu', [...KitchenLibrary::names(), ...KitchenLibrary::names('kemasan')], true);
        $page->assertSet("samplePrices.$esKey", '15.000')->set("samplePrices.$esKey", '20.000')
            ->set('sampleIds', [(string) $teh->id])->call('applySamples')->assertHasNoErrors();

        $this->assertSame(1, Ingredient::where('name', 'like', 'Gula%')->count(), '"Gula" dikenali sebagai gula pasir');
        $this->assertSame([16000, 700, 13.0], [$gula->fresh()->pack_price, $gula->fresh()->stock, $gula->fresh()->measureSize('sdm')]);
        $this->assertSame(20000, Ingredient::firstWhere('name', 'Es batu')->pack_price);
        $this->assertNull(Ingredient::firstWhere('name', 'Mie basah'), 'Menu yang tidak dicentang tidak menambah bahan');

        $labels = $teh->recipeItems()->with('ingredient')->get()->map->label()->all();
        $this->assertContains('Gula 2 sdm', $labels);
        $this->assertContains('Cup plastik 1 pcs (bungkus)', $labels);
        $this->assertNotSame(1234, (int) $teh->fresh()->purchase_price);
        $this->assertSame([0, 900], [$mie->recipeItems()->count(), (int) $aneh->fresh()->purchase_price]);
        $this->assertSame([Ingredient::firstWhere('name', 'Kantong kresek')->id => 1], RecipeService::orderPackaging(TenantContext::current()->fresh()));

        // Kresek sudah diatur: tidak ditawarkan lagi
        $page->call('openSamples')->assertDontSee('1 kantong kresek tiap pesanan bungkus');
    }

    public function test_bahan_umum_yang_ditawarkan_mengikuti_menu_warung(): void
    {
        $owner = $this->warung();
        $this->menu('Americano');
        $this->menu('Cappuccino');

        $common = Livewire::actingAs($owner)->test('fnb.ingredients')->call('openIngredient')->viewData('common');
        $this->assertSame('Biji kopi', $common[0]);
        $this->assertContains('Beras', $common);

        $this->es();
        $this->assertNotContains('Es batu', Livewire::test('fnb.ingredients')->call('openIngredient')->viewData('common'));
    }
}

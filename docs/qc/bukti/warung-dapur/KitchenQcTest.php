<?php

namespace Tests\Qc\WarungDapur;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientCountItem;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\IngredientPurchaseItem;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Services\IngredientPurchaseService;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\KitchenLibrary;
use App\Support\Storeroom;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC warung bagian dapur. Tiap test MENEGASKAN PERILAKU SEKARANG (yang salah):
 * test LULUS = bug masih ada. Komentar "SEHARUSNYA" menjelaskan hasil yang benar.
 */
class KitchenQcTest extends TestCase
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

    // ------------------------------------------------------------------
    // #1 Hapus bahan: HPP menu tidak dihitung ulang + riwayat ikut hilang
    // ------------------------------------------------------------------
    public function test_hapus_bahan_hpp_menu_tidak_dihitung_ulang_dan_riwayat_belanja_hilang(): void
    {
        [$owner] = $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 0]);
        $mie = Ingredient::create(['name' => 'Mie', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 0]);
        $menu = $this->menu('Mie Ayam', 15000);
        app(RecipeService::class)->saveRecipe($menu, [$ayam->id => 100, $mie->id => 100]);   // 4000 + 2000
        $this->assertSame(6000, (int) $menu->fresh()->purchase_price);

        // Riwayat: belanja Rp 80.000 (2 kg ayam) + hitung sisa
        $purchase = app(IngredientPurchaseService::class)->record(
            ['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 40000]]);
        app(StockControlService::class)->recordCount([$ayam->id => 1500]);   // susut 500 g = Rp 20.000
        $this->assertSame(1, IngredientPurchaseItem::count());
        $this->assertSame(1, IngredientCountItem::count());
        $this->assertGreaterThan(0, IngredientMovement::where('ingredient_id', $ayam->id)->count());

        Livewire::actingAs($owner)->test('fnb.ingredients')->call('deleteIngredient', $ayam->id);

        $this->assertNull(Ingredient::find($ayam->id));
        $this->assertSame(1, $menu->recipeItems()->count(), 'baris resep ayam ikut terhapus (sesuai teks konfirmasi)');

        // BUG: HPP menu masih 6.000 padahal resepnya tinggal mie (SEHARUSNYA 2.000)
        $this->assertSame(6000, (int) $menu->fresh()->purchase_price);

        // BUG: baris belanja, hitung sisa, dan riwayat stok bahan itu ikut terhapus tanpa disebut di konfirmasi;
        // nota belanja tetap Rp 80.000 tapi isinya 0 baris, susut Rp 20.000 tetap di kepala hitungan tapi barisnya hilang
        $this->assertSame(0, IngredientPurchaseItem::count());
        $this->assertSame(80000, $purchase->fresh()->total);
        $this->assertSame(0, IngredientCountItem::count());
        $this->assertSame(-20000, IngredientCount::sole()->loss_value);
        $this->assertSame(0, IngredientMovement::where('ingredient_id', $ayam->id)->count());
    }

    // ------------------------------------------------------------------
    // #2 Batal belanja pertama: harga TIDAK kembali, HPP tetap salah
    // ------------------------------------------------------------------
    public function test_batal_belanja_satu_satunya_harga_bahan_tidak_kembali(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => 0]);
        $menu = $this->menu('Nasi Goreng', 15000);
        app(RecipeService::class)->saveRecipe($menu, [$bawang->id => 20]);   // Rp 600
        $this->assertSame(600, (int) $menu->fresh()->purchase_price);

        // Salah ketik harga: Rp 300.000 (mestinya 30.000)
        $salah = app(IngredientPurchaseService::class)->record(
            ['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $bawang->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 300000]]);
        $this->assertSame(6000, (int) $menu->fresh()->purchase_price);

        Livewire::test('fnb.purchases')->set('voidId', $salah->id)
            ->assertSee('harga kembali ke belanja sebelumnya')   // janji di dialog
            ->call('void');

        $this->assertTrue($salah->fresh()->isVoid());
        $this->assertSame(0, $bawang->fresh()->stock);
        // BUG: harga tetap 300.000 dan HPP tetap 6.000 (SEHARUSNYA kembali 30.000 / 600)
        $this->assertSame(300000, $bawang->fresh()->pack_price);
        $this->assertSame(6000, (int) $menu->fresh()->purchase_price);
    }

    // ------------------------------------------------------------------
    // #3 Batal belanja setelah stok dipindah/gudang dimatikan: gudang jadi minus
    // ------------------------------------------------------------------
    public function test_batal_belanja_setelah_gudang_dimatikan_membuat_stok_gudang_minus_tersembunyi(): void
    {
        [$owner] = $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 300, 'min_stock' => 500]);
        $ctrl = app(StockControlService::class);
        $ctrl->setStoreroom(true);

        $p = app(IngredientPurchaseService::class)->record(
            ['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 3, 'pack_size' => 1000, 'pack_price' => 40000]]);
        $this->assertSame([300, 3000], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);

        $ctrl->setStoreroom(false);   // gudang digabung ke dapur
        $this->assertSame([3300, 0], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);

        app(IngredientPurchaseService::class)->void($p->fresh());

        // BUG: yang dikurangi stok gudang (jadi −3000), stok dapur yang tampil tetap 3300
        // (SEHARUSNYA stok yang tampil turun jadi 300 dan gudang tetap 0)
        $this->assertSame([3300, -3000], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
        $this->assertFalse(Storeroom::enabled(TenantContext::current()->fresh()));

        // Layar Bahan: angka besar 3.300 gram, tapi dicap "Hampir habis" karena total = 300
        Livewire::actingAs($owner)->test('fnb.ingredients')->assertSee('3.300')->assertSee('Hampir habis')->assertDontSee('gudang');
    }

    public function test_batal_belanja_setelah_dikeluarkan_ke_dapur_gudang_minus(): void
    {
        $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 0]);
        $ctrl = app(StockControlService::class);
        $ctrl->setStoreroom(true);
        $p = app(IngredientPurchaseService::class)->record(
            ['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 3, 'pack_size' => 1000, 'pack_price' => 40000]]);
        $ctrl->transfer($ayam->fresh(), 3000);
        app(IngredientPurchaseService::class)->void($p->fresh());

        $this->assertSame([3000, -3000], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
    }

    // ------------------------------------------------------------------
    // #4 Turun ke Paket Gratis dengan mode gudang menyala: "+ Stok" masuk gudang yang terkunci
    // ------------------------------------------------------------------
    public function test_paket_gratis_dengan_gudang_menyala_tambah_stok_masuk_gudang_yang_tidak_bisa_dibuka(): void
    {
        [$owner, $tenant] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 17000, 'stock' => 200]);
        $teh = $this->menu('Es Teh', 5000);
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => 30]);
        app(StockControlService::class)->setStoreroom(true);   // dicoba saat masa trial

        // Trial habis → turun ke Gratis (Tenant::lapse hanya mengganti paket)
        $tenant->forceFill(['trial_ends_at' => now()->subDay()])->save();
        $this->assertSame('free', $tenant->fresh()->lapse());
        $tenant = $tenant->fresh();
        TenantContext::set($tenant, 'owner');
        $this->assertTrue(Storeroom::enabled($tenant), 'mode gudang tetap menyala di Paket Gratis');

        // Halaman gudang terkunci
        $this->actingAs($owner)->get(route('fnb.storeroom'))->assertRedirect(route('more.plan', ['fitur' => 'ingredient_purchases']));

        // "+ Stok" di /bahan (gratis) → masuk gudang, bukan dapur
        Livewire::actingAs($owner)->test('fnb.ingredients')
            ->call('openStock', $gula->id, 'restock')->set('qty', '2')->call('saveStock')->assertHasNoErrors();
        $this->assertSame([200, 2000], [$gula->fresh()->stock, $gula->fresh()->storeroom_stock]);

        // Jualan tetap memotong stok dapur → minus, sementara 2 kg di gudang tidak bisa dikeluarkan
        app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 10]], 50000);
        $this->assertSame([-100, 2000], [$gula->fresh()->stock, $gula->fresh()->storeroom_stock]);
    }

    // ------------------------------------------------------------------
    // #5 Kemasan "Selalu" saja menimpa harga modal yang diisi sendiri
    // ------------------------------------------------------------------
    public function test_kemasan_selalu_saja_menimpa_modal_yang_diisi_sendiri(): void
    {
        [$owner] = $this->warung();
        $cup = Ingredient::create(['name' => 'Cup plastik', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 15000, 'stock' => 100]);
        $teh = $this->menu('Es Teh', 5000, ['purchase_price' => 2000]);   // modal diketik sendiri, belum ada resep

        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $teh->id)
            ->call('addPack')->set('packs.0.ingredient_id', $cup->id)->set('packs.0.takeaway', false)   // "Selalu"
            ->call('saveRecipe')->assertHasNoErrors();

        // BUG: modal Rp 2.000 hilang, diganti harga 1 cup (Rp 300) → untung terlihat 94%
        // (SEHARUSNYA modal yang diisi sendiri tidak diganti selama belum ada baris bahan)
        $this->assertSame(300, (int) $teh->fresh()->purchase_price);
    }

    // ------------------------------------------------------------------
    // #6 Bahan satuan pcs: pecahan dibulatkan ke 1 pcs (contoh resep Lemon Tea ikut kena)
    // ------------------------------------------------------------------
    public function test_bahan_pcs_dengan_takaran_pecahan_dibulatkan_jadi_satu_pcs(): void
    {
        [$owner] = $this->warung();
        $lemon = Ingredient::create(['name' => 'Lemon', 'unit' => 'pcs', 'pack_size' => 10, 'pack_price' => 25000, 'stock' => 10,
            'measures' => [['name' => 'buah', 'size' => 1], ['name' => 'iris', 'size' => 0.17]]]);
        $telur = Ingredient::create(['name' => 'Telur ayam', 'unit' => 'pcs', 'pack_size' => 30, 'pack_price' => 54000, 'stock' => 30]);
        $lt = $this->menu('Lemon Tea', 8000);
        $dadar = $this->menu('Nasi Telur', 8000);

        // 2 iris = 0,34 buah = Rp 850 → tersimpan 1 pcs = Rp 2.500
        $cost = app(RecipeService::class)->saveRecipe($lt, [$lemon->id => ['quantity' => 2, 'measure' => 'iris']]);
        $this->assertSame(1, $lt->recipeItems()->value('quantity'));
        $this->assertSame(2500, $cost);   // SEHARUSNYA ±850

        // "0,5" butir telur lewat layar → 1 pcs
        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $dadar->id)
            ->set('rows.0.ingredient_id', $telur->id)->set('rows.0.quantity', '0,5')
            ->call('saveRecipe')->assertHasNoErrors();
        $this->assertSame(1, $dadar->recipeItems()->value('quantity'));
        $this->assertSame(1800, (int) $dadar->fresh()->purchase_price);   // SEHARUSNYA 900

        // Contoh resep bawaan "Lemon Tea" memakai Lemon 2 iris → ikut jadi 1 buah per gelas
        $menu2 = $this->menu('Es Lemon Tea', 8000);
        Ingredient::query()->delete();
        KitchenLibrary::apply(Product::whereKey($menu2->id)->get());
        $row = $menu2->recipeItems()->with('ingredient')->get()->first(fn ($r) => $r->ingredient->name === 'Lemon');
        $this->assertSame(['iris', 2.0, 1], [$row->measure, $row->measure_qty, $row->quantity]);
    }

    // ------------------------------------------------------------------
    // #7 Hitung sisa: susut satu bahan tertutup kelebihan bahan lain
    // ------------------------------------------------------------------
    public function test_hitung_sisa_susut_tertutup_kelebihan_bahan_lain(): void
    {
        $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 800]);
        $beras = Ingredient::create(['name' => 'Beras', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 15000, 'stock' => 1000]);

        // Ayam hilang 100 g (Rp 4.000), beras lebih 400 g (Rp 6.000)
        Livewire::test('fnb.count-create')
            ->set("counted.{$ayam->id}", 700)->set("counted.{$beras->id}", 1400)
            ->call('save')->assertRedirect(route('fnb.counts'));

        $count = IngredientCount::sole();
        $this->assertSame(2000, $count->loss_value);   // +6.000 − 4.000
        // Kartu "Susut <bulan>" di /bahan/hitung-sisa hanya menjumlah hitungan yang totalnya minus → Rp 0
        // (SEHARUSNYA susut ayam Rp 4.000 tetap terlihat)
        $this->get(route('fnb.counts'))->assertOk()->assertSee('+Rp 2.000');
        $this->assertSame(0, (int) IngredientCount::where('loss_value', '<', 0)->sum('loss_value'));
    }

    // ------------------------------------------------------------------
    // #8 Terima barang dari tab lama setelah pindah usaha (multi outlet)
    // ------------------------------------------------------------------
    public function test_terima_barang_setelah_pindah_usaha_pesanan_ditandai_diterima_tanpa_stok(): void
    {
        [$owner, $a] = $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => 0]);
        $order = app(IngredientPurchaseService::class)->order(
            ['supplier_id' => Supplier::create(['name' => 'CV Sayur'])->id],
            [['ingredient_id' => $bawang->id, 'packs' => 5, 'pack_size' => 1000, 'pack_price' => 30000]], send: true);

        $page = Livewire::actingAs($owner)->test('fnb.purchase-receive', ['id' => $order->id]);

        // Di tab lain pemilik pindah ke usaha kedua (warung B). Request berikutnya dari tab lama
        // dijalankan middleware ResolveTenant dengan usaha B.
        $b = Tenant::create(['name' => 'Warung B', 'slug' => 'warung-b-qc', 'owner_user_id' => $owner->id, 'business_type' => 'fnb',
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);
        TenantUser::create(['tenant_id' => $b->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $b->id])->save();
        TenantContext::set($b, 'owner');

        $page->call('receive')->assertRedirect(route('fnb.purchases'));

        TenantContext::set($a, 'owner');
        // BUG: pesanan usaha A sudah "Diterima" Rp 150.000 tapi stoknya tidak bertambah dan tidak ada riwayat masuk
        $this->assertSame(['received', 150000], [$order->fresh()->status, $order->fresh()->total]);
        $this->assertSame(0, $bawang->fresh()->stock);
        $this->assertSame(0, IngredientMovement::where('ingredient_id', $bawang->id)->count());
    }

    // ------------------------------------------------------------------
    // Sisi kecil
    // ------------------------------------------------------------------
    public function test_tab_tidak_dikenal_di_url_membuat_halaman_bahan_error(): void
    {
        [$owner] = $this->warung();
        $this->actingAs($owner)->get('/bahan?tab=stok')->assertStatus(500);
    }

    public function test_angka_pecahan_tertentu_salah_dibaca(): void
    {
        [$owner] = $this->warung();
        $es = Ingredient::create(['name' => 'Es batu', 'unit' => 'gram', 'pack_size' => 10000, 'pack_price' => 15000, 'stock' => 10000, 'measures' => [['name' => 'gelas', 'size' => 200]]]);
        $teh = $this->menu('Es Teh');

        // "0.125" gelas (seperdelapan) dibaca 125 gelas; "11/2" dibaca 1 1/2
        foreach (['0.125' => 25000, '11/2' => 300] as $typed => $grams) {
            Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $teh->id)
                ->set('rows.0.ingredient_id', $es->id)->set('rows.0.measure', 'gelas')->set('rows.0.quantity', (string) $typed)
                ->call('saveRecipe')->assertHasNoErrors();
            $this->assertSame($grams, $teh->recipeItems()->value('quantity'), (string) $typed);
        }
    }

    public function test_baris_resep_tanpa_jumlah_dibuang_diam_diam_dan_ganti_bahan_mengubah_takaran_jadi_satuan(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'measures' => [['name' => 'sdm', 'size' => 13]]]);
        $aren = Ingredient::create(['name' => 'Gula aren cair', 'unit' => 'ml', 'pack_size' => 1000, 'pack_price' => 35000, 'measures' => [['name' => 'sdm', 'size' => 15]]]);
        $garam = Ingredient::create(['name' => 'Garam', 'unit' => 'gram', 'pack_size' => 250, 'pack_price' => 4000]);
        $teh = $this->menu('Es Teh');

        $page = Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $teh->id)
            ->set('rows.0.ingredient_id', $gula->id)->assertSet('rows.0.measure', 'sdm')->set('rows.0.quantity', '2')
            // ganti bahan: jumlah "2" tetap, takaran diam-diam jadi satuan (ml), padahal gula aren juga punya "sdm"
            ->set('rows.0.ingredient_id', $aren->id)->assertSet('rows.0.measure', '')
            ->call('addRow')->set('rows.1.ingredient_id', $garam->id)->set('rows.1.quantity', 'secukupnya')
            ->call('saveRecipe')->assertHasNoErrors();

        // Garam hilang tanpa pesan; gula aren tersimpan 2 ml (bukan 2 sdm = 30 ml)
        $this->assertSame([$aren->id => 2], $teh->recipeItems()->pluck('quantity', 'ingredient_id')->all());
    }

    public function test_kemasan_per_pesanan_jumlah_nol_tetap_tampil_tapi_tidak_tersimpan(): void
    {
        [$owner] = $this->warung();
        $kresek = Ingredient::create(['name' => 'Kantong kresek', 'kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 8000]);

        Livewire::actingAs($owner)->test('fnb.ingredients')->set('tab', 'kemasan')
            ->call('addOrderPack')->set('orderPacks.0.ingredient_id', $kresek->id)->set('orderPacks.0.quantity', '0')
            ->call('saveOrderPacks')
            ->assertDispatched('toast', message: 'Kemasan per pesanan disimpan')
            ->assertCount('orderPacks', 1);
        $this->assertSame([], RecipeService::orderPackaging(TenantContext::current()->fresh()));
    }

    public function test_belanja_bertanggal_mundur_menimpa_harga_terbaru(): void
    {
        $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 0, 'stock' => 0]);
        $svc = app(IngredientPurchaseService::class);
        $svc->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 42000]]);
        // Nota minggu lalu baru dicatat sekarang
        $svc->record(['purchased_on' => today()->subDays(7)->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 38000]]);

        $this->assertSame(38000, $ayam->fresh()->pack_price);   // harga minggu lalu jadi dasar HPP
    }

    public function test_pesanan_diterima_tetap_dihitung_di_bulan_tanggal_pesan(): void
    {
        $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 0]);
        $svc = app(IngredientPurchaseService::class);
        $order = $svc->order(['supplier_id' => Supplier::create(['name' => 'CV A'])->id, 'purchased_on' => now()->subMonth()->toDateString()],
            [['ingredient_id' => $ayam->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 40000]], send: true);
        $svc->receive($order, [$order->items()->first()->id => ['packs' => 2, 'pack_size' => 1000, 'pack_price' => 40000]]);

        $order->refresh();
        $this->assertSame('received', $order->status);
        $this->assertTrue($order->received_at->isToday());
        $this->assertSame(now()->subMonth()->toDateString(), $order->purchased_on->toDateString());   // tanggal belanja = tanggal pesan
        // Ringkasan "Belanja <bulan ini>" di /bahan/belanja → Rp 0 walau barang (dan uangnya) baru keluar hari ini
        $this->assertSame(0, (int) IngredientPurchase::active()->where('status', 'received')
            ->whereBetween('purchased_on', [now()->startOfMonth()->toDateString(), now()->toDateString()])->sum('total'));
    }

    public function test_resep_dikosongkan_hpp_lama_tetap_dipakai(): void
    {
        [$owner] = $this->warung();
        $gula = Ingredient::create(['name' => 'Gula pasir', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000]);
        $teh = $this->menu('Es Teh');
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => 30]);
        $this->assertSame(600, (int) $teh->fresh()->purchase_price);

        Livewire::actingAs($owner)->test('fnb.ingredients')->call('openRecipe', $teh->id)->call('removeRow', 0)
            ->call('saveRecipe')->assertDispatched('toast', message: 'Resep dikosongkan');
        $this->assertSame(0, $teh->recipeItems()->count());
        $this->assertSame(600, (int) $teh->fresh()->purchase_price);   // HPP lama tetap, tidak lagi ikut harga bahan
    }
}

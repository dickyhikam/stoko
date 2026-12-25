<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\StockControlService;
use App\Support\BusinessAnalysis;
use App\Support\KitchenLibrary;
use App\Support\Site;
use App\Support\Storeroom;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Dapur & bahan: takaran pecahan, modal menu, gudang yang ikut paket, susut, dan hitung ulang gudang. */
class DapurBahanTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User, 1:Tenant} */
    private function warung(string $plan = 'lengkap'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Dapur');
        $tenant->update(['business_type' => 'fnb', 'subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => $plan === 'gratis' ? null : now()->addMonth()]);
        TenantContext::set($tenant->fresh(), 'owner');
        $this->actingAs($user);

        return [$user, $tenant->fresh()];
    }

    private function menu(string $name, int $price = 10000, int $cost = 0): Product
    {
        return Product::create(['name' => $name, 'unit' => 'porsi', 'purchase_price' => $cost, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    private function bahan(string $name, array $attr = []): Ingredient
    {
        $i = Ingredient::create(array_diff_key($attr, ['storeroom_stock' => 1]) + ['name' => $name, 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 0]);
        $i->forceFill(['storeroom_stock' => $attr['storeroom_stock'] ?? 0])->save();

        return $i;
    }

    private function lemon(int $stock = 10): Ingredient
    {
        return $this->bahan('Lemon', ['unit' => 'pcs', 'pack_size' => 10, 'pack_price' => 25000, 'stock' => $stock, 'measures' => [['name' => 'iris', 'size' => 0.17]]]);
    }

    // ---------- DP-6: takaran pecahan ----------

    public function test_dua_iris_lemon_bukan_satu_buah_dan_stok_terpotong_saat_genap(): void
    {
        [$user] = $this->warung();
        [$lemon, $teh] = [$this->lemon(), $this->menu('Es Lemon Tea')];

        $this->assertSame(850, app(RecipeService::class)->saveRecipe($teh, [$lemon->id => ['quantity' => 2, 'measure' => 'iris']]));   // 0,34 × Rp 2.500
        $this->assertSame(0.34, $teh->recipeItems()->value('quantity'));

        $sell = fn (int $qty = 1) => app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => $qty]], 100000);
        $state = fn () => [$lemon->fresh()->stock, $lemon->fresh()->used_fraction];
        $first = $sell();
        $this->assertSame([10, 0.34], $state());
        $second = $sell();
        $this->assertSame([10, 0.68], $state());
        $third = $sell();
        $this->assertSame([9, 0.02], $state());                       // gelas ketiga menghabiskan lemon pertama
        $many = $sell(10);
        $this->assertSame([6, 0.42], $state());

        $this->assertSame([1.02 + 3.4], [app(StockControlService::class)->usedToday()[$lemon->id]]);
        Livewire::test('fnb.ingredients')->set('tab', 'riwayat')->assertSee('-0,34 pcs')->assertSee('-3,4 pcs');

        // Batal dalam urutan apa pun: yang kembali persis yang dulu terpakai
        app(SaleService::class)->void($many, 'Salah', $user);
        $this->assertSame([9, 0.02], $state());
        app(SaleService::class)->void($first, 'Salah', $user);
        $this->assertSame([10, 0.68], $state());
        app(SaleService::class)->void($third, 'Salah', $user);
        app(SaleService::class)->void($second, 'Salah', $user);
        $this->assertSame([10, 0.0], $state());
        $this->assertSame(0, (int) IngredientMovement::sum('quantity'));
    }

    public function test_setengah_telur_bisa_ditulis_langsung_di_resep(): void
    {
        $this->warung();
        $telur = $this->bahan('Telur', ['unit' => 'pcs', 'pack_size' => 10, 'pack_price' => 18000, 'stock' => 20]);
        $roti = $this->menu('Roti Bakar');

        Livewire::test('fnb.ingredients')->call('openRecipe', $roti->id)
            ->set('rows.0.ingredient_id', $telur->id)->set('rows.0.quantity', '0,5')->assertSee('Rp 900')
            ->call('saveRecipe')->assertHasNoErrors()
            ->assertSee('Telur 0,5 pcs')
            ->call('openRecipe', $roti->id)->assertSet('rows.0.quantity', '0,5');
        $this->assertSame(900, (int) $roti->fresh()->purchase_price);
    }

    public function test_contoh_resep_es_lemon_tea_memakai_irisan(): void
    {
        $this->warung();
        $teh = $this->menu('Es Lemon Tea');

        $this->assertSame(1, KitchenLibrary::apply(Product::all()));
        $row = $teh->recipeItems()->whereHas('ingredient', fn ($q) => $q->where('name', 'Lemon'))->sole();
        $this->assertSame(['iris', 0.34], [$row->measure, $row->quantity]);
    }

    public function test_hitungan_fisik_memulai_lagi_dari_bahan_utuh(): void
    {
        $this->warung();
        [$a, $b] = [$this->lemon(), $this->bahan('Telur', ['unit' => 'pcs', 'pack_size' => 10, 'pack_price' => 18000, 'stock' => 5])];
        Ingredient::query()->update(['used_fraction' => 0.5]);

        app(RecipeService::class)->adjust($a, 8);
        app(StockControlService::class)->recordCount([$b->id => 4]);

        $this->assertSame([[8, 0.0], [4, 0.0]], [[$a->fresh()->stock, $a->fresh()->used_fraction], [$b->fresh()->stock, $b->fresh()->used_fraction]]);
    }

    // ---------- DP-5: modal yang diisi sendiri ----------

    public function test_resep_berisi_kemasan_saja_tidak_menimpa_modal_yang_diisi_sendiri(): void
    {
        $this->warung();
        $kerupuk = $this->menu('Kerupuk', 3000, 2000);
        $plastik = $this->bahan('Plastik', ['kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 100, 'pack_price' => 30000]);

        Livewire::test('fnb.ingredients')->call('openRecipe', $kerupuk->id)
            ->call('addPack')->set('packs.0.ingredient_id', $plastik->id)->set('packs.0.takeaway', false)
            ->assertSee('belum berisi bahan')->assertSee('Kemasan yang selalu dipakai (Rp 300) belum termasuk')
            ->call('saveRecipe')->assertHasNoErrors();
        $this->assertSame(2000, (int) $kerupuk->fresh()->purchase_price);

        // Harga plastik berubah: modalnya tetap
        app(RecipeService::class)->restock($plastik, 100, 50000);
        $this->assertSame(2000, (int) $kerupuk->fresh()->purchase_price);

        // Ada bahannya: HPP dari resep, termasuk kemasan yang selalu dipakai
        $mentah = $this->bahan('Kerupuk mentah', ['pack_price' => 50000]);
        $svc = app(RecipeService::class);
        $svc->saveRecipe($kerupuk, [$mentah->id => ['quantity' => 20], $plastik->id => ['quantity' => 1]]);
        $this->assertSame(1500, (int) $kerupuk->fresh()->purchase_price);
        $this->assertTrue($kerupuk->fresh()->costFromRecipe());
    }

    // ---------- DP-4: gudang ikut paket ----------

    public function test_masa_coba_habis_isi_gudang_pindah_ke_dapur_dan_belanja_masuk_dapur(): void
    {
        [$user, $tenant] = $this->warung('trial');
        $tenant->forceFill(['subscription_status' => 'trial', 'trial_ends_at' => now()->addDay(), 'subscription_ends_at' => null])->save();
        TenantContext::set($tenant, 'owner');
        app(StockControlService::class)->setStoreroom(true);
        $ayam = $this->bahan('Ayam', ['stock' => 100, 'storeroom_stock' => 3000]);
        [, $other] = $this->makeUserWithTenant('owner', 'Warung Lain');
        $lain = $this->bahan('Ayam', ['stock' => 5, 'storeroom_stock' => 7]);
        TenantContext::set($tenant, 'owner');

        $this->get(route('fnb.ingredients'))->assertOk()->assertDontSee('digabung');
        $this->assertSame(3000, $ayam->fresh()->storeroom_stock);          // masih masa coba: tidak disentuh

        $this->travel(2)->days();
        $this->get(route('fnb.ingredients'))->assertOk()->assertSee('Isi gudang sudah digabung ke stok dapur');
        $this->assertSame([3100, 0], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
        $this->assertSame([5, 7], array_values(Ingredient::withoutGlobalScopes()->find($lain->id)->only('stock', 'storeroom_stock')));
        $this->assertFalse($tenant->fresh()->fnb_settings['storeroom']);
        $this->assertSame(2, IngredientMovement::where('type', 'transfer')->where('note', 'like', 'Gudang digabung ke dapur%')->count());

        $this->get(route('fnb.ingredients'))->assertOk()->assertDontSee('digabung ke stok dapur');   // cukup sekali
        Livewire::test('fnb.ingredients')->call('openStock', $ayam->id, 'restock')->set('qty', '2')->call('saveStock')->assertHasNoErrors();
        $this->assertSame([5100, 0], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
    }

    public function test_layar_yang_terbuka_saat_paket_habis_tidak_menambah_stok_ke_gudang(): void
    {
        [, $tenant] = $this->warung('gratis');
        $tenant->forceFill(['fnb_settings' => ['storeroom' => true]])->save();
        TenantContext::set($tenant, 'owner');
        $ayam = $this->bahan('Ayam');

        $this->assertFalse(Storeroom::enabled());
        app(RecipeService::class)->restock($ayam, 2000, 0);
        $this->assertSame([2000, 0], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
    }

    public function test_fitur_dimatikan_admin_gudang_ikut_ditutup_walau_yang_membuka_kasir(): void
    {
        [, $tenant] = $this->warung();
        app(StockControlService::class)->setStoreroom(true);
        $ayam = $this->bahan('Ayam', ['storeroom_stock' => 500]);
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-dapur@example.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $kasir->forceFill(['current_tenant_id' => $tenant->id])->save();

        Site::put('plans', ['plans' => ['lengkap' => ['features' => ['ingredient_purchases' => false]]]]);
        $this->actingAs($kasir)->get('/kasir')->assertOk()->assertDontSee('Paket ini tidak memuat gudang');
        $this->assertSame([500, 0], [$ayam->fresh()->stock, $ayam->fresh()->storeroom_stock]);
    }

    // ---------- DP-10: susut ----------

    public function test_kelebihan_beras_tidak_menutupi_ayam_yang_hilang(): void
    {
        [, $tenant] = $this->warung();
        $ayam = $this->bahan('Ayam', ['stock' => 500]);                                    // Rp 40/gram
        $beras = $this->bahan('Beras', ['pack_price' => 15000, 'stock' => 1000]);          // Rp 15/gram

        Livewire::test('fnb.count-create')
            ->set("counted.{$ayam->id}", 400)->set("counted.{$beras->id}", 1400)
            ->assertSeeInOrder(['terbuang', '4.000', 'Lebih dari catatan Rp 6.000'])
            ->call('save')->assertRedirect(route('fnb.counts'));
        $this->assertSame('Sisa tercatat · susut Rp 4.000', session('toast')['message']);

        $count = IngredientCount::sole();
        $this->assertSame([-4000, 6000], [$count->loss_value, $count->surplus()]);
        Livewire::test('fnb.counts')->assertViewHas('monthLoss', 4000)->assertSee('−Rp 4.000')->assertSee('lebih Rp 6.000');

        // Besoknya ayamnya ketemu: bukan hilang. Kartu ini dan Analisa usaha memakai hitungan yang sama
        app(StockControlService::class)->recordCount([$ayam->id => 500]);
        Livewire::test('fnb.counts')->assertViewHas('monthLoss', 0)->assertViewHas('monthOffset', 4000)->assertSee('Rp 4.000 tidak ikut, karena bahannya lebih di hitungan lain');
    }

    // ---------- DP-11: hitung ulang gudang ----------

    public function test_isi_gudang_bisa_dihitung_ulang_dan_tercatat_sebagai_susut(): void
    {
        [, $tenant] = $this->warung();
        app(StockControlService::class)->setStoreroom(true);
        $beras = $this->bahan('Beras', ['pack_size' => 25000, 'pack_price' => 375000, 'stock' => 800, 'storeroom_stock' => 80000]);

        $page = Livewire::test('fnb.storeroom')->call('openCount', $beras->id)
            ->assertSet('countPacks', 3)->assertSet('countLoose', 5000)
            ->set('countPacks', 2)->assertSee('Jadi 55.000 gram')->assertSee('Kurang 25.000 gram (Rp 375.000)')
            ->call('saveCount')->assertHasNoErrors()->assertSet('countId', null);
        $this->assertSame([800, 55000], [$beras->fresh()->stock, $beras->fresh()->storeroom_stock]);   // dapur tidak ikut berubah

        $m = IngredientMovement::where('type', 'adjust')->sole();
        $this->assertSame(['storeroom', -25000, RecipeService::RECOUNT], [$m->location, $m->quantity, $m->note]);
        Livewire::test('fnb.ingredients')->set('tab', 'riwayat')->assertSee('Hitung ulang stok (gudang)');

        // Disimpan tanpa perubahan: tidak ada catatan baru
        $page->call('openCount', $beras->id)->call('saveCount')->assertHasNoErrors();
        $this->assertSame(1, IngredientMovement::where('type', 'adjust')->count());

        $page->call('openCount', $beras->id)->set('countLoose', -5)->call('saveCount')->assertHasErrors('countLoose');
    }

    public function test_susut_gudang_ikut_di_analisa_usaha(): void
    {
        [, $tenant] = $this->warung();
        $tenant->forceFill(['created_at' => '2026-05-01'])->save();
        $this->travelTo('2026-06-16 12:00');
        app(StockControlService::class)->setStoreroom(true);
        $ayam = $this->bahan('Ayam', ['stock' => 100_000, 'storeroom_stock' => 3000]);
        $menu = $this->menu('Ayam Goreng', 20000);
        app(RecipeService::class)->saveRecipe($menu, [$ayam->id => ['quantity' => 200]]);
        foreach (range(1, 15) as $day) {
            $this->travelTo("2026-06-$day 12:00");
            app(SaleService::class)->checkout([['product_id' => $menu->id, 'qty' => 2]], 40000);
        }
        app(StockControlService::class)->recountStoreroom($ayam, 2500);   // 500 gram × Rp 40

        $this->travelTo('2026-06-16 12:00');
        $this->assertSame(20_000, BusinessAnalysis::month()['shrink']);
    }

    public function test_hitung_ulang_gudang_ditolak_kalau_mode_gudang_mati(): void
    {
        $this->warung();
        $this->expectExceptionMessage('belum dinyalakan');
        app(StockControlService::class)->recountStoreroom($this->bahan('Beras'), 10);
    }
}

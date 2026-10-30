<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Services\IngredientPurchaseService;
use App\Services\RecipeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Belanja bahan warung: stok bertambah, harga terbaru jadi dasar HPP menu, bisa dibatalkan. */
class IngredientPurchaseTest extends TestCase
{
    use RefreshDatabase;

    private function warung(string $role = 'owner', string $plan = 'trial'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung Belanja');
        $tenant->update(['business_type' => 'fnb'] + ($plan === 'gratis'
            ? ['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null] : []));
        $this->actingAs($user);

        return [$user, $tenant];
    }

    private function menuWith(Ingredient $ing, int $qtyPerPortion): Product
    {
        $p = Product::create(['name' => 'Nasi Goreng', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 15000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        app(RecipeService::class)->saveRecipe($p, [$ing->id => $qtyPerPortion]);

        return $p;
    }

    public function test_belanja_menambah_stok_dan_hpp_ikut_harga_terbaru(): void
    {
        $this->warung();
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => 200]);
        $menu = $this->menuWith($bawang, 20);   // 20 g × Rp 30/g = Rp 600
        $this->assertSame(600, (int) $menu->fresh()->purchase_price);

        Livewire::test('fnb.purchase-create')
            ->set('source', 'pasar')
            ->set('place', 'Pasar Wonokromo')
            ->set('rows.0.ingredient_id', $bawang->id)
            ->assertSet('rows.0.pack_size', 1000)            // terisi dari harga terakhir
            ->assertSet('rows.0.pack_price', 30000)
            ->set('rows.0.packs', 2)
            ->set('rows.0.pack_price', 35000)
            ->assertSee('naik 17%')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('fnb.purchases'));

        $purchase = IngredientPurchase::sole();
        $this->assertSame(70000, $purchase->total);
        $this->assertSame('Pasar Wonokromo', $purchase->place);
        $this->assertSame(2200, $bawang->fresh()->stock);
        $this->assertSame(700, (int) $menu->fresh()->purchase_price);   // 20 g × Rp 35/g
    }

    public function test_batal_belanja_mengembalikan_stok_dan_harga_sebelumnya(): void
    {
        $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 0]);
        $menu = $this->menuWith($ayam, 100);
        $svc = app(IngredientPurchaseService::class);

        $svc->record(['purchased_on' => today()->toDateString(), 'source' => 'supplier', 'place' => 'CV Unggas'],
            [['ingredient_id' => $ayam->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 42000]]);
        $salah = $svc->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar Keputran'],
            [['ingredient_id' => $ayam->id, 'packs' => 3, 'pack_size' => 1000, 'pack_price' => 60000]]);
        $this->assertSame(4000, $ayam->fresh()->stock);
        $this->assertSame(6000, (int) $menu->fresh()->purchase_price);

        Livewire::test('fnb.purchases')->set('voidId', $salah->id)->assertSee('Batalkan belanja ini?')->call('void');

        $this->assertTrue($salah->fresh()->isVoid());
        $this->assertSame(1000, $ayam->fresh()->stock);
        $this->assertSame(42000, $ayam->fresh()->pack_price);           // kembali ke belanja aktif terakhir
        $this->assertSame(4200, (int) $menu->fresh()->purchase_price);
    }

    public function test_validasi_form_belanja(): void
    {
        $this->warung();
        $a = Ingredient::create(['name' => 'Cabai', 'unit' => 'gram']);

        Livewire::test('fnb.purchase-create')
            ->set('place', '')
            ->set('purchasedOn', now()->addDay()->toDateString())
            ->set('rows', [
                ['ingredient_id' => $a->id, 'packs' => 1, 'pack_size' => 500, 'pack_price' => 20000],
                ['ingredient_id' => $a->id, 'packs' => 0, 'pack_size' => 500, 'pack_price' => 20000],
            ])
            ->call('save')
            ->assertHasErrors(['place', 'purchasedOn', 'rows.1.ingredient_id', 'rows.1.packs']);

        $this->assertSame(0, IngredientPurchase::count());
    }

    public function test_bahan_toko_lain_ditolak(): void
    {
        [, $other] = $this->makeUserWithTenant('owner');            // TenantContext = toko lain
        $milikLain = Ingredient::create(['name' => 'Gula', 'unit' => 'gram']);
        [, $mine] = $this->warung();                                 // kembali ke toko sendiri
        $this->assertNotSame($other->id, $mine->id);

        $this->expectExceptionObject(new \RuntimeException('Bahan tidak ditemukan'));
        app(IngredientPurchaseService::class)->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $milikLain->id, 'packs' => 1, 'pack_size' => 1000, 'pack_price' => 15000]]);
    }

    public function test_fitur_berbayar_dan_hanya_owner_admin(): void
    {
        [$owner] = $this->warung('owner', 'gratis');
        $this->get(route('fnb.purchases'))->assertRedirect(route('more.plan', ['fitur' => 'ingredient_purchases']));

        [$kasir] = $this->warung('kasir');
        $this->actingAs($kasir)->get(route('fnb.purchases'))->assertForbidden();

        [$admin] = $this->warung('admin');
        $this->actingAs($admin)->get(route('fnb.purchases'))->assertOk()->assertSee('Belanja Bahan');
        $this->actingAs($admin)->get(route('fnb.purchases.create'))->assertOk()->assertSee('Catat Belanja Bahan');
    }
}

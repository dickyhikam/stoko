<?php

namespace Tests\Feature;

use App\Models\Ingredient;
use App\Models\IngredientCount;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Supplier;
use App\Services\IngredientPurchaseService;
use App\Services\StockControlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Kontrol bahan warung: pesanan supplier, gudang & dapur, hitung sisa. */
class StockControlTest extends TestCase
{
    use RefreshDatabase;

    private function warung(): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Kontrol');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        return [$user, $tenant];
    }

    private function ingredient(array $attr = []): Ingredient
    {
        return Ingredient::create($attr + ['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => 0]);
    }

    // ---------- pesanan supplier ----------

    public function test_permintaan_dipesan_lalu_diterima_sesuai_yang_datang(): void
    {
        $this->warung();
        $bawang = $this->ingredient();
        $supplier = Supplier::create(['name' => 'CV Sayur Segar', 'phone' => '0812-3456']);
        $svc = app(IngredientPurchaseService::class);

        $order = $svc->order(['supplier_id' => $supplier->id, 'note' => 'Antar pagi'],
            [['ingredient_id' => $bawang->id, 'packs' => 5, 'pack_size' => 1000, 'pack_price' => 30000]], send: false);
        $this->assertSame('requested', $order->status);
        $this->assertSame('CV Sayur Segar', $order->place);
        $this->assertSame(0, $bawang->fresh()->stock);                    // stok belum berubah

        $svc->markOrdered($order);
        $this->assertSame('ordered', $order->fresh()->status);
        $this->assertStringContainsString('wa.me/6281234', $svc->whatsappUrl($order->fresh(), 'Warung Kontrol'));

        $item = $order->items()->first();
        Livewire::test('fnb.purchase-receive', ['id' => $order->id])
            ->assertSet("received.{$item->id}.packs", 5)
            ->set("received.{$item->id}.packs", 4)
            ->set("received.{$item->id}.pack_price", 32000)
            ->set("received.{$item->id}.note", '1 kg busuk, dikembalikan')
            ->assertSee('Kurang 1')
            ->call('receive')
            ->assertRedirect(route('fnb.purchases'));

        $order->refresh();
        $this->assertSame('received', $order->status);
        $this->assertSame(128000, $order->total);
        $this->assertSame(4000, $bawang->fresh()->stock);
        $this->assertSame(32000, $bawang->fresh()->pack_price);
        $this->assertSame('1 kg busuk, dikembalikan', $order->items()->first()->received_note);
    }

    public function test_form_pesan_supplier_dengan_supplier_baru_jadi_permintaan(): void
    {
        $this->warung();
        $cabai = $this->ingredient(['name' => 'Cabai rawit', 'min_stock' => 500, 'stock' => 100]);

        Livewire::test('fnb.purchase-create')
            ->set('source', 'supplier')
            ->set('arrived', false)
            ->call('fillLowStock')                                         // cabai menipis → masuk daftar
            ->assertSet('rows.0.ingredient_id', $cabai->id)
            ->set('showNewSupplier', true)
            ->set('newSupplierName', 'Pak Darto')
            ->set('newSupplierPhone', '0813')
            ->call('createSupplier')
            ->assertSet('supplierId', Supplier::sole()->id)
            ->call('save', 'request')
            ->assertRedirect(route('fnb.purchases'));

        $p = IngredientPurchase::sole();
        $this->assertSame('requested', $p->status);
        $this->assertSame(100, $cabai->fresh()->stock);
    }

    public function test_tekan_enter_di_mode_pesan_tidak_tercatat_sebagai_diterima(): void
    {
        $this->warung();
        $bawang = $this->ingredient();
        $supplier = Supplier::create(['name' => 'CV A']);

        Livewire::test('fnb.purchase-create')
            ->set('source', 'supplier')->set('arrived', false)->set('supplierId', $supplier->id)
            ->set('rows.0.ingredient_id', $bawang->id)
            ->call('save');                                                // tanpa aksi = submit form

        $this->assertSame('ordered', IngredientPurchase::sole()->status);
        $this->assertSame(0, $bawang->fresh()->stock);
    }

    public function test_batal_pesanan_yang_belum_datang_tidak_menyentuh_stok(): void
    {
        $this->warung();
        $bawang = $this->ingredient(['stock' => 700]);
        $svc = app(IngredientPurchaseService::class);
        $order = $svc->order(['supplier_id' => Supplier::create(['name' => 'CV B'])->id],
            [['ingredient_id' => $bawang->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 30000]], send: true);

        $svc->void($order);
        $this->assertTrue($order->fresh()->isVoid());
        $this->assertSame(700, $bawang->fresh()->stock);
    }

    // ---------- gudang & dapur ----------

    public function test_belanja_masuk_gudang_lalu_dikeluarkan_ke_dapur(): void
    {
        $this->warung();
        $ayam = $this->ingredient(['name' => 'Ayam', 'stock' => 300]);
        $ctrl = app(StockControlService::class);
        $ctrl->setStoreroom(true);

        app(IngredientPurchaseService::class)->record(['purchased_on' => today()->toDateString(), 'source' => 'pasar', 'place' => 'Pasar'],
            [['ingredient_id' => $ayam->id, 'packs' => 3, 'pack_size' => 1000, 'pack_price' => 40000]]);
        $this->assertSame(3000, $ayam->fresh()->storeroom_stock);
        $this->assertSame(300, $ayam->fresh()->stock);                     // dapur tidak berubah

        Livewire::test('fnb.storeroom')
            ->call('openMove', $ayam->id)
            ->assertSet('moveQty', 1000)                                    // 1 kemasan
            ->call('move')
            ->assertHasNoErrors();
        $this->assertSame(2000, $ayam->fresh()->storeroom_stock);
        $this->assertSame(1300, $ayam->fresh()->stock);

        Livewire::test('fnb.storeroom')->call('openMove', $ayam->id)->set('moveQty', 5000)->call('move')->assertHasErrors('moveQty');

        // Dimatikan: gudang digabung ke dapur
        $ctrl->setStoreroom(false);
        $this->assertSame(3300, $ayam->fresh()->stock);
        $this->assertSame(0, $ayam->fresh()->storeroom_stock);
    }

    // ---------- hitung sisa ----------

    public function test_hitung_sisa_mencatat_susut_dan_menyamakan_stok(): void
    {
        $this->warung();
        $ayam = $this->ingredient(['name' => 'Ayam', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 800]);   // Rp 40/gram
        $mie = $this->ingredient(['name' => 'Mie', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 500]);
        // Terpakai 200 g ayam lewat penjualan hari ini
        $sale = \App\Models\Sale::create(['invoice_number' => 'INV-T-1', 'user_id' => auth()->id(), 'total_amount' => 15000,
            'paid_amount' => 15000, 'change_amount' => 0, 'payment_method' => 'tunai']);
        IngredientMovement::create(['ingredient_id' => $ayam->id, 'type' => 'out', 'quantity' => -200, 'note' => 'Terjual', 'sale_id' => $sale->id]);

        Livewire::test('fnb.count-create')
            ->assertSee('Ayam')
            ->set("counted.{$ayam->id}", 750)                              // 50 g hilang
            ->call('sameAsSystem', $mie->id)
            ->assertSee('Cocok')
            ->call('save')
            ->assertRedirect(route('fnb.counts'));

        $count = IngredientCount::with('items')->sole();
        $this->assertSame(-2000, $count->loss_value);                     // −50 g × Rp 40
        $this->assertSame(750, $ayam->fresh()->stock);
        $this->assertSame(500, $mie->fresh()->stock);
        $this->assertSame(200, $count->items->firstWhere('ingredient_id', $ayam->id)->used_today);

        $this->get(route('fnb.counts'))->assertOk()->assertSee('Sudah dihitung hari ini');
    }

    public function test_halaman_kontrol_bahan_terbuka_untuk_owner_warung(): void
    {
        $this->warung();
        foreach (['fnb.storeroom', 'fnb.counts', 'fnb.counts.create', 'fnb.purchases'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }
}

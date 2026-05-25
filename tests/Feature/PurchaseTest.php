<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_dapat_buat_pembelian_draft(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $supplier = Supplier::create(['name' => 'PT Sumber']);
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 5, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('purchases.create')
            ->set('supplierId', $supplier->id)
            ->call('addProduct', $p->id)
            ->call('updateItem', 0, 'qty', 10)
            ->call('updateItem', 0, 'price', 2400)
            ->call('save', 'draft')
            ->assertRedirect();

        $purchase = Purchase::first();
        $this->assertNotNull($purchase);
        $this->assertSame('draft', $purchase->status);
        $this->assertSame(24000, $purchase->total_amount);

        // Stok TIDAK berubah saat draft
        $this->assertSame(5, $p->fresh()->stock);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_posting_pembelian_menambah_stok_dan_update_harga_beli(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 5, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('purchases.create')
            ->call('addProduct', $p->id)
            ->call('updateItem', 0, 'qty', 10)
            ->call('updateItem', 0, 'price', 2700)
            ->call('save', 'post');

        $p->refresh();
        $this->assertSame(15, $p->stock);          // 5 + 10
        $this->assertSame(2700, $p->purchase_price); // harga beli ter-update

        $this->assertSame(1, StockMovement::where('type', 'in')->count());
        $this->assertSame('posted', Purchase::first()->status);
    }

    public function test_posting_dari_halaman_show_juga_jalan(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 0, 'min_stock' => 0]);

        // Buat draft
        Livewire::actingAs($user)->test('purchases.create')
            ->call('addProduct', $p->id)
            ->call('updateItem', 0, 'qty', 20)
            ->call('save', 'draft');

        $purchase = Purchase::first();
        $this->assertSame('draft', $purchase->status);
        $this->assertSame(0, $p->fresh()->stock);

        // Posting via show
        Livewire::actingAs($user)
            ->test('purchases.show', ['id' => $purchase->id])
            ->call('post');

        $this->assertSame('posted', $purchase->fresh()->status);
        $this->assertSame(20, $p->fresh()->stock);
        $this->assertSame(1, StockMovement::where('type', 'in')->count());
    }

    public function test_reference_number_otomatis_dan_unik(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);

        for ($i = 0; $i < 3; $i++) {
            Livewire::actingAs($user)->test('purchases.create')
                ->call('addProduct', $p->id)
                ->call('save', 'draft');
        }

        $refs = Purchase::pluck('reference_number')->all();
        $this->assertSame(3, count($refs));
        $this->assertSame(3, count(array_unique($refs)));
        foreach ($refs as $r) {
            $this->assertStringStartsWith('PO-', $r);
        }
    }

    public function test_supplier_terikat_tenant_scope(): void
    {
        [$ownerA] = $this->makeUserWithTenant('owner', 'A');
        Supplier::create(['name' => 'PT Sumber']);

        [$ownerB] = $this->makeUserWithTenant('owner', 'B');
        $this->assertSame(0, Supplier::count());
    }
}

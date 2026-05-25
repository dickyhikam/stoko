<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BarcodeScanTest extends TestCase
{
    use RefreshDatabase;

    public function test_scan_barcode_exact_match_tambahkan_ke_cart(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Indomie', 'barcode' => '8990001', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0]);
        Product::create(['name' => 'Aqua', 'barcode' => '8990002', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 4000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->set('search', '8990001')
            ->call('addByBarcodeOrSearch');

        $cart = $c->get('cart');
        $this->assertCount(1, $cart);
        $this->assertSame($p->id, $cart[0]['product_id']);
    }

    public function test_scan_yang_tidak_match_jadi_fallback_pencarian_nama(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Indomie Goreng', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->set('search', 'indomie')
            ->call('addByBarcodeOrSearch');

        $this->assertCount(1, $c->get('cart'));
        $this->assertSame($p->id, $c->get('cart')[0]['product_id']);
    }

    public function test_scan_tidak_ada_tampilkan_toast(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->set('search', 'kode-yang-tidak-ada')
            ->call('addByBarcodeOrSearch')
            ->assertDispatched('toast');
    }

    public function test_barcode_disimpan_di_product_form(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('products.index')
            ->call('openCreate')
            ->set('name', 'Indomie')
            ->set('barcode', '8990001')
            ->set('unit', 'pcs')
            ->set('purchase_price', 2500)
            ->set('selling_price', 3500)
            ->set('stock', 10)
            ->set('min_stock', 2)
            ->call('save');

        $this->assertDatabaseHas('products', [
            'name'    => 'Indomie',
            'barcode' => '8990001',
        ]);
    }

    public function test_barcode_kosong_disimpan_null(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('products.index')
            ->call('openCreate')
            ->set('name', 'NoBarcode')
            ->set('barcode', '')
            ->set('unit', 'pcs')
            ->set('purchase_price', 1)
            ->set('selling_price', 2)
            ->set('stock', 1)
            ->set('min_stock', 0)
            ->call('save');

        $this->assertDatabaseHas('products', ['name' => 'NoBarcode', 'barcode' => null]);
    }
}

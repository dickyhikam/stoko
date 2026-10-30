<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_bisa_tambah_barang(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('products.form')
            ->set('name', 'Indomie Goreng')
            ->set('unit', 'pcs')
            ->set('purchase_price', 2500)
            ->set('selling_price', 3500)
            ->set('stock', 50)
            ->set('min_stock', 10)
            ->call('save')
            ->assertRedirect(route('products'));

        $this->assertDatabaseHas('products', [
            'tenant_id'      => $tenant->id,
            'name'           => 'Indomie Goreng',
            'purchase_price' => 2500,
            'selling_price'  => 3500,
            'stock'          => 50,
        ]);
    }

    public function test_form_validasi_field_wajib(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('products.form')
            ->set('name', '')
            ->set('purchase_price', -1)
            ->set('selling_price', -1)
            ->call('save')
            ->assertHasErrors(['name', 'purchase_price', 'selling_price']);
    }

    public function test_bisa_edit_barang_yang_sudah_ada(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Lama', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 1500, 'stock' => 5, 'min_stock' => 1]);

        Livewire::actingAs($user)
            ->test('products.form', ['id' => $p->id])
            ->assertSet('name', 'Lama')
            ->set('name', 'Baru')
            ->set('selling_price', 2000)
            ->call('save');

        $this->assertDatabaseHas('products', ['id' => $p->id, 'name' => 'Baru', 'selling_price' => 2000]);
    }

    public function test_tambah_stok_menambah_jumlah_dan_catat_movement(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Aqua', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 4000, 'stock' => 5, 'min_stock' => 2]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->call('openStock', $p->id)
            ->set('stockType', 'in')
            ->set('stockQty', 10)
            ->set('stockNote', 'Restok')
            ->call('saveStock');

        $p->refresh();
        $this->assertSame(15, $p->stock);
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id'  => $tenant->id,
            'product_id' => $p->id,
            'type'       => 'in',
            'quantity'   => 10,
            'note'       => 'Restok',
        ]);
    }

    public function test_stok_keluar_mengurangi_jumlah(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 1]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->call('openStock', $p->id)
            ->set('stockType', 'out')
            ->set('stockQty', 3)
            ->call('saveStock');

        $this->assertSame(7, $p->fresh()->stock);
    }

    public function test_stok_adjust_set_jumlah(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 1]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->call('openStock', $p->id)
            ->set('stockType', 'adjust')
            ->set('stockQty', 25)
            ->call('saveStock');

        $this->assertSame(25, $p->fresh()->stock);
    }

    public function test_filter_stok_menipis(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Aman',    'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 50, 'min_stock' => 5]);
        Product::create(['name' => 'Menipis', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 3,  'min_stock' => 5]);
        Product::create(['name' => 'Habis',   'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 0,  'min_stock' => 5]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->set('filter', 'low')
            ->assertSee('Menipis')
            ->assertDontSee('Aman');
    }

    public function test_filter_stok_habis(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Aman',  'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 50, 'min_stock' => 5]);
        Product::create(['name' => 'Habis', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 0,  'min_stock' => 5]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->set('filter', 'out')
            ->assertSee('Habis')
            ->assertDontSee('Aman');
    }

    public function test_pencarian_barang(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Indomie Goreng', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        Product::create(['name' => 'Aqua 600ml',     'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('products.index')
            ->set('search', 'indomie')
            ->assertSee('Indomie Goreng')
            ->assertDontSee('Aqua 600ml');
    }

    public function test_stock_status_attribute(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $aman    = Product::create(['name' => 'A', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 2]);
        $menipis = Product::create(['name' => 'B', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 2,  'min_stock' => 2]);
        $habis   = Product::create(['name' => 'C', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 0,  'min_stock' => 2]);

        $this->assertSame('aman',    $aman->stock_status);
        $this->assertSame('menipis', $menipis->stock_status);
        $this->assertSame('habis',   $habis->stock_status);
    }

    public function test_halaman_form_barang_dan_aksesnya(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Kopi Kapal Api', 'unit' => 'sachet', 'purchase_price' => 1000, 'selling_price' => 1500, 'stock' => 5, 'min_stock' => 1]);

        $this->actingAs($owner)->get(route('products.create'))->assertOk()->assertSee('Tambah Barang');
        $this->actingAs($owner)->get(route('products.edit', $p->id))->assertOk()->assertSee('Ubah Barang')->assertSee('Kopi Kapal Api');
        $this->actingAs($owner)->get(route('products'))->assertSee(route('products.edit', $p->id), false);

        // Barang toko lain tidak bisa dibuka lewat URL
        [$other] = $this->makeUserWithTenant('owner');
        $this->actingAs($other)->get(route('products.edit', $p->id))->assertNotFound();

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get(route('products.create'))->assertForbidden();
    }
}

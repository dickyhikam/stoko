<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockOpnameTest extends TestCase
{
    use RefreshDatabase;

    public function test_opname_post_sesuaikan_stok_dan_catat_movement(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        // Sistem 10, fisik 7 → selisih -3
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('opname.create')
            ->call('addProduct', $p->id)
            ->call('setActual', 0, 7)
            ->call('save', 'post')
            ->assertRedirect();

        $p->refresh();
        $this->assertSame(7, $p->stock);
        $this->assertSame(1, StockMovement::where('type', 'adjust')->count());
        $mv = StockMovement::first();
        $this->assertSame(-3, $mv->quantity);
    }

    public function test_opname_draft_tidak_ubah_stok(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('opname.create')
            ->call('addProduct', $p->id)
            ->call('setActual', 0, 7)
            ->call('save', 'draft');

        $this->assertSame(10, $p->fresh()->stock);
        $this->assertSame(0, StockMovement::count());
    }

    public function test_opname_dengan_difference_nol_tidak_buat_movement(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('opname.create')
            ->call('addProduct', $p->id)
            ->call('setActual', 0, 5)  // sama persis
            ->call('save', 'post');

        $this->assertSame(5, $p->fresh()->stock);
        $this->assertSame(0, StockMovement::count());

        $opname = StockOpname::first();
        $this->assertSame(1, $opname->items()->count()); // tetap dicatat untuk audit trail
        $this->assertSame(0, $opname->items()->first()->difference);
    }

    public function test_opname_post_lewat_show_page(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)->test('opname.create')
            ->call('addProduct', $p->id)
            ->call('setActual', 0, 12)  // +2
            ->call('save', 'draft');

        $opname = StockOpname::first();

        Livewire::actingAs($user)
            ->test('opname.show', ['id' => $opname->id])
            ->call('post');

        $this->assertSame(12, $p->fresh()->stock);
        $this->assertSame('posted', $opname->fresh()->status);
    }

    public function test_add_all_muat_semua_barang_aktif(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'A', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        Product::create(['name' => 'B', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        Product::create(['name' => 'C', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0, 'is_active' => false]);

        $c = Livewire::actingAs($user)
            ->test('opname.create')
            ->call('addAll');

        $this->assertCount(2, $c->get('items')); // tidak termasuk yang inactive
    }
}

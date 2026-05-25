<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StockMovementReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_menampilkan_movement_per_tenant(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5, 'min_stock' => 0]);
        StockMovement::create(['product_id' => $p->id, 'type' => 'in',  'quantity' => 10, 'note' => 'PO']);
        StockMovement::create(['product_id' => $p->id, 'type' => 'out', 'quantity' => 3,  'note' => 'Jual']);

        $c = Livewire::actingAs($user)
            ->test('reports.stock-movements')
            ->set('range', 'all');

        $this->assertSame(2, $c->viewData('movements')->total());
    }

    public function test_filter_type_in(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5, 'min_stock' => 0]);
        StockMovement::create(['product_id' => $p->id, 'type' => 'in',  'quantity' => 10]);
        StockMovement::create(['product_id' => $p->id, 'type' => 'out', 'quantity' => 3]);

        $c = Livewire::actingAs($user)
            ->test('reports.stock-movements')
            ->set('range', 'all')
            ->set('type', 'in');

        $this->assertSame(1, $c->viewData('movements')->total());
    }

    public function test_filter_product(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $a = Product::create(['name' => 'A', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        $b = Product::create(['name' => 'B', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        StockMovement::create(['product_id' => $a->id, 'type' => 'in', 'quantity' => 1]);
        StockMovement::create(['product_id' => $b->id, 'type' => 'in', 'quantity' => 1]);

        $c = Livewire::actingAs($user)
            ->test('reports.stock-movements')
            ->set('range', 'all')
            ->set('productId', $a->id);

        $this->assertSame(1, $c->viewData('movements')->total());
    }
}

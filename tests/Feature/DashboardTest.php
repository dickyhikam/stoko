<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_menampilkan_ringkasan_penjualan_hari_ini(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $sale = Sale::create([
            'invoice_number' => 'INV-1',
            'total_amount'   => 150000,
            'paid_amount'    => 150000,
            'change_amount'  => 0,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create([
            'sale_id'        => $sale->id,
            'product_name'   => 'X',
            'purchase_price' => 1000,
            'selling_price'  => 2000,
            'quantity'       => 5,
            'subtotal'       => 10000,
        ]);

        $c = Livewire::actingAs($user)
            ->test('dashboard.index');

        $this->assertSame(150000, $c->viewData('totalToday'));
        $this->assertSame(1, $c->viewData('countToday'));
        $this->assertSame(5000, $c->viewData('profitToday'));   // (2000-1000)*5
    }

    public function test_kasir_tidak_melihat_estimasi_untung_di_dashboard(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        $c = Livewire::actingAs($user)
            ->test('dashboard.index');

        $this->assertFalse($c->viewData('canSeeProfit'));
        $c->assertDontSee('Untung');
    }

    public function test_dashboard_menampilkan_stok_menipis_dan_habis(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Aman',    'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 50, 'min_stock' => 5]);
        Product::create(['name' => 'Menipis', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 2,  'min_stock' => 5]);
        Product::create(['name' => 'Habis',   'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 0,  'min_stock' => 5]);

        $c = Livewire::actingAs($user)
            ->test('dashboard.index');

        $this->assertCount(1, $c->viewData('lowStock'));
        $this->assertCount(1, $c->viewData('outStock'));
    }

    public function test_dashboard_menampilkan_barang_hampir_expired(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Roti', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5, 'min_stock' => 1, 'has_expiry' => true, 'expiry_date' => now()->addDays(7)->toDateString()]);
        Product::create(['name' => 'Aqua', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 5, 'min_stock' => 1, 'has_expiry' => false]);

        $c = Livewire::actingAs($user)->test('dashboard.index');
        $this->assertCount(1, $c->viewData('expiring'));
        $this->assertSame('Roti', $c->viewData('expiring')->first()->name);
    }
}

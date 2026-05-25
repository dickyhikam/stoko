<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private function createSale(int $total, int $profitPerItem, int $qty): Sale
    {
        $tenantId = TenantContext::id();
        $sale = Sale::create([
            'invoice_number' => 'INV-' . uniqid(),
            'user_id'        => null,
            'total_amount'   => $total,
            'paid_amount'    => $total,
            'change_amount'  => 0,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create([
            'sale_id'        => $sale->id,
            'product_id'     => null,
            'product_name'   => 'Sample',
            'purchase_price' => 1000,
            'selling_price'  => 1000 + $profitPerItem,
            'quantity'       => $qty,
            'subtotal'       => $total,
        ]);
        return $sale;
    }

    public function test_laporan_hari_ini_total_dan_jumlah_transaksi(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        $this->createSale(10000, 500, 2);
        $this->createSale(20000, 500, 2);

        $c = Livewire::actingAs($user)
            ->test('reports.index')
            ->set('range', 'today');

        $this->assertSame(30000, $c->viewData('total'));
        $this->assertSame(2, $c->viewData('count'));
        $this->assertSame(2000, $c->viewData('profit'));  // 500*2 + 500*2
    }

    public function test_laporan_minggu_ini_dan_bulan_ini(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        $this->createSale(10000, 200, 1);

        $c = Livewire::actingAs($user)->test('reports.index');

        foreach (['week', 'month'] as $range) {
            $c->set('range', $range);
            $this->assertGreaterThanOrEqual(10000, $c->viewData('total'));
        }
    }

    public function test_laporan_kosong_jika_tidak_ada_transaksi(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('reports.index')
            ->assertSee('Belum ada transaksi');
    }
}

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

    public function test_persen_hari_ini_dibandingkan_dengan_kemarin_sampai_jam_yang_sama(): void
    {
        $this->travelTo(now()->setTime(10, 0));
        [$user] = $this->makeUserWithTenant('owner');
        $sell = function (string $no, int $total, \Illuminate\Support\Carbon $at) {
            $sale = Sale::create(['invoice_number' => $no, 'total_amount' => $total, 'paid_amount' => $total, 'change_amount' => 0, 'payment_method' => 'tunai']);
            $sale->forceFill(['created_at' => $at, 'paid_at' => $at])->save();
        };
        $sell('K-1', 100000, now()->subDay()->setTime(9, 0));
        $sell('K-2', 900000, now()->subDay()->setTime(19, 0));   // sore kemarin belum boleh dihitung
        $sell('H-1', 150000, now()->setTime(9, 30));

        $c = Livewire::actingAs($user)->test('dashboard.index')->assertSee('+50% vs kemarin');
        $this->assertSame(50, $c->viewData('delta'));
    }

    public function test_grafik_7_hari_menandai_hari_ini_dan_hari_tertinggi(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        foreach ([0 => 120000, 2 => 450000, 5 => 80000] as $daysAgo => $total) {
            $sale = Sale::create(['invoice_number' => 'G-'.$daysAgo, 'total_amount' => $total, 'paid_amount' => $total, 'change_amount' => 0, 'payment_method' => 'tunai']);
            $sale->forceFill(['created_at' => now()->subDays($daysAgo), 'paid_at' => now()->subDays($daysAgo)])->save();
        }

        $html = Livewire::actingAs($user)->test('dashboard.index')->html();
        $this->assertSame(7, substr_count($html, 'class="day-bar'), 'satu batang per hari');
        $this->assertSame(1, preg_match_all('/class="day-bar[^"]*bg-zest/', $html), 'hanya hari ini yang disorot');
    }
}

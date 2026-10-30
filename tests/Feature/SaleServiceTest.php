<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SaleServiceTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500,
            'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0,
        ], $attrs));
    }

    public function test_total_dihitung_ulang_dari_database(): void
    {
        $this->makeUserWithTenant('kasir');
        $p = $this->product();

        // Client mengirim item tanpa harga — harga diambil dari DB
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2, 'price' => 1]], 10000);

        $this->assertSame(7000, (int) $sale->total_amount);
        $this->assertSame(3000, (int) $sale->change_amount);
        $this->assertSame(3500, (int) $sale->items()->first()->selling_price);
    }

    public function test_stok_berkurang_hanya_untuk_produk_track_stock(): void
    {
        $this->makeUserWithTenant('kasir');
        $barang = $this->product(['stock' => 5]);
        $menu = $this->product(['name' => 'Mie Ayam', 'unit' => 'porsi', 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false]);

        app(SaleService::class)->checkout([
            ['product_id' => $barang->id, 'qty' => 2],
            ['product_id' => $menu->id, 'qty' => 3],
        ], 50000);

        $this->assertSame(3, $barang->fresh()->stock);
        $this->assertSame(0, $menu->fresh()->stock);
        $this->assertSame(1, StockMovement::count());
    }

    public function test_stok_kurang_membatalkan_seluruh_transaksi(): void
    {
        $this->makeUserWithTenant('kasir');
        $a = $this->product(['stock' => 5]);
        $b = $this->product(['name' => 'Aqua', 'stock' => 1]);

        try {
            app(SaleService::class)->checkout([
                ['product_id' => $a->id, 'qty' => 2],
                ['product_id' => $b->id, 'qty' => 2],
            ], 100000);
            $this->fail('Seharusnya gagal karena stok Aqua kurang');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Aqua', $e->getMessage());
        }

        $this->assertSame(0, Sale::count());
        $this->assertSame(5, $a->fresh()->stock);
    }

    public function test_bayar_kurang_tanpa_pelanggan_ditolak(): void
    {
        $this->makeUserWithTenant('kasir');
        $p = $this->product();

        $this->expectException(RuntimeException::class);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 1000);
    }

    public function test_bayar_kurang_dengan_pelanggan_jadi_hutang(): void
    {
        $this->makeUserWithTenant('owner');
        $p = $this->product();
        $c = Customer::create(['name' => 'Bu Tini']);

        $sale = app(SaleService::class)->checkout(
            [['product_id' => $p->id, 'qty' => 2]], 2000,
            ['customer_id' => $c->id, 'allow_debt' => true],
        );

        $this->assertSame(5000, (int) $sale->debt_amount);
        $this->assertSame('hutang', $sale->payment_method);
        $this->assertSame(5000, (int) $c->fresh()->debt_balance);
    }

    public function test_diskon_dibatasi_maksimal_subtotal(): void
    {
        $this->makeUserWithTenant('owner');
        $p = $this->product();

        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['discount' => 999999]);

        $this->assertSame(3500, (int) $sale->discount_amount);
        $this->assertSame(0, (int) $sale->total_amount);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PosTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_menampilkan_barang_yang_cocok(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        Product::create(['name' => 'Indomie Goreng', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 2]);
        Product::create(['name' => 'Aqua',            'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 4000, 'stock' => 10, 'min_stock' => 2]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->set('search', 'indo')
            ->assertSee('Indomie Goreng')
            ->assertDontSee('Aqua');
    }

    public function test_tambah_barang_ke_keranjang(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 2]);

        $component = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id);

        $cart = $component->get('cart');
        $this->assertCount(1, $cart);
        $this->assertSame($p->id, $cart[0]['product_id']);
        $this->assertSame(1, $cart[0]['qty']);
        $this->assertSame(3500, $cart[0]['price']);
    }

    public function test_tambah_barang_yang_sama_menambah_qty(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 2]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('addToCart', $p->id)
            ->call('addToCart', $p->id);

        $cart = $c->get('cart');
        $this->assertCount(1, $cart);
        $this->assertSame(3, $cart[0]['qty']);
    }

    public function test_inc_dan_dec_mengubah_qty(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 5, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('inc', 0)
            ->call('inc', 0);

        $this->assertSame(3, $c->get('cart')[0]['qty']);

        $c->call('dec', 0);
        $this->assertSame(2, $c->get('cart')[0]['qty']);
    }

    public function test_dec_sampai_nol_menghapus_item(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 5, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('dec', 0);

        $this->assertCount(0, $c->get('cart'));
    }

    public function test_tidak_bisa_tambah_barang_habis(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'Habis', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 0, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->assertDispatched('toast');

        $this->assertCount(0, $c->get('cart'));
    }

    public function test_tidak_bisa_inc_melebihi_stok(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 2, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('inc', 0)   // qty = 2 (sama dengan stok)
            ->call('inc', 0);  // gagal, tetap 2

        $this->assertSame(2, $c->get('cart')[0]['qty']);
    }

    public function test_total_dan_kembalian_dihitung_benar(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $a = Product::create(['name' => 'A', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 3000, 'stock' => 10, 'min_stock' => 0]);
        $b = Product::create(['name' => 'B', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 5000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $a->id)
            ->call('addToCart', $a->id)   // 2 × 3000 = 6000
            ->call('addToCart', $b->id)   // + 5000   = 11000
            ->set('paid', 20000);

        $this->assertSame(11000, $c->get('total'));
        $this->assertSame(9000,  $c->get('change'));
    }

    public function test_simpan_transaksi_kurangi_stok_dan_buat_invoice(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 2]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('addToCart', $p->id)
            ->set('paid', 10000)
            ->call('save')
            ->assertSet('showSuccess', true);

        // Stok berkurang
        $this->assertSame(8, $p->fresh()->stock);

        // Sale tercatat
        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertSame($tenant->id, $sale->tenant_id);
        $this->assertSame(7000, $sale->total_amount);
        $this->assertSame(10000, $sale->paid_amount);
        $this->assertSame(3000, $sale->change_amount);
        $this->assertStringStartsWith('INV-', $sale->invoice_number);

        // Item tercatat
        $this->assertSame(1, SaleItem::count());
        $item = SaleItem::first();
        $this->assertSame(2, $item->quantity);
        $this->assertSame(7000, $item->subtotal);
        $this->assertSame('Indomie', $item->product_name);

        // Stock movement tercatat
        $this->assertDatabaseHas('stock_movements', [
            'tenant_id'  => $tenant->id,
            'product_id' => $p->id,
            'type'       => 'out',
            'quantity'   => 2,
            'reference_id' => $sale->id,
        ]);
    }

    public function test_tidak_bisa_simpan_jika_keranjang_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->set('paid', 10000)
            ->call('save')
            ->assertSet('showSuccess', false)
            ->assertDispatched('toast');

        $this->assertSame(0, Sale::count());
    }

    public function test_tidak_bisa_simpan_jika_bayar_kurang(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 5000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('paid', 1000)
            ->call('save')
            ->assertSet('showSuccess', false)
            ->assertDispatched('toast');

        $this->assertSame(0, Sale::count());
    }

    public function test_clear_cart_kosongkan_keranjang(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('paid', 5000)
            ->call('clearCart');

        $this->assertCount(0, $c->get('cart'));
        $this->assertSame(0, $c->get('paid'));
    }

    public function test_invoice_number_unique_per_hari(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 1000, 'stock' => 10, 'min_stock' => 0]);

        // Transaksi 1
        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)->set('paid', 1000)->call('save');
        // Transaksi 2
        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)->set('paid', 1000)->call('save');

        $invoices = Sale::pluck('invoice_number')->all();
        $this->assertSame(2, count($invoices));
        $this->assertSame(2, count(array_unique($invoices)));
    }
}

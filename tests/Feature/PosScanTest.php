<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PosScanTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => 'Indomie Goreng', 'barcode' => '8991234567890', 'unit' => 'pcs',
            'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0]);
    }

    public function test_scan_barang_sama_menambah_jumlah_bukan_baris_baru(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product();

        $c = Livewire::actingAs($owner)->test('sales.pos')
            ->call('scan', '8991234567890')->call('scan', '8991234567890')->call('scan', '8991234567890');

        // Hasil yang dikirim ke browser (untuk bunyi & notifikasi "+1 · 4 di keranjang")
        $this->assertSame(['status' => 'added', 'name' => 'Indomie Goreng', 'qty' => 4, 'code' => '8991234567890'], $c->instance()->scan('8991234567890'));

        $cart = $c->get('cart');
        $this->assertCount(1, $cart);
        $this->assertSame($p->id, $cart[0]['product_id']);
        $this->assertSame(4, $cart[0]['qty']);
    }

    public function test_scan_lewat_kolom_cari_juga_menambah_jumlah(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->product();

        $c = Livewire::actingAs($owner)->test('sales.pos')
            ->set('search', '8991234567890')->call('addByBarcodeOrSearch')
            ->set('search', '8991234567890')->call('addByBarcodeOrSearch');

        $this->assertCount(1, $c->get('cart'));
        $this->assertSame(2, $c->get('cart')[0]['qty']);
        $this->assertSame('', $c->get('search'));
    }

    public function test_scan_tidak_melebihi_stok(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->product(['stock' => 2]);

        $c = Livewire::actingAs($owner)->test('sales.pos');
        $c->call('scan', '8991234567890')->call('scan', '8991234567890');
        $r = $c->instance()->scan('8991234567890');

        $this->assertSame('not_enough', $r['status']);
        $this->assertSame(2, $c->get('cart')[0]['qty']);
    }

    public function test_barcode_tak_dikenal_tidak_dicocokkan_ke_nama_barang(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->product(['name' => 'Aqua 600ml', 'barcode' => '8886008101053']);

        // Dulu: "600" cocok ke nama "Aqua 600ml" dan salah masuk keranjang
        $c = Livewire::actingAs($owner)->test('sales.pos')->set('search', '600123')->call('addByBarcodeOrSearch');
        $this->assertCount(0, $c->get('cart'));
        $this->assertTrue($c->get('showQuickAdd'));
        $this->assertSame('600123', $c->get('newBarcode'));
    }

    public function test_tambah_barang_cepat_dari_barcode_baru_langsung_masuk_keranjang(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        $c = Livewire::actingAs($owner)->test('sales.pos');
        $r = $c->instance()->scan('8990000000001');
        $this->assertSame('unknown', $r['status']);
        $this->assertTrue($r['canAdd']);

        $c->set('showQuickAdd', true)->set('newBarcode', '8990000000001')
            ->set('newName', 'Teh Botol')->set('newPrice', 5000)->set('newStock', 12)
            ->call('saveQuickAdd')->assertHasNoErrors()->assertDispatched('pos-scanned');

        $p = Product::where('barcode', '8990000000001')->first();
        $this->assertSame('Teh Botol', $p->name);
        $this->assertSame($p->id, $c->get('cart')[0]['product_id']);

        // Scan berikutnya menambah jumlah
        $c->call('scan', '8990000000001');
        $this->assertSame(2, $c->get('cart')[0]['qty']);
    }

    public function test_kasir_tidak_bisa_tambah_barang_cepat(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');

        $c = Livewire::actingAs($kasir)->test('sales.pos');
        $r = $c->instance()->scan('8990000000002');
        $this->assertFalse($r['canAdd']);
        $this->assertFalse($c->get('showQuickAdd'));

        $c->set('newBarcode', '8990000000002')->set('newName', 'X')->set('newPrice', 1)->call('saveQuickAdd')->assertForbidden();
        $this->assertNull(Product::where('barcode', '8990000000002')->first());
    }

    public function test_barcode_yang_sudah_dipakai_barang_nonaktif_tidak_dibuat_ganda(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->product(['is_active' => false]);

        Livewire::actingAs($owner)->test('sales.pos')
            ->set('newBarcode', '8991234567890')->set('newName', 'Baru')->set('newPrice', 1000)->set('newStock', 1)
            ->call('saveQuickAdd')->assertHasErrors('newBarcode');
        $this->assertSame(1, Product::where('barcode', '8991234567890')->count());
    }
}

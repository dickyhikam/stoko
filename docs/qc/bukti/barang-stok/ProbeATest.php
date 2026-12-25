<?php

namespace Tests\Qc\BarangStok;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe awal: hanya untuk melihat perilaku, belum dirapikan. */
class ProbeATest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    public function test_a_empty_state_retail(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $html = Livewire::actingAs($user)->test('products.index')->html();
        fwrite(STDERR, "\n[A] retail kosong: 'Belum ada barang' ada? ".(str_contains($html, 'Belum ada barang') ? 'YA' : 'TIDAK')."\n");
        $html = Livewire::actingAs($user)->test('products.index')->set('search', 'zzz')->html();
        fwrite(STDERR, "[A] retail cari tak ada: 'Tidak ada barang cocok' ada? ".(str_contains($html, 'Tidak ada barang cocok') ? 'YA' : 'TIDAK')."\n");
        $this->assertTrue(true);
    }

    public function test_a2_empty_state_fnb(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $html = Livewire::actingAs($user)->test('products.index')->html();
        fwrite(STDERR, "\n[A2] fnb kosong: 'Belum ada menu' ada? ".(str_contains($html, 'Belum ada menu') ? 'YA' : 'TIDAK')."\n");
        fwrite(STDERR, "[A2] fnb kosong teks: ".(str_contains($html, 'Mulai catat barang yang dijual') ? "'Mulai catat barang yang dijual' (kata barang)" : '-')."\n");
        $html = Livewire::actingAs($user)->test('products.index')->set('search', 'zzz')->html();
        fwrite(STDERR, "[A2] fnb cari tak ada: 'Tidak ada menu cocok' ada? ".(str_contains($html, 'Tidak ada menu cocok') ? 'YA' : 'TIDAK')."\n");
        $this->assertTrue(true);
    }

    public function test_b_riwayat_stok_semua_barang(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('X');
        StockMovement::create(['product_id' => $p->id, 'type' => 'in', 'quantity' => 1]);
        try {
            $c = Livewire::actingAs($user)->test('reports.stock-movements')->set('productId', $p->id)->set('productId', '');
            fwrite(STDERR, "\n[B] productId '' OK, total=".$c->viewData('movements')->total()."\n");
        } catch (\Throwable $e) {
            fwrite(STDERR, "\n[B] productId '' ERROR: ".get_class($e).': '.$e->getMessage()."\n");
        }
        $this->assertTrue(true);
    }

    public function test_c_form_kategori_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $cat = \App\Models\Category::create(['name' => 'Makanan']);
        $p = $this->product('X', ['category_id' => $cat->id]);
        try {
            Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('category_id', '')->call('save')->assertHasNoErrors();
            fwrite(STDERR, "\n[C] category '' OK, category_id=".var_export($p->fresh()->category_id, true)."\n");
        } catch (\Throwable $e) {
            fwrite(STDERR, "\n[C] category '' ERROR: ".get_class($e).': '.$e->getMessage()."\n");
        }
        $this->assertTrue(true);
    }

    public function test_c2_supplier_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $s = \App\Models\Supplier::create(['name' => 'PT A']);
        $p = $this->product('X');
        try {
            Livewire::actingAs($user)->test('purchases.create')->set('supplierId', $s->id)->set('supplierId', '')->call('addProduct', $p->id)->call('save', 'draft');
            fwrite(STDERR, "\n[C2] supplier '' OK, supplier_id=".var_export(\App\Models\Purchase::first()?->supplier_id, true)."\n");
        } catch (\Throwable $e) {
            fwrite(STDERR, "\n[C2] supplier '' ERROR: ".get_class($e).': '.$e->getMessage()."\n");
        }
        $this->assertTrue(true);
    }

    public function test_j_foto_heic(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        foreach ([['foto.heic', 'image/heic'], ['dok.pdf', 'application/pdf'], ['foto.avif', 'image/avif']] as [$name, $mime]) {
            try {
                Livewire::actingAs($user)->test('products.form')->set('photo', UploadedFile::fake()->create($name, 100, $mime));
                fwrite(STDERR, "\n[J] $name: render OK\n");
            } catch (\Throwable $e) {
                fwrite(STDERR, "\n[J] $name ERROR: ".get_class($e).': '.mb_substr($e->getMessage(), 0, 200)."\n");
            }
        }
        $this->assertTrue(true);
    }

    public function test_m_set_stok_nol(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('X');
        $c = Livewire::actingAs($user)->test('products.index')->call('openStock', $p->id)->set('stockType', 'adjust')->set('stockQty', 0)->call('saveStock');
        fwrite(STDERR, "\n[M] set 0: errors=".json_encode($c->errors()->toArray()).' stock='.$p->fresh()->stock."\n");
        $this->assertTrue(true);
    }
}

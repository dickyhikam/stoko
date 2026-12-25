<?php

namespace Tests\Qc\BarangStok;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe kedua: hanya untuk melihat perilaku, belum dirapikan. */
class ProbeBTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    private function out(string $s): void
    {
        fwrite(STDERR, "\n".$s."\n");
    }

    public function test_c_form_kategori_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $cat = Category::create(['name' => 'Makanan']);
        $p = $this->product('Indomie', ['category_id' => $cat->id]);
        try {
            Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('category_id', '')->call('save')->assertHasNoErrors();
            $this->out("[C] category '' OK, category_id=".var_export($p->fresh()->category_id, true));
        } catch (\Throwable $e) {
            $this->out("[C] category '' ERROR: ".get_class($e).': '.$e->getMessage());
        }
        $this->assertTrue(true);
    }

    public function test_d_edit_menimpa_stok(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('Indomie');
        $form = Livewire::actingAs($user)->test('products.form', ['id' => $p->id]);   // form dibuka saat stok 10
        Product::whereKey($p->id)->decrement('stock', 2);                             // kasir menjual 2 → stok 8
        $form->set('selling_price', 2500)->call('save')->assertHasNoErrors();
        $this->out('[D] stok setelah simpan form = '.$p->fresh()->stock.' (seharusnya 8); movement='.StockMovement::count());

        // Ubah stok lewat form: ada catatan riwayat stok?
        $form2 = Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('stock', 3)->call('save');
        $this->out('[D2] stok lewat form jadi '.$p->fresh()->stock.'; stock_movements='.StockMovement::count().'; activity stock.changed='.ActivityLog::where('action', 'stock.changed')->count());

        // Barang baru dengan stok awal: ada movement?
        Livewire::actingAs($user)->test('products.form')->set('name', 'Baru')->set('selling_price', 1000)->set('stock', 40)->call('save');
        $this->out('[D3] barang baru stok 40; stock_movements='.StockMovement::count());
        $this->assertTrue(true);
    }

    public function test_e_barcode_ganda(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Indomie Goreng', ['barcode' => '8990001']);
        $c = Livewire::actingAs($user)->test('products.form')->set('name', 'Indomie Soto')->set('selling_price', 3000)->set('barcode', '8990001')->call('save');
        $this->out('[E] simpan barcode sama: errors='.json_encode($c->errors()->toArray()).' jumlah produk dgn barcode itu='.Product::where('barcode', '8990001')->count());

        $pos = Livewire::actingAs($user)->test('sales.pos');
        $r = $pos->instance()->scan('8990001');
        $this->out('[E] scan 8990001 → '.json_encode($r));
        $this->assertTrue(true);
    }

    public function test_f_opname_stok_berubah(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('Gula');   // stok 10
        $c = Livewire::actingAs($user)->test('opname.create')->call('addProduct', $p->id);   // expected=10
        $c->call('setActual', 0, 9);                                                        // hitung fisik 9 (hilang 1)
        Product::whereKey($p->id)->decrement('stock', 2);                                   // sementara itu terjual 2 → sistem 8, fisik 7
        $c->call('save', 'post');
        $mv = StockMovement::first();
        $this->out('[F] stok akhir='.$p->fresh()->stock.' (benar: 7). movement qty='.$mv?->quantity.' (perubahan nyata 8→'.$p->fresh()->stock.')');
        $this->assertTrue(true);
    }

    public function test_g_opname_draft_diposting_belakangan(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('Gula');   // 10
        $q = $this->product('Kopi');   // 10
        Livewire::actingAs($user)->test('opname.create')->call('addProduct', $p->id)->call('addProduct', $q->id)
            ->call('setActual', 0, 9)->call('save', 'draft');
        // Beberapa hari kemudian: Gula terjual 5 (sistem 5), Kopi dibeli 20 (sistem 30)
        Product::whereKey($p->id)->decrement('stock', 5);
        Product::whereKey($q->id)->increment('stock', 20);
        Livewire::actingAs($user)->test('opname.show', ['id' => StockOpname::first()->id])->call('post');
        $this->out('[G] Gula='.$p->fresh()->stock.' (draft: fisik 9 saat sistem 10; kini sistem 5 → benar 4). Kopi='.$q->fresh()->stock);
        $this->assertTrue(true);
    }

    public function test_h_adjust_dua_arti(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('Gula', ['stock' => 80]);
        // 1. Modal "Set" → stok jadi 50 (turun 30)
        Livewire::actingAs($user)->test('products.index')->call('openStock', $p->id)->set('stockType', 'adjust')->set('stockQty', 50)->call('saveStock');
        // 2. Opname: sistem 50, fisik 47 (turun 3)
        Livewire::actingAs($user)->test('opname.create')->call('addProduct', $p->id)->call('setActual', 0, 47)->call('save', 'post');

        $this->out('[H] movements: '.StockMovement::orderBy('id')->get(['type', 'quantity', 'note'])->toJson());
        $riwayat = Livewire::actingAs($user)->test('reports.stock-movements')->html();
        preg_match_all('/<div class="font-semibold text-(?:primary|danger|warning) text-sm">([^<]*)<\/div>/', $riwayat, $m);
        $this->out('[H] Riwayat Stok menampilkan (baru→lama): '.json_encode($m[1], JSON_UNESCAPED_UNICODE));
        $cat = Livewire::actingAs($user)->test('reports.activity')->html();
        preg_match_all('/Stok disetel jadi [^<·]*/u', $cat, $m2);
        $this->out('[H] Catatan Perubahan menampilkan: '.json_encode($m2[0], JSON_UNESCAPED_UNICODE));
        $this->assertTrue(true);
    }

    public function test_l_keluar_melebihi_stok(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = $this->product('Gula', ['stock' => 3]);
        Livewire::actingAs($user)->test('products.index')->call('openStock', $p->id)->set('stockType', 'out')->set('stockQty', 10)->call('saveStock');
        $this->out('[L] stok='.$p->fresh()->stock.' movement qty='.StockMovement::first()->quantity.' (yang benar-benar keluar: 3)');
        $this->assertTrue(true);
    }

    public function test_k_import(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Indomie Goreng', ['barcode' => '8990010100015']);
        $csv = "Nama,Barcode,Satuan,Harga beli,Harga jual,Stok,Stok minimum,Kategori\n";
        $csv .= "Indomie Goreng,8.99001E+12,pcs,2500,3500,50,10,Makanan\n";     // barcode rusak oleh Excel
        $csv .= "Indomie Goreng,8.99001E+12,pcs,2500,3500,50,10,makanan\n";     // baris kembar
        $csv .= "Telur,,kg,\"27,5\",30000,\"1,5\",0,Sembako\n";                    // desimal
        $csv .= "Minyak,,liter,Rp 14.000,-,Rp15.500,10,0,Sembako\n";            // salah kolom
        $csv .= "=HYPERLINK(\"http://x\"),,pcs,1000,2000,1,0,\n";
        $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv));
        $this->out('[K] rows='.json_encode(array_map(fn ($r) => [$r['name'], $r['barcode'], $r['purchase_price'], $r['selling_price'], $r['stock']], $c->get('rows'))));
        $this->out('[K] errors='.json_encode($c->get('errors_list')));
        $c->call('commit');
        $this->out('[K] setelah commit: produk bernama Indomie Goreng='.Product::where('name', 'Indomie Goreng')->count().' kategori='.Category::pluck('name')->toJson().' movement='.StockMovement::count());
        // unggah file yang sama lagi
        Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv))->call('commit');
        $this->out('[K] setelah impor ulang file sama: total produk='.Product::count().' Indomie Goreng='.Product::where('name', 'Indomie Goreng')->count());
        $this->assertTrue(true);
    }
}

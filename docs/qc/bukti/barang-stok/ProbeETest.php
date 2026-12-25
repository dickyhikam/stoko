<?php

namespace Tests\Qc\BarangStok;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe kelima: ukuran opname "Muat semua", hapus supplier, track_stock. Hanya mencetak pengamatan. */
class ProbeETest extends TestCase
{
    use RefreshDatabase;

    private function out(string $s): void
    {
        fwrite(STDERR, "\n".$s."\n");
    }

    public function test_s_opname_muat_semua_ukuran(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        foreach ([500, 2000] as $n) {
            Product::query()->delete();
            $rows = [];
            for ($i = 1; $i <= $n; $i++) {
                $rows[] = ['tenant_id' => $tenant->id, 'name' => sprintf('Barang Contoh Nomor %05d', $i), 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0,
                    'track_stock' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()];
            }
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('products')->insert($chunk);
            }
            $t = microtime(true);
            $c = Livewire::actingAs($user)->test('opname.create')->call('addAll');
            $t1 = microtime(true) - $t;
            $snap = strlen(json_encode($c->snapshot));
            $html = strlen($c->html());
            $t = microtime(true);
            $c->call('setActual', 3, 7);
            $t2 = microtime(true) - $t;
            $this->out(sprintf('[S] %d barang: snapshot %.0f KB (dikirim ulang tiap isi 1 angka), HTML %.0f KB, muat %.2fs, isi satu angka %.2fs', $n, $snap / 1024, $html / 1024, $t1, $t2));
        }
        $this->assertTrue(true);
    }

    public function test_t_hapus_supplier_yang_sudah_dipakai(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $s = Supplier::create(['name' => 'PT Sumber Rejeki']);
        $pu = Purchase::create(['reference_number' => 'PO-1', 'supplier_id' => $s->id, 'user_id' => $user->id, 'total_amount' => 5000, 'status' => 'posted', 'posted_at' => now()]);
        $this->out('[T] foreign_keys aktif? '.json_encode(DB::select('PRAGMA foreign_keys')));
        Livewire::actingAs($user)->test('suppliers.index')->call('delete', $s->id);
        $this->out('[T] setelah hapus supplier: purchase.supplier_id='.var_export($pu->fresh()->supplier_id, true));
        $html = Livewire::actingAs($user)->test('purchases.show', ['id' => $pu->id])->html();
        $this->out('[T] halaman detail menyebut nama supplier? '.(str_contains($html, 'Sumber Rejeki') ? 'YA' : 'TIDAK').' | "Tanpa supplier"? '.(str_contains($html, 'Tanpa supplier') ? 'YA' : 'TIDAK'));
        $this->assertTrue(true);
    }

    public function test_u_track_stock_dimatikan(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Es Batu', 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 1000, 'stock' => 0, 'min_stock' => 5]);
        $idx = Livewire::actingAs($user)->test('products.index');
        $this->out('[U] tracked stok 0: counts='.json_encode($idx->viewData('counts')));
        Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('track_stock', false)->call('save')->assertHasNoErrors();
        $idx = Livewire::actingAs($user)->test('products.index');
        $this->out('[U] setelah Hitung stok dimatikan: counts='.json_encode($idx->viewData('counts')).' stock='.$p->fresh()->stock);
        // Form: kolom stok masih tampil saat track_stock mati?
        $html = Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->html();
        $this->out('[U] form (track_stock mati) memuat "Stok saat ini"? '.(str_contains($html, 'Stok saat ini') ? 'YA' : 'TIDAK'));
        // expiry_date masa lalu diterima server?
        $c = Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('has_expiry', true)->set('expiry_date', now()->subYear()->toDateString())->call('save');
        $this->out('[U] tanggal expired tahun lalu: errors='.json_encode($c->errors()->toArray()).' tersimpan='.$p->fresh()->expiry_date?->toDateString());
        // has_expiry dimatikan: tanggal lama tetap tersimpan?
        Livewire::actingAs($user)->test('products.form', ['id' => $p->id])->set('has_expiry', false)->call('save');
        $this->out('[U] has_expiry dimatikan: expiry_date='.var_export($p->fresh()->expiry_date?->toDateString(), true));
        $this->assertTrue(true);
    }

    public function test_v_cari_barcode_di_daftar_barang(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Product::create(['name' => 'Indomie Goreng', 'barcode' => '8990001', 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 1000, 'stock' => 5, 'min_stock' => 0]);
        $c = Livewire::actingAs($user)->test('products.index')->set('search', '8990001');
        $this->out('[V] cari barcode di Daftar Barang: ketemu='.$c->viewData('products')->count());
        $this->assertTrue(true);
    }
}

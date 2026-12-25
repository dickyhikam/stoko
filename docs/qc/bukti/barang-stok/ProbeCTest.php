<?php

namespace Tests\Qc\BarangStok;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVisual;
use App\Models\StockMovement;
use App\Services\VisualMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe ketiga: ukuran payload import, kadaluarsa, kategori toko, ukuran indeks kamera. */
class ProbeCTest extends TestCase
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

    private function csv(int $n): string
    {
        $csv = "Nama,Barcode,Satuan,Harga beli,Harga jual,Stok,Stok minimum,Kategori\n";
        for ($i = 1; $i <= $n; $i++) {
            $csv .= sprintf("Barang Contoh Nomor %05d,899%010d,pcs,2500,3500,50,10,Makanan\n", $i, $i);
        }

        return $csv;
    }

    public function test_n_import_besar(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        foreach ([3000, 4000, 5000, 6000] as $n) {
            Product::query()->delete();
            $csv = $this->csv($n);
            $t = microtime(true);
            try {
                $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv));
                $t1 = microtime(true) - $t;
                $snap = strlen(json_encode($c->snapshot));
                $t = microtime(true);
                $c->call('commit');
                $this->out(sprintf('[N] %d baris (%d KB csv): preview %.1fs, snapshot %.0f KB, commit %.1fs → produk=%d', $n, strlen($csv) / 1024, $t1, $snap / 1024, microtime(true) - $t, Product::count()));
            } catch (\Throwable $e) {
                $this->out("[N] $n baris ERROR: ".get_class($e).': '.mb_substr($e->getMessage(), 0, 200).' → produk='.Product::count());
            }
        }
        $this->assertTrue(true);
    }

    public function test_o_kadaluarsa_lewat(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Susu Lewat', ['has_expiry' => true, 'expiry_date' => now()->subDay()->toDateString()]);
        $this->product('Roti Besok', ['has_expiry' => true, 'expiry_date' => now()->addDay()->toDateString()]);
        $c = Livewire::actingAs($user)->test('products.index');
        $this->out('[O] kartu Hampir Expired = '.$c->viewData('counts')['expiring'].' (ada 1 sudah lewat + 1 besok)');
        $html = $c->set('filter', 'expiring')->html();
        $this->out('[O] filter expiring: Susu Lewat tampil? '.(str_contains($html, 'Susu Lewat') ? 'YA' : 'TIDAK').'; Roti Besok tampil? '.(str_contains($html, 'Roti Besok') ? 'YA' : 'TIDAK'));
        $dash = $this->actingAs($user)->get(route('dashboard'))->getContent();
        $this->out('[O] Beranda: Susu Lewat tampil? '.(str_contains($dash, 'Susu Lewat') ? 'YA' : 'TIDAK').'; Roti Besok? '.(str_contains($dash, 'Roti Besok') ? 'YA' : 'TIDAK'));

        // has_expiry nyala tanpa tanggal
        $c2 = Livewire::actingAs($user)->test('products.form')->set('name', 'Tanpa Tanggal')->set('selling_price', 1000)->set('has_expiry', true)->call('save');
        $p = Product::where('name', 'Tanpa Tanggal')->first();
        $this->out('[O2] has_expiry tanpa tanggal: errors='.json_encode($c2->errors()->toArray()).' tersimpan has_expiry='.var_export($p?->has_expiry, true).' expiry_date='.var_export($p?->expiry_date, true));
        $this->assertTrue(true);
    }

    public function test_p_kategori_toko(): void
    {
        [$user] = $this->makeUserWithTenant('owner');   // retail
        $r = $this->actingAs($user)->get(route('menu.options'));
        $this->out('[P] toko buka /menu/pilihan → HTTP '.$r->getStatusCode());
        $html = $this->actingAs($user)->get(route('products.create'))->getContent();
        $this->out('[P] form barang toko: ada tombol/tautan tambah kategori? '.(preg_match('/kategori baru|tambah kategori|menu\/pilihan/i', $html) ? 'YA' : 'TIDAK'));
        $html = $this->actingAs($user)->get(route('products'))->getContent();
        $this->out('[P] halaman barang toko: tautan ke /menu/pilihan? '.(str_contains($html, route('menu.options')) ? 'YA' : 'TIDAK'));
        $this->assertTrue(true);
    }

    public function test_p2_kategori_kembar_warung(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $c = Livewire::actingAs($user)->test('fnb.menu-options')->set('newCategory', 'Minuman')->call('addCategory')->set('newCategory', 'Minuman')->call('addCategory');
        $this->out('[P2] kategori "Minuman" dibuat dua kali → jumlah='.Category::where('name', 'Minuman')->count().' errors='.json_encode($c->errors()->toArray()));
        $this->assertTrue(true);
    }

    public function test_q_ukuran_indeks_kamera(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $p = $this->product('Gorengan');
        mt_srand(7);
        $vec = fn () => VisualMatcher::decode(base64_encode(pack('g*', ...array_map(fn () => mt_rand() / mt_getrandmax() - 0.5, range(1, 1024)))));
        app(VisualMatcher::class)->store($p, array_map(fn () => $vec(), range(1, 20)), 'teach');
        $rows = ProductVisual::withoutGlobalScopes()->where('tenant_id', $tenant->id)->get(['product_id', 'dim', 'vector'])
            ->map(fn ($r) => [$r->product_id, (int) $r->dim, array_values(unpack('g*', base64_decode($r->vector)))])->all();
        $bytes = strlen(serialize($rows));
        $this->out(sprintf('[Q] 20 sidik jari (1 barang, dim 1024): serialize = %.0f KB → %.1f KB per foto; batas MEDIUMTEXT 16 MB tercapai di ±%d foto (±%d barang × 20 foto, atau ±%d barang × 8 foto)',
            $bytes / 1024, $bytes / 1024 / 20, 16 * 1024 * 1024 / ($bytes / 20), 16 * 1024 * 1024 / ($bytes / 20) / 20, 16 * 1024 * 1024 / ($bytes / 20) / 8));
        $this->assertTrue(true);
    }

    public function test_r_nama_panjang_dan_angka_besar(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $c = Livewire::actingAs($user)->test('products.form')->set('name', str_repeat('a', 300))->set('selling_price', 5000000000)->set('stock', 3000000000)->call('save');
        $this->out('[R] nama 300 huruf + harga 5 miliar + stok 3 miliar: errors='.json_encode($c->errors()->toArray()).' tersimpan (SQLite)='.Product::count());
        $this->assertTrue(true);
    }
}

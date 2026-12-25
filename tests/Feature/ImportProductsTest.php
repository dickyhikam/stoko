<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ImportProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_parse_csv_valid_menampilkan_preview(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $csv = "name,barcode,unit,purchase_price,selling_price,stock,min_stock,category\n";
        $csv .= "Indomie,8990000001,pcs,2500,3500,50,10,Makanan\n";
        $csv .= "Aqua,8990000002,pcs,2500,4000,24,12,Minuman\n";

        $c = Livewire::actingAs($user)
            ->test('products.import')
            ->set('file', $this->fakeUpload($csv));

        $this->assertCount(2, $c->get('rows'));
        $this->assertSame([], $c->get('errors_list'));
        $this->assertTrue($c->get('previewed'));
    }

    public function test_commit_buat_barang_di_database(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $csv = "name,barcode,unit,purchase_price,selling_price,stock,min_stock,category\n";
        $csv .= "Indomie Goreng,8990001,pcs,2500,3500,50,10,Makanan\n";
        $csv .= "Aqua 600ml,8990002,pcs,2500,4000,24,12,Minuman\n";

        Livewire::actingAs($user)
            ->test('products.import')
            ->set('file', $this->fakeUpload($csv))
            ->call('importRows')
            ->assertRedirect(route('products'));

        $this->assertSame(2, Product::count());
        $this->assertDatabaseHas('products', [
            'tenant_id'      => $tenant->id,
            'name'           => 'Indomie Goreng',
            'barcode'        => '8990001',
            'purchase_price' => 2500,
            'selling_price'  => 3500,
            'stock'          => 50,
        ]);
        $this->assertSame(2, Category::count());
    }

    public function test_baris_tidak_valid_dilewati(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $csv = "name,unit,purchase_price,selling_price,stock\n";
        $csv .= "Valid,pcs,1000,2000,5\n";
        $csv .= ",pcs,1000,2000,5\n";
        $csv .= "Negatif,pcs,-100,2000,5\n";
        $csv .= "BadStok,pcs,1000,2000,abc\n";

        $c = Livewire::actingAs($user)
            ->test('products.import')
            ->set('file', $this->fakeUpload($csv));

        $this->assertCount(1, $c->get('rows'));
        $this->assertCount(3, $c->get('errors_list'));
    }

    public function test_header_tanpa_kolom_wajib_ditolak(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $csv = "name,unit\nProduct A,pcs\n";

        $c = Livewire::actingAs($user)
            ->test('products.import')
            ->set('file', $this->fakeUpload($csv));

        $this->assertNotEmpty($c->get('errors_list'));
        $this->assertEmpty($c->get('rows'));
    }

    public function test_limit_paket_dicek_saat_commit(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        for ($i = 1; $i <= 499; $i++) {
            Product::create(['name' => "P$i", 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2, 'stock' => 1, 'min_stock' => 0]);
        }

        $csv = "name,unit,purchase_price,selling_price,stock\nA,pcs,1,2,1\nB,pcs,1,2,1\n";

        Livewire::actingAs($user)
            ->test('products.import')
            ->set('file', $this->fakeUpload($csv))
            ->call('importRows')
            ->assertDispatched('toast');

        $this->assertSame(499, Product::count());
    }

    public function test_judul_kolom_indonesia_titik_koma_dan_harga_bertitik_terbaca(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        // Simpanan Excel berbahasa Indonesia: dipisah titik koma, ada BOM, harga bertitik
        $csv = "\xEF\xBB\xBFNama;Satuan;Harga Beli;Harga Jual;Stok;Kategori\n";
        $csv .= "Beras 5 kg;karung;62.000;Rp 70.000;1.200;Sembako\n";
        $csv .= "Gula;kg;\"16500,00\";17500;24;\n";
        $csv .= "Salah;pcs;murah;1000;1;\n";

        $rows = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv))
            ->assertSee('2 barang siap diimport')->assertSee('Harga beli bukan angka (Salah)')->get('rows');
        $this->assertSame([[62000, 70000, 1200, 'Sembako'], [16500, 17500, 24, null]], array_map(fn ($r) => [$r['purchase_price'], $r['selling_price'], $r['stock'], $r['category']], $rows));
    }

    public function test_contoh_file_bisa_langsung_diimport(): void
    {
        foreach (['retail' => [3, 50, true], 'fnb' => [3, 0, false]] as $type => [$count, $stock, $tracked]) {
            [$user, $tenant] = $this->makeUserWithTenant('owner');
            $tenant->update(['business_type' => $type]);
            $c = Livewire::actingAs($user)->test('products.import');
            $download = $c->call('downloadTemplate')->effects['download'];
            $this->assertStringEndsWith('.xlsx', $download['name']);

            $c->set('file', $this->fakeUpload(base64_decode($download['content']), 'contoh.xlsx'))->assertHasNoErrors()->assertSet('errors_list', [])->call('importRows')->assertRedirect(route('products'));
            $first = Product::orderBy('id')->first();
            $this->assertSame([$count, $stock, $tracked], [Product::count(), $first->stock, $first->track_stock]);   // menu warung tidak langsung "habis"
        }
    }

    public function test_kolom_wajib_yang_hilang_disebutkan_dan_file_yang_tidak_terbaca_diberi_petunjuk(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($user)->test('products.import')
            ->set('file', $this->fakeUpload("Nama,Harga jual\nBeras,70000\n"))->assertSee('"Harga beli", "Stok"')
            ->set('file', \Illuminate\Http\UploadedFile::fake()->create('daftar.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'))
            ->assertHasErrors('file')->assertSee('tidak bisa dibuka')
            ->set('file', $this->fakeUpload('lama', 'daftar.xls'))->assertHasErrors('file')->assertSee('Simpan sebagai')
            ->set('file', $this->fakeUpload('x', 'daftar.pdf'))->assertHasErrors('file')->assertSee('File harus Excel (.xlsx) atau CSV');
    }
}

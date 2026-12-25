<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\User;
use App\Services\SaleService;
use App\Services\StockDocumentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Perbaikan QC kelompok 8: hapus barang, import, foto, riwayat stok, batal pembelian dan opname. */
class BarangStokTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private \App\Models\Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($this->owner);
    }

    private function product(string $name = 'Indomie', array $over = []): Product
    {
        return Product::create($over + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0]);
    }

    private function import(string $csv)
    {
        return Livewire::test('products.import')->set('file', $this->fakeUpload($csv));
    }

    // BR-7
    public function test_barang_belum_terpakai_dihapus_yang_pernah_terjual_dinonaktifkan(): void
    {
        $baru = $this->product('Salah Input');
        $laku = $this->product('Pernah Laku');
        $sale = app(SaleService::class)->checkout([['product_id' => $laku->id, 'qty' => 1]], 3500);

        Livewire::test('products.form', ['id' => $baru->id])->call('delete')->assertRedirect(route('products'));
        $this->assertNull(Product::find($baru->id));

        Livewire::test('products.form', ['id' => $laku->id])->call('delete')->assertRedirect(route('products'));
        $this->assertFalse($laku->fresh()->is_active);
        $this->assertSame($laku->id, $sale->items()->first()->product_id);
    }

    // BR-7
    public function test_barang_nonaktif_tidak_dihitung_di_peringatan_dan_batas_paket(): void
    {
        $this->tenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        $limit = \App\Support\PlanLimits::limit($this->tenant->fresh(), 'products');
        $now = now();
        Product::insert(array_map(fn ($i) => ['tenant_id' => $this->tenant->id, 'name' => "P$i", 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 2,
            'stock' => $i === 1 ? 0 : 5, 'min_stock' => 0, 'track_stock' => true, 'is_active' => $i !== 1, 'created_at' => $now, 'updated_at' => $now], range(1, $limit)));
        $mati = Product::where('name', 'P1')->first();
        $this->assertSame(0, Livewire::test('products.index')->viewData('counts')['out']);

        $isi = fn ($c, $name) => $c->set('name', $name)->set('unit', 'pcs')->set('purchase_price', 1)->set('selling_price', 2)->set('stock', 1);
        $isi(Livewire::test('products.form'), 'Pengganti')->call('save')->assertRedirect(route('products'));
        $isi(Livewire::test('products.form'), 'Kelebihan')->call('save')->assertNoRedirect();
        $this->assertFalse(Product::where('name', 'Kelebihan')->exists());

        // Mengaktifkan lagi tidak boleh jadi jalan melewati batas
        Livewire::test('products.form', ['id' => $mati->id])->set('is_active', true)->call('save')->assertNoRedirect();
        $this->assertFalse($mati->fresh()->is_active);
    }

    // BR-8
    public function test_import_4500_baris_tersimpan_semua(): void
    {
        $csv = "nama,harga beli,harga jual,stok\n";
        for ($i = 1; $i <= 4500; $i++) {
            $csv .= "Barang Grosir Nomor $i,1000,2000,5\n";
        }
        $page = $this->import($csv);
        $this->assertSame(4500, $page->get('rowTotal'));
        $this->assertCount(100, $page->get('rows'));
        $this->assertLessThan(200 * 1024, strlen(json_encode($page->snapshot)));

        $page->call('importRows')->assertRedirect(route('products'));
        $this->assertSame(4500, Product::count());
    }

    // BR-9
    public function test_import_melewati_nama_kembar_dan_memberi_tahu_pembulatan(): void
    {
        $this->product('Indomie Goreng');
        $csv = "nama,barcode,harga beli,harga jual,stok\n"
            ."indomie  goreng,,1000,2000,5\n"
            ."Teh,,\"27,5\",3.500,\"1,5\"\n"
            ."Teh,,1000,2000,5\n"
            ."Sabun,111,1000,2000,5\n"
            ."Sabun,222,\"16500,00\",20000,5\n";
        $page = $this->import($csv);
        $this->assertSame(['Teh', 'Sabun', 'Sabun'], array_column($page->get('rows'), 'name'));
        $errors = implode('|', array_column($page->get('errors_list'), 'message'));
        $this->assertStringContainsString('sudah ada di toko', $errors);
        $this->assertStringContainsString('sudah ada di baris 3', $errors);
        $this->assertSame(['Baris 3 (Teh): harga beli 27,5 jadi 28', 'Baris 3 (Teh): stok 1,5 jadi 2'], $page->get('notices'));

        $page->call('importRows')->assertRedirect(route('products'));
        $this->assertSame(4, Product::count());
        // File yang sama sekali lagi: tidak ada yang masuk dua kali
        $this->assertSame(0, $this->import($csv)->get('rowTotal'));
    }

    // BR-11
    public function test_foto_yang_tidak_bisa_dipakai_ditolak_saat_dipilih_tanpa_menghapus_isian(): void
    {
        Storage::fake('public');
        $page = Livewire::test('products.form')->set('name', 'Kopi');
        $page->set('photo', UploadedFile::fake()->create('IMG_0001.heic', 100, 'image/heic'))->assertHasErrors('photo')->assertSet('photo', null)
            ->assertSee('Foto harus JPG, PNG, atau WebP.')->assertSet('name', 'Kopi');
        $page->set('photo', UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf'))->assertHasErrors('photo')->assertSet('photo', null);
        $page->set('photo', UploadedFile::fake()->image('besar.jpg')->size(3000))->assertHasErrors('photo')->assertSee('Foto maksimal 2 MB.');
        $page->set('photo', UploadedFile::fake()->image('pas.jpg')->size(300))->assertHasNoErrors();
    }

    // BR-13
    public function test_riwayat_stok_bulan_lalu_tanggal_bebas_cari_barang_dan_nama_pengubah(): void
    {
        $a = $this->product('Kopi Sachet', ['barcode' => '899']);
        $b = $this->product('Gula');
        $lalu = now()->subMonthNoOverflow()->startOfMonth()->addDays(4);
        $buat = fn ($p, $at) => tap(new StockMovement(['product_id' => $p->id, 'type' => 'in', 'quantity' => 1]))->forceFill(['created_at' => $at])->save();
        $buat($a, $lalu);
        $buat($a, now());
        $buat($b, now());

        $page = Livewire::test('reports.stock-movements');
        $total = fn () => $page->viewData('movements')->total();
        $page->set('range', 'last_month')->assertSee($this->owner->name);
        $this->assertSame(1, $total());
        $page->set('range', 'all');
        $this->assertSame(3, $total());
        // Detik yang sama: yang terakhir dibuat di atas
        $this->assertSame($b->id, $page->viewData('movements')->first()->product_id);
        $page->set('search', '899');
        $this->assertSame(2, $total());
        $page->set('search', '')->set('range', 'custom')->set('from', $lalu->toDateString())->set('to', $lalu->toDateString());
        $this->assertSame(1, $total());
        $page->set('from', 'bukan-tanggal')->assertOk();
    }

    // BR-14
    public function test_draft_pembelian_bisa_diubah_dihapus_dan_nomornya_tidak_bentrok(): void
    {
        $p = $this->product();
        foreach ([1, 2] as $_) {
            Livewire::test('purchases.create')->call('addProduct', $p->id)->call('save', 'draft');
        }
        [$satu, $dua] = Purchase::orderBy('id')->get()->all();

        Livewire::test('purchases.create', ['id' => $dua->id])->assertSee('Ubah Draft Pembelian')->call('updateItem', 0, 'qty', 7)->call('save', 'draft');
        $this->assertSame(7, (int) $dua->items()->sole()->quantity);
        $this->assertSame(17500, (int) $dua->fresh()->total_amount);
        $this->assertSame(10, $p->fresh()->stock);

        Livewire::test('purchases.show', ['id' => $satu->id])->call('deleteDraft')->assertRedirect(route('purchases'));
        $this->assertNull(Purchase::find($satu->id));
        Livewire::test('purchases.create')->call('addProduct', $p->id)->call('save', 'draft');
        $this->assertSame(2, Purchase::distinct()->count('reference_number'));
    }

    // BR-14
    public function test_pembelian_diposting_bisa_dibatalkan_sekali_stok_dan_harga_kembali(): void
    {
        $p = $this->product();
        Livewire::test('purchases.create')->call('addProduct', $p->id)->call('updateItem', 0, 'qty', 100)->call('updateItem', 0, 'price', 2700)->call('save', 'post');
        $po = Purchase::sole();
        $this->assertSame([110, 2700], [$p->fresh()->stock, (int) $p->fresh()->purchase_price]);

        $lain = Purchase::find($po->id);   // tab kedua
        Livewire::test('purchases.show', ['id' => $po->id])->call('cancel')->assertSee('Dibatalkan');
        $this->assertFalse(app(StockDocumentService::class)->cancelPurchase($lain));
        $this->assertSame([10, 2500], [$p->fresh()->stock, (int) $p->fresh()->purchase_price]);
        $this->assertSame(1, StockMovement::where('type', 'out')->where('note', 'like', 'Batal pembelian%')->count());

        // Yang sudah diposting atau dibatalkan tidak bisa diubah atau dihapus
        $this->get(route('purchases.edit', $po->id))->assertNotFound();
        Livewire::test('purchases.show', ['id' => $po->id])->call('deleteDraft')->call('post');
        $this->assertSame('canceled', $po->fresh()->status);
        $this->assertSame(10, $p->fresh()->stock);
    }

    // BR-14
    public function test_batal_pembelian_tidak_menimpa_harga_beli_yang_lebih_baru(): void
    {
        $p = $this->product();
        Livewire::test('purchases.create')->call('addProduct', $p->id)->call('updateItem', 0, 'price', 2700)->call('save', 'post');
        $p->fresh()->update(['purchase_price' => 3000]);
        app(StockDocumentService::class)->cancelPurchase(Purchase::sole());
        $this->assertSame(3000, (int) $p->fresh()->purchase_price);
    }

    // BR-14
    public function test_opname_bisa_diubah_saat_draft_dan_dibatalkan_setelah_diposting(): void
    {
        $p = $this->product();
        Livewire::test('opname.create')->call('addProduct', $p->id)->call('setActual', 0, 4)->call('save', 'draft');
        $so = StockOpname::sole();
        Livewire::test('opname.create', ['id' => $so->id])->assertSee('Ubah Draft Opname')->call('setActual', 0, 7)->call('save', 'post');
        $this->assertSame(7, $p->fresh()->stock);

        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 7000);
        Livewire::test('opname.show', ['id' => $so->id])->call('cancel')->assertSee('Dibatalkan');
        $this->assertSame(8, $p->fresh()->stock);   // 10 sebelum opname, dikurangi 2 terjual
    }

    // BR-14
    public function test_enter_setelah_scan_langsung_memasukkan_barang_termasuk_yang_nonaktif(): void
    {
        $p = $this->product('Kopi', ['barcode' => '899123', 'is_active' => false]);
        $this->product('Kopi Susu');
        $page = Livewire::test('purchases.create')->set('search', '899123')->call('addFirst')->assertSet('search', '');
        $this->assertSame([$p->id], array_column($page->get('items'), 'product_id'));
        $page->set('search', 'kopi')->call('addFirst')->assertDispatched('toast');
        $this->assertCount(1, $page->get('items'));

        // Opname: pencariannya dijawab sebagai data (daftarnya bisa ratusan baris), lalu browser memanggil addProduct
        $page = Livewire::test('opname.create')->call('pick', '899123');
        $this->assertSame($p->id, $page->effects['returns'][0]);
        $this->assertNull($page->call('pick', 'kopi')->effects['returns'][0], 'dua hasil: harus dipilih sendiri');
        $found = $page->call('find', 'kopi')->effects['returns'][0];
        $this->assertSame(['Kopi Susu', 'Kopi'], array_column($found, 'name'), 'yang nonaktif paling bawah');
        $this->assertSame([true, false], array_column($found, 'active'));
    }

    /** Livewire memakai nama ini di browser: aksi bernama sama tidak pernah sampai ke server, dan tes server tidak melihatnya. */
    public function test_tidak_ada_aksi_yang_bernama_sama_dengan_bawaan_livewire(): void
    {
        $js = file_get_contents(base_path('vendor/livewire/livewire/dist/livewire.esm.js'));
        $this->assertSame(1, preg_match('/var aliases = \{(.*?)\}/s', $js, $m));
        preg_match_all('/"?(\w+)"?: "\$/', $m[1], $names);
        $this->assertContains('commit', $names[1]);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views/components'), \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            preg_match_all('/public function (\w+)\(/', file_get_contents($file->getPathname()), $found);
            $this->assertSame([], array_values(array_intersect($found[1], $names[1])), $file->getFilename());
        }
    }
}

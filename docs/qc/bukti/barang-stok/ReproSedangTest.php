<?php

namespace Tests\Qc\BarangStok;

use App\Models\Category;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Repro temuan Sedang/Rendah. Setiap assert menulis perilaku yang SALAH / kurang pas saat ini:
 * test LULUS = temuan masih ada.
 */
class ReproSedangTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    /** #3 — "Penyesuaian": modal Set menyimpan stok baru, opname menyimpan selisih; dua layar menampilkannya salah. */
    public function test_bug3_angka_penyesuaian_punya_dua_arti(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $gula = $this->product('Gula', ['stock' => 80]);

        Livewire::actingAs($user)->test('products.index')->call('openStock', $gula->id)->set('stockType', 'adjust')->set('stockQty', 50)->call('saveStock');   // 80 → 50 (turun 30)
        Livewire::actingAs($user)->test('opname.create')->call('addProduct', $gula->id)->call('setActual', 0, 47)->call('save', 'post');                       // 50 → 47 (turun 3)

        $this->assertSame([50, -3], StockMovement::orderBy('id')->pluck('quantity')->map(fn ($q) => (int) $q)->all(), 'Set menyimpan stok baru (50), opname menyimpan selisih (-3).');

        $riwayat = Livewire::actingAs($user)->test('reports.stock-movements')->html();
        preg_match_all('/<div class="font-semibold text-(?:primary|danger|warning) text-sm">([^<]*)<\/div>/', $riwayat, $m);
        $shown = $m[1];
        sort($shown, SORT_STRING);
        $this->assertSame(['+50', '3'], $shown, 'Riwayat Stok: turun 30 tampil "+50", turun 3 tampil "3" tanpa minus.');

        $catatan = Livewire::actingAs($user)->test('reports.activity')->html();
        $this->assertStringContainsString('Stok disetel jadi -3 pcs', $catatan, 'Catatan Perubahan: opname tampil "disetel jadi -3".');
    }

    /** #4 — barcode kembar lolos di form; scan di kasir selalu memilih barang pertama. */
    public function test_bug4_barcode_kembar_diterima_form(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Indomie Goreng', ['barcode' => '8990001']);

        Livewire::actingAs($user)->test('products.form')->set('name', 'Indomie Soto')->set('selling_price', 3000)->set('barcode', '8990001')->call('save')->assertHasNoErrors();

        $this->assertSame(2, Product::where('barcode', '8990001')->count(), 'Dua barang memakai barcode yang sama.');
    }

    /** #6 — layar kosong tanpa penjelasan. */
    public function test_bug6_pesan_daftar_kosong_tidak_muncul(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $html = Livewire::actingAs($user)->test('products.index')->html();
        $this->assertStringNotContainsString('Belum ada barang', $html, 'Toko tanpa barang: pesan "Belum ada barang" seharusnya tampil.');

        $this->product('Gula');
        $html = Livewire::actingAs($user)->test('products.index')->set('search', 'zzzz')->html();
        $this->assertStringNotContainsString('Tidak ada barang cocok', $html, 'Pencarian tanpa hasil: pesan "Tidak ada barang cocok" seharusnya tampil.');

        $tenant->update(['business_type' => 'fnb']);
        $html = Livewire::actingAs($user)->test('products.index')->set('search', 'zzzz')->html();
        $this->assertStringNotContainsString('Tidak ada menu cocok', $html, 'Warung, pencarian tanpa hasil: pesan seharusnya tampil.');
    }

    /** #7 — batas Paket Gratis ikut menghitung barang nonaktif; kartu "Stok Habis" ikut menghitung barang nonaktif. */
    public function test_bug7_barang_nonaktif_ikut_dihitung(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        \App\Support\TenantContext::set($tenant->fresh(), 'owner');

        for ($i = 1; $i <= 150; $i++) {
            $this->product('Barang '.$i, ['is_active' => $i > 30, 'stock' => $i > 30 ? 10 : 0]);   // 30 nonaktif & stok 0
        }

        Livewire::actingAs($user)->test('products.form')->set('name', 'Barang ke-151')->set('selling_price', 1000)->call('save')
            ->assertDispatched('toast', message: 'Batas barang paket Gratis adalah 150. Naikkan paket untuk menambah lagi.');
        $this->assertSame(150, Product::count(), 'Hanya 120 barang yang aktif, tetapi barang baru tetap ditolak.');

        $counts = Livewire::actingAs($user)->test('products.index')->viewData('counts');
        $this->assertSame(30, $counts['out'], 'Kartu "Stok Habis" menghitung 30 barang nonaktif.');
        $this->assertSame(0, Product::active()->outOfStock()->count(), 'Beranda (hanya barang aktif) menghitung 0.');
    }

    /** #8 — import 4.500 baris: pratinjau lolos, commit ditolak Livewire (payload > 1 MB). */
    public function test_bug8_import_4500_baris_gagal_saat_commit(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $csv = "Nama,Barcode,Satuan,Harga beli,Harga jual,Stok,Stok minimum,Kategori\n";
        for ($i = 1; $i <= 4500; $i++) {
            $csv .= sprintf("Barang Contoh Nomor %05d,899%010d,pcs,2500,3500,50,10,Makanan\n", $i, $i);
        }
        $this->assertLessThan(2048 * 1024, strlen($csv), 'File masih jauh di bawah batas 2 MB yang dijanjikan.');

        $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv));
        $this->assertCount(4500, $c->get('rows'), 'Pratinjau menerima 4.500 baris.');

        // Request seperti yang dikirim browser (harness Livewire tidak mengirim Content-Length)
        $payload = ['components' => [[
            'snapshot' => json_encode($c->snapshot),
            'updates'  => (object) [],
            'calls'    => [['path' => '', 'method' => 'commit', 'params' => []]],
        ]]];
        $res = $this->actingAs($user)->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), $payload);

        $this->assertGreaterThanOrEqual(400, $res->getStatusCode(), 'Tombol "Import 4500 Barang" dijawab error.');
        $this->assertStringContainsString('payload is too large', (string) $res->exception?->getMessage());
        $this->assertSame(0, Product::count(), 'Tidak ada yang tersimpan.');
    }

    /** #9 — import tidak mengenali barang yang sudah ada / baris kembar; barcode rusak & desimal diterima. */
    public function test_bug9_import_menggandakan_barang(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Indomie Goreng', ['barcode' => '8990010100015']);
        $csv = "Nama,Barcode,Satuan,Harga beli,Harga jual,Stok,Stok minimum,Kategori\n"
            ."Indomie Goreng,8.99001E+12,pcs,2500,3500,50,10,Makanan\n"
            ."Indomie Goreng,8.99001E+12,pcs,2500,3500,50,10,makanan\n"
            ."Telur,,kg,\"27,5\",30000,\"1,5\",0,Sembako\n";

        $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv));
        $this->assertSame([], $c->get('errors_list'), 'Tidak ada satu pun peringatan di pratinjau.');
        $c->call('commit');

        $this->assertSame(3, Product::where('name', 'Indomie Goreng')->count(), '1 yang lama + 2 baris kembar.');
        $this->assertSame(2, Product::where('barcode', '8.99001E+12')->count(), 'Barcode rusak dari Excel disimpan apa adanya.');
        $telur = Product::where('name', 'Telur')->firstOrFail();
        $this->assertSame([28, 2], [(int) $telur->purchase_price, (int) $telur->stock], '"27,5" jadi 28 dan "1,5" jadi 2 tanpa pemberitahuan.');

        Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($csv))->call('commit');   // file yang sama diunggah lagi
        $this->assertSame(5, Product::where('name', 'Indomie Goreng')->count(), 'Import ulang file yang sama menggandakan lagi.');
    }

    /** #10 — barang yang sudah lewat tanggal expired hilang dari peringatan. */
    public function test_bug10_barang_sudah_expired_hilang_dari_hampir_expired(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Roti Kemarin', ['has_expiry' => true, 'expiry_date' => now()->subDay()->toDateString()]);
        $this->product('Roti Besok', ['has_expiry' => true, 'expiry_date' => now()->addDay()->toDateString()]);

        $c = Livewire::actingAs($user)->test('products.index');
        $this->assertSame(1, $c->viewData('counts')['expiring'], 'Kartu "Hampir Expired" hanya menghitung yang belum lewat.');
        $c->set('filter', 'expiring');
        $this->assertSame(['Roti Besok'], $c->viewData('products')->pluck('name')->all(), '"Roti Kemarin" (sudah expired) tidak tampil.');
        $this->assertSame(['Roti Besok'], Product::active()->expiringSoon(30)->pluck('name')->all(), 'Beranda memakai scope yang sama.');

        // Tombol "Punya tanggal kadaluarsa" hidup tanpa tanggal: diterima
        Livewire::actingAs($user)->test('products.form')->set('name', 'Susu')->set('selling_price', 5000)->set('has_expiry', true)->call('save')->assertHasNoErrors();
        $this->assertNull(Product::where('name', 'Susu')->firstOrFail()->expiry_date);
    }

    /** #11 — foto HEIC membuat form error, bukan pesan validasi. */
    public function test_bug11_foto_heic_membuat_form_error(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->expectException(\Livewire\Features\SupportFileUploads\FileNotPreviewableException::class);
        Livewire::actingAs($user)->test('products.form')->set('photo', UploadedFile::fake()->create('IMG_0001.heic', 900, 'image/heic'));
    }

    /** #12 — Atur Stok: "Keluar" melebihi stok mencatat jumlah penuh; "Set" 0 ditolak. */
    public function test_bug12_atur_stok_keluar_melebihi_stok_dan_set_nol(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $gula = $this->product('Gula', ['stock' => 3]);

        Livewire::actingAs($user)->test('products.index')->call('openStock', $gula->id)->set('stockType', 'out')->set('stockQty', 10)->call('saveStock')->assertHasNoErrors();
        $this->assertSame(0, $gula->fresh()->stock);
        $this->assertSame(10, (int) StockMovement::firstOrFail()->quantity, 'Yang benar-benar keluar hanya 3, tetapi riwayat mencatat 10.');

        $kopi = $this->product('Kopi', ['stock' => 7]);
        Livewire::actingAs($user)->test('products.index')->call('openStock', $kopi->id)->set('stockType', 'adjust')->set('stockQty', 0)->call('saveStock')
            ->assertHasErrors('stockQty');
        $this->assertSame(7, $kopi->fresh()->stock, '"Set" ke 0 ditolak, stok tidak bisa dinolkan lewat Set.');
    }

    /** #14 (bagian daftar) — ganti chip saat di halaman 2: daftar kosong padahal datanya ada. */
    public function test_bug_pembelian_ganti_chip_di_halaman_dua_menampilkan_daftar_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        for ($i = 1; $i <= 25; $i++) {
            Purchase::create(['reference_number' => 'PO-TEST-'.$i, 'user_id' => $user->id, 'total_amount' => 1000, 'status' => $i <= 3 ? 'draft' : 'posted']);
        }

        $c = Livewire::actingAs($user)->test('purchases.index')->call('setPage', 2)->set('status', 'draft');

        $this->assertSame(3, Purchase::where('status', 'draft')->count());
        $this->assertSame(0, $c->viewData('purchases')->count(), 'Ada 3 draft, tetapi daftar kosong karena masih di halaman 2.');
        $this->assertStringContainsString('Belum ada pembelian.', $c->html());
    }

    /** #16 — barang tersimpan dengan harga jual Rp 0 hanya dengan mengisi nama. */
    public function test_bug16_barang_tersimpan_dengan_harga_jual_nol(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($user)->test('products.form')->set('name', 'Teh Botol')->call('save')->assertHasNoErrors();
        $this->assertSame(0, (int) Product::where('name', 'Teh Botol')->firstOrFail()->selling_price);
    }

    /** #17 — kata "barang" di layar Warung. */
    public function test_bug17_kata_barang_di_layar_warung(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        $this->actingAs($user)->get('/barang/baru')->assertOk()->assertSee('<title>Barang</title>', false);
        $this->actingAs($user)->get('/barang/import')->assertOk()->assertSee('<title>Import Barang</title>', false);

        $c = Livewire::actingAs($user)->test('products.form')->set('name', '')->call('save');
        $this->assertStringContainsString('Nama barang', implode(' ', $c->errors()->get('name')), 'Pesan validasi form Menu menyebut "Nama barang".');

        $html = Livewire::actingAs($user)->test('products.index')->html();
        $this->assertStringContainsString('Mulai catat barang yang dijual', $html, 'Layar kosong Menu menyebut "barang".');
    }

    /** #21 — "15.000" di kotak Harga beli pembelian menjadi 15; "1.200" di Jumlah fisik opname menjadi 1. */
    public function test_bug21_titik_ribuan_dipotong_jadi_desimal(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $gula = $this->product('Gula', ['purchase_price' => 14000]);

        // Yang dikirim browser dari <input type="number"> saat diketik "15.000" adalah string "15.000"
        $c = Livewire::actingAs($user)->test('purchases.create')->call('addProduct', $gula->id)->call('updateItem', 0, 'price', '15.000');
        $this->assertSame(15, $c->get('items')[0]['price'], 'Harga beli 15.000 terbaca Rp 15.');
        $c->call('save', 'post');
        $this->assertSame(15, (int) $gula->fresh()->purchase_price, 'Harga beli barang ikut diganti jadi Rp 15.');

        $o = Livewire::actingAs($user)->test('opname.create')->call('addProduct', $gula->id)->call('setActual', 0, '1.200');
        $this->assertSame(1, $o->get('items')[0]['actual'], 'Jumlah fisik 1.200 terbaca 1.');
    }

    /** #22 — menghapus supplier menghilangkan nama supplier dari pembelian lama. */
    public function test_bug22_hapus_supplier_menghilangkan_nama_di_pembelian_lama(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $s = \App\Models\Supplier::create(['name' => 'PT Sumber Rejeki']);
        $pu = Purchase::create(['reference_number' => 'PO-1', 'supplier_id' => $s->id, 'user_id' => $user->id, 'total_amount' => 5000, 'status' => 'posted', 'posted_at' => now()]);

        Livewire::actingAs($user)->test('suppliers.index')->call('delete', $s->id);

        $this->assertNull($pu->fresh()->supplier_id);
        $this->assertStringNotContainsString('Sumber Rejeki', Livewire::actingAs($user)->test('purchases.show', ['id' => $pu->id])->html());
        $this->assertStringContainsString('Tanpa supplier', Livewire::actingAs($user)->test('purchases.index')->html());
    }

    /** #11 — foto 3 MB dari kamera: lolos unggah & pratinjau, baru ditolak saat tombol simpan ditekan. */
    public function test_bug11_foto_di_atas_2mb_baru_ditolak_saat_simpan(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $c = Livewire::actingAs($user)->test('products.form')
            ->set('name', 'Kopi Sachet')->set('selling_price', 2000)
            ->set('photo', UploadedFile::fake()->image('kamera.jpg')->size(3000))
            ->assertHasNoErrors()                       // saat dipilih: tidak ada peringatan
            ->call('save')
            ->assertHasErrors('photo');
        fwrite(STDERR, "\n[foto 3 MB] pesan: ".implode(' | ', $c->errors()->get('photo'))."\n");
        $this->assertSame(0, Product::count());
    }

    /** Cari barcode di Daftar Barang: tidak ketemu (pencarian hanya nama). */
    public function test_kurang_pas_daftar_barang_tidak_bisa_dicari_dengan_barcode(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Indomie Goreng', ['barcode' => '8990001']);
        $c = Livewire::actingAs($user)->test('products.index')->set('search', '8990001');
        $this->assertCount(0, $c->viewData('products'));
    }

    /** #17 — opname "Muat semua" ikut memuat barang yang "Hitung stok"-nya mati, dan kategori kembar diterima. */
    public function test_bug17_muat_semua_memuat_barang_tanpa_hitung_stok(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $this->product('Gula');
        $this->product('Jasa Bungkus Kado', ['track_stock' => false, 'stock' => 0]);

        $c = Livewire::actingAs($user)->test('opname.create')->call('addAll');
        $this->assertContains('Jasa Bungkus Kado', array_column($c->get('items'), 'name'));
    }
}

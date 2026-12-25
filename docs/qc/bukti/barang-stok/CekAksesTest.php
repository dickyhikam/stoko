<?php

namespace Tests\Qc\BarangStok;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockOpname;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cek akses dan pemisahan data antar toko untuk area barang/stok.
 * Semua assert di sini menulis perilaku yang BENAR: test LULUS = aman.
 */
class CekAksesTest extends TestCase
{
    use RefreshDatabase;

    private const HALAMAN = ['/barang', '/barang/baru', '/barang/import', '/supplier', '/pembelian', '/pembelian/baru', '/opname', '/opname/baru', '/laporan/riwayat-stok'];

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    private function member(Tenant $tenant, string $role): User
    {
        $u = User::create(['name' => 'Anggota '.Str::random(4), 'email' => Str::lower(Str::random(8)).'@example.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $u->id, 'role' => $role]);
        $u->forceFill(['current_tenant_id' => $tenant->id])->save();

        return $u;
    }

    public function test_owner_dan_admin_toko_masa_coba_bisa_membuka_semua_halaman(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $admin = $this->member($tenant, 'admin');
        foreach ([$owner, $admin] as $u) {
            foreach (self::HALAMAN as $url) {
                $this->actingAs($u)->get($url)->assertOk();
            }
        }
    }

    public function test_kasir_ditolak_di_semua_halaman(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $kasir = $this->member($tenant, 'kasir');
        foreach (self::HALAMAN as $url) {
            $this->actingAs($kasir)->get($url)->assertForbidden();
        }
    }

    public function test_warung_tidak_punya_pembelian_opname_riwayat_stok(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        foreach (['/pembelian', '/pembelian/baru', '/opname', '/opname/baru', '/laporan/riwayat-stok'] as $url) {
            $this->actingAs($owner)->get($url)->assertNotFound();
        }
        foreach (['/barang', '/barang/baru', '/barang/import', '/supplier', '/menu/pilihan'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }

    public function test_toko_tidak_punya_halaman_pilihan_menu(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/menu/pilihan')->assertNotFound();
    }

    public function test_paket_gratis_mengunci_supplier_pembelian_opname(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        $admin = $this->member($tenant, 'admin');

        foreach (['/supplier', '/pembelian', '/pembelian/baru', '/opname', '/opname/baru'] as $url) {
            $this->actingAs($owner)->get($url)->assertRedirect(route('more.plan', ['fitur' => 'stock_tools']));   // owner diarahkan ke halaman paket
            $this->actingAs($admin)->get($url)->assertRedirect(route('billing.expired'));                        // Paket Gratis hanya untuk pemilik: admin tidak bisa masuk sama sekali
        }
        foreach (['/barang', '/barang/baru', '/barang/import', '/laporan/riwayat-stok'] as $url) {
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }

    public function test_data_toko_lain_tidak_bisa_dibuka_atau_diubah(): void
    {
        // Toko B dengan isinya
        [$ownerB] = $this->makeUserWithTenant('owner', 'Toko B');
        $barangB = $this->product('Rahasia B', ['stock' => 99, 'barcode' => '777']);
        $supplierB = Supplier::create(['name' => 'Supplier B']);
        $pembelianB = Purchase::create(['reference_number' => 'PO-B', 'user_id' => $ownerB->id, 'total_amount' => 5000, 'status' => 'draft']);
        $opnameB = StockOpname::create(['reference_number' => 'SO-B', 'user_id' => $ownerB->id, 'status' => 'draft']);

        // Toko A
        [$ownerA] = $this->makeUserWithTenant('owner', 'Toko A');

        $this->actingAs($ownerA)->get('/barang/'.$barangB->id.'/ubah')->assertNotFound();
        $this->actingAs($ownerA)->get('/pembelian/'.$pembelianB->id)->assertNotFound();
        $this->actingAs($ownerA)->get('/opname/'.$opnameB->id)->assertNotFound();

        // Daftar & pencarian tidak memuat data B
        $this->actingAs($ownerA)->get('/barang')->assertOk()->assertDontSee('Rahasia B');
        $this->actingAs($ownerA)->get('/supplier')->assertOk()->assertDontSee('Supplier B');
        $this->actingAs($ownerA)->get('/pembelian')->assertOk()->assertDontSee('PO-B');
        $this->actingAs($ownerA)->get('/opname')->assertOk()->assertDontSee('SO-B');
        Livewire::actingAs($ownerA)->test('purchases.create')->set('search', 'Rahasia')->assertDontSee('Rahasia B')->set('search', '777')->assertDontSee('Rahasia B');
        Livewire::actingAs($ownerA)->test('opname.create')->set('search', 'Rahasia')->assertDontSee('Rahasia B');

        // Aksi langsung dengan id milik B
        $c = Livewire::actingAs($ownerA)->test('purchases.create')->call('addProduct', $barangB->id);
        $this->assertSame([], $c->get('items'));
        $c = Livewire::actingAs($ownerA)->test('opname.create')->call('addProduct', $barangB->id);
        $this->assertSame([], $c->get('items'));

        try {
            Livewire::actingAs($ownerA)->test('products.index')->call('openStock', $barangB->id)->set('stockType', 'adjust')->set('stockQty', 1)->call('saveStock');
            $this->fail('saveStock untuk barang toko lain seharusnya ditolak');
        } catch (ModelNotFoundException) {
        }
        try {
            Livewire::actingAs($ownerA)->test('products.index')->call('clearVisuals', $barangB->id);
            $this->fail('clearVisuals untuk barang toko lain seharusnya ditolak');
        } catch (ModelNotFoundException) {
        }

        // Supplier milik B tidak bisa dipakai / diubah / dihapus dari A
        $barangA = $this->product('Barang A');
        Livewire::actingAs($ownerA)->test('purchases.create')->call('addProduct', $barangA->id)->set('supplierId', $supplierB->id)->call('save', 'draft')->assertHasErrors('supplierId');
        try {
            Livewire::actingAs($ownerA)->test('suppliers.index')->call('delete', $supplierB->id);
        } catch (ModelNotFoundException) {
        }

        TenantContext::clear();
        $this->assertSame(99, Product::withoutGlobalScopes()->findOrFail($barangB->id)->stock, 'Stok barang toko B tidak berubah.');
        $this->assertNotNull(Supplier::withoutGlobalScopes()->find($supplierB->id), 'Supplier toko B tidak terhapus.');
    }

    /** Baris `items` yang dipalsukan dari browser dengan id barang toko lain: stok toko lain tidak boleh berubah. */
    public function test_items_palsu_tidak_mengubah_stok_toko_lain(): void
    {
        $this->makeUserWithTenant('owner', 'Toko B');
        $barangB = $this->product('Rahasia B', ['stock' => 99]);

        [$ownerA] = $this->makeUserWithTenant('owner', 'Toko A');
        $palsu = [['product_id' => $barangB->id, 'name' => 'x', 'price' => 1, 'qty' => 50]];
        Livewire::actingAs($ownerA)->test('purchases.create')->set('items', $palsu)->call('save', 'post');
        Livewire::actingAs($ownerA)->test('opname.create')->set('items', [['product_id' => $barangB->id, 'name' => 'x', 'expected' => 99, 'actual' => 0]])->call('save', 'post');

        TenantContext::clear();
        $b = Product::withoutGlobalScopes()->findOrFail($barangB->id);
        $this->assertSame(99, $b->stock);
        $this->assertSame(1000, $b->purchase_price);
    }
}

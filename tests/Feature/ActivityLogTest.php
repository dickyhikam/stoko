<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Catatan perubahan: pemilik bisa melihat siapa mengubah harga, stok, dan membatalkan transaksi.
 * Riset pesaing (replica/fixes.md #1): keluhan terbesar adalah angka yang tidak bisa dipercaya.
 */
class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_ubah_harga_jual_nama_dan_status_menu_tercatat_dengan_pelakunya(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $menu = Product::create(['name' => 'Mie Ayam', 'selling_price' => 12000, 'track_stock' => false]);

        $menu->update(['selling_price' => 13000, 'name' => 'Mie Ayam Bakso']);
        $menu->update(['is_active' => false]);

        [$price, $status] = ActivityLog::orderBy('id')->get()->all() + [null, null];
        $this->assertSame(2, ActivityLog::count());
        $this->assertSame('product.updated', $price->action);
        $this->assertSame($owner->id, $price->user_id);
        $this->assertSame(['name' => ['Mie Ayam', 'Mie Ayam Bakso'], 'selling_price' => [12000, 13000]], $price->changes);
        $this->assertSame('Mie Ayam Bakso', $price->subject_label);
        $this->assertSame(['is_active' => [true, false]], $status->changes);
    }

    public function test_hpp_otomatis_dan_stok_dari_penjualan_tidak_membanjiri_catatan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $barang = Product::create(['name' => 'Kopi Sachet', 'selling_price' => 2000, 'stock' => 10, 'track_stock' => true]);
        $baseline = ActivityLog::count();

        // Harga modal dihitung ulang dari resep (sistem), dan stok berkurang karena penjualan
        $kopi = \App\Models\Ingredient::create(['name' => 'Kopi', 'unit' => 'gram', 'pack_size' => 100, 'pack_price' => 15000]);
        app(\App\Services\RecipeService::class)->saveRecipe($barang, [$kopi->id => 10]);
        $this->assertSame(1500, (int) $barang->fresh()->purchase_price);
        app(SaleService::class)->checkout([['product_id' => $barang->id, 'qty' => 2]], 4000, ['payment_method' => 'tunai']);

        $this->assertSame($baseline, ActivityLog::count());
        $this->assertSame(8, $barang->fresh()->stock);
    }

    public function test_pembatalan_transaksi_tercatat_dengan_alasan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $sale = Sale::create(['invoice_number' => 'INV-77', 'user_id' => $owner->id, 'total_amount' => 9000, 'paid_amount' => 9000]);

        app(SaleService::class)->void($sale, 'Salah input menu', $owner);

        $log = ActivityLog::where('action', 'sale.voided')->sole();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertSame('INV-77', $log->subject_label);
        $this->assertSame('Salah input menu', $log->note);
        $this->assertSame(['total_amount' => 9000], $log->changes);
    }

    public function test_stok_manual_tercatat_tapi_stok_penjualan_tidak(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $barang = Product::create(['name' => 'Gula 1kg', 'selling_price' => 18000, 'stock' => 5, 'track_stock' => true]);
        $bahan = Ingredient::create(['name' => 'Ceker', 'unit' => 'pcs', 'stock' => 40]);

        // Toko: penyesuaian manual (pelaku ikut disimpan di riwayat stok)
        $barang->update(['stock' => 3]);
        StockMovement::create(['product_id' => $barang->id, 'type' => 'adjust', 'quantity' => 3, 'note' => 'Rusak 2']);
        StockMovement::create(['product_id' => $barang->id, 'type' => 'out', 'quantity' => 1, 'note' => 'Penjualan INV-1', 'reference_id' => 1]);
        // Warung: hitung ulang bahan manual vs. bahan terpakai karena pesanan
        IngredientMovement::create(['ingredient_id' => $bahan->id, 'type' => 'adjust', 'quantity' => -4, 'note' => 'Hitung sisa', 'user_id' => $owner->id]);
        $sale = Sale::create(['invoice_number' => 'INV-2', 'user_id' => $owner->id, 'total_amount' => 1, 'paid_amount' => 1]);
        IngredientMovement::create(['ingredient_id' => $bahan->id, 'type' => 'out', 'quantity' => -2, 'note' => 'Pesanan', 'sale_id' => $sale->id]);

        $this->assertSame($owner->id, StockMovement::where('note', 'Rusak 2')->value('user_id'));
        $stock = ActivityLog::where('action', 'stock.changed')->orderBy('id')->get();
        $this->assertSame(['Gula 1kg', 'Ceker'], $stock->pluck('subject_label')->all());
        $this->assertSame('Rusak 2', $stock[0]->note);
        $this->assertEquals(['type' => 'adjust', 'quantity' => -4, 'unit' => 'pcs'], $stock[1]->changes);   // MySQL mengurutkan ulang kunci JSON
    }

    public function test_menu_dihapus_tercatat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $menu = Product::create(['name' => 'Es Teh', 'selling_price' => 4000, 'track_stock' => false]);

        $menu->delete();

        $this->assertSame('Es Teh', ActivityLog::where('action', 'product.deleted')->value('subject_label'));
    }

    public function test_halaman_catatan_untuk_pemilik_dan_admin_saja_dan_per_usaha(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $this->actingAs($owner);
        Product::create(['name' => 'Bakso Urat', 'selling_price' => 15000, 'track_stock' => false])->update(['selling_price' => 17000]);

        [$other] = $this->makeUserWithTenant('owner', 'Warung Lain');
        $this->actingAs($other);
        Product::create(['name' => 'Rahasia Warung Lain', 'selling_price' => 1000, 'track_stock' => false])->update(['selling_price' => 2000]);

        TenantContext::clear();
        $this->actingAs($owner)->get(route('reports.activity'))->assertOk()
            ->assertSee('Bakso Urat')->assertSee('Rp 15.000')->assertSee('Rp 17.000')->assertSee($owner->name)
            ->assertDontSee('Rahasia Warung Lain');

        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-log@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth()]);
        $this->actingAs($kasir)->get(route('reports.activity'))->assertForbidden();
    }

    public function test_filter_jenis_catatan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        Product::create(['name' => 'Seblak', 'selling_price' => 10000, 'track_stock' => false])->update(['selling_price' => 11000]);
        $sale = Sale::create(['invoice_number' => 'INV-BATAL', 'user_id' => $owner->id, 'total_amount' => 5000, 'paid_amount' => 5000]);
        app(SaleService::class)->void($sale, 'Pembeli batal', $owner);

        Livewire::test('reports.activity')->set('kind', 'void')
            ->assertSee('INV-BATAL')->assertSee('Pembeli batal')->assertDontSee('Seblak');
    }
}

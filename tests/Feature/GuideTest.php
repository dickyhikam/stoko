<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\Product;
use App\Support\Guide;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Panduan pengguna baru: daftar "Mulai di sini" & tur singkat. */
class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_langkah_awal_tercentang_dari_data_toko(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $keys = fn () => collect(Guide::steps($tenant->fresh()))->pluck('done', 'key')->all();

        $this->assertSame(['product' => false, 'payments' => false, 'receipt' => false, 'staff' => false, 'sale' => false], $keys());

        Product::create(['name' => 'Indomie', 'selling_price' => 3500, 'purchase_price' => 3000, 'stock' => 10]);
        $tenant->update(['receipt_footer' => 'Terima kasih']);
        $this->assertTrue($keys()['product']);
        $this->assertTrue($keys()['receipt']);
    }

    public function test_warung_punya_langkah_resep_dan_meja_paket_gratis_tanpa_langkah_kasir(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb', 'subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        DiningTable::create(['name' => 'Meja 1']);

        $steps = collect(Guide::steps($tenant->fresh()))->pluck('done', 'key');
        $this->assertSame(['product', 'recipe', 'tables', 'payments', 'receipt', 'sale'], $steps->keys()->all());
        $this->assertTrue($steps['tables']);
        $this->assertSame('fnb.cashier', collect(Guide::steps($tenant->fresh()))->firstWhere('key', 'sale')['route']);
    }

    public function test_daftar_tampil_untuk_pemilik_baru_dan_bisa_disembunyikan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('Mulai di sini');

        Livewire::test('guide.checklist')->call('hide');
        $this->actingAs($owner->fresh())->get(route('dashboard'))->assertDontSee('Mulai di sini');

        // Usaha lama tidak diberi daftar
        [$old, $oldTenant] = $this->makeUserWithTenant('owner');
        $oldTenant->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->assertFalse(Guide::showChecklist($old, $oldTenant->fresh(), 'owner'));
        $this->assertFalse(Guide::showChecklist($owner, $tenant, 'kasir'));
    }

    public function test_tur_kasir_muncul_sekali_per_pengguna(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get(route('pos'))->assertOk()->assertSee('Selamat datang di layar kasir');

        $this->post(route('guide.seen', 'pos'))->assertNoContent();
        $this->assertTrue(Guide::hasSeen($kasir->fresh(), 'pos'));
        $this->get(route('pos'))->assertDontSee('Selamat datang di layar kasir');

        $this->post('/panduan/sembarang/selesai')->assertNotFound();

        $this->post(route('guide.reset'))->assertRedirect();
        $this->assertFalse(Guide::hasSeen($kasir->fresh(), 'pos'));
    }

    public function test_tur_halaman_barang(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('products'))->assertOk()->assertSee('Punya daftar di Excel?');

        Guide::markSeen($owner, 'products');
        TenantContext::clear();
        $this->actingAs($owner->fresh())->get(route('products'))->assertOk()->assertDontSee('Punya daftar di Excel?');
    }
}

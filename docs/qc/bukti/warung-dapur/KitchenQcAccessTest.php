<?php

namespace Tests\Qc\WarungDapur;

use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Supplier;
use App\Services\IngredientPurchaseService;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC warung bagian dapur: siapa boleh membuka apa. Semua test di file ini berawalan test_ok_:
 * LULUS = penjagaannya memang bekerja (bukan bug).
 */
class KitchenQcAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = ['fnb.ingredients', 'fnb.purchases', 'fnb.purchases.create', 'fnb.storeroom', 'fnb.counts', 'fnb.counts.create'];

    private function warung(string $role = 'owner', string $type = 'fnb'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung QC '.$role);
        $tenant->update(['business_type' => $type]);
        $this->actingAs($user);
        TenantContext::set($tenant->fresh(), $role);

        return [$user, $tenant->fresh()];
    }

    private function pesanan(): IngredientPurchase
    {
        $bawang = Ingredient::create(['name' => 'Bawang merah', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000]);

        return app(IngredientPurchaseService::class)->order(['supplier_id' => Supplier::create(['name' => 'CV Sayur', 'phone' => '081234567890'])->id],
            [['ingredient_id' => $bawang->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 30000]], send: true);
    }

    public function test_ok_halaman_terima_barang_terbuka_untuk_pemilik_dan_admin(): void
    {
        foreach (['owner', 'admin'] as $role) {
            $this->warung($role);
            $order = $this->pesanan();

            $this->get(route('fnb.purchases.receive', $order->id))->assertOk()
                ->assertSee('Terima & Cek Barang', false)->assertSee('Konfirmasi terima')->assertSee('Bawang merah')->assertSee('Sesuai');
            foreach (self::PAGES as $page) {
                $this->get(route($page))->assertOk();
            }
        }
    }

    public function test_ok_kasir_ditolak_di_semua_halaman_dapur(): void
    {
        $this->warung('owner');
        $order = $this->pesanan();
        $tenant = TenantContext::current();

        [$kasir] = $this->makeUserWithTenant('kasir', 'Lain');
        \App\Models\TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $kasir->forceFill(['current_tenant_id' => $tenant->id])->save();
        $this->actingAs($kasir->fresh());

        foreach (self::PAGES as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->get(route('fnb.purchases.receive', $order->id))->assertForbidden();
    }

    public function test_ok_usaha_toko_retail_tidak_bisa_membuka_halaman_dapur(): void
    {
        $this->warung('owner', 'retail');

        foreach (self::PAGES as $page) {
            $this->get(route($page))->assertNotFound();
        }
    }

    public function test_ok_pesanan_dan_bahan_usaha_lain_tidak_bisa_dibuka_atau_diubah(): void
    {
        // Usaha B punya pesanan & bahan
        $this->warung('owner');
        $orderB = $this->pesanan();
        $bahanB = Ingredient::first();

        // Pemilik usaha A mencoba memakai ID milik B
        [$ownerA] = $this->warung('owner');
        $this->get(route('fnb.purchases.receive', $orderB->id))->assertNotFound();

        foreach ([
            fn () => Livewire::actingAs($ownerA)->test('fnb.purchases')->set('voidId', $orderB->id)->call('void'),
            fn () => Livewire::actingAs($ownerA)->test('fnb.purchases')->call('markOrdered', $orderB->id),
            fn () => Livewire::actingAs($ownerA)->test('fnb.ingredients')->call('deleteIngredient', $bahanB->id),
            fn () => Livewire::actingAs($ownerA)->test('fnb.ingredients')->call('openStock', $bahanB->id, 'adjust'),
            fn () => Livewire::actingAs($ownerA)->test('fnb.storeroom')->call('openMove', $bahanB->id),
            fn () => Livewire::actingAs($ownerA)->test('fnb.count-create')->call('sameAsSystem', $bahanB->id),
        ] as $i => $attempt) {
            try {
                $attempt();
                $ok = false;
            } catch (ModelNotFoundException|\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
                $ok = true;
            } catch (\Throwable $e) {
                $ok = str_contains($e->getMessage(), 'No query results') || str_contains(get_class($e), 'NotFound');
            }
            $this->assertTrue($ok, "Percobaan ke-$i lolos padahal ID milik usaha lain");
        }

        // Hitung sisa dengan ID bahan usaha lain: diabaikan, tidak mengubah stok B
        Ingredient::create(['name' => 'Gula A', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 17000, 'stock' => 500]);
        Livewire::actingAs($ownerA)->test('fnb.count-create')->set("counted.{$bahanB->id}", 7)->call('save');
        $this->assertSame(0, (int) \Illuminate\Support\Facades\DB::table('fnb_ingredients')->where('id', $bahanB->id)->value('stock'));
        $this->assertSame('ordered', \Illuminate\Support\Facades\DB::table('fnb_ingredient_purchases')->where('id', $orderB->id)->value('status'));
        $this->assertNull(\Illuminate\Support\Facades\DB::table('fnb_ingredient_purchases')->where('id', $orderB->id)->value('voided_at'));
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('fnb_ingredients')->where('id', $bahanB->id)->count());
    }
}

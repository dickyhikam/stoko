<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class FnbPosTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:\App\Models\User,1:\App\Models\Tenant,2:Product,3:ModifierGroup,4:ModifierGroup} */
    private function warung(string $role = 'kasir'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role);
        $tenant->update(['business_type' => 'fnb']);

        $level = ModifierGroup::create(['name' => 'Level', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $level->modifiers()->createMany([['name' => 'Level 1', 'price' => 0], ['name' => 'Level 5', 'price' => 1000]]);
        $extra = ModifierGroup::create(['name' => 'Tambahan', 'is_required' => false, 'min_select' => 0, 'max_select' => 2]);
        $extra->modifiers()->createMany([['name' => 'Bakso', 'price' => 3000], ['name' => 'Ceker', 'price' => 3000], ['name' => 'Pangsit', 'price' => 2000]]);

        $mie = Product::create(['name' => 'Mie Ayam', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $mie->modifierGroups()->attach([$level->id => ['sort_order' => 0], $extra->id => ['sort_order' => 1]]);

        return [$user, $tenant, $mie, $level, $extra];
    }

    public function test_kasir_fnb_bisa_dibuka_warung_tapi_tidak_untuk_retail(): void
    {
        [$user] = $this->warung();
        $this->actingAs($user)->get('/kasir')->assertOk()->assertSee('Mie Ayam');

        [$retail] = $this->makeUserWithTenant('kasir');
        $this->actingAs($retail)->get('/kasir')->assertNotFound();
    }

    public function test_checkout_dengan_modifier_harga_dihitung_server(): void
    {
        [$user, , $mie, $level, $extra] = $this->warung();
        $l5 = $level->modifiers()->where('name', 'Level 5')->first();
        $bakso = $extra->modifiers()->where('name', 'Bakso')->first();

        $res = Livewire::actingAs($user)->test('fnb.cashier')
            ->call('checkout', [[
                'product_id' => $mie->id, 'qty' => 2, 'note' => 'tanpa sayur', 'group_no' => null,
                'modifiers' => [$l5->id => 1, $bakso->id => 1],
            ]], 'tunai', 40000, 'takeaway', 'Pak Budi')
            ->effects['returns'][0] ?? null;

        $this->assertTrue($res['ok'] ?? false, json_encode($res));
        $sale = Sale::with('items.modifiers')->first();
        // (12.000 + 1.000 + 3.000) × 2
        $this->assertSame(32000, (int) $sale->total_amount);
        $this->assertSame(8000, (int) $sale->change_amount);
        $this->assertSame('takeaway', $sale->order_type);
        $this->assertSame('Pak Budi', $sale->customer_label);
        $item = $sale->items->first();
        $this->assertSame(16000, (int) $item->selling_price);
        $this->assertSame('tanpa sayur', $item->note);
        $this->assertEqualsCanonicalizing(['Level 5', 'Bakso'], $item->modifiers->pluck('name')->all());
    }

    public function test_snapshot_modifier_tidak_berubah_saat_menu_diubah(): void
    {
        [, , $mie, $level] = $this->warung();
        $l1 = $level->modifiers()->first();

        $sale = app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1, 'modifiers' => [$l1->id => 1]]], 12000);
        $l1->update(['name' => 'Level Satu', 'price' => 500]);

        $snap = $sale->items()->first()->modifiers()->first();
        $this->assertSame('Level 1', $snap->name);
        $this->assertSame(0, $snap->price);
    }

    public function test_grup_wajib_belum_dipilih_ditolak(): void
    {
        [, , $mie] = $this->warung();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Level');
        app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 12000);
    }

    public function test_melebihi_maksimal_pilihan_ditolak(): void
    {
        [, , $mie, $level, $extra] = $this->warung();
        $mods = [$level->modifiers()->first()->id => 1];
        foreach ($extra->modifiers as $m) $mods[$m->id] = 1; // 3 tambahan, maks 2

        $this->expectException(RuntimeException::class);
        app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1, 'modifiers' => $mods]], 99999);
    }

    public function test_modifier_dari_grup_yang_tidak_ditempel_ditolak(): void
    {
        [, , $mie, $level] = $this->warung();
        $asing = ModifierGroup::create(['name' => 'Ukuran']);
        $jumbo = $asing->modifiers()->create(['name' => 'Jumbo', 'price' => 5000]);

        $this->expectException(RuntimeException::class);
        app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1,
            'modifiers' => [$level->modifiers()->first()->id => 1, $jumbo->id => 1]]], 99999);
    }

    public function test_prasmanan_dua_mangkuk_tersimpan_per_group_no(): void
    {
        [$user, , , $level] = $this->warung();
        $cat = Category::create(['name' => 'Seblak Prasmanan', 'display_mode' => 'prasmanan']);
        $base = Product::create(['name' => 'Racikan Seblak', 'category_id' => $cat->id, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 5000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $base->modifierGroups()->attach($level->id);
        $bakso = Product::create(['name' => 'Bakso Ikan', 'category_id' => $cat->id, 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 2000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $kerupuk = Product::create(['name' => 'Kerupuk', 'category_id' => $cat->id, 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 1000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        [$l1, $l5] = $level->modifiers()->orderBy('id')->get()->all();

        $sale = app(SaleService::class)->checkout([
            ['product_id' => $base->id, 'qty' => 1, 'group_no' => 1, 'modifiers' => [$l1->id => 1]],
            ['product_id' => $bakso->id, 'qty' => 3, 'group_no' => 1],
            ['product_id' => $base->id, 'qty' => 1, 'group_no' => 2, 'modifiers' => [$l5->id => 1]],
            ['product_id' => $kerupuk->id, 'qty' => 2, 'group_no' => 2],
        ], 50000, ['payment_method' => 'qris']);

        $groups = $sale->items()->get()->groupBy('group_no');
        $this->assertSame([1, 2], $groups->keys()->sort()->values()->all());
        $this->assertSame(['Racikan Seblak', 'Bakso Ikan'], $groups[1]->pluck('product_name')->all());
        $this->assertSame(['Racikan Seblak', 'Kerupuk'], $groups[2]->pluck('product_name')->all());
        // 5.000 + 3×2.000 + (5.000 + 1.000) + 2×1.000
        $this->assertSame(19000, (int) $sale->total_amount);
        $this->assertSame('qris', $sale->payment_method);
    }

    public function test_checkout_gagal_mengembalikan_pesan_tanpa_menyimpan(): void
    {
        [$user, , $mie] = $this->warung();

        $res = Livewire::actingAs($user)->test('fnb.cashier')
            ->call('checkout', [['product_id' => $mie->id, 'qty' => 1, 'modifiers' => []]], 'tunai', 12000)
            ->effects['returns'][0] ?? null;

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('Level', $res['message']);
        $this->assertSame(0, Sale::count());
    }

    public function test_metode_bayar_dan_jenis_pesanan_tidak_dikenal_ditolak(): void
    {
        [, , $mie, $level] = $this->warung();
        $item = [['product_id' => $mie->id, 'qty' => 1, 'modifiers' => [$level->modifiers()->first()->id => 1]]];

        foreach ([['payment_method' => 'bitcoin'], ['order_type' => 'drive_thru']] as $meta) {
            try {
                app(SaleService::class)->checkout($item, 12000, $meta);
                $this->fail('Seharusnya ditolak: '.json_encode($meta));
            } catch (RuntimeException) {
                // ok
            }
        }
        $this->assertSame(0, Sale::count());
    }

    public function test_grup_pilihan_terisolasi_per_tenant(): void
    {
        [, $tenantA] = $this->warung('owner');
        [, $tenantB] = $this->makeUserWithTenant('owner', 'Warung B');
        ModifierGroup::create(['name' => 'Milik B']);

        TenantContext::set($tenantA, 'owner');
        $this->assertSame(['Level', 'Tambahan'], ModifierGroup::orderBy('id')->pluck('name')->all());
        TenantContext::set($tenantB, 'owner');
        $this->assertSame(['Milik B'], ModifierGroup::pluck('name')->all());
    }

    public function test_menu_milik_tenant_lain_tidak_bisa_dijual(): void
    {
        [, , $mieA] = $this->warung();
        $this->makeUserWithTenant('kasir', 'Warung B'); // context pindah ke B

        $this->expectException(RuntimeException::class);
        app(SaleService::class)->checkout([['product_id' => $mieA->id, 'qty' => 1]], 99999);
    }
}

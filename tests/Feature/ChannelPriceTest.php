<?php

namespace Tests\Feature;

use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Harga ojol: kenaikan persen per kanal + harga pas per menu, dihitung ulang di server. */
class ChannelPriceTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:\App\Models\User,1:\App\Models\Tenant,2:Product,3:ModifierGroup} */
    private function warung(string $role = 'owner'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung Ojol');
        $tenant->update(['business_type' => 'fnb']);

        $extra = ModifierGroup::create(['name' => 'Tambahan', 'is_required' => false, 'min_select' => 0, 'max_select' => null]);
        $extra->modifiers()->create(['name' => 'Bakso', 'price' => 3000]);
        $mie = Product::create(['name' => 'Mie Ayam', 'unit' => 'porsi', 'purchase_price' => 5000, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $mie->modifierGroups()->attach($extra->id, ['sort_order' => 0]);

        return [$user, $tenant, $mie, $extra];
    }

    private function gofood(int $pct = 20, int $round = 500): SalesChannel
    {
        $c = SalesChannel::forTenant()['gofood'];
        $c->update(['is_active' => true, 'markup_percent' => $pct, 'round_to' => $round]);

        return $c;
    }

    public function test_rumus_naik_persen_dibulatkan_ke_atas(): void
    {
        $this->warung();
        $c = $this->gofood(20, 500);
        $this->assertSame(14500, $c->markup(12000)); // 14.400 → 14.500
        $this->assertSame(4000, $c->markup(3000)); // 3.600 → 4.000
        $this->assertSame(0, $c->markup(0));

        $c->update(['markup_percent' => 25, 'round_to' => 1000]);
        $this->assertSame(15000, $c->markup(12000));
        $c->update(['markup_percent' => 0, 'round_to' => 100]);
        $this->assertSame(12000, $c->markup(12000));
    }

    public function test_kasir_ojol_harga_naik_otomatis_termasuk_pilihan(): void
    {
        [$owner, , $mie, $extra] = $this->warung();
        $this->gofood(20, 500);
        $bakso = $extra->modifiers()->first();

        $res = Livewire::actingAs($owner)->test('fnb.cashier')
            ->call('checkout', [['product_id' => $mie->id, 'qty' => 2, 'modifiers' => [$bakso->id => 1]]], 'gofood', 1, 'takeaway', 'GF-123', null, false, 'gofood')
            ->effects['returns'][0] ?? null;
        $this->assertTrue($res['ok'] ?? false, json_encode($res));
        $this->assertSame('GoFood', $res['sale']['channel']);

        $sale = Sale::with('items.modifiers')->first();
        // (14.500 + 4.000) × 2
        $this->assertSame(37000, (int) $sale->total_amount);
        $this->assertSame('gofood', $sale->channel);
        $this->assertSame('gofood', $sale->payment_method);
        $this->assertSame('takeaway', $sale->order_type);
        $this->assertSame(37000, (int) $sale->paid_amount);
        $this->assertSame(0, (int) $sale->change_amount);
        $this->assertSame(4000, (int) $sale->items->first()->modifiers->first()->price);
        $this->assertSame('GoFood', $sale->orderLabel());
        $this->assertSame('GoFood', Sale::paymentLabel($sale->payment_method));
    }

    public function test_harga_pas_per_menu_menimpa_persen(): void
    {
        [$owner, , $mie] = $this->warung();
        $this->gofood(20, 500);

        Livewire::actingAs($owner)->test('fnb.channel-prices')->call('setPrice', $mie->id, 'gofood', '16.000');
        $sale = app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 0, ['channel' => 'gofood']);
        $this->assertSame(16000, (int) $sale->total_amount);

        // Dikosongkan = kembali ikut persen
        Livewire::actingAs($owner)->test('fnb.channel-prices')->call('setPrice', $mie->id, 'gofood', '');
        $sale = app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 0, ['channel' => 'gofood']);
        $this->assertSame(14500, (int) $sale->total_amount);
    }

    public function test_kanal_nonaktif_ditolak_dan_tanpa_kanal_harga_biasa(): void
    {
        [, , $mie] = $this->warung();
        SalesChannel::forTenant();

        try {
            app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 0, ['channel' => 'gofood']);
            $this->fail('Kanal nonaktif harus ditolak');
        } catch (RuntimeException) {
        }

        $this->gofood();
        $sale = app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 12000);
        $this->assertSame(12000, (int) $sale->total_amount);
        $this->assertNull($sale->channel);
    }

    public function test_pengaturan_kanal_disimpan_dan_divalidasi(): void
    {
        [$owner] = $this->warung();

        Livewire::actingAs($owner)->test('fnb.channel-prices')
            ->set('form.grabfood.is_active', true)
            ->set('form.grabfood.markup_percent', 150)
            ->call('saveChannel', 'grabfood')->assertHasErrors('form.grabfood.markup_percent')
            ->set('form.grabfood.markup_percent', 25)
            ->set('form.grabfood.round_to', 1000)
            ->call('saveChannel', 'grabfood')->assertHasNoErrors();

        $c = SalesChannel::where('code', 'grabfood')->first();
        $this->assertTrue($c->is_active);
        $this->assertSame(25, $c->markup_percent);
        $this->assertSame(1000, $c->round_to);
    }

    public function test_halaman_harga_ojol_khusus_warung_owner_admin_dan_terisolasi(): void
    {
        [$owner, $a, $mie] = $this->warung();
        $this->actingAs($owner)->get('/menu/ojol')->assertOk()->assertSee('GoFood');

        [$retail] = $this->makeUserWithTenant('owner');
        $this->actingAs($retail)->get('/menu/ojol')->assertNotFound();

        [$kasir] = $this->warung('kasir');
        $this->actingAs($kasir)->get('/menu/ojol')->assertForbidden();

        // Warung lain tidak bisa mengubah harga menu milik warung A
        [$other] = $this->warung();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($other)->test('fnb.channel-prices')->call('setPrice', $mie->id, 'gofood', '1');
    }

    public function test_menu_kasir_mengirim_kanal_aktif_dan_harga_pas(): void
    {
        [$owner, , $mie] = $this->warung();
        $this->gofood();
        $mie->channelPrices()->create(['channel' => 'gofood', 'price' => 16000]);

        $menu = \App\Support\FnbMenu::forCart(withChannels: true);
        $this->assertCount(1, $menu['channels']);
        $this->assertSame('gofood', $menu['channels'][0]['code']);
        $this->assertSame(16000, ((array) $menu['channels'][0]['prices'])[$mie->id]);

        $this->assertSame([], \App\Support\FnbMenu::forCart()['channels']);
        TenantContext::clear();
    }
}

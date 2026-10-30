<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PosDiscountTest extends TestCase
{
    use RefreshDatabase;

    public function test_diskon_mengurangi_total_pada_paket_yang_mendukung(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('addToCart', $p->id)           // subtotal 20000
            ->set('discount', 5000)               // total 15000
            ->set('paid', 20000);

        $this->assertSame(20000, $c->get('subtotal'));
        $this->assertSame(5000, $c->get('effectiveDiscount'));
        $this->assertSame(15000, $c->get('total'));
        $this->assertSame(5000, $c->get('change'));
    }

    public function test_diskon_tidak_berlaku_pada_paket_basic(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('discount', 3000);

        // Diskon di-ignore karena paket basic tidak punya fitur
        $this->assertSame(0, $c->get('effectiveDiscount'));
        $this->assertSame(10000, $c->get('total'));
    }

    public function test_diskon_dibatasi_maksimum_subtotal(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('discount', 999999);          // berlebihan

        // Diskon di-cap ke subtotal, total = 0
        $this->assertSame(10000, $c->get('effectiveDiscount'));
        $this->assertSame(0, $c->get('total'));
    }

    public function test_simpan_transaksi_dengan_diskon_dicatat_lengkap(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('addToCart', $p->id)
            ->set('discount', 5000)
            ->set('discountNote', 'Pelanggan setia')
            ->set('paid', 20000)
            ->call('save');

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertSame(20000, $sale->subtotal_amount);
        $this->assertSame(5000, $sale->discount_amount);
        $this->assertSame('Pelanggan setia', $sale->discount_note);
        $this->assertSame(15000, $sale->total_amount);
        $this->assertSame(20000, $sale->paid_amount);
        $this->assertSame(5000, $sale->change_amount);
    }

    public function test_diskon_tanpa_catatan_juga_tersimpan(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('discount', 2000)
            ->set('paid', 10000)
            ->call('save');

        $sale = Sale::first();
        $this->assertSame(2000, $sale->discount_amount);
        $this->assertNull($sale->discount_note);
    }

    public function test_clear_cart_reset_diskon(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('discount', 3000)
            ->set('discountNote', 'X')
            ->call('clearCart');

        $this->assertSame(0, $c->get('discount'));
        $this->assertSame('', $c->get('discountNote'));
    }
}

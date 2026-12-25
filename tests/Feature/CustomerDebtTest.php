<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerDebtTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:\App\Models\User, 1:\App\Models\Tenant} */
    private function makeProOwner(): array
    {
        $r = $this->makeUserWithTenant('owner');
        $r[1]->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        return $r;
    }

    public function test_owner_dapat_tambah_pelanggan(): void
    {
        [$user, $tenant] = $this->makeProOwner();

        Livewire::actingAs($user)
            ->test('customers.index')
            ->call('openCreate')
            ->set('name', 'Pak Budi')
            ->set('phone', '0812-345')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'tenant_id' => $tenant->id,
            'name'      => 'Pak Budi',
            'phone'     => '0812-345',
        ]);
    }

    public function test_validasi_nama_wajib(): void
    {
        [$user] = $this->makeProOwner();

        Livewire::actingAs($user)
            ->test('customers.index')
            ->call('openCreate')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors('name');
    }

    public function test_pos_dengan_hutang_membuat_sale_dan_update_debt_pelanggan(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $customer = Customer::create(['name' => 'Pak Budi']);
        $product  = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $product->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->call('save');

        $sale = Sale::first();
        $this->assertNotNull($sale);
        $this->assertSame($customer->id, $sale->customer_id);
        $this->assertSame(10000, $sale->total_amount);
        $this->assertSame(0,     $sale->paid_amount);
        $this->assertSame(10000, $sale->debt_amount);
        $this->assertSame('hutang', $sale->payment_method);
        $this->assertFalse($sale->is_paid_off);

        $this->assertSame(10000, $customer->fresh()->debt_balance);
    }

    public function test_pos_bayar_sebagian_jadi_hutang_kalau_bayar_nanti_dinyalakan(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $customer = Customer::create(['name' => 'Pak Budi']);
        $product  = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $product->id)
            ->call('selectCustomer', $customer->id)
            ->set('paid', 3000)
            ->set('payAsDebt', true)
            ->call('save');

        $sale = Sale::first();
        $this->assertSame(3000, $sale->paid_amount);
        $this->assertSame(7000, $sale->debt_amount);
        $this->assertSame(7000, $customer->fresh()->debt_balance);
    }

    public function test_pos_tidak_boleh_simpan_kalau_bayar_kurang_dan_tidak_pilih_pelanggan(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $product = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $product->id)
            ->set('paid', 3000)
            ->call('save')
            ->assertDispatched('toast');

        $this->assertSame(0, Sale::count());
    }

    public function test_pos_tidak_boleh_hutang_di_paket_basic(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => $this->restrictedPlan(), 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);

        $customer = Customer::create(['name' => 'Pak Budi']);
        $product  = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $product->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->assertDispatched('toast');

        $c = Livewire::actingAs($user)
            ->test('sales.pos')
            ->call('addToCart', $product->id)
            ->call('selectCustomer', $customer->id);

        $this->assertSame(0, $c->get('debtAmount')); // canDebt = false → debt amount 0
    }

    public function test_catat_pembayaran_lunas_membersihkan_hutang(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $customer = Customer::create(['name' => 'Pak Budi']);
        $product  = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        // Buat sale hutang
        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $product->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->call('save');

        $customer->refresh();
        $this->assertSame(10000, $customer->debt_balance);

        // Bayar lunas
        Livewire::actingAs($user)
            ->test('customers.detail', ['id' => $customer->id])
            ->call('openPayment')
            ->set('payAmount', 10000)
            ->call('recordPayment')
            ->assertDispatched('toast');

        $customer->refresh();
        $this->assertSame(0, $customer->debt_balance);

        $sale = Sale::first();
        $this->assertSame(0, $sale->debt_amount);
        $this->assertTrue($sale->is_paid_off);
        $this->assertSame(10000, $sale->paid_amount);
        $this->assertSame(1, CustomerPayment::count());
    }

    public function test_catat_pembayaran_sebagian_kurangi_hutang(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $customer = Customer::create(['name' => 'X']);
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 10000, 'stock' => 10, 'min_stock' => 0]);

        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->call('save');

        Livewire::actingAs($user)
            ->test('customers.detail', ['id' => $customer->id])
            ->set('payAmount', 3000)
            ->call('recordPayment');

        $customer->refresh();
        $this->assertSame(7000, $customer->debt_balance);

        $sale = Sale::first();
        $this->assertSame(7000, $sale->debt_amount);
        $this->assertSame(3000, $sale->paid_amount);
        $this->assertFalse($sale->is_paid_off);
    }

    public function test_pembayaran_alokasi_fifo_ke_sales_terlama(): void
    {
        [$user, $tenant] = $this->makeProOwner();
        $customer = Customer::create(['name' => 'X']);
        $p = Product::create(['name' => 'X', 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => 5000, 'stock' => 10, 'min_stock' => 0]);

        // Sale 1 (lama, hutang 5000)
        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->call('save');

        // Sale 2 (baru, hutang 5000)
        Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('selectCustomer', $customer->id)
            ->call('togglePayAsDebt')
            ->call('save');

        $customer->refresh();
        $this->assertSame(10000, $customer->debt_balance);

        // Bayar 7000 → lunas sale 1 + 2000 ke sale 2
        Livewire::actingAs($user)
            ->test('customers.detail', ['id' => $customer->id])
            ->set('payAmount', 7000)
            ->call('recordPayment');

        $sales = Sale::orderBy('id')->get();
        $this->assertTrue($sales[0]->is_paid_off);
        $this->assertSame(0, $sales[0]->debt_amount);
        $this->assertFalse($sales[1]->is_paid_off);
        $this->assertSame(3000, $sales[1]->debt_amount);
    }

    public function test_pelanggan_terikat_ke_tenant_scope(): void
    {
        [$ownerA, $tenantA] = $this->makeProOwner();
        Customer::create(['name' => 'A']);

        [$ownerB, $tenantB] = $this->makeProOwner();
        $this->assertSame(0, Customer::count()); // di scope B, A tidak terlihat

        \App\Support\TenantContext::set($tenantA, 'owner');
        $this->assertSame(1, Customer::count());
    }
}

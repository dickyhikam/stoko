<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SaleDetailTest extends TestCase
{
    use RefreshDatabase;

    private function createSale(?int $userId = null): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-TEST-' . uniqid(),
            'user_id'        => $userId,
            'total_amount'   => 18500,
            'paid_amount'    => 20000,
            'change_amount'  => 1500,
            'payment_method' => 'tunai',
        ]);

        SaleItem::create([
            'sale_id'        => $sale->id,
            'product_name'   => 'Indomie',
            'purchase_price' => 2500,
            'selling_price'  => 3500,
            'quantity'       => 3,
            'subtotal'       => 10500,
        ]);
        SaleItem::create([
            'sale_id'        => $sale->id,
            'product_name'   => 'Aqua',
            'purchase_price' => 2500,
            'selling_price'  => 4000,
            'quantity'       => 2,
            'subtotal'       => 8000,
        ]);

        return $sale;
    }

    public function test_owner_dapat_lihat_detail_transaksi(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.detail', $sale->id))
            ->assertOk()
            ->assertSee($sale->invoice_number)
            ->assertSee('Indomie')
            ->assertSee('Aqua')
            ->assertSee('Rp 18.500')
            ->assertSee('Kembalian');
    }

    public function test_detail_menampilkan_estimasi_untung_untuk_owner(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id);

        $c = Livewire::actingAs($user)
            ->test('sales.detail', ['id' => $sale->id]);

        // (3500-2500)*3 + (4000-2500)*2 = 3000 + 3000 = 6000
        $this->assertSame(6000, $c->viewData('profit'));
        $c->assertSee('Estimasi Untung');
    }

    public function test_detail_tidak_menampilkan_estimasi_untung_untuk_kasir(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.detail', $sale->id))
            ->assertOk()
            ->assertDontSee('Estimasi Untung');
    }

    public function test_kasir_tetap_bisa_buka_detail(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.detail', $sale->id))
            ->assertOk()
            ->assertSee('Indomie');
    }

    public function test_transaksi_dari_toko_lain_tidak_dapat_dilihat(): void
    {
        [$userA, $tenantA] = $this->makeUserWithTenant('owner', 'Toko A');
        $saleA = $this->createSale($userA->id);

        [$userB, $tenantB] = $this->makeUserWithTenant('owner', 'Toko B');

        // userB coba akses sale milik tenant A → harus 404 karena global scope
        $this->actingAs($userB)
            ->get(route('sales.detail', $saleA->id))
            ->assertNotFound();
    }

    public function test_laporan_menampilkan_link_ke_detail(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get('/laporan')
            ->assertOk()
            ->assertSee(route('sales.detail', $sale->id));
    }
}

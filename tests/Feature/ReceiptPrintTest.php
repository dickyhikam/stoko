<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    private function createSale(int $userId, int $discount = 0): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-PRINT-' . uniqid(),
            'user_id'        => $userId,
            'subtotal_amount' => 10000,
            'discount_amount' => $discount,
            'discount_note'   => $discount > 0 ? 'Promo' : null,
            'total_amount'   => 10000 - $discount,
            'paid_amount'    => 10000 - $discount,
            'change_amount'  => 0,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_name' => 'Indomie',
            'purchase_price' => 2500,
            'selling_price' => 3500,
            'quantity' => 2,
            'subtotal' => 7000,
        ]);
        return $sale;
    }

    public function test_paket_yang_mendukung_print_dapat_akses_halaman_struk(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        // trial supports print_receipt
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.receipt', $sale->id))
            ->assertOk()
            ->assertSee('Toko')           // ada nama toko
            ->assertSee($sale->invoice_number)
            ->assertSee('Indomie')
            ->assertSee('TOTAL');
    }

    public function test_struk_menampilkan_diskon_jika_ada(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        $sale = $this->createSale($user->id, 2000);

        $this->actingAs($user)
            ->get(route('sales.receipt', $sale->id))
            ->assertOk()
            ->assertSee('Diskon')
            ->assertSee('-2.000')
            ->assertSee('Promo');
    }

    public function test_struk_tidak_menampilkan_diskon_jika_tidak_ada(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id, 0);

        $this->actingAs($user)
            ->get(route('sales.receipt', $sale->id))
            ->assertOk()
            ->assertDontSee('Diskon');
    }

    public function test_struk_dari_toko_lain_tidak_dapat_dilihat(): void
    {
        [$userA, $tenantA] = $this->makeUserWithTenant('owner', 'A');
        $saleA = $this->createSale($userA->id);

        [$userB] = $this->makeUserWithTenant('owner', 'B');

        $this->actingAs($userB)
            ->get(route('sales.receipt', $saleA->id))
            ->assertNotFound();
    }

    public function test_halaman_detail_menampilkan_tombol_cetak_jika_paket_mendukung(): void
    {
        [$user] = $this->makeUserWithTenant('owner');   // trial → punya print
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.detail', $sale->id))
            ->assertOk()
            ->assertSee('Cetak')
            ->assertSee(route('sales.receipt', $sale->id));
    }
}

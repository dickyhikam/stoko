<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptFooterTest extends TestCase
{
    use RefreshDatabase;

    private function createSale(int $userId): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-FT-' . uniqid(),
            'user_id'        => $userId,
            'subtotal_amount'=> 5000,
            'total_amount'   => 5000,
            'paid_amount'    => 5000,
            'change_amount'  => 0,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_name' => 'X',
            'purchase_price' => 1000,
            'selling_price' => 5000,
            'quantity' => 1,
            'subtotal' => 5000,
        ]);
        return $sale;
    }

    public function test_owner_dapat_simpan_pesan_bawah_struk(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.settings')
            ->set('receipt_footer', "Terima kasih sudah belanja\nJam buka 06:00 - 22:00")
            ->call('save')
            ->assertDispatched('toast')
            ->assertHasNoErrors();

        $this->assertSame(
            "Terima kasih sudah belanja\nJam buka 06:00 - 22:00",
            $tenant->fresh()->receipt_footer
        );
    }

    public function test_struk_menampilkan_custom_footer_jika_ada(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['receipt_footer' => 'Pesanan tidak bisa dikembalikan']);
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.receipt', $sale->id))
            ->assertOk()
            ->assertSee('Pesanan tidak bisa dikembalikan')
            ->assertDontSee('Sampai jumpa lagi');
    }

    public function test_struk_menampilkan_default_footer_jika_kosong(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id);

        $this->actingAs($user)
            ->get(route('sales.receipt', $sale->id))
            ->assertOk()
            ->assertSee('Terima kasih')
            ->assertSee('Sampai jumpa lagi');
    }

    public function test_footer_kosong_disimpan_null(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['receipt_footer' => 'Sesuatu']);

        Livewire::actingAs($user)
            ->test('more.settings')
            ->set('receipt_footer', '   ')
            ->call('save');

        $this->assertNull($tenant->fresh()->receipt_footer);
    }

    public function test_validasi_max_300_karakter(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.settings')
            ->set('receipt_footer', str_repeat('X', 301))
            ->call('save')
            ->assertHasErrors('receipt_footer');
    }
}

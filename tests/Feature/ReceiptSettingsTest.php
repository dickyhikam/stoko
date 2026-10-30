<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Atur isi struk: fitur berbayar `custom_receipt`, pesan bawah struk tetap untuk semua paket. */
class ReceiptSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function sale(int $userId, ?int $customerId = null): Sale
    {
        $sale = Sale::create([
            'invoice_number' => 'INV-STRUK-'.uniqid(),
            'user_id'        => $userId,
            'customer_id'    => $customerId,
            'total_amount'   => 7000,
            'paid_amount'    => 10000,
            'change_amount'  => 3000,
            'payment_method' => 'tunai',
        ]);
        SaleItem::create(['sale_id' => $sale->id, 'product_name' => 'Indomie', 'purchase_price' => 2500, 'selling_price' => 3500, 'quantity' => 2, 'subtotal' => 7000]);

        return $sale;
    }

    public function test_pengaturan_struk_dipakai_saat_cetak(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['address' => 'Jl. Melati 9', 'receipt_settings' => [
            'show_address' => false, 'show_item_count' => true, 'show_customer' => true,
            'header_note' => 'Sedia sembako lengkap', 'paper' => '80', 'qr_url' => 'https://instagram.com/tokoku', 'qr_label' => 'Ikuti kami',
        ]]);
        $customer = Customer::create(['name' => 'Bu Rina']);

        $this->actingAs($owner)->get(route('sales.receipt', $this->sale($owner->id, $customer->id)->id))->assertOk()
            ->assertSee('Sedia sembako lengkap')
            ->assertDontSee('Jl. Melati 9')
            ->assertSee('Jumlah barang')
            ->assertSee('Bu Rina')
            ->assertSee('size: 80mm auto', false)
            ->assertSee('<div class="qr"><svg', false)
            ->assertSee('Ikuti kami');
    }

    public function test_paket_gratis_tetap_struk_bawaan_tapi_pesan_bawah_tetap_berlaku(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null, 'address' => 'Jl. Melati 9', 'receipt_footer' => 'Buka tiap hari',
            'receipt_settings' => ['show_address' => false, 'header_note' => 'Sedia sembako lengkap', 'paper' => '80']]);

        $this->actingAs($owner)->get(route('sales.receipt', $this->sale($owner->id)->id))->assertOk()
            ->assertSee('Jl. Melati 9')
            ->assertDontSee('Sedia sembako lengkap')
            ->assertSee('size: 58mm auto', false)
            ->assertSee('Buka tiap hari');
    }

    public function test_owner_menyimpan_tampilan_struk(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.receipt')
            ->set('receipt.show_cashier', false)
            ->set('receipt.header_note', '  Promo Jumat  ')
            ->set('receipt.paper', '80')
            ->assertSee('Promo Jumat')            // pratinjau langsung ikut isi form
            ->call('save')
            ->assertHasNoErrors();

        $saved = $tenant->fresh()->receipt_settings;
        $this->assertFalse($saved['show_cashier']);
        $this->assertSame('Promo Jumat', $saved['header_note']);
        $this->assertSame('80', $saved['paper']);
    }

    public function test_validasi_tautan_qr_dan_ukuran_kertas(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.receipt')
            ->set('receipt.qr_url', 'bukan link')
            ->set('receipt.paper', '100')
            ->call('save')
            ->assertHasErrors(['receipt.qr_url', 'receipt.paper']);
    }

    public function test_paket_gratis_tidak_bisa_menyimpan_dan_halaman_kasir_ditolak(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);

        $this->actingAs($owner)->get(route('more.receipt'))->assertOk()->assertSee('Atur struk ada di paket berbayar');
        Livewire::actingAs($owner)->test('more.receipt')->call('save')->assertForbidden();

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get(route('more.receipt'))->assertForbidden();
    }
}

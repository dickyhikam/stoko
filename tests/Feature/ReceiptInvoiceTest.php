<?php

namespace Tests\Feature;

use App\Http\Controllers\ReceiptController;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Invoice rapi untuk pelanggan (bukan gaya struk thermal): dibuka di browser, lalu dibagikan
 * sebagai gambar / PDF atau dicetak. Gambar & PDF dibuat di browser dari halaman ini.
 */
class ReceiptInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function sale(array $attrs = []): Sale
    {
        $sale = Sale::create($attrs + ['invoice_number' => 'INV-20261208-0001', 'subtotal_amount' => 300000, 'total_amount' => 300000,
            'paid_amount' => 300000, 'change_amount' => 0, 'payment_method' => 'transfer', 'is_paid_off' => true]);
        SaleItem::create(['sale_id' => $sale->id, 'product_name' => 'Roasted Oolong Milk Tea 150ml', 'purchase_price' => 0,
            'selling_price' => 10000, 'quantity' => 30, 'subtotal' => 300000]);

        return $sale;
    }

    public function test_invoice_menampilkan_pelanggan_barang_dan_status_lunas(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Kedai Teh Senja');
        $customer = Customer::create(['name' => 'Biergita', 'phone' => '08123']);
        $sale = $this->sale(['customer_id' => $customer->id]);
        TenantContext::clear();

        $this->actingAs($owner)->get(route('sales.invoice', $sale->id))->assertOk()
            ->assertSee('Kedai Teh Senja')
            ->assertSee('Ditagihkan kepada')
            ->assertSee('Biergita')
            ->assertSee('INV-20261208-0001')
            ->assertSee('Roasted Oolong Milk Tea 150ml')
            ->assertSee('Rp10.000')
            ->assertSee('Rp300.000')
            ->assertSee('LUNAS')
            ->assertSee('Sisa tagihan')
            ->assertSee('Bagikan PDF')
            ->assertSee('invoice-INV-20261208-0001', false);

        // Detail transaksi punya tombol ke invoice
        $this->actingAs($owner)->get(route('sales.detail', $sale->id))->assertOk()
            ->assertSee(route('sales.invoice', $sale->id), false);
    }

    public function test_status_tagihan_mengikuti_pembayaran(): void
    {
        $this->makeUserWithTenant('owner');

        $hutang = $this->sale(['payment_method' => 'hutang', 'paid_amount' => 100000, 'debt_amount' => 200000, 'is_paid_off' => false]);
        $this->assertSame(['label' => 'BELUM LUNAS', 'tone' => 'amber', 'paid' => 100000, 'due' => 200000], ReceiptController::bill($hutang));

        $hutang->update(['is_paid_off' => true]);
        $bill = ReceiptController::bill($hutang->fresh());
        $this->assertStringStartsWith('LUNAS', $bill['label']);
        $this->assertSame([300000, 0], [$bill['paid'], $bill['due']]);

        $open = $this->sale(['invoice_number' => 'INV-OPEN', 'status' => Sale::STATUS_OPEN, 'payment_method' => 'belum', 'paid_amount' => 0, 'is_paid_off' => false]);
        $this->assertSame(['label' => 'BELUM DIBAYAR', 'tone' => 'amber', 'paid' => 0, 'due' => 300000], ReceiptController::bill($open));

        $void = $this->sale(['invoice_number' => 'INV-VOID', 'status' => Sale::STATUS_VOID]);
        $this->assertSame('DIBATALKAN', ReceiptController::bill($void)['label']);
    }

    public function test_invoice_usaha_lain_tidak_bisa_dibuka(): void
    {
        $this->makeUserWithTenant('owner');
        $sale = $this->sale();
        [$other] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        $this->actingAs($other)->get(route('sales.invoice', $sale->id))->assertNotFound();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\ReceiptText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class VoidSaleTest extends TestCase
{
    use RefreshDatabase;

    private function sale(int $stock = 10): array
    {
        $p = Product::create(['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => $stock, 'min_stock' => 0]);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 7000);
        return [$p, $sale];
    }

    public function test_owner_bisa_void_dengan_alasan_dan_stok_kembali(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        [$p, $sale] = $this->sale();
        $this->assertSame(8, $p->fresh()->stock);

        Livewire::actingAs($owner)->test('sales.detail', ['id' => $sale->id])
            ->set('voidReason', 'Salah input menu')
            ->call('void')
            ->assertHasNoErrors();

        $sale->refresh();
        $this->assertTrue($sale->isVoid());
        $this->assertSame('Salah input menu', $sale->void_reason);
        $this->assertSame($owner->id, $sale->voided_by);
        $this->assertNotNull($sale->voided_at);
        $this->assertSame(10, $p->fresh()->stock);
    }

    public function test_alasan_wajib_diisi(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        [, $sale] = $this->sale();

        Livewire::actingAs($owner)->test('sales.detail', ['id' => $sale->id])
            ->set('voidReason', '')
            ->call('void')
            ->assertHasErrors('voidReason');

        $this->assertFalse($sale->fresh()->isVoid());
    }

    public function test_kasir_tidak_bisa_void(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        [, $sale] = $this->sale();

        Livewire::actingAs($kasir)->test('sales.detail', ['id' => $sale->id])
            ->set('voidReason', 'coba-coba')
            ->call('void')
            ->assertForbidden();

        $this->assertFalse($sale->fresh()->isVoid());
    }

    public function test_void_dua_kali_ditolak_dan_stok_tidak_dobel(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        [$p, $sale] = $this->sale();
        $service = app(SaleService::class);

        $service->void($sale, 'Salah input', $owner);
        $this->expectException(\RuntimeException::class);
        try {
            $service->void($sale, 'Salah input lagi', $owner);
        } finally {
            $this->assertSame(10, $p->fresh()->stock);
        }
    }

    public function test_void_tidak_dihitung_di_laporan_tapi_tetap_di_riwayat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        [, $voided] = $this->sale();
        [, $kept] = $this->sale();
        app(SaleService::class)->void($voided, 'Pembeli batal', $owner);

        $this->actingAs($owner)->get('/laporan')
            ->assertOk()
            ->assertSee($voided->invoice_number)   // tetap terlihat
            ->assertSee('1 dibatalkan')
            ->assertSee('Rp 7.000');               // total hanya dari transaksi yang selesai

        $this->assertSame(7000, (int) Sale::completed()->sum('total_amount'));
    }

    public function test_void_transaksi_hutang_mengurangi_saldo_pelanggan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Gula', 'unit' => 'kg', 'purchase_price' => 1, 'selling_price' => 15000, 'stock' => 5, 'min_stock' => 0]);
        $c = Customer::create(['name' => 'Bu Tini']);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertSame(15000, (int) $c->fresh()->debt_balance);

        app(SaleService::class)->void($sale, 'Batal ambil', $owner);
        $this->assertSame(0, (int) $c->fresh()->debt_balance);
    }

    public function test_struk_whatsapp_berisi_item_dan_total(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        [, $sale] = $this->sale();

        $text = ReceiptText::make($sale->load('items.modifiers'), $tenant);
        $this->assertStringContainsString('2x Indomie', $text);
        $this->assertStringContainsString('Total: Rp 7.000', $text);
        $this->assertStringStartsWith('https://wa.me/?text=', ReceiptText::whatsappUrl($sale, $tenant));
    }
}

<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptImage;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Struk sebagai gambar untuk dibagikan ke WhatsApp (replica/fixes.md #6):
 * "tolong ditambah fitur save image / share image … untuk struk digital ke pelanggan".
 * Isinya diambil dari struk ESC/POS yang sama dengan struk cetak, jadi tidak ada dua versi.
 */
class ReceiptImageTest extends TestCase
{
    use RefreshDatabase;

    private function sale(): Sale
    {
        $sale = Sale::create(['invoice_number' => 'INV-IMG-1', 'subtotal_amount' => 18000, 'total_amount' => 18000, 'paid_amount' => 20000,
            'change_amount' => 2000, 'payment_method' => 'tunai']);
        SaleItem::create(['sale_id' => $sale->id, 'product_name' => 'Mie Ayam Bakso', 'purchase_price' => 0,
            'selling_price' => 18000, 'quantity' => 1, 'subtotal' => 18000]);

        return $sale;
    }

    public function test_perintah_escpos_diurai_jadi_baris_teks_dengan_gaya(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');
        $lines = ReceiptImage::lines(ReceiptEscPos::make($this->sale(), $tenant));

        $texts = array_column($lines, 'text');
        $this->assertContains('Warung Bu Sri', $texts);
        $title = $lines[array_search('Warung Bu Sri', $texts, true)];
        $this->assertSame(1, $title['align']);
        $this->assertTrue($title['bold']);
        $this->assertTrue($title['tall']);

        $total = collect($lines)->first(fn ($l) => str_starts_with($l['text'], 'TOTAL'));
        $this->assertTrue($total['bold']);
        $this->assertStringEndsWith('18.000', $total['text']);
        foreach ($texts as $t) {
            $this->assertDoesNotMatchRegularExpression('/[\x00-\x1F]/', $t);   // tidak ada sisa perintah printer
        }
    }

    public function test_unduh_struk_gambar_png(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $sale = $this->sale();
        TenantContext::clear();

        $res = $this->actingAs($owner)->get(route('sales.receipt.image', $sale->id))->assertOk();
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('struk-INV-IMG-1.png', (string) $res->headers->get('Content-Disposition'));
        [$w, $h] = getimagesizefromstring($res->getContent());
        $this->assertGreaterThan(500, $w);
        $this->assertGreaterThan($w, $h);   // struk memanjang ke bawah

        // Detail transaksi punya tombol bagikan gambar
        $this->actingAs($owner)->get(route('sales.detail', $sale->id))->assertOk()
            ->assertSee(route('sales.receipt.image', $sale->id), false)->assertSee('Bagikan gambar');
    }

    public function test_struk_usaha_lain_tidak_bisa_diambil(): void
    {
        $this->makeUserWithTenant('owner');
        $sale = $this->sale();
        [$other] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        $this->actingAs($other)->get(route('sales.receipt.image', $sale->id))->assertNotFound();
    }
}

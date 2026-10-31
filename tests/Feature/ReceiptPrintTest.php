<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\ReceiptEscPos;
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

    /** Baris teks struk ESC/POS tanpa perintah printer (ESC/GS), untuk dicek lebarnya. */
    private function escposLines(string $bytes): array
    {
        $text = preg_replace('/\x1D\(k.*?(?=\x1D\(k|\n|$)/s', '', $bytes);          // QR
        $text = preg_replace('/\x1B@|\x1B[aEd].|\x1D!.|\x1DV./s', '', $text);

        return array_filter(explode("\n", $text), fn ($l) => $l !== '');
    }

    public function test_struk_escpos_untuk_printer_bluetooth_mengikuti_lebar_kertas(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['name' => 'Warung Café Bu Sri yang namanya sangat panjang sekali', 'receipt_footer' => "Terima kasih\nSalam hangat — Bu Sri"]);
        $sale = $this->createSale($user->id, 2000);

        $bytes = ReceiptEscPos::make($sale, $tenant->fresh());
        $this->assertStringStartsWith("\x1B@", $bytes);
        $this->assertStringContainsString('Indomie', $bytes);
        $this->assertStringContainsString('Diskon', $bytes);
        $this->assertStringContainsString('Cafe', $bytes);                  // é → e (code page printer)
        $this->assertSame(1, preg_match('/^[\x00-\x7F]*$/', $bytes));     // ASCII saja
        foreach ($this->escposLines($bytes) as $line) {
            $this->assertLessThanOrEqual(32, strlen($line), $line);
        }

        $tenant->update(['receipt_settings' => ['paper' => '80', 'qr_url' => 'https://instagram.com/busri']]);
        $bytes = ReceiptEscPos::make($sale, $tenant->fresh());
        $this->assertStringContainsString("\x1D(k", $bytes);                // QR bawaan printer
        $this->assertStringEndsWith("\x1DV\x01", $bytes);                 // potong kertas 80 mm
        $this->assertTrue(collect($this->escposLines($bytes))->contains(fn ($l) => strlen($l) === 48));
    }

    public function test_tombol_cetak_membawa_struk_escpos(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $sale = $this->createSale($user->id);
        $b64 = ReceiptEscPos::base64($sale, $tenant);

        $this->actingAs($user)->get(route('sales.detail', $sale->id))->assertOk()
            ->assertSee('data-escpos="'.$b64.'"', false);
        $this->actingAs($user)->get(route('sales.receipt', $sale->id))->assertOk()
            ->assertSee('Printer Bluetooth')
            ->assertSee($b64, false);
    }
}

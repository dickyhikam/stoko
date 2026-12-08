<?php

namespace Tests\Feature;

use App\Support\ReceiptEscPos;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Cetak tes" di Tampilan Struk (replica/fixes.md #6): keluhan printer pesaing (tidak konek, hanya logo yang keluar).
 * Struk uji memperlihatkan lebar kolom, huruf tebal/besar, dan perataan, supaya salah setel kelihatan sebelum jualan.
 */
class PrinterTestPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_struk_uji_mengikuti_lebar_kertas(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sri');

        $tenant->forceFill(['receipt_settings' => ['paper' => '58']])->save();
        $small = ReceiptEscPos::testPage($tenant->fresh());
        $this->assertStringContainsString('TES PRINTER', $small);
        $this->assertStringContainsString('Warung Bu Sri', $small);
        $this->assertStringContainsString('58 mm (32 kolom)', $small);
        $this->assertStringContainsString(substr(str_repeat('1234567890', 4), 0, 32)."\n", $small);
        $this->assertStringNotContainsString("\x1DV\x01", $small);   // 58 mm: tanpa potong kertas

        $tenant->forceFill(['receipt_settings' => ['paper' => '80']])->save();
        $wide = ReceiptEscPos::testPage($tenant->fresh());
        $this->assertStringContainsString('80 mm (48 kolom)', $wide);
        $this->assertStringContainsString(substr(str_repeat('1234567890', 5), 0, 48)."\n", $wide);
        $this->assertStringContainsString("\x1DV\x01", $wide);
    }

    public function test_tombol_cetak_tes_di_halaman_tampilan_struk(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        $this->actingAs($owner)->get(route('more.receipt'))->assertOk()
            ->assertSee('Cetak tes')
            ->assertSee(ReceiptEscPos::testBase64($tenant->fresh()), false)
            ->assertSee('Struk keluar kosong');
    }
}

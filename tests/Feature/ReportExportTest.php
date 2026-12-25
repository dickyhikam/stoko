<?php

namespace Tests\Feature;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

/** Laporan penjualan: unduh Excel & halaman cetak (simpan PDF). */
class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private function sale(string $invoice, int $total, array $attrs = []): Sale
    {
        $sale = Sale::create($attrs + [
            'invoice_number' => $invoice, 'subtotal_amount' => $total, 'total_amount' => $total,
            'paid_amount' => $total, 'change_amount' => 0, 'payment_method' => 'tunai',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id, 'product_name' => 'Kopi Susu', 'purchase_price' => 4000,
            'selling_price' => $total, 'quantity' => 1, 'subtotal' => $total,
        ]);

        return $sale;
    }

    /** @return array<string, string>  nama file di dalam xlsx => isi */
    private function xlsx($response): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $files[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }

        return $files;
    }

    public function test_unduh_excel_berisi_ringkasan_transaksi_dan_rincian(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Kedai Senja');
        $this->sale('INV-A', 15000);
        $this->sale('INV-B', 25000, ['payment_method' => 'qris']);
        $this->sale('INV-VOID', 9000, ['status' => Sale::STATUS_VOID, 'void_reason' => 'Salah input']);
        $this->sale('INV-OPEN', 7000, ['status' => Sale::STATUS_OPEN, 'payment_method' => 'belum']);

        $res = $this->actingAs($owner)->get(route('reports.excel', ['period' => 'today']))->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('penjualan-kedai-senja-'.now()->format('Ymd').'.xlsx', $res->headers->get('Content-Disposition'));

        $files = $this->xlsx($res);
        $this->assertStringContainsString('<sheet name="Ringkasan"', $files['xl/workbook.xml']);
        $this->assertStringContainsString('<sheet name="Rincian barang"', $files['xl/workbook.xml']);
        $summary = $files['xl/worksheets/sheet1.xml'];
        $this->assertStringContainsString('<v>40000</v>', $summary);       // total = 15.000 + 25.000 (void & belum bayar tidak dihitung)
        $this->assertStringContainsString('QRIS', $summary);
        $sales = $files['xl/worksheets/sheet2.xml'];
        $this->assertStringContainsString('INV-A', $sales);
        $this->assertStringContainsString('Salah input', $sales);          // void tetap tercatat dengan alasannya
        $this->assertStringNotContainsString('INV-OPEN', $sales);
        $this->assertStringContainsString('Kopi Susu', $files['xl/worksheets/sheet3.xml']);
    }

    public function test_cetak_laporan_dan_rentang_tanggal_sendiri(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->sale('INV-LAMA', 12000)->forceFill(['created_at' => now()->subDays(10), 'paid_at' => now()->subDays(10)])->save();
        $this->sale('INV-BARU', 8000);

        $this->actingAs($owner)->get(route('reports.print', ['period' => 'custom', 'from' => now()->subDays(12)->toDateString(), 'to' => now()->subDays(8)->toDateString()]))
            ->assertOk()
            ->assertSee('INV-LAMA')
            ->assertDontSee('INV-BARU')
            ->assertSee('Rp 12.000');

        $this->get(route('reports.print', ['period' => 'custom', 'from' => '31-12-2026']))->assertSessionHasErrors('from');
    }

    public function test_kasir_tidak_bisa_unduh_dan_paket_gratis_dibatasi_riwayat(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-lap@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $this->actingAs($kasir)->get(route('reports.excel'))->assertForbidden();

        TenantContext::set($tenant, 'owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active']);
        $this->sale('INV-TUA', 5000)->forceFill(['created_at' => now()->subDays(45), 'paid_at' => now()->subDays(45)])->save();
        TenantContext::clear();

        $this->actingAs($owner)->get(route('reports.print', ['period' => 'custom', 'from' => now()->subDays(60)->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()
            ->assertDontSee('INV-TUA')
            ->assertSee('Paket Gratis: hanya transaksi mulai');
    }

    public function test_paket_gratis_tetap_bisa_unduh_excel_riwayat_lama(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        $this->sale('INV-TUA', 5000)->forceFill(['created_at' => now()->subDays(45), 'paid_at' => now()->subDays(45)])->save();
        TenantContext::clear();

        // Data mentah milik warung tidak dikunci: layar laporan dibatasi, unduhan tidak
        $files = $this->xlsx($this->actingAs($owner)->get(route('reports.excel', [
            'period' => 'custom', 'from' => now()->subDays(60)->toDateString(), 'to' => now()->toDateString(),
        ]))->assertOk());
        $this->assertStringContainsString('INV-TUA', $files['xl/worksheets/sheet2.xml']);
        $this->assertStringNotContainsString('Paket Gratis: hanya', $files['xl/worksheets/sheet1.xml']);
    }

    public function test_usaha_yang_paketnya_habis_tetap_bisa_unduh_data_penjualan(): void
    {
        // Usaha pertama turun ke Gratis saat habis; usaha kedua milik pemilik yang sama terkunci
        [$owner] = $this->makeUserWithTenant('owner', 'Kedai Pertama');
        $tenant = Tenant::create(['name' => 'Kedai Kedua', 'slug' => 'kedai-kedua-'.uniqid(), 'owner_user_id' => $owner->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay()]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $owner->forceFill(['current_tenant_id' => $tenant->id])->save();
        TenantContext::set($tenant, 'owner');
        $this->sale('INV-ARSIP', 7000)->forceFill(['created_at' => now()->subDays(200), 'paid_at' => now()->subDays(200)])->save();
        $kasir = User::create(['name' => 'Kasir', 'email' => 'kasir-arsip@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        TenantContext::clear();

        $this->actingAs($owner)->get(route('reports'))->assertRedirect(route('billing.expired'));
        $this->actingAs($owner)->get(route('billing.expired'))->assertOk()->assertSee('Unduh data penjualan');

        $res = $this->actingAs($owner)->get(route('billing.export'))->assertOk();
        $this->assertStringContainsString('INV-ARSIP', $this->xlsx($res)['xl/worksheets/sheet2.xml']);

        $this->actingAs($kasir)->get(route('billing.export'))->assertForbidden();

        $tenant->forceFill(['subscription_status' => Tenant::SUSPENDED])->save();
        $this->actingAs($owner)->get(route('billing.export'))->assertForbidden();
    }
}

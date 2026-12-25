<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/** QC ekspor: isi Excel aman (OK), dan ukuran memori arsip 12 bulan. */
class EksporQcTest extends TestCase
{
    use RefreshDatabase;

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

    /** OK: nama berisi rumus & karakter XML tetap teks, XML sah, angka berupa angka. */
    public function test_ok_excel_aman_dari_rumus_dan_xml(): void
    {
        [$owner] = $this->makeUserWithTenant('owner', 'Toko <A&B> "C"');
        $s = Sale::create(['invoice_number' => 'INV-1', 'subtotal_amount' => 5000, 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai',
            'customer_label' => '=HYPERLINK("http://x","klik")', 'status' => 'void', 'void_reason' => "+1+1 <b>&amp;</b> \x01 'x'"]);
        $s2 = Sale::create(['invoice_number' => 'INV-2', 'subtotal_amount' => 5000, 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai']);
        SaleItem::create(['sale_id' => $s2->id, 'product_name' => '=1+2 @SUM(A1) <x> & "q"', 'purchase_price' => 1000, 'selling_price' => 5000, 'quantity' => 1, 'subtotal' => 5000, 'note' => '-cmd|x']);

        $files = $this->xlsx($this->actingAs($owner)->get(route('reports.excel', ['period' => 'today']))->assertOk());
        foreach ($files as $name => $xml) {
            if (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) {
                $this->assertNotFalse(@simplexml_load_string($xml), $name.' bukan XML sah');
            }
        }
        $all = implode('', $files);
        $this->assertStringNotContainsString('<f>', $all);                      // tidak ada sel rumus
        $this->assertStringContainsString('t="inlineStr"', $files['xl/worksheets/sheet3.xml']);
        $this->assertStringContainsString('<v>5000</v>', $files['xl/worksheets/sheet2.xml']);
    }

    /** #7 Ukur memori & waktu arsip 12 bulan. Mencetak angka; tidak gagal. */
    public function test_07_ukur_memori_arsip(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $n = (int) (getenv('QC_SALES') ?: 8000);
        $tid = $tenant->id;
        $start = now()->subDays(300)->startOfDay();
        $sales = [];
        $items = [];
        for ($i = 1; $i <= $n; $i++) {
            $at = $start->copy()->addMinutes((int) ($i * 300 * 1440 / $n))->toDateTimeString();
            $sales[] = ['id' => $i, 'tenant_id' => $tid, 'invoice_number' => 'INV-'.$i, 'user_id' => $owner->id, 'subtotal_amount' => 30000, 'discount_amount' => 0, 'total_amount' => 30000,
                'paid_amount' => 30000, 'change_amount' => 0, 'payment_method' => 'tunai', 'status' => 'completed', 'source' => 'cashier', 'created_at' => $at, 'updated_at' => $at];
            for ($k = 0; $k < 3; $k++) {
                $items[] = ['sale_id' => $i, 'product_name' => 'Menu '.$k, 'purchase_price' => 6000, 'selling_price' => 10000, 'quantity' => 1, 'subtotal' => 10000];
            }
            if ($i % 200 === 0) {
                DB::table('sales')->insert($sales);
                DB::table('sale_items')->insert($items);
                $sales = $items = [];
            }
        }
        if ($sales) {
            DB::table('sales')->insert($sales);
            DB::table('sale_items')->insert($items);
        }
        gc_collect_cycles();
        if (function_exists('memory_reset_peak_usage')) {
            memory_reset_peak_usage();
        }
        $base = memory_get_usage();
        $t = microtime(true);
        $res = $this->actingAs($owner)->get(route('billing.export'))->assertOk();
        $peak = (memory_get_peak_usage() - $base) / 1048576;
        $size = filesize($res->baseResponse->getFile()->getPathname()) / 1048576;
        fwrite(STDERR, sprintf("\n[QC #7] %d transaksi (x3 baris): tambahan memori puncak %.0f MB, waktu %.1f dtk, berkas %.1f MB, memory_limit=%s\n",
            $n, $peak, microtime(true) - $t, $size, ini_get('memory_limit')));

        TenantContext::set($tenant, 'owner');
        gc_collect_cycles();
        if (function_exists('memory_reset_peak_usage')) {
            memory_reset_peak_usage();
        }
        $base = memory_get_usage();
        $t = microtime(true);
        $this->actingAs($owner)->get(route('reports.print', ['period' => 'custom', 'from' => now()->subDays(300)->toDateString(), 'to' => now()->toDateString()]))->assertOk();
        fwrite(STDERR, sprintf("[QC #7] cetak A4 periode sama: tambahan memori puncak %.0f MB, waktu %.1f dtk\n", (memory_get_peak_usage() - $base) / 1048576, microtime(true) - $t));
        $this->assertTrue(true);
    }
}

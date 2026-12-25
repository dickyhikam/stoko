<?php

namespace Tests\Qc\BarangStok;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Probe: request "Import N Barang" seperti yang dikirim browser (JSON + Content-Length), untuk batas payload Livewire 1 MB. */
class ProbeDTest extends TestCase
{
    use RefreshDatabase;

    private function csv(int $n): string
    {
        $csv = "Nama,Barcode,Satuan,Harga beli,Harga jual,Stok,Stok minimum,Kategori\n";
        for ($i = 1; $i <= $n; $i++) {
            $csv .= sprintf("Barang Contoh Nomor %05d,899%010d,pcs,2500,3500,50,10,Makanan\n", $i, $i);
        }

        return $csv;
    }

    public function test_commit_lewat_http_seperti_browser(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        foreach ([1000, 4000, 4500, 5000] as $n) {
            Product::query()->delete();
            $c = Livewire::actingAs($user)->test('products.import')->set('file', $this->fakeUpload($this->csv($n)));
            $payload = ['components' => [[
                'snapshot' => json_encode($c->snapshot),
                'updates'  => (object) [],
                'calls'    => [['path' => '', 'method' => 'commit', 'params' => []]],
            ]]];
            $bytes = strlen(json_encode($payload));
            $res = $this->actingAs($user)->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), $payload);
            fwrite(STDERR, sprintf("\n[HTTP] %d baris: body %.0f KB → HTTP %d, produk tersimpan=%d %s\n", $n, $bytes / 1024, $res->getStatusCode(), Product::count(),
                $res->getStatusCode() >= 400 ? '| '.mb_substr((string) ($res->exception?->getMessage() ?? $res->getContent()), 0, 160) : ''));
            app('livewire')->flushState();
        }
        $this->assertTrue(true);
    }
}

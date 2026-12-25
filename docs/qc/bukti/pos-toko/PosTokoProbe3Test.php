<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC kasir toko — probe 3: form tambah barang cepat dengan kolom angka kosong,
 * pesan galat SQL mentah di toast kasir, catatan diskon tanpa batas panjang.
 * Tiap test MENCETAK apa yang terjadi (fwrite STDERR).
 */
class PosTokoProbe3Test extends TestCase
{
    use RefreshDatabase;

    private function product(int $price = 10000, int $stock = 10, int $buy = 8000, string $name = 'Gula 1kg'): Product
    {
        return Product::create(['name' => $name, 'unit' => 'pcs', 'purchase_price' => $buy, 'selling_price' => $price, 'stock' => $stock, 'min_stock' => 0]);
    }

    private function toasts($component): array
    {
        return collect(data_get($component->effects, 'dispatches', []))
            ->where('name', 'toast')->map(fn ($d) => $d['params']['message'] ?? null)->values()->all();
    }

    /** Kolom angka dikosongkan (input type=number mengirim '') — harus pesan validasi biasa, bukan galat 500. */
    public function test_tambah_barang_cepat_kolom_angka_dikosongkan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        $c = Livewire::actingAs($owner)->test('sales.pos')
            ->call('openQuickAdd', '8991234567890')
            ->set('newName', 'Indomie Goreng')
            ->set('newPrice', '')
            ->set('newStock', '')
            ->call('saveQuickAdd');

        $errors = $c->errors()->toArray();
        fwrite(STDERR, "\n[quick-add] kolom kosong → errors = ".json_encode($errors, JSON_UNESCAPED_UNICODE).' | products = '.Product::count());
        $c->assertHasErrors(['newPrice']);   // Stok awal yang dikosongkan kembali ke 1 di harness test (tiap set = permintaan terpisah)
        $this->assertSame(0, Product::count());

        // Harga beli dikosongkan (opsional) → tersimpan 0
        $c->set('newPrice', 3500)->set('newStock', 5)->set('newPurchase', '')->call('saveQuickAdd');
        $p = Product::first();
        fwrite(STDERR, "\n[quick-add] setelah diisi → toast = ".json_encode($this->toasts($c), JSON_UNESCAPED_UNICODE)
            .' | produk = '.json_encode($p?->only(['name', 'barcode', 'selling_price', 'purchase_price', 'stock', 'unit']))
            .' | keranjang = '.count($c->get('cart'))." baris\n");
        $c->assertHasNoErrors();
        $this->assertNotNull($p);
        $this->assertSame(0, (int) $p->purchase_price);
        $this->assertCount(1, $c->get('cart'));
    }

    /**
     * Kalau nomor invoice bentrok 3x berturut-turut, pengecualian database (turunan RuntimeException)
     * ditangkap `catch (\RuntimeException)` di kasir dan pesannya (SQL mentah) ditampilkan sebagai toast.
     * Bentrokan dibuat-buat di sini (transaksi hari ini digeser tanggalnya) hanya untuk memperlihatkan pesannya.
     */
    public function test_galat_database_tampil_mentah_di_toast_kasir(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product(10000);

        // Transaksi pertama hari ini → INV-...-0001, lalu created_at digeser ke kemarin (hitungan hari ini kembali 0)
        $first = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['payment_method' => 'tunai']);
        DB::table('sales')->where('id', $first->id)->update(['created_at' => now()->subDay()]);

        $c = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id)->set('paid', 10000)->call('save');
        $toast = $this->toasts($c)[0] ?? '';
        fwrite(STDERR, "\n[sql-toast] invoice pertama = {$first->invoice_number} | toast (".mb_strlen($toast).' huruf) = '.mb_substr($toast, 0, 230)."…\n");

        $this->assertSame(1, Sale::count());
        $this->assertStringContainsString('SQLSTATE', $toast);
    }

    /**
     * Catatan diskon tidak dibatasi panjangnya di layar maupun di server; kolomnya VARCHAR(255).
     * SQLite: tersimpan 300 huruf. MySQL (strict): galat "Data too long" → toast SQL mentah.
     */
    public function test_catatan_diskon_300_huruf_tidak_dipotong(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product(10000);

        $c = Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('discount', 1000)
            ->set('discountNote', str_repeat('a', 300))
            ->set('paid', 9000)
            ->call('save');

        $sale = Sale::first();
        $toast = $this->toasts($c)[0] ?? '';
        fwrite(STDERR, "\n[catatan-diskon] driver = ".DB::getDriverName()
            .' | tersimpan = '.($sale ? mb_strlen((string) $sale->discount_note).' huruf' : 'TIDAK')
            .' | toast = '.mb_substr($toast, 0, 160)."\n");

        // Lulus di dua database: SQLite menyimpan 300 huruf utuh; MySQL strict menolak dengan pesan SQL di toast.
        $this->assertTrue(
            ($sale && mb_strlen((string) $sale->discount_note) === 300) || str_contains($toast, 'SQLSTATE'),
            'Catatan diskon ternyata dipotong/divalidasi di aplikasi'
        );
    }
}

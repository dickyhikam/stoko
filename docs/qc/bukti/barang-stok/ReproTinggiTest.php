<?php

namespace Tests\Qc\BarangStok;

use App\Models\ActivityLog;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Repro temuan Tinggi (#1 dan #2). Setiap assert menulis perilaku yang SALAH saat ini:
 * test LULUS = bug masih ada. Kalau sudah diperbaiki, test ini gagal dan tinggal dibalik jadi test regresi.
 */
class ReproTinggiTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 2000, 'stock' => 10, 'min_stock' => 0]);
    }

    /** #1 — opname langsung diposting, tetapi ada penjualan di antara hitung dan posting. */
    public function test_bug1_opname_menimpa_penjualan_yang_terjadi_selama_menghitung(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $gula = $this->product('Gula');                                                     // sistem 10

        $opname = Livewire::actingAs($user)->test('opname.create')->call('addProduct', $gula->id);   // tercatat "Sistem: 10"
        $opname->call('setActual', 0, 9);                                                   // di rak ada 9 → hilang 1

        Product::whereKey($gula->id)->decrement('stock', 2);                                // kasir menjual 2 → sistem 8, rak 7

        $opname->call('save', 'post');

        $this->assertSame(9, $gula->fresh()->stock, 'Stok seharusnya 7 (8 dikurangi 1 yang hilang). Saat ini jadi 9: dua penjualan tadi kembali ke stok.');
        $this->assertSame(-1, (int) StockMovement::where('type', 'adjust')->value('quantity'), 'Riwayat mencatat -1 padahal stok nyatanya naik dari 8 ke 9.');
    }

    /** #1 — draft opname diposting beberapa hari kemudian. */
    public function test_bug1_draft_opname_diposting_belakangan_memakai_hitungan_lama(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $gula = $this->product('Gula');                                                     // sistem 10
        $kopi = $this->product('Kopi');                                                     // sistem 10

        Livewire::actingAs($user)->test('opname.create')
            ->call('addProduct', $gula->id)->call('addProduct', $kopi->id)
            ->call('setActual', 0, 9)                                                       // Gula fisik 9 (hilang 1), Kopi cocok
            ->call('save', 'draft');

        Product::whereKey($gula->id)->decrement('stock', 5);                                // beberapa hari: Gula terjual 5 → sistem 5, rak 4

        Livewire::actingAs($user)->test('opname.show', ['id' => StockOpname::firstOrFail()->id])->call('post');

        $this->assertSame(9, $gula->fresh()->stock, 'Stok Gula seharusnya 4. Saat ini kembali jadi 9 (angka hitungan lama).');
    }

    /** #2 — form Ubah Barang dibuka, lalu ada penjualan, lalu form disimpan. */
    public function test_bug2_simpan_form_ubah_barang_mengembalikan_stok_lama(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $indomie = $this->product('Indomie');                                               // stok 10

        $form = Livewire::actingAs($user)->test('products.form', ['id' => $indomie->id]);   // form terbuka saat stok 10
        Product::whereKey($indomie->id)->decrement('stock', 2);                             // kasir menjual 2 → stok 8

        $form->set('selling_price', 2500)->call('save')->assertHasNoErrors();               // owner hanya mengganti harga

        $this->assertSame(2500, $indomie->fresh()->selling_price);
        $this->assertSame(10, $indomie->fresh()->stock, 'Stok seharusnya tetap 8. Saat ini kembali jadi 10.');
        $this->assertSame(0, StockMovement::count(), 'Kenaikan stok 8 → 10 itu juga tidak tercatat di Riwayat Stok.');
    }

    /** #2 — stok diganti lewat form: tidak ada jejak sama sekali. */
    public function test_bug2_ganti_stok_lewat_form_tidak_tercatat_di_riwayat(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $indomie = $this->product('Indomie');                                               // stok 10

        Livewire::actingAs($user)->test('products.form', ['id' => $indomie->id])->set('stock', 3)->call('save')->assertHasNoErrors();

        $this->assertSame(3, $indomie->fresh()->stock);
        $this->assertSame(0, StockMovement::count(), 'Seharusnya ada 1 baris Riwayat Stok (10 → 3). Saat ini 0.');
        $this->assertSame(0, ActivityLog::where('action', 'stock.changed')->count(), 'Catatan Perubahan juga tidak mencatatnya.');

        // Stok awal barang baru juga tanpa jejak
        Livewire::actingAs($user)->test('products.form')->set('name', 'Barang Baru')->set('selling_price', 1000)->set('stock', 40)->call('save')->assertHasNoErrors();
        $this->assertSame(40, Product::where('name', 'Barang Baru')->value('stock'));
        $this->assertSame(0, StockMovement::count(), 'Stok awal 40 tidak punya baris Riwayat Stok.');
    }
}

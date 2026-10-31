<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductVisual;
use App\Services\VisualMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class VisualRecognitionTest extends TestCase
{
    use RefreshDatabase;

    /** Vektor 256-dim: sumbu utama $axis + sedikit noise, base64 float32 seperti dari browser. */
    private function vec(int $axis, float $noise = 0.05, int $dim = 256): string
    {
        mt_srand($axis * 7919 + (int) ($noise * 1000));
        $v = [];
        for ($i = 0; $i < $dim; $i++) {
            $v[] = ($i === $axis ? 1.0 : 0.0) + (mt_rand() / mt_getrandmax() - 0.5) * $noise;
        }
        return base64_encode(pack('g*', ...$v));
    }

    private function product(string $name, array $attrs = []): Product
    {
        return Product::create($attrs + ['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 4000, 'stock' => 20, 'min_stock' => 0]);
    }

    public function test_ajari_kamera_lalu_kasir_mengenali_barang_yang_benar(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $aqua = $this->product('Aqua 600ml');
        $indomie = $this->product('Indomie Goreng');

        Livewire::actingAs($owner)->test('products.index')
            ->call('saveVisuals', $aqua->id, [$this->vec(3), $this->vec(3, 0.08)])
            ->call('saveVisuals', $indomie->id, [$this->vec(40), $this->vec(40, 0.08)]);
        $this->assertSame(4, ProductVisual::count());

        $pos = Livewire::actingAs($owner)->test('sales.pos');
        $r = $pos->instance()->recognize($this->vec(3, 0.12));

        $this->assertSame($aqua->id, $r['matches'][0]['product_id']);
        $this->assertGreaterThan(0.8, $r['matches'][0]['score']);
        $this->assertNotContains($indomie->id, array_column($r['matches'], 'product_id'));
    }

    public function test_pilih_tebakan_masuk_keranjang_dan_barang_sama_menambah_jumlah(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $aqua = $this->product('Aqua 600ml');
        app(VisualMatcher::class)->store($aqua, [VisualMatcher::decode($this->vec(3))], 'teach');

        $pos = Livewire::actingAs($kasir)->test('sales.pos')
            ->call('pickVisual', $aqua->id, $this->vec(3, 0.1))
            ->call('pickVisual', $aqua->id, $this->vec(3, 0.11));

        $this->assertCount(1, $pos->get('cart'));
        $this->assertSame(2, $pos->get('cart')[0]['qty']);
        // Konfirmasi kasir ikut jadi sidik jari (makin dipakai makin pintar)
        $this->assertSame(2, ProductVisual::where('source', 'confirm')->count());
    }

    public function test_tidak_dikenali_jika_tidak_mirip_dan_penanda_belum_ada_data(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $pos = Livewire::actingAs($owner)->test('sales.pos');
        $this->assertTrue($pos->instance()->recognize($this->vec(3))['empty']);

        $aqua = $this->product('Aqua 600ml');
        app(VisualMatcher::class)->store($aqua, [VisualMatcher::decode($this->vec(3))], 'teach');
        $r = $pos->instance()->recognize($this->vec(120));
        $this->assertSame([], $r['matches']);
        $this->assertArrayNotHasKey('empty', $r);
    }

    public function test_sidik_jari_toko_lain_tidak_ikut_dicocokkan(): void
    {
        [, $tokoLain] = $this->makeUserWithTenant('owner', 'Toko Lain');
        $punyaLain = $this->product('Aqua Toko Lain');
        app(VisualMatcher::class)->store($punyaLain, [VisualMatcher::decode($this->vec(3))], 'teach');

        [$owner] = $this->makeUserWithTenant('owner', 'Toko Saya');
        $mine = $this->product('Barang Saya');
        app(VisualMatcher::class)->store($mine, [VisualMatcher::decode($this->vec(90))], 'teach');

        $r = Livewire::actingAs($owner)->test('sales.pos')->instance()->recognize($this->vec(3));
        $this->assertSame([], $r['matches']);

        // Tidak bisa mengajari barang toko lain (findOrFail terbatas ke toko aktif)
        $this->assertThrows(
            fn () => Livewire::actingAs($owner)->test('products.index')->call('saveVisuals', $punyaLain->id, [$this->vec(5)]),
            \Illuminate\Database\Eloquent\ModelNotFoundException::class,
        );
        $this->assertSame(0, ProductVisual::withoutGlobalScopes()->where('product_id', $punyaLain->id)->where('dim', 256)->where('id', '>', 1)->count());
    }

    public function test_barang_nonaktif_tidak_ditebak_dan_tidak_bisa_dipilih(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product('Barang Lama', ['is_active' => false]);
        app(VisualMatcher::class)->store($p, [VisualMatcher::decode($this->vec(3))], 'teach');

        $pos = Livewire::actingAs($owner)->test('sales.pos');
        $this->assertSame([], $pos->instance()->recognize($this->vec(3))['matches']);
        $this->assertSame('unknown', $pos->instance()->pickVisual($p->id)['status']);
        $this->assertCount(0, $pos->get('cart'));
    }

    public function test_data_kamera_tidak_valid_ditolak(): void
    {
        foreach (['bukan-base64!!', base64_encode('abc'), base64_encode(pack('g*', ...array_fill(0, 256, 0.0))),
                  base64_encode(pack('g*', ...array_fill(0, 4000, 1.0))), base64_encode(pack('g*', NAN, ...array_fill(0, 255, 1.0)))] as $bad) {
            try {
                VisualMatcher::decode($bad);
                $this->fail('Seharusnya ditolak');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_jumlah_sidik_jari_per_barang_dibatasi(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product('Aqua 600ml');
        $c = Livewire::actingAs($owner)->test('products.index');
        foreach (range(1, 3) as $round) {
            $c->call('saveVisuals', $p->id, array_map(fn ($i) => $this->vec(3, 0.01 * ($i + $round)), range(1, 8)));
        }
        $this->assertSame(VisualMatcher::PER_PRODUCT, ProductVisual::where('product_id', $p->id)->count());

        // Terlalu banyak foto sekaligus ditolak (komponen baru: respons abort bukan snapshot)
        Livewire::actingAs($owner)->test('products.index')
            ->call('saveVisuals', $p->id, array_fill(0, VisualMatcher::TEACH_MAX + 1, $this->vec(3)))
            ->assertStatus(422);
        $this->assertSame(VisualMatcher::PER_PRODUCT, ProductVisual::where('product_id', $p->id)->count());
        Livewire::actingAs($owner)->test('products.index')->call('clearVisuals', $p->id);
        $this->assertSame(0, ProductVisual::count());
    }

    public function test_kasir_tidak_bisa_mengajari_kamera(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/barang')->assertForbidden();
    }

    public function test_warung_tidak_punya_ajari_kamera(): void
    {
        // Kasir warung memakai tombol menu, tidak ada mode kenali barang dari kamera
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $mie = $this->product('Mie Ayam', ['track_stock' => false]);

        $this->actingAs($owner)->get(route('products'))->assertOk()
            ->assertSee('Mie Ayam')
            ->assertDontSee('aria-label="Ajari kamera"', false);

        Livewire::actingAs($owner)->test('products.index')
            ->call('saveVisuals', $mie->id, [$this->vec(3)])
            ->assertForbidden();
        $this->assertSame(0, ProductVisual::count());
    }
}

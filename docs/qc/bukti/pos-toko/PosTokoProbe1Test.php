<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC kasir toko — probe 1: keranjang basi, poin, toggle hutang, riwayat void, detail.
 * Tiap test MENCETAK apa yang terjadi (fwrite STDERR) dan meng-assert perilaku yang sekarang terjadi,
 * jadi "lulus" = bug masih ada.
 */
class PosTokoProbe1Test extends TestCase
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

    /** Harga barang naik setelah masuk keranjang: layar bilang cukup, server menolak "Bayar belum cukup". */
    public function test_harga_naik_setelah_masuk_keranjang_tunai(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product(10000);

        $c = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id);
        $p->update(['selling_price' => 12000]);            // owner mengubah harga di HP lain

        $c->set('paid', 10000);                             // "Uang pas" menurut layar
        fwrite(STDERR, "\n[stale-naik] total di layar = ".$c->get('total').', paid = '.$c->get('paid').', change = '.$c->get('change'));
        $c->call('save');
        fwrite(STDERR, "\n[stale-naik] toast = ".json_encode($this->toasts($c)).' | showSuccess = '.json_encode($c->get('showSuccess')).' | sales = '.Sale::count());
        fwrite(STDERR, "\n[stale-naik] harga di keranjang sesudah gagal = ".$c->get('cart')[0]['price'].' (DB = '.$p->fresh()->selling_price.")\n");

        $this->assertSame(0, Sale::count());
        $this->assertSame(10000, $c->get('total'));                  // layar tetap menampilkan total lama
        $this->assertSame(10000, $c->get('cart')[0]['price']);       // keranjang tidak diperbarui
        $this->assertContains('Bayar belum cukup', $this->toasts($c));

        // Poll 30 detik (render ulang) juga tidak memperbarui harga keranjang
        $c->call('$refresh');
        $this->assertSame(10000, $c->get('cart')[0]['price']);
        // Scan / tap ulang barang yang sama juga tidak memperbarui harga barisnya
        $c->call('addToCart', $p->id);
        fwrite(STDERR, '[stale-naik] setelah tap ulang: price = '.$c->get('cart')[0]['price'].', qty = '.$c->get('cart')[0]['qty']."\n");
        $this->assertSame(10000, $c->get('cart')[0]['price']);
    }

    /** Sama, tapi non-tunai (QRIS): kasir tidak punya kolom uang untuk "membetulkan". */
    public function test_harga_naik_setelah_masuk_keranjang_qris(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('kasir');   // QRIS aktif secara bawaan (PaymentMethods::DEFAULTS)
        $p = $this->product(10000);

        $c = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id)->set('method', 'qris');
        $p->update(['selling_price' => 12000]);
        $c->call('save');
        fwrite(STDERR, "\n[stale-qris] toast = ".json_encode($this->toasts($c)).' | sales = '.Sale::count()."\n");
        $this->assertSame(0, Sale::count());
    }

    /** Harga turun: transaksi tersimpan dengan total baru; kembalian yang dicatat ≠ yang dihitung kasir di layar. */
    public function test_harga_turun_setelah_masuk_keranjang(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product(12000);

        $c = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id);
        $p->update(['selling_price' => 10000]);
        $c->set('paid', 12000);
        fwrite(STDERR, "\n[stale-turun] sebelum simpan: total layar = ".$c->get('total').', kembalian layar = '.$c->get('change'));
        $c->call('save');
        $sale = Sale::first();
        fwrite(STDERR, "\n[stale-turun] tersimpan: total = {$sale->total_amount}, paid = {$sale->paid_amount}, change = {$sale->change_amount}\n");
        $this->assertSame(10000, (int) $sale->total_amount);
        $this->assertSame(2000, (int) $sale->change_amount);
    }

    /** Poin: layar menampilkan potongan yang lalu ditolak server ("Minimal tukar N poin"). */
    public function test_tukar_poin_di_bawah_minimal_karena_total_kecil(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 10]);
        $cust = Customer::create(['name' => 'Bu Rina', 'phone' => '0812', 'points' => 50]);
        $p = $this->product(500, 10, 300, 'Permen');

        $c = Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('selectCustomer', $cust->id)
            ->set('usePoints', true);

        fwrite(STDERR, "\n[poin] pointsRedeem di layar = ".json_encode($c->get('pointsRedeem')).', total layar = '.$c->get('total'));
        $c->assertSee('Tukar 5 poin');
        $c->set('paid', 0)->call('save');
        fwrite(STDERR, "\n[poin] toast = ".json_encode($this->toasts($c)).' | sales = '.Sale::count()."\n");

        $this->assertSame([5, 500], $c->get('pointsRedeem'));
        $this->assertSame(0, Sale::count());
        $this->assertContains('Minimal tukar 10 poin', $this->toasts($c));
    }

    /** "Pakai poin" tetap menyala setelah Kosongkan → pelanggan berikutnya langsung dipotong poinnya. */
    public function test_pakai_poin_terbawa_setelah_kosongkan(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 10]);
        $a = Customer::create(['name' => 'Bu A', 'points' => 100]);
        $b = Customer::create(['name' => 'Pak B', 'points' => 80]);
        $p = $this->product(20000);

        $c = Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->call('selectCustomer', $a->id)
            ->set('usePoints', true)
            ->call('clearCart');

        fwrite(STDERR, "\n[poin-terbawa] setelah Kosongkan: usePoints = ".json_encode($c->get('usePoints')).', customerId = '.json_encode($c->get('customerId')));
        $this->assertTrue($c->get('usePoints'));

        $c->call('addToCart', $p->id)->call('selectCustomer', $b->id);
        fwrite(STDERR, "\n[poin-terbawa] pelanggan B dipilih (kasir tidak menyentuh toggle): pointsRedeem = ".json_encode($c->get('pointsRedeem')).', total = '.$c->get('total'));
        $this->assertSame([80, 8000], $c->get('pointsRedeem'));

        $c->set('paid', 12000)->call('save');
        fwrite(STDERR, "\n[poin-terbawa] tersimpan: poin B sekarang = ".$b->fresh()->points.', points_redeemed = '.Sale::first()->points_redeemed."\n");
        $this->assertSame(80, (int) Sale::first()->points_redeemed);
    }

    /** Toggle "Bayar nanti (hutang)" tidak mengubah apa pun. */
    public function test_toggle_bayar_nanti_tidak_berpengaruh(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $cust = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product(10000);

        $c = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id)->call('selectCustomer', $cust->id);

        $rows = [];
        foreach ([[false, 0], [true, 0], [false, 4000], [true, 4000], [false, 10000], [true, 10000]] as [$toggle, $paid]) {
            $c->set('payAsDebt', $toggle)->set('paid', $paid);
            $rows[] = sprintf('payAsDebt=%s paid=%d → debtAmount=%d', $toggle ? 'ON ' : 'OFF', $paid, $c->get('debtAmount'));
        }
        fwrite(STDERR, "\n[toggle-hutang]\n  ".implode("\n  ", $rows));

        // OFF + paid 0 → tetap tersimpan sebagai hutang penuh
        $c->set('payAsDebt', false)->set('paid', 0);
        $c->assertSee('Simpan sebagai Hutang');
        // ON tidak mengosongkan uang dibayar (togglePayAsDebt() tidak pernah dipanggil dari layar)
        $c->set('paid', 10000)->set('payAsDebt', true);
        fwrite(STDERR, "\n[toggle-hutang] ON dengan paid=10000 → paid tetap ".$c->get('paid').', debtAmount = '.$c->get('debtAmount')."\n");
        $this->assertSame(10000, $c->get('paid'));
        $this->assertSame(0, $c->get('debtAmount'));
        $c->assertSee('Proses Transaksi');

        // Blade memakai wire:model.live, bukan togglePayAsDebt
        $blade = file_get_contents(resource_path('views/components/sales/⚡pos.blade.php'));
        $this->assertStringContainsString('wire:model.live="payAsDebt"', $blade);
        $this->assertStringNotContainsString('wire:click="togglePayAsDebt"', $blade);
    }

    /** Transaksi void tampil "Lunas" di daftar Transaksi Terakhir layar Jual. */
    public function test_transaksi_void_tampil_lunas_di_riwayat_pos(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product(10000);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000);
        app(SaleService::class)->void($sale, 'salah input', $owner);

        $html = Livewire::actingAs($owner)->test('sales.pos')->html();
        preg_match('/<li wire:key="recent-'.$sale->id.'".*?<\/li>/s', $html, $m);
        $row = trim(preg_replace('/\s+/', ' ', strip_tags($m[0] ?? '')));
        fwrite(STDERR, "\n[riwayat-void] baris riwayat untuk transaksi void: \"{$row}\"\n");

        $this->assertStringContainsString('Lunas', $row);
        $this->assertStringNotContainsString('batal', mb_strtolower($row));
        $this->assertStringNotContainsString('void', mb_strtolower($row));
    }

    /** Estimasi untung di detail transaksi tidak dikurangi diskon. */
    public function test_estimasi_untung_detail_mengabaikan_diskon(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner);
        $p = $this->product(10000, 10, 8000);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 7000, ['discount' => 3000, 'discount_note' => 'promo']);

        $this->assertSame(7000, (int) $sale->total_amount);   // dijual 7.000, modal 8.000 → rugi 1.000
        $html = Livewire::actingAs($owner)->test('sales.detail', ['id' => $sale->id])->html();
        preg_match('/Estimasi Untung.*?<div class="text-\[18px\][^>]*>(.*?)<\/div>/s', $html, $m);
        fwrite(STDERR, "\n[untung] total 7.000, modal 8.000 → layar: Estimasi Untung ".trim($m[1] ?? '?')."\n");
        $this->assertStringContainsString('Rp 2.000', $m[1] ?? '');
    }

    /** Kasir melihat tautan nama pelanggan di detail, tapi halamannya 403 untuk kasir. */
    public function test_tautan_pelanggan_di_detail_403_untuk_kasir(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir);
        $cust = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product(10000);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $cust->id, 'allow_debt' => true]);

        $html = $this->actingAs($kasir)->get(route('sales.detail', $sale->id))->assertOk()->getContent();
        $this->assertStringContainsString(route('customers.detail', $cust->id), $html);
        $status = $this->actingAs($kasir)->get(route('customers.detail', $cust->id))->getStatusCode();
        fwrite(STDERR, "\n[tautan-pelanggan] kasir membuka tautan pelanggan dari detail → HTTP {$status}\n");
        $this->assertSame(403, $status);
    }

    /** /jual/abc (bukan angka) → 500, bukan 404. */
    public function test_url_detail_bukan_angka(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $status = $this->actingAs($owner)->get('/jual/abc')->getStatusCode();
        fwrite(STDERR, "\n[url] GET /jual/abc → HTTP {$status}\n");
        $this->assertContains($status, [404, 500]);
    }

    /** Tombol 20rb/50rb/100rb saat total lebih besar dari pecahannya. */
    public function test_tombol_pecahan_saat_total_lebih_besar(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product(30000);
        $html = Livewire::actingAs($user)->test('sales.pos')->call('addToCart', $p->id)->html();
        preg_match_all('/wire:click="\$set\(\'paid\', (\d+)\)"[^>]*>\s*([^<]+?)\s*<\/button>/s', $html, $m, PREG_SET_ORDER);
        $map = array_map(fn ($x) => trim($x[2]).' → paid='.$x[1], $m);
        fwrite(STDERR, "\n[pecahan] total 30.000: ".implode(' | ', $map)."\n");
        $this->assertContains('20rb → paid=30000', $map);
    }
}

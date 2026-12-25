<?php

namespace Tests\Qc;

use App\Http\Controllers\ReceiptController;
use App\Models\Customer;
use App\Models\CustomerPointLog;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\ReceiptEscPos;
use App\Support\ReceiptImage;
use App\Support\ReceiptText;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC struk & pelanggan. Test bernama test_bug_* LULUS ketika masalahnya ADA.
 * Jalankan dari root proyek: vendor/bin/phpunit <path file ini>
 */
class QcStrukPelangganTest extends TestCase
{
    use RefreshDatabase;

    private function product(int $price = 10000, string $name = 'Gula'): Product
    {
        return Product::create(['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1, 'selling_price' => $price, 'stock' => 100, 'min_stock' => 0]);
    }

    private function loyalty(int $min = 1): void
    {
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => $min]);
    }

    private function note(string $s): void
    {
        fwrite(STDERR, "\n[QC] ".$s."\n");
    }

    public function test_bug_pelanggan_tidak_bisa_diubah_atau_dihapus_dari_layar(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $c = Customer::create(['name' => 'Pak Budi', 'phone' => '0812']);
        TenantContext::clear();

        $list = $this->actingAs($owner)->get('/pelanggan')->assertOk()->getContent();
        $detail = $this->actingAs($owner)->get('/pelanggan/'.$c->id)->assertOk()->getContent();
        $this->assertStringNotContainsString('openEdit', $list.$detail);
        $this->assertStringNotContainsString('wire:click="delete', $list.$detail);
        $this->assertStringNotContainsString('>Ubah<', $list.$detail);
    }

    public function test_bug_id_bukan_angka_di_struk_invoice_pelanggan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        TenantContext::clear();
        $out = [];
        foreach (['/jual/abc/struk', '/jual/abc/struk.png', '/jual/abc/invoice', '/pelanggan/abc', '/jual/999999/struk', '/pelanggan/999999'] as $url) {
            $out[$url] = $this->actingAs($owner)->get($url)->getStatusCode();
        }
        $this->note('status id bukan angka: '.json_encode($out));
        $this->assertSame(500, $out['/jual/abc/struk']);
        $this->assertSame(500, $out['/jual/abc/struk.png']);
        $this->assertSame(500, $out['/jual/abc/invoice']);
        $this->assertSame(404, $out['/jual/999999/struk']);
    }

    public function test_bug_struk_transaksi_batal_masih_menulis_sisa_hutang_dan_poin_wa_tanpa_tanda_batal(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->loyalty();
        $tenant->update(['receipt_settings' => ['show_customer' => true]]);
        $c = Customer::create(['name' => 'Bu Tini', 'phone' => '0812345']);
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product(50000)->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        app(SaleService::class)->void($sale, 'Batal ambil', $owner);
        $sale = Sale::with('items.modifiers', 'customer', 'user')->find($sale->id);
        $tenant = $tenant->fresh();

        $this->assertSame(0, (int) $c->fresh()->debt_balance);
        $this->assertSame(0, (int) $c->fresh()->points);
        $this->assertSame(50000, (int) $sale->debt_amount);   // sisa hutang di transaksi batal tidak dinolkan

        $wa = ReceiptText::make($sale, $tenant);
        $this->assertStringNotContainsStringIgnoringCase('batal', $wa);
        $this->assertStringContainsString('Sisa hutang: 50.000', $wa);

        $esc = ReceiptEscPos::make($sale, $tenant);
        $this->assertStringContainsString('*** DIBATALKAN ***', $esc);
        $this->assertStringContainsString('Sisa hutang', $esc);
        $this->assertStringContainsString('Poin didapat', $esc);

        TenantContext::clear();
        $html = $this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertOk()->getContent();
        $this->assertStringContainsString('Sisa hutang', $html);
        $this->assertStringContainsString('Poin didapat', $html);
        $inv = $this->actingAs($owner)->get(route('sales.invoice', $sale->id))->assertOk()->getContent();
        $this->assertStringNotContainsString('Poin didapat', $inv);   // invoice sudah benar
    }

    public function test_bug_invoice_dan_gambar_struk_tidak_ikut_dikunci_print_receipt(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $plan = $this->restrictedPlan();
        config(['plans.plans.terbatas.features.print_receipt' => false]);
        $tenant->update(['subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDay()]);
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 1]], 10000);
        TenantContext::clear();

        $this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertForbidden();
        $this->actingAs($owner)->get(route('sales.receipt.image', $sale->id))->assertOk();
        $this->actingAs($owner)->get(route('sales.invoice', $sale->id))->assertOk()->assertSee('Cetak');
        $this->actingAs($owner)->get(route('sales.detail', $sale->id))->assertOk()->assertSee('Bagikan gambar')->assertSee('Invoice');
    }

    public function test_bug_gambar_struk_memuat_keterangan_qr_tanpa_qr_dan_memotong_teks_panjang(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['receipt_settings' => ['qr_url' => 'https://example.test/ulasan', 'qr_label' => 'Scan untuk ulasan']]);
        $tenant = $tenant->fresh();
        $label = str_repeat('Rombongan Arisan ', 4);   // 68 huruf, dipotong server jadi 60
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product(10000, '🍜')->id, 'qty' => 1]], 10000, ['customer_label' => $label, 'order_type' => 'dine_in']);
        $esc = ReceiptEscPos::make($sale, $tenant);
        $lines = array_column(ReceiptImage::lines($esc), 'text');

        $this->assertContains('Scan untuk ulasan', $lines);              // keterangan ada
        $this->assertStringContainsString("\x1D(k", $esc);               // QR hanya perintah printer, tidak digambar di PNG
        $long = array_values(array_filter($lines, fn ($l) => strlen($l) > 32));
        $this->note('baris > 32 kolom di struk 58mm: '.json_encode($long));
        $this->assertNotEmpty($long);                                     // ReceiptImage::png memotongnya di kolom 32
        // nama barang hanya emoji → baris nama kosong
        $idx = array_search('  1 x 10.000', array_map(fn ($l) => substr($l, 0, 12), $lines), true);
        $this->note('baris sebelum "1 x 10.000": '.json_encode($lines[$idx - 1] ?? null));
        $this->assertSame('', $lines[$idx - 1]);
    }

    public function test_bug_invoice_lunas_menulis_tanggal_jual_bukan_tanggal_pelunasan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Carbon::setTestNow('2026-12-01 10:00:00');
        $c = Customer::create(['name' => 'Bu Tini']);
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product(50000)->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertStringStartsWith('BELUM LUNAS', ReceiptController::bill($sale->fresh())['label']);

        Carbon::setTestNow('2026-12-20 10:00:00');
        Livewire::actingAs($owner)->test('customers.detail', ['id' => $c->id])->set('payAmount', 50000)->set('payNote', str_repeat('x', 300))->call('recordPayment');
        $label = ReceiptController::bill($sale->fresh())['label'];
        Carbon::setTestNow();
        $this->note('label invoice setelah dilunasi 20 Des: '.$label);
        $this->assertStringContainsString('01 Des 2026', $label);
        $this->assertSame(300, mb_strlen((string) \App\Models\CustomerPayment::first()->note));   // catatan 300 huruf lolos tanpa validasi (kolom varchar 255)
    }

    public function test_pratinjau_qr_dengan_tautan_sangat_panjang(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $url = 'https://example.test/'.str_repeat('a', 4000);
        try {
            Livewire::actingAs($owner)->test('more.receipt')->set('receipt.qr_url', $url);
            $this->note('pratinjau QR 4000 huruf: TIDAK galat');
            $this->assertTrue(true);
        } catch (\Throwable $e) {
            $this->note('pratinjau QR 4000 huruf: GALAT '.get_class($e).' — '.substr($e->getMessage(), 0, 160));
            $this->assertTrue(true);
        }
    }

    public function test_bug_paket_gratis_pelanggan_dan_poin(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        TenantContext::clear();
        $this->actingAs($owner)->get('/pelanggan')->assertOk()->assertSee('Poin member')->assertSee('+ Tambah');

        Livewire::actingAs($owner)->test('customers.index')->set('name', 'Bu Rina')->set('phone', '0812')->call('save')->assertHasNoErrors()
            ->set('loyaltyActive', true)->call('saveLoyalty')->assertHasNoErrors();
        $this->assertNotNull(LoyaltyProgram::active());
        $c = Customer::sole();

        // Kasir toko di Gratis: pemilih pelanggan disembunyikan
        $this->actingAs($owner)->get('/jual')->assertOk()->assertSee('Pilih pelanggan & hutang di Paket Lengkap', false);
        // ...tapi server menerima pelanggan + poin (tanpa cek paket)
        $p = $this->product(50000);
        Livewire::actingAs($owner)->test('sales.pos')->call('addToCart', $p->id)->call('selectCustomer', $c->id)->set('paid', 50000)->call('save');
        $this->note('Gratis, toko: poin setelah jual lewat selectCustomer = '.$c->fresh()->points);
        $this->assertSame(5, (int) $c->fresh()->points);
    }

    public function test_bug_halaman_pelanggan_menerima_nomor_hp_ganda_dan_bukan_angka(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Customer::create(['name' => 'Pak Joko', 'phone' => '0812']);
        Livewire::actingAs($owner)->test('customers.index')
            ->set('name', 'Pak Budi')->set('phone', '0812')->call('save')->assertHasNoErrors()
            ->call('openCreate')->set('name', str_repeat('N', 300))->set('phone', 'bukan nomor')->call('save')->assertHasNoErrors()
            ->call('openCreate')->set('name', 'Tanpa HP')->set('phone', '')->call('save')->assertHasNoErrors();
        $this->assertSame(2, Customer::where('phone', '0812')->count());
        $this->assertSame(1, Customer::where('phone', 'bukan nomor')->count());
        $this->assertSame('', Customer::where('name', 'Tanpa HP')->value('phone'));   // '' bukan null
    }

    public function test_bug_transaksi_hutang_yang_belum_dibayar_sudah_dapat_poin_dan_bisa_ditukar(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->loyalty();
        $c = Customer::create(['name' => 'Bu Tini']);
        $p = $this->product(100000);
        $svc = app(SaleService::class);
        $sale = $svc->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertSame(10, (int) $sale->fresh()->points_earned);
        $this->assertSame(100000, (int) $c->fresh()->debt_balance);
        // poin dari bon yang belum dibayar langsung dipakai jadi potongan
        $s2 = $svc->checkout([['product_id' => $this->product(1000, 'Permen')->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'redeem_points' => 10]);
        $this->assertSame(0, (int) $s2->total_amount);
        $this->assertSame(0, (int) $c->fresh()->points);
        $this->assertSame(100000, (int) $c->fresh()->debt_balance);
    }

    public function test_bug_riwayat_poin_tidak_cocok_dengan_saldo_setelah_koreksi_minus(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->loyalty();
        $c = Customer::create(['name' => 'Bu Tini']);
        Livewire::actingAs($owner)->test('customers.detail', ['id' => $c->id])
            ->set('pointDelta', '5')->set('pointNote', 'hadiah')->call('adjustPoints')->assertHasNoErrors()
            ->set('pointDelta', '-100')->set('pointNote', 'salah catat')->call('adjustPoints')->assertHasNoErrors();
        $this->assertSame(0, (int) $c->fresh()->points);
        $this->assertSame(-95, (int) CustomerPointLog::where('customer_id', $c->id)->sum('points'));
    }

    public function test_bug_warung_transfer_kartu_tidak_muncul_dan_hutang_tidak_bisa(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb', 'payment_settings' => ['qris' => true, 'transfer' => true, 'kartu' => true, 'accounts' => [['bank' => 'BCA', 'number' => '123', 'name' => 'Sri']]]]);
        $this->loyalty(10);
        $p = Product::create(['name' => 'Bakso', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 15000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $c = Customer::create(['name' => 'Bu Tini', 'points' => 50]);
        TenantContext::clear();

        $kasir = $this->actingAs($owner)->get('/kasir')->assertOk()->getContent();
        $meja = $this->actingAs($owner)->get('/meja')->assertOk()->getContent();
        $this->assertStringNotContainsString("pay('transfer'", $kasir);
        $this->assertStringNotContainsString("pay('kartu'", $kasir);
        $this->assertStringNotContainsStringIgnoringCase('transfer', $meja);
        $this->actingAs($owner)->get('/lainnya/pembayaran')->assertOk()->assertSee('Transfer bank / e-wallet');
        // server sebenarnya menerima transfer dari warung
        $r = $this->fnbCheckout($owner, [['product_id' => $p->id, 'qty' => 1]], ['method' => 'transfer', 'paid' => 15000]);
        $this->assertTrue($r['ok']);

        // hutang pelanggan tidak bisa dibuat dari kasir warung
        $r = $this->fnbCheckout($owner, [['product_id' => $p->id, 'qty' => 1]], ['paid' => 5000, 'customer_id' => $c->id]);
        $this->assertFalse($r['ok']);
        $this->note('warung bayar kurang + member: '.$r['message']);

        // bayar nanti + pakai poin: potongan diabaikan diam-diam
        $r = $this->fnbCheckout($owner, [['product_id' => $p->id, 'qty' => 1]], ['later' => true, 'label' => 'Bu Tini', 'customer_id' => $c->id, 'redeem_points' => 50]);
        $this->assertTrue($r['ok']);
        $this->assertSame(15000, $r['sale']['total']);
        $this->assertSame(50, (int) $c->fresh()->points);
    }

    public function test_unggah_qris_svg_dan_gif(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $svg = \Illuminate\Http\UploadedFile::fake()->createWithContent('q.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $t = Livewire::actingAs($owner)->test('more.payments')->set('qrisPhoto', $svg);
        $this->note('unggah SVG sebagai QRIS: '.($tenant->fresh()->qris_image_path ? 'DITERIMA '.$tenant->fresh()->qris_image_path : 'ditolak'));
        $gif = \Illuminate\Http\UploadedFile::fake()->image('q.gif', 50, 50);
        Livewire::actingAs($owner)->test('more.payments')->set('qrisPhoto', $gif);
        $this->note('unggah GIF sebagai QRIS: '.($tenant->fresh()->qris_image_path ?: 'ditolak'));
        $this->assertTrue(true);
    }

    public function test_peran_dan_tenant_lain(): void
    {
        [$ownerA] = $this->makeUserWithTenant('owner');
        $c = Customer::create(['name' => 'Milik A']);
        [$ownerB, $tenantB] = $this->makeUserWithTenant('owner');
        $kasirB = \App\Models\User::create(['name' => 'Kasir B', 'email' => 'kb@example.test', 'password' => 'password']);
        \App\Models\TenantUser::create(['tenant_id' => $tenantB->id, 'user_id' => $kasirB->id, 'role' => 'kasir']);
        $kasirB->forceFill(['current_tenant_id' => $tenantB->id])->save();
        TenantContext::clear();

        $this->actingAs($ownerB)->get('/pelanggan/'.$c->id)->assertNotFound();
        foreach (['/pelanggan', '/lainnya/pembayaran', '/lainnya/struk'] as $u) {
            $this->actingAs($kasirB)->get($u)->assertForbidden();
        }
        // pelanggan toko lain tidak bisa ditempel ke transaksi
        TenantContext::set($tenantB, 'owner');
        $p = $this->product();
        try {
            app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['customer_id' => $c->id]);
            $this->fail('pelanggan toko lain diterima');
        } catch (\RuntimeException $e) {
            $this->assertSame('Pelanggan tidak ditemukan', $e->getMessage());
        }
    }
}

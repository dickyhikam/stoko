<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\QuickCash;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Layar kasir toko & shift: temuan QC KT-3, KT-4, KT-11, KT-12, KT-14, KT-15, KT-16, KT-17, KT-18, KT-19, KT-25. */
class KasirRapiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->owner, $this->tenant] = $this->makeUserWithTenant('owner', 'Toko Uji');
        $this->kasir = User::create(['name' => 'Ana', 'email' => 'ana@uji.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $this->tenant->id, 'user_id' => $this->kasir->id, 'role' => 'kasir']);
        $this->kasir->forceFill(['current_tenant_id' => $this->tenant->id])->save();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function product(string $name = 'Gula', int $price = 10000, int $stock = 50): Product
    {
        return Product::create(['name' => $name, 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => $price, 'stock' => $stock, 'min_stock' => 0]);
    }

    private function as(User $user, string $role): void
    {
        $this->actingAs($user);
        TenantContext::set($this->tenant->fresh(), $role);
    }

    // ===== Pelanggan, poin, hutang =====

    public function test_pakai_poin_tidak_terbawa_ke_pelanggan_berikutnya(): void
    {
        LoyaltyProgram::create(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 10]);
        $a = Customer::create(['name' => 'Bu A', 'points' => 50]);
        $b = Customer::create(['name' => 'Pak B', 'points' => 80]);
        $p = $this->product();

        $pos = Livewire::actingAs($this->owner)->test('sales.pos')
            ->call('addToCart', $p->id)->call('selectCustomer', $a->id)->set('usePoints', true)
            ->call('clearCart')->assertSet('usePoints', false);

        // Ganti pelanggan tanpa mengosongkan keranjang: poin & hutang pelanggan sebelumnya juga lepas
        $pos->call('addToCart', $p->id)->call('selectCustomer', $a->id)->set('usePoints', true)->set('payAsDebt', true)
            ->call('selectCustomer', $b->id)->assertSet('usePoints', false)->assertSet('payAsDebt', false)
            ->set('paid', 10000)->call('save');

        $this->assertSame(0, (int) Sale::first()->points_redeemed);
        $this->assertGreaterThanOrEqual(80, $b->fresh()->points);
    }

    public function test_hutang_hanya_tercatat_kalau_sakelarnya_menyala(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $pos = Livewire::actingAs($this->owner)->test('sales.pos')
            ->call('addToCart', $this->product()->id)->call('selectCustomer', $c->id);

        // Pelanggan dipilih untuk poin, uangnya lupa diisi: tidak diam-diam jadi hutang
        $pos->set('paid', 4000)->assertSee('Uang kurang')->assertSee('Catat sisanya sebagai hutang')->assertDontSee('Simpan sebagai Hutang')
            ->call('save');
        $this->assertSame(0, Sale::count());

        // Uang muka yang sudah diketik tetap dipakai
        $pos->set('payAsDebt', true)->assertSet('paid', 4000)->assertSee('Simpan sebagai Hutang')->call('save');
        $sale = Sale::first();
        $this->assertSame([4000, 6000, 'hutang'], [$sale->paid_amount, $sale->debt_amount, $sale->payment_method]);

        // Tadinya uang pas, lalu dinyalakan: jadi hutang penuh
        $pos->call('addToCart', Product::first()->id)->call('selectCustomer', $c->id)->set('paid', 10000)
            ->set('payAsDebt', true)->assertSet('paid', 0)->assertSet('method', 'tunai')
            ->set('method', 'qris')->assertSet('payAsDebt', false);   // non-tunai selalu dibayar penuh
    }

    public function test_catat_sisanya_sebagai_hutang_meminta_pelanggan_dulu(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $pos = Livewire::actingAs($this->owner)->test('sales.pos')
            ->call('addToCart', $this->product()->id)->set('paid', 3000)
            ->call('togglePayAsDebt')->assertSet('showCustomerPicker', true);
        $pos->call('save');
        $this->assertSame(0, Sale::count());

        // Batal memilih: tidak tersisa menyala untuk pembeli berikutnya
        $pos->set('showCustomerPicker', false)->assertSet('payAsDebt', false);

        $pos->call('togglePayAsDebt')->call('selectCustomer', $c->id)->assertSet('payAsDebt', true)->call('save');
        $this->assertSame(7000, Sale::first()->debt_amount);
        $this->assertSame(7000, $c->fresh()->debt_balance);
    }

    // ===== Jumlah & uang =====

    public function test_jumlah_barang_bisa_diketik_dan_dibatasi_stok(): void
    {
        $gula = $this->product('Gula', 1000, 48);
        $kopi = $this->product('Kopi', 2000, 5);
        $pos = Livewire::actingAs($this->owner)->test('sales.pos')->call('addToCart', $gula->id)->call('addToCart', $kopi->id);

        $pos->call('setQty', $gula->id, '30')->assertSet('cart.0.qty', 30);
        $pos->call('setQty', $gula->id, '480')->assertSet('cart.0.qty', 48)
            ->assertDispatched('toast', message: 'Stok Gula tinggal 48', type: 'warning');
        foreach (['', '-3', '1,5', 'abc'] as $salah) {
            $pos->call('setQty', $gula->id, $salah)->assertSet('cart.0.qty', 48);
        }
        $pos->call('setQty', 999999, '5')->assertCount('cart', 2);
        $pos->call('setQty', $gula->id, '0')->assertCount('cart', 1)->assertSet('cart.0.name', 'Kopi');

        // Barang tanpa hitung stok: dibatasi supaya salah ketik tidak tersimpan
        $jasa = $this->product('Fotokopi', 500, 0);
        $jasa->forceFill(['track_stock' => false])->save();
        $pos->call('addToCart', $jasa->id)->call('setQty', $jasa->id, '99999999999999999999')->assertSet('cart.1.qty', 9999);
    }

    public function test_tombol_uang_isinya_sama_dengan_tulisannya(): void
    {
        $this->assertSame([20000, 50000, 100000], QuickCash::above(0));
        $this->assertSame([40000, 50000, 100000], QuickCash::above(30000));
        $this->assertSame([40000, 50000, 100000], QuickCash::above(20000));
        $this->assertSame([100000], QuickCash::above(85000));
        $this->assertSame([140000, 150000, 200000], QuickCash::above(125500));
        $this->assertSame([20000], QuickCash::below(30000));
        $this->assertSame('1.300rb', QuickCash::label(1300000));

        $c = Customer::create(['name' => 'Bu Rina']);
        $pos = Livewire::actingAs($this->owner)->test('sales.pos')->call('addToCart', $this->product('Beras', 30000)->id);
        $pos->assertSee('50rb')->assertSeeHtml("\$set('paid', 50000)")->assertDontSee('20rb');
        // Uang muka hutang: pecahan di bawah total
        $pos->call('selectCustomer', $c->id)->set('payAsDebt', true)->assertSee('20rb')->assertDontSee('50rb');
    }

    public function test_catatan_diskon_dan_nominal_berlebihan_tidak_membuat_galat_database(): void
    {
        $p = $this->product();
        $this->as($this->owner, 'owner');
        $sales = app(SaleService::class);

        $sale = $sales->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['discount' => 1000, 'discount_note' => str_repeat('x', 400)]);
        $this->assertSame(150, mb_strlen($sale->discount_note));

        foreach ([[1, 99_000_000_000, 'Uang dibayar terlalu besar'], [1_000_000, 0, 'Total transaksi terlalu besar']] as [$qty, $paid, $message]) {
            Product::query()->update(['stock' => 2_000_000]);
            try {
                $sales->checkout([['product_id' => $p->id, 'qty' => $qty]], $paid);
                $this->fail('Harus ditolak: '.$message);
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame(1, Sale::count());
    }

    public function test_nomor_invoice_bentrok_dicoba_lagi_sampai_dapat(): void
    {
        $p = $this->product();
        $this->as($this->owner, 'owner');
        $clash = 0;
        // Setiap kali akan menyimpan, transaksi lain sudah lebih dulu memakai nomornya (5 kali berturut-turut)
        Sale::creating(function (Sale $s) use (&$clash) {
            if ($s->customer_label !== 'lawan' && $clash < 5) {
                $clash++;
                throw new \Illuminate\Database\UniqueConstraintViolationException('test', 'insert into sales', [], new \PDOException('UNIQUE constraint failed: sales.invoice_number'));
            }
        });

        try {
            $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000);
        } finally {
            Sale::flushEventListeners();
        }
        $this->assertSame(5, $clash);
        $this->assertTrue($sale->exists);
        $this->assertSame(49, $p->fresh()->stock);
    }

    public function test_riwayat_singkat_menyebut_jenis_barang_dan_tanggal(): void
    {
        Carbon::setTestNow('2026-12-10 09:15:00');
        $gula = $this->product();
        $kopi = $this->product('Kopi');
        $this->as($this->owner, 'owner');
        app(SaleService::class)->checkout([['product_id' => $gula->id, 'qty' => 3], ['product_id' => $kopi->id, 'qty' => 2]], 50000);

        Livewire::actingAs($this->owner)->test('sales.pos')->assertSee('2 jenis barang · 09:15');
        Carbon::setTestNow('2026-12-11 08:00:00');
        Livewire::actingAs($this->owner)->test('sales.pos')->assertSee('2 jenis barang · 10 Des · 09:15');
    }

    // ===== Detail transaksi =====

    public function test_jendela_batal_mengingatkan_cicilan_yang_sudah_diterima(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product('Beras', 100000);
        $this->as($this->owner, 'owner');
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['customer_id' => $c->id, 'allow_debt' => true]);

        Livewire::actingAs($this->owner)->test('sales.detail', ['id' => $sale->id])->call('openVoid')->assertDontSee('sudah mencicil');

        Livewire::actingAs($this->owner)->test('customers.detail', ['id' => $c->id])->set('payAmount', 40000)->call('recordPayment');
        $this->assertSame(40000, (int) CustomerPayment::sum('amount'));

        Livewire::actingAs($this->owner)->test('sales.detail', ['id' => $sale->id])->call('openVoid')
            ->assertSee('sudah mencicil')->assertSee('Rp 40.000')->assertSee('Totalnya sudah dibayar Rp 50.000')
            ->set('voidReason', 'Barang rusak')->call('void')->assertHasNoErrors()
            ->assertSee('Cicilan hutangnya Rp 40.000 sudah diterima');
    }

    public function test_kasir_melihat_nama_pelanggan_tanpa_tautan(): void
    {
        $c = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product();
        $this->as($this->owner, 'owner');
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['customer_id' => $c->id]);
        $link = route('customers.detail', $c->id);

        $this->actingAs($this->owner)->get(route('sales.detail', $sale->id))->assertOk()->assertSee($link, false);
        TenantContext::clear();
        $this->actingAs($this->kasir)->get(route('sales.detail', $sale->id))->assertOk()->assertSee('Bu Rina')->assertDontSee($link, false);
    }

    // ===== Shift =====

    public function test_owner_menutup_shift_kasir_yang_lupa_ditutup(): void
    {
        Carbon::setTestNow('2026-12-10 08:00:00');
        $p = $this->product();
        $this->as($this->kasir, 'kasir');
        $shift = app(ShiftService::class)->open($this->kasir, 100000);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 20000);

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->as($this->owner, 'owner');
        $page = Livewire::actingAs($this->owner)->test('shifts.index')
            ->assertSee('Shift lain yang masih buka')
            ->call('askCloseOther', $shift->id)->assertSee('Tutup shift Ana')->assertSee('Rp 120.000')
            ->call('closeOther')->assertHasErrors('otherCash')
            ->set('otherCash', '115.000')->set('otherNote', 'pulang lupa tutup')->call('closeOther')
            ->assertHasNoErrors()->assertSet('otherId', null)
            ->assertDispatched('toast', message: 'Shift ditutup · kurang Rp 5.000', type: 'warning')
            ->assertDontSee('Shift lain yang masih buka')->assertSee('08:00–12 Des 09:00');

        $shift->refresh();
        $this->assertSame([120000, 115000], [(int) $shift->expected_cash, (int) $shift->closing_cash]);
        $this->assertSame('Ditutup '.$this->owner->name.': pulang lupa tutup', $shift->note);

        // Rincian di riwayat
        $page->assertDontSee('Tunai masuk')->call('toggleDetail', $shift->id)->assertSee('Tunai masuk')->assertSee('Transaksi dibayar')
            ->call('toggleDetail', $shift->id)->assertDontSee('Tunai masuk');

        // Sudah ditutup orang lain: tidak bisa ditutup dua kali
        $page->call('askCloseOther', $shift->id)->assertSet('otherId', null);
        $this->expectExceptionMessage('Shift ini sudah ditutup');
        app(ShiftService::class)->close($shift, 1000);
    }

    public function test_kasir_tidak_bisa_menutup_shift_orang_lain(): void
    {
        $this->as($this->owner, 'owner');
        $shift = app(ShiftService::class)->open($this->owner, 0);

        $this->as($this->kasir, 'kasir');
        Livewire::actingAs($this->kasir)->test('shifts.index')->assertDontSee('Shift lain yang masih buka')->call('askCloseOther', $shift->id)->assertForbidden();
        Livewire::actingAs($this->kasir)->test('shifts.index')->set('otherId', $shift->id)->assertDontSee('Tutup shift '.$this->owner->name)
            ->set('otherCash', '1')->call('closeOther')->assertForbidden();
        Livewire::actingAs($this->kasir)->test('shifts.index')->call('toggleDetail', $shift->id)->assertDontSee('Transaksi dibayar');
        $this->assertTrue($shift->fresh()->isOpen());
    }

    public function test_riwayat_shift_bisa_dimuat_lebih_banyak(): void
    {
        foreach (range(1, 35) as $i) {
            CashierShift::create(['user_id' => $this->owner->id, 'opened_at' => now()->subDays($i), 'closed_at' => now()->subDays($i)->addHour(), 'opening_cash' => 0, 'expected_cash' => 0, 'closing_cash' => 0]);
        }

        Livewire::actingAs($this->owner)->test('shifts.index')
            ->assertSee('30 terakhir')->assertSee('Tampilkan shift yang lebih lama')
            ->call('loadMore')->assertSee('35 terakhir')->assertDontSee('Tampilkan shift yang lebih lama');
    }

    public function test_nominal_shift_yang_terlalu_besar_ditolak_dengan_kalimat_biasa(): void
    {
        $this->as($this->owner, 'owner');
        Livewire::actingAs($this->owner)->test('shifts.index')
            ->set('openingCash', '999999999999999999999')->call('open')->assertSee('Uang awal terlalu besar')
            ->set('openingCash', '0')->call('open')->assertHasNoErrors()
            ->set('countedCash', '99000000000')->call('close')->assertSee('Uang dihitung terlalu besar');
        $this->assertNull(CashierShift::first()->closed_at);
    }

    public function test_tutup_shift_menampilkan_transaksi_yang_belum_terkirim(): void
    {
        $this->as($this->kasir, 'kasir');
        app(ShiftService::class)->open($this->kasir, 0);

        $this->get(route('shifts'))->assertOk()
            ->assertSee('transaksi belum terkirim', false)
            ->assertSee('baru terkirim setelah akun ini masuk lagi di HP ini')
            ->assertSee('$store.offline.flush(true)', false);
    }
}

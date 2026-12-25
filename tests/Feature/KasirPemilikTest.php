<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Support\FloorPlan;
use App\Support\ReceiptText;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/** Perbaikan QC kelompok 7: kasir, struk, meja, karyawan, barcode, stok, dan angka laba. */
class KasirPemilikTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $over = []): Product
    {
        return Product::create($over + ['name' => 'Indomie', 'unit' => 'pcs', 'purchase_price' => 2500, 'selling_price' => 3500, 'stock' => 10, 'min_stock' => 0]);
    }

    private function menu(): Product
    {
        return Product::create(['name' => 'Es Teh', 'unit' => 'gelas', 'purchase_price' => 0, 'selling_price' => 5000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    // KT-10
    public function test_toko_tidak_bisa_menyimpan_bayar_nanti_atau_pesanan_ojol_lewat_sinkron_kasir(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product();

        foreach ([['later' => true, 'label' => 'Budi'], ['channel' => 'gofood'], ['order_type' => 'dine_in']] as $extra) {
            $r = $this->fnbCheckout($user, [['product_id' => $p->id, 'qty' => 1]], $extra + ['paid' => 3500]);
            $this->assertFalse($r['ok'], json_encode($extra));
            $this->assertStringContainsString('hanya ada di kasir warung', $r['message']);
        }
        $this->assertSame(0, Sale::count());
        $this->assertSame(10, $p->fresh()->stock);
    }

    // SP-3
    public function test_struk_transaksi_batal_menyebut_batal_dan_tidak_menagih_hutang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $p = $this->product();
        $c = Customer::create(['name' => 'Bu Tini']);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 0, ['customer_id' => $c->id, 'allow_debt' => true]);
        $this->assertStringContainsString('Sisa hutang', ReceiptText::make($sale->load('items.modifiers'), $tenant));

        $sale = app(SaleService::class)->void($sale, 'Salah orang', $owner)->load('items.modifiers');
        $text = ReceiptText::make($sale, $tenant);
        $this->assertStringContainsString('TRANSAKSI DIBATALKAN', $text);
        $this->assertStringContainsString('Salah orang', $text);
        $this->assertStringNotContainsString('Sisa hutang', $text);

        $this->actingAs($owner)->get(route('sales.receipt', $sale->id))->assertOk()->assertDontSee('Sisa hutang');
    }

    // WD-3
    public function test_pesanan_lama_yang_tidak_ditandai_selesai_hilang_dari_papan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $teh = $this->menu();
        $r = $this->fnbCheckout($owner, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 5000, 'label' => 'Tamu Lama']);
        $this->assertTrue($r['ok']);
        $this->assertSame(1, Sale::onBoard()->count());

        $this->travel(Sale::BOARD_HOURS + 1)->hours();
        $this->assertSame(0, Sale::onBoard()->count());
        $this->assertSame(1, Sale::inKitchen()->count());
        Livewire::actingAs($owner)->test('fnb.orders')->assertDontSee('Tamu Lama');
    }

    // WD-19
    public function test_meja_bisa_dikosongkan_tanpa_papan_pesanan_dan_kosong_sendiri_setelah_beberapa_jam(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        $teh = $this->menu();
        $meja = DiningTable::create(['name' => 'Meja 1']);
        $lain = DiningTable::create(['name' => 'Meja 2']);
        foreach ([$meja, $lain] as $t) {
            $this->assertTrue($this->fnbCheckout($owner, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 5000, 'table_id' => $t->id, 'order_type' => 'dine_in'])['ok']);
        }
        $this->assertEqualsCanonicalizing([$meja->id, $lain->id], FloorPlan::busyTableIds()->all());

        Livewire::actingAs($owner)->test('fnb.tables')->call('clearTable', $meja->id)->assertDispatched('toast');
        $this->assertSame([$lain->id], FloorPlan::busyTableIds()->values()->all());
        $this->assertSame('served', Sale::where('dining_table_id', $meja->id)->value('fulfillment_status'));

        $this->travel(Sale::TABLE_HOURS + 1)->hours();
        $this->assertSame([], FloorPlan::busyTableIds()->all());
    }

    // WD-8
    public function test_denah_memanjang_saat_meja_banyak_dan_tidak_ada_yang_bertumpuk(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);
        for ($i = 1; $i <= 40; $i++) {
            DiningTable::create(['name' => 'Meja '.$i, 'capacity' => 4]);
        }
        $tables = DiningTable::orderBy('id')->get();
        $layout = FloorPlan::layout($tables);
        $height = FloorPlan::height($tables);

        $this->assertGreaterThan(DiningTable::CANVAS_H, $height);
        $boxes = array_values($layout);
        foreach ($boxes as $i => $a) {
            $this->assertLessThanOrEqual($height, $a['y'] + $a['h']);
            foreach (array_slice($boxes, $i + 1) as $b) {
                $apart = $a['x'] + $a['w'] <= $b['x'] || $b['x'] + $b['w'] <= $a['x'] || $a['y'] + $a['h'] <= $b['y'] || $b['y'] + $b['h'] <= $a['y'];
                $this->assertTrue($apart, 'Dua meja bertumpuk');
            }
        }
        // Sedikit meja: ukuran denah tetap
        $this->assertSame(DiningTable::CANVAS_H, FloorPlan::height($tables->take(3)));
    }

    // AK-1
    public function test_pemilik_bisa_mengganti_sandi_dan_peran_karyawan_serta_memasang_lagi_yang_pernah_dihapus(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $page = Livewire::actingAs($owner)->test('more.users')
            ->set('name', 'Mbak Ana')->set('email', 'ana@toko.test')->set('password', 'rahasia123')->set('role', 'kasir')->call('add')->assertHasNoErrors();
        $ana = User::where('email', 'ana@toko.test')->first();
        $this->assertSame($owner->id, $ana->added_by_user_id);
        $tu = TenantUser::where('user_id', $ana->id)->first();

        $page->call('setRole', $tu->id, 'admin');
        $this->assertSame('admin', $tu->fresh()->role);

        $page->call('editPassword', $tu->id)->assertSet('passwordFor', $tu->id)
            ->set('newPassword', 'pendek')->call('savePassword')->assertHasErrors('newPassword')
            ->set('newPassword', 'sandibaru99')->call('savePassword')->assertHasNoErrors()->assertSet('passwordFor', null);
        $this->assertTrue(Hash::check('sandibaru99', $ana->fresh()->password));

        // Dihapus lalu ditambah lagi dengan email yang sama
        $page->call('remove', $tu->id);
        $this->assertFalse(TenantUser::where('user_id', $ana->id)->exists());
        $page->set('name', 'Ana Lagi')->set('email', 'ana@toko.test')->set('password', 'masuklagi1')->set('role', 'kasir')->call('add')->assertHasNoErrors();
        $this->assertSame(1, User::where('email', 'ana@toko.test')->count());
        $this->assertTrue(TenantUser::where('tenant_id', $tenant->id)->where('user_id', $ana->id)->where('role', 'kasir')->exists());
        $this->assertTrue(Hash::check('masuklagi1', $ana->fresh()->password));
    }

    // AK-1
    public function test_akun_orang_lain_tidak_bisa_diambil_atau_diganti_sandinya(): void
    {
        [$orang] = $this->makeUserWithTenant('owner', 'Toko Orang');
        $lepas = User::create(['name' => 'Akun Lepas', 'email' => 'lepas@x.test', 'password' => 'password']);
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        // Pemilik toko lain yang juga jadi admin di toko ini
        $tu = TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $orang->id, 'role' => 'admin']);

        $page = Livewire::actingAs($owner)->test('more.users');
        foreach ([$orang->email, 'lepas@x.test'] as $email) {
            $page->set('name', 'Coba')->set('email', $email)->set('password', 'rahasia123')->set('role', 'kasir')->call('add')->assertHasErrors('email');
        }
        $this->assertTrue(Hash::check('password', $lepas->fresh()->password));

        $page->call('editPassword', $tu->id)->assertSet('passwordFor', null)->assertDispatched('toast');
        $page->set('newPassword', 'dibajak123')->call('savePassword');
        $this->assertTrue(Hash::check('password', $orang->fresh()->password));
    }

    // AK-2
    public function test_karyawan_usaha_lain_milik_pemilik_yang_sama_bisa_ditambahkan(): void
    {
        [$owner, $toko] = $this->makeUserWithTenant('owner');
        $warung = Tenant::create(['name' => 'Warung Kedua', 'slug' => 'warung-kedua', 'owner_user_id' => $owner->id, 'business_type' => 'fnb',
            'subscription_plan' => 'trial', 'subscription_status' => 'trial']);
        TenantUser::create(['tenant_id' => $warung->id, 'user_id' => $owner->id, 'role' => 'owner']);
        $rina = User::create(['name' => 'Rina', 'email' => 'rina@x.test', 'password' => 'password']);
        TenantUser::create(['tenant_id' => $warung->id, 'user_id' => $rina->id, 'role' => 'kasir']);
        TenantContext::set($toko, 'owner');

        Livewire::actingAs($owner)->test('more.users')->assertSee('Rina')->call('addExisting', $rina->id, 'kasir');
        $this->assertTrue(TenantUser::where('tenant_id', $toko->id)->where('user_id', $rina->id)->exists());
    }

    // BR-4
    public function test_barcode_yang_sudah_dipakai_ditolak_di_form_dan_impor(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->product(['barcode' => '8990000001']);

        Livewire::actingAs($owner)->test('products.form')
            ->set('name', 'Mie Lain')->set('unit', 'pcs')->set('purchase_price', 1000)->set('selling_price', 2000)->set('stock', 1)
            ->set('barcode', '8990000001')->call('save')->assertHasErrors('barcode');
        $this->assertSame(1, Product::count());

        $csv = "name,barcode,unit,purchase_price,selling_price,stock\n"
            ."Kembar Lama,8990000001,pcs,1000,2000,5\n"
            ."Baru A,8990000002,pcs,1000,2000,5\n"
            ."Baru B,8990000002,pcs,1000,2000,5\n"
            ."Rusak,8.99E+12,pcs,1000,2000,5\n"
            ."Tanpa Barcode,,pcs,1000,2000,5\n";
        $c = Livewire::actingAs($owner)->test('products.import')->set('file', $this->fakeUpload($csv));
        $this->assertSame(['Baru A', 'Tanpa Barcode'], array_column($c->get('rows'), 'name'));
        $errors = implode(' | ', array_map(fn ($e) => is_array($e) ? json_encode($e) : $e, $c->get('errors_list')));
        $this->assertStringContainsString('sudah dipakai Indomie', $errors);
        $this->assertStringContainsString('Baru A (baris', $errors);
        $this->assertStringContainsString('rusak oleh Excel', $errors);
    }

    // BR-12
    public function test_stok_keluar_melebihi_stok_ditolak_dan_set_nol_diterima(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product(['stock' => 5]);
        $page = Livewire::actingAs($owner)->test('products.index')->call('openStock', $p->id);

        $page->set('stockType', 'out')->set('stockQty', 8)->call('saveStock')->assertHasErrors('stockQty');
        $this->assertSame(5, $p->fresh()->stock);
        $this->assertSame(0, StockMovement::count());

        $page->set('stockQty', 0)->call('saveStock')->assertHasErrors('stockQty');
        $page->set('stockQty', 2)->call('saveStock')->assertHasNoErrors();
        $this->assertSame(3, $p->fresh()->stock);

        $page->call('openStock', $p->id)->set('stockType', 'adjust')->set('stockQty', 0)->call('saveStock')->assertHasNoErrors();
        $this->assertSame(0, $p->fresh()->stock);
    }

    // LP-16
    public function test_stok_manual_dengan_catatan_berawalan_penjualan_tetap_masuk_log(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product();
        Livewire::actingAs($owner)->test('products.index')->call('openStock', $p->id)
            ->set('stockType', 'out')->set('stockQty', 3)->set('stockNote', 'Penjualan grosir ke Bu Ani')->call('saveStock')->assertHasNoErrors();
        $this->assertSame(1, ActivityLog::where('action', 'stock.changed')->count());

        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 3500);
        $this->assertSame(1, ActivityLog::where('action', 'stock.changed')->count());
    }

    // LP-4
    public function test_untung_tidak_disamakan_dengan_omzet_saat_harga_modal_kosong(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tanpa = $this->product(['name' => 'Tanpa Modal', 'purchase_price' => 0, 'selling_price' => 4000]);
        app(SaleService::class)->checkout([['product_id' => $tanpa->id, 'qty' => 1]], 4000);

        $gap = fn () => SalesReport::costGaps([$tenant->id], now()->startOfDay(), now()->endOfDay())[$tenant->id];
        $this->assertSame(['priced' => 0, 'missing' => 1], $gap());
        Livewire::actingAs($owner)->test('dashboard.index')->assertSee('Isi harga modal');

        app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 1]], 3500);
        $this->assertSame(['priced' => 1, 'missing' => 1], $gap());
        Livewire::actingAs($owner)->test('dashboard.index')->assertDontSee('Isi harga modal')->assertSee('1 barang belum ada harga modal');
        Livewire::actingAs($owner)->test('reports.index')->assertSee('1 barang belum ada harga modal');
    }

    // LP-5
    public function test_laporan_bulan_lalu_cari_nomor_dan_muat_lagi(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $p = $this->product(['stock' => 500]);
        $this->travelTo(now()->subMonthNoOverflow()->startOfMonth()->addDays(3)->setTime(10, 0));
        $lama = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 3500);
        $this->travelBack();
        for ($i = 0; $i < 55; $i++) {
            $baru = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 3500);
        }

        Livewire::actingAs($owner)->test('reports.index')->set('range', 'last_month')
            ->assertSee($lama->invoice_number)->assertDontSee($baru->invoice_number);

        $page = Livewire::actingAs($owner)->test('reports.index')->set('range', 'month')->assertSee('Muat lagi')->assertSee('Menampilkan 50 dari');
        $page->call('loadMore')->assertDontSee('Muat lagi');
        $first = Sale::orderBy('id')->skip(1)->first();
        $page->set('search', $first->invoice_number)->assertSee($first->invoice_number)->assertDontSee($baru->invoice_number === $first->invoice_number ? '###' : $baru->invoice_number);
        $page->set('search', 'tidak-ada-nomor-ini')->assertSee('Tidak ketemu');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\ProductVisual;
use App\Models\Purchase;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BranchService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Services\VisualMatcher;
use App\Support\BusinessHours;
use App\Support\SalesReport;
use App\Support\TenantContext;
use App\Support\TimeZone;
use App\Support\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

/** Laporan & data: tanggal bayar, zona waktu usaha, pelanggan & poin, supplier terhapus, import Excel, contoh foto kamera. */
class LaporanDataTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User, 1:Tenant, 2:Product} */
    private function warung(array $attrs = []): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->forceFill($attrs + ['business_type' => 'fnb', 'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addYear()])->save();
        TenantContext::set($tenant->fresh(), 'owner');

        return [$user, $tenant->fresh(), Product::create(['name' => 'Es Teh', 'selling_price' => 12000, 'purchase_price' => 2000, 'stock' => 0, 'unit' => 'gelas', 'track_stock' => false, 'is_active' => true])];
    }

    private function xlsx(TestResponse $res, string $part): string
    {
        $zip = new ZipArchive;
        $zip->open($res->baseResponse->getFile()->getPathname());

        return (string) $zip->getFromName($part);
    }

    // ---------------------------------------------------------------- LP-13

    public function test_tagihan_bayar_nanti_masuk_laporan_di_hari_dibayar_sama_dengan_shift(): void
    {
        $this->travelTo(Carbon::parse('2026-12-09 21:00'));
        [$user, $tenant, $teh] = $this->warung();
        $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['later' => true, 'label' => 'Budi']);
        $this->assertTrue($r['ok'], json_encode($r));

        // Belum dibayar: kelihatan di daftar hari pesannya, tidak dihitung
        Livewire::actingAs($user)->test('reports.index')->assertViewHas('total', 0)->assertSee('Belum bayar');

        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $shift = app(ShiftService::class)->open($user, 0);
        app(SaleService::class)->settle([Sale::first()->id], 'tunai', 12000, $user);

        Livewire::actingAs($user)->test('dashboard.index')->assertViewHas('totalToday', 12000)->assertViewHas('profitToday', 10000);
        $c = Livewire::actingAs($user)->test('reports.index')->assertViewHas('total', 12000)->assertViewHas('itemsSold', 1)
            ->assertSee('dipesan 9 Des')->assertSee(SalesReport::RULE);
        $this->assertSame(12000, $c->viewData('chart')->firstWhere('label', '09')['value'], 'grafik per jam memakai jam bayar');
        $this->assertSame(12000, app(ShiftService::class)->summary($shift->fresh())['cash']);
        $this->assertSame(12000, SalesReport::byPayment(now()->startOfDay(), now()->endOfDay())['tunai']['total']);

        // Angka kemarin tidak berubah belakangan
        $yesterday = SalesReport::build(...SalesReport::range('custom', '2026-12-09', '2026-12-09'));
        $this->assertSame([0, 0, 0], [$yesterday['total'], $yesterday['itemsSold'], $yesterday['sales']->count()]);

        // Excel: tanggal bayar, dan waktu pesannya di kolom sendiri
        $sheet = $this->xlsx($this->actingAs($user)->get(route('reports.excel', ['period' => 'today']))->assertOk(), 'xl/worksheets/sheet2.xml');
        $this->assertStringContainsString('Waktu pesan', $sheet);
        $serial = fn (string $at) => round((Carbon::parse($at)->getTimestamp() + Carbon::parse($at)->getOffset()) / 86400 + 25569, 8);
        $this->assertStringContainsString('<c r="A2" s="3"><v>'.$serial('2026-12-10 09:00').'</v>', $sheet);
        $this->assertStringContainsString('<c r="P2" s="3"><v>'.$serial('2026-12-09 21:00').'</v>', $sheet);
        $this->get(route('reports.print', ['period' => 'today']))->assertOk()->assertSee('Dipesan 9 Des')->assertSee(SalesReport::RULE);
    }

    public function test_toko_tidak_melihat_aturan_bayar_nanti_dan_transaksi_selesai_selalu_punya_tanggal_bayar(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($owner)->test('reports.index')->assertDontSee('bayar nanti');

        $at = now()->subDays(3)->startOfSecond();
        $sale = tap(new Sale(['invoice_number' => 'A-1', 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai']))->forceFill(['created_at' => $at]);
        $sale->save();
        $this->assertTrue($sale->fresh()->paid_at->equalTo($at));
        $open = Sale::create(['invoice_number' => 'A-2', 'total_amount' => 5000, 'paid_amount' => 0, 'change_amount' => 0, 'payment_method' => 'belum', 'status' => Sale::STATUS_OPEN]);
        $this->assertNull($open->fresh()->paid_at);

        // Data lama: transaksi selesai tanpa paid_at diisi tanggal transaksinya, tagihan terbuka dibiarkan
        DB::table('sales')->update(['paid_at' => null]);
        $migration = require database_path('migrations/2026_12_24_110000_count_sales_on_payment_date.php');
        $migration->down();
        $migration->up();
        $this->assertTrue($sale->fresh()->paid_at->equalTo($at));
        $this->assertNull($open->fresh()->paid_at);
    }

    public function test_jam_ramai_memakai_jam_pesan(): void
    {
        [, $tenant] = $this->warung();
        $rows = [];
        for ($i = 0; $i < 120; $i++) {
            $at = Carbon::parse('2026-11-01 12:00')->addDays($i % 20);
            $rows[] = ['tenant_id' => $tenant->id, 'invoice_number' => 'J-'.$i, 'total_amount' => 1000, 'paid_amount' => 1000, 'change_amount' => 0, 'payment_method' => 'tunai',
                'status' => 'completed', 'source' => 'cashier', 'created_at' => $at, 'paid_at' => $at->copy()->addHours(6)];
        }
        DB::table('sales')->insert($rows);
        $hours = BusinessHours::between(Carbon::parse('2026-11-01'), Carbon::parse('2026-11-20'))['hours'];
        $this->assertSame([12], $hours->filter()->keys()->all());
    }

    // ---------------------------------------------------------------- LP-9

    public function test_batas_hari_dan_jam_mengikuti_zona_waktu_usaha(): void
    {
        // 00.30 WITA tanggal 11 = 23.30 WIB tanggal 10
        $this->travelTo(Carbon::parse('2026-12-11 00:30', 'Asia/Makassar'));
        [$user, , $teh] = $this->warung(['timezone' => 'Asia/Makassar']);
        $this->assertSame('Asia/Makassar', config('app.timezone'));

        $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 12000]);
        $this->assertStringStartsWith('INV-20261211-0001', $r['sale']['invoice']);
        $this->assertSame('2026-12-11 00:30', Sale::first()->paid_at->format('Y-m-d H:i'));

        $c = Livewire::actingAs($user)->test('dashboard.index')->assertViewHas('totalToday', 12000);
        $this->assertSame(0, $c->viewData('peakHour'));
        [$from, $to] = SalesReport::range('today');
        $this->assertSame(['2026-12-11 00:00 +08:00', '2026-12-11 23:59 +08:00'], [$from->format('Y-m-d H:i P'), $to->format('Y-m-d H:i P')]);

        // Usaha lain dan proses tanpa usaha (cron, panel admin) kembali ke WIB
        TenantContext::clear();
        $this->assertSame(['Asia/Jakarta', 'Asia/Jakarta'], [config('app.timezone'), date_default_timezone_get()]);
        TenantContext::set(new Tenant(['name' => 'Belum memilih']));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_zona_waktu_dipilih_di_pengaturan_dan_langsung_berlaku(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        Livewire::actingAs($owner)->test('more.settings')->assertSet('timezone', 'Asia/Jakarta')
            ->set('timezone', 'Europe/Paris')->call('save')->assertHasErrors('timezone')
            ->set('timezone', 'Asia/Jayapura')->call('save')->assertHasNoErrors();

        $this->assertSame('Asia/Jayapura', $tenant->fresh()->timezone);
        $this->assertSame('Asia/Jayapura', config('app.timezone'));
        // Cabang & usaha baru ikut toko asalnya
        $this->assertSame('Asia/Jayapura', app(BranchService::class)->create($owner, $tenant->fresh(), ['name' => 'Cabang Sentani'])->timezone);
    }

    public function test_pendaftaran_memakai_zona_waktu_hp(): void
    {
        $user = User::create(['name' => 'Andi', 'email' => 'andi@example.test', 'password' => 'password']);
        $user->forceFill(['email_verified_at' => now()])->save();
        Livewire::actingAs($user)->test('onboarding.create-store')
            ->set('browserZone', 'Asia/Makassar')->set('businessType', 'fnb')->set('name', 'Coto Andi')->call('submit');
        $this->assertSame('Asia/Makassar', Tenant::where('name', 'Coto Andi')->value('timezone'));

        $this->assertSame(['Asia/Jakarta', 'Asia/Makassar', 'Asia/Jayapura', null, null],
            array_map(TimeZone::fromBrowser(...), ['Asia/Pontianak', 'Asia/Ujung_Pandang', 'Asia/Jayapura', 'Europe/Paris', '']));
    }

    public function test_nomor_invoice_melanjutkan_nomor_terakhir_walau_transaksinya_pindah_hari(): void
    {
        $this->travelTo(Carbon::parse('2026-12-11 10:00'));
        [$user, , $teh] = $this->warung();
        foreach ([1, 2] as $n) {
            $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 12000]);
        }
        // Zona waktu diganti: satu transaksi sekarang terhitung kemarin, nomornya tetap
        Sale::where('invoice_number', 'INV-20261211-0001')->update(['created_at' => '2026-12-10 23:30:00']);
        $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 12000]);
        $this->assertSame('INV-20261211-0003', $r['sale']['invoice'] ?? json_encode($r));
    }

    public function test_mysql_waktu_yang_sudah_tersimpan_tetap_saat_yang_sama(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('Hanya di MySQL: SQLite menyimpan jam apa adanya, tanpa zona waktu.');
        }
        $server = DB::selectOne('SELECT @@session.time_zone AS z')->z;
        [$user, $tenant] = $this->warung();
        $sale = Sale::create(['invoice_number' => 'W-1', 'total_amount' => 5000, 'paid_amount' => 5000, 'change_amount' => 0, 'payment_method' => 'tunai',
            'paid_at' => '2026-12-10 23:30:00', 'delivery_at' => '2026-12-12 09:00:00']);
        $booking = Reservation::create(['guest_name' => 'Ani', 'party_size' => 2, 'reserved_at' => '2026-12-12 19:00:00', 'status' => 'booked']);

        $tenant->update(['timezone' => 'Asia/Makassar']);
        TenantContext::set($tenant->fresh(), 'owner');
        $this->assertSame('2026-12-11 00:30', $sale->fresh()->paid_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-11', DB::selectOne('SELECT DATE(paid_at) AS d FROM sales WHERE id = ?', [$sale->id])->d);
        $this->assertSame(1, Sale::paidBetween(Carbon::parse('2026-12-11'), Carbon::parse('2026-12-11')->endOfDay())->count());
        // Jam yang diketik orang tidak bergeser
        $this->assertSame(['2026-12-12 09:00', '2026-12-12 19:00'], [$sale->fresh()->delivery_at->format('Y-m-d H:i'), $booking->fresh()->reserved_at->format('Y-m-d H:i')]);

        // Ditulis di WITA, dibaca lagi di WIB (cron, panel admin)
        $shift = app(ShiftService::class)->open($user, 0);
        $opened = $shift->fresh()->opened_at->getTimestamp();
        $this->assertEqualsWithDelta(time(), $opened, 5);
        DB::reconnect();   // koneksi putus: zonanya tetap WITA
        $this->assertSame('+0', substr(DB::selectOne('SELECT @@session.time_zone AS z')->z, 0, 2));
        TenantContext::clear();
        $this->assertSame($server, DB::selectOne('SELECT @@session.time_zone AS z')->z);
    }

    // ---------------------------------------------------------------- SP-11

    public function test_paket_gratis_toko_pelanggan_dapat_poin_di_kasir_tanpa_hutang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);
        TenantContext::set($tenant->fresh(), 'owner');
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 1]);
        $rina = Customer::create(['name' => 'Bu Rina', 'phone' => '0811']);
        $beras = Product::create(['name' => 'Beras', 'selling_price' => 30000, 'purchase_price' => 25000, 'stock' => 5, 'unit' => 'kg', 'is_active' => true]);

        $pos = Livewire::actingAs($owner)->test('sales.pos')->call('addToCart', $beras->id)
            ->set('showCustomerPicker', true)->assertSee('Bu Rina')
            ->call('selectCustomer', $rina->id)->assertSee('Pakai poin')->assertDontSee('Bayar nanti (hutang)');
        $pos->set('payAsDebt', true)->set('paid', 0)->call('save');
        $this->assertSame(0, Sale::count(), 'hutang tetap ditolak di Gratis');

        $pos->set('payAsDebt', false)->set('paid', 30000)->call('save');
        $this->assertSame([1, 3], [Sale::count(), (int) $rina->fresh()->points]);
    }

    // ---------------------------------------------------------------- BR-22

    public function test_supplier_dihapus_namanya_tetap_di_pembelian_lama(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $supplier = Supplier::create(['name' => 'PT Sumber Rejeki']);
        $posted = Purchase::create(['reference_number' => 'PO-1', 'supplier_id' => $supplier->id, 'user_id' => $owner->id, 'total_amount' => 1000, 'status' => 'posted']);
        $draft = Purchase::create(['reference_number' => 'PO-2', 'supplier_id' => $supplier->id, 'user_id' => $owner->id, 'total_amount' => 1000, 'status' => 'draft']);

        Livewire::actingAs($owner)->test('suppliers.index')->assertSee('Pembelian lama tetap mencatat namanya')->call('delete', $supplier->id)->assertDontSee('PT Sumber Rejeki');

        $this->assertSame($supplier->id, $posted->fresh()->supplier_id);
        Livewire::actingAs($owner)->test('purchases.index')->assertSee('PT Sumber Rejeki')->assertDontSee('Tanpa supplier');
        Livewire::actingAs($owner)->test('purchases.show', ['id' => $posted->id])->assertSee('PT Sumber Rejeki');
        // Draf lama masih menyebut suppliernya; pembelian baru tidak bisa memilihnya
        $this->assertStringContainsString('sudah dihapus', Livewire::actingAs($owner)->test('purchases.create', ['id' => $draft->id])->html());
        $this->assertStringNotContainsString('PT Sumber Rejeki', Livewire::actingAs($owner)->test('purchases.create')->html());
    }

    // ---------------------------------------------------------------- BR-19

    /** File seperti buatan Excel: teks di sharedStrings, angka panjang berpangkat, lembar pertama disembunyikan, ada baris kosong. */
    private function excelFile(string $sheet, string $before = ''): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xls');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $ns = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';
        $zip->addFromString('xl/workbook.xml', $before.'<workbook '.$ns.' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .'<sheet name="Catatan" sheetId="1" state="hidden" r:id="rId7"/><sheet name="Barang" sheetId="2" r:id="rId3"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId7" Type="x" Target="worksheets/sheet1.xml"/><Relationship Id="rId3" Type="x" Target="/xl/worksheets/barang.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst '.$ns.'><si><t>Nama</t></si><si><t>Barcode</t></si><si><t>Harga beli *</t></si><si><t>Harga jual</t></si><si><t>Stok</t></si>'
            .'<si><r><rPr><b/></rPr><t xml:space="preserve">Indomie </t></r><r><t>Goreng</t></r><rPh sb="0" eb="1"><t>XX</t></rPh></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet '.$ns.'><sheetData><row r="1"><c r="A1"><v>1</v></c></row></sheetData></worksheet>');
        $zip->addFromString('xl/worksheets/barang.xml', '<worksheet '.$ns.'><sheetData>'.$sheet.'</sheetData></worksheet>');
        $zip->close();

        return tap((string) file_get_contents($path), fn () => unlink($path));
    }

    public function test_import_langsung_dari_file_excel(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $file = $this->excelFile('<row r="2"><c r="A2" t="s"><v>0</v></c><c r="B2" t="s"><v>1</v></c><c r="C2" t="s"><v>2</v></c><c r="D2" t="s"><v>3</v></c><c r="E2" t="s"><v>4</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>5</v></c><c r="B3"><v>8.990010100015E12</v></c><c r="C3"><v>2500</v></c><c r="D3"><f>C3+1000</f><v>3500</v></c><c r="E3"><v>50</v></c></row>'
            .'<row r="5"><c r="A5" t="inlineStr"><is><t>Gula &amp; Teh</t></is></c><c r="C5"><v>1.125</v></c><c r="D5" t="str"><v>17.500</v></c><c r="E5"><v>0.30000000000000004</v></c></row>'
            .'<row r="6"><c r="A6" t="inlineStr"><is><t>Tanpa harga</t></is></c><c r="E6"><v>4</v></c></row>');

        $c = Livewire::actingAs($owner)->test('products.import')->set('file', $this->fakeUpload($file, 'daftar.xlsx', 'application/zip'))->assertHasNoErrors();
        $this->assertSame([
            ['Indomie Goreng', '8990010100015', 2500, 3500, 50, 3],
            ['Gula & Teh', null, 1, 17500, 0, 5],   // 1,125 bukan seribu seratus dua puluh lima
        ], array_map(fn ($r) => [$r['name'], $r['barcode'], $r['purchase_price'], $r['selling_price'], $r['stock'], $r['row']], $c->get('rows')));
        $this->assertSame([['row' => 6, 'message' => 'Harga beli bukan angka (Tanpa harga)']], $c->get('errors_list'));

        $c->call('importRows')->assertRedirect(route('products'));
        $this->assertSame('8990010100015', Product::where('name', 'Indomie Goreng')->value('barcode'));
    }

    public function test_contoh_excel_kolom_barcode_berformat_teks(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, base64_decode(Livewire::actingAs($owner)->test('products.import')->call('downloadTemplate')->effects['download']['content']));
        $rows = XlsxReader::rows($path);
        $this->assertSame(['Nama', 'Barcode', 'Satuan', 'Harga beli', 'Harga jual', 'Stok', 'Stok minimum', 'Kategori'], $rows[1]);
        $this->assertSame(['Indomie Goreng', '8990010100015', 'pcs', 2500, 3500, 50, 10, 'Makanan'], $rows[2]);

        $zip = new ZipArchive;
        $zip->open($path);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);
        $this->assertStringContainsString('<col min="2" max="2" width="18" customWidth="1" style="5"/>', $sheet, 'sel barcode yang masih kosong juga berformat Teks');
        $this->assertStringContainsString('<c r="B2" t="inlineStr" s="5">', $sheet);
    }

    public function test_file_excel_rusak_atau_berisi_doctype_ditolak(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $good = $this->excelFile('<row r="1"><c r="A1" t="s"><v>0</v></c></row>');
        foreach (["PK\x03\x04rusak", substr($good, 0, 400), $this->excelFile('<row r="1"><c r="A1">'), $this->excelFile('', '<!DOCTYPE x [<!ENTITY a "b">]>')] as $i => $bad) {
            Livewire::actingAs($owner)->test('products.import')->set('file', $this->fakeUpload($bad, 'daftar.xlsx'))
                ->assertHasErrors('file')->assertSee('Coba simpan ulang filenya')->assertSet('previewed', false);
        }
    }

    // ---------------------------------------------------------------- BR-18

    /** @return list<float> */
    private function vector(int $axis, int $seed, int $dim = 256): array
    {
        mt_srand($seed);
        $v = array_map(fn ($i) => ($i === $axis ? 1.0 : 0.0) + (mt_rand() / mt_getrandmax() - .5) * .1, range(0, $dim - 1));
        $norm = sqrt(array_sum(array_map(fn ($x) => $x * $x, $v)));

        return array_map(fn ($x) => $x / $norm, $v);
    }

    public function test_contoh_foto_disimpan_ringkas_tanpa_cache_dan_data_lama_ikut_dirapikan(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $aqua = Product::create(['name' => 'Aqua', 'selling_price' => 4000, 'purchase_price' => 3000, 'stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $teh = Product::create(['name' => 'Teh', 'selling_price' => 4000, 'purchase_price' => 3000, 'stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        $matcher = app(VisualMatcher::class);
        $matcher->store($aqua, [$v = $this->vector(3, 1)], 'teach');
        $matcher->store($teh, [$this->vector(90, 2)], 'teach');
        $this->assertSame(256, strlen(base64_decode(ProductVisual::first()->vector)), '1 byte per angka');

        $query = $this->vector(3, 9);
        $exact = array_sum(array_map(fn ($a, $b) => $a * $b, $v, $query));
        Cache::shouldReceive('remember')->never();
        $match = $matcher->match($tenant->id, $query);
        $this->assertSame(['Aqua'], array_column($match, 'name'));
        $this->assertEqualsWithDelta($exact, $match[0]['score'], .003);

        // Baris lama masih 4 byte per angka
        ProductVisual::where('product_id', $aqua->id)->update(['vector' => base64_encode(pack('g*', ...$v))]);
        $this->assertSame([], $matcher->match($tenant->id, $query));
        $migration = require database_path('migrations/2026_12_24_140000_shrink_product_visuals.php');
        $migration->up();
        $migration->up();   // diulang: tidak merusak yang sudah ringkas
        $this->assertEqualsWithDelta($exact, $matcher->match($tenant->id, $query)[0]['score'], .003);
        $migration->down();
        $this->assertSame(1024, strlen(base64_decode(ProductVisual::first()->vector)));
    }

    public function test_toko_penuh_mengurangi_barang_yang_contohnya_paling_banyak(): void
    {
        [, $tenant] = $this->makeUserWithTenant('owner');
        $make = fn (string $name) => Product::create(['name' => $name, 'selling_price' => 1, 'purchase_price' => 1, 'stock' => 1, 'unit' => 'pcs', 'is_active' => true]);
        [$banyak, $sedikit, $baru] = [$make('Banyak'), $make('Sedikit'), $make('Baru')];
        $row = fn (Product $p) => ['tenant_id' => $tenant->id, 'product_id' => $p->id, 'dim' => 4, 'vector' => 'AAAA', 'source' => 'teach'];
        foreach (array_chunk([...array_fill(0, VisualMatcher::PER_STORE - 3, $row($banyak)), ...array_fill(0, 3, $row($sedikit))], 1000) as $rows) {
            DB::table('product_visuals')->insert($rows);
        }

        app(VisualMatcher::class)->store($baru, [$this->vector(1, 1), $this->vector(1, 2)], 'teach');
        $this->assertEquals([$banyak->id => VisualMatcher::PER_STORE - 5, $sedikit->id => 3, $baru->id => 2], app(VisualMatcher::class)->counts($tenant->id));
    }
}

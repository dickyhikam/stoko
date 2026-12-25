<?php

use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\LoyaltyProgram;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Models\User;
use App\Services\OrderService;
use App\Support\FloorPlan;
use App\Support\FnbMenu;
use App\Support\PaymentMethods;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC warung bagian depan — test bukti (throwaway).
 * Tiap test LULUS berarti perilaku bermasalah yang ditulis di LAPORAN.md memang terjadi.
 * Jalankan dari root project: vendor/bin/phpunit <path file ini>
 */
class WarungDepanQcTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:\App\Models\Tenant,2:Product,3:DiningTable,4:ModifierGroup} */
    private function warung(string $role = 'owner'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung Uji');
        $tenant->update(['business_type' => 'fnb']);

        $level = ModifierGroup::create(['name' => 'Level', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $level->modifiers()->createMany([['name' => 'Level 1', 'price' => 0], ['name' => 'Level 5', 'price' => 1000]]);
        $mie = Product::create(['name' => 'Mie Ayam', 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
        $mie->modifierGroups()->attach($level->id, ['sort_order' => 0]);

        $table = DiningTable::create(['name' => 'Meja 1']);

        return [$user, $tenant, $mie, $table, $level];
    }

    private function line(Product $p, ModifierGroup $level, int $qty = 1, string $levelName = 'Level 1'): array
    {
        return ['product_id' => $p->id, 'qty' => $qty, 'modifiers' => [$level->modifiers()->where('name', $levelName)->value('id') => 1]];
    }

    private function asGuest(): void
    {
        auth()->logout();
        TenantContext::clear();
    }

    // ---------------------------------------------------------------- K1

    public function test_k1_meja_dinonaktifkan_saat_ada_tagihan_tagihannya_hilang_dari_halaman_meja(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        DiningTable::create(['name' => 'Meja 2']);

        $res = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'later' => true]);
        $this->assertTrue($res['ok'], json_encode($res));
        $this->assertTrue($res['sale']['open']);

        // Sebelum: tagihan terlihat di meja
        Livewire::actingAs($owner)->test('fnb.tables')->assertSee('Belum bayar Rp 12.000');

        // Owner mematikan sakelar "Meja dipakai": tidak ditolak, tidak ada peringatan apa pun
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('toggle', $table->id)->assertNotDispatched('toast');
        $this->assertFalse($table->fresh()->is_active);
        $this->assertSame(1, Sale::open()->count(), 'tagihan masih belum dibayar di database');

        // Sesudah: tagihan tidak muncul di mana pun di halaman Meja & Tagihan
        $page = Livewire::actingAs($owner)->test('fnb.tables');
        $page->assertDontSee('12.000')->assertDontSee('Tagihan tanpa meja')->assertDontSee('Meja 1');
        // ...dan jendela tagihannya tidak bisa dibuka
        $page->call('open', 't:'.$table->id)->assertDontSee('pesanan belum dibayar');
        $page->call('open', 's:'.$res['sale']['id'])->assertDontSee('pesanan belum dibayar');

        // Pembanding: menghapus meja yang sama DITOLAK dengan benar
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('delete', $table->id)
            ->assertDispatched('toast', message: 'Masih ada tagihan belum dibayar di meja ini');
    }

    // ---------------------------------------------------------------- K2

    public function test_k2_pesanan_yang_masih_diproses_hilang_dari_papan_dan_denah_tepat_tengah_malam(): void
    {
        $this->travelTo(now()->setTime(23, 50, 0));
        [$owner, , $mie, $table, $level] = $this->warung();

        // Pesanan dibayar langsung jam 23.50, masih "Menunggu" di dapur
        $res = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'paid' => 12000]);
        $this->assertTrue($res['ok'], json_encode($res));

        Livewire::actingAs($owner)->test('fnb.orders')->assertSee('Mie Ayam')->assertSee('Mulai masak');
        $this->assertSame('Pesanan diproses', FloorPlan::statuses(DiningTable::all())[$table->id]['detail']);

        $this->travelTo(now()->addMinutes(15));   // 00.05 hari berikutnya
        $this->assertSame('waiting', Sale::first()->fulfillment_status, 'di database pesanan masih menunggu');

        Livewire::actingAs($owner)->test('fnb.orders')->assertDontSee('Mie Ayam')->assertDontSee('Mulai masak');
        $this->assertSame('Kosong', FloorPlan::statuses(DiningTable::all())[$table->id]['detail']);
    }

    public function test_k2b_pesanan_saya_milik_pembeli_kosong_setelah_tengah_malam_walau_belum_bayar(): void
    {
        $this->travelTo(now()->setTime(23, 50, 0));
        [, , $mie, $table, $level] = $this->warung();
        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        $res = Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', [$this->line($mie, $level)], 'Budi')->effects['returns'][0];
        $this->assertTrue($res['ok'], json_encode($res));
        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertSee('Belum dibayar')->assertSee('Mie Ayam');

        $this->travelTo(now()->addMinutes(15));
        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertDontSee('Belum dibayar')->assertDontSee('Mie Ayam');
        $this->assertSame(1, Sale::withoutGlobalScopes()->where('status', Sale::STATUS_OPEN)->count());
    }

    // ---------------------------------------------------------------- K3

    public function test_k3_setelah_batal_jendela_tagihan_muncul_sendiri_saat_pesanan_baru_masuk(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $first = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'later' => true]);

        $page = Livewire::actingAs($owner)->test('fnb.tables')
            ->call('open', 't:'.$table->id)->assertSee('1 pesanan belum dibayar')
            ->call('cancel', $first['sale']['id'], 'pembeli tidak jadi')
            ->assertDontSee('pesanan belum dibayar')          // jendela tertutup karena tagihan kosong
            ->assertSet('bill', 't:'.$table->id);              // ...tapi "tagihan yang sedang dibuka" tidak direset

        // Beberapa menit kemudian pembeli lain di meja itu memesan lewat QR
        app(OrderService::class)->placeSelfOrder($table->fresh(), [$this->line($mie, $level)], 'Budi');

        // Refresh otomatis 15 detik: jendela tagihan terbuka sendiri menutupi layar kasir
        $page->call('$refresh')->assertSee('1 pesanan belum dibayar');
    }

    public function test_k3_pembanding_setelah_bayar_jendela_tidak_muncul_sendiri(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $first = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'later' => true]);

        $page = Livewire::actingAs($owner)->test('fnb.tables')
            ->call('open', 't:'.$table->id)
            ->call('pay', [$first['sale']['id']], 'tunai', 12000)
            ->assertSet('bill', null);

        app(OrderService::class)->placeSelfOrder($table->fresh(), [$this->line($mie, $level)], 'Budi');
        $page->call('$refresh')->assertDontSee('pesanan belum dibayar');
    }

    // ---------------------------------------------------------------- K4

    public function test_k4_pesan_dari_meja_saat_browser_login_akun_warung_lain_tercatat_atas_nama_user_itu(): void
    {
        [, $tenantA, $mie, $table, $level] = $this->warung();
        $line = $this->line($mie, $level);

        // Pemilik usaha LAIN (juga pengguna Tosellba) makan di warung A dan scan QR dari HP yang sedang login
        [$stranger, $tenantB] = $this->makeUserWithTenant('owner', 'Toko Orang Lain');
        $this->actingAs($stranger);
        TenantContext::clear();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        $res = Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', [$line], 'Tamu')->effects['returns'][0];
        $this->assertTrue($res['ok'], json_encode($res));

        $sale = Sale::withoutGlobalScopes()->first();
        $this->assertSame($tenantA->id, $sale->tenant_id);
        $this->assertSame($stranger->id, $sale->user_id, 'pesanan warung A tercatat atas nama user dari usaha lain');
        $this->assertNotSame($tenantA->id, $tenantB->id);
    }

    // ---------------------------------------------------------------- K5

    public function test_k5_galat_database_ditampilkan_mentah_ke_pembeli_di_halaman_publik(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $mie->update(['purchase_price' => 7500]);   // harga modal (rahasia pemilik)
        $line = $this->line($mie, $level) + ['group_no' => 70000];

        // Tiruan batas kolom di MySQL: sale_items.group_no = SMALLINT UNSIGNED (maks 65535) + mode strict.
        // SQLite tidak punya batas angka, jadi galat "Out of range" ditiru dengan trigger.
        // Dijalankan di MySQL: trigger tiruan dilewati, yang diuji perilaku MySQL yang asli.
        if (DB::getDriverName() === 'sqlite') {
            DB::unprepared("CREATE TRIGGER qc_group_no BEFORE INSERT ON sale_items WHEN NEW.group_no > 65535
                BEGIN SELECT RAISE(ABORT, 'Out of range value for column group_no'); END");
        }

        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        $res = Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', [$line], 'Iseng')->effects['returns'][0];

        $this->assertFalse($res['ok']);
        $this->assertStringContainsString('SQLSTATE', $res['message']);
        $this->assertStringContainsString('insert into', $res['message']);
        $this->assertStringContainsString('purchase_price', $res['message']);
        $this->assertStringContainsString('7500', $res['message'], 'harga modal ikut tampil ke pembeli');
        fwrite(STDERR, "\n[K5] pesan yang dikirim ke HP pembeli:\n".$res['message']."\n");
    }

    // ---------------------------------------------------------------- K6

    public function test_k6_susun_otomatis_menumpuk_meja_kalau_lebih_dari_16_meja_di_satu_area(): void
    {
        [$owner] = $this->warung();   // sudah ada "Meja 1"
        Livewire::actingAs($owner)->test('fnb.tables-manage')->set('bulkCount', 19)->call('addBulk');
        $this->assertSame(20, DiningTable::count());

        $tables = DiningTable::active()->ordered()->get();
        $layout = FloorPlan::layout($tables);
        $id = fn (string $name) => $tables->firstWhere('name', $name)->id;

        // Baris ke-4 (Meja 13-16) menimpa sebagian baris ke-3 (Meja 9-12)
        $this->assertSame(460, $layout[$id('Meja 9')]['y']);
        $this->assertSame(530, $layout[$id('Meja 13')]['y']);
        $this->assertLessThan($layout[$id('Meja 9')]['y'] + $layout[$id('Meja 9')]['h'], $layout[$id('Meja 13')]['y']);

        // Baris ke-5 (Meja 17-20) persis di atas baris ke-4: posisi sama persis
        foreach ([13 => 17, 14 => 18, 15 => 19, 16 => 20] as $a => $b) {
            $this->assertSame($layout[$id('Meja '.$a)], $layout[$id('Meja '.$b)], "Meja $a dan Meja $b bertumpuk");
        }
    }

    // ---------------------------------------------------------------- K7

    public function test_k7_reservasi_tanpa_meja_tidak_bisa_didudukkan_lewat_tombol_tamu_datang(): void
    {
        [$owner] = $this->warung();

        $page = Livewire::actingAs($owner)->test('fnb.reservations')->call('create')
            ->set('guestName', 'Bu Rina')->set('partySize', 2)
            ->set('formDate', now()->addDay()->toDateString())->set('formTime', '19:00')
            ->set('tableId', '')                                  // pilihan "Tentukan saat tamu datang"
            ->call('save')->assertHasNoErrors();

        $r = Reservation::first();
        $this->assertNotNull($r);
        $this->assertNull($r->dining_table_id);

        // Halaman Reservasi: tombol "Tamu datang"
        $page->call('seat', $r->id)->assertDispatched('toast', message: 'Pilih meja untuk tamu ini');
        $this->assertSame('booked', $r->fresh()->status);

        // Halaman Meja & Tagihan: tombol "Datang" di "Reservasi hari ini"
        Livewire::actingAs($owner)->test('fnb.tables')->call('seat', $r->id)
            ->assertDispatched('toast', message: 'Pilih meja untuk tamu ini');
        $this->assertSame('booked', $r->fresh()->status);
    }

    // ---------------------------------------------------------------- K8

    public function test_k8_jam_bawaan_form_reservasi_di_luar_daftar_jam(): void
    {
        $this->travelTo(now()->setTime(23, 10, 0));
        [$owner] = $this->warung();

        $page = Livewire::actingAs($owner)->test('fnb.reservations')->call('create')->assertSet('formTime', '00:00');
        $this->assertArrayNotHasKey('00:00', $page->viewData('times'));
        $this->assertSame(now()->toDateString(), $page->get('formDate'));

        // Kasir hanya mengisi nama lalu simpan: ditolak dengan pesan jam sudah lewat
        $page->set('guestName', 'Bu Rina')->call('save')->assertHasErrors('formTime');
        $this->assertSame(0, Reservation::count());
    }

    public function test_k8b_jam_bawaan_0600_tersimpan_walau_tidak_ada_di_daftar_jam(): void
    {
        $this->travelTo(now()->setTime(5, 30, 0));
        [$owner] = $this->warung();

        $page = Livewire::actingAs($owner)->test('fnb.reservations')->call('create')->assertSet('formTime', '06:00');
        $this->assertArrayNotHasKey('06:00', $page->viewData('times'));
        $page->set('guestName', 'Bu Rina')->call('save')->assertHasNoErrors();
        $this->assertSame('06:00', Reservation::first()->reserved_at->format('H:i'));
    }

    // ---------------------------------------------------------------- K10

    public function test_k10_grup_wajib_yang_semua_pilihannya_tidak_tersedia_membuat_menu_tidak_bisa_dijual(): void
    {
        [$owner, , $mie, , $level] = $this->warung();

        // Owner membuka grup "Level" lalu menghilangkan semua centang "tersedia" (sedang habis) dan menyimpan
        $form = Livewire::actingAs($owner)->test('fnb.menu-options')->call('openGroup', $level->id);
        foreach (array_keys($form->get('options')) as $i) {
            $form->set("options.$i.is_active", false);
        }
        $form->call('saveGroup')->assertHasNoErrors()->assertDispatched('toast', message: 'Grup pilihan disimpan');
        $this->assertSame(0, $level->modifiers()->where('is_active', true)->count());

        // Di kasir & halaman QR: menu tampil biasa, tanpa lembar pilihan, tidak bertanda HABIS
        $p = collect(FnbMenu::forCart()['products'])->firstWhere('id', $mie->id);
        $this->assertCount(0, $p['groups']);
        $this->assertFalse($p['out']);

        // ...tapi saat disimpan ditolak, padahal tidak ada yang bisa dipilih
        $res = $this->fnbCheckout($owner, [['product_id' => $mie->id, 'qty' => 1, 'modifiers' => []]], ['paid' => 12000]);
        $this->assertFalse($res['ok']);
        $this->assertSame('Level untuk Mie Ayam belum dipilih', $res['message']);
    }

    // ---------------------------------------------------------------- K12

    public function test_k12_gambar_qris_tetap_tampil_ke_pembeli_walau_qris_dimatikan(): void
    {
        [, $tenant, $mie, $table, $level] = $this->warung();
        $tenant->update(['qris_image_path' => 'qris/lama.png', 'payment_settings' => ['qris' => false]]);
        $this->assertFalse(PaymentMethods::isEnabled($tenant->fresh(), 'qris'));

        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');
        $res = Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', [$this->line($mie, $level)], 'Budi')->effects['returns'][0];
        $this->assertTrue($res['ok'], json_encode($res));

        Livewire::test('self-order.status', ['token' => $table->qr_token])
            ->assertSee('scan QRIS di bawah')
            ->assertSeeHtml('qris/lama.png');
    }

    // ---------------------------------------------------------------- K13

    public function test_k13_pesanan_ojol_dengan_member_terbawa_tetap_memberi_poin(): void
    {
        [$owner, , $mie, , $level] = $this->warung();
        SalesChannel::forTenant()['gofood']->update(['is_active' => true, 'markup_percent' => 20, 'round_to' => 500]);
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000]);
        $member = Customer::create(['name' => 'Bu Rina']);

        // Yang dikirim keranjang kasir kalau member sudah dipilih lalu pindah ke "Ojol" (blok member tersembunyi)
        $res = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['channel' => 'gofood', 'method' => 'gofood', 'customer_id' => $member->id]);
        $this->assertTrue($res['ok'], json_encode($res));
        $this->assertSame('GoFood', $res['sale']['channel']);
        $this->assertGreaterThan(0, $res['sale']['points']);
        $this->assertGreaterThan(0, $member->fresh()->points);
    }

    // ---------------------------------------------------------------- K2c

    public function test_k2c_pesanan_dengan_jadwal_kirim_besok_tidak_ada_di_papan_pada_hari_kirimnya(): void
    {
        $this->travelTo(now()->setTime(15, 0, 0));
        [$owner, , $mie, , $level] = $this->warung();
        $besok = now()->addDay()->format('Y-m-d').' 10:00';

        $res = $this->fnbCheckout($owner, [$this->line($mie, $level, 20)], [
            'paid' => 240000, 'order_type' => 'takeaway', 'label' => 'Bu RT', 'delivery_at' => $besok, 'order_note' => 'nasi kotak arisan',
        ]);
        $this->assertTrue($res['ok'], json_encode($res));

        // Hari ini (hari pesanan dicatat): tampil di papan lengkap dengan jadwal kirimnya
        Livewire::actingAs($owner)->test('fnb.orders')->assertSee('Bu RT')->assertSee('Kirim');

        // Besok jam 07.00 (hari kirim): papan kosong, padahal pesanan belum dimasak
        $this->travelTo(now()->addDay()->setTime(7, 0, 0));
        Livewire::actingAs($owner)->test('fnb.orders')->assertDontSee('Bu RT')->assertDontSee('nasi kotak arisan');
        $this->assertSame('waiting', Sale::first()->fulfillment_status);
    }

    // ---------------------------------------------------------------- K9 (hanya MySQL)

    public function test_k9_tambah_meja_sekaligus_gagal_kalau_sudah_ada_nama_meja_huruf_kecil(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('Hanya terjadi di MySQL (indeks unik tidak membedakan huruf besar/kecil). Di SQLite tidak bisa dibuktikan.');
        }
        [$owner, , , $table] = $this->warung();
        $table->update(['name' => 'meja 1']);   // owner mengetik sendiri dengan huruf kecil

        $this->expectException(\Illuminate\Database\QueryException::class);
        Livewire::actingAs($owner)->test('fnb.tables-manage')->set('bulkCount', 3)->call('addBulk');
    }

    // ---------------------------------------------------------------- K14

    public function test_k14_hapus_atau_nonaktifkan_meja_yang_punya_reservasi_mendatang_tanpa_peringatan(): void
    {
        [$owner, , , $table] = $this->warung();
        $m2 = DiningTable::create(['name' => 'Meja 2']);
        $svc = app(\App\Services\ReservationService::class);
        $r1 = $svc->save(['guest_name' => 'Bu Rina', 'party_size' => 4, 'reserved_at' => now()->addDay()->setTime(19, 0)->toDateTimeString(), 'dining_table_id' => $table->id]);
        $r2 = $svc->save(['guest_name' => 'Pak Joko', 'party_size' => 2, 'reserved_at' => now()->addDay()->setTime(19, 0)->toDateTimeString(), 'dining_table_id' => $m2->id]);

        // Hapus Meja 1: langsung "Meja dihapus", reservasi Bu Rina diam-diam kehilangan mejanya
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('delete', $table->id)->assertDispatched('toast', message: 'Meja dihapus');
        $this->assertNull($r1->fresh()->dining_table_id);
        $this->assertSame('booked', $r1->fresh()->status);

        // Nonaktifkan Meja 2: tanpa peringatan; saat tamu datang ditolak "Meja tidak ditemukan"
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('toggle', $m2->id)->assertNotDispatched('toast');
        Livewire::actingAs($owner)->test('fnb.reservations')->call('seat', $r2->id)->assertDispatched('toast', message: 'Meja tidak ditemukan');
    }

    // ---------------------------------------------------------------- K16

    public function test_k16_pesanan_dari_meja_yang_dikirim_ulang_tersimpan_dua_kali(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');
        $payload = [$this->line($mie, $level, 2, 'Level 5') + ['note' => 'tanpa sayur']];

        // Kiriman pertama sampai ke server, tapi jawabannya tidak sampai ke HP (sinyal putus):
        // layar pembeli menampilkan "Koneksi bermasalah. Coba lagi." dan keranjangnya masih utuh.
        $page = Livewire::test('self-order.menu', ['token' => $table->qr_token]);
        $page->call('placeOrder', $payload, 'Budi');
        // Pembeli menekan "Kirim pesanan" lagi dengan isi yang persis sama
        $second = $page->call('placeOrder', $payload, 'Budi')->effects['returns'][0];

        $this->assertTrue($second['ok']);
        $this->assertSame(2, Sale::withoutGlobalScopes()->where('status', Sale::STATUS_OPEN)->count(), 'dua pesanan kembar masuk dapur & tagihan');
        $this->assertSame(52000, (int) Sale::withoutGlobalScopes()->sum('total_amount'));
    }

    // ---------------------------------------------------------------- K18

    public function test_k18_meja_tetap_terisi_seharian_kalau_papan_pesanan_tidak_dipakai(): void
    {
        $this->travelTo(now()->setTime(9, 0, 0));
        [$owner, , $mie, $table, $level] = $this->warung();

        // 09.00: tamu Meja 1 pesan dan langsung bayar lunas. Warung ini tidak memakai Papan Pesanan.
        $res = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'paid' => 12000]);
        $this->assertTrue($res['ok'], json_encode($res));
        $this->assertFalse($res['sale']['open']);

        // 15.00: tamu sudah lama pulang, tidak ada tagihan, tidak ada reservasi — meja masih "Terisi"
        $this->travelTo(now()->setTime(15, 0, 0));
        $state = FloorPlan::statuses(DiningTable::all())[$table->id];
        $this->assertSame('occupied', $state['status']);
        $this->assertSame('Pesanan diproses', $state['detail']);
        $this->assertSame(0, $state['unpaid']);

        // Di jendela detail meja tidak ada tombol untuk mengosongkannya
        Livewire::actingAs($owner)->test('fnb.tables')->call('selectTable', $table->id)
            ->assertSee('Terisi')->assertSee('Pesanan diproses')
            ->assertDontSee('meja kosong')->assertDontSee('Reservasi meja ini');
    }
}

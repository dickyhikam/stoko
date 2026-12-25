<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\IngredientPurchase;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\IngredientPurchaseService;
use App\Services\OrderService;
use App\Services\RecipeService;
use App\Services\ReservationService;
use App\Services\SaleService;
use App\Support\SelfOrder;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** QC Rendah kelompok 5: meja, reservasi, papan, pesan dari meja, resep, dan belanja di warung. */
class WarungRapiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Tenant $tenant;

    private function warung(string $plan = 'lengkap', string $role = 'owner'): void
    {
        [$this->user, $this->tenant] = $this->makeUserWithTenant($role, 'Warung Rapi');
        $this->tenant->update(['business_type' => 'fnb', 'subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => $plan === 'gratis' ? null : now()->addMonth()]);
        $this->tenant = $this->tenant->fresh();
        TenantContext::set($this->tenant, $role);
        $this->actingAs($this->user);
    }

    private function menu(string $name = 'Mie Ayam', array $attr = []): Product
    {
        return Product::create($attr + ['name' => $name, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    private function bahan(string $name, array $attr = []): Ingredient
    {
        return Ingredient::create($attr + ['name' => $name, 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 20000, 'stock' => 5000]);
    }

    private function kemasan(string $name): Ingredient
    {
        return $this->bahan($name, ['kind' => 'kemasan', 'unit' => 'pcs', 'pack_size' => 50, 'pack_price' => 25000]);
    }

    private function book(?DiningTable $table, \DateTimeInterface $at, string $name = 'Bu Rina'): Reservation
    {
        return Reservation::create(['guest_name' => $name, 'party_size' => 2, 'reserved_at' => $at, 'dining_table_id' => $table?->id, 'status' => 'booked']);
    }

    private function selfOrder(DiningTable $table, Product $menu, int $qty = 1): Sale
    {
        return app(OrderService::class)->placeSelfOrder($table, [['product_id' => $menu->id, 'qty' => $qty]]);
    }

    // ---------- WD-10: meja yang dipesan ----------

    public function test_hapus_atau_nonaktifkan_meja_yang_dipesan_menyebut_reservasinya(): void
    {
        $this->warung();
        [$meja, $lain] = [DiningTable::create(['name' => 'Meja 1']), DiningTable::create(['name' => 'Meja 2'])];
        $r = $this->book($meja, now()->addDay()->setTime(19, 0));
        $this->book($meja, now()->subDays(3), 'Pak Kemarin');   // sudah lewat: bukan alasan bertanya

        $page = Livewire::test('fnb.tables-manage')->call('select', $meja->id)
            ->assertSee('Meja ini dipesan Bu Rina ('.now()->addDay()->translatedFormat('j M').' jam 19:00)')->assertDontSee('Pak Kemarin')
            ->assertSeeHtml('@click="ask = \'off\'"')->assertDontSeeHtml('wire:click="toggle('.$meja->id.')"');
        $page->call('select', $lain->id)->assertDontSee('Meja ini dipesan')->assertSeeHtml('wire:click="toggle('.$lain->id.')"');

        $page->call('toggle', $meja->id)->assertDispatched('toast', message: 'Meja dinonaktifkan. 1 reservasi di meja ini perlu dipindah ke meja lain.', type: 'warning');
        $this->assertSame($meja->id, $r->fresh()->dining_table_id);
        Livewire::test('fnb.reservations')->set('date', now()->addDay()->toDateString())->assertSee('meja ini tidak dipakai lagi')
            ->call('seat', $r->id)->assertDispatched('toast', message: 'Meja ini sudah tidak dipakai. Pilih meja lain.', type: 'warning')->assertSee('Duduk di meja mana?');

        $page->call('delete', $meja->id)->assertDispatched('toast', message: 'Meja dihapus. 1 reservasi perlu dipilihkan meja lagi.', type: 'warning');
        $this->assertSame(['booked', null], [$r->fresh()->status, $r->fresh()->dining_table_id]);
        $page->call('delete', $lain->id)->assertDispatched('toast', message: 'Meja dihapus', type: 'success');

        // Paket yang tidak memuat reservasi: halamannya tidak bisa dibuka, jadi tidak usah ditanyakan
        $dua = DiningTable::create(['name' => 'Meja 9']);
        $this->book($dua, now()->addDay());
        $this->tenant->update(['subscription_plan' => 'gratis']);
        TenantContext::set($this->tenant->fresh(), 'owner');
        Livewire::test('fnb.tables-manage')->call('select', $dua->id)->assertDontSee('Meja ini dipesan')
            ->call('delete', $dua->id)->assertDispatched('toast', message: 'Meja dihapus', type: 'success');
    }

    // ---------- WD-11: jendela tagihan ----------

    public function test_jendela_tagihan_tidak_terbuka_sendiri_setelah_pesanan_terakhir_dibatalkan(): void
    {
        $this->warung();
        [$meja, $mie] = [DiningTable::create(['name' => 'Meja 1']), $this->menu()];
        [$a, $b] = [$this->selfOrder($meja, $mie), $this->selfOrder($meja, $mie, 2)];

        $page = Livewire::test('fnb.tables')->call('open', 't:'.$meja->id)->call('cancel', $a->id, 'salah pesan')
            ->assertSet('bill', 't:'.$meja->id)->assertSee('1 pesanan belum dibayar');   // masih ada satu lagi: tetap terbuka
        $page->call('cancel', $b->id, 'tidak jadi')->assertSet('bill', null);

        $this->selfOrder($meja, $mie);
        $page->call('$refresh')->assertSet('bill', null)->assertDontSee('pesanan belum dibayar');

        // Dilunasi dari HP lain: sama
        $page->call('open', 't:'.$meja->id)->assertSee('1 pesanan belum dibayar');
        app(SaleService::class)->settle(Sale::open()->pluck('id')->all(), 'tunai', 12000, $this->user);
        $page->call('$refresh')->assertSet('bill', null);
    }

    // ---------- WD-12: atas nama siapa ----------

    public function test_pesanan_dari_meja_tidak_memakai_akun_yang_sedang_login_di_hp_pembeli(): void
    {
        $this->warung();
        $meja = DiningTable::create(['name' => 'Meja 1']);
        $teh = $this->menu('Teh Botol', ['track_stock' => true, 'stock' => 10]);
        $gula = $this->bahan('Gula');
        app(RecipeService::class)->saveRecipe($teh, [$gula->id => 10]);
        $kasir = $this->user;

        [$tamu] = $this->makeUserWithTenant('owner', 'Toko Orang Lain');   // sekaligus pengguna Tosellba
        $this->actingAs($tamu);
        Livewire::test('self-order.menu', ['token' => $meja->qr_token])->call('placeOrder', [['product_id' => $teh->id, 'qty' => 1]], 'Budi');

        TenantContext::set($this->tenant, 'owner');
        $sale = Sale::sole();
        $this->assertSame([null, null], [$sale->user_id, $sale->paid_by]);
        $this->assertNull(StockMovement::where('reference_id', $sale->id)->sole()->user_id);
        $this->assertNull(IngredientMovement::where('sale_id', $sale->id)->sole()->user_id);

        // Yang menerima uang tercatat sebagai kasirnya; transaksi kasir biasa tetap atas nama kasir
        $this->actingAs($kasir);
        app(SaleService::class)->settle([$sale->id], 'tunai', 12000, $kasir);
        $this->assertSame([$kasir->id, $kasir->id], [$sale->fresh()->user_id, $sale->fresh()->paid_by]);
        $jual = app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 1]], 12000);
        $this->assertSame([$kasir->id, $kasir->id, $kasir->id], [$jual->user_id, StockMovement::where('reference_id', $jual->id)->sole()->user_id, IngredientMovement::where('sale_id', $jual->id)->sole()->user_id]);

        // Pembatalan: atas nama yang membatalkan, bukan kasir transaksinya
        $pemilik = User::factory()->create();
        TenantUser::create(['tenant_id' => $this->tenant->id, 'user_id' => $pemilik->id, 'role' => 'owner', 'is_active' => true]);
        $this->actingAs($pemilik);
        app(SaleService::class)->void($jual, 'salah input', $pemilik);
        $this->assertSame($pemilik->id, IngredientMovement::where('sale_id', $jual->id)->where('type', 'in')->sole()->user_id);
    }

    // ---------- WD-13: jam bawaan reservasi ----------

    public function test_jam_bawaan_reservasi_selalu_ada_di_daftar(): void
    {
        $this->warung();
        $cases = [   // sekarang => [tanggal, jam] bawaan
            '2026-12-25 05:30' => ['2026-12-25', '07:00'],
            '2026-12-25 06:10' => ['2026-12-25', '07:00'],
            '2026-12-25 14:20' => ['2026-12-25', '15:00'],
            '2026-12-25 22:30' => ['2026-12-25', '23:00'],
            '2026-12-25 23:10' => ['2026-12-26', '07:00'],
            '2026-12-31 23:55' => ['2027-01-01', '07:00'],
        ];
        foreach ($cases as $now => [$date, $time]) {
            $this->travelTo($now);
            $page = Livewire::test('fnb.reservations')->call('create')->assertSet('formDate', $date)->assertSet('formTime', $time);
            $this->assertArrayHasKey($time, $page->viewData('times'), $now);
            $page->set('guestName', 'Bu Rina '.$now)->call('save')->assertHasNoErrors();
            $this->assertSame("$date $time", Reservation::latest('id')->first()->reserved_at->format('Y-m-d H:i'));
        }

        // Tanggal yang sedang dilihat tetap dipakai kalau masih akan datang
        $this->travelTo('2026-12-25 23:10');
        Livewire::test('fnb.reservations')->set('date', '2026-12-30')->call('create')->assertSet('formDate', '2026-12-30');
        Livewire::test('fnb.reservations')->set('date', '2026-12-20')->call('create')->assertSet('formDate', '2026-12-26');

        // Reservasi lama di luar daftar: jamnya tetap tampil dan tidak berubah sendiri
        $r = $this->book(null, now()->addDay()->setTime(6, 15));
        $page = Livewire::test('fnb.reservations')->call('edit', $r->id);
        $this->assertSame('06:15', array_key_first($page->viewData('times')));
        $page->call('save')->assertHasNoErrors();
        $this->assertSame('06:15', $r->fresh()->reserved_at->format('H:i'));
    }

    // ---------- WD-18: hal kecil ----------

    public function test_reservasi_yang_salah_dibatalkan_bisa_dikembalikan(): void
    {
        $this->travelTo('2026-12-25 10:00');
        $this->warung();
        $meja = DiningTable::create(['name' => 'Meja 1']);
        [$a, $b] = [$this->book($meja, now()->setTime(19, 0)), $this->book(null, now()->setTime(12, 0), 'Pak Budi')];

        $page = Livewire::test('fnb.reservations')->call('setStatus', $a->id, 'cancelled')
            ->assertDispatched('toast', message: 'Reservasi dibatalkan. Salah tekan? Kembalikan dari tab "Selesai / batal".');
        $page->call('setStatus', $b->id, 'no_show')->set('filter', 'closed')->assertSeeHtml('wire:click="restore('.$a->id.')"')
            ->call('restore', $a->id)->assertDispatched('toast', message: 'Reservasi dikembalikan');
        $this->assertSame(['booked', $meja->id], [$a->fresh()->status, $a->fresh()->dining_table_id]);

        // Mejanya keburu dipesan orang lain: reservasinya kembali, mejanya dipilih lagi
        $page->call('setStatus', $a->id, 'cancelled');
        app(ReservationService::class)->save(['guest_name' => 'Bu Tuti', 'party_size' => 2, 'reserved_at' => '2026-12-25 19:30', 'dining_table_id' => $meja->id]);
        $page->call('restore', $a->id)->assertDispatched('toast', message: 'Reservasi dikembalikan. Mejanya sudah tidak bisa dipakai di jam itu, pilih meja lagi.');
        $this->assertSame(['booked', null], [$a->fresh()->status, $a->fresh()->dining_table_id]);

        // Yang sudah lewat harinya, atau memang belum batal, tidak
        $this->travelTo('2026-12-26 09:00');
        Livewire::test('fnb.reservations')->set('date', '2026-12-25')->set('filter', 'closed')->assertSee('Pak Budi')->assertDontSee('Kembalikan')
            ->call('restore', $b->id)->assertDispatched('toast', message: 'Reservasi ini tidak bisa dikembalikan', type: 'warning');
        $this->assertSame('no_show', $b->fresh()->status);
    }

    public function test_pesanan_yang_salah_ditandai_diantar_bisa_kembali_ke_papan(): void
    {
        $this->warung();
        [$meja, $mie] = [DiningTable::create(['name' => 'Meja 7']), $this->menu()];
        $sale = $this->selfOrder($meja, $mie);
        $page = Livewire::test('fnb.orders')->assertDontSee('Baru selesai diantar');
        foreach (range(1, 3) as $_) {
            $page->call('advance', $sale->id);
        }
        $this->assertSame('served', $sale->fresh()->fulfillment_status);
        $page->assertSee('Baru selesai diantar')->assertSee('Mie Ayam')->call('reopen', $sale->id);
        $this->assertSame('ready', $sale->fresh()->fulfillment_status);
        $page->assertDontSee('Baru selesai diantar')->call('reopen', $sale->id)->assertDispatched('toast', message: 'Pesanan ini tidak bisa dikembalikan ke papan', type: 'error');

        // Dibatalkan, atau sudah terlalu lama: tidak akan tampil di papan, jadi tidak ditawarkan
        $page->call('advance', $sale->id);
        $this->travel(Sale::BOARD_HOURS + 1)->hours();
        $this->assertSame(0, OrderService::recentlyServed()->count());
        $this->travelBack();
        $this->assertSame(1, OrderService::recentlyServed()->count());
        app(SaleService::class)->void($sale->fresh(), 'tidak jadi', $this->user);
        $this->assertSame(0, OrderService::recentlyServed()->count());
    }

    public function test_pesan_dari_meja_bisa_ditutup_dan_dibuka_dari_satu_tombol(): void
    {
        $this->warung(role: 'kasir');   // yang menutup warung sering kasirnya
        [$meja, $mie] = [DiningTable::create(['name' => 'Meja 1']), $this->menu()];
        $order = [['product_id' => $mie->id, 'qty' => 1]];
        $buyer = Livewire::test('self-order.menu', ['token' => $meja->qr_token])->assertSee('Cari menu');
        $this->assertTrue($buyer->instance()->placeOrder($order)['ok']);

        TenantContext::set($this->tenant, 'kasir');
        $page = Livewire::test('fnb.tables')->assertSee('Pesan dari meja dibuka')->call('toggleSelfOrder')->assertSee('Pesan dari meja ditutup');
        $this->assertFalse(SelfOrder::isOpen($this->tenant->fresh()));

        // Halaman yang sudah terbuka ditolak dengan pesan yang jelas; yang baru dibuka tidak menampilkan menu, tapi pesanan sebelumnya tetap ada
        $closed = Livewire::test('self-order.menu', ['token' => $meja->qr_token])->assertSee('Pesan dari meja sedang ditutup')->assertDontSee('Cari menu')->assertDontSee('Mie Ayam&quot;', false);
        $this->assertSame(['ok' => false, 'message' => SelfOrder::CLOSED], $closed->instance()->placeOrder($order));
        $this->get('/m/'.$meja->qr_token)->assertOk()->assertSee('Pesan dari meja sedang ditutup');
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());

        // Pengaturan lain di kolom yang sama tidak ikut berubah
        TenantContext::set($this->tenant->fresh(), 'kasir');
        app(RecipeService::class)->saveOrderPackaging([$this->kemasan('Kresek')->id => 1]);
        TenantContext::set($this->tenant->fresh(), 'kasir');
        $page->call('toggleSelfOrder');
        $this->assertTrue(SelfOrder::isOpen($this->tenant->fresh()));
        $this->assertCount(1, RecipeService::orderPackaging($this->tenant->fresh()));
        $this->assertTrue(Livewire::test('self-order.menu', ['token' => $meja->qr_token])->instance()->placeOrder($order)['ok']);
    }

    public function test_sakelar_pesan_dari_meja_tidak_tampil_kalau_tidak_dipakai(): void
    {
        $this->warung('gratis');
        DiningTable::create(['name' => 'Meja 1']);
        Livewire::test('fnb.tables')->assertDontSee('Pesan dari meja dibuka')->call('toggleSelfOrder')->assertForbidden();
        $this->get('/meja')->assertDontSee('orderAlert(', false);

        $this->warung();
        Livewire::test('fnb.tables')->assertDontSee('Pesan dari meja dibuka');   // belum punya meja
    }

    public function test_pesanan_baru_dari_meja_ditanyakan_dari_halaman_lain(): void
    {
        $this->warung(role: 'kasir');
        [$satu, $dua, $mie] = [DiningTable::create(['name' => 'Meja 1']), DiningTable::create(['name' => 'Meja 2']), $this->menu()];
        $this->get('/kasir')->assertOk()->assertSee('orderAlert(', false)->assertSee('latest: 0', false);
        $this->getJson('/pesanan/baru?sejak=0')->assertOk()->assertExactJson(['tenant' => $this->tenant->id, 'waiting' => 0, 'bills' => 0, 'latest' => 0, 'fresh' => []]);

        [$a, $b] = [$this->selfOrder($satu, $mie), $this->selfOrder($dua, $mie)];
        app(SaleService::class)->checkout([['product_id' => $mie->id, 'qty' => 1]], 12000, ['kitchen' => true]);   // dari kasir sendiri: bukan pesanan baru
        $this->getJson('/pesanan/baru?sejak=0')->assertJson(['waiting' => 2, 'bills' => 2, 'latest' => $b->id, 'fresh' => ['Meja 1', 'Meja 2']]);
        $this->getJson('/pesanan/baru?sejak='.$a->id)->assertJson(['waiting' => 2, 'fresh' => ['Meja 2']]);
        $this->get('/kasir')->assertSee('latest: '.$b->id, false)->assertSeeHtml('data-live="waiting"');

        // Pemilik di komputer: angkanya juga ada di judul grup menu, terlihat walau grupnya terlipat
        TenantContext::set($this->tenant, 'owner');
        $this->user->tenants()->updateExistingPivot($this->tenant->id, ['role' => 'owner']);
        $this->actingAs($this->user->fresh())->get('/barang')->assertOk()->assertSeeInOrder(['data-live="waiting" x-show="! open"', '>2</span>'], false);

        app(OrderService::class)->advance($b);
        $this->getJson('/pesanan/baru?sejak='.$a->id)->assertJson(['waiting' => 1, 'bills' => 2, 'latest' => $a->id, 'fresh' => []]);

        // Warung lain tidak ikut melihat, dan toko tidak punya halamannya
        $this->warung();
        $this->getJson('/pesanan/baru')->assertJson(['tenant' => $this->tenant->id, 'waiting' => 0, 'bills' => 0]);
        $this->tenant->update(['business_type' => 'retail']);
        $this->getJson('/pesanan/baru')->assertNotFound();
    }

    public function test_tombol_pesanan_saya_menunggu_ada_pesanan(): void
    {
        $this->warung();
        [$meja, $mie] = [DiningTable::create(['name' => 'Meja 1']), $this->menu()];
        $this->get('/m/'.$meja->qr_token)->assertSee('hasOrders: false', false);
        $this->withSession(['self_orders' => [$this->selfOrder($meja, $mie)->id]])->get('/m/'.$meja->qr_token)->assertSee('hasOrders: true', false);
        // Pesanan di meja lain bukan pesanan meja ini
        TenantContext::set($this->tenant, 'owner');
        $lain = DiningTable::create(['name' => 'Meja 2']);
        $this->get('/m/'.$lain->qr_token)->assertSee('hasOrders: false', false);
    }

    public function test_pembeli_tidak_ditawari_masuk_ke_akun_saat_halamannya_kedaluwarsa(): void
    {
        $this->warung();
        $meja = DiningTable::create(['name' => 'Meja 1']);
        $this->get('/m/'.$meja->qr_token)->assertSee('Halaman ini sudah terlalu lama terbuka')->assertDontSee('Masuk lagi')->assertDontSee('Sesi Anda sudah habis');
        $this->get('/beranda')->assertSee('Sesi Anda sudah habis')->assertSee('Masuk lagi');
    }

    public function test_area_baru_bisa_langsung_diisi_meja_lama(): void
    {
        $this->warung();
        $meja = DiningTable::create(['name' => 'Meja 1']);
        $page = Livewire::test('fnb.tables-manage')->set('newArea', ' Teras ')->call('addArea')->assertSet('area', 'Teras')->assertSee('Mau memindah meja yang sudah ada?')
            ->set('area', 'Utama')->call('select', $meja->id);
        $this->assertSame(['Utama', 'Teras'], $page->viewData('areas')->all());
        $page->set('tArea', 'Teras')->call('saveTable')->assertHasNoErrors()->assertSet('area', 'Teras');
        $this->assertSame('Teras', $meja->fresh()->area);
    }

    public function test_harga_ojol_memberi_tanda_tersimpan_dan_menolak_yang_terlalu_besar(): void
    {
        $this->warung();
        $mie = $this->menu();
        $page = Livewire::test('fnb.channel-prices')->call('setPrice', $mie->id, 'gofood', '16.000')->assertDispatched('toast', message: 'Harga GoFood Mie Ayam disimpan: Rp 16.000');
        $page->call('setPrice', $mie->id, 'gofood', '16.000.000')->assertHasErrors("price.{$mie->id}.gofood")->assertNotDispatched('toast', message: 'Harga GoFood Mie Ayam disimpan: Rp 16.000.000');
        $this->assertSame(16000, $mie->channelPrices()->value('price'));
        $page->call('setPrice', $mie->id, 'gofood', '')->assertHasNoErrors()->assertDispatched('toast', message: 'Harga GoFood Mie Ayam kembali ikut kenaikan persen');
        $this->assertSame(0, $mie->channelPrices()->count());
    }

    public function test_tombol_tengah_bernama_kasir_untuk_warung_dan_jual_untuk_toko(): void
    {
        $this->warung();
        $nav = fn () => preg_match('/<nav aria-label="Menu utama".*?<\/nav>/s', $this->get('/beranda')->getContent(), $m) ? preg_replace('/\s+/', ' ', strip_tags($m[0])) : '';
        $this->assertStringContainsString('Kasir', $nav());
        $this->assertStringNotContainsString('Jual', $nav());
        $this->tenant->update(['business_type' => 'retail']);
        $this->assertStringContainsString('Jual', $nav());
    }

    // ---------- DP-14: resep ----------

    public function test_baris_resep_yang_tidak_lengkap_atau_dobel_diberi_pesan(): void
    {
        $this->warung();
        [$gula, $cup, $menu] = [$this->bahan('Gula'), $this->kemasan('Cup'), $this->menu('Es Teh')];
        $page = Livewire::test('fnb.ingredients')->call('openRecipe', $menu->id)->set('rows.0.ingredient_id', $gula->id)->set('rows.0.quantity', '10')->call('addRow');

        $page->set('rows.1.quantity', '5')->call('saveRecipe')->assertHasErrors('rows.1')->assertSee('Pilih bahannya, atau hapus baris ini.');
        $page->set('rows.1.ingredient_id', $gula->id)->assertHasNoErrors()->set('rows.1.quantity', '')->call('saveRecipe')->assertHasErrors('rows.1')->assertSee('Isi jumlahnya, atau hapus baris ini.');
        $page->set('rows.1.quantity', '0')->call('saveRecipe')->assertHasErrors('rows.1');
        $this->assertSame(0, $menu->recipeItems()->count());

        // Kemasan yang sama dua kali; baris baru yang belum disentuh tidak menghalangi
        $page->call('removeRow', 1)->assertHasNoErrors()->call('addRow')->call('addPack')->call('addPack')->call('addPack')
            ->set('packs.0.ingredient_id', $cup->id)->set('packs.0.takeaway', false)->set('packs.1.ingredient_id', $cup->id)
            ->call('saveRecipe')->assertHasErrors('packs.1')->assertHasNoErrors(['packs.0', 'packs.2', 'rows.1'])->assertSee('Kemasan ini sudah ada di baris lain');
        $this->assertSame(0, $menu->recipeItems()->count());
        $page->set('packs.1.quantity', '0')->call('removePack', 1)->assertHasNoErrors()->call('saveRecipe')->assertHasNoErrors();
        $this->assertSame(2, $menu->recipeItems()->count());
    }

    public function test_ganti_bahan_tidak_mengubah_dua_sendok_jadi_dua_mililiter(): void
    {
        $this->warung();
        $sdm = fn (int $size) => ['name' => 'sdm', 'size' => $size];
        $gula = $this->bahan('Gula', ['measures' => [$sdm(13)]]);
        $kopi = $this->bahan('Kopi', ['measures' => [['name' => 'sdt', 'size' => 2], $sdm(6)]]);
        $susu = $this->bahan('Susu', ['unit' => 'ml', 'measures' => [['name' => 'gelas', 'size' => 200]]]);
        $garam = $this->bahan('Garam');
        $page = Livewire::test('fnb.ingredients')->call('openRecipe', $this->menu('Kopi Susu')->id);
        $row = fn () => [$page->get('rows.0.quantity'), $page->get('rows.0.measure')];

        $page->set('rows.0.ingredient_id', $gula->id);
        $this->assertSame(['', 'sdm'], $row());
        $page->set('rows.0.quantity', '2')->set('rows.0.ingredient_id', $kopi->id);
        $this->assertSame(['2', 'sdm'], $row());               // takaran bernama sama: tetap 2 sdm
        $page->set('rows.0.ingredient_id', $susu->id);
        $this->assertSame(['', 'gelas'], $row());              // susu tidak punya sdm: isi lagi
        $page->set('rows.0.measure', '')->set('rows.0.quantity', '150')->set('rows.0.ingredient_id', $garam->id);
        $this->assertSame(['', ''], $row());                   // 150 ml bukan 150 gram
        $page->set('rows.0.quantity', '150')->set('rows.0.ingredient_id', $gula->id);
        $this->assertSame(['150', ''], $row());                // sama-sama gram: tetap

        // Jumlah diketik lebih dulu, bahannya belakangan: dibaca dalam satuan dasar seperti yang tertulis di sebelahnya
        $page->call('addRow')->set('rows.1.quantity', '20')->set('rows.1.ingredient_id', $gula->id)->assertSet('rows.1.quantity', '20')->assertSet('rows.1.measure', '');
    }

    // ---------- DP-15: kemasan tiap pesanan ----------

    public function test_kemasan_tiap_pesanan_yang_tampil_sama_dengan_yang_tersimpan(): void
    {
        $this->warung();
        [$kresek, $sendok] = [$this->kemasan('Kresek'), $this->kemasan('Sendok')];
        $saved = fn () => RecipeService::orderPackaging($this->tenant->fresh());
        $page = Livewire::test('fnb.ingredients')->set('tab', 'kemasan')->call('addOrderPack')->set('orderPacks.0.ingredient_id', $kresek->id)
            ->set('orderPacks.0.quantity', '0')->call('saveOrderPacks')->assertHasErrors('orderPacks.0')->assertSee('Isi jumlahnya minimal 1')->assertNotDispatched('toast');
        $this->assertSame([], $saved());

        $page->set('orderPacks.0.quantity', '1')->call('addOrderPack')->set('orderPacks.1.ingredient_id', $kresek->id)->call('saveOrderPacks')->assertHasErrors('orderPacks.1')
            ->set('orderPacks.1.ingredient_id', $sendok->id)->call('addOrderPack')->call('saveOrderPacks')->assertHasNoErrors()->assertDispatched('toast', message: 'Kemasan per pesanan disimpan');
        $this->assertSame([$kresek->id => 1, $sendok->id => 1], $saved());
        $this->assertCount(2, $page->get('orderPacks'));       // baris kosong yang tidak tersimpan tidak ikut tampil

        // Menghapus baris baru berlaku setelah Simpan, sama seperti menambah
        $page->call('removeOrderPack', 0);
        $this->assertCount(2, $saved());
        $page->call('removeOrderPack', 0)->assertSee('Tekan Simpan supaya berlaku')->call('saveOrderPacks')->assertDispatched('toast', message: 'Kemasan per pesanan dikosongkan')->assertDontSee('Tekan Simpan supaya berlaku');
        $this->assertSame([], $saved());

        // Kemasannya dihapus dari daftar: ikut keluar, tidak meninggalkan baris kosong
        TenantContext::set($this->tenant->fresh(), 'owner');
        app(RecipeService::class)->saveOrderPackaging([$kresek->id => 1, $sendok->id => 2]);
        $page = Livewire::test('fnb.ingredients')->set('tab', 'kemasan')->call('deleteIngredient', $kresek->id);
        $this->assertSame([$sendok->id => 2], $saved());
        $this->assertSame([['ingredient_id' => $sendok->id, 'quantity' => 2]], $page->get('orderPacks'));

        // Sisa lama yang kemasannya sudah tidak ada: tidak ditampilkan
        $this->tenant->fresh()->forceFill(['fnb_settings' => ['order_packaging' => [$kresek->id => 1]]])->save();
        TenantContext::set($this->tenant->fresh(), 'owner');
        Livewire::test('fnb.ingredients')->set('tab', 'kemasan')->assertSet('orderPacks', [])->assertDontSee('Tekan Simpan supaya berlaku');
    }

    // ---------- DP-19: pesan ke supplier ----------

    public function test_menandai_dipesan_tidak_mengaku_sudah_mengirim(): void
    {
        $this->warung();
        $cabai = $this->bahan('Cabai');
        $minta = fn (?string $phone) => app(IngredientPurchaseService::class)->order(['purchased_on' => now()->toDateString(), 'source' => 'supplier', 'supplier_id' => Supplier::create(['name' => 'Supplier '.($phone ?? 'tanpa HP'), 'phone' => $phone])->id, 'place' => '', 'note' => ''],
            [['ingredient_id' => $cabai->id, 'packs' => 2, 'pack_size' => 1000, 'pack_price' => 20000]], send: false);
        $tanpa = $minta(null);
        $page = Livewire::test('fnb.purchases')->assertSee('Tandai sudah dipesan')->assertDontSee('Pesan lewat WA');
        $this->assertNull($page->instance()->markOrdered($tanpa->id, true));
        $this->assertSame('ordered', $tanpa->fresh()->status);

        [$a, $b] = [$minta('081234567890'), $minta('081234567891')];
        $page = Livewire::test('fnb.purchases')->assertSee('Pesan lewat WA');
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $page->instance()->markOrdered($a->id, true));
        $page->call('markOrdered', $b->id)->assertReturned(null)->assertDispatched('toast', message: 'Ditandai sudah dipesan');
        $page->call('markOrdered', $b->id, true)->assertReturned(null)->assertDispatched('toast', type: 'warning');   // sudah dipesan: WhatsApp tidak dibuka lagi

        $c = $minta(null);
        Livewire::test('fnb.purchases')->call('markOrdered', $c->id)->assertDispatched('toast', message: 'Ditandai sudah dipesan · supplier belum punya nomor WA');
        $this->assertSame(4, IngredientPurchase::where('status', 'ordered')->count());
    }

    public function test_form_pesan_ke_supplier_tidak_memunculkan_pemberitahuan_sendiri(): void
    {
        $this->warung();
        $cabai = $this->bahan('Cabai');
        Livewire::withQueryParams(['pesan' => 1])->test('fnb.purchase-create')->assertSet('arrived', false)->assertNotDispatched('toast')
            ->call('fillLowStock')->assertDispatched('toast', message: 'Belum ada bahan yang stoknya menipis');
        $cabai->update(['min_stock' => 9000]);
        Livewire::withQueryParams(['pesan' => 1])->test('fnb.purchase-create')->assertSet('rows.0.ingredient_id', $cabai->id)
            ->set('supplierId', Supplier::create(['name' => 'Tanpa HP'])->id)->call('save', 'order')->assertHasNoErrors();
        $this->assertStringContainsString('belum punya nomor WA', session('toast')['message']);
    }

    // ---------- DP-23 ----------

    public function test_jendela_bahan_dan_resep_ditutup_lewat_satu_pintu_yang_bertanya_dulu(): void
    {
        $this->warung();
        $menu = $this->menu();
        Livewire::test('fnb.ingredients')->call('openRecipe', $menu->id)->assertSeeHtml('@click.outside="close()"')->assertSee('Isian belum disimpan. Tutup saja?')->assertDontSeeHtml("wire:click=\"\$set('modal', null)\"");
    }
}

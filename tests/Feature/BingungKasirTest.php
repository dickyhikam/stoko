<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\LoyaltyProgram;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Reservation;
use App\Models\Sale;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Temuan QC yang membingungkan kasir & pengguna baru (kelompok 5). */
class BingungKasirTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Gula', 'unit' => 'pcs', 'purchase_price' => 1000, 'selling_price' => 10000, 'stock' => 20, 'min_stock' => 0]);
    }

    /** @return array{0:User,1:Tenant} */
    private function warung(string $role = 'owner'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role);
        $tenant->update(['business_type' => 'fnb']);
        TenantContext::set($tenant->fresh(), $role);

        return [$user, $tenant->fresh()];
    }

    // ---------- barang ----------

    public function test_daftar_barang_kosong_dan_pencarian_kosong_dijelaskan(): void
    {
        [$owner] = $this->makeUserWithTenant();
        Livewire::actingAs($owner)->test('products.index')->assertSee('Belum ada barang')->assertSee('Import dari Excel');

        $this->product();
        Livewire::test('products.index')->assertDontSee('Belum ada barang')
            ->set('search', 'zzz')->assertSee('Tidak ada barang yang cocok')->assertSee('Tampilkan semua')
            ->call('showAll')->assertSet('search', '')->assertSee('Gula');
    }

    public function test_barang_yang_sudah_lewat_expired_tetap_diperingatkan(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $this->product(['name' => 'Roti Kemarin', 'has_expiry' => true, 'expiry_date' => now()->subDay()->toDateString()]);
        $this->product(['name' => 'Roti Besok', 'has_expiry' => true, 'expiry_date' => now()->addDay()->toDateString()]);
        $this->product(['name' => 'Roti Habis', 'has_expiry' => true, 'expiry_date' => now()->subDay()->toDateString(), 'stock' => 0]);
        $this->product(['name' => 'Roti Awet', 'has_expiry' => true, 'expiry_date' => now()->addDays(90)->toDateString()]);

        Livewire::actingAs($owner)->test('products.index')->assertViewHas('counts', fn ($c) => $c['expiring'] === 2)
            ->set('filter', 'expiring')->assertSee('Roti Kemarin')->assertSee('sudah expired')->assertSee('Roti Besok')
            ->assertDontSee('Roti Habis')->assertDontSee('Roti Awet');
        $this->get(route('dashboard'))->assertOk()->assertSee('Roti Kemarin')->assertSee('SUDAH LEWAT');
    }

    public function test_tanggal_expired_wajib_kalau_dinyalakan(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $form = Livewire::actingAs($owner)->test('products.form')->set('name', 'Susu')->set('unit', 'pcs')->set('purchase_price', 1000)->set('selling_price', 2000);
        $form->set('has_expiry', true)->call('save')->assertHasErrors('expiry_date');
        $form->set('has_expiry', false)->call('save')->assertHasNoErrors();
        $this->assertSame(1, Product::count());
    }

    public function test_ganti_chip_pembelian_kembali_ke_halaman_satu(): void
    {
        [$owner] = $this->makeUserWithTenant();
        foreach (range(1, 25) as $i) {
            Purchase::create(['reference_number' => 'PB-'.$i, 'status' => $i <= 3 ? 'draft' : 'posted', 'total_amount' => 1000, 'user_id' => $owner->id]);
        }
        Livewire::actingAs($owner)->test('purchases.index')->call('gotoPage', 2)->set('status', 'draft')->assertSee('PB-1')->assertDontSee('Tidak ada pembelian');
    }

    // ---------- kasir toko ----------

    public function test_harga_keranjang_ikut_berubah_dan_tidak_langsung_disimpan(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $gula = $this->product();
        $pos = Livewire::actingAs($owner)->test('sales.pos')->call('addToCart', $gula->id)->set('paid', 10000);
        $gula->update(['selling_price' => 12000]);

        $pos->call('save')->assertDispatched('toast', message: 'Harga berubah: Gula jadi Rp 12.000', type: 'warning')->assertSet('cart.0.price', 12000);
        $this->assertSame(0, Sale::count());

        $pos->set('paid', 12000)->call('save');
        $this->assertSame([12000, 0], [(int) Sale::sole()->total_amount, (int) Sale::sole()->change_amount]);
    }

    public function test_poin_tidak_dijanjikan_kalau_belanja_di_bawah_minimal_tukar(): void
    {
        [$owner] = $this->makeUserWithTenant();
        LoyaltyProgram::create(['is_active' => true, 'earn_amount' => 10000, 'point_value' => 100, 'min_redeem' => 10]);
        $c = Customer::create(['name' => 'Bu Rina', 'points' => 50]);
        $permen = $this->product(['name' => 'Permen', 'selling_price' => 500]);

        Livewire::actingAs($owner)->test('sales.pos')->call('addToCart', $permen->id)->call('selectCustomer', $c->id)->set('usePoints', true)
            ->assertSee('Belanja minimal Rp 1.000 untuk menukar poin')
            ->set('paid', 500)->call('save')->assertSet('showSuccess', true);
        $this->assertSame([500, 50], [(int) Sale::sole()->total_amount, (int) $c->fresh()->points]);
    }

    public function test_transaksi_batal_tidak_tampil_lunas_di_riwayat_kasir(): void
    {
        [$owner] = $this->makeUserWithTenant();
        $this->actingAs($owner);
        $sale = app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 1]], 10000);
        Livewire::test('sales.pos')->assertSeeHtml('>Lunas</span>');
        app(SaleService::class)->void($sale, 'salah input', $owner);
        Livewire::test('sales.pos')->assertSeeHtml('>Dibatalkan</span>')->assertDontSeeHtml('>Lunas</span>');
    }

    // ---------- warung ----------

    public function test_grup_wajib_yang_semua_pilihannya_habis_tidak_menghalangi_penjualan(): void
    {
        [$user] = $this->warung();
        $level = ModifierGroup::create(['name' => 'Level', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $level->modifiers()->createMany([['name' => 'Pedas', 'price' => 0, 'is_active' => true], ['name' => 'Sedang', 'price' => 0, 'is_active' => false]]);
        $mie = $this->product(['name' => 'Mie', 'track_stock' => false]);
        $mie->modifierGroups()->attach($level->id, ['sort_order' => 0]);
        $item = [['product_id' => $mie->id, 'qty' => 1]];

        $this->assertFalse($this->fnbCheckout($user, $item, ['paid' => 10000])['ok']);   // masih ada pilihan: tetap wajib
        $level->modifiers()->update(['is_active' => false]);
        $this->assertTrue($this->fnbCheckout($user, $item, ['paid' => 10000])['ok']);
    }

    public function test_reservasi_tanpa_meja_menawarkan_pilihan_meja(): void
    {
        [$user] = $this->warung();
        [$a, $b] = [DiningTable::create(['name' => 'Meja A', 'seats' => 4]), DiningTable::create(['name' => 'Meja B', 'seats' => 2])];
        $make = fn (string $n, ?int $t = null) => Reservation::create(['guest_name' => $n, 'party_size' => 2, 'reserved_at' => now(), 'dining_table_id' => $t, 'status' => 'booked', 'user_id' => $user->id]);

        foreach (['fnb.reservations' => $a, 'fnb.tables' => $b] as $page => $table) {
            $r = $make('Bu Rina');
            Livewire::actingAs($user)->test($page)->call('seat', $r->id)->assertSee('Duduk di meja mana?')
                ->call('seat', $r->id, $table->id)->assertSet('seatId', null)->assertDontSee('Duduk di meja mana?');
            $this->assertSame(['seated', $table->id], [$r->fresh()->status, $r->fresh()->dining_table_id]);
        }

        // Mejanya masih dipakai tamu lain: pilih meja lain, yang terisi tidak ditawarkan
        $late = $make('Pak Budi', $a->id);
        Livewire::test('fnb.reservations')->call('seat', $late->id)->assertSet('seatId', $late->id)->assertSee('Semua meja sedang terisi');
        $this->assertSame('booked', $late->fresh()->status);
    }

    public function test_pembeli_tidak_diarahkan_ke_qris_yang_dimatikan(): void
    {
        [$user, $tenant] = $this->warung();
        $table = DiningTable::create(['name' => 'Meja 1']);
        $tenant->update(['qris_image_path' => 'qris/1/lama.png']);
        $mie = $this->product(['name' => 'Mie', 'track_stock' => false]);
        $id = $this->fnbCheckout($user, [['product_id' => $mie->id, 'qty' => 1]], ['later' => true, 'table_id' => $table->id])['sale']['id'];
        session(['self_orders' => [$id]]);
        $status = fn () => Livewire::test('self-order.status', ['token' => $table->fresh()->qr_token]);

        $status()->assertSee('qris/1/lama.png')->assertSee('scan QRIS');
        $this->get(route('fnb.tables.qr'))->assertSee('atau QRIS');
        $tenant->update(['payment_settings' => ['qris' => false]]);
        TenantContext::set($tenant->fresh(), 'owner');
        $status()->assertDontSee('qris/1/lama.png')->assertDontSee('scan QRIS')->assertSee('Bayar di kasir.');
        $this->get(route('fnb.tables.qr'))->assertDontSee('QRIS setelah');
    }

    public function test_hitung_sisa_stok_minus_dan_kolom_kosong(): void
    {
        [$user] = $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 30000, 'stock' => -120]);
        $gula = Ingredient::create(['name' => 'Gula', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 15000, 'stock' => 500]);

        Livewire::actingAs($user)->test('fnb.count-create')
            ->call('sameAsSystem', $ayam->id)->assertSet('counted.'.$ayam->id, 0)
            ->set('counted.'.$gula->id, 5)->set('counted.'.$gula->id, null)
            ->call('save')->assertHasNoErrors()->assertRedirect(route('fnb.counts'));
        $this->assertSame([0, 500], [(int) $ayam->fresh()->stock, (int) $gula->fresh()->stock]);
    }

    // ---------- pindah toko, panduan, bantuan ----------

    public function test_paket_habis_menawarkan_toko_lain_yang_masih_aktif(): void
    {
        [$user, $a] = $this->makeUserWithTenant('kasir', 'Toko Aktif');
        [, $foreign] = $this->makeUserWithTenant('owner', 'Toko Orang');
        [, $b] = $this->makeUserWithTenant('owner', 'Toko Habis');
        foreach ([$a, $b] as $t) {
            $t->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => $t->is($a) ? now()->addMonth() : now()->subDay()]);
        }
        $b->update(['subscription_status' => 'expired']);
        TenantUser::create(['tenant_id' => $b->id, 'user_id' => $user->id, 'role' => 'kasir']);
        $user->forceFill(['current_tenant_id' => $b->id])->save();
        TenantContext::set($b->fresh(), 'kasir');

        $page = Livewire::actingAs($user)->test('billing.expired')->assertSee('Toko Aktif')->assertDontSee('Toko Orang');
        $page->call('switchTo', $foreign->id)->assertNoRedirect();
        $page->call('switchTo', $a->id)->assertRedirect(route('pos'));
        $this->assertSame($a->id, $user->fresh()->current_tenant_id);
    }

    public function test_putar_tur_kasir_warung_membuka_kasir_warung(): void
    {
        [$user] = $this->warung();
        TenantContext::clear();   // seperti request sungguhan: konteks diisi middleware
        $this->actingAs($user)->post(route('guide.replay', 'fnb_cashier'))->assertRedirect(route('fnb.cashier'));
    }

    public function test_penanda_balasan_milik_kasir_tidak_hilang_saat_pemilik_membuka_bantuan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant();
        [$kasir] = $this->makeUserWithTenant('kasir');
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        TenantContext::set($tenant, 'owner');
        foreach ([$owner, $kasir] as $u) {
            SupportTicket::open($tenant, $u, array_key_first(SupportTicket::CATEGORIES), 'Struk tidak keluar sama sekali', [])
                ->forceFill(['last_admin_reply_at' => now()->addMinute(), 'seen_at' => null])->save();
        }
        $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('1 balasan baru')->assertSee('Ulangi panduan');

        $this->travel(5)->minutes();
        $this->get(route('support'))->assertOk();
        $this->assertSame([0, 1], [SupportTicket::unseenFor($owner, $tenant), SupportTicket::unseenFor($kasir, $tenant)]);
    }
}

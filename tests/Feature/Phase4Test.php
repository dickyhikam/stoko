<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\Ingredient;
use App\Models\LoyaltyProgram;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\RecipeService;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Fase 4: shift kasir, poin member, bahan & resep (HPP). */
class Phase4Test extends TestCase
{
    use RefreshDatabase;

    private function product(int $price = 10000, array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Menu '.uniqid(), 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
    }

    private function warung(string $role = 'owner'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role, 'Warung F4');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        return [$user, $tenant];
    }

    // ---------- shift ----------

    public function test_shift_menghitung_uang_laci_dari_tunai_yang_diterima_kasir(): void
    {
        [$owner] = $this->warung();
        $p = $this->product(10000);
        $svc = app(ShiftService::class);
        $shift = $svc->open($owner, 200000);

        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 50000);                            // tunai 20rb, kembali 30rb
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 10000, ['payment_method' => 'qris']); // QRIS tidak ke laci
        $open = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 3]], 0, ['customer_label' => 'Budi', 'pay_later' => true]);
        app(SaleService::class)->settle([$open->id], 'tunai', 30000, $owner);                                       // bayar nanti → masuk shift penerima

        $sum = $svc->summary($shift);
        $this->assertSame(50000, $sum['cash']);
        $this->assertSame(10000, $sum['qris']);
        $this->assertSame(250000, $sum['expected']);

        $closed = $svc->close($shift, 245000, 'beli es batu');
        $this->assertSame(-5000, $closed->difference());
        $this->assertNull($svc->current($owner));
    }

    public function test_shift_tidak_bisa_dibuka_dua_kali_dan_kasir_hanya_lihat_miliknya(): void
    {
        [$owner, $tenant] = $this->warung();
        app(ShiftService::class)->open($owner, 0);
        $this->expectExceptionObject(new RuntimeException('Shift kamu masih terbuka. Tutup dulu sebelum buka baru.'));
        try {
            app(ShiftService::class)->open($owner, 0);
        } finally {
            $kasir = User::create(['name' => 'K', 'email' => 'k@f4.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
            TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
            CashierShift::create(['user_id' => $owner->id, 'opened_at' => now()->subDay(), 'closed_at' => now()->subDay()->addHours(8), 'opening_cash' => 0, 'expected_cash' => 1000, 'closing_cash' => 1000]);
            $this->actingAs($kasir)->get('/shift')->assertOk()->assertSee('Belum ada shift yang ditutup');
            TenantContext::set($tenant, 'owner');
            Livewire::actingAs($owner)->test('shifts.index')->assertSee($owner->name);
        }
    }

    public function test_halaman_shift_buka_dan_tutup(): void
    {
        [$owner] = $this->warung();
        Livewire::actingAs($owner)->test('shifts.index')
            ->set('openingCash', '150.000')->call('open')->assertSee('Seharusnya di laci')
            ->set('countedCash', '150000')->call('close')->assertSee('Pas');
        $this->assertSame(0, CashierShift::first()->difference());
        $this->assertAuthenticatedAs($owner);
    }

    public function test_kasir_otomatis_keluar_setelah_tutup_shift(): void
    {
        [$kasir] = $this->warung('kasir');
        Livewire::actingAs($kasir)->test('shifts.index')
            ->set('openingCash', '100000')->call('open')
            ->set('countedCash', '90000')->call('close')
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertNotNull(CashierShift::first()->closed_at);
        $this->assertSame('Shift ditutup · kurang Rp 10.000. Silakan masuk lagi untuk shift berikutnya.', session('status'));
    }

    // ---------- poin member ----------

    private function loyalty(): Customer
    {
        LoyaltyProgram::current()->update(['is_active' => true, 'earn_per' => 10000, 'point_value' => 100, 'min_redeem' => 10]);

        return Customer::create(['name' => 'Bu Rina', 'phone' => '0812']);
    }

    public function test_belanja_dapat_poin_tukar_poin_jadi_potongan_dan_void_mengembalikan(): void
    {
        $this->warung();
        $c = $this->loyalty();
        $p = $this->product(25000);

        $a = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 2]], 50000, ['customer_id' => $c->id]);
        $this->assertSame(5, $a->points_earned);
        $this->assertSame(5, $c->fresh()->points);

        $c->update(['points' => 30]);
        // Tukar 30 poin = Rp 3.000 dari 25.000
        $b = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 22000, ['customer_id' => $c->id, 'redeem_points' => 30]);
        $this->assertSame(22000, (int) $b->total_amount);
        $this->assertSame(3000, (int) $b->discount_amount);
        $this->assertSame(30, $b->points_redeemed);
        $this->assertSame(2, $b->points_earned);          // 22.000 / 10.000
        $this->assertSame(2, $c->fresh()->points);

        app(SaleService::class)->void($b, 'salah input', auth()->user());
        $this->assertSame(30, $c->fresh()->points);       // 2 − 2 + 30
        $this->assertSame(4, $c->pointLogs()->count());
    }

    public function test_tukar_poin_ditolak_kalau_kurang_atau_di_bawah_minimal_dan_dibatasi_total(): void
    {
        $this->warung();
        $c = $this->loyalty();
        $p = $this->product(500);
        $c->update(['points' => 50]);

        foreach ([[60, 'tidak cukup'], [5, 'Minimal']] as [$pts, $msg]) {
            try {
                app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 500, ['customer_id' => $c->id, 'redeem_points' => $pts]);
                $this->fail('harus ditolak');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($msg, $e->getMessage());
            }
        }

        // Total Rp 500 → maksimal 5 poin terpakai, sisanya tetap milik pelanggan
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'redeem_points' => 50]);
        $this->assertSame(0, (int) $sale->total_amount);
        $this->assertSame(5, $sale->points_redeemed);
        $this->assertSame(45, $c->fresh()->points);
    }

    public function test_tagihan_terbuka_dapat_poin_saat_dibayar_dan_kasir_warung_bisa_pilih_member(): void
    {
        [$owner] = $this->warung();
        $c = $this->loyalty();
        $p = $this->product(20000);

        $open = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $c->id, 'pay_later' => true, 'customer_label' => 'Bu Rina']);
        $this->assertSame(0, $c->fresh()->points);
        app(SaleService::class)->settle([$open->id], 'tunai', 20000, $owner);
        $this->assertSame(2, $c->fresh()->points);

        $found = Livewire::actingAs($owner)->test('fnb.cashier')->call('searchMembers', 'rina')->effects['returns'][0];
        $this->assertSame('Bu Rina', $found[0]['name']);
        $res = Livewire::actingAs($owner)->test('fnb.cashier')
            ->call('checkout', [['product_id' => $p->id, 'qty' => 1]], 'tunai', 20000, 'dine_in', null, null, false, null, $c->id, 0)
            ->effects['returns'][0];
        $this->assertSame(2, $res['sale']['points']);
    }

    public function test_pengaturan_poin_di_halaman_pelanggan(): void
    {
        [$owner] = $this->warung();
        Livewire::actingAs($owner)->test('customers.index')
            ->set('loyaltyActive', true)->set('earnPer', '20000')->set('pointValue', '200')->set('minRedeem', '5')
            ->call('saveLoyalty')->assertHasNoErrors();
        $p = LoyaltyProgram::first();
        $this->assertTrue($p->is_active);
        $this->assertSame(20000, $p->earn_per);
    }

    // ---------- bahan & resep ----------

    public function test_resep_menghitung_hpp_dan_stok_bahan_berkurang_saat_terjual(): void
    {
        [$owner] = $this->warung();
        $ayam = Ingredient::create(['name' => 'Ayam', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 40000, 'stock' => 2000]);
        $mie = Ingredient::create(['name' => 'Mie', 'unit' => 'gram', 'pack_size' => 500, 'pack_price' => 10000, 'stock' => 1000]);
        $p = $this->product(15000);

        $cost = app(RecipeService::class)->saveRecipe($p, [$ayam->id => 50, $mie->id => 100]);
        $this->assertSame(4000, $cost); // 50×40 + 100×20
        $this->assertSame(4000, (int) $p->fresh()->purchase_price);

        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 3]], 45000);
        $this->assertSame(1850, $ayam->fresh()->stock);
        $this->assertSame(700, $mie->fresh()->stock);
        $this->assertSame(4000, (int) $sale->items->first()->purchase_price);

        app(SaleService::class)->void($sale, 'salah', $owner);
        $this->assertSame(2000, $ayam->fresh()->stock);

        // Harga ayam naik → HPP menu ikut naik
        app(RecipeService::class)->restock($ayam, 1000, 50000);
        $this->assertSame(4500, (int) $p->fresh()->purchase_price);
        $this->assertSame(3000, $ayam->fresh()->stock);
    }

    public function test_pesanan_dari_meja_juga_memakai_bahan(): void
    {
        $this->warung();
        $telur = Ingredient::create(['name' => 'Telur', 'unit' => 'pcs', 'pack_size' => 10, 'pack_price' => 20000, 'stock' => 10]);
        $p = $this->product(5000);
        app(RecipeService::class)->saveRecipe($p, [$telur->id => 1]);
        $table = DiningTable::create(['name' => 'Meja 1']);
        TenantContext::current()->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth()]);

        app(\App\Services\OrderService::class)->placeSelfOrder($table->fresh(), [['product_id' => $p->id, 'qty' => 2]]);
        $this->assertSame(8, $telur->fresh()->stock);
    }

    public function test_halaman_bahan_khusus_warung_owner_admin_dan_terisolasi(): void
    {
        [$owner] = $this->warung();
        $i = Ingredient::create(['name' => 'Cabai', 'unit' => 'gram', 'pack_size' => 1000, 'pack_price' => 60000, 'stock' => 100, 'min_stock' => 200]);
        $this->get('/bahan')->assertOk()->assertSee('Cabai')->assertSee('Hampir habis');

        Livewire::actingAs($owner)->test('fnb.ingredients')
            ->call('openStock', $i->id, 'restock')->set('qty', '500')->set('totalPrice', '30000')->call('saveStock')
            ->call('openStock', $i->id, 'adjust')->set('qty', '550')->call('saveStock');
        $this->assertSame(550, $i->fresh()->stock);
        $this->assertSame(2, $i->movements()->count()); // masuk + penyesuaian

        [$retail] = $this->makeUserWithTenant('owner');
        $this->actingAs($retail)->get('/bahan')->assertNotFound();

        [$other] = $this->warung();
        $this->assertNull(Ingredient::find($i->id));
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::actingAs($other)->test('fnb.ingredients')->call('openIngredient', $i->id);
    }

    public function test_simpan_resep_lewat_halaman(): void
    {
        [$owner] = $this->warung();
        $i = Ingredient::create(['name' => 'Beras', 'unit' => 'gram', 'pack_size' => 5000, 'pack_price' => 70000]);
        $p = $this->product(4000);

        Livewire::actingAs($owner)->test('fnb.ingredients')
            ->call('openRecipe', $p->id)
            ->set('rows.0.ingredient_id', $i->id)->set('rows.0.quantity', '150')
            ->assertSee('Rp 2.100')
            ->call('saveRecipe')->assertHasNoErrors();
        $this->assertSame(2100, (int) $p->fresh()->purchase_price);
    }
}

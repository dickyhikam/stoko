<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Kasir warung & tagihan meja: transfer, kartu, dan hutang (hutang hanya di paket yang punya fitur customer_debt). */
class HutangWarungTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:Tenant,2:Product,3:Customer} */
    private function warung(string $plan = 'lengkap', string $role = 'kasir'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role);
        $tenant->update([
            'business_type' => 'fnb', 'subscription_plan' => $plan, 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth(),
            'payment_settings' => ['transfer' => true, 'kartu' => true],
        ]);
        TenantContext::set($tenant->fresh(), $role);
        $teh = Product::create(['name' => 'Es Teh', 'unit' => 'gelas', 'purchase_price' => 0, 'selling_price' => 5000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);

        return [$user, $tenant->fresh(), $teh, Customer::create(['name' => 'Bu Sari', 'phone' => '0811'])];
    }

    public function test_transfer_dan_kartu_untuk_semua_paket(): void
    {
        [$user, , $teh] = $this->warung('gratis', 'owner');   // akun kasir tidak ada di paket gratis

        $this->actingAs($user)->get('/kasir')->assertOk()
            ->assertSee("confirmMethod = 'transfer'", false)
            ->assertSee("confirmMethod = 'kartu'", false)
            ->assertDontSee('Catat hutang');
        foreach (['transfer', 'kartu'] as $method) {
            $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['method' => $method, 'paid' => 5000]);
            $this->assertTrue($r['ok'], json_encode($r));
            $this->assertSame($method, $r['sale']['method']);
        }
    }

    public function test_hutang_dengan_uang_muka_masuk_saldo_pelanggan_laci_dan_laporan(): void
    {
        [$user, , $teh, $bu] = $this->warung();
        $this->actingAs($user)->get('/kasir')->assertOk()->assertSee('Catat hutang');
        $shift = app(ShiftService::class)->open($user, 0);

        $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 4]], ['debt' => true, 'paid' => 8000, 'customer_id' => $bu->id]);

        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertSame([12000, 0, 'hutang'], [$r['sale']['debt'], $r['sale']['change'], $r['sale']['method']]);
        $this->assertSame(12000, (int) $bu->fresh()->debt_balance);
        $this->assertSame(8000, Sale::first()->cashAtCheckout());
        $this->assertSame(8000, app(ShiftService::class)->summary($shift->fresh())['expected'] ?? null);
        $this->assertSame(20000, (int) collect(SalesReport::byPayment(now()->startOfDay(), now()->endOfDay()))->sum('total'));
    }

    public function test_hutang_ditolak_tanpa_paket_tanpa_pelanggan_atau_pelanggan_toko_lain(): void
    {
        $other = $this->warung()[3];
        [$user, , $teh, $bu] = $this->warung('gratis', 'owner');   // akun kasir tidak ada di paket gratis
        $item = [['product_id' => $teh->id, 'qty' => 1]];
        $this->assertFalse($this->fnbCheckout($user, $item, ['debt' => true, 'customer_id' => $bu->id])['ok']);
        // Yang berbayar hanya hutangnya: pelanggan (untuk poin) boleh ditambah di semua paket
        Livewire::actingAs($user)->test('fnb.cashier')->call('addMember', 'Pak Joko')->assertOk();
        $this->assertTrue(Customer::where('name', 'Pak Joko')->exists());

        [$user, , $teh] = $this->warung();
        $item = [['product_id' => $teh->id, 'qty' => 1]];
        $this->assertFalse($this->fnbCheckout($user, $item, ['debt' => true])['ok']);
        $this->assertFalse($this->fnbCheckout($user, $item, ['debt' => true, 'customer_id' => $other->id])['ok']);
        // Tanpa tanda hutang, uang kurang tetap ditolak walau pelanggannya dipilih
        $this->assertFalse($this->fnbCheckout($user, $item, ['customer_id' => Customer::first()->id, 'paid' => 1000])['ok']);
        $this->assertSame(0, Sale::count());
    }

    public function test_hutang_saat_offline_tetap_hutang_dan_kiriman_ulang_tidak_ganda(): void
    {
        [$user, $tenant, $teh, $bu] = $this->warung(role: 'owner');
        $entry = ['uuid' => (string) \Illuminate\Support\Str::uuid(), 'debt' => true, 'paid' => 1000, 'customer_id' => $bu->id];
        $tenant->update(['subscription_plan' => 'gratis']);   // paketnya berakhir sebelum sempat terkirim

        foreach ([1, 2] as $try) {
            $r = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], $entry, offline: true);
            $this->assertTrue($r['ok'], json_encode($r));
        }
        $this->assertSame(1, Sale::count());
        $this->assertSame(4000, (int) $bu->fresh()->debt_balance);
        $this->assertFalse((bool) Sale::first()->is_paid_off);
    }

    public function test_pelanggan_dihapus_selagi_offline_penjualannya_tetap_tercatat(): void
    {
        [$user, , $teh, $bu] = $this->warung();
        $id = $bu->id;
        $bu->delete();
        $item = [['product_id' => $teh->id, 'qty' => 1]];

        $this->assertTrue($this->fnbCheckout($user, $item, ['paid' => 5000, 'customer_id' => $id], offline: true)['ok']);
        $this->assertNull(Sale::first()->customer_id);
        // Hutang tanpa orangnya tidak boleh diam-diam jadi lunas
        $this->assertFalse($this->fnbCheckout($user, $item, ['debt' => true, 'customer_id' => $id], offline: true)['ok']);
    }

    public function test_tagihan_meja_dibayar_sebagian_sisanya_hutang(): void
    {
        [$user, , $teh, $bu] = $this->warung();
        $ids = [];
        foreach ([2, 3] as $qty) {
            $ids[] = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => $qty]], ['later' => true, 'label' => 'Rina'])['sale']['id'];
        }

        // 12.000 dari 25.000: tagihan pertama (10.000) lunas, yang kedua kurang 13.000
        Livewire::actingAs($user)->test('fnb.tables')->call('pay', $ids, 'tunai', 12000, $bu->id)
            ->assertDispatched('toast', message: 'Tersimpan · hutang Rp 13.000');

        [$a, $b] = [Sale::find($ids[0]), Sale::find($ids[1])];
        $this->assertSame(['tunai', 10000, 0, true, null], [$a->payment_method, (int) $a->paid_amount, (int) $a->debt_amount, (bool) $a->is_paid_off, $a->customer_id]);
        $this->assertSame(['hutang', 2000, 13000, false, $bu->id], [$b->payment_method, (int) $b->paid_amount, (int) $b->debt_amount, (bool) $b->is_paid_off, $b->customer_id]);
        $this->assertSame(0, (int) $b->change_amount);
        $this->assertSame(13000, (int) $bu->fresh()->debt_balance);

        app(SaleService::class)->void($b->fresh(), 'salah catat', $user);
        $this->assertSame(0, (int) $bu->fresh()->debt_balance);
    }

    public function test_tagihan_meja_hutang_ditolak_tanpa_paket_dan_pelanggan_toko_lain(): void
    {
        $other = $this->warung()[3];
        [$user, $tenant, $teh, $bu] = $this->warung(role: 'owner');
        $id = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['later' => true, 'label' => 'Rina'])['sale']['id'];
        $page = Livewire::actingAs($user)->test('fnb.tables');

        $page->call('pay', [$id], 'tunai', 0, $other->id);
        $page->call('pay', [$id], 'tunai', -5000, $bu->id);
        $page->call('pay', [$id], 'tunai', 1000);
        $this->assertTrue(Sale::find($id)->isOpen());

        $tenant->update(['subscription_plan' => 'gratis']);
        TenantContext::set($tenant->fresh(), 'owner');
        $page->call('pay', [$id], 'tunai', 0, $bu->id);
        $this->assertTrue(Sale::find($id)->isOpen());

        $page->call('pay', [$id], 'transfer', 5000);
        $this->assertSame('transfer', Sale::find($id)->payment_method);
    }

    public function test_tambah_pelanggan_dari_kasir(): void
    {
        [$user] = $this->warung();
        $cashier = app('livewire')->actingAs($user)->test('fnb.cashier');

        $cashier->call('addMember', 'Pak Joko', '0822')->assertReturned(fn ($r) => $r['ok'] && $r['member']['name'] === 'Pak Joko' && $r['member']['debt'] === 0);
        $cashier->call('addMember', 'Orang Lain', '0822')->assertReturned(fn ($r) => ! $r['ok'] && str_contains($r['message'], 'Pak Joko'));
        $cashier->call('addMember', 'X')->assertReturned(fn ($r) => ! $r['ok']);
        $cashier->call('searchMembers', 'jok')->assertReturned(fn ($r) => count($r) === 1);
    }
}

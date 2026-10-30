<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\OrderService;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Fase 2 F&B: meja, bayar nanti, pesan dari meja (QR), papan pesanan. */
class FnbTablesTest extends TestCase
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

    // ---------- akses ----------

    public function test_halaman_meja_hanya_untuk_warung_dan_atur_meja_hanya_owner_admin(): void
    {
        [$owner, $tenant] = $this->warung();
        $this->actingAs($owner)->get('/meja')->assertOk()->assertSee('Meja 1');
        $this->actingAs($owner)->get('/meja/atur')->assertOk();
        $this->actingAs($owner)->get('/pesanan')->assertOk();

        $kasir = User::create(['name' => 'Kasir', 'email' => 'k@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $this->actingAs($kasir)->get('/meja')->assertOk();
        $this->actingAs($kasir)->get('/pesanan')->assertOk();
        $this->actingAs($kasir)->get('/meja/atur')->assertForbidden();

        [$retail] = $this->makeUserWithTenant('owner');
        $this->actingAs($retail)->get('/meja')->assertNotFound();
        $this->actingAs($retail)->get('/pesanan')->assertNotFound();
    }

    public function test_meja_terisolasi_per_tenant(): void
    {
        [, $a, , $tableA] = $this->warung();
        [, $b] = $this->warung();

        TenantContext::set($b, 'owner');
        $this->assertNull(DiningTable::find($tableA->id));
        $this->assertSame(1, DiningTable::count());

        // Meja milik warung lain tidak bisa dipakai di kasir
        $p = Product::first();
        $this->expectException(RuntimeException::class);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1, 'modifiers' => [$p->modifierGroups->first()->modifiers->first()->id => 1]]], 0, [
            'dining_table_id' => $tableA->id, 'pay_later' => true,
        ]);
    }

    // ---------- atur meja ----------

    public function test_tambah_meja_massal_melanjutkan_nomor_dan_nama_unik(): void
    {
        [$owner] = $this->warung();

        Livewire::actingAs($owner)->test('fnb.tables-manage')
            ->set('bulkCount', 3)->call('addBulk')
            ->set('newName', 'Meja 2')->call('add')->assertHasErrors('newName')
            ->set('newName', 'Lesehan A')->call('add')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['Meja 1', 'Meja 2', 'Meja 3', 'Meja 4', 'Lesehan A'],
            DiningTable::pluck('name')->all()
        );
    }

    public function test_meja_dengan_tagihan_terbuka_tidak_bisa_dihapus_dan_qr_baru_mengganti_token(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        app(SaleService::class)->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);

        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('delete', $table->id);
        $this->assertNotNull(DiningTable::find($table->id));

        $old = $table->qr_token;
        Livewire::actingAs($owner)->test('fnb.tables-manage')->call('regenerate', $table->id);
        $this->assertNotSame($old, $table->fresh()->qr_token);
    }

    public function test_halaman_cetak_qr_berisi_svg(): void
    {
        [$owner] = $this->warung();
        $this->actingAs($owner)->get('/meja/qr')->assertOk()->assertSee('<svg', false)->assertSee('Meja 1');
    }

    // ---------- bayar nanti & tagihan ----------

    public function test_kasir_bayar_nanti_jadi_tagihan_terbuka_dan_tidak_masuk_laporan(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();

        $res = Livewire::actingAs($owner)->test('fnb.cashier')
            ->call('checkout', [$this->line($mie, $level, 2)], 'tunai', 0, 'dine_in', null, $table->id, true)
            ->effects['returns'][0] ?? null;

        $this->assertTrue($res['ok'] ?? false, json_encode($res));
        $this->assertTrue($res['sale']['open']);
        $sale = Sale::first();
        $this->assertSame(Sale::STATUS_OPEN, $sale->status);
        $this->assertSame($table->id, $sale->dining_table_id);
        $this->assertSame('waiting', $sale->fulfillment_status);
        $this->assertSame(24000, (int) $sale->total_amount);
        $this->assertSame(0, Sale::completed()->count());
    }

    public function test_bayar_nanti_wajib_meja_atau_nama(): void
    {
        [$owner, , $mie, , $level] = $this->warung();

        $res = Livewire::actingAs($owner)->test('fnb.cashier')
            ->call('checkout', [$this->line($mie, $level)], 'tunai', 0, 'dine_in', null, null, true)
            ->effects['returns'][0] ?? null;

        $this->assertFalse($res['ok']);
        $this->assertSame(0, Sale::count());
    }

    public function test_bayar_semua_tagihan_meja_kembalian_di_transaksi_terakhir(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $svc = app(SaleService::class);
        $a = $svc->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);
        $b = $svc->checkout([$this->line($mie, $level, 1, 'Level 5')], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);

        Livewire::actingAs($owner)->test('fnb.tables')->call('pay', [$a->id, $b->id], 'tunai', 30000)->assertHasNoErrors();

        $a->refresh(); $b->refresh();
        $this->assertSame(Sale::STATUS_COMPLETED, $a->status);
        $this->assertSame(Sale::STATUS_COMPLETED, $b->status);
        $this->assertSame(12000, (int) $a->paid_amount);
        $this->assertSame(0, (int) $a->change_amount);
        // 30.000 − (12.000 + 13.000) = 5.000
        $this->assertSame(5000, (int) $b->change_amount);
        $this->assertSame(18000, (int) $b->paid_amount);
        $this->assertSame(25000, (int) Sale::completed()->sum('total_amount'));
    }

    public function test_bayar_tagihan_ditolak_kalau_kurang_atau_sudah_dibayar(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $sale = app(SaleService::class)->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);
        $svc = app(SaleService::class);

        try {
            $svc->settle([$sale->id], 'tunai', 5000, $owner);
            $this->fail('Bayar kurang harus ditolak');
        } catch (RuntimeException) {
        }
        $this->assertTrue($sale->fresh()->isOpen());

        $svc->settle([$sale->id], 'qris', 12000, $owner);
        $this->expectException(RuntimeException::class);
        $svc->settle([$sale->id], 'tunai', 12000, $owner);
    }

    public function test_tagihan_warung_lain_tidak_bisa_dibayar(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $sale = app(SaleService::class)->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);

        [$other] = $this->warung();
        $this->expectException(RuntimeException::class);
        app(SaleService::class)->settle([$sale->id], 'tunai', 99999, $other);
    }

    public function test_kasir_bisa_membatalkan_tagihan_terbuka_stok_kembali(): void
    {
        [, $tenant, , $table] = $this->warung();
        $kasir = User::create(['name' => 'Kasir', 'email' => 'k2@example.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $teh = Product::create(['name' => 'Teh Botol', 'unit' => 'botol', 'purchase_price' => 3000, 'selling_price' => 5000, 'stock' => 10, 'track_stock' => true, 'min_stock' => 0]);

        $sale = app(SaleService::class)->checkout([['product_id' => $teh->id, 'qty' => 2]], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);
        $this->assertSame(8, $teh->fresh()->stock);

        TenantContext::set($tenant, 'kasir');
        Livewire::actingAs($kasir)->test('fnb.tables')->call('cancel', $sale->id, 'pembeli tidak jadi')->assertHasNoErrors();

        $this->assertTrue($sale->fresh()->isVoid());
        $this->assertSame(10, $teh->fresh()->stock);
    }

    // ---------- pesan dari meja ----------

    public function test_pembeli_scan_qr_melihat_menu_tanpa_login(): void
    {
        [, , , $table] = $this->warung();
        $this->asGuest();

        $this->get('/m/'.$table->qr_token)->assertOk()->assertSee('Meja 1')->assertSee('Mie Ayam');
        $this->get('/m/token-salah')->assertOk()->assertSee('Pemesanan tidak tersedia')->assertDontSee('Mie Ayam');
    }

    public function test_meja_nonaktif_atau_warung_habis_tidak_menerima_pesanan(): void
    {
        [, $tenant, , $table] = $this->warung();
        $table->update(['is_active' => false]);
        $this->asGuest();
        $this->get('/m/'.$table->qr_token)->assertSee('Pemesanan tidak tersedia');

        $table->update(['is_active' => true]);
        $tenant->update(['subscription_status' => 'expired']);
        $this->get('/m/'.$table->qr_token)->assertSee('Pemesanan tidak tersedia');
    }

    public function test_pesan_dari_meja_khusus_paket_berbayar_meja_tetap_bisa_dipakai(): void
    {
        [$owner, $tenant, $mie, $table, $level] = $this->warung();
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);

        // Meja & bayar nanti tetap jalan di Paket Gratis
        $this->actingAs($owner)->get('/meja')->assertOk();
        $this->actingAs($owner)->get('/meja/atur')->assertOk()->assertSee('paket berbayar')->assertDontSee('Cetak semua QR');
        $this->actingAs($owner)->get('/meja/qr')->assertRedirect(route('more.plan', ['fitur' => 'self_order']));
        $sale = app(SaleService::class)->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);
        $this->assertTrue($sale->isOpen());

        // QR meja tidak menerima pesanan
        $this->asGuest();
        $this->get('/m/'.$table->qr_token)->assertSee('Pemesanan tidak tersedia')->assertDontSee('Mie Ayam');
        $this->expectException(RuntimeException::class);
        app(OrderService::class)->placeSelfOrder($table->fresh(), [$this->line($mie, $level)]);
    }

    public function test_pesan_dari_meja_bisa_dimatikan_dari_panel_paket(): void
    {
        [, $tenant, , $table] = $this->warung();
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addMonth()]);
        $this->asGuest();
        $this->get('/m/'.$table->qr_token)->assertSee('Mie Ayam');

        // Panel super-admin menyimpan override fitur per paket di Site 'plans'
        \App\Support\Site::put('plans', ['plans' => ['lengkap' => ['features' => ['self_order' => false]]]]);
        $this->get('/m/'.$table->qr_token)->assertSee('Pemesanan tidak tersedia');
    }

    public function test_pesanan_dari_meja_masuk_dapur_belum_bayar_harga_dari_server(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $this->asGuest();

        $line = $this->line($mie, $level, 2, 'Level 5') + ['price' => 1, 'unit' => 1, 'note' => 'tanpa sayur'];
        $res = Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', [$line], 'Budi')
            ->effects['returns'][0] ?? null;
        $this->assertTrue($res['ok'] ?? false, json_encode($res));

        $sale = Sale::withoutGlobalScopes()->with('items')->first();
        $this->assertSame(Sale::SOURCE_SELF_ORDER, $sale->source);
        $this->assertSame(Sale::STATUS_OPEN, $sale->status);
        $this->assertSame('waiting', $sale->fulfillment_status);
        $this->assertSame('Budi', $sale->customer_label);
        $this->assertNull($sale->user_id);
        $this->assertSame(26000, (int) $sale->total_amount);
        $this->assertSame('tanpa sayur', $sale->items->first()->note);
        $this->assertSame([$sale->id], session('self_orders'));

        // Pembeli melihat status pesanannya sendiri
        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertSee('Belum bayar')->assertSee('Mie Ayam');
    }

    public function test_pesanan_dari_meja_dibatasi_jumlah_dan_frekuensi(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        $c = Livewire::test('self-order.menu', ['token' => $table->qr_token]);
        $tooMany = $c->call('placeOrder', [$this->line($mie, $level, OrderService::MAX_QTY + 1)])->effects['returns'][0];
        $this->assertFalse($tooMany['ok']);

        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($c->call('placeOrder', [$this->line($mie, $level)])->effects['returns'][0]['ok']);
        }
        $this->assertFalse($c->call('placeOrder', [$this->line($mie, $level)])->effects['returns'][0]['ok']);
        $this->assertSame(5, Sale::withoutGlobalScopes()->count());
    }

    public function test_pembeli_tidak_melihat_pesanan_orang_lain(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        app(SaleService::class)->checkout([$this->line($mie, $level)], 0, ['dining_table_id' => $table->id, 'pay_later' => true]);
        $this->asGuest();

        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertDontSee('Mie Ayam');
    }

    // ---------- papan pesanan ----------

    public function test_papan_pesanan_memajukan_status_sampai_selesai(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $sale = app(OrderService::class)->placeSelfOrder($table, [$this->line($mie, $level)], null);

        $board = Livewire::actingAs($owner)->test('fnb.orders')->assertSee('DARI MEJA')->assertSee('BELUM BAYAR');
        foreach (['preparing', 'ready', 'served'] as $expected) {
            $board->call('advance', $sale->id);
            $this->assertSame($expected, $sale->fresh()->fulfillment_status);
        }
        Livewire::actingAs($owner)->test('fnb.orders')->assertDontSee('DARI MEJA');

        $this->expectException(RuntimeException::class);
        app(OrderService::class)->advance($sale->fresh());
    }

    public function test_papan_pesanan_seret_kartu_ke_kolom_lain_termasuk_mundur(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $sale = app(OrderService::class)->placeSelfOrder($table, [$this->line($mie, $level)], null);

        $board = Livewire::actingAs($owner)->test('fnb.orders');
        $board->call('move', $sale->id, 0, 'ready');
        $this->assertSame('ready', $sale->fresh()->fulfillment_status);
        $board->call('move', $sale->id, 0, 'preparing');
        $this->assertSame('preparing', $sale->fresh()->fulfillment_status);

        // "Selesai" tidak bisa lewat seret; pesanan yang sudah selesai tidak bisa ditarik balik
        $board->call('move', $sale->id, 0, 'served');
        $this->assertSame('preparing', $sale->fresh()->fulfillment_status);
        $sale->forceFill(['fulfillment_status' => 'served'])->save();
        $board->call('move', $sale->id, 0, 'waiting');
        $this->assertSame('served', $sale->fresh()->fulfillment_status);
    }

    public function test_kasir_dibuka_dari_meja_langsung_memilih_meja_itu(): void
    {
        [$owner, , , $table] = $this->warung();

        $this->actingAs($owner)->get('/meja')->assertOk();
        Livewire::actingAs($owner)->test('fnb.tables')->call('selectTable', $table->id)
            ->assertSee(route('fnb.cashier', ['meja' => $table->id]), false);
        Livewire::withQueryParams(['meja' => $table->id])->actingAs($owner)->test('fnb.cashier')
            ->assertSee('tableId: '.$table->id, false);
        Livewire::withQueryParams(['meja' => 99999])->actingAs($owner)->test('fnb.cashier')
            ->assertSee('tableId: null', false);
    }

    public function test_transaksi_kasir_warung_masuk_papan_tapi_retail_tidak(): void
    {
        [$owner, , $mie, , $level] = $this->warung();
        Livewire::actingAs($owner)->test('fnb.cashier')->call('checkout', [$this->line($mie, $level)], 'tunai', 12000, 'takeaway', 'Pak Budi');
        $this->assertSame('waiting', Sale::first()->fulfillment_status);
        $this->assertSame(Sale::STATUS_COMPLETED, Sale::first()->status);

        $this->makeUserWithTenant('owner');
        $p = Product::create(['name' => 'Gula', 'unit' => 'kg', 'purchase_price' => 1, 'selling_price' => 15000, 'stock' => 5, 'min_stock' => 0]);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 15000);
        $this->assertNull($sale->fulfillment_status);
        $this->assertSame(Sale::SOURCE_CASHIER, $sale->source);
    }
}

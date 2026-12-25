<?php

use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Models\User;
use App\Services\OrderService;
use App\Services\ShiftService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC warung bagian depan — test pengaman (throwaway).
 * Kebalikan dari WarungDepanQcTest: di sini test LULUS berarti perlindungannya BEKERJA (status "OK" di laporan).
 */
class WarungDepanSanityTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:\App\Models\Tenant,2:Product,3:DiningTable,4:ModifierGroup} */
    private function warung(string $name = 'Warung Uji'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', $name);
        $tenant->update(['business_type' => 'fnb']);

        $level = ModifierGroup::create(['name' => 'Level', 'is_required' => true, 'min_select' => 1, 'max_select' => 1]);
        $level->modifiers()->createMany([['name' => 'Level 1', 'price' => 0], ['name' => 'Level 5', 'price' => 1000]]);
        $mie = Product::create(['name' => 'Mie Ayam '.$name, 'unit' => 'porsi', 'purchase_price' => 0, 'selling_price' => 12000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);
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

    private function order(DiningTable $table, array $items, ?string $name = null): array
    {
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        return Livewire::test('self-order.menu', ['token' => $table->qr_token])
            ->call('placeOrder', $items, $name)->effects['returns'][0];
    }

    public function test_qr_warung_a_tidak_bisa_memesan_menu_atau_pilihan_milik_warung_b(): void
    {
        [, , $mieA, $tableA, $levelA] = $this->warung('A');
        $lineA = $this->line($mieA, $levelA);
        [, , $mieB, , $levelB] = $this->warung('B');
        $lineB = $this->line($mieB, $levelB);
        $modB = array_key_first($lineB['modifiers']);
        $this->asGuest();

        // Menu warung B lewat QR warung A
        $r1 = $this->order($tableA, [$lineB]);
        $this->assertFalse($r1['ok']);
        $this->assertSame('Menu/barang tidak ditemukan atau sudah nonaktif', $r1['message']);

        // Menu warung A + pilihan milik warung B
        $r2 = $this->order($tableA, [['product_id' => $mieA->id, 'qty' => 1, 'modifiers' => [$modB => 1]]]);
        $this->assertFalse($r2['ok']);
        $this->assertStringContainsString('tidak valid', $r2['message']);

        // Harga/meja kiriman pembeli diabaikan: harga dari server, meja dari token
        $r3 = $this->order($tableA, [$lineA + ['price' => 1, 'unit' => 1, 'subtotal' => 1, 'dining_table_id' => 999]]);
        $this->assertTrue($r3['ok'], json_encode($r3));
        $sale = Sale::withoutGlobalScopes()->first();
        $this->assertSame(12000, (int) $sale->total_amount);
        $this->assertSame($tableA->id, $sale->dining_table_id);
        $this->assertSame(1, Sale::withoutGlobalScopes()->count());
    }

    public function test_jumlah_nol_negatif_dan_berlebih_ditolak(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $this->asGuest();

        $this->assertSame('Keranjang masih kosong', $this->order($table, [$this->line($mie, $level, 0)])['message']);
        $this->assertSame('Keranjang masih kosong', $this->order($table, [$this->line($mie, $level, -5)])['message']);
        $this->assertSame('Jumlah per menu maksimal 20', $this->order($table, [$this->line($mie, $level, 21)])['message']);
        $this->assertSame('Pesanan terlalu banyak. Pesan sebagian dulu.', $this->order($table, array_fill(0, 31, $this->line($mie, $level)))['message']);
        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    public function test_nama_dan_catatan_berisi_html_tampil_sebagai_teks_biasa(): void
    {
        [$owner, $tenant, $mie, $table, $level] = $this->warung();
        $this->asGuest();
        $xss = '<img src=x onerror=alert(1)>';
        $res = $this->order($table, [$this->line($mie, $level) + ['note' => $xss]], $xss);
        $this->assertTrue($res['ok'], json_encode($res));

        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertDontSeeHtml($xss);

        TenantContext::set($tenant, 'owner');
        Livewire::actingAs($owner)->test('fnb.orders')->assertDontSeeHtml($xss)->assertSee($xss);
        Livewire::actingAs($owner)->test('fnb.tables')->call('open', 't:'.$table->id)->assertDontSeeHtml($xss)->assertSee($xss);
    }

    public function test_halaman_yang_sudah_terbuka_ditolak_setelah_qr_diganti_meja_dinonaktifkan_atau_paket_turun(): void
    {
        [, $tenant, $mie, $table, $level] = $this->warung();
        $line = $this->line($mie, $level);
        $this->asGuest();
        RateLimiter::clear('self-order:'.$table->id.':127.0.0.1');

        // QR diganti setelah halaman terbuka
        $page = Livewire::test('self-order.menu', ['token' => $table->qr_token]);
        $table->regenerateToken();
        $this->assertSame('Meja ini sedang tidak menerima pesanan', $page->call('placeOrder', [$line])->effects['returns'][0]['message']);

        // Meja dinonaktifkan setelah halaman terbuka
        $page = Livewire::test('self-order.menu', ['token' => $table->fresh()->qr_token]);
        $table->fresh()->update(['is_active' => false]);
        $this->assertSame('Meja ini sedang tidak menerima pesanan', $page->call('placeOrder', [$line])->effects['returns'][0]['message']);
        $table->fresh()->update(['is_active' => true]);

        // Paket turun ke Gratis setelah halaman terbuka
        $page = Livewire::test('self-order.menu', ['token' => $table->fresh()->qr_token]);
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active']);
        $this->assertSame('Meja ini sedang tidak menerima pesanan', $page->call('placeOrder', [$line])->effects['returns'][0]['message']);

        $this->assertSame(0, Sale::withoutGlobalScopes()->count());
    }

    public function test_pesanan_saya_tidak_menampilkan_pesanan_meja_lain_walau_id_nya_ada_di_sesi(): void
    {
        [, , $mie, $table, $level] = $this->warung();
        $m2 = DiningTable::create(['name' => 'Meja 2']);
        $other = app(OrderService::class)->placeSelfOrder($m2, [$this->line($mie, $level)], 'Orang lain');
        $this->asGuest();

        session(['self_orders' => [$other->id]]);   // pembeli memalsukan isi sesi tidak mungkin, tapi andai id-nya ada
        Livewire::test('self-order.status', ['token' => $table->qr_token])->assertDontSee('Mie Ayam');
        Livewire::test('self-order.status', ['token' => $m2->qr_token])->assertSee('Mie Ayam');
    }

    public function test_bayar_tagihan_meja_semua_atau_tidak_sama_sekali(): void
    {
        [$owner, , $mie, $table, $level] = $this->warung();
        $a = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['table_id' => $table->id, 'later' => true])['sale']['id'];
        $b = $this->fnbCheckout($owner, [$this->line($mie, $level, 2)], ['table_id' => $table->id, 'later' => true])['sale']['id'];

        // Kasir 1 membuka tagihan (2 pesanan), kasir 2 membatalkan salah satunya lebih dulu
        $kasir1 = Livewire::actingAs($owner)->test('fnb.tables')->call('open', 't:'.$table->id)->assertSee('2 pesanan belum dibayar')->assertSee('Rp 36.000');
        Livewire::actingAs($owner)->test('fnb.tables')->call('cancel', $b, 'pembeli tidak jadi');

        $kasir1->call('pay', [$a, $b], 'tunai', 36000)->assertHasErrors('pay');
        $this->assertSame(Sale::STATUS_OPEN, Sale::find($a)->status, 'pesanan A tidak ikut terbayar');

        // Setelah dimuat ulang: sisa 1 pesanan Rp 12.000, dibayar 50.000 → kembali 38.000, lalu bayar kedua kali ditolak
        $kasir1->call('pay', [$a], 'tunai', 50000)->assertHasNoErrors()->assertDispatched('toast', message: 'Lunas · kembali Rp 38.000');
        $paid = Sale::find($a);
        $this->assertSame(Sale::STATUS_COMPLETED, $paid->status);
        $this->assertSame(38000, (int) $paid->change_amount);
        $this->assertSame($owner->id, $paid->paid_by);
        $kasir1->call('pay', [$a], 'tunai', 12000)->assertHasErrors('pay');
    }

    public function test_pesanan_ojol_tidak_menambah_uang_tunai_shift(): void
    {
        [$owner, , $mie, , $level] = $this->warung();
        SalesChannel::forTenant()['gofood']->update(['is_active' => true, 'markup_percent' => 20, 'round_to' => 500]);
        $shift = app(ShiftService::class)->open($owner, 100000);

        $ojol = $this->fnbCheckout($owner, [$this->line($mie, $level, 1, 'Level 5')], ['channel' => 'gofood', 'method' => 'gofood', 'table_id' => 1, 'later' => true]);
        $this->assertTrue($ojol['ok'], json_encode($ojol));
        $tunai = $this->fnbCheckout($owner, [$this->line($mie, $level)], ['paid' => 20000]);
        $this->assertTrue($tunai['ok']);

        $sale = Sale::find($ojol['sale']['id']);
        // 12.000 → 14.500 dan Level 5 1.000 → 1.500 (naik 20%, kelipatan 500)
        $this->assertSame(16000, (int) $sale->total_amount);
        $this->assertSame('gofood', $sale->payment_method);
        $this->assertSame('takeaway', $sale->order_type);
        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);   // "later" & meja diabaikan untuk ojol
        $this->assertNull($sale->dining_table_id);
        $this->assertSame(0, (int) $sale->change_amount);

        $sum = app(ShiftService::class)->summary($shift->fresh());
        $this->assertSame(16000, $sum['ojol']);
        $this->assertSame(12000, $sum['cash']);
        $this->assertSame(112000, $sum['expected']);
    }
}

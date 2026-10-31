<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kasir warung: simpan transaksi lewat /kasir/sync, termasuk antrian dari HP yang sempat offline. */
class OfflineCashierTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0:User,1:\App\Models\Tenant,2:Product} */
    private function warung(string $role = 'kasir'): array
    {
        [$user, $tenant] = $this->makeUserWithTenant($role);
        $tenant->update(['business_type' => 'fnb']);
        $teh = Product::create(['name' => 'Es Teh', 'unit' => 'gelas', 'purchase_price' => 0, 'selling_price' => 5000, 'stock' => 0, 'track_stock' => false, 'min_stock' => 0]);

        return [$user, $tenant, $teh];
    }

    private function msAgo(int $seconds): int
    {
        return now()->subSeconds($seconds)->getTimestampMs();
    }

    public function test_kiriman_ulang_dengan_uuid_sama_tidak_membuat_transaksi_ganda(): void
    {
        [$user, , $teh] = $this->warung();
        $uuid = (string) Str::uuid();

        $first = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 2]], ['uuid' => $uuid, 'paid' => 10000]);
        $again = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 2]], ['uuid' => $uuid, 'paid' => 10000], offline: true);

        $this->assertTrue($first['ok'], json_encode($first));
        $this->assertTrue($again['ok'], json_encode($again));
        $this->assertSame($first['sale']['invoice'], $again['sale']['invoice']);
        $this->assertSame(1, Sale::count());
        $this->assertSame($uuid, Sale::first()->client_uuid);
    }

    public function test_transaksi_offline_dicatat_pada_waktu_terjadi_menurut_selisih_jam_hp(): void
    {
        Carbon::setTestNow('2026-10-31 14:00:00');
        [$user, , $teh] = $this->warung();

        // Jam HP mundur setahun: yang dipakai hanya selisih dibuat → dikirim (2 jam)
        $phoneNow = Carbon::parse('2025-10-31 09:00:00')->getTimestampMs();
        $res = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]],
            ['paid' => 5000, 'occurred_at' => $phoneNow - 2 * 3_600_000], offline: true, sentAt: $phoneNow);

        $this->assertTrue($res['ok'], json_encode($res));
        $sale = Sale::first();
        $this->assertSame('2026-10-31 12:00:00', $sale->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-31 12:00:00', $sale->paid_at->format('Y-m-d H:i:s'));
        // Sudah lama: dapur sudah menanganinya tanpa papan, tidak masuk antrean lagi
        $this->assertSame('served', $sale->fulfillment_status);

        Carbon::setTestNow();
    }

    public function test_transaksi_offline_kemarin_memakai_nomor_invoice_tanggal_kemarin(): void
    {
        Carbon::setTestNow('2026-10-31 08:00:00');
        [$user, , $teh] = $this->warung();

        $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]],
            ['paid' => 5000, 'occurred_at' => $this->msAgo(10 * 3600)], offline: true, sentAt: now()->getTimestampMs());

        $this->assertStringStartsWith('INV-20261030-', Sale::first()->invoice_number);

        Carbon::setTestNow();
    }

    public function test_transaksi_offline_baru_tetap_masuk_papan_pesanan(): void
    {
        [$user, , $teh] = $this->warung();

        $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]],
            ['paid' => 5000, 'occurred_at' => $this->msAgo(60)], offline: true, sentAt: now()->getTimestampMs());

        $this->assertSame('waiting', Sale::first()->fulfillment_status);
    }

    public function test_offline_stok_boleh_minus_sedangkan_langsung_ditolak(): void
    {
        [$user, , $teh] = $this->warung();
        $gorengan = Product::create(['name' => 'Gorengan', 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 1000, 'stock' => 1, 'track_stock' => true, 'min_stock' => 0]);

        $online = $this->fnbCheckout($user, [['product_id' => $gorengan->id, 'qty' => 3]], ['paid' => 3000]);
        $this->assertFalse($online['ok']);
        $this->assertStringContainsString('Stok', $online['message']);

        $offline = $this->fnbCheckout($user, [['product_id' => $gorengan->id, 'qty' => 3]], ['paid' => 3000], offline: true);
        $this->assertTrue($offline['ok'], json_encode($offline));
        $this->assertSame(-2, (int) $gorengan->fresh()->stock);
    }

    public function test_offline_harga_naik_selama_offline_dicatat_lunas(): void
    {
        [$user, , $teh] = $this->warung();
        $teh->update(['selling_price' => 6000]); // diubah owner dari HP lain; kasir offline masih Rp 5.000

        $online = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 5000]);
        $this->assertFalse($online['ok']);

        $offline = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 5000], offline: true);
        $this->assertTrue($offline['ok'], json_encode($offline));
        $sale = Sale::first();
        $this->assertSame(6000, (int) $sale->total_amount);
        $this->assertSame(6000, (int) $sale->paid_amount);
        $this->assertSame(0, (int) $sale->change_amount);
    }

    public function test_beberapa_transaksi_sekaligus_yang_gagal_tidak_menahan_lainnya(): void
    {
        [$user, $tenant, $teh] = $this->warung();
        $sales = [
            ['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'items' => [['product_id' => $teh->id, 'qty' => 1]], 'method' => 'tunai', 'paid' => 5000],
            ['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'items' => [['product_id' => 999999, 'qty' => 1]], 'method' => 'tunai', 'paid' => 5000],
            ['uuid' => 'bukan-uuid', 'tenant_id' => $tenant->id, 'items' => [['product_id' => $teh->id, 'qty' => 1]], 'method' => 'tunai', 'paid' => 5000],
            ['uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'items' => [['product_id' => $teh->id, 'qty' => 2]], 'method' => 'qris', 'paid' => 10000],
        ];

        $results = $this->actingAs($user)->postJson(route('cashier.sync'), ['sales' => $sales, 'offline' => true])
            ->assertOk()->json('results');

        $this->assertSame([true, false, false, true], array_column($results, 'ok'));
        $this->assertSame($sales[1]['uuid'], $results[1]['uuid']);
        $this->assertSame('Data transaksi tidak valid', $results[2]['message']);
        $this->assertSame(2, Sale::count());
    }

    public function test_transaksi_usaha_lain_ditunda_bukan_ditolak(): void
    {
        [$user, , $teh] = $this->warung('owner');

        $res = $this->fnbCheckout($user, [['product_id' => $teh->id, 'qty' => 1]], ['paid' => 5000, 'tenant_id' => 999999], offline: true);

        $this->assertFalse($res['ok']);
        $this->assertTrue($res['retry']);
        $this->assertSame(0, Sale::count());
    }

    public function test_uuid_yang_sama_di_usaha_lain_tetap_tersimpan(): void
    {
        [$a, , $tehA] = $this->warung();
        $uuid = (string) Str::uuid();
        $this->fnbCheckout($a, [['product_id' => $tehA->id, 'qty' => 1]], ['uuid' => $uuid, 'paid' => 5000]);

        [$b, , $tehB] = $this->warung();
        $res = $this->fnbCheckout($b, [['product_id' => $tehB->id, 'qty' => 1]], ['uuid' => $uuid, 'paid' => 5000]);

        $this->assertTrue($res['ok'], json_encode($res));
        $this->assertSame(2, Sale::withoutGlobalScopes()->count());
    }

    public function test_tanpa_login_401(): void
    {
        $this->postJson('/kasir/sync', ['sales' => []])->assertUnauthorized();
        $this->getJson('/jual/katalog')->assertUnauthorized();
    }

    public function test_kasir_darurat_toko_offline(): void
    {
        [$kasir, $tenant] = $this->makeUserWithTenant('kasir');
        $gula = Product::create(['name' => 'Gula 1kg', 'barcode' => '8991234', 'unit' => 'pcs', 'purchase_price' => 14000, 'selling_price' => 16000, 'stock' => 1, 'min_stock' => 0]);
        Product::create(['name' => 'Arsip', 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => 1000, 'stock' => 5, 'min_stock' => 0, 'is_active' => false]);

        // Katalog untuk dicari & di-scan saat offline (yang nonaktif tidak ikut)
        $this->actingAs($kasir)->getJson(route('pos.catalog'))->assertOk()
            ->assertJsonCount(1, 'products')
            ->assertJsonPath('products.0.barcode', '8991234')
            ->assertJsonPath('products.0.price', 16000);

        // Halaman jual toko juga bisa offline
        $this->get(route('pos'))->assertOk()->assertSee('name="offline-sync"', false)->assertSee('Kasir darurat');

        $res = $this->fnbCheckout($kasir, [['product_id' => $gula->id, 'qty' => 2]], ['paid' => 40000], offline: true);
        $this->assertTrue($res['ok'], json_encode($res));
        $sale = Sale::first();
        $this->assertNull($sale->fulfillment_status);   // toko tidak punya papan dapur
        $this->assertSame(8000, (int) $sale->change_amount);
        $this->assertSame(-1, (int) $gula->fresh()->stock);
    }

    public function test_meta_offline_untuk_akun_toko_dan_warung(): void
    {
        [$user] = $this->warung();
        $this->actingAs($user)->get('/kasir')->assertOk()
            ->assertSee('name="offline-sync"', false)
            ->assertSee('manifest.json', false);

        [$retail] = $this->makeUserWithTenant('owner');
        $this->actingAs($retail)->get('/beranda')->assertOk()->assertSee('name="offline-sync"', false);

        auth()->logout();
        $this->get('/masuk')->assertOk()->assertDontSee('name="offline-sync"', false);
    }
}

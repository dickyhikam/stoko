<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Services\SaleService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/** Jadwal kirim, status kirim, dan catatan pesanan: opsional di kasir, bisa diubah di detail transaksi. */
class OrderDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create(['name' => 'Milk Tea', 'purchase_price' => 5000, 'selling_price' => 10000, 'stock' => 50, 'is_active' => true]);
    }

    private function sale(array $meta = []): Sale
    {
        return app(SaleService::class)->checkout([['product_id' => $this->product()->id, 'qty' => 1]], 10000, $meta);
    }

    private function sync(Tenant $tenant, array $entry, bool $offline = false): array
    {
        return $this->postJson(route('cashier.sync'), ['offline' => $offline, 'sent_at' => now()->getTimestampMs(), 'sales' => [$entry + [
            'uuid' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'method' => 'tunai', 'paid' => 10000, 'order_type' => 'takeaway',
            'items' => [['product_id' => $this->product()->id, 'qty' => 1]], 'occurred_at' => now()->getTimestampMs(),
        ]]])->assertOk()->json('results.0');
    }

    public function test_kasir_toko_menyimpan_jadwal_kirim_dan_catatan(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $p = $this->product();

        $pos = Livewire::actingAs($user)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('paid', 10000)
            ->set('deliver', true)
            ->set('orderNote', '  Kirim ke lobi  ')
            ->call('save');
        $this->assertSame(0, Sale::count());        // tanggal belum diisi

        $pos->set('deliveryDate', '2026-12-14')->set('deliveryTime', '09:30')->call('save')
            ->assertSet('deliver', false)->assertSet('orderNote', '');

        $sale = Sale::sole();
        $this->assertSame('2026-12-14 09:30', $sale->delivery_at->format('Y-m-d H:i'));
        $this->assertSame('preparing', $sale->delivery_status);
        $this->assertSame('Kirim ke lobi', $sale->order_note);
    }

    public function test_transaksi_biasa_tidak_punya_jadwal_kirim(): void
    {
        $this->makeUserWithTenant('owner');
        $sale = $this->sale();

        $this->assertNull($sale->delivery_at);
        $this->assertNull($sale->delivery_status);
        $this->assertNull($sale->order_note);
    }

    public function test_kasir_warung_mengirim_jadwal_dan_jadwal_rusak_ditolak_kecuali_offline(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['business_type' => 'fnb']);
        $this->actingAs($user);

        $ok = $this->sync($tenant, ['delivery_at' => '2026-12-14 09:00', 'order_note' => 'Es dipisah']);
        $this->assertTrue($ok['ok']);
        $this->assertSame('Es dipisah', Sale::find($ok['sale']['id'])->order_note);
        $this->assertSame('2026-12-14 09:00', Sale::find($ok['sale']['id'])->delivery_at->format('Y-m-d H:i'));

        $this->assertFalse($this->sync($tenant, ['delivery_at' => '2026-02-31 09:00'])['ok']);

        // Offline: uang sudah diterima, transaksinya tetap harus tercatat
        $offline = $this->sync($tenant, ['delivery_at' => ['x'], 'order_note' => ['x']], true);
        $this->assertTrue($offline['ok']);
        $this->assertNull(Sale::find($offline['sale']['id'])->delivery_at);
    }

    public function test_detail_transaksi_mengubah_jadwal_catatan_dan_status(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $sale = $this->sale();

        $page = Livewire::actingAs($user)->test('sales.detail', ['id' => $sale->id])
            ->call('startEditInfo')
            ->set('deliver', true)
            ->call('saveInfo')
            ->assertHasErrors('deliveryDate')
            ->set('deliveryDate', '2026-12-14')
            ->set('orderNote', 'Titip satpam')
            ->call('saveInfo')
            ->assertHasNoErrors()
            ->assertSee('Siap dikirim')
            ->assertSee('Titip satpam');

        $page->call('setDelivery', 'ready');
        $this->assertSame('ready', $sale->fresh()->delivery_status);
        $page->call('setDelivery', 'ngawur');
        $this->assertSame('ready', $sale->fresh()->delivery_status);

        // Ubah jam saja: status yang sudah berjalan tidak mundur
        $page->call('startEditInfo')->set('deliveryTime', '15:00')->call('saveInfo');
        $this->assertSame('ready', $sale->fresh()->delivery_status);
        $this->assertSame('15:00', $sale->fresh()->delivery_at->format('H:i'));

        // Batal dikirim: jadwal & status ikut kosong, catatan tetap
        $page->call('startEditInfo')->set('deliver', false)->call('saveInfo');
        $fresh = $sale->fresh();
        $this->assertSame([null, null, 'Titip satpam'], [$fresh->delivery_at, $fresh->delivery_status, $fresh->order_note]);
    }

    public function test_transaksi_batal_tidak_bisa_diubah(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $sale = $this->sale(['delivery_at' => '2026-12-14 09:00']);
        app(SaleService::class)->void($sale, 'salah input', $owner);

        Livewire::actingAs($owner)->test('sales.detail', ['id' => $sale->id])
            ->call('setDelivery', 'shipped')
            ->set('orderNote', 'x')->call('saveInfo')->assertHasErrors('deliveryDate');
        $this->assertSame('preparing', $sale->fresh()->delivery_status);
        $this->assertNull($sale->fresh()->order_note);
    }
}

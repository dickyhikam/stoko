<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * QC kasir toko — probe 2: shift vs uang nyata (pelunasan hutang, void lintas shift, transaksi offline),
 * dan /kasir/sync untuk toko. "Lulus" = perilaku yang dilaporkan masih terjadi.
 */
class PosTokoProbe2Test extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{0:User,1:User,2:\App\Models\Tenant} owner, kasir, tenant (toko/retail) */
    private function toko(): array
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko QC');
        $kasir = User::create(['name' => 'Kasir Ana', 'email' => Str::lower(Str::random(8)).'@qc.test', 'password' => 'password', 'current_tenant_id' => $tenant->id]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $kasir->id, 'role' => 'kasir']);
        $kasir->forceFill(['current_tenant_id' => $tenant->id])->save();   // kolom ini tidak fillable

        return [$owner, $kasir, $tenant];
    }

    private function as(User $user, $tenant, string $role): void
    {
        TenantContext::set($tenant, $role);
        $this->actingAs($user);
    }

    private function product(int $price, int $stock = 50): Product
    {
        return Product::create(['name' => 'Barang '.uniqid(), 'unit' => 'pcs', 'purchase_price' => 0, 'selling_price' => $price, 'stock' => $stock, 'min_stock' => 0]);
    }

    /** Pelunasan hutang (tunai) dihitung ke shift kasir yang DULU menjual, bukan ke yang menerima uangnya. */
    public function test_pelunasan_hutang_masuk_shift_penjual_awal_bukan_penerima_uang(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $cust = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product(100000);

        // Kasir Ana jaga, jual hutang: total 100rb, DP 20rb
        $this->as($kasir, $tenant, 'kasir');
        $shiftAna = $svc->open($kasir, 100000);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 20000, ['customer_id' => $cust->id, 'allow_debt' => true]);
        $before = $svc->summary($shiftAna);

        // Pemilik (shift sendiri, laci sendiri) menerima pelunasan 80rb dan mencatatnya di halaman Pelanggan
        $this->as($owner, $tenant, 'owner');
        $shiftOwner = $svc->open($owner, 50000);
        Livewire::actingAs($owner)->test('customers.detail', ['id' => $cust->id])->set('payAmount', 80000)->call('recordPayment');
        $this->assertSame(80000, (int) CustomerPayment::sum('amount'));

        $ana = $svc->summary($shiftAna);
        $own = $svc->summary($shiftOwner);
        fwrite(STDERR, "\n[hutang-shift] shift Ana  : tunai masuk {$before['cash']} → {$ana['cash']}, seharusnya di laci {$before['expected']} → {$ana['expected']}");
        fwrite(STDERR, "\n[hutang-shift] shift owner: tunai masuk {$own['cash']}, seharusnya di laci {$own['expected']} (padahal owner yang menerima 80.000)\n");

        $this->assertSame(20000, $before['cash']);
        $this->assertSame(100000, $ana['cash']);      // naik 80rb di laci Ana, padahal uangnya tidak masuk ke sana
        $this->assertSame(0, $own['cash']);           // laci owner: 80rb tidak diharapkan
    }

    /** Pelunasan setelah shift penjual ditutup: tidak masuk shift siapa pun. */
    public function test_pelunasan_hutang_setelah_shift_tutup_tidak_masuk_shift_mana_pun(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $cust = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product(100000);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->as($kasir, $tenant, 'kasir');
        $shift1 = $svc->open($kasir, 100000);
        app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 20000, ['customer_id' => $cust->id, 'allow_debt' => true]);
        Carbon::setTestNow('2026-12-01 16:00:00');
        $svc->close($shift1, 120000);

        // Besoknya Ana jaga lagi; pelanggan melunasi 80rb tunai, admin/pemilik mencatat, uang masuk laci Ana
        Carbon::setTestNow('2026-12-02 08:00:00');
        $shift2 = $svc->open($kasir, 100000);
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->as($owner, $tenant, 'owner');
        Livewire::actingAs($owner)->test('customers.detail', ['id' => $cust->id])->set('payAmount', 80000)->call('recordPayment');

        $s2 = $svc->summary($shift2);
        $stored1 = (int) $shift1->fresh()->expected_cash;
        $recomputed1 = $svc->summary($shift1->fresh())['expected'];
        fwrite(STDERR, "\n[hutang-shift-2] shift hari ini: tunai masuk {$s2['cash']}, seharusnya {$s2['expected']} (laci nyata 180.000 → tampil LEBIH 80.000)");
        fwrite(STDERR, "\n[hutang-shift-2] shift kemarin (sudah tutup): tersimpan {$stored1}, kalau dihitung ulang {$recomputed1}\n");

        $this->assertSame(0, $s2['cash']);
        $this->assertSame(120000, $stored1);
        $this->assertSame(200000, $recomputed1);
    }

    /** Void transaksi dari shift lama: uang dikembalikan dari laci hari ini, tapi "seharusnya di laci" tidak berkurang. */
    public function test_void_transaksi_shift_lama_tidak_mengurangi_laci_shift_sekarang(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $p = $this->product(50000);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->as($kasir, $tenant, 'kasir');
        $shift1 = $svc->open($kasir, 100000);
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 50000);
        Carbon::setTestNow('2026-12-01 16:00:00');
        $svc->close($shift1, 150000);

        Carbon::setTestNow('2026-12-02 08:00:00');
        $shift2 = $svc->open($kasir, 100000);
        Carbon::setTestNow('2026-12-02 09:00:00');
        $this->as($owner, $tenant, 'owner');
        app(SaleService::class)->void($sale, 'barang dikembalikan', $owner);   // uang 50rb dikembalikan dari laci

        $s2 = $svc->summary($shift2);
        fwrite(STDERR, "\n[void-shift] shift hari ini setelah void transaksi kemarin: seharusnya di laci {$s2['expected']} (laci nyata 50.000 → tampil KURANG 50.000)\n");
        $this->assertSame(100000, $s2['expected']);

        // Pembanding: void transaksi di shift yang sama langsung mengurangi
        $this->as($kasir, $tenant, 'kasir');
        $today = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 50000);
        $this->assertSame(150000, $svc->summary($shift2)['expected']);
        app(SaleService::class)->void($today, 'salah input', $owner);
        $this->assertSame(100000, $svc->summary($shift2)['expected']);
    }

    /** Transaksi offline yang baru terkirim setelah shift ditutup: tidak masuk hitungan shift mana pun. */
    public function test_transaksi_offline_terkirim_setelah_shift_tutup(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $p = $this->product(30000);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->as($kasir, $tenant, 'kasir');
        $shift = $svc->open($kasir, 100000);

        // 10:00 internet putus, kasir darurat: jual 30rb tunai (uang masuk laci, transaksi masih di HP)
        // 12:00 shift ditutup, laci dihitung 130rb
        Carbon::setTestNow('2026-12-01 12:00:00');
        $closed = $svc->close($shift, 130000);
        fwrite(STDERR, "\n[offline-shift] saat tutup: seharusnya {$closed->expected_cash}, dihitung {$closed->closing_cash}, selisih ".$closed->difference());

        // 13:00 kasir masuk lagi, antrian terkirim (umur transaksi 3 jam)
        Carbon::setTestNow('2026-12-01 13:00:00');
        $shift2 = $svc->open($kasir, 130000);
        $phoneNow = now()->getTimestampMs();
        $res = $this->fnbCheckout($kasir, [['product_id' => $p->id, 'qty' => 1]], ['paid' => 30000, 'occurred_at' => $phoneNow - 3 * 3_600_000], offline: true, sentAt: $phoneNow);
        $this->assertTrue($res['ok'], json_encode($res));
        TenantContext::set($tenant, 'kasir');

        $sale = Sale::withoutGlobalScopes()->first();
        $stored = (int) $shift->fresh()->expected_cash;
        $recomputed = $svc->summary($shift->fresh())['expected'];
        $s2 = $svc->summary($shift2);
        fwrite(STDERR, "\n[offline-shift] transaksi offline tercatat paid_at = {$sale->paid_at}");
        fwrite(STDERR, "\n[offline-shift] shift lama: tersimpan {$stored} (riwayat tetap +30.000), dihitung ulang {$recomputed}; shift baru: tunai masuk {$s2['cash']}\n");

        $this->assertSame('2026-12-01 10:00:00', $sale->paid_at->format('Y-m-d H:i:s'));
        $this->assertSame(100000, $stored);
        $this->assertSame(130000, $recomputed);
        $this->assertSame(0, $s2['cash']);
    }

    /** Lewat /kasir/sync, kasir bisa memundurkan waktu transaksi tunai sehingga tidak masuk "seharusnya di laci" shift-nya. */
    public function test_sync_offline_mundur_waktu_keluar_dari_shift_berjalan(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $p = $this->product(30000);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->as($kasir, $tenant, 'kasir');
        $shift = $svc->open($kasir, 100000);

        Carbon::setTestNow('2026-12-01 12:00:00');
        $phoneNow = now()->getTimestampMs();
        $res = $this->fnbCheckout($kasir, [['product_id' => $p->id, 'qty' => 1]], ['paid' => 30000, 'occurred_at' => $phoneNow - 5 * 3_600_000], offline: true, sentAt: $phoneNow);
        $this->assertTrue($res['ok'], json_encode($res));
        TenantContext::set($tenant, 'kasir');

        $sale = Sale::first();
        $sum = $svc->summary($shift);
        fwrite(STDERR, "\n[sync-mundur] transaksi tunai 30.000 tercatat {$sale->paid_at} (shift dibuka 08:00) → tunai masuk shift = {$sum['cash']}, seharusnya di laci = {$sum['expected']}\n");
        $this->assertSame(0, $sum['cash']);
        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
    }

    /** Toko (retail): /kasir/sync menerima "bayar nanti" → tagihan terbuka yang tidak punya layar pelunasan di toko. */
    public function test_sync_bayar_nanti_diterima_untuk_toko(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $svc = app(ShiftService::class);
        $p = $this->product(30000, 10);
        $this->as($kasir, $tenant, 'kasir');
        $shift = $svc->open($kasir, 100000);

        $res = $this->fnbCheckout($kasir, [['product_id' => $p->id, 'qty' => 2]], ['later' => true, 'label' => 'x']);
        TenantContext::set($tenant, 'kasir');
        fwrite(STDERR, "\n[sync-later] hasil = ".json_encode(['ok' => $res['ok'], 'open' => $res['sale']['open'] ?? null, 'message' => $res['message'] ?? null]));
        $this->assertTrue($res['ok'], json_encode($res));

        $sale = Sale::first();
        $sum = $svc->summary($shift);
        $html = Livewire::actingAs($kasir)->test('sales.pos')->html();
        preg_match('/<li wire:key="recent-'.$sale->id.'".*?<\/li>/s', $html, $m);
        $row = trim(preg_replace('/\s+/', ' ', strip_tags($m[0] ?? '')));
        $meja = $this->actingAs($kasir)->get('/meja')->getStatusCode();
        fwrite(STDERR, "\n[sync-later] status = {$sale->status}, stok 10 → ".$p->fresh()->stock.", tunai masuk shift = {$sum['cash']}, jumlah transaksi shift = {$sum['count']}");
        fwrite(STDERR, "\n[sync-later] di riwayat POS: \"{$row}\" | GET /meja (tempat melunasi tagihan) untuk toko → HTTP {$meja}\n");

        $this->assertSame(Sale::STATUS_OPEN, $sale->status);
        $this->assertSame(8, (int) $p->fresh()->stock);
        $this->assertSame(0, $sum['cash']);
        $this->assertStringContainsString('Lunas', $row);
        $this->assertSame(404, $meja);
    }

    /** Void transaksi hutang yang sudah dicicil: cicilannya tetap tercatat, saldo hutang jadi 0, tidak ada jejak uang yang harus dikembalikan. */
    public function test_void_transaksi_hutang_yang_sudah_dicicil(): void
    {
        [$owner, $kasir, $tenant] = $this->toko();
        $cust = Customer::create(['name' => 'Bu Rina']);
        $p = $this->product(100000);
        $this->as($owner, $tenant, 'owner');
        $sale = app(SaleService::class)->checkout([['product_id' => $p->id, 'qty' => 1]], 0, ['customer_id' => $cust->id, 'allow_debt' => true]);
        Livewire::actingAs($owner)->test('customers.detail', ['id' => $cust->id])->set('payAmount', 40000)->call('recordPayment');
        $this->assertSame(60000, (int) $cust->fresh()->debt_balance);

        app(SaleService::class)->void($sale->fresh(), 'barang dikembalikan', $owner);
        $cust->refresh();
        fwrite(STDERR, "\n[void-cicilan] setelah void: saldo hutang = {$cust->debt_balance}, cicilan tercatat = ".CustomerPayment::sum('amount').", paid_amount transaksi void = ".$sale->fresh()->paid_amount."\n");
        $this->assertSame(0, (int) $cust->debt_balance);
        $this->assertSame(40000, (int) CustomerPayment::sum('amount'));
    }
}

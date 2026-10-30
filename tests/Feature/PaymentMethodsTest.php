<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Sale;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Metode bayar kasir: tunai selalu aktif, QRIS/transfer/kartu diatur owner/admin. */
class PaymentMethodsTest extends TestCase
{
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::create(['name' => 'Gula 1 kg', 'unit' => 'pcs', 'purchase_price' => 15000, 'selling_price' => 18000, 'stock' => 10, 'min_stock' => 0]);
    }

    public function test_owner_dan_admin_mengatur_metode_bayar_kasir_tidak_boleh(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get(route('more.payments'))->assertOk()->assertSee('Metode Pembayaran');

        [$admin] = $this->makeUserWithTenant('admin');
        $this->actingAs($admin)->get(route('more.payments'))->assertOk();

        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get(route('more.payments'))->assertForbidden();
    }

    public function test_transfer_wajib_punya_rekening_lengkap(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($owner)->test('more.payments')
            ->set('transfer', true)
            ->call('save')
            ->assertHasErrors('accounts');

        Livewire::actingAs($owner)->test('more.payments')
            ->set('transfer', true)
            ->set('accounts.0.bank', 'BCA')
            ->call('save')
            ->assertHasErrors(['accounts.0.number', 'accounts.0.name']);

        Livewire::actingAs($owner)->test('more.payments')
            ->set('transfer', true)
            ->set('kartu', true)
            ->set('accounts.0', ['bank' => 'BCA', 'number' => '1234567890', 'name' => 'Budi'])
            ->call('save')
            ->assertHasNoErrors();

        $saved = $tenant->fresh()->payment_settings;
        $this->assertTrue($saved['transfer']);
        $this->assertTrue($saved['kartu']);
        $this->assertSame('1234567890', $saved['accounts'][0]['number']);
    }

    public function test_kasir_bayar_transfer_hanya_kalau_diaktifkan(): void
    {
        [$kasir, $tenant] = $this->makeUserWithTenant('kasir');
        $p = $this->product();

        Livewire::actingAs($kasir)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('method', 'transfer')
            ->call('save');
        $this->assertSame(0, Sale::count());

        $tenant->update(['payment_settings' => ['transfer' => true, 'accounts' => [['bank' => 'BCA', 'number' => '8800112233', 'name' => 'Budi']]]]);

        Livewire::actingAs($kasir)->test('sales.pos')
            ->call('addToCart', $p->id)
            ->set('method', 'transfer')
            ->assertSee('8800112233')->assertSee('BCA')   // rekening tujuan tampil di kasir
            ->call('save')
            ->assertSet('method', 'tunai');

        $sale = Sale::sole();
        $this->assertSame('transfer', $sale->payment_method);
        $this->assertSame(18000, (int) $sale->paid_amount);
        $this->assertSame(0, (int) $sale->change_amount);
    }

    public function test_non_tunai_tidak_masuk_uang_laci_shift(): void
    {
        [$kasir, $tenant] = $this->makeUserWithTenant('kasir');
        $tenant->update(['payment_settings' => ['kartu' => true]]);
        $p = $this->product();
        $shift = app(ShiftService::class)->open($kasir, 100000);

        Livewire::actingAs($kasir)->test('sales.pos')
            ->call('addToCart', $p->id)->set('method', 'kartu')->call('save');
        Livewire::actingAs($kasir)->test('sales.pos')
            ->call('addToCart', $p->id)->set('paid', 20000)->call('save');

        $sum = app(ShiftService::class)->summary($shift);
        $this->assertSame(18000, $sum['kartu']);
        $this->assertSame(18000, $sum['cash']);
        $this->assertSame(118000, $sum['expected']);
    }
}

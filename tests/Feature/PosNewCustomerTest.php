<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Kasir menambah pelanggan baru langsung dari pemilih pelanggan di halaman jual. */
class PosNewCustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_kasir_tambah_pelanggan_baru_langsung_terpilih(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');

        Livewire::actingAs($kasir)->test('sales.pos')
            ->set('showCustomerPicker', true)
            ->set('customerSearch', 'Bu Rina')
            ->call('startNewCustomer')
            ->assertSet('newCustomerName', 'Bu Rina')
            ->set('newCustomerPhone', '0812 3456')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSet('showCustomerPicker', false)
            ->assertSet('customerId', Customer::sole()->id);

        $this->assertSame('0812 3456', Customer::sole()->phone);
    }

    public function test_cari_nomor_hp_jadi_isian_nomor_dan_nomor_ganda_ditolak(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        Customer::create(['name' => 'Pak Joko', 'phone' => '0812']);

        Livewire::actingAs($kasir)->test('sales.pos')
            ->set('customerSearch', '0812')
            ->call('startNewCustomer')
            ->assertSet('newCustomerPhone', '0812')
            ->assertSet('newCustomerName', '')
            ->set('newCustomerName', 'Pak Budi')
            ->call('createCustomer')
            ->assertHasErrors('newCustomerPhone');

        $this->assertSame(1, Customer::count());
    }

    public function test_paket_gratis_boleh_menambah_pelanggan_tapi_tidak_bisa_hutang(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'trial_ends_at' => null]);

        Livewire::actingAs($owner)->test('sales.pos')
            ->assertSee('Pilih pelanggan')
            ->set('newCustomerName', 'Bu Rina')
            ->call('createCustomer')
            ->assertHasNoErrors()
            ->assertSet('customerId', Customer::first()->id)
            ->assertSee('Mencatat hutang ada di Paket Lengkap')
            ->assertDontSee('Sisa pembayaran dicatat sebagai hutang.')
            ->call('togglePayAsDebt')
            ->assertSet('payAsDebt', false);
    }
}

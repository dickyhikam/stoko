<?php

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Mode kasir: kerangka layar penuh untuk transaksi. */
class CashierModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_akun_kasir_selalu_memakai_mode_kasir(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');

        $this->actingAs($kasir)->get('/jual')->assertOk()
            ->assertSee('data-cashier-mode', false)
            ->assertDontSee('Keluar mode kasir');
        $this->actingAs($kasir)->get('/shift')->assertOk()->assertSee('data-cashier-mode', false);
        $this->actingAs($kasir)->post('/mode-kasir')->assertForbidden();
    }

    public function test_owner_bisa_masuk_dan_keluar_mode_kasir(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        $this->actingAs($owner)->get('/jual')->assertOk()
            ->assertDontSee('data-cashier-mode', false)
            ->assertSee('Mode kasir');

        $this->actingAs($owner)->post('/mode-kasir')->assertRedirect(route('pos'));
        $this->actingAs($owner)->get('/jual')->assertOk()
            ->assertSee('data-cashier-mode', false)
            ->assertSee('Keluar mode kasir');

        $this->actingAs($owner)->post('/mode-kasir')->assertRedirect(route('dashboard'));
        $this->actingAs($owner)->get('/jual')->assertOk()->assertDontSee('data-cashier-mode', false);
    }

    public function test_warung_masuk_mode_kasir_ke_halaman_kasir_menu(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['business_type' => 'fnb']);

        $this->actingAs($owner)->post('/mode-kasir')->assertRedirect(route('fnb.cashier'));
        $this->actingAs($owner)->get('/kasir')->assertOk()->assertSee('data-cashier-mode', false);
    }

    public function test_kasir_masuk_langsung_ke_halaman_jual(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $kasir->forceFill(['password' => 'rahasia123'])->save();
        TenantContext::clear();

        Livewire::test('auth.login')
            ->set('email', $kasir->email)
            ->set('password', 'rahasia123')
            ->call('submit')
            ->assertRedirect(route('pos'));
    }

    public function test_owner_tetap_masuk_ke_beranda(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->forceFill(['password' => 'rahasia123'])->save();
        TenantContext::clear();

        Livewire::test('auth.login')
            ->set('email', $owner->email)
            ->set('password', 'rahasia123')
            ->call('submit')
            ->assertRedirect(route('dashboard'));
    }
}

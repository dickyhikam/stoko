<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MorePlanTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_paket_menampilkan_paket_aktif(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        $c = Livewire::actingAs($user)
            ->test('more.plan')
            ->assertSee('Coba Gratis');

        $this->assertSame($tenant->subscription_plan, $c->viewData('activePlan'));
    }

    public function test_halaman_paket_menampilkan_batasan_paket(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.plan')
            ->assertSee('Paket aktif')
            ->assertSee('Kasir & admin')
            ->assertSee('Riwayat laporan')
            ->assertSee('Barang')
            ->assertSee('Paket Gratis');
    }

    public function test_halaman_paket_menampilkan_tombol_upgrade_untuk_paket_non_aktif(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.plan')
            ->assertSee('Berlangganan')
            ->assertSee(route('billing.checkout', ['plan' => 'lengkap']));
    }
}

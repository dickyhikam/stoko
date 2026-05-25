<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_bisa_update_pengaturan_toko(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.settings')
            ->assertSet('name', $tenant->name)
            ->set('name', 'Toko Berkah Update')
            ->set('phone', '0812-9999')
            ->set('address', 'Jl. Baru No. 1')
            ->call('save')
            ->assertDispatched('toast');

        $this->assertDatabaseHas('tenants', [
            'id' => $tenant->id,
            'name' => 'Toko Berkah Update',
            'phone' => '0812-9999',
            'address' => 'Jl. Baru No. 1',
        ]);
    }

    public function test_validasi_nama_toko_wajib(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.settings')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors('name');
    }
}

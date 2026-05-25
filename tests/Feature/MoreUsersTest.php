<?php

namespace Tests\Feature;

use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MoreUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_bisa_tambah_kasir(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.users')
            ->set('name', 'Mbak Ana')
            ->set('email', 'ana@toko.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add');

        $this->assertDatabaseHas('users', ['email' => 'ana@toko.test', 'name' => 'Mbak Ana']);
        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $tenant->id,
            'role' => 'kasir',
        ]);
    }

    public function test_owner_bisa_tambah_admin(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.users')
            ->set('name', 'Pak Budi')
            ->set('email', 'budi@toko.test')
            ->set('password', 'rahasia123')
            ->set('role', 'admin')
            ->call('add');

        $this->assertDatabaseHas('tenant_users', [
            'tenant_id' => $tenant->id,
            'role' => 'admin',
        ]);
    }

    public function test_owner_tidak_bisa_dihapus(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $ownerTu = TenantUser::where(['tenant_id' => $tenant->id, 'user_id' => $user->id])->first();

        Livewire::actingAs($user)
            ->test('more.users')
            ->call('remove', $ownerTu->id)
            ->assertDispatched('toast');

        $this->assertDatabaseHas('tenant_users', ['id' => $ownerTu->id]);
    }

    public function test_owner_bisa_hapus_kasir(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.users')
            ->set('name', 'X User')
            ->set('email', 'x@toko.test')
            ->set('password', 'rahasia123')
            ->set('role', 'kasir')
            ->call('add')
            ->assertHasNoErrors();

        $kasirTu = TenantUser::where(['tenant_id' => $tenant->id, 'role' => 'kasir'])->first();
        $this->assertNotNull($kasirTu, 'kasir tenant_user belum dibuat');

        Livewire::actingAs($user)
            ->test('more.users')
            ->call('remove', $kasirTu->id);

        $this->assertDatabaseMissing('tenant_users', ['id' => $kasirTu->id]);
    }

    public function test_validasi_field_user_baru(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($user)
            ->test('more.users')
            ->set('name', '')
            ->set('email', 'bukan-email')
            ->set('password', '123')
            ->call('add')
            ->assertHasErrors(['name', 'email', 'password']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccountSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): Admin
    {
        return Admin::first() ?? Admin::create(['name' => 'Admin', 'email' => 'admin@x.test', 'password' => 'password']);
    }

    public function test_admin_menangguhkan_akun_dengan_alasan_dan_tercatat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');

        Livewire::actingAs($this->admin(), 'admin')->test('admin.owner-detail', ['id' => $owner->id])
            ->call('suspend')->assertHasErrors('reason')
            ->set('reason', 'Laporan penipuan dari pelanggan')
            ->call('suspend')->assertHasNoErrors();

        $owner->refresh();
        $this->assertTrue($owner->isSuspended());
        $this->assertSame('Laporan penipuan dari pelanggan', $owner->suspended_reason);
        $this->assertTrue(AdminActivityLog::for($owner)->where('action', 'user.suspend')->exists());
    }

    public function test_akun_ditangguhkan_tidak_bisa_login(): void
    {
        $user = User::create(['name' => 'Budi', 'email' => 'budi@x.test', 'password' => 'password']);
        $user->forceFill(['suspended_at' => now(), 'suspended_reason' => 'uji'])->save();

        Livewire::test('auth.login')
            ->set('email', 'budi@x.test')->set('password', 'password')
            ->call('submit')
            ->assertHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_session_yang_sudah_login_langsung_keluar_saat_ditangguhkan(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $this->actingAs($owner)->get('/beranda')->assertOk();

        $owner->forceFill(['suspended_at' => now(), 'suspended_reason' => 'uji'])->save();

        $this->actingAs($owner->fresh())->get('/beranda')
            ->assertRedirect(route('login'))
            ->assertSessionHas('account_suspended');
        $this->assertGuest('web');
    }

    public function test_aktifkan_kembali_akun(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->forceFill(['suspended_at' => now(), 'suspended_reason' => 'uji'])->save();

        Livewire::actingAs($this->admin(), 'admin')->test('admin.owner-detail', ['id' => $owner->id])->call('unsuspend');

        $this->assertFalse($owner->fresh()->isSuspended());
        $this->actingAs($owner->fresh())->get('/beranda')->assertOk();
        $this->assertTrue(AdminActivityLog::for($owner)->where('action', 'user.unsuspend')->exists());
    }

    public function test_karyawan_toko_tetap_bisa_masuk_saat_owner_ditangguhkan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner');
        [$kasir] = $this->makeUserWithTenant('kasir');
        $kasir->tenants()->sync([$tenant->id => ['role' => 'kasir']]);
        $kasir->forceFill(['current_tenant_id' => $tenant->id])->save();
        $owner->forceFill(['suspended_at' => now(), 'suspended_reason' => 'uji'])->save();

        $this->actingAs($kasir)->get('/jual')->assertOk();
    }

    public function test_halaman_akun_menampilkan_riwayat_dan_filter_ditangguhkan(): void
    {
        [$owner, $tenant] = $this->makeUserWithTenant('owner', 'Toko Riwayat');
        $owner->update(['name' => 'Owner Tertangguh']);
        Livewire::actingAs($this->admin(), 'admin')->test('admin.owner-detail', ['id' => $owner->id])
            ->set('reason', 'Tunggakan pembayaran')->call('suspend');
        Livewire::actingAs($this->admin(), 'admin')->test('admin.tenant-detail', ['id' => $tenant->id])->call('suspend');

        $this->actingAs($this->admin(), 'admin')->get("/admin/pendaftar/{$owner->id}")
            ->assertOk()
            ->assertSee('Ditangguhkan sejak')
            ->assertSee('Tunggakan pembayaran')
            ->assertSee('Tangguhkan akun')
            ->assertSee('Suspend toko');

        Livewire::actingAs($this->admin(), 'admin')->test('admin.owners')
            ->set('filter', 'suspended')->assertSee('Owner Tertangguh');
    }
}

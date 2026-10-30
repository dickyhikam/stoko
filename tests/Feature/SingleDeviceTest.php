<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Services\ShiftService;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Akun kasir hanya aktif di satu perangkat; satu orang satu shift walau bertugas di beberapa toko. */
class SingleDeviceTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(User $user): void
    {
        $user->forceFill(['password' => 'rahasia123'])->save();
        TenantContext::clear();
        Livewire::test('auth.login')->set('email', $user->email)->set('password', 'rahasia123')->call('submit');
    }

    /** Toko kedua milik owner lain, user ini ikut dengan peran tertentu. */
    private function secondTenant(User $user, string $role = 'kasir', string $type = 'retail'): Tenant
    {
        $owner = User::create(['name' => 'Owner B', 'email' => Str::random(8).'@b.test', 'password' => 'password']);
        $tenant = Tenant::create([
            'name' => 'Toko B', 'slug' => 'toko-b-'.Str::random(5), 'business_type' => $type, 'owner_user_id' => $owner->id,
            'subscription_plan' => 'trial', 'subscription_status' => 'trial',
        ]);
        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'role' => $role]);

        return $tenant;
    }

    public function test_kasir_masuk_di_perangkat_lain_mengeluarkan_sesi_lama(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/jual')->assertOk();   // sesi lama menyimpan hash kata sandi

        $this->loginAs($kasir);                                // masuk lagi (perangkat baru)

        $this->get('/jual')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'masuk di perangkat lain'));
        $this->assertGuest();
    }

    public function test_request_livewire_yang_dikeluarkan_dapat_401(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->actingAs($kasir)->get('/jual')->assertOk();
        $this->loginAs($kasir);

        $this->withHeaders(['X-Livewire' => '1'])->get('/jual')->assertStatus(401);
    }

    public function test_owner_tetap_boleh_banyak_perangkat(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        $owner->forceFill(['password' => 'rahasia123'])->save();
        $this->actingAs($owner)->get('/beranda')->assertOk();   // perangkat lama
        $hash = $owner->fresh()->password;

        TenantContext::clear();
        Livewire::test('auth.login')->set('email', $owner->email)->set('password', 'rahasia123')->call('submit');

        $this->assertSame($hash, $owner->fresh()->password);    // tidak ada logoutOtherDevices
        $this->get('/beranda')->assertOk();                      // sesi lama tetap jalan
    }

    public function test_kasir_di_dua_toko_tetap_dianggap_akun_kasir(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $this->secondTenant($kasir, 'kasir');
        $this->assertTrue($kasir->isCashierOnly());

        $this->secondTenant($kasir, 'admin');
        $this->assertFalse($kasir->isCashierOnly());
    }

    public function test_shift_di_toko_lain_harus_ditutup_dulu(): void
    {
        [$kasir, $tenantA] = $this->makeUserWithTenant('kasir');
        app(ShiftService::class)->open($kasir, 100000);

        $tenantB = $this->secondTenant($kasir);
        TenantContext::set($tenantB, 'kasir');

        $this->assertSame($tenantA->id, app(ShiftService::class)->openElsewhere($kasir)?->tenant_id);
        Livewire::actingAs($kasir)->test('shifts.index')->assertSee('masih buka');

        $this->expectExceptionObject(new RuntimeException('Shift kamu di '.$tenantA->name.' masih buka. Tutup dulu di sana sebelum buka shift di sini.'));
        app(ShiftService::class)->open($kasir, 50000);
    }

    public function test_kasir_pindah_toko_langsung_ke_halaman_jual(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $tenantB = $this->secondTenant($kasir, 'kasir', 'fnb');

        Livewire::actingAs($kasir)->test('layout.tenant-switcher', ['variant' => 'panel'])
            ->assertSee('Toko B')
            ->call('switchTo', $tenantB->id)
            ->assertRedirect(route('fnb.cashier'));
        $this->assertSame($tenantB->id, $kasir->fresh()->current_tenant_id);
    }
}

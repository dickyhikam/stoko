<?php

namespace Tests\Feature;

use App\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * HP kasir tidak logout sendiri tiap hari (replica/fixes.md #5): "Setiap hari kelog out sendiri,
 * masa harus login ulang tiap hari". Tetap masuk jadi bawaan, tanpa membobol aturan satu perangkat untuk kasir.
 */
class StayLoggedInTest extends TestCase
{
    use RefreshDatabase;

    /** Cookie "ingat saya" seperti yang disimpan browser setelah login. */
    private function recaller($user): array
    {
        $user->refresh();

        return [Auth::guard()->getRecallerName() => $user->id.'|'.$user->getRememberToken().'|'.$user->getAuthPassword()];
    }

    public function test_tetap_masuk_dicentang_sejak_awal_dan_menyimpan_token(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $user->forceFill(['password' => 'rahasia123', 'remember_token' => null])->save();
        TenantContext::clear();

        Livewire::test('auth.login')->assertSet('remember', true)->assertSee('Tetap masuk di HP ini')
            ->set('email', $user->email)->set('password', 'rahasia123')->call('submit');

        $this->assertNotNull($user->fresh()->remember_token);
    }

    public function test_sesi_habis_tetap_masuk_lewat_cookie_ingat_saya(): void
    {
        [$owner] = $this->makeUserWithTenant('owner');
        TenantContext::clear();

        // Besok pagi: sesi server sudah kedaluwarsa, browser hanya punya cookie "ingat saya"
        $owner->forceFill(['remember_token' => 'token-hp-warung'])->save();
        $this->withCookies($this->recaller($owner))->get('/beranda')->assertOk();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_kasir_masuk_di_hp_lain_tetap_mengeluarkan_hp_lama_walau_ingat_saya(): void
    {
        [$kasir] = $this->makeUserWithTenant('kasir');
        $kasir->forceFill(['password' => 'rahasia123', 'remember_token' => 'token-hp-lama'])->save();
        $oldCookie = $this->recaller($kasir);
        TenantContext::clear();

        // HP baru login → kata sandi di-hash ulang (logoutOtherDevices)
        Livewire::test('auth.login')->set('email', $kasir->email)->set('password', 'rahasia123')->call('submit');
        Auth::logout();
        $this->flushSession();

        // HP lama hanya punya cookie lama: tidak boleh masuk lagi
        $this->withCookies($oldCookie)->get('/jual')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_pemilik_yang_baru_daftar_langsung_diingat(): void
    {
        Livewire::test('auth.register')
            ->set('name', 'Bu Sri')->set('email', 'busri@example.test')->set('phone', '0812-1111')
            ->set('password', 'rahasia123')
            ->call('submit')->assertHasNoErrors();

        $this->assertNotNull(\App\Models\User::where('email', 'busri@example.test')->value('remember_token'));
    }
}

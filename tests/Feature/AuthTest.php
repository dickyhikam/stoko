<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_dan_daftar_dapat_diakses_guest(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('Selamat datang kembali', false);
        $this->get('/daftar')->assertOk()->assertSee('Mulai pakai Stoko');
    }

    public function test_register_membuat_user_dan_arahkan_ke_onboarding(): void
    {
        Livewire::test('auth.register')
            ->set('name', 'Pak Madun')
            ->set('email', 'madun@toko.test')
            ->set('phone', '0811-0000')
            ->set('password', 'password')
            ->call('submit')
            ->assertRedirect(route('onboarding.create'));

        $this->assertDatabaseHas('users', ['email' => 'madun@toko.test', 'name' => 'Pak Madun']);
        $this->assertAuthenticated();
    }

    public function test_register_validasi_email_unique(): void
    {
        User::create(['name' => 'Ada', 'email' => 'ada@toko.test', 'password' => 'password']);

        Livewire::test('auth.register')
            ->set('name', 'Ada Kedua')
            ->set('email', 'ada@toko.test')
            ->set('password', 'password')
            ->call('submit')
            ->assertHasErrors(['email' => 'unique']);
    }

    public function test_register_validasi_password_minimal_6_karakter(): void
    {
        Livewire::test('auth.register')
            ->set('name', 'X')
            ->set('email', 'x@toko.test')
            ->set('password', '123')
            ->call('submit')
            ->assertHasErrors(['password', 'name']);
    }

    public function test_login_dengan_kredensial_benar_arahkan_ke_dashboard(): void
    {
        // butuh user yg sudah punya tenant — pakai helper agar lolos middleware tenant
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $user->update(['password' => 'rahasia123']);

        Livewire::test('auth.login')
            ->set('email', $user->email)
            ->set('password', 'rahasia123')
            ->call('submit')
            ->assertRedirect(route('dashboard'));
    }

    public function test_login_dengan_kredensial_salah_menampilkan_error(): void
    {
        User::create(['name' => 'A', 'email' => 'a@x.test', 'password' => 'realpassword']);

        Livewire::test('auth.login')
            ->set('email', 'a@x.test')
            ->set('password', 'wrong')
            ->call('submit')
            ->assertHasErrors('email');
    }

    public function test_guest_tidak_bisa_akses_dashboard(): void
    {
        $this->get('/beranda')->assertRedirect(route('login'));
    }

    public function test_user_tanpa_toko_diarahkan_ke_onboarding(): void
    {
        $user = User::create(['name' => 'No Store', 'email' => 'ns@x.test', 'password' => 'password']);

        $this->actingAs($user)
            ->get('/beranda')
            ->assertRedirect(route('onboarding.create'));
    }

    public function test_logout_membersihkan_session(): void
    {
        [$user] = $this->makeUserWithTenant('owner');

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect(route('welcome'));

        $this->assertGuest();
    }
}

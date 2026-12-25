<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_dan_daftar_dapat_diakses_guest(): void
    {
        $this->get('/masuk')->assertOk()->assertSee('Selamat datang kembali', false);
        $this->get('/daftar')->assertOk()->assertSee('Mulai pakai Tosellba');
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

    public function test_login_dibatasi_setelah_terlalu_banyak_percobaan_gagal(): void
    {
        User::create(['name' => 'A', 'email' => 'throttle@x.test', 'password' => 'realpassword']);
        RateLimiter::clear('throttle@x.test|127.0.0.1');

        $component = Livewire::test('auth.login')
            ->set('email', 'throttle@x.test')
            ->set('password', 'wrong');

        for ($i = 0; $i < 5; $i++) {
            $component->call('submit')->assertHasErrors('email');
        }

        $component->call('submit')
            ->assertHasErrors('email')
            ->assertSee('Terlalu banyak percobaan masuk');
    }

    public function test_akun_demo_tidak_tampil_saat_debug_mati(): void
    {
        config(['app.debug' => false]);

        $this->get('/masuk')
            ->assertOk()
            ->assertDontSee('Akun demo untuk uji coba')
            ->assertDontSee('owner@toko.test');
    }

    public function test_lupa_password_membuat_token_reset(): void
    {
        $this->withoutDefer();   // emailnya dikirim setelah jawaban; di tes dijalankan langsung
        User::create(['name' => 'A', 'email' => 'reset@x.test', 'password' => 'realpassword']);

        Livewire::test('auth.forgot-password')
            ->set('email', 'reset@x.test')
            ->call('submit')
            ->assertSet('status', 'Jika email terdaftar, tautan untuk membuat kata sandi baru akan dikirim. Belum masuk dalam beberapa menit? Cek folder spam, lalu coba lagi.');

        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'reset@x.test',
        ]);
    }

    public function test_reset_password_mengganti_password_user(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'reset2@x.test', 'password' => 'oldpassword']);
        $token = Password::broker()->createToken($user);

        Livewire::test('auth.reset-password', ['token' => $token])
            ->set('email', 'reset2@x.test')
            ->set('password', 'newpassword123')
            ->set('password_confirmation', 'newpassword123')
            ->call('submit')
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('newpassword123', $user->fresh()->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', 'reset2@x.test')->count());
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

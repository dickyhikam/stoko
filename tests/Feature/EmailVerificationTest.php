<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\MovedToFreePlan;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function verifyUrl(User $user, int $minutes = 60): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);
    }

    public function test_daftar_mengirim_email_verifikasi(): void
    {
        Notification::fake();

        Livewire::test('auth.register')
            ->set('name', 'Bu Sari')
            ->set('email', 'sari@toko.test')
            ->set('password', 'password')
            ->call('submit')
            ->assertRedirect(route('onboarding.create'));

        $user = User::where('email', 'sari@toko.test')->first();
        Notification::assertSentTo($user, VerifyEmailNotification::class);
        $this->assertNull($user->email_verified_at);
    }

    public function test_daftar_tetap_berhasil_walau_email_gagal_terkirim(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        Livewire::test('auth.register')
            ->set('name', 'Bu Sari')
            ->set('email', 'sari@toko.test')
            ->set('password', 'password')
            ->call('submit')
            ->assertRedirect(route('onboarding.create'));

        $this->assertAuthenticated();
    }

    public function test_email_verifikasi_berisi_tombol_dan_masa_berlaku(): void
    {
        $user = User::create(['name' => 'Bu Sari', 'email' => 'sari@toko.test', 'password' => 'password']);
        config(['auth.verification.expire' => 1440]);

        $html = (string) (new VerifyEmailNotification)->toMail($user)->render();

        $this->assertStringContainsString('Halo, Bu Sari!', $html);
        $this->assertStringContainsString('Konfirmasi Email', $html);
        $this->assertStringContainsString('<b>24 jam</b>', $html);
        $this->assertStringContainsString('/verifikasi-email/'.$user->id.'/', $html);
    }

    public function test_email_reset_password_berisi_masa_berlaku_60_menit(): void
    {
        $user = User::create(['name' => 'Pak Budi', 'email' => 'budi@toko.test', 'password' => 'password']);

        $html = (string) (new ResetPasswordNotification('tok123'))->toMail($user)->render();

        $this->assertStringContainsString('Buat Kata Sandi Baru', $html);
        $this->assertStringContainsString('<b>60 menit</b>', $html);
        $this->assertStringContainsString('/reset-password/tok123', $html);
    }

    public function test_lupa_password_memakai_template_tosellba(): void
    {
        Notification::fake();
        $this->withoutDefer();   // emailnya dikirim setelah jawaban; di tes dijalankan langsung
        $user = User::create(['name' => 'A', 'email' => 'a@toko.test', 'password' => 'password']);

        Livewire::test('auth.forgot-password')->set('email', 'a@toko.test')->call('submit');

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_tautan_verifikasi_menandai_email_terkonfirmasi_tanpa_login(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@toko.test', 'password' => 'password']);

        $this->get($this->verifyUrl($user))
            ->assertRedirect(route('login'))
            ->assertSessionHas('toast.type', 'success');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tautan_verifikasi_kedaluwarsa_ditolak_dengan_pesan(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@toko.test', 'password' => 'password']);
        $url = $this->verifyUrl($user, 60);

        $this->travel(61)->minutes();

        $this->get($url)
            ->assertRedirect(route('login'))
            ->assertSessionHas('toast.message', 'Tautan verifikasi sudah kedaluwarsa. Masuk, lalu kirim ulang tautan dari Beranda.');

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_tautan_verifikasi_yang_diubah_ditolak(): void
    {
        $user = User::create(['name' => 'A', 'email' => 'a@toko.test', 'password' => 'password']);
        $other = User::create(['name' => 'B', 'email' => 'b@toko.test', 'password' => 'password']);

        // Ganti id di tautan milik A menjadi id B
        $url = str_replace('/verifikasi-email/'.$user->id.'/', '/verifikasi-email/'.$other->id.'/', $this->verifyUrl($user));

        $this->get($url)->assertSessionHas('toast.type', 'error');
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_owner_belum_verifikasi_melihat_banner_dan_bisa_kirim_ulang(): void
    {
        Notification::fake();
        [$user] = $this->makeUserWithTenant('owner');

        $this->actingAs($user)->get(route('dashboard'))->assertSee('Kirim ulang');

        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('toast.type', 'success');
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);

        // Kirim ulang kedua dalam 60 detik ditahan
        $this->actingAs($user)->post(route('verification.send'))->assertSessionHas('toast.type', 'error');
        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    public function test_owner_terverifikasi_tidak_melihat_banner(): void
    {
        [$user] = $this->makeUserWithTenant('owner');
        $user->markEmailAsVerified();

        $this->actingAs($user)->get(route('dashboard'))->assertDontSee('lewat tautan yang kami kirim');
    }

    public function test_email_paket_memakai_template_tosellba(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner', 'Warung Bu Sari');
        $tenant->update(['trial_ends_at' => now()->addDays(3), 'subscription_plan' => 'lengkap', 'subscription_ends_at' => now()->addDays(3)]);

        foreach ([
            new TrialEndingSoon($tenant, 3),
            new SubscriptionEndingSoon($tenant, 3),
            new SubscriptionExpired($tenant),
            new MovedToFreePlan($tenant),
        ] as $notification) {
            $html = (string) $notification->toMail($user)->render();

            $this->assertStringContainsString('Tosellba<span', $html, $notification::class);
            $this->assertStringContainsString('<b>Warung Bu Sari</b>', $html, $notification::class);
            $this->assertStringNotContainsString('**', $html, $notification::class);
        }
    }

    public function test_batas_paket_gratis_di_email_ikut_konfigurasi(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        config(['plans.plans.gratis.limits.products' => 75]);

        $html = (string) (new MovedToFreePlan($tenant))->toMail($user)->render();

        $this->assertStringContainsString('maksimal 75 barang', $html);
    }
}

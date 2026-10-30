<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MovedToFreePlan;
use App\Notifications\SubscriptionEndingSoon;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProcessSubscriptionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_memindah_trial_habis_ke_paket_gratis(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->subDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        $tenant->refresh();
        $this->assertSame('gratis', $tenant->subscription_plan);
        $this->assertTrue($tenant->isActive());
        Notification::assertSentTo($user, MovedToFreePlan::class);
    }

    public function test_command_memindah_paket_berbayar_habis_ke_paket_gratis(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'    => 'lengkap',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        $this->assertSame('gratis', $tenant->fresh()->subscription_plan);
        Notification::assertSentTo($user, MovedToFreePlan::class);
    }

    public function test_command_menandai_cabang_habis_sebagai_expired(): void
    {
        Notification::fake();

        [$user, $pusat] = $this->makeUserWithTenant('owner');
        $cabang = Tenant::create([
            'name' => 'Cabang', 'slug' => 'cabang-uji', 'owner_user_id' => $user->id, 'parent_id' => $pusat->id,
            'subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->subDay(),
        ]);
        $pusat->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(5)]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        $this->assertSame('expired', $cabang->fresh()->subscription_status);
        $this->assertSame('lengkap', $cabang->fresh()->subscription_plan);
        Notification::assertSentTo($user, SubscriptionExpired::class);
    }

    public function test_command_kirim_reminder_trial_h_minus_3(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->addDays(3)->endOfDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertSentTo($user, TrialEndingSoon::class,
            fn(TrialEndingSoon $n) => $n->daysLeft === 3
        );
    }

    public function test_command_kirim_reminder_trial_h_minus_1(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->addDay()->endOfDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertSentTo($user, TrialEndingSoon::class,
            fn(TrialEndingSoon $n) => $n->daysLeft === 1
        );
    }

    public function test_command_tidak_kirim_reminder_di_hari_lain(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->addDays(7)->endOfDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_command_kirim_reminder_paket_berbayar_h_minus_7_3_1(): void
    {
        Notification::fake();

        foreach ([7, 3, 1] as $days) {
            [$user, $tenant] = $this->makeUserWithTenant('owner');
            $tenant->update([
                'subscription_plan'    => 'lengkap',
                'subscription_status'  => 'active',
                'subscription_ends_at' => now()->addDays($days)->endOfDay(),
            ]);

            $this->artisan('subscriptions:process')->assertSuccessful();

            Notification::assertSentTo($user, SubscriptionEndingSoon::class,
                fn (SubscriptionEndingSoon $n) => $n->daysLeft === $days && $n->tenant->is($tenant)
            );
        }
    }

    public function test_command_tidak_kirim_reminder_paket_di_hari_lain_atau_saat_terkunci(): void
    {
        Notification::fake();

        [, $aman] = $this->makeUserWithTenant('owner');
        $aman->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(5)->endOfDay()]);
        [, $suspend] = $this->makeUserWithTenant('owner');
        $suspend->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'suspended', 'subscription_ends_at' => now()->addDays(3)->endOfDay()]);
        [, $gratis] = $this->makeUserWithTenant('owner');
        $gratis->update(['subscription_plan' => 'gratis', 'subscription_status' => 'active', 'subscription_ends_at' => null]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_sidebar_ajak_perpanjang_saat_paket_tinggal_7_hari(): void
    {
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update(['subscription_plan' => 'lengkap', 'subscription_status' => 'active', 'subscription_ends_at' => now()->addDays(20)]);

        $this->actingAs($user)->get('/beranda')->assertOk()
            ->assertSee('Paket aktif')->assertDontSee('Perpanjang paket');

        $tenant->update(['subscription_ends_at' => now()->addDays(3)->endOfDay()]);

        $this->actingAs($user)->get('/beranda')->assertOk()
            ->assertSee('Paket berakhir 3 hari lagi')->assertSee('Perpanjang paket');
    }

    public function test_command_tidak_double_notify(): void
    {
        Notification::fake();

        // Toko lama yang terkunci sebelum ada Paket Gratis: pindah ke Gratis sekali, email sekali
        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'expired',
            'trial_ends_at'       => now()->subDays(5),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->artisan('subscriptions:process')->assertSuccessful();

        Notification::assertSentToTimes($user, MovedToFreePlan::class, 1);
        $this->assertTrue($tenant->fresh()->isActive());
    }

    public function test_command_tidak_menyentuh_toko_yang_disuspend(): void
    {
        Notification::fake();

        [, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'suspended',
            'trial_ends_at'       => now()->subDays(5),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        $this->assertSame('suspended', $tenant->fresh()->subscription_status);
        $this->assertSame('trial', $tenant->fresh()->subscription_plan);
        Notification::assertNothingSent();
    }

    public function test_command_dengan_no_mail_tidak_kirim_notifikasi(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => now()->subDay(),
        ]);

        $this->artisan('subscriptions:process --no-mail')->assertSuccessful();

        // Status tetap di-update
        $this->assertSame('gratis', $tenant->fresh()->subscription_plan);
        // Tapi email tidak dikirim
        Notification::assertNothingSent();
    }
}

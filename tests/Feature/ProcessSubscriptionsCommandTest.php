<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionExpired;
use App\Notifications\TrialEndingSoon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ProcessSubscriptionsCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_menandai_trial_habis_sebagai_expired(): void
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
        $this->assertSame('expired', $tenant->subscription_status);
        Notification::assertSentTo($user, SubscriptionExpired::class);
    }

    public function test_command_menandai_paket_berbayar_habis_sebagai_expired(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'    => 'basic',
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->subDay(),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

        $this->assertSame('expired', $tenant->fresh()->subscription_status);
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

    public function test_command_tidak_double_notify_jika_sudah_expired(): void
    {
        Notification::fake();

        [$user, $tenant] = $this->makeUserWithTenant('owner');
        $tenant->update([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'expired',
            'trial_ends_at'       => now()->subDays(5),
        ]);

        $this->artisan('subscriptions:process')->assertSuccessful();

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
        $this->assertSame('expired', $tenant->fresh()->subscription_status);
        // Tapi email tidak dikirim
        Notification::assertNothingSent();
    }
}

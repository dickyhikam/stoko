<?php

namespace App\Providers;

use App\Http\Middleware\EnsureBusinessModule;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Livewire 4 hanya jalankan middleware yang terdaftar sebagai "persistent"
        // pada update endpoint (/livewire/update). Tanpa ini, TenantContext kosong
        // saat user interaksi (set property, call action) → null bug di PlanLimits.
        Livewire::addPersistentMiddleware([
            ResolveTenant::class,
            EnsureSubscriptionActive::class,
            EnsureRole::class,
            EnsureSuperAdmin::class,
            \App\Http\Middleware\RestrictAdminIp::class,
            EnsureBusinessModule::class,
            \App\Http\Middleware\EnsurePlanFeature::class,
        ]);
    }
}

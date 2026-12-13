<?php

namespace App\Providers;

use App\Http\Middleware\EnsureBusinessModule;
use App\Http\Middleware\EnsurePlanFeature;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\RestrictAdminIp;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockMovement;
use App\Observers\ActivityObserver;
use App\Support\ClearFieldErrors;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Harus di register(), bukan boot(): Livewire memasang daftar hook saat boot-nya sendiri, yang jalan lebih dulu.
        Livewire::componentHook(ClearFieldErrors::class);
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
            RestrictAdminIp::class,
            EnsureBusinessModule::class,
            EnsurePlanFeature::class,
        ]);

        // Catatan perubahan (siapa mengubah harga, stok, atau membatalkan transaksi)
        $activity = ActivityObserver::class;
        Product::updated([app($activity), 'productUpdated']);
        Product::deleted([app($activity), 'productDeleted']);
        Sale::updated([app($activity), 'saleUpdated']);
        StockMovement::created([app($activity), 'stockMovementCreated']);
        IngredientMovement::created([app($activity), 'ingredientMovementCreated']);
    }
}

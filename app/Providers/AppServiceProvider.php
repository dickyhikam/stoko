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
use App\Support\Limits;
use App\Support\SnapshotGuard;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Validator;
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
        self::trustProxies((array) config('app.trusted_proxies'));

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

        // Harus sesudah middleware di atas terpasang: pemeriksaannya memakai toko aktif hasil ResolveTenant
        SnapshotGuard::register();

        // Batas angka di pesan galat pakai titik ribuan: "tidak boleh lebih dari 1.000.000.000"
        foreach (['min', 'max'] as $rule) {
            Validator::replacer($rule, fn ($message, $attribute, $name, $parameters) => str_replace(':'.$rule,
                ctype_digit((string) $parameters[0]) ? Limits::show((int) $parameters[0]) : (string) $parameters[0], $message));
        }

        // Catatan perubahan (siapa mengubah harga, stok, atau membatalkan transaksi)
        $activity = ActivityObserver::class;
        Product::updated([app($activity), 'productUpdated']);
        Product::deleted([app($activity), 'productDeleted']);
        Sale::updated([app($activity), 'saleUpdated']);
        StockMovement::created([app($activity), 'stockMovementCreated']);
        IngredientMovement::created([app($activity), 'ingredientMovementCreated']);
    }

    /**
     * Di belakang Cloudflare/load balancer: percayai proxy supaya IP asli pengunjung terbaca
     * (batas salah login, ADMIN_ALLOWED_IPS, log aktivitas). Hanya IP/rentang yang jelas: "*" atau /0 berarti
     * mempercayai semua orang, sehingga header X-Forwarded-For palsu ikut diterima.
     */
    public static function trustProxies(array $proxies): void
    {
        $valid = array_values(array_filter($proxies, function ($proxy) {
            [$ip, $bits] = explode('/', (string) $proxy, 2) + [1 => null];

            return filter_var($ip, FILTER_VALIDATE_IP) && ($bits === null || (ctype_digit($bits) && (int) $bits > 0));
        }));

        if ($valid) {
            TrustProxies::at($valid);
        }
    }
}

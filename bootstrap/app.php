<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Request lambat dicatat ke storage/logs/slow-*.log (paling depan supaya semua middleware terhitung)
        $middleware->web(prepend: [\App\Http\Middleware\LogSlowRequests::class, \App\Http\Middleware\KeepStoreOffAdminDomain::class]);
        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\EnsureAccountActive::class,
            // Sesi lain berakhir saat hash kata sandi berubah (kasir: satu perangkat aktif)
            \App\Http\Middleware\AuthenticateSingleSession::class,
        ]);

        // Di belakang Cloudflare/load balancer: percayai proxy supaya IP asli pengunjung terbaca
        // (throttle login, IP allowlist admin, log aktivitas). Kosong = tidak ada proxy.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Sudah login buka halaman tamu (/masuk, dst): admin ke panel, user ke toko
        $middleware->redirectUsersTo(fn ($request) => $request->routeIs('admin.*')
            ? route('admin.dashboard')
            : route('dashboard'));

        // Midtrans memanggil dari server mereka (tanpa token CSRF); keasliannya dicek lewat signature_key
        $middleware->validateCsrfTokens(except: ['billing/midtrans/notification', 'billing/duitku/callback', 'billing/qiospay/callback']);

        $middleware->alias([
            'tenant'       => \App\Http\Middleware\ResolveTenant::class,
            'role'         => \App\Http\Middleware\EnsureRole::class,
            'subscription' => \App\Http\Middleware\EnsureSubscriptionActive::class,
            'super_admin'  => \App\Http\Middleware\EnsureSuperAdmin::class,
            'admin_ip'     => \App\Http\Middleware\RestrictAdminIp::class,
            'module'       => \App\Http\Middleware\EnsureBusinessModule::class,
            'feature'      => \App\Http\Middleware\EnsurePlanFeature::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Request Livewire tidak minta JSON, jadi bawaannya redirect ke /masuk (dan fetch ikut redirect).
        // Balas 401 supaya app.js bisa membuka halaman masuk beserta pesannya.
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->hasHeader('X-Livewire')) {
                return response()->json(['message' => 'Sesi berakhir'], 401);
            }
        });
    })->create();

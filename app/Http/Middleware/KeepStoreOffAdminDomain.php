<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Subdomain panel (ADMIN_DOMAIN) hanya melayani panel admin.
 *
 * Route toko tidak terikat domain, jadi tanpa ini admin.tosellba.com/beranda ikut membuka aplikasi toko
 * (sesinya dipakai bersama lewat SESSION_DOMAIN), dan sebagian halamannya bentrok dengan route panel
 * (/bantuan, /masuk). Halaman diarahkan ke alamat utama supaya tautan lama tetap jalan; selain itu 404.
 */
class KeepStoreOffAdminDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = config('app.admin_domain');

        if (! $admin || strcasecmp($request->getHost(), $admin) !== 0 || $this->belongsToPanel($request)) {
            return $next($request);
        }

        $main = rtrim((string) config('app.url'), '/');
        // APP_URL yang salah isi (sama dengan domain panel) jangan sampai jadi redirect berputar
        abort_if(! $request->isMethodSafe() || strcasecmp((string) parse_url($main, PHP_URL_HOST), $admin) === 0, 404);

        return redirect()->away($main.$request->getRequestUri());
    }

    /** Halaman panel sendiri, dan endpoint Livewire (update, skrip, unggah file) yang dipakai halaman panel. */
    private function belongsToPanel(Request $request): bool
    {
        return $request->routeIs('admin.*') || $request->is('livewire*');
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('admin')->check()) {
            // auth()->user() / auth()->id() di panel = akun admin, bukan user toko
            Auth::shouldUse('admin');
            return $next($request);
        }

        // Selain admin, panel disembunyikan: route tebakan dapat 404, bukan 403.
        // Hanya halaman depan panel yang mengarah ke form masuk admin.
        if ($request->isMethod('GET') && $request->routeIs('admin.dashboard')) {
            return redirect()->route('admin.login');
        }

        abort(404);
    }
}

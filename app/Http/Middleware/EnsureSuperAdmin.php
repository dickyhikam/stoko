<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->signedIn()) {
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

    /** Masuk, dan kata sandinya belum diganti sejak sesi ini dimulai. */
    private function signedIn(): bool
    {
        $guard = Auth::guard('admin');
        if (! $admin = $guard->user()) {
            return false;
        }
        $stamp = (string) session(Admin::SESSION_KEY);

        // Belum ada (sesi dari sebelum pemeriksaan ini) atau milik admin lain di browser yang sama: catat ulang
        if (! str_starts_with($stamp, $admin->id.'|')) {
            session([Admin::SESSION_KEY => $admin->sessionStamp()]);
        } elseif (! hash_equals($stamp, $admin->sessionStamp())) {
            $guard->logoutCurrentDevice();
            session()->forget(Admin::SESSION_KEY);

            return false;
        }

        return true;
    }
}

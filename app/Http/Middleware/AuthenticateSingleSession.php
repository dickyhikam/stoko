<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * AuthenticateSession bawaan Laravel + pesan di halaman masuk untuk perangkat yang dikeluarkan.
 * Sesi berakhir kalau hash kata sandi berubah: akun kasir masuk di perangkat lain
 * (login memanggil Auth::logoutOtherDevices) atau kata sandinya diganti.
 */
class AuthenticateSingleSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        // Hash yang tersimpan milik akun lain di sesi yang sama (ganti akun tanpa keluar): simpan ulang,
        // jangan dianggap sesi lama. Perangkat yang benar-benar dikeluarkan tetap akun yang sama.
        if ($request->hasSession() && $request->user()) {
            $owner = 'password_hash_user_'.$this->auth->getDefaultDriver();
            if ($request->session()->get($owner) !== $request->user()->getAuthIdentifier()) {
                $request->session()->forget('password_hash_'.$this->auth->getDefaultDriver());
                $request->session()->put($owner, $request->user()->getAuthIdentifier());
            }
        }

        return parent::handle($request, $next);
    }

    protected function logout($request)
    {
        $this->guard()->logoutCurrentDevice();

        $request->session()->flush();
        $request->session()->flash('status', 'Perangkat ini dikeluarkan karena akun masuk di perangkat lain atau kata sandinya diganti. Masuk lagi kalau ini perangkat kamu.');

        throw new AuthenticationException(
            'Unauthenticated.', [$this->auth->getDefaultDriver()], $this->redirectTo($request)
        );
    }
}

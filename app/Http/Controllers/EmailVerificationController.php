<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

class EmailVerificationController
{
    /**
     * Tautan dari email. Tidak wajib login: pemilik sering membuka email di HP yang
     * belum masuk, dan tanda tangan URL + hash email sudah membuktikan email itu diterima.
     * Tidak memakai middleware `signed` supaya tautan kedaluwarsa dapat pesan yang jelas, bukan 403.
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::find($id);

        if (! $user || ! URL::hasCorrectSignature($request) || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $this->back('Tautan verifikasi tidak valid. Kirim ulang tautan dari Beranda.', 'error');
        }

        if ($user->hasVerifiedEmail()) {
            return $this->back('Email Anda sudah terkonfirmasi sebelumnya.');
        }

        if (! URL::signatureHasNotExpired($request)) {
            return $this->back('Tautan verifikasi sudah kedaluwarsa. Masuk, lalu kirim ulang tautan dari Beranda.', 'error');
        }

        $user->markEmailAsVerified();
        event(new Verified($user));

        return $this->back('Email berhasil dikonfirmasi. Terima kasih!');
    }

    /** Tombol "Kirim ulang" di banner pengingat. */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return back()->with('toast', ['message' => 'Email Anda sudah terkonfirmasi.', 'type' => 'success']);
        }

        $key = 'verify-email|'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 1)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->with('toast', ['message' => "Tunggu {$seconds} detik sebelum mengirim ulang.", 'type' => 'error']);
        }
        RateLimiter::hit($key, 60);

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('toast', ['message' => 'Email gagal dikirim. Coba lagi beberapa saat lagi.', 'type' => 'error']);
        }

        return back()->with('toast', ['message' => 'Tautan konfirmasi dikirim ke '.$user->email.'. Cek juga folder spam.', 'type' => 'success']);
    }

    private function back(string $message, string $type = 'success'): RedirectResponse
    {
        return redirect()->route(auth()->check() ? 'dashboard' : 'login')
            ->with('toast', ['message' => $message, 'type' => $type]);
    }
}

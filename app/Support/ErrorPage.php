<?php

namespace App\Support;

/**
 * Tujuan tombol di halaman error (resources/views/errors).
 *
 * Halaman error harus tetap tampil saat database mati, jadi tidak ada yang boleh gagal di sini:
 * di error 5xx hanya dibaca pengguna yang sudah dikenali permintaan ini (tanpa query baru),
 * dan sisanya dibungkus supaya kembali ke jawaban paling aman.
 */
class ErrorPage
{
    /** Sedang di panel admin (subdomain sendiri, atau /admin kalau tanpa subdomain)? */
    public static function panel(): bool
    {
        try {
            if (request()->routeIs('admin.*')) {
                return true;
            }
            $domain = config('app.admin_domain');

            return $domain ? request()->getHost() === $domain : request()->is('admin', 'admin/*');
        } catch (\Throwable) {
            return false;
        }
    }

    /** Sudah masuk? Alamat yang tidak dikenal (404 tanpa route) tidak membuka sesi, jadi dianggap belum. */
    public static function signedIn(int $code): bool
    {
        try {
            $guard = auth(self::panel() ? 'admin' : null);

            return $code >= 500 ? $guard->hasUser() : $guard->check();
        } catch (\Throwable) {
            return false;
        }
    }

    /** "Ke Beranda": yang sudah masuk kembali ke aplikasinya, bukan ke halaman depan. */
    public static function home(int $code): string
    {
        try {
            if (self::panel()) {
                return route(self::signedIn($code) ? 'admin.dashboard' : 'admin.login');
            }

            return self::signedIn($code) ? route('dashboard') : url('/');
        } catch (\Throwable) {
            return '/';
        }
    }

    /** "Masuk lagi": panel admin punya halaman masuknya sendiri. */
    public static function login(): string
    {
        return route(self::panel() ? 'admin.login' : 'login');
    }

    /** [alamat, teks tautan] untuk menghubungi tim, atau null kalau belum ada yang bisa ditautkan. */
    public static function help(int $code): ?array
    {
        if (self::panel()) {
            return null;
        }
        if (self::signedIn($code)) {
            return [route('support'), 'Buka halaman Bantuan'];
        }
        if ($code >= 500) {
            return null;
        }
        try {
            $mail = Site::contactEmail();
        } catch (\Throwable) {
            $mail = null;
        }

        return $mail ? ['mailto:'.$mail, 'Tulis ke '.$mail] : null;
    }
}

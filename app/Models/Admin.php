<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Akun Super Admin Tosellba (tim internal pengelola langganan & landing).
 * Terpisah dari User (owner/admin/kasir toko): tabel, guard & login sendiri.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class Admin extends Authenticatable
{
    /** Kunci session yang mengikat sesi panel ke kata sandi saat masuk. */
    public const SESSION_KEY = 'admin_session_stamp';

    /** Berubah begitu kata sandinya diganti. */
    public function sessionStamp(): string
    {
        return $this->id.'|'.hash_hmac('sha256', (string) $this->password, (string) config('app.key'));
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }
}

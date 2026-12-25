<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Buat akun Super Admin Tosellba, atau ganti kata sandinya kalau email sudah ada.
 * Panel admin tidak punya pendaftaran / lupa sandi — akun hanya lewat command ini.
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email} {--name= : Nama admin (wajib untuk akun baru)}';
    protected $description = 'Buat akun Super Admin Tosellba atau ganti kata sandinya';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));
        $admin = Admin::where('email', $email)->first();

        if ($admin && ! $this->confirm("Admin {$email} sudah ada. Ganti kata sandinya?")) {
            return self::SUCCESS;
        }

        $name = $admin?->name ?? ($this->option('name') ?: $this->ask('Nama'));
        $password = $this->secret('Kata sandi (min. 12 karakter)');

        $v = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'password_confirmation' => $this->secret('Ulangi kata sandi')],
            ['email' => ['required', 'email'], 'name' => ['required', 'string', 'min:2'], 'password' => ['required', 'min:12', 'confirmed']],
        );
        if ($v->fails()) {
            foreach ($v->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        Admin::updateOrCreate(['email' => $email], ['name' => $name, 'password' => $password]);
        $this->info($admin ? "Kata sandi {$email} diganti. Perangkat yang masih masuk dengan sandi lama otomatis keluar." : "Admin {$email} dibuat.");

        return self::SUCCESS;
    }
}

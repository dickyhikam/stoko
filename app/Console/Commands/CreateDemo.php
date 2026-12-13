<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\DemoAccountSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Akun demo lengkap di Paket Lengkap tanpa tanggal habis. Data toko lain tidak disentuh. */
class CreateDemo extends Command
{
    protected $signature = 'demo:create
        {--fresh : Hapus akun demo lama lalu buat ulang, supaya tanggal transaksinya terbaru}
        {--password= : Kata sandi semua akun demo (min. 8 karakter; kosong = "password" di lokal, acak di server)}
        {--days=45 : Panjang riwayat penjualan dalam hari (2–45)}';

    protected $description = 'Buat akun demo lengkap (toko, cabang, warung, semua peran) di Paket Lengkap tanpa batas waktu';

    public function handle(DemoAccountSeeder $demo): int
    {
        $password = (string) $this->option('password') ?: (app()->isProduction() ? Str::password(14, symbols: false) : 'password');
        if (strlen($password) < 8) {
            $this->error('Kata sandi minimal 8 karakter.');
            return self::FAILURE;
        }

        if (DemoAccountSeeder::exists()) {
            if (! $this->option('fresh')) {
                $this->warn('Akun demo sudah ada. Pakai --fresh untuk menghapus dan membuatnya ulang.');
                return self::FAILURE;
            }
            DemoAccountSeeder::remove();
        }

        $this->info('Menyiapkan akun demo, mohon tunggu…');
        $demo->build($password, (int) $this->option('days'));

        $this->table(['Email', 'Nama', 'Peran'], collect(DemoAccountSeeder::USERS)->map(fn ($u, $email) => [$email, $u[0], $u[2]])->values()->all());
        $this->line('Kata sandi semua akun: <info>'.$password.'</info>');
        $owner = User::where('email', DemoAccountSeeder::OWNER)->value('id');
        foreach (Tenant::where('owner_user_id', $owner)->withCount(['sales' => fn ($q) => $q->withoutGlobalScopes()])->get() as $t) {
            $this->line("• {$t->name}: Paket Lengkap tanpa tanggal habis, {$t->sales_count} transaksi");
        }

        return self::SUCCESS;
    }
}

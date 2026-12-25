<?php

namespace App\Console\Commands;

use App\Models\Admin;
use App\Models\AdminActivityLog;
use Illuminate\Console\Command;

/** Hapus akun Super Admin yang sudah tidak bertugas. Sesinya di semua perangkat langsung berakhir. */
class RemoveAdmin extends Command
{
    protected $signature = 'admin:remove {email} {--force : Tanpa pertanyaan konfirmasi}';
    protected $description = 'Hapus akun Super Admin Tosellba';

    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));
        $admin = Admin::where('email', $email)->first();

        if (! $admin) {
            $this->error("Admin {$email} tidak ditemukan.");
            return self::FAILURE;
        }
        if (Admin::count() === 1) {
            $this->error('Ini satu-satunya admin. Buat admin lain dulu dengan admin:create.');
            return self::FAILURE;
        }
        if (! $this->option('force') && ! $this->confirm("Hapus admin {$email}? Catatan aksinya tetap ada, tetapi tanpa nama.")) {
            return self::SUCCESS;
        }

        AdminActivityLog::record('admin.remove', $email);
        $admin->delete();
        $this->info("Admin {$email} dihapus dan tidak bisa membuka panel lagi.");

        return self::SUCCESS;
    }
}

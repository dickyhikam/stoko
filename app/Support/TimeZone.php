<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Zona waktu usaha. Begitu usahanya dikenali (TenantContext), now(), batas hari, dan jam di semua layar memakai jam setempat.
 *
 * Kolom TIMESTAMP di MySQL ikut digeser lewat time_zone koneksi: waktu yang sudah tersimpan tetap saat yang sama, dan SQL seperti
 * DATE(paid_at) mengikuti jam setempat. Cron & panel admin tidak punya usaha aktif, jadi tetap memakai APP_TIMEZONE.
 * Kolom DATETIME sengaja tidak bergeser: isinya jam yang diketik orang (reservasi, jadwal kirim).
 */
final class TimeZone
{
    public const LABELS = ['Asia/Jakarta' => 'WIB', 'Asia/Makassar' => 'WITA', 'Asia/Jayapura' => 'WIT'];

    /** Pilihan di Pengaturan. */
    public const OPTIONS = [
        'Asia/Jakarta'  => 'WIB: Jawa, Sumatera, Kalimantan Barat & Tengah',
        'Asia/Makassar' => 'WITA: Bali, Nusa Tenggara, Sulawesi, Kalimantan Selatan, Timur & Utara',
        'Asia/Jayapura' => 'WIT: Maluku, Papua',
    ];

    /** Zona waktu aplikasi (APP_TIMEZONE), dipakai usaha yang belum memilih. */
    public static function home(): string
    {
        return config('app.home_timezone') ?? config('app.timezone');
    }

    /** Zona waktu dari browser (Intl) ke pilihan kita. Bukan zona Indonesia = tidak ditebak. */
    public static function fromBrowser(?string $name): ?string
    {
        return match ($name) {
            'Asia/Jakarta', 'Asia/Pontianak'       => 'Asia/Jakarta',
            'Asia/Makassar', 'Asia/Ujung_Pandang'  => 'Asia/Makassar',
            'Asia/Jayapura'                        => 'Asia/Jayapura',
            default                                => null,
        };
    }

    /**
     * Pakai zona waktu ini mulai sekarang; null = kembali ke zona waktu aplikasi.
     *
     * @return bool  true = zonanya berganti. Model yang sudah dibaca dari database masih memuat jam lama, jadi harus dibaca ulang.
     */
    public static function apply(?string $zone): bool
    {
        $home = self::home();
        $zone = isset(self::LABELS[$zone]) ? $zone : $home;
        if ($zone === config('app.timezone')) {
            return false;
        }

        // Disimpan di config, bukan properti statis: ikut kembali seperti semula di setiap request & tes
        config(['app.home_timezone' => $home, 'app.timezone' => $zone]);
        date_default_timezone_set($zone);
        self::shiftDatabase($home, $zone);

        return true;
    }

    private static function shiftDatabase(string $home, string $zone): void
    {
        $db = DB::connection();
        if (! in_array($db->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $setting = 'database.connections.'.$db->getName().'.timezone';
        // Selama ini jam WIB disimpan apa adanya di koneksi server, apa pun zona servernya. Yang ditambahkan hanya selisih kedua zona.
        // Ditulis sebagai selisih jam (+08:00) karena nama zona hanya dikenal MySQL kalau tabel zonanya diisi.
        $clock = config('app.home_clock') ?? (array) $db->selectOne('SELECT @@session.time_zone AS name, TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), NOW()) AS minutes') + ['setting' => config($setting)];
        $minutes = (int) $clock['minutes'] + now($zone)->utcOffset() - now($home)->utcOffset();
        $name = $zone === $home ? $clock['name'] : sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);

        // Pengaturan koneksi ikut diganti supaya tetap berlaku kalau koneksinya putus lalu tersambung lagi
        config(['app.home_clock' => $clock, $setting => $zone === $home ? $clock['setting'] : $name]);
        $db->statement('SET time_zone = ?', [$name]);
    }
}

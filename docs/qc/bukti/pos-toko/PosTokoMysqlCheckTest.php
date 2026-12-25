<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Services\ShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * QC kasir toko — cek khusus MySQL/MariaDB (temuan "jam buka shift tertimpa saat tutup").
 *
 * BEDA dari file Probe lain: di sini LULUS = aman, GAGAL = bug nyata.
 * Di SQLite test ini selalu lulus. Yang perlu dilihat adalah hasilnya di MySQL 5.7 / MariaDB lama:
 * kolom `cashier_shifts.opened_at` dibuat `timestamp NOT NULL` tanpa default, dan pada server dengan
 * `explicit_defaults_for_timestamp = OFF` kolom TIMESTAMP pertama seperti itu otomatis menjadi
 * `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` — jadi ikut berubah saat baris di-UPDATE (tutup shift).
 */
class PosTokoMysqlCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_jam_buka_shift_tidak_berubah_saat_shift_ditutup(): void
    {
        [$user] = $this->makeUserWithTenant('kasir');
        $service = app(ShiftService::class);

        Carbon::setTestNow('2026-12-01 08:00:00');
        $shift = $service->open($user, 100000);

        Carbon::setTestNow('2026-12-01 12:00:00');
        $service->close($shift, 100000);

        $row = DB::table('cashier_shifts')->where('id', $shift->id)->first();
        fwrite(STDERR, "\n[opened_at] driver = ".DB::getDriverName()." | opened_at di DB = {$row->opened_at} | closed_at = {$row->closed_at}\n");
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $ddl = (array) DB::selectOne('SHOW CREATE TABLE cashier_shifts');
            preg_match('/`opened_at`[^\n]*/', (string) end($ddl), $m);
            fwrite(STDERR, '[opened_at] definisi kolom = '.($m[0] ?? '?')."\n");
        }

        $this->assertSame('2026-12-01 08:00:00', CashierShift::find($shift->id)->opened_at->format('Y-m-d H:i:s'),
            'opened_at berubah saat shift ditutup (ON UPDATE CURRENT_TIMESTAMP)');
    }
}

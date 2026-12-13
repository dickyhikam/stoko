<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\BusinessType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Daftar biaya usaha (sewa, gaji, listrik, …) yang berlaku mulai satu bulan, untuk Analisa usaha.
 * Biaya diubah di bulan ini → bulan sebelumnya tetap memakai angka lamanya.
 */
class BusinessCost extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'month', 'items'];

    protected $casts = ['items' => 'array'];

    /** Seberapa sering biaya dibayar. "Per hari buka" hanya dihitung di hari yang ada penjualannya. */
    public const PERIODS = [
        'month' => 'per bulan',
        'year'  => 'per tahun',
        'week'  => 'per minggu',
        'day'   => 'per hari buka',
        'once'  => 'sekali saja',
    ];

    /** Biaya yang sudah disediakan di form. @return array<string, string> */
    public static function presets(): array
    {
        return array_filter([
            'rent'      => 'Sewa tempat',
            'salary'    => 'Gaji karyawan',
            'utilities' => 'Listrik & air',
            'gas'       => BusinessType::isFnb() ? 'Gas LPG' : null,
            'internet'  => 'Internet & pulsa',
        ]);
    }

    /**
     * Biaya untuk satu bulan dari semua daftar yang pernah disimpan. Bulan sebelum daftar pertama memakai daftar pertama.
     * Biaya "sekali saja" hanya milik bulan tempat ia dicatat.
     *
     * @param  Collection<string, BusinessCost>  $lists  kunci = bulan (2026-12)
     * @return list<array{kind:string, name:string, amount:int, period:string}>|null  null = belum pernah diisi
     */
    public static function pick(Collection $lists, string $month): ?array
    {
        if ($lists->isEmpty()) {
            return null;
        }
        $lists = $lists->sortKeys();
        $key = $lists->keys()->filter(fn ($m) => $m <= $month)->last() ?? $lists->keys()->first();

        return collect($lists[$key]->items)->reject(fn ($i) => $key !== $month && $i['period'] === 'once')->values()->all();
    }

    /** Biaya untuk satu bulan penuh. @param  float  $openDays  perkiraan hari buka dalam bulan itu */
    public static function monthly(array $item, int $daysInMonth, float $openDays): float
    {
        return $item['amount'] * match ($item['period']) {
            'day'   => $openDays,
            'week'  => $daysInMonth / 7,
            'year'  => 1 / 12,
            default => 1,
        };
    }
}

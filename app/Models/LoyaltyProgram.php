<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** Aturan poin member satu usaha. */
class LoyaltyProgram extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'is_active', 'earn_per', 'point_value', 'min_redeem'];

    protected $attributes = [
        'is_active'   => false,
        'earn_per'    => 10000,
        'point_value' => 100,
        'min_redeem'  => 10,
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'earn_per'    => 'integer',
        'point_value' => 'integer',
        'min_redeem'  => 'integer',
    ];

    /** Program usaha aktif (dibuat nonaktif kalau belum ada). */
    public static function current(): self
    {
        return self::first() ?? self::create([]);
    }

    /** Program yang sedang berjalan, null kalau poin dimatikan. */
    public static function active(): ?self
    {
        $p = self::first();

        return $p?->is_active ? $p : null;
    }

    public function pointsFor(int $total): int
    {
        return $this->earn_per > 0 ? intdiv(max(0, $total), $this->earn_per) : 0;
    }
}

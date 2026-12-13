<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pengaturan harga satu kanal ojol untuk satu warung. */
class SalesChannel extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_channels';

    protected $fillable = ['tenant_id', 'code', 'is_active', 'markup_percent', 'commission_percent', 'round_to'];

    protected $attributes = [
        'is_active'      => false,
        'markup_percent' => 0,
        'commission_percent' => 20,   // potongan aplikasi ojol, dipakai Analisa usaha
        'round_to'       => 500,
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'markup_percent' => 'integer',
        'commission_percent' => 'integer',
        'round_to'       => 'integer',
    ];

    /** Kanal yang didukung (kode tersimpan di sales.channel & sales.payment_method). */
    public const CODES = [
        'gofood'     => 'GoFood',
        'grabfood'   => 'GrabFood',
        'shopeefood' => 'ShopeeFood',
    ];

    public const ROUNDING = [100, 500, 1000];

    public static function label(?string $code): ?string
    {
        return $code ? (self::CODES[$code] ?? ucfirst($code)) : null;
    }

    /** Semua kanal untuk warung aktif, dibuat (nonaktif) kalau belum ada. */
    public static function forTenant(): \Illuminate\Support\Collection
    {
        $existing = self::all()->keyBy('code');

        return collect(self::CODES)->map(fn ($name, $code) => $existing[$code] ?? self::create(['code' => $code]));
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function getNameAttribute(): string
    {
        return self::label($this->code);
    }

    /**
     * Harga dasar + kenaikan persen, dibulatkan ke atas ke kelipatan round_to.
     * Rumus yang sama dipakai di browser (fnb-cart.js) untuk tampilan.
     */
    public function markup(int $price): int
    {
        if ($price <= 0) {
            return 0;
        }
        $raw = intdiv($price * (100 + $this->markup_percent) + 99, 100);
        $step = max(1, $this->round_to);

        return intdiv($raw + $step - 1, $step) * $step;
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Meja warung. QR di meja membuka halaman pesan mandiri (self-order). */
class DiningTable extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_dining_tables';

    protected $fillable = ['tenant_id', 'name', 'area', 'seats', 'shape', 'pos_x', 'pos_y', 'qr_token', 'is_active', 'sort_order'];

    protected $attributes = [
        'is_active' => true,
        'area'      => 'Utama',
        'seats'     => 4,
        'shape'     => 'square',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'seats'     => 'integer',
        'pos_x'     => 'integer',
        'pos_y'     => 'integer',
    ];

    public const SHAPES = ['square' => 'Persegi', 'rect' => 'Panjang', 'round' => 'Bulat'];

    /** Ukuran kanvas denah (satuan logis; tampilan menskalakan sesuai lebar layar). */
    public const CANVAS_W = 1000;
    public const CANVAS_H = 640;

    protected static function booted(): void
    {
        static::creating(function (DiningTable $table) {
            $table->qr_token ??= self::newToken();
        });
    }

    public static function newToken(): string
    {
        return Str::lower(Str::random(24));
    }

    /** QR lama tidak bisa dipakai lagi (mis. stiker dicopot dan difoto orang). */
    public function regenerateToken(): void
    {
        $this->forceFill(['qr_token' => self::newToken()])->save();
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        // "Meja 2" sebelum "Meja 10": urut panjang nama dulu, baru nama
        return $q->orderBy('sort_order')->orderByRaw('LENGTH(name)')->orderBy('name');
    }

    public function orderUrl(): string
    {
        return route('self-order', $this->qr_token);
    }
}

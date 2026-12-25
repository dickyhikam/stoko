<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    use BelongsToTenant;

    public const MODE_GRID = 'grid';
    public const MODE_PRASMANAN = 'prasmanan';

    protected $fillable = ['tenant_id', 'name', 'display_mode'];

    protected $attributes = [
        'display_mode' => self::MODE_GRID,
    ];

    /** Aturan nama kategori: tidak boleh kembar di toko yang sama (besar kecil huruf dianggap sama). */
    public static function nameRules(?int $ignoreId = null): array
    {
        return ['required', 'string', 'min:2', 'max:60', function (string $attribute, mixed $value, \Closure $fail) use ($ignoreId) {
            $twin = self::query()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->pluck('name')
                ->contains(fn ($name) => mb_strtolower(trim($name)) === mb_strtolower(trim((string) $value)));
            if ($twin) {
                $fail('Kategori ini sudah ada.');
            }
        }];
    }

    public function isPrasmanan(): bool
    {
        return $this->display_mode === self::MODE_PRASMANAN;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}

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

    public function isPrasmanan(): bool
    {
        return $this->display_mode === self::MODE_PRASMANAN;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}

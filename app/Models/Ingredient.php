<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Bahan baku warung (tepung, ayam, minyak, ...). Stok & harga dalam satuan `unit`. */
class Ingredient extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredients';

    protected $fillable = ['tenant_id', 'name', 'unit', 'pack_size', 'pack_price', 'stock', 'storeroom_stock', 'min_stock'];

    protected $attributes = [
        'unit' => 'gram', 'pack_size' => 1, 'pack_price' => 0, 'stock' => 0, 'storeroom_stock' => 0, 'min_stock' => 0,
    ];

    protected $casts = [
        'pack_size' => 'integer', 'pack_price' => 'integer', 'stock' => 'integer', 'storeroom_stock' => 'integer', 'min_stock' => 'integer',
    ];

    public const UNITS = ['gram' => 'gram', 'ml' => 'ml', 'pcs' => 'pcs'];

    /** Harga per satuan (bisa pecahan, mis. Rp 14/gram). */
    public function unitCost(): float
    {
        return $this->pack_size > 0 ? $this->pack_price / $this->pack_size : 0.0;
    }

    /** Stok dapur (`stock`) + gudang. Kalau gudang tidak dipakai, gudang selalu 0. */
    public function totalStock(): int
    {
        return $this->stock + $this->storeroom_stock;
    }

    public function isLow(): bool
    {
        return $this->min_stock > 0 && $this->totalStock() <= $this->min_stock;
    }

    public function scopeLow(Builder $q): Builder
    {
        return $q->where('min_stock', '>', 0)->whereRaw('stock + storeroom_stock <= min_stock');
    }

    public function recipeItems(): HasMany
    {
        return $this->hasMany(RecipeItem::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(IngredientMovement::class);
    }
}

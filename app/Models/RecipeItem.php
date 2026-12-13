<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris resep: 1 porsi menu memakai sekian satuan bahan (`quantity`). Ikut tenant lewat produk.
 * `measure` + `measure_qty` = cara pemilik menulisnya ("2 sdm"); null = langsung dalam satuan bahan.
 * `takeaway_only` = kemasan yang hanya dipakai saat pesanan dibungkus.
 */
class RecipeItem extends Model
{
    protected $table = 'fnb_recipe_items';

    protected $fillable = ['product_id', 'ingredient_id', 'quantity', 'measure', 'measure_qty', 'takeaway_only'];

    protected $casts = ['quantity' => 'integer', 'measure_qty' => 'float', 'takeaway_only' => 'boolean'];

    /** "Gula pasir 2 sdm", "Teh celup 1 pcs", "Cup plastik 1 pcs (bungkus)". */
    public function label(): string
    {
        $qty = $this->measure ? $this->measure_qty : $this->quantity;
        $qty = number_format($qty, fmod($qty, 1) ? 2 : 0, ',', '.');

        return $this->ingredient?->name.' '.(str_contains($qty, ',') ? rtrim($qty, '0') : $qty).' '.($this->measure ?: $this->ingredient?->unit).($this->takeaway_only ? ' (bungkus)' : '');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}

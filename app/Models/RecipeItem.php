<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris resep: 1 porsi menu memakai sekian satuan bahan. Ikut tenant lewat produk. */
class RecipeItem extends Model
{
    protected $table = 'fnb_recipe_items';

    protected $fillable = ['product_id', 'ingredient_id', 'quantity'];

    protected $casts = ['quantity' => 'integer'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}

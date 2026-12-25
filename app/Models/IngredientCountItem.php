<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngredientCountItem extends Model
{
    protected $table = 'fnb_ingredient_count_items';

    protected $fillable = ['count_id', 'ingredient_id', 'expected', 'counted', 'used_today', 'unit_cost'];

    protected $casts = ['expected' => 'integer', 'counted' => 'integer', 'used_today' => 'integer', 'unit_cost' => 'float'];

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();   // riwayat tetap bernama walau bahannya dihapus
    }

    /** Selisih fisik − sistem (negatif = susut/terbuang). */
    public function difference(): int
    {
        return $this->counted - $this->expected;
    }

    public function value(): int
    {
        return (int) round($this->difference() * $this->unit_cost);
    }
}

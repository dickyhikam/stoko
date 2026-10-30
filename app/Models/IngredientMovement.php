<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngredientMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredient_movements';

    protected $fillable = ['tenant_id', 'ingredient_id', 'type', 'location', 'quantity', 'note', 'sale_id', 'user_id'];

    public const TYPES = ['in' => 'Masuk', 'out' => 'Terpakai', 'adjust' => 'Penyesuaian'];

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

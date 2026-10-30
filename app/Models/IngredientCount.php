<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Hitung sisa bahan di dapur (biasanya saat tutup): stok sistem vs hitungan fisik. */
class IngredientCount extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredient_counts';

    protected $fillable = ['tenant_id', 'user_id', 'note', 'loss_value'];

    protected $casts = ['loss_value' => 'integer'];

    public function items(): HasMany
    {
        return $this->hasMany(IngredientCountItem::class, 'count_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

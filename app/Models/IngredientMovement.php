<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IngredientMovement extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredient_movements';

    protected $fillable = ['tenant_id', 'ingredient_id', 'type', 'location', 'quantity', 'exact_quantity', 'note', 'sale_id', 'user_id'];

    // quantity = yang mengubah stok (bulat); exact_quantity = pemakaian sebenarnya kalau resepnya pecahan
    protected $casts = ['exact_quantity' => 'float'];

    public const TYPES = ['in' => 'Masuk', 'out' => 'Terpakai', 'adjust' => 'Penyesuaian', 'transfer' => 'Pindah'];

    /** SQL: pemakaian sebenarnya. */
    public const EXACT = 'COALESCE(exact_quantity, quantity)';

    public function amount(): float
    {
        return $this->exact_quantity ?? (float) $this->quantity;
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();   // riwayat tetap bernama walau bahannya dihapus
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class StockMovement extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = [
        'tenant_id', 'product_id', 'type', 'quantity', 'stock_after', 'note', 'reference_id', 'user_id',
    ];

    protected $casts = ['created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function ($model) {
            $model->created_at ??= now();
            // Siapa yang mengubah stok; null yang ditulis sendiri dibiarkan (pesanan dari meja: tidak ada kasirnya)
            if (! array_key_exists('user_id', $model->getAttributes())) {
                $model->user_id = Auth::id();
            }
        });
    }

    /**
     * Baris "Set" lama (sebelum ada stock_after): quantity-nya stok baru, bukan selisih. Opname selalu punya reference_id.
     * Jenis adjust lainnya: quantity = selisih bertanda, stock_after = stok sesudahnya.
     */
    public function isOldSet(): bool
    {
        return $this->type === 'adjust' && $this->stock_after === null && $this->reference_id === null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

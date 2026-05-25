<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'category_id', 'sku', 'barcode', 'name', 'unit',
        'purchase_price', 'selling_price', 'stock', 'min_stock',
        'has_expiry', 'expiry_date', 'is_active',
    ];

    protected $casts = [
        'has_expiry' => 'boolean',
        'is_active'  => 'boolean',
        'expiry_date'=> 'date',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeLowStock(Builder $q): Builder
    {
        return $q->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0);
    }

    public function scopeOutOfStock(Builder $q): Builder
    {
        return $q->where('stock', '<=', 0);
    }

    public function scopeExpiringSoon(Builder $q, int $days = 30): Builder
    {
        return $q->where('has_expiry', true)
            ->whereNotNull('expiry_date')
            ->whereBetween('expiry_date', [now()->toDateString(), now()->addDays($days)->toDateString()]);
    }

    public function getStockStatusAttribute(): string
    {
        if ($this->stock <= 0) return 'habis';
        if ($this->stock <= $this->min_stock) return 'menipis';
        return 'aman';
    }
}

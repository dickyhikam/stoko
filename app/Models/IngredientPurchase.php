<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu kali belanja bahan warung (di pasar/toko atau dari supplier). */
class IngredientPurchase extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_ingredient_purchases';

    protected $fillable = [
        'tenant_id', 'purchased_on', 'source', 'status', 'supplier_id', 'place', 'note', 'total', 'user_id',
        'to_storeroom', 'ordered_at', 'received_at', 'voided_at',
    ];

    protected $casts = [
        'purchased_on' => 'date',
        'voided_at'    => 'datetime',
        'ordered_at'   => 'datetime',
        'received_at'  => 'datetime',
        'to_storeroom' => 'boolean',
        'total'        => 'integer',
    ];

    public const SOURCES = ['pasar' => 'Pasar / toko', 'supplier' => 'Supplier'];

    /** Alur supplier: permintaan (dari dapur) → dipesan → diterima & dicek. Belanja pasar langsung diterima. */
    public const STATUSES = ['requested' => 'Permintaan', 'ordered' => 'Dipesan', 'received' => 'Diterima'];

    /** Yang sudah dihapus dari daftar tetap terbaca di sini. */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function isPending(): bool
    {
        return ! $this->isVoid() && $this->status !== 'received';
    }

    public function items(): HasMany
    {
        return $this->hasMany(IngredientPurchaseItem::class, 'purchase_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->whereNull('voided_at');
    }
}

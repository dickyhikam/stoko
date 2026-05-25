<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'invoice_number', 'user_id', 'customer_id',
        'subtotal_amount', 'discount_amount', 'discount_note',
        'total_amount', 'paid_amount', 'change_amount', 'payment_method',
        'debt_amount', 'is_paid_off',
    ];

    protected $casts = [
        'is_paid_off' => 'boolean',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function getProfitAttribute(): int
    {
        return (int) $this->items->sum(fn($i) => ($i->selling_price - $i->purchase_price) * $i->quantity);
    }
}

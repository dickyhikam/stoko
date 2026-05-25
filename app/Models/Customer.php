<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'phone', 'note', 'debt_balance'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** Hitung ulang saldo hutang dari sales yang belum lunas. */
    public function recalculateDebtBalance(): void
    {
        $debt = (int) $this->sales()->where('is_paid_off', false)->sum('debt_amount');
        $this->forceFill(['debt_balance' => $debt])->save();
    }
}

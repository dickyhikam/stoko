<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'phone', 'note', 'debt_balance', 'points'];

    protected $casts = ['points' => 'integer'];

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function pointLogs(): HasMany
    {
        return $this->hasMany(CustomerPointLog::class)->latest('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    /** Hitung ulang saldo hutang dari sales yang belum lunas. */
    public function recalculateDebtBalance(): void
    {
        // Transaksi void tidak lagi menjadi hutang
        $debt = (int) $this->sales()->completed()->where('is_paid_off', false)->sum('debt_amount');
        $this->forceFill(['debt_balance' => $debt])->save();
    }
}

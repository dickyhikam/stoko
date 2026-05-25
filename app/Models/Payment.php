<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'order_id', 'plan', 'amount',
        'status', 'gateway', 'snap_token', 'paid_at',
    ];

    protected $casts = [
        'paid_at' => 'datetime',
    ];
}

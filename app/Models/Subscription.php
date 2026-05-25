<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'plan_name', 'status', 'started_at', 'expired_at'];

    protected $casts = [
        'started_at' => 'datetime',
        'expired_at' => 'datetime',
    ];
}

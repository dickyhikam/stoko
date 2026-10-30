<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'name', 'phone', 'address', 'latitude', 'longitude', 'note'];

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }
}

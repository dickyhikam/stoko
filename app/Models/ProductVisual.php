<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu sidik jari visual barang (lihat App\Services\VisualMatcher). */
class ProductVisual extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'product_id', 'dim', 'vector', 'source'];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

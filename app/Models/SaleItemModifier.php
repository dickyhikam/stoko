<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Snapshot modifier yang dipilih di satu baris penjualan. */
class SaleItemModifier extends Model
{
    public $timestamps = false;

    protected $fillable = ['sale_item_id', 'modifier_id', 'name', 'price', 'quantity'];

    protected $casts = [
        'price'    => 'integer',
        'quantity' => 'integer',
    ];

    public function saleItem(): BelongsTo
    {
        return $this->belongsTo(SaleItem::class);
    }
}

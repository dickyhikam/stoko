<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Harga pas satu menu di satu kanal ojol. Tidak punya tenant_id sendiri:
 * ikut tenant lewat produk (pola sama dengan sale_items), jadi selalu diakses lewat Product.
 */
class ProductChannelPrice extends Model
{
    protected $table = 'fnb_product_channel_prices';

    protected $fillable = ['product_id', 'channel', 'price'];

    protected $casts = [
        'price' => 'integer',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}

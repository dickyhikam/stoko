<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu baris belanja: N kemasan × isi per kemasan × harga per kemasan. */
class IngredientPurchaseItem extends Model
{
    protected $table = 'fnb_ingredient_purchase_items';

    protected $fillable = ['purchase_id', 'ingredient_id', 'ordered_packs', 'packs', 'pack_size', 'pack_price', 'prev_pack_size', 'prev_pack_price', 'subtotal', 'received_note'];

    protected $casts = [
        'ordered_packs' => 'integer', 'packs' => 'integer', 'pack_size' => 'integer', 'pack_price' => 'integer', 'prev_pack_size' => 'integer', 'prev_pack_price' => 'integer', 'subtotal' => 'integer',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(IngredientPurchase::class, 'purchase_id');
    }

    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class)->withTrashed();   // riwayat tetap bernama walau bahannya dihapus
    }

    /** Jumlah yang masuk stok, dalam satuan bahan. */
    public function quantity(): int
    {
        return $this->packs * $this->pack_size;
    }

    /** Harga per satuan bahan (mis. Rp 35/gram). */
    public function unitCost(): float
    {
        return $this->pack_size > 0 ? $this->pack_price / $this->pack_size : 0.0;
    }
}

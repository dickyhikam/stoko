<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat poin pelanggan. Ikut tenant lewat customer (selalu diakses lewat Customer). */
class CustomerPointLog extends Model
{
    protected $fillable = ['customer_id', 'sale_id', 'points', 'type', 'note'];

    public const TYPES = [
        'earn'    => 'Dapat poin',
        'redeem'  => 'Tukar poin',
        'reverse' => 'Dibatalkan',
        'adjust'  => 'Penyesuaian',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }
}

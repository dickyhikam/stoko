<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sale extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'invoice_number', 'client_uuid', 'user_id', 'customer_id',
        'subtotal_amount', 'discount_amount', 'discount_note',
        'total_amount', 'paid_amount', 'change_amount', 'payment_method',
        'debt_amount', 'is_paid_off', 'paid_at', 'paid_by', 'points_earned', 'points_redeemed',
        'order_type', 'customer_label', 'dining_table_id', 'source', 'channel', 'fulfillment_status',
        'status', 'void_reason', 'voided_by', 'voided_at',
        'order_note', 'delivery_at', 'delivery_status', 'delivery_status_at',
    ];

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_VOID = 'void';
    // Pesanan sudah dicatat tapi belum dibayar (bayar nanti / pesan dari meja). Tidak dihitung di laporan.
    public const STATUS_OPEN = 'open';

    public const SOURCE_CASHIER = 'cashier';
    public const SOURCE_SELF_ORDER = 'self_order';

    /** Urutan status di papan pesanan dapur. */
    public const FULFILLMENT = [
        'waiting'   => 'Menunggu',
        'preparing' => 'Dimasak',
        'ready'     => 'Siap diantar',
        'served'    => 'Selesai',
    ];

    /** Status pengiriman (terpisah dari papan dapur). Terisi hanya kalau transaksi punya jadwal kirim. */
    public const DELIVERY = [
        'preparing' => 'Disiapkan',
        'ready'     => 'Siap dikirim',
        'shipped'   => 'Dikirim',
        'delivered' => 'Terkirim',
    ];

    public const ORDER_TYPES = [
        'dine_in'  => 'Makan di sini',
        'takeaway' => 'Bungkus',
    ];

    protected $attributes = [
        'status' => self::STATUS_COMPLETED,
        'source' => self::SOURCE_CASHIER,
    ];

    protected $casts = [
        'is_paid_off' => 'boolean',
        'voided_at'   => 'datetime',
        'paid_at'     => 'datetime',
        'delivery_at' => 'datetime',
        'delivery_status_at' => 'datetime',
    ];

    /** Transaksi yang dihitung di laporan (bukan void). */
    public function scopeCompleted(Builder $q): Builder
    {
        return $q->where($q->getModel()->getTable().'.status', self::STATUS_COMPLETED);
    }

    /** Tagihan yang belum dibayar. */
    public function scopeOpen(Builder $q): Builder
    {
        return $q->where($q->getModel()->getTable().'.status', self::STATUS_OPEN);
    }

    /** Pesanan yang masih harus disiapkan dapur. */
    public function scopeInKitchen(Builder $q): Builder
    {
        return $q->whereIn('fulfillment_status', ['waiting', 'preparing', 'ready'])
            ->where($q->getModel()->getTable().'.status', '!=', self::STATUS_VOID);
    }

    /** "Makan di sini" / "Bungkus", atau nama kanal ojol (GoFood, ...). */
    public function orderLabel(): ?string
    {
        return SalesChannel::label($this->channel) ?? (self::ORDER_TYPES[$this->order_type] ?? null);
    }

    /** Label metode bayar untuk tampilan (termasuk kanal ojol). */
    public static function paymentLabel(?string $method): string
    {
        return match ($method) {
            'tunai'  => 'Tunai',
            'qris'     => 'QRIS',
            'transfer' => 'Transfer',
            'kartu'    => 'Kartu',
            'hutang' => 'Hutang',
            'belum'  => 'Belum bayar',
            default  => SalesChannel::label($method) ?? '-',
        };
    }

    public function deliveryLabel(): ?string
    {
        return $this->delivery_at ? (self::DELIVERY[$this->delivery_status] ?? null) : null;
    }

    public function isVoid(): bool
    {
        return $this->status === self::STATUS_VOID;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function isSelfOrder(): bool
    {
        return $this->source === self::SOURCE_SELF_ORDER;
    }

    /** Status dapur berikutnya (null = sudah selesai / bukan pesanan dapur). */
    public function nextFulfillment(): ?string
    {
        $keys = array_keys(self::FULFILLMENT);
        $i = array_search($this->fulfillment_status, $keys, true);

        return $i === false ? null : ($keys[$i + 1] ?? null);
    }

    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class);
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function getProfitAttribute(): int
    {
        return (int) $this->items->sum(fn($i) => ($i->selling_price - $i->purchase_price) * $i->quantity);
    }
}

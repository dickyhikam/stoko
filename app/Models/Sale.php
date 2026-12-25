<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Sale extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'invoice_number', 'client_uuid', 'user_id', 'customer_id',
        'subtotal_amount', 'discount_amount', 'discount_note',
        'total_amount', 'paid_amount', 'change_amount', 'payment_method',
        'debt_amount', 'is_paid_off', 'paid_at', 'paid_by', 'drawer_at', 'points_earned', 'points_redeemed',
        'order_type', 'customer_label', 'dining_table_id', 'source', 'channel', 'fulfillment_status',
        'status', 'void_reason', 'voided_by', 'voided_at', 'refund_cash', 'refund_shift_id',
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
        'drawer_at'   => 'datetime',
        'refund_cash' => 'integer',
        'delivery_at' => 'datetime',
        'delivery_status_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Laporan menghitung dari paid_at: transaksi selesai tidak boleh tanpa tanggal bayar
        static::saving(function (Sale $sale) {
            if ($sale->status === self::STATUS_COMPLETED && ! $sale->paid_at) {
                $sale->paid_at = $sale->created_at ?? now();
            }
        });
    }

    /** Transaksi yang dihitung di laporan (bukan void). */
    public function scopeCompleted(Builder $q): Builder
    {
        return $q->where($q->getModel()->getTable().'.status', self::STATUS_COMPLETED);
    }

    /**
     * Dibayar (atau dicatat hutang) dalam rentang ini. Semua angka laporan memakai ini, sama dengan Shift: tagihan "bayar nanti"
     * masuk ke hari dibayarnya, jadi angka hari yang sudah lewat tidak berubah belakangan.
     */
    public function scopePaidBetween(Builder $q, CarbonInterface $from, CarbonInterface $to): Builder
    {
        return $q->whereBetween($q->getModel()->getTable().'.paid_at', [$from, $to]);
    }

    /** Untuk daftar transaksi: ditambah yang belum pernah dibayar (tagihan terbuka, atau batal sebelum dibayar), menurut tanggal pesannya. */
    public function scopeListedBetween(Builder $q, CarbonInterface $from, CarbonInterface $to): Builder
    {
        $table = $q->getModel()->getTable();

        return $q->where(fn ($w) => $w->paidBetween($from, $to)
            ->orWhere(fn ($o) => $o->whereNull($table.'.paid_at')->whereBetween($table.'.created_at', [$from, $to])));
    }

    /** Waktu transaksi ini di laporan. */
    public function reportedAt(): ?Carbon
    {
        return $this->paid_at ?? $this->created_at;
    }

    /** Kapan lunasnya: hutang yang dilunasi belakangan memakai tanggal pembayaran terakhirnya, bukan tanggal jual. */
    public function settledAt(): ?Carbon
    {
        $last = $this->exists ? $this->payments()->max('created_at') : null;

        return $last ? Carbon::parse($last) : $this->reportedAt();
    }

    /** Masih ada sisa hutang yang harus dibayar pelanggan. */
    public function owes(): bool
    {
        return (int) $this->debt_amount > 0 && ! $this->is_paid_off && ! $this->isVoid();
    }

    /** Dipesan di hari lain dari hari dibayarnya. */
    public function paidAnotherDay(): bool
    {
        return $this->paid_at !== null && ! $this->paid_at->isSameDay($this->created_at);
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

    /** Pesanan yang belum selesai tetap di Papan Pesanan selama ini sejak dipesan (atau sejak jadwal kirimnya). */
    public const BOARD_HOURS = 18;

    /** Sejak pesanan terakhirnya, meja dianggap masih terisi selama ini kalau pesanannya tidak ditandai selesai. */
    public const TABLE_HOURS = 3;

    /**
     * Masih tampil di Papan Pesanan. Bukan "dibuat hari ini": pesanan malam tidak boleh hilang saat ganti hari,
     * dan pesanan kirim untuk besok tetap ada sampai jadwalnya.
     */
    public function scopeOnBoard(Builder $q): Builder
    {
        $table = $q->getModel()->getTable();
        $since = now()->subHours(self::BOARD_HOURS);

        return $q->inKitchen()->where(fn ($w) => $w->where($table.'.created_at', '>=', $since)->orWhere($table.'.delivery_at', '>=', $since));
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

    /** Laci yang mengeluarkan uang kembalian pembatalan. */
    public function refundShift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'refund_shift_id');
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

    /**
     * Uang tunai yang diterima saat transaksi ini dibayar: dibayar − kembalian. Untuk hutang hanya uang mukanya;
     * pelunasannya menaikkan paid_amount, jadi dikurangkan (pakai withSum('payments', 'amount') kalau barisnya banyak).
     */
    public function cashAtCheckout(): int
    {
        if (! in_array($this->payment_method, ['tunai', 'hutang'], true)) {
            return 0;
        }

        return max(0, (int) $this->paid_amount - (int) $this->change_amount - (int) ($this->payments_sum_amount ?? $this->payments()->sum('amount')));
    }

    public function getProfitAttribute(): int
    {
        return (int) $this->items->sum(fn($i) => ($i->selling_price - $i->purchase_price) * $i->quantity);
    }
}

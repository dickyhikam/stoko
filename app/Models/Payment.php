<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'order_id', 'plan', 'voucher_id', 'amount', 'discount', 'normal_price', 'days',
        'status', 'gateway', 'snap_token', 'reference', 'redirect_url', 'payment_type', 'gateway_status', 'paid_at',
    ];

    protected $casts = [
        'paid_at'  => 'datetime',
        'amount'   => 'integer',
        'discount' => 'integer',
        'normal_price' => 'integer',
        'days'     => 'integer',
    ];

    /** Batas bayar halaman Midtrans Snap (dikirim sebagai `expiry` saat membuat transaksi). */
    public const EXPIRES_HOURS = 24;

    /** gateway_status tagihan yang tidak dibayar sampai waktunya habis (Midtrans, QiosPay). */
    private const TIMED_OUT = ['expire', 'expired'];

    /** gateway_status tagihan yang ditolak atau dibatalkan, bukan kedaluwarsa. */
    private const REFUSED = ['deny', 'cancel', 'failure', 'cancelled', 'canceled', 'failed'];

    /** gateway_status sesudah lunas: uangnya dikembalikan ke pembeli. Kolom status tetap "paid", paketnya tidak dicabut otomatis. */
    public const REFUNDED = ['refund', 'chargeback', 'cancel'];
    public const PARTLY_REFUNDED = ['partial_refund', 'partial_chargeback'];

    protected static function booted(): void
    {
        // Dicatat di setiap tagihan supaya harga perkenalan tetap dikenali setelah promonya diubah / dihapus
        static::creating(function (Payment $payment) {
            $payment->normal_price ??= \App\Support\PlanLimits::pricing((string) $payment->plan)['normal'] ?: null;
        });
    }

    /** Nama gateway untuk ditampilkan ke pemilik. */
    public function gatewayName(): string
    {
        return match ($this->gateway) {
            'qiospay' => 'QiosPay',
            'duitku'  => 'Duitku',
            default   => 'Midtrans',
        };
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function expiresAt(): \Illuminate\Support\Carbon
    {
        return $this->created_at->copy()->addHours(self::EXPIRES_HOURS);
    }

    /** Masih menunggu dibayar dan belum lewat batas waktu. */
    public function isAwaitingPayment(): bool
    {
        return $this->status === 'pending' && $this->expiresAt()->isFuture();
    }

    /** Tidak dibayar sampai batas waktu (sudah ditutup, atau pending yang belum sempat disinkron). */
    public function isExpired(): bool
    {
        if ($this->status !== 'failed') {
            return $this->status === 'pending' && ! $this->expiresAt()->isFuture();
        }

        return in_array($this->gateway_status, self::TIMED_OUT, true)
            || (! in_array($this->gateway_status, self::REFUSED, true) && ! $this->expiresAt()->isFuture());
    }

    public function isRefunded(): bool
    {
        return $this->status === 'paid' && in_array($this->gateway_status, [...self::REFUNDED, ...self::PARTLY_REFUNDED], true);
    }

    /** Sama dengan isRefunded(), sebagai query. */
    public function scopeRefunded(Builder $q): Builder
    {
        return $q->where('status', 'paid')->whereIn('gateway_status', [...self::REFUNDED, ...self::PARTLY_REFUNDED]);
    }

    /** Lunas dan uangnya tidak dikembalikan seluruhnya. */
    public function scopeReceived(Builder $q): Builder
    {
        return $q->where('status', 'paid')
            ->where(fn ($w) => $w->whereNull('gateway_status')->orWhereNotIn('gateway_status', self::REFUNDED));
    }

    /** Gateway menolak atau tidak menjawab saat tagihannya dibuat, jadi tidak pernah punya halaman bayar. */
    public function scopeNeverOpened(Builder $q): Builder
    {
        return $q->where('status', 'failed')->whereNull('redirect_url')->whereIn('gateway', ['qiospay', 'duitku', 'midtrans']);
    }

    /** Kebalikan neverOpened(): yang pantas tampil di riwayat pemilik. */
    public function scopeOpened(Builder $q): Builder
    {
        return $q->where(fn ($w) => $w->where('status', '!=', 'failed')->orWhereNotNull('redirect_url')
            ->orWhereNotIn('gateway', ['qiospay', 'duitku', 'midtrans']));
    }
}

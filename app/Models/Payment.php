<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'order_id', 'plan', 'voucher_id', 'amount', 'discount', 'days',
        'status', 'gateway', 'snap_token', 'reference', 'redirect_url', 'payment_type', 'gateway_status', 'paid_at',
    ];

    protected $casts = [
        'paid_at'  => 'datetime',
        'amount'   => 'integer',
        'discount' => 'integer',
        'days'     => 'integer',
    ];

    /** Batas bayar halaman Midtrans Snap (dikirim sebagai `expiry` saat membuat transaksi). */
    public const EXPIRES_HOURS = 24;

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
        return ($this->status === 'pending' && ! $this->expiresAt()->isFuture())
            || ($this->status === 'failed' && ($this->gateway_status === 'expire' || ! $this->expiresAt()->isFuture()));
    }
}

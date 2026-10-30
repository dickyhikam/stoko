<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Kode voucher langganan (milik situs, bukan milik toko). Dikelola Super Admin. */
class Voucher extends Model
{
    public const TYPES = [
        'percent'   => 'Potongan persen',
        'amount'    => 'Potongan rupiah',
        'free_days' => 'Gratis langganan',
    ];

    /** Sama dengan default kolom, supaya model yang baru dibuat langsung benar tanpa refresh. */
    protected $attributes = ['is_active' => true, 'new_only' => false];

    protected $fillable = [
        'code', 'type', 'value', 'plan', 'max_uses', 'new_only', 'email',
        'starts_at', 'ends_at', 'is_active', 'note',
    ];

    protected $casts = [
        'value'     => 'integer',
        'max_uses'  => 'integer',
        'new_only'  => 'boolean',
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at'   => 'datetime',
    ];

    /** Kode disimpan & dicari dalam huruf besar tanpa spasi. */
    public static function normalize(?string $code): string
    {
        return Str::upper(preg_replace('/\s+/', '', (string) $code));
    }

    public static function findByCode(?string $code): ?self
    {
        $code = self::normalize($code);

        return $code === '' ? null : self::where('code', $code)->first();
    }

    /** Kode acak tanpa huruf/angka yang mudah tertukar (O/0, I/1). */
    public static function generateCode(string $prefix = 'TSB'): string
    {
        do {
            $code = $prefix.'-'.collect(range(1, 6))->map(fn () => '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)])->join('');
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** Pembayaran yang memakai voucher ini (lintas toko). */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->withoutGlobalScope('tenant');
    }

    /** Pemakaian = pembayaran lunas. Order yang belum dibayar tidak menghabiskan kuota. */
    public function redemptions(): HasMany
    {
        return $this->payments()->where('status', 'paid');
    }

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function isFreeDays(): bool
    {
        return $this->type === 'free_days';
    }

    /**
     * Hitungan voucher untuk harga paket ini.
     *
     * @return array{discount:int, amount:int, days:int}
     */
    public function quote(int $price): array
    {
        if ($this->isFreeDays()) {
            return ['discount' => 0, 'amount' => 0, 'days' => max(1, $this->value)];
        }
        $discount = $this->type === 'percent'
            ? (int) round($price * min(100, $this->value) / 100)
            : min($price, $this->value);

        return ['discount' => $discount, 'amount' => $price - $discount, 'days' => 30];
    }

    /** Ringkasan singkat: "Potongan 50%", "Potongan Rp 10.000", "Gratis 30 hari". */
    public function summary(): string
    {
        return match ($this->type) {
            'percent'   => 'Potongan '.$this->value.'%',
            'amount'    => 'Potongan Rp '.number_format($this->value, 0, ',', '.'),
            default     => 'Gratis '.$this->value.' hari',
        };
    }

    /**
     * Status untuk daftar admin.
     *
     * @return 'live'|'off'|'scheduled'|'ended'|'used_up'
     */
    public function state(?int $used = null): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->ends_at?->isPast() ?? false => 'ended',
            $this->starts_at?->isFuture() ?? false => 'scheduled',
            $this->max_uses !== null && ($used ?? $this->redemptions()->count()) >= $this->max_uses => 'used_up',
            default => 'live',
        };
    }
}

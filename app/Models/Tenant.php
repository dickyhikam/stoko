<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'logo_path', 'slug', 'business_type', 'owner_user_id', 'parent_id', 'phone', 'address', 'latitude', 'longitude', 'timezone', 'receipt_footer', 'receipt_settings', 'receipt_logo_path', 'qris_image_path', 'payment_settings', 'fnb_settings', 'startup_capital',
        'subscription_plan', 'subscription_status',
        'trial_ends_at', 'subscription_ends_at',
    ];

    public const SUSPENDED = 'suspended';

    protected $casts = [
        'trial_ends_at'        => 'datetime',
        'subscription_ends_at' => 'datetime',
        'lapsed_at'            => 'datetime',
        'reminders_checked_on' => 'date',
        'receipt_settings'     => 'array',
        'payment_settings'     => 'array',
        'fnb_settings'         => 'array',
        'startup_capital'      => 'integer',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /** Toko pusat dari cabang ini (null = toko ini pusat). */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'parent_id');
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Tenant::class, 'parent_id');
    }

    public function isBranch(): bool
    {
        return $this->parent_id !== null;
    }

    /** Id toko pusat dari grup usaha ini (pusat + semua cabangnya). */
    public function rootId(): int
    {
        return $this->parent_id ?? $this->id;
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_users')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Toko sedang trial? */
    public function isOnTrial(): bool
    {
        return $this->subscription_plan === 'trial';
    }

    /** Sisa hari trial. Null jika bukan trial. */
    public function trialDaysLeft(): ?int
    {
        if (! $this->isOnTrial() || ! $this->trial_ends_at) {
            return null;
        }
        return max(0, (int) now()->startOfDay()->diffInDays($this->trial_ends_at->startOfDay(), false));
    }

    /** Sisa hari paket berbayar yang masih jalan. Null untuk trial, Gratis, atau toko yang terkunci. */
    public function subscriptionDaysLeft(): ?int
    {
        if ($this->isOnTrial() || $this->isFree() || ! $this->subscription_ends_at || ! $this->isActive()) {
            return null;
        }
        return max(0, (int) now()->startOfDay()->diffInDays($this->subscription_ends_at->startOfDay(), false));
    }

    /** Paket $days hari yang dibayar sekarang berlaku sampai kapan. Disambung setelah sisa trial atau langganan yang masih jalan. */
    public function paidUntil(int $days = 30): \Illuminate\Support\Carbon
    {
        $from = collect([$this->isOnTrial() ? $this->trial_ends_at : null, $this->subscription_ends_at])
            ->filter(fn ($date) => $date?->isFuture())->max();

        return ($from ?? now())->copy()->addDays($days);
    }

    public function isFree(): bool
    {
        return $this->subscription_plan === \App\Support\PlanLimits::FREE;
    }

    /** Disuspend Super Admin: terkunci sampai diaktifkan lagi (tidak turun ke Gratis). */
    public function isSuspended(): bool
    {
        return $this->subscription_status === self::SUSPENDED;
    }

    /**
     * Hanya usaha pertama (pusat paling awal) milik owner yang boleh memakai Gratis.
     * Cabang & usaha tambahan tetap butuh paket berbayar, supaya trial tidak jadi celah
     * untuk membuka banyak toko gratis.
     */
    public function qualifiesForFree(): bool
    {
        return ! $this->parent_id && ! $this->isSuspended()
            && ! self::where('owner_user_id', $this->owner_user_id)->whereNull('parent_id')->where('id', '<', $this->id)->exists();
    }

    /** Trial / langganan berbayar sudah lewat tanggal berakhirnya (Gratis tidak pernah habis). */
    public function hasLapsed(): bool
    {
        if ($this->isSuspended() || $this->isFree()) {
            return false;
        }

        return $this->isOnTrial()
            ? (bool) $this->trial_ends_at?->isPast()
            : (bool) $this->subscription_ends_at?->isPast();
    }

    /**
     * Tindak lanjut masa aktif habis: usaha pertama turun ke Gratis, lainnya terkunci.
     * Bisa terjadi lewat cron atau saat toko dibuka; emailnya selalu dikirim cron dari penanda lapse_notice.
     *
     * @return 'free'|'expired'|null  null = tidak ada perubahan
     */
    public function lapse(): ?string
    {
        if (! $this->hasLapsed()) {
            return null;
        }
        if ($this->qualifiesForFree()) {
            $this->forceFill([
                'subscription_plan'    => \App\Support\PlanLimits::FREE,
                'subscription_status'  => 'active',
                'subscription_ends_at' => null,
                'lapse_notice'         => 'free',
                'lapsed_at'            => now(),
            ])->save();

            return 'free';
        }
        if ($this->subscription_status === 'expired') {
            return null;
        }
        $this->forceFill(['subscription_status' => 'expired', 'lapse_notice' => 'expired', 'lapsed_at' => now()])->save();

        return 'expired';
    }

    /** Akses penuh ke aplikasi masih aktif? */
    public function isActive(): bool
    {
        if (in_array($this->subscription_status, ['expired', self::SUSPENDED], true)) return false;

        if ($this->isOnTrial()) {
            return ! $this->trial_ends_at || $this->trial_ends_at->isFuture();
        }

        if ($this->subscription_ends_at) {
            return $this->subscription_ends_at->isFuture();
        }

        return $this->subscription_status === 'active';
    }

    /** Sama dengan isActive(), sebagai query. */
    public function scopeWhereActive(Builder $q): Builder
    {
        return $q->whereNotIn('subscription_status', ['expired', self::SUSPENDED])->where(fn ($w) => $w
            ->where(fn ($t) => $t->where('subscription_plan', 'trial')
                ->where(fn ($d) => $d->whereNull('trial_ends_at')->orWhere('trial_ends_at', '>', now())))
            ->orWhere(fn ($p) => $p->where('subscription_plan', '!=', 'trial')
                ->where(fn ($d) => $d->where('subscription_ends_at', '>', now())
                    ->orWhere(fn ($n) => $n->whereNull('subscription_ends_at')->where('subscription_status', 'active')))));
    }

    /** Paket berbayar yang masih jalan. $paid: pernah membayar (true) / belum pernah, mis. toko demo & cabang baru (false). */
    public function scopeWhereOnPaidPlan(Builder $q, bool $paid): Builder
    {
        $payments = fn ($p) => $p->withoutGlobalScope('tenant')->where('status', 'paid')->where('amount', '>', 0);
        $q->whereActive()->whereNotIn('subscription_plan', ['trial', \App\Support\PlanLimits::FREE]);

        return $paid ? $q->whereHas('payments', $payments) : $q->whereDoesntHave('payments', $payments);
    }

    /** Uangnya sudah dikembalikan, tetapi masa paket yang dibelinya belum lewat dan tokonya masih aktif. */
    public function scopeWhereRefunded(Builder $q): Builder
    {
        $ids = Payment::withoutGlobalScope('tenant')->refunded()->get(['tenant_id', 'paid_at', 'days'])
            ->filter(fn (Payment $p) => $p->paid_at?->copy()->addDays($p->days ?: 30)->isFuture())->pluck('tenant_id');

        return $q->whereActive()->whereNotIn('subscription_plan', ['trial', \App\Support\PlanLimits::FREE])->whereIn('id', $ids);
    }

    /** Trial yang masih jalan dan habis dalam 3 hari. */
    public function scopeWhereTrialEnding(Builder $q): Builder
    {
        return $q->whereActive()->where('subscription_plan', 'trial')->whereBetween('trial_ends_at', [now(), now()->addDays(3)]);
    }
}

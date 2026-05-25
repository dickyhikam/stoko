<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'owner_user_id', 'phone', 'address', 'receipt_footer',
        'subscription_plan', 'subscription_status',
        'trial_ends_at', 'subscription_ends_at',
    ];

    protected $casts = [
        'trial_ends_at'        => 'datetime',
        'subscription_ends_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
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

    /** Akses penuh ke aplikasi masih aktif? */
    public function isActive(): bool
    {
        if ($this->subscription_status === 'expired') return false;

        if ($this->isOnTrial()) {
            return ! $this->trial_ends_at || $this->trial_ends_at->isFuture();
        }

        if ($this->subscription_ends_at) {
            return $this->subscription_ends_at->isFuture();
        }

        return $this->subscription_status === 'active';
    }
}

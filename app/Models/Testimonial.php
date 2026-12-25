<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Testimoni landing page. Bisa ditulis admin, diisi pelanggan sendiri lewat link undangan,
 * atau dikirim pemilik dari pengingat penilaian di aplikasi (status pending → admin menyetujui
 * sebelum tampil). Penilaian tanpa izin tampil (publishable = false) hanya jadi masukan.
 */
class Testimonial extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';
    /** Masukan yang tidak boleh tampil di situs dan sudah dibaca tim. */
    public const READ = 'read';

    /** Link undangan berlaku sekian hari sejak dibuat. */
    public const INVITE_DAYS = 30;

    protected $fillable = [
        'name', 'business', 'quote', 'rating', 'using_since',
        'status', 'is_active', 'sort_order', 'invite_token', 'submitted_at', 'tenant_id',
        'user_id', 'source', 'publishable',
    ];

    protected $casts = [
        'is_active'    => 'boolean',
        'publishable'  => 'boolean',
        'rating'       => 'integer',
        'submitted_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('status', self::APPROVED)->where('is_active', true)->where('publishable', true)
            ->whereNotNull('quote')->orderBy('sort_order')->orderByDesc('id');
    }

    /** Undangan baru untuk pelanggan; tautannya dibagikan admin lewat WA/email. */
    public static function invite(?Tenant $tenant = null): self
    {
        return self::create([
            'status'       => self::PENDING,
            'is_active'    => false,
            'invite_token' => Str::random(40),
            'source'       => 'invite',
            'tenant_id'    => $tenant?->id,
            'business'     => $tenant?->name,
        ]);
    }

    public function isAwaitingSubmission(): bool
    {
        return $this->status === self::PENDING && $this->submitted_at === null;
    }

    public function inviteEndsAt(): \Illuminate\Support\Carbon
    {
        return $this->created_at->copy()->addDays(self::INVITE_DAYS);
    }

    /** Undangan yang masih bisa diisi. */
    public function scopeOpenInvite(Builder $q): Builder
    {
        return $q->where('status', self::PENDING)->whereNull('submitted_at')->where('created_at', '>', now()->subDays(self::INVITE_DAYS));
    }

    public function initial(): string
    {
        return mb_strtoupper(mb_substr(trim((string) $this->name) ?: '?', 0, 1));
    }
}

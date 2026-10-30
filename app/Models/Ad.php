<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Iklan sendiri (house ad) untuk toko Paket Gratis. Milik situs, bukan milik toko. */
class Ad extends Model
{
    protected $fillable = [
        'advertiser', 'title', 'body', 'cta', 'url', 'image_path',
        'placements', 'audience', 'starts_at', 'ends_at', 'is_active', 'weight',
    ];

    protected $casts = [
        'placements' => 'array',
        'starts_at'  => 'datetime',
        'ends_at'    => 'datetime',
        'is_active'  => 'boolean',
        'weight'     => 'integer',
    ];

    /** Aktif dan sedang dalam jadwal tayang. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    public function isLive(): bool
    {
        return $this->is_active && (! $this->starts_at || $this->starts_at->lte(now())) && (! $this->ends_at || $this->ends_at->gte(now()));
    }

    public function ctr(): ?float
    {
        return $this->impressions ? round($this->clicks / $this->impressions * 100, 2) : null;
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}

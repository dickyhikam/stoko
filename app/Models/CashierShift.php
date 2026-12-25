<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu shift kasir: uang awal di laci → uang dihitung saat tutup. */
class CashierShift extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'user_id', 'opened_at', 'opening_cash', 'closed_at', 'expected_cash', 'late_cash', 'closing_cash', 'note'];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNull('closed_at');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /** "Laci Ana · buka 08:00", untuk memilih laci di pelunasan hutang & pembatalan. */
    public function drawerLabel(): string
    {
        return 'Laci '.($this->user?->name ?? 'kasir').' · buka '.$this->opened_at->format($this->opened_at->isToday() ? 'H:i' : 'd/m H:i');
    }

    /** Selisih uang laci (+ lebih, − kurang). Null selama shift masih buka. */
    public function difference(): ?int
    {
        return $this->closed_at ? (int) $this->closing_cash - (int) $this->expected_cash : null;
    }
}

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Reservasi meja warung. */
class Reservation extends Model
{
    use BelongsToTenant;

    protected $table = 'fnb_reservations';

    protected $fillable = ['tenant_id', 'dining_table_id', 'guest_name', 'phone', 'party_size', 'reserved_at', 'status', 'note', 'seated_at', 'user_id'];

    protected $casts = [
        'reserved_at' => 'datetime',
        'seated_at'   => 'datetime',
        'party_size'  => 'integer',
    ];

    public const STATUSES = [
        'booked'    => 'Akan datang',
        'seated'    => 'Sudah duduk',
        'done'      => 'Selesai',
        'cancelled' => 'Batal',
        'no_show'   => 'Tidak datang',
    ];

    /** Lama satu reservasi menempati meja (untuk cek bentrok jadwal). */
    public const DURATION_MINUTES = 120;

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /** Batal atau tidak datang karena salah ketuk masih bisa dikembalikan, selama harinya belum lewat. */
    public function canRestore(): bool
    {
        return in_array($this->status, ['cancelled', 'no_show'], true) && $this->reserved_at->gte(today());
    }

    /** Tamu yang masih akan datang (hari ini yang terlambat ikut), yang paling dekat di atas. */
    public function scopeUpcoming(Builder $q): Builder
    {
        return $q->where('status', 'booked')->where('reserved_at', '>=', today())->orderBy('reserved_at');
    }

    /** Masih memakai/akan memakai meja. */
    public function scopeActive(Builder $q): Builder
    {
        return $q->whereIn('status', ['booked', 'seated']);
    }
}

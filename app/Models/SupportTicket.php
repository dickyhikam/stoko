<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Laporan masalah dari halaman Bantuan. Owner/admin usaha melihat semua laporan usahanya, kasir hanya miliknya. */
class SupportTicket extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = [
        'bayar'   => 'Pembayaran & paket',
        'kasir'   => 'Kasir & transaksi',
        'printer' => 'Printer & struk',
        'laporan' => 'Laporan & stok',
        'akun'    => 'Masuk & akun',
        'lainnya' => 'Lainnya',
    ];

    public const STATUSES = ['open' => 'Terkirim', 'answered' => 'Dibalas', 'closed' => 'Selesai'];

    protected $fillable = ['tenant_id', 'user_id', 'category', 'subject', 'status', 'context', 'last_admin_reply_at', 'seen_at'];

    protected $casts = ['context' => 'array', 'last_admin_reply_at' => 'datetime', 'seen_at' => 'datetime'];

    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class)->orderBy('id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Buat laporan baru beserta pesan pertamanya. */
    public static function open(Tenant $tenant, User $user, string $category, string $body, array $context): self
    {
        return DB::transaction(function () use ($tenant, $user, $category, $body, $context) {
            $ticket = self::create([
                'tenant_id' => $tenant->id,
                'user_id'   => $user->id,
                'category'  => $category,
                'subject'   => mb_substr(trim(preg_replace('/\s+/', ' ', $body)), 0, 120),
                'status'    => 'open',
                'context'   => $context,
                'seen_at'   => now(),
            ]);
            $ticket->messages()->create(['user_id' => $user->id, 'body' => $body]);

            return $ticket;
        });
    }

    /** Laporan yang boleh dilihat pengguna ini di usahanya. */
    public static function visibleTo(User $user, Tenant $tenant): Builder
    {
        $q = self::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id);

        return in_array($user->roleIn($tenant), ['owner', 'admin'], true) ? $q : $q->where('user_id', $user->id);
    }

    /** Jumlah laporan sendiri dengan balasan tim yang belum dibuka (penanda di menu). */
    public static function unseenFor(User $user, Tenant $tenant): int
    {
        return self::visibleTo($user, $tenant)->where('user_id', $user->id)->whereNotNull('last_admin_reply_at')
            ->where(fn ($q) => $q->whereNull('seen_at')->orWhereColumn('seen_at', '<', 'last_admin_reply_at'))
            ->count();
    }
}

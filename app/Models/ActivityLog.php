<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Catatan perubahan per usaha (lihat App\Observers\ActivityObserver). Hanya ditambah, tidak pernah diubah. */
class ActivityLog extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    /** Filter di halaman Catatan perubahan => action yang termasuk. */
    public const KINDS = [
        'price' => ['product.updated', 'product.deleted'],
        'stock' => ['stock.changed'],
        'void' => ['sale.voided'],
    ];

    protected $fillable = ['tenant_id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'changes', 'note'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Catat satu kejadian. Pelaku bawaan = pengguna yang sedang login (null = sistem). */
    public static function record(string $action, Model $subject, string $label, ?array $changes = null, ?string $note = null, ?int $userId = null): self
    {
        return self::create([
            'tenant_id' => $subject->getAttribute('tenant_id'),
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'subject_type' => $subject instanceof Sale ? 'sale' : ($subject instanceof Ingredient ? 'ingredient' : 'product'),
            'subject_id' => $subject->getKey(),
            'subject_label' => mb_substr($label, 0, 150),
            'changes' => $changes,
            'note' => $note !== null ? mb_substr($note, 0, 200) : null,
        ]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantUser extends Model
{
    protected $fillable = ['tenant_id', 'user_id', 'role'];

    /** Nama peran di layar. "Admin Toko" supaya tidak tertukar dengan admin Tosellba. Dalam kalimat, owner ditulis "pemilik". */
    public const ROLE_LABELS = ['owner' => 'Pemilik', 'admin' => 'Admin Toko', 'kasir' => 'Kasir'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

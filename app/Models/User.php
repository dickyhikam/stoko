<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// Verifikasi email bersifat lunak: belum verifikasi tetap bisa memakai aplikasi
// (banner pengingat di layout app), rute tidak diberi middleware `verified`.
#[Fillable(['name', 'email', 'password', 'phone'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'suspended_at'      => 'datetime',
            'review_snoozed_at' => 'datetime',
            'guide'             => 'array',
        ];
    }

    /** Akun ditangguhkan Super Admin: tidak bisa masuk sampai diaktifkan lagi. */
    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'tenant_users')
            ->withPivot('role')
            ->withTimestamps();
    }

    /** Toko/outlet yang didaftarkan user ini sebagai pemilik. */
    public function ownedTenants(): HasMany
    {
        return $this->hasMany(Tenant::class, 'owner_user_id');
    }

    public function currentTenant(): ?Tenant
    {
        return $this->current_tenant_id
            ? Tenant::find($this->current_tenant_id)
            : $this->tenants()->first();
    }

    /** Semua perannya kasir (di toko mana pun): akun seperti ini hanya boleh aktif di satu perangkat. */
    public function isCashierOnly(): bool
    {
        $roles = $this->tenants()->pluck('tenant_users.role');

        return $roles->isNotEmpty() && $roles->every(fn ($r) => $r === 'kasir');
    }

    public function roleIn(Tenant $tenant): ?string
    {
        $pivot = $this->tenants()->where('tenants.id', $tenant->id)->first();
        return $pivot?->pivot?->role;
    }
}

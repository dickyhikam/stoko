<?php

namespace App\Support;

use App\Models\Tenant;

class PlanLimits
{
    /** Batas yang bisa diatur per paket (key => label). */
    public const LIMITS = [
        'kasir' => 'Akun kasir', 'admin' => 'Akun admin toko', 'products' => 'Barang / menu',
        'history_days' => 'Riwayat laporan (hari)',
    ];

    /** Paket tujuan saat trial/langganan usaha pertama habis. */
    public const FREE = 'gratis';

    /**
     * Definisi paket: config/plans.php, ditimpa pengaturan dari panel admin (Site 'plans').
     * Hanya paket, batas & fitur yang ada di config yang bisa ditimpa — panel tidak bisa
     * menambah paket atau fitur baru.
     */
    public static function plans(): array
    {
        $plans = config('plans.plans', []);
        $saved = Site::get('plans')['plans'] ?? [];

        foreach ($plans as $key => &$plan) {
            $o = $saved[$key] ?? null;
            if (! is_array($o)) continue;

            foreach (['name', 'desc'] as $field) {
                if (is_string($o[$field] ?? null) && $o[$field] !== '') {
                    $plan[$field] = $o[$field];
                }
            }
            foreach (array_keys(self::LIMITS) as $lk) {
                if (array_key_exists($lk, $o['limits'] ?? [])) {
                    $v = $o['limits'][$lk];
                    $plan['limits'][$lk] = $v === null ? null : max(0, (int) $v);
                }
            }
            foreach (array_keys(config('plans.features', [])) as $fk) {
                if (array_key_exists($fk, $o['features'] ?? [])) {
                    $plan['features'][$fk] = (bool) $o['features'][$fk];
                }
            }
        }

        return $plans;
    }

    /** Detail paket spesifik. */
    public static function plan(string $key): ?array
    {
        return self::plans()[$key] ?? null;
    }

    /** Lama trial untuk toko baru (hari). */
    public static function trialDays(): int
    {
        return (int) (Site::get('plans')['trial_days'] ?? null ?: config('plans.trial_days', 14));
    }

    /**
     * Harga paket yang berlaku untuk tenant ini.
     * - Selama periode promo: harga promo.
     * - Setelah promo: harga promo tetap untuk toko yang pernah membayar dengan harga promo
     *   (termasuk yang membayar dengan potongan voucher); toko lain membayar harga normal.
     *
     * @return array{price:int, normal:int, discounted:bool, label:?string, until:?\Illuminate\Support\Carbon, active:bool, locked:bool}
     */
    public static function pricing(string $key, ?Tenant $tenant = null): array
    {
        $plan = self::plan($key) ?? [];
        $normal = (int) ($plan['price'] ?? 0);
        $promo = $plan['promo'] ?? null;

        // Admin bisa mengubah harga & promo Paket Lengkap dari panel (Site 'promo'); kosong = config
        if ($key === 'lengkap') {
            $o = Site::get('promo');
            $normal = (int) ($o['normal'] ?? $normal);
            if ($promo || $o['price'] !== null) {
                $promo = array_replace($promo ?? [], array_filter([
                    'price' => $o['price'], 'until' => $o['until'], 'label' => $o['label'],
                ], fn ($v) => $v !== null && $v !== ''));
            }
            if ($promo && (empty($promo['price']) || empty($promo['until']) || (int) $promo['price'] >= $normal)) {
                $promo = null; // promo tidak lengkap / tidak lebih murah → abaikan
            }
        }

        $until = $promo ? \Illuminate\Support\Carbon::parse($promo['until'])->endOfDay() : null;
        $active = $promo && now()->lte($until);
        // Harga sebelum voucher (amount + discount) yang dihitung; voucher gratis (Rp 0) tidak mengunci
        $locked = ! $active && $promo && $tenant && $tenant->payments()
            ->where('plan', $key)
            ->where('status', 'paid')
            ->where('amount', '>', 0)
            ->whereRaw('amount + discount = ?', [(int) $promo['price']])
            ->exists();

        $price = ($active || $locked) ? (int) $promo['price'] : $normal;

        return [
            'price'      => $price,
            'normal'     => $normal,
            'discounted' => $price < $normal,
            'label'      => $promo['label'] ?? null,
            'until'      => $until,
            'active'     => (bool) $active,
            'locked'     => (bool) $locked,
        ];
    }

    public static function price(string $key, ?Tenant $tenant = null): int
    {
        return self::pricing($key, $tenant)['price'];
    }

    /** Paket berbayar (bisa di-checkout): bukan trial, bukan gratis. */
    public static function paidPlans(): array
    {
        return collect(self::plans())->except(['trial', self::FREE])
            ->filter(fn ($p) => (int) ($p['price'] ?? 0) > 0)->all();
    }

    /**
     * Data transaksi sebelum tanggal ini terkunci (masih tersimpan, tampil lagi setelah upgrade).
     * null = riwayat penuh.
     */
    public static function historyFrom(?Tenant $tenant): ?\Illuminate\Support\Carbon
    {
        $days = self::limit($tenant, 'history_days');

        return $days === null ? null : now()->subDays(max(1, $days) - 1)->startOfDay();
    }

    /**
     * Karyawan masih dapat jatah kursi di paket toko ini? Urutan bergabung menentukan:
     * kalau paket turun (mis. ke Gratis), karyawan terakhir yang tidak kebagian.
     */
    public static function hasSeat(?Tenant $tenant, ?int $userId, ?string $role): bool
    {
        if (! $tenant || ! $userId || ! in_array($role, ['kasir', 'admin'], true)) {
            return true;
        }
        $limit = self::limit($tenant, $role);
        if ($limit === null) {
            return true;
        }
        $mine = \App\Models\TenantUser::where('tenant_id', $tenant->id)->where('user_id', $userId)->value('id');

        return $mine && \App\Models\TenantUser::where('tenant_id', $tenant->id)->where('role', $role)
            ->where('id', '<=', $mine)->count() <= $limit;
    }

    /** Limit numerik untuk kategori tertentu pada paket toko. null = unlimited atau no-tenant. */
    public static function limit(?Tenant $tenant, string $key): ?int
    {
        if (! $tenant) return null;
        $value = self::plan($tenant->subscription_plan ?: 'trial')['limits'][$key] ?? null;
        return $value === null ? null : (int) $value;
    }

    /** Apakah jumlah saat ini sudah mencapai/melampaui limit? */
    public static function isLimitReached(?Tenant $tenant, string $key, int $currentCount): bool
    {
        if (! $tenant) return false;
        $limit = self::limit($tenant, $key);
        if ($limit === null) return false; // unlimited
        return $currentCount >= $limit;
    }

    /** Apakah tenant boleh pakai fitur tertentu? Aman saat tenant null (return false). */
    public static function can(?Tenant $tenant, string $feature): bool
    {
        if (! $tenant) return false;
        return (bool) (self::plan($tenant->subscription_plan ?: 'trial')['features'][$feature] ?? false);
    }

    /** Pesan saat user coba pakai fitur yang tidak tersedia di paket. */
    public static function featureMessage(?Tenant $tenant, string $feature): string
    {
        $planKey = $tenant?->subscription_plan ?: 'trial';
        $plan = self::plan($planKey);
        $label = config("plans.features.$feature", $feature);
        $planName = $plan['name'] ?? ucfirst($planKey);
        return "Fitur \"$label\" tidak tersedia di paket {$planName}. Naikkan paket untuk membukanya.";
    }

    /** Pesan limit untuk ditampilkan ke user (ramah). */
    public static function limitMessage(?Tenant $tenant, string $key): string
    {
        $limit = self::limit($tenant, $key);
        $planKey = $tenant?->subscription_plan ?: 'trial';
        $plan = self::plan($planKey);
        $planName = $plan['name'] ?? ucfirst($planKey);
        if ($limit === 0 && in_array($key, ['kasir', 'admin'], true)) {
            return "Paket {$planName} hanya untuk pemilik. Naikkan ke Paket Lengkap untuk menambah $key.";
        }
        $label = match ($key) {
            'kasir'    => 'kasir',
            'admin'    => 'admin',
            'products' => 'barang',
            default    => $key,
        };

        return "Batas $label paket {$planName} adalah $limit. Naikkan paket untuk menambah lagi.";
    }
}

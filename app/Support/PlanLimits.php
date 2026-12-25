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

    /**
     * Yang nilainya berbeda dari config/plans.php karena diubah di panel admin, beserta nilai bawaannya.
     * Dipakai saat menyimpan (hanya perbedaan yang disimpan) dan untuk menandainya di halaman Paket & Akses.
     *
     * @param  array<string, array>|null  $plans  null = paket yang sedang berlaku
     * @return array<string, array{name?: string, desc?: string, limits?: array<string, ?int>, features?: array<string, bool>}>
     */
    public static function overrides(?array $plans = null): array
    {
        $out = [];
        foreach ($plans ?? self::plans() as $key => $plan) {
            $base = config("plans.plans.$key");
            if (! $base) continue;

            foreach (['name', 'desc'] as $field) {
                if (($plan[$field] ?? '') !== ($base[$field] ?? '')) {
                    $out[$key][$field] = $base[$field] ?? '';
                }
            }
            foreach (array_keys(self::LIMITS) as $lk) {
                if (($plan['limits'][$lk] ?? null) !== ($base['limits'][$lk] ?? null)) {
                    $out[$key]['limits'][$lk] = $base['limits'][$lk] ?? null;
                }
            }
            foreach (array_keys(config('plans.features', [])) as $fk) {
                if ((bool) ($plan['features'][$fk] ?? false) !== (bool) ($base['features'][$fk] ?? false)) {
                    $out[$key]['features'][$fk] = (bool) ($base['features'][$fk] ?? false);
                }
            }
        }

        return $out;
    }

    /** "Paket Lengkap" menurut nama yang berlaku di panel admin. Tanpa $key: paket yang ditawarkan di ajakan naik paket. */
    public static function label(?string $key = null): string
    {
        $key ??= (string) array_key_first(self::paidPlans());

        return 'Paket '.(self::plan($key ?: 'lengkap')['name'] ?? ucfirst($key));
    }

    /** Detail paket spesifik. */
    public static function plan(string $key): ?array
    {
        return self::plans()[$key] ?? null;
    }

    /** Lama trial untuk toko baru (hari). */
    public static function trialDays(): int
    {
        return Site::trialDays();
    }

    /**
     * Harga paket yang berlaku untuk tenant ini.
     * - Selama periode promo: harga promo.
     * - Toko yang pernah membayar dengan harga promo (termasuk dengan potongan voucher) tetap memakai harga itu,
     *   juga setelah promonya berakhir, diubah, atau dihapus dari panel. Toko lain membayar harga normal.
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
        $price = $active ? (int) $promo['price'] : $normal;
        $own = $tenant ? self::lockedPrice($key, $tenant) : null;
        $locked = $own !== null && $own < $price;
        $price = $locked ? $own : $price;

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

    /** Harga perkenalan yang pernah dibayar toko ini. Harga sebelum voucher yang dihitung; tagihan Rp 0 tidak mengunci. */
    private static function lockedPrice(string $key, Tenant $tenant): ?int
    {
        // Daftar banyak toko (dashboard admin) memuat pembayarannya sekaligus
        $paid = $tenant->relationLoaded('payments') ? $tenant->payments : $tenant->payments()->withoutGlobalScope('tenant')
            ->where('plan', $key)->where('status', 'paid')->whereNotNull('normal_price')
            ->get(['id', 'tenant_id', 'plan', 'status', 'amount', 'discount', 'normal_price']);

        return $paid->filter(fn ($p) => $p->plan === $key && $p->status === 'paid' && $p->amount > 0
            && $p->amount + $p->discount < (int) $p->normal_price)->min(fn ($p) => $p->amount + $p->discount);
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
            return "Paket {$planName} hanya untuk pemilik. Naikkan ke ".self::label()." untuk menambah $key.";
        }
        $label = match ($key) {
            'kasir'    => 'kasir',
            'admin'    => 'admin',
            'products' => mb_strtolower(BusinessType::term('product', $tenant)),
            default    => $key,
        };

        return "Batas $label Paket {$planName} adalah ".number_format($limit, 0, ',', '.').". Naikkan paket untuk menambah lagi.";
    }
}

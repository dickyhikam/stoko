<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Support\PlanLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Aturan pakai voucher langganan. Satu voucher hanya sekali per akun pemilik
 * (berlaku untuk semua outlet miliknya), supaya tidak bisa dipakai ulang lewat outlet baru.
 */
class VoucherService
{
    /** Kode yang salah atau tidak berlaku boleh dicoba sekian kali per akun, lalu harus menunggu. */
    private const WRONG_TRIES = 10;
    private const WAIT_SECONDS = 600;

    /**
     * Cari kode dan pastikan boleh dipakai toko ini. Percobaan yang gagal dibatasi per akun, supaya kode
     * untuk orang lain tidak bisa ditebak satu per satu.
     *
     * @throws ValidationException  pesan di field $field
     */
    public function resolve(?string $code, Tenant $tenant, ?string $plan = null, string $field = 'code'): Voucher
    {
        $key = 'voucher-wrong:'.(auth()->id() ?? 'toko-'.$tenant->id);
        if (RateLimiter::tooManyAttempts($key, self::WRONG_TRIES)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            throw ValidationException::withMessages([$field => "Terlalu banyak kode yang tidak berlaku. Coba lagi dalam {$minutes} menit."]);
        }

        $voucher = Voucher::findByCode($code);
        $problem = $voucher ? $this->problem($voucher, $tenant, $plan ?? $this->planFor($voucher)) : 'Kode voucher tidak ditemukan. Periksa lagi penulisannya.';

        if ($problem) {
            RateLimiter::hit($key, self::WAIT_SECONDS);
            throw ValidationException::withMessages([$field => $problem]);
        }

        return $voucher;
    }

    /**
     * Tagihan bervoucher yang belum lunas tetapi masih bisa dibayar (lintas toko). Yang "diganti" ikut dihitung:
     * halaman bayarnya di gateway tetap hidup sampai batas waktunya.
     */
    public function openBills(Voucher $voucher): Builder
    {
        return Payment::withoutGlobalScope('tenant')->where('voucher_id', $voucher->id)
            ->whereIn('status', ['pending', 'cancelled'])
            ->where('created_at', '>', now()->subHours(Payment::EXPIRES_HOURS));
    }

    /**
     * Alasan voucher tidak bisa dipakai; null = boleh. Tagihan toko lain yang belum dibayar ikut memakai jatah
     * selama 24 jam; tagihan toko ini sendiri tidak, karena akan dilanjutkan (PaymentService::reopen).
     */
    public function problem(Voucher $voucher, Tenant $tenant, string $plan): ?string
    {
        if (! $voucher->is_active || $voucher->ends_at?->isPast()) {
            return 'Voucher ini sudah tidak berlaku.';
        }
        if ($voucher->starts_at?->isFuture()) {
            return 'Voucher ini baru bisa dipakai mulai '.$voucher->starts_at->translatedFormat('j F Y').'.';
        }
        if (! array_key_exists($plan, PlanLimits::paidPlans()) || ($voucher->plan && $voucher->plan !== $plan)) {
            return 'Voucher ini tidak berlaku untuk paket yang dipilih.';
        }
        if ($tenant->isSuspended()) {
            return 'Usaha ini sedang disuspend, voucher belum bisa dipakai.';
        }

        $ownerId = $tenant->owner_user_id;
        if ($voucher->email && mb_strtolower((string) $tenant->owner?->email) !== mb_strtolower($voucher->email)) {
            return 'Voucher ini khusus untuk akun lain.';
        }
        $used = $voucher->max_uses === null ? 0 : $voucher->redemptions()->count();
        if ($voucher->max_uses !== null && $used >= $voucher->max_uses) {
            return 'Kuota voucher ini sudah habis.';
        }

        $ownerTenants = Tenant::where('owner_user_id', $ownerId)->select('id');
        $ownerPaid = Payment::withoutGlobalScope('tenant')->where('status', 'paid')->whereIn('tenant_id', $ownerTenants);
        if ((clone $ownerPaid)->where('voucher_id', $voucher->id)->exists()) {
            return 'Voucher ini sudah pernah dipakai di akun Anda.';
        }
        if ($voucher->new_only && $ownerPaid->exists()) {
            return 'Voucher ini khusus untuk yang belum pernah berlangganan.';
        }

        $reserved = $this->openBills($voucher)->where('tenant_id', '!=', $tenant->id);
        if ((clone $reserved)->whereIn('tenant_id', $ownerTenants)->exists()) {
            return 'Voucher ini sedang terpasang di tagihan usaha Anda yang lain. Bayar tagihan itu, atau coba lagi setelah batas bayarnya (24 jam) lewat.';
        }
        // Toko dihitung sekali walau punya beberapa tagihan dengan voucher ini
        if ($voucher->max_uses !== null && $used + $reserved->distinct()->count('tenant_id') >= $voucher->max_uses) {
            return 'Kuota voucher ini sedang dipakai tagihan lain yang belum dibayar. Coba lagi besok.';
        }

        return null;
    }

    /** Paket tujuan voucher: paket yang ditentukan di voucher, atau paket berbayar pertama. */
    public function planFor(Voucher $voucher): string
    {
        return $voucher->plan ?: (string) array_key_first(PlanLimits::paidPlans());
    }
}

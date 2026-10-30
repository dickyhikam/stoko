<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Support\PlanLimits;
use Illuminate\Validation\ValidationException;

/**
 * Aturan pakai voucher langganan. Satu voucher hanya sekali per akun pemilik
 * (berlaku untuk semua outlet miliknya), supaya tidak bisa dipakai ulang lewat outlet baru.
 */
class VoucherService
{
    /**
     * Cari kode dan pastikan boleh dipakai toko ini.
     *
     * @throws ValidationException  pesan di field $field
     */
    public function resolve(?string $code, Tenant $tenant, ?string $plan = null, string $field = 'code'): Voucher
    {
        $voucher = Voucher::findByCode($code);
        $problem = $voucher ? $this->problem($voucher, $tenant, $plan ?? $this->planFor($voucher)) : 'Kode voucher tidak ditemukan. Periksa lagi penulisannya.';

        if ($problem) {
            throw ValidationException::withMessages([$field => $problem]);
        }

        return $voucher;
    }

    /** Alasan voucher tidak bisa dipakai; null = boleh. */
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
        if ($voucher->max_uses !== null && $voucher->redemptions()->count() >= $voucher->max_uses) {
            return 'Kuota voucher ini sudah habis.';
        }

        $ownerPaid = Payment::withoutGlobalScope('tenant')->where('status', 'paid')
            ->whereIn('tenant_id', Tenant::where('owner_user_id', $ownerId)->select('id'));
        if ((clone $ownerPaid)->where('voucher_id', $voucher->id)->exists()) {
            return 'Voucher ini sudah pernah dipakai di akun Anda.';
        }
        if ($voucher->new_only && $ownerPaid->exists()) {
            return 'Voucher ini khusus untuk yang belum pernah berlangganan.';
        }

        return null;
    }

    /** Paket tujuan voucher: paket yang ditentukan di voucher, atau paket berbayar pertama. */
    public function planFor(Voucher $voucher): string
    {
        return $voucher->plan ?: (string) array_key_first(PlanLimits::paidPlans());
    }
}

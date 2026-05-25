<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Tenant;
use App\Support\PlanLimits;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Service pembayaran sederhana — mock untuk demo / development.
 * Untuk produksi: ganti createCheckout()/handleCallback() dengan integrasi
 * Midtrans Snap (snap_token) atau Xendit Invoice.
 */
class PaymentService
{
    /**
     * Buat order pembayaran untuk upgrade paket.
     * Mengembalikan Payment yang siap dilanjut ke halaman checkout.
     */
    public function createCheckout(Tenant $tenant, string $plan): Payment
    {
        $planConfig = PlanLimits::plan($plan);

        abort_if(! $planConfig, 422, 'Paket tidak dikenal.');
        abort_if($plan === 'trial', 422, 'Trial tidak perlu pembayaran.');

        return Payment::create([
            'tenant_id'  => $tenant->id,
            'order_id'   => 'ORD-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6)),
            'plan'       => $plan,
            'amount'     => (int) $planConfig['price'],
            'status'     => 'pending',
            'gateway'    => config('services.midtrans.enabled') ? 'midtrans' : 'demo',
            'snap_token' => config('services.midtrans.enabled') ? null : 'DEMO-' . Str::random(20),
        ]);
    }

    /**
     * Tandai payment sukses + perpanjang masa aktif toko.
     * Dipanggil dari callback gateway (atau "Tandai Lunas" pada mode demo).
     */
    public function markPaid(Payment $payment): void
    {
        if ($payment->status === 'paid') return;

        $payment->forceFill([
            'status'  => 'paid',
            'paid_at' => now(),
        ])->save();

        $tenant = $payment->tenant;

        $base = $tenant->subscription_ends_at && $tenant->subscription_ends_at->isFuture()
            ? $tenant->subscription_ends_at
            : Carbon::now();

        $tenant->forceFill([
            'subscription_plan'    => $payment->plan,
            'subscription_status'  => 'active',
            'trial_ends_at'        => null,
            'subscription_ends_at' => $base->copy()->addDays(30),
        ])->save();
    }

    public function markFailed(Payment $payment): void
    {
        if ($payment->status !== 'pending') return;
        $payment->forceFill(['status' => 'failed'])->save();
    }
}

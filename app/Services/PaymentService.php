<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Support\PlanLimits;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pembayaran langganan.
 * - Midtrans Snap (MIDTRANS_ENABLED=true): pemilik dibawa ke halaman bayar Midtrans,
 *   status lunas datang dari webhook (handleNotification) atau cek status (syncStatus).
 * - Demo (PAYMENTS_DEMO_ENABLED=true): tombol "Tandai Sudah Bayar" untuk development.
 * - Voucher yang membuat tagihan Rp 0 (gratis hari / potongan 100%) langsung aktif tanpa gateway.
 */
class PaymentService
{
    public function __construct(private VoucherService $vouchers) {}

    /** transaction_status Midtrans → status payment kita. */
    private const PAID = ['capture', 'settlement'];
    private const FAILED = ['deny', 'cancel', 'expire', 'failure'];

    /**
     * Buat order pembayaran untuk upgrade paket, opsional dengan voucher.
     * Mengembalikan Payment yang siap dilanjut ke halaman checkout, atau Payment
     * yang sudah lunas bila voucher membuat tagihannya Rp 0.
     */
    public function createCheckout(Tenant $tenant, string $plan, ?Voucher $voucher = null): Payment
    {
        $planConfig = PlanLimits::plan($plan);

        abort_if(! $planConfig, 422, 'Paket tidak dikenal.');
        abort_if(! array_key_exists($plan, PlanLimits::paidPlans()), 422, 'Paket ini tidak perlu pembayaran.');

        // Harga dihitung saat checkout (promo / harga terkunci / normal), lalu dipotong voucher
        $price = PlanLimits::price($plan, $tenant);
        $quote = ['discount' => 0, 'amount' => $price, 'days' => 30];
        if ($voucher) {
            $this->assertUsable($voucher, $tenant, $plan);
            $quote = $voucher->quote($price);
        }

        if ($quote['amount'] === 0) {
            return $this->redeemFree($tenant, $plan, $voucher, $quote);
        }

        $midtransEnabled = (bool) config('services.midtrans.enabled', false);

        abort_if(! $this->available(), 503,
            'Pembayaran belum tersedia. Hubungi tim Tosellba.');

        $payment = Payment::create([
            'tenant_id'  => $tenant->id,
            'order_id'   => $this->orderId(),
            'plan'       => $plan,
            'voucher_id' => $voucher?->id,
            'amount'     => $quote['amount'],
            'discount'   => $quote['discount'],
            'days'       => $quote['days'],
            'status'     => 'pending',
            'gateway'    => $midtransEnabled ? 'midtrans' : 'demo',
            'snap_token' => $midtransEnabled ? null : 'DEMO-' . Str::random(20),
        ]);

        if ($midtransEnabled) {
            $this->createSnapTransaction($payment, $tenant, $planConfig['name']);
        }

        return $payment;
    }

    /**
     * Voucher yang menutup seluruh tagihan: dicatat sebagai payment lunas Rp 0.
     * Baris voucher dikunci supaya kuota & "sekali per akun" tidak jebol oleh klik bersamaan.
     */
    private function redeemFree(Tenant $tenant, string $plan, ?Voucher $voucher, array $quote): Payment
    {
        abort_unless($voucher, 422, 'Tagihan Rp 0 hanya bisa lewat voucher.');

        return DB::transaction(function () use ($tenant, $plan, $voucher, $quote) {
            $locked = Voucher::whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $this->assertUsable($locked, $tenant, $plan);

            $payment = Payment::create([
                'tenant_id'    => $tenant->id,
                'order_id'     => $this->orderId(),
                'plan'         => $plan,
                'voucher_id'   => $locked->id,
                'amount'       => 0,
                'discount'     => $quote['discount'],
                'days'         => $quote['days'],
                'status'       => 'pending',
                'gateway'      => 'voucher',
                'payment_type' => 'voucher',
            ]);
            $this->markPaid($payment);

            return $payment;
        });
    }

    /** Ada jalur bayar (Midtrans atau demo)? Voucher Rp 0 tetap bisa dipakai tanpa keduanya. */
    public function available(): bool
    {
        return (bool) config('services.midtrans.enabled', false) || (bool) config('services.payments.demo_enabled', false);
    }

    private function assertUsable(Voucher $voucher, Tenant $tenant, string $plan): void
    {
        if ($problem = $this->vouchers->problem($voucher, $tenant, $plan)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['code' => $problem]);
        }
    }

    private function orderId(): string
    {
        return 'ORD-' . now()->format('Ymd') . '-' . Str::upper(Str::random(6));
    }

    /** Order lama yang diganti (mis. voucher dipasang/dilepas). Kalau ternyata tetap dibayar, webhook tetap mengaktifkan. */
    public function cancel(?Payment $payment): void
    {
        if ($payment && $payment->status === 'pending') {
            $payment->forceFill(['status' => 'cancelled'])->save();
        }
    }

    /** Buat transaksi Snap; token & URL halaman bayar disimpan di payment. */
    private function createSnapTransaction(Payment $payment, Tenant $tenant, string $planName): void
    {
        $owner = $tenant->owner;
        $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()
            ->timeout(15)
            ->post($this->snapUrl(), [
                'transaction_details' => ['order_id' => $payment->order_id, 'gross_amount' => $payment->amount],
                'item_details' => [[
                    'id' => $payment->plan, 'price' => $payment->amount, 'quantity' => 1,
                    'name' => mb_substr('Tosellba '.$planName.' '.$payment->days.' hari'.($payment->discount ? ' (voucher)' : ''), 0, 50),
                ]],
                'customer_details' => array_filter([
                    'first_name' => $owner?->name ?? $tenant->name,
                    'email'      => $owner?->email,
                    'phone'      => $owner?->phone ?: $tenant->phone,
                ]),
                'callbacks' => ['finish' => route('billing.finish', ['order_id' => $payment->order_id])],
                'expiry'    => ['unit' => 'hours', 'duration' => Payment::EXPIRES_HOURS],
            ]);

        if (! $response->successful() || ! $response->json('token')) {
            Log::warning('Midtrans Snap gagal', ['order_id' => $payment->order_id, 'status' => $response->status(), 'body' => $response->json()]);
            $payment->forceFill(['status' => 'failed'])->save();
            abort(502, 'Halaman pembayaran belum bisa dibuka. Coba lagi beberapa saat.');
        }

        $payment->forceFill([
            'snap_token'   => $response->json('token'),
            'redirect_url' => $response->json('redirect_url'),
        ])->save();
    }

    /**
     * Webhook Midtrans (HTTP notification). Tanda tangan diverifikasi dengan server key,
     * nominal dicocokkan dengan tagihan — data dari luar tidak dipercaya mentah.
     *
     * @return Payment|null  null = tanda tangan/nominal tidak valid
     */
    public function handleNotification(array $data): ?Payment
    {
        $orderId = (string) ($data['order_id'] ?? '');
        $expected = hash('sha512', $orderId.($data['status_code'] ?? '').($data['gross_amount'] ?? '').config('services.midtrans.server_key'));
        if ($orderId === '' || ! hash_equals($expected, (string) ($data['signature_key'] ?? ''))) {
            return null;
        }

        // Webhook tidak punya TenantContext → query tidak ter-scope tenant, cari langsung lewat order_id
        $payment = Payment::where('order_id', $orderId)->where('gateway', 'midtrans')->first();
        if (! $payment || (int) round((float) ($data['gross_amount'] ?? 0)) !== (int) $payment->amount) {
            return null;
        }

        $this->apply($payment, $data);

        return $payment;
    }

    /** Tanya status ke Midtrans (halaman selesai bayar / webhook terlewat). */
    public function syncStatus(Payment $payment): Payment
    {
        if ($payment->gateway !== 'midtrans' || $payment->status !== 'pending') {
            return $payment;
        }

        $response = Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()->timeout(10)
            ->get($this->apiUrl().'/'.$payment->order_id.'/status');

        // 404 = pembeli belum memilih metode bayar di halaman Snap
        if ($response->successful() && (int) round((float) $response->json('gross_amount', 0)) === (int) $payment->amount) {
            $this->apply($payment, $response->json());
        }

        return $payment->fresh();
    }

    private function apply(Payment $payment, array $data): void
    {
        $status = (string) ($data['transaction_status'] ?? '');
        $payment->forceFill([
            'gateway_status' => mb_substr($status, 0, 30) ?: null,
            'payment_type'   => mb_substr((string) ($data['payment_type'] ?? ''), 0, 40) ?: $payment->payment_type,
        ])->save();

        // Kartu kredit "challenge" belum dianggap lunas
        if (in_array($status, self::PAID, true) && ($data['fraud_status'] ?? 'accept') === 'accept') {
            $this->markPaid($payment);
        } elseif (in_array($status, self::FAILED, true)) {
            $this->markFailed($payment);
        }
    }

    private function snapUrl(): string
    {
        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
    }

    private function apiUrl(): string
    {
        return config('services.midtrans.is_production') ? 'https://api.midtrans.com/v2' : 'https://api.sandbox.midtrans.com/v2';
    }

    /**
     * Tandai payment sukses + perpanjang masa aktif toko.
     * Dipanggil dari callback gateway (atau "Tandai Lunas" pada mode demo).
     */
    public function markPaid(Payment $payment): void
    {
        // Webhook bisa datang dua kali bersamaan: kunci baris supaya masa aktif tidak bertambah dobel
        DB::transaction(function () use ($payment) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked || $locked->status === 'paid') return;

            $locked->forceFill([
                'status'  => 'paid',
                'paid_at' => now(),
            ])->save();

            $tenant = $locked->tenant;

            $base = $tenant->subscription_ends_at && $tenant->subscription_ends_at->isFuture()
                ? $tenant->subscription_ends_at
                : Carbon::now();

            $tenant->forceFill([
                'subscription_plan'    => $locked->plan,
                'subscription_status'  => 'active',
                'trial_ends_at'        => null,
                'subscription_ends_at' => $base->copy()->addDays($locked->days ?: 30),
            ])->save();
        });
        $payment->refresh();
    }

    public function markFailed(Payment $payment): void
    {
        if ($payment->status !== 'pending') return;
        $payment->forceFill(['status' => 'failed'])->save();
    }
}

<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Voucher;
use App\Support\PlanLimits;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pembayaran langganan.
 * - QiosPay (QIOSPAY_ENABLED=true): pemilik dibawa ke halaman bayar QRIS QiosPay (nominal + kode unik),
 *   status lunas datang dari callback bertanda tangan (handleQiospayCallback) atau cek status (syncStatus).
 * - Duitku POP (DUITKU_ENABLED=true): pemilik dibawa ke halaman bayar Duitku,
 *   status lunas datang dari callback (handleDuitkuCallback) atau cek status (syncStatus).
 * - Midtrans Snap (MIDTRANS_ENABLED=true): pemilik dibawa ke halaman bayar Midtrans,
 *   status lunas datang dari webhook (handleNotification) atau cek status (syncStatus).
 * - Demo (PAYMENT_DEMO_ENABLED=true): tombol "Tandai Sudah Bayar" untuk development; selalu mati di produksi.
 * Flag *_ENABLED hanya memilih gateway untuk tagihan BARU. Tagihan lama tetap dilayani gateway asalnya
 * selama kuncinya masih terisi (accepts), supaya ganti gateway tidak menelantarkan yang sedang membayar.
 * - Voucher yang membuat tagihan Rp 0 (gratis hari / potongan 100%) langsung aktif tanpa gateway.
 */
class PaymentService
{
    public function __construct(private VoucherService $vouchers) {}

    /** Hasil syncStatus terakhir: false = gateway tidak menjawab, jadi status tagihan belum diketahui (bukan "belum dibayar"). */
    public bool $gatewayAnswered = true;

    /** transaction_status Midtrans → status payment kita. */
    private const PAID = ['capture', 'settlement'];
    private const FAILED = ['deny', 'cancel', 'expire', 'failure'];

    /** Gateway menolak atau tidak menjawab saat tagihan dibuat (abort 502). Halaman bayar menampilkannya sendiri. */
    public const UNAVAILABLE = 'Halaman pembayaran belum bisa dibuka. Coba lagi beberapa saat.';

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
        abort_if($tenant->isSuspended(), 403, 'Usaha ini sedang disuspend. Hubungi tim Tosellba.');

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

        $gateway = $this->gateway();

        abort_if(! $this->available(), 503,
            'Pembayaran belum tersedia. Hubungi tim Tosellba.');

        if ($voucher && ($open = $this->reopen($tenant, $plan, $voucher))) {
            return $open;
        }

        $attributes = [
            'tenant_id'  => $tenant->id,
            'order_id'   => $this->orderId(),
            'plan'       => $plan,
            'voucher_id' => $voucher?->id,
            'amount'     => $quote['amount'],
            'discount'   => $quote['discount'],
            'days'       => $quote['days'],
            'status'     => 'pending',
            'gateway'    => $gateway,
            'snap_token' => $gateway === 'demo' ? 'DEMO-' . Str::random(20) : null,
        ];
        $payment = $voucher ? $this->reserve($tenant, $plan, $voucher, $attributes) : $this->newBill($attributes);

        match ($gateway) {
            'qiospay'  => $this->createQiospayInvoice($payment),
            'duitku'   => $this->createDuitkuInvoice($payment, $tenant, $planConfig['name']),
            'midtrans' => $this->createSnapTransaction($payment, $tenant, $planConfig['name']),
            default    => null,
        };

        if ($voucher) {
            $this->cancelOthers($payment);
        }

        return $payment;
    }

    /**
     * Catat tagihan bervoucher selagi baris voucher terkunci. Tagihan yang belum dibayar ikut memakai jatah
     * (lihat VoucherService::problem), jadi dua orang yang menekan bersamaan tidak sama-sama lolos.
     * Gateway baru dipanggil sesudah kunci dilepas.
     */
    private function reserve(Tenant $tenant, string $plan, Voucher $voucher, array $attributes): Payment
    {
        return DB::transaction(function () use ($tenant, $plan, $voucher, $attributes) {
            $locked = Voucher::whereKey($voucher->id)->lockForUpdate()->firstOrFail();
            $this->assertUsable($locked, $tenant, $plan);
            if ($this->vouchers->openBills($locked)->where('tenant_id', $tenant->id)->where('plan', $plan)->exists()) {
                $this->stillPreparing();
            }

            return $this->newBill($attributes);
        });
    }

    /**
     * Tagihan baru. Baris yang dulu gagal dibuatkan halaman bayar (jadi tidak pernah bisa dibayar) dipakai lagi,
     * supaya tiap "Coba lagi" selagi gateway gangguan tidak menambah satu baris gagal.
     */
    private function newBill(array $attributes): Payment
    {
        $unused = $attributes['gateway'] === 'demo' ? null
            : Payment::withoutGlobalScope('tenant')->neverOpened()->where('tenant_id', $attributes['tenant_id'])->latest('id')->value('id');

        return $unused ? DB::transaction(function () use ($unused, $attributes) {
            // Dua halaman bayar terbuka bersamaan: hanya satu yang boleh memakai baris itu
            $bill = Payment::withoutGlobalScope('tenant')->neverOpened()->whereKey($unused)->lockForUpdate()->first();
            if (! $bill) {
                return Payment::create($attributes);
            }
            $bill->forceFill($attributes + [
                'normal_price'   => PlanLimits::pricing($attributes['plan'])['normal'] ?: null,
                'reference'      => null,
                'gateway_status' => null,
                'created_at'     => now(),
            ])->save();

            return $bill;
        }) : Payment::create($attributes);
    }

    /**
     * Tagihan toko ini yang sudah memakai voucher yang sama dan masih bisa dibayar: dipakai lagi, bukan dibuat baru.
     * Yang "diganti" (cancelled) ikut dicari, karena halaman bayarnya di gateway masih hidup.
     * Bisa mengembalikan tagihan yang ternyata sudah lunas.
     */
    private function reopen(Tenant $tenant, string $plan, Voucher $voucher): ?Payment
    {
        $bills = $this->vouchers->openBills($voucher)->where('tenant_id', $tenant->id)->where('plan', $plan)->latest('id')->get();

        foreach ($bills as $bill) {
            if (! $bill->redirect_url && $bill->gateway !== 'demo' && $bill->created_at->gt(now()->subMinute())) {
                $this->stillPreparing();
            }
            // Tidak punya halaman bayar (gateway gagal di tengah jalan / sisa mode demo): tidak bisa dilanjutkan
            if (! $bill->redirect_url && ! ($bill->gateway === 'demo' && $this->gateway() === 'demo')) {
                $bill->forceFill(['status' => 'failed'])->save();
                continue;
            }

            $bill->forceFill(['status' => 'pending'])->save();
            // QR QiosPay bisa kedaluwarsa lebih cepat dari batas kita
            $bill = $bill->gateway === 'qiospay' ? $this->syncStatus($bill) : $bill;
            if ($bill->status !== 'failed') {
                $this->cancelOthers($bill);

                return $bill;
            }
        }

        return null;
    }

    private function stillPreparing(): never
    {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'code' => 'Tagihan dengan voucher ini sedang disiapkan. Coba lagi sebentar.',
        ]);
    }

    /** Satu toko cukup punya satu tagihan menunggu begitu voucher dipasang. */
    private function cancelOthers(Payment $payment): void
    {
        Payment::withoutGlobalScope('tenant')->where('tenant_id', $payment->tenant_id)
            ->where('status', 'pending')->whereKeyNot($payment->id)->get()
            ->each(fn (Payment $p) => $this->cancel($p));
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

    /** Ada jalur bayar (Duitku, Midtrans, atau demo)? Voucher Rp 0 tetap bisa dipakai tanpa semuanya. */
    public function available(): bool
    {
        return $this->gateway() !== 'demo' || (bool) config('services.payments.demo_enabled', false);
    }

    /** Nama mitra pembayaran yang sedang dipakai, untuk halaman publik & legal. null = belum ada (mode demo). */
    public function partnerName(): ?string
    {
        return ['qiospay' => 'QiosPay', 'duitku' => 'Duitku', 'midtrans' => 'Midtrans'][$this->gateway()] ?? null;
    }

    /** Gateway untuk tagihan baru: QiosPay diutamakan, lalu Duitku, lalu Midtrans, selain itu demo. */
    private function gateway(): string
    {
        return match (true) {
            (bool) config('services.qiospay.enabled', false)  => 'qiospay',
            (bool) config('services.duitku.enabled', false)   => 'duitku',
            (bool) config('services.midtrans.enabled', false) => 'midtrans',
            default                                           => 'demo',
        };
    }

    /** Kunci gateway ini terisi, jadi callback & cek statusnya bisa dipercaya (tidak peduli dipakai untuk tagihan baru atau tidak). */
    public function accepts(string $gateway): bool
    {
        return match ($gateway) {
            'qiospay'  => filled(config('services.qiospay.api_key')),
            'duitku'   => filled(config('services.duitku.api_key')) && filled(config('services.duitku.merchant_code')),
            'midtrans' => filled(config('services.midtrans.server_key')),
            default    => false,
        };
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

    /** Kirim ke gateway; null = tidak tersambung / kelamaan (diperlakukan sama dengan ditolak, supaya tagihannya tidak menggantung). */
    private function send(callable $request, bool $report = true): ?Response
    {
        try {
            return $request();
        } catch (ConnectionException $e) {
            if ($report) {
                report($e);
            }

            return null;
        }
    }

    /** Buat transaksi Snap; token & URL halaman bayar disimpan di payment. */
    private function createSnapTransaction(Payment $payment, Tenant $tenant, string $planName): void
    {
        $owner = $tenant->owner;
        $response = $this->send(fn () => Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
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
            ]));

        if (! $response?->successful() || ! $response->json('token')) {
            Log::warning('Midtrans Snap gagal', ['order_id' => $payment->order_id, 'status' => $response?->status(), 'body' => $response?->json()]);
            $payment->forceFill(['status' => 'failed'])->save();
            abort(502, self::UNAVAILABLE);
        }

        $payment->forceFill([
            'snap_token'   => $response->json('token'),
            'redirect_url' => $response->json('redirect_url'),
        ])->save();
    }

    /**
     * Buat invoice Duitku POP; URL halaman bayar & reference disimpan di payment.
     * Signature header: HMAC-SHA256(merchantCode + timestamp, apiKey), timestamp dalam milidetik.
     */
    private function createDuitkuInvoice(Payment $payment, Tenant $tenant, string $planName): void
    {
        $owner = $tenant->owner;
        $merchantCode = (string) config('services.duitku.merchant_code');
        $timestamp = (string) (int) round(microtime(true) * 1000);

        $response = $this->send(fn () => Http::withHeaders([
                'x-duitku-signature'    => hash_hmac('sha256', $merchantCode.$timestamp, (string) config('services.duitku.api_key')),
                'x-duitku-timestamp'    => $timestamp,
                'x-duitku-merchantcode' => $merchantCode,
            ])
            ->acceptJson()
            ->timeout(15)
            ->post($this->duitkuApiUrl().'/api/merchant/createInvoice', array_filter([
                'paymentAmount'   => $payment->amount,
                'merchantOrderId' => $payment->order_id,
                'productDetails'  => mb_substr('Tosellba '.$planName.' '.$payment->days.' hari'.($payment->discount ? ' (voucher)' : ''), 0, 255),
                'email'           => $owner?->email ?: config('mail.from.address'),
                'phoneNumber'     => $owner?->phone ?: $tenant->phone,
                'customerVaName'  => mb_substr($tenant->name, 0, 20),
                'callbackUrl'     => route('billing.duitku.callback'),
                'returnUrl'       => route('billing.finish'),
                'expiryPeriod'    => Payment::EXPIRES_HOURS * 60,
                // Diisi (mis. QRIS): pembeli langsung ke metode itu tanpa memilih
                'paymentMethod'   => config('services.duitku.payment_method'),
            ], fn ($v) => $v !== null && $v !== '')));

        if (! $response?->successful() || $response->json('statusCode') !== '00' || ! $response->json('paymentUrl')) {
            Log::warning('Duitku createInvoice gagal', ['order_id' => $payment->order_id, 'status' => $response?->status(), 'body' => $response?->json() ?? $response?->body()]);
            $payment->forceFill(['status' => 'failed'])->save();
            abort(502, self::UNAVAILABLE);
        }

        $payment->forceFill([
            'reference'    => mb_substr((string) $response->json('reference'), 0, 64) ?: null,
            'redirect_url' => $response->json('paymentUrl'),
        ])->save();
    }

    /**
     * Tagihan QiosPay (Closed Payment): nominal + kode unik, satu QR untuk satu transaksi.
     * ref_id = order_id kita; pay_url = halaman bayar QRIS QiosPay.
     */
    private function createQiospayInvoice(Payment $payment): void
    {
        $response = $this->send(fn () => $this->qiospay()->post('/v1/invoices', [
                'amount'       => $payment->amount,
                'ref_id'       => $payment->order_id,
                'callback_url' => route('billing.qiospay.callback'),
                'redirect_url' => route('billing.finish', ['order_id' => $payment->order_id]),
            ]));

        $data = $response?->successful() ? ($response->json('data') ?? $response->json()) : null;
        if (! is_array($data) || empty($data['pay_url']) || empty($data['id'])) {
            Log::warning('QiosPay createInvoice gagal', ['order_id' => $payment->order_id, 'status' => $response?->status(), 'body' => $response?->json() ?? $response?->body()]);
            $payment->forceFill(['status' => 'failed'])->save();
            abort(502, self::UNAVAILABLE);
        }

        $payment->forceFill([
            'reference'      => mb_substr((string) $data['id'], 0, 64),
            'redirect_url'   => $data['pay_url'],
            'gateway_status' => mb_substr((string) ($data['status'] ?? ''), 0, 30) ?: null,
            'payment_type'   => 'qris',
        ])->save();
    }

    /**
     * Callback QiosPay: header X-QiosPay-Signature "t=<unix>,v1=<hex>", v1 = HMAC-SHA256("t.body", webhook secret).
     * Umur timestamp dibatasi (anti kirim ulang). Event sandbox hanya sah dengan secret whsec_test_….
     *
     * @return Payment|false|null  false = tanda tangan tidak sah; null = sah tapi bukan tagihan kita
     */
    public function handleQiospayCallback(string $rawBody, string $signatureHeader): Payment|false|null
    {
        $secret = (string) config('services.qiospay.webhook_secret');
        $parts = [];
        foreach (explode(',', $signatureHeader) as $p) {
            $kv = explode('=', trim($p), 2);
            if (count($kv) === 2) {
                $parts[$kv[0]] = $kv[1];
            }
        }
        if ($secret === '' || empty($parts['t']) || empty($parts['v1']) || abs(time() - (int) $parts['t']) > 600
            || ! hash_equals(hash_hmac('sha256', $parts['t'].'.'.$rawBody, $secret), $parts['v1'])) {
            return false;
        }

        $event = json_decode($rawBody, true);
        if (! is_array($event)) {
            return false;
        }
        $isTest = ($event['mode'] ?? '') === 'test' || ($event['data']['mode'] ?? '') === 'test';
        if ($isTest && ! str_starts_with($secret, 'whsec_test_')) {
            return false;
        }

        $data = is_array($event['data'] ?? null) ? $event['data'] : $event;
        // Callback tidak punya TenantContext → query tidak ter-scope tenant, cari langsung lewat order_id
        $payment = Payment::where('order_id', (string) ($data['ref_id'] ?? ''))->where('gateway', 'qiospay')->first();
        if (! $payment) {
            return null;
        }

        // Event sudah bertanda tangan: "paid" dengan nominal dasar yang sama langsung diterima.
        // Selain itu (status lain / isi tidak lengkap) status resminya ditanyakan ke QiosPay.
        $status = strtolower((string) ($data['status'] ?? ''));
        if ($status === 'paid' && (int) round((float) ($data['amount'] ?? -1)) === (int) $payment->amount) {
            $payment->forceFill(['gateway_status' => 'paid'])->save();
            $this->markPaid($payment);

            return $payment->fresh();
        }

        return $this->syncStatus($payment);
    }

    /**
     * Cek status ke gateway. Tidak tersambung, kunci ditolak, atau server mereka galat = "belum ada kabar":
     * tagihan dibiarkan apa adanya. Tidak dicatat sebagai error karena halaman status mengeceknya tiap 5 detik.
     */
    private function askStatus(callable $request): ?Response
    {
        $response = $this->send($request, report: false);
        $this->gatewayAnswered = $response !== null && ! $response->serverError()
            && ! in_array($response->status(), [401, 403, 408, 429], true);

        return $this->gatewayAnswered ? $response : null;
    }

    /** Cek status tagihan QiosPay. Nominal dasar (tanpa kode unik) harus sama dengan tagihan kita. */
    private function syncQiospay(Payment $payment): void
    {
        $response = $this->askStatus(fn () => $this->qiospay()->get('/v1/invoices/'.rawurlencode($payment->reference ?: $payment->order_id)));
        $data = $response?->successful() ? ($response->json('data') ?? $response->json()) : null;
        if (! is_array($data) || (string) ($data['ref_id'] ?? $payment->order_id) !== $payment->order_id
            || (int) round((float) ($data['amount'] ?? -1)) !== (int) $payment->amount) {
            return;
        }

        $status = strtolower((string) ($data['status'] ?? ''));
        $payment->forceFill(['gateway_status' => mb_substr($status, 0, 30) ?: null])->save();
        if ($status === 'paid') {
            $this->markPaid($payment);
        } elseif (in_array($status, ['expired', 'cancelled', 'canceled', 'failed'], true)) {
            $this->markFailed($payment);
        }
    }

    private function qiospay(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.qiospay.base_url', 'https://my.qiospay.com'), '/'))
            ->withToken(trim((string) config('services.qiospay.api_key')))
            ->acceptJson()->asJson()->timeout(15)->connectTimeout(10);
    }

    /**
     * Callback Duitku (POST form). Signature = HMAC-SHA256(merchantCode + amount + merchantOrderId, apiKey);
     * nominal dicocokkan dengan tagihan. resultCode 00 = lunas; selain itu status dipastikan lewat cek status.
     *
     * @return Payment|null  null = tanda tangan/nominal tidak valid
     */
    public function handleDuitkuCallback(array $data): ?Payment
    {
        // Kunci kosong = tanda tangan bisa dihitung siapa saja
        if (! $this->accepts('duitku')) {
            return null;
        }

        $merchantCode = (string) ($data['merchantCode'] ?? '');
        $amount = (string) ($data['amount'] ?? '');
        $orderId = (string) ($data['merchantOrderId'] ?? '');
        $expected = hash_hmac('sha256', $merchantCode.$amount.$orderId, (string) config('services.duitku.api_key'));
        if ($orderId === '' || $merchantCode !== (string) config('services.duitku.merchant_code')
            || ! hash_equals($expected, strtolower((string) ($data['signature'] ?? '')))) {
            return null;
        }

        // Callback tidak punya TenantContext → query tidak ter-scope tenant, cari langsung lewat order_id
        $payment = Payment::where('order_id', $orderId)->where('gateway', 'duitku')->first();
        if (! $payment || (int) round((float) $amount) !== (int) $payment->amount) {
            return null;
        }

        $resultCode = (string) ($data['resultCode'] ?? '');
        $payment->forceFill([
            'gateway_status' => $resultCode ?: null,
            'payment_type'   => mb_substr((string) ($data['paymentCode'] ?? ''), 0, 40) ?: $payment->payment_type,
            'reference'      => mb_substr((string) ($data['reference'] ?? ''), 0, 64) ?: $payment->reference,
        ])->save();

        if ($resultCode === '00') {
            $this->markPaid($payment);
        } else {
            // Kode gagal di dokumentasi Duitku tidak konsisten (01/02): tanya status resminya sekali
            $payment = $this->syncStatus($payment);
        }

        return $payment->fresh();
    }

    /** Cek status Duitku. Duitku melarang pemanggilan berulang otomatis, jadi dipanggil hemat. */
    private function syncDuitku(Payment $payment): void
    {
        $merchantCode = (string) config('services.duitku.merchant_code');
        $response = $this->askStatus(fn () => Http::acceptJson()->timeout(10)->post($this->duitkuStatusUrl(), [
            'merchantCode'    => $merchantCode,
            'merchantOrderId' => $payment->order_id,
            'signature'       => hash_hmac('sha256', $merchantCode.$payment->order_id, (string) config('services.duitku.api_key')),
        ]));

        if (! $response?->successful() || (int) round((float) $response->json('amount', 0)) !== (int) $payment->amount) {
            return;
        }

        $status = (string) $response->json('statusCode');
        $payment->forceFill(['gateway_status' => $status ?: null])->save();
        if ($status === '00') {
            $this->markPaid($payment);
        } elseif ($status === '02') {
            $this->markFailed($payment);
        }
    }

    private function duitkuApiUrl(): string
    {
        return config('services.duitku.sandbox', true) ? 'https://api-sandbox.duitku.com' : 'https://api-prod.duitku.com';
    }

    private function duitkuStatusUrl(): string
    {
        return config('services.duitku.sandbox', true)
            ? 'https://sandbox.duitku.com/webapi/api/merchant/transactionStatus'
            : 'https://passport.duitku.com/webapi/api/merchant/transactionStatus';
    }

    /**
     * Webhook Midtrans (HTTP notification). Tanda tangan diverifikasi dengan server key,
     * nominal dicocokkan dengan tagihan — data dari luar tidak dipercaya mentah.
     *
     * @return Payment|null  null = tanda tangan/nominal tidak valid
     */
    public function handleNotification(array $data): ?Payment
    {
        // Kunci kosong = tanda tangan bisa dihitung siapa saja
        if (! $this->accepts('midtrans')) {
            return null;
        }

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

    /**
     * Tagihan yang masih bisa dibayar untuk paket ini (gateway yang sama, belum kedaluwarsa).
     * Checkout memakainya lagi supaya pemilik yang sudah transfer tidak diberi nomor bayar baru lalu membayar dua kali.
     * QiosPay ditanya dulu: kalau ternyata sudah lunas, tagihannya dikembalikan dengan status 'paid' (jangan ditagih lagi).
     */
    public function resumable(Tenant $tenant, string $plan): ?Payment
    {
        $payment = Payment::where('tenant_id', $tenant->id)->where('plan', $plan)
            ->where('gateway', $this->gateway())->where('status', 'pending')
            ->where('created_at', '>', now()->subHours(Payment::EXPIRES_HOURS))
            // Tanpa halaman bayar = gateway-nya dulu gagal tersambung: buat tagihan baru, bukan melanjutkan yang buntu
            ->when($this->gateway() !== 'demo', fn ($q) => $q->whereNotNull('redirect_url'))
            ->latest('id')->first();

        // QR QiosPay bisa kedaluwarsa lebih cepat dari batas kita: pastikan masih bisa dibayar
        if ($payment?->gateway === 'qiospay') {
            $payment = $this->syncStatus($payment);
            return in_array($payment->status, ['pending', 'paid'], true) ? $payment : null;
        }

        return $payment;
    }

    /**
     * Tanya status ke gateway (halaman selesai bayar / webhook terlewat).
     * Order yang sudah "diganti" (cancelled) ikut dicek: kalau ternyata tetap dibayar, paket harus aktif.
     */
    public function syncStatus(Payment $payment): Payment
    {
        $this->gatewayAnswered = true;
        if (! in_array($payment->status, ['pending', 'cancelled'], true) || ! $this->accepts($payment->gateway)) {
            return $payment;
        }

        match ($payment->gateway) {
            'duitku'   => $this->syncDuitku($payment),
            'qiospay'  => $this->syncQiospay($payment),
            'midtrans' => $this->syncMidtrans($payment),
        };

        return $payment->fresh();
    }

    private function syncMidtrans(Payment $payment): void
    {
        $response = $this->askStatus(fn () => Http::withBasicAuth((string) config('services.midtrans.server_key'), '')
            ->acceptJson()->timeout(10)
            ->get($this->apiUrl().'/'.$payment->order_id.'/status'));

        // 404 = pembeli belum memilih metode bayar di halaman Snap
        if ($response?->successful() && (int) round((float) $response->json('gross_amount', 0)) === (int) $payment->amount) {
            $this->apply($payment, $response->json());
        }
    }

    private function apply(Payment $payment, array $data): void
    {
        $status = (string) ($data['transaction_status'] ?? '');
        $refunded = in_array($status, [...Payment::REFUNDED, ...Payment::PARTLY_REFUNDED], true);
        // Notifikasi "lunas" yang terkirim ulang tidak menghapus catatan bahwa uangnya sudah dikembalikan
        if ($payment->isRefunded() && ! $refunded) {
            return;
        }
        $payment->forceFill([
            'gateway_status' => mb_substr($status, 0, 30) ?: null,
            'payment_type'   => mb_substr((string) ($data['payment_type'] ?? ''), 0, 40) ?: $payment->payment_type,
        ])->save();

        // Kartu kredit "challenge" belum dianggap lunas
        if (in_array($status, self::PAID, true) && ($data['fraud_status'] ?? 'accept') === 'accept') {
            $this->markPaid($payment);
        } elseif ($payment->isRefunded()) {
            // Paketnya tidak dicabut otomatis: panel admin menandainya, tim yang memutuskan
            Log::warning('Pembayaran langganan dikembalikan', ['order_id' => $payment->order_id, 'tenant_id' => $payment->tenant_id, 'status' => $status]);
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

            $tenant->forceFill([
                'subscription_plan'    => $locked->plan,
                // Suspend hanya dicabut tim Tosellba. Pembayaran yang telanjur masuk tetap menambah masa aktif
                'subscription_status'  => $tenant->isSuspended() ? Tenant::SUSPENDED : 'active',
                'trial_ends_at'        => null,
                'subscription_ends_at' => $tenant->paidUntil($locked->days ?: 30),
            ])->save();

            // Sekarang sudah berlangganan: tagihan lain dengan voucher "khusus pelanggan baru" tidak ditawarkan lagi
            Payment::withoutGlobalScope('tenant')->where('status', 'pending')->whereKeyNot($locked->id)
                ->whereIn('tenant_id', Tenant::where('owner_user_id', $tenant->owner_user_id)->select('id'))
                ->whereIn('voucher_id', Voucher::where('new_only', true)->select('id'))
                ->get()->each(fn (Payment $p) => $this->cancel($p));
        });
        $payment->refresh();
    }

    public function markFailed(Payment $payment): void
    {
        if ($payment->status !== 'pending') return;
        $payment->forceFill(['status' => 'failed'])->save();
    }
}

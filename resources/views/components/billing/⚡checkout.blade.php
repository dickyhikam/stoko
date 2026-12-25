<?php

use App\Models\Payment;
use App\Models\Voucher;
use App\Services\PaymentService;
use App\Services\VoucherService;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;

new
#[Layout('components.layouts.guest')]
#[Title('Bayar Paket')]
class extends Component
{
    #[Locked]
    public string $plan = '';

    /** Order yang sedang ditagih. null = voucher menutup seluruh tagihan (belum diaktifkan). */
    public ?Payment $payment = null;
    public ?array $planConfig = null;

    /** Voucher yang sedang dipasang. */
    #[Locked]
    public ?int $voucherId = null;

    /** Isi kolom kode voucher. */
    public string $code = '';

    /** Tagihan lama yang masih berlaku dipakai lagi (bukan tagihan baru). */
    #[Locked]
    public bool $resumed = false;

    /** Gateway sedang tidak bisa membuat tagihan: ditampilkan di sini dengan tombol coba lagi, bukan halaman galat. */
    #[Locked]
    public bool $gatewayDown = false;

    public function mount(PaymentService $service, VoucherService $vouchers, ?string $plan = null): void
    {
        $this->plan = $plan ?: \App\Support\Query::text('plan');
        $this->planConfig = PlanLimits::plan($this->plan);

        if (! $this->planConfig || ! array_key_exists($this->plan, PlanLimits::paidPlans())) {
            abort(422, 'Paket tidak valid.');
        }

        // Disuspend: membayar tidak membukanya lagi, jadi jangan tawarkan tagihan
        if (TenantContext::current()->isSuspended()) {
            $this->redirectRoute('billing.expired', navigate: false);
            return;
        }

        // "Lanjut bayar" dari Riwayat Pembayaran: pakai tagihan lama yang masih berlaku, bukan bikin tagihan baru
        $resume = Payment::with('voucher:id,code')->where('order_id', \App\Support\Query::text('order'))->first();
        if ($resume?->isAwaitingPayment() && $resume->plan === $this->plan) {
            $this->payment = $resume;
            $this->voucherId = $resume->voucher_id;
            $this->code = $resume->voucher?->code ?? '';
            return;
        }

        // Checkout dibuka lagi (habis transfer, tab lain, tombol kembali): lanjutkan tagihan yang masih berlaku,
        // jangan buat nomor bayar baru. Pemilik yang sudah transfer tidak boleh sampai membayar dua kali.
        if (! request()->filled('voucher') && ($open = $service->resumable(TenantContext::current(), $this->plan))) {
            if ($open->status === 'paid') {
                $this->showPaid($open);
                return;
            }
            $this->payment = $open->load('voucher:id,code');
            $this->voucherId = $open->voucher_id;
            $this->code = $open->voucher?->code ?? '';
            $this->resumed = true;
            return;
        }

        // Link dari tim (…/billing/checkout?plan=lengkap&voucher=KODE) atau dari halaman Paket: langsung dipasang
        $this->code = Voucher::normalize(\App\Support\Query::text('voucher'));
        if ($this->code !== '') {
            try {
                $this->voucherId = $vouchers->resolve($this->code, TenantContext::current(), $this->plan)->id;
            } catch (ValidationException $e) {
                $this->addError('code', collect($e->errors())->flatten()->first());
            }
        }

        $this->prepareOrDropVoucher($service);
    }

    protected function prepareOrDropVoucher(PaymentService $service): void
    {
        try {
            $this->prepare($service);
        } catch (ValidationException $e) {
            // Jatah voucher keburu dipakai orang lain: tampilkan harga biasa beserta alasannya
            $this->voucherId = null;
            $this->prepare($service);
            $this->addError('code', collect($e->errors())->flatten()->first());
        }
    }

    /** Tagihan lama ternyata sudah dibayar: tunjukkan "berhasil", jangan tagih lagi. */
    protected function showPaid(Payment $payment): void
    {
        $this->payment = $payment;
        $this->redirect(route('billing.finish', [$payment->gateway === 'duitku' ? 'merchantOrderId' : 'order_id' => $payment->order_id]));
    }

    /**
     * Buat order sesuai voucher. Tagihan Rp 0 baru dicatat saat tombol Aktifkan ditekan;
     * tanpa jalur bayar (gateway belum dipasang) halaman tetap terbuka supaya voucher bisa dipakai.
     */
    protected function prepare(PaymentService $service): void
    {
        $tenant = TenantContext::current();
        $voucher = $this->voucher();
        $free = $voucher && $voucher->quote(PlanLimits::price($this->plan, $tenant))['amount'] === 0;

        $this->gatewayDown = false;
        $this->payment = $free || ! $service->available() ? null : $this->bill($service, $voucher);
        $this->resumed = false;
        if ($this->payment?->status === 'paid') {
            $this->showPaid($this->payment);
        }
    }

    /** null = gateway menolak atau tidak menjawab (lihat gatewayDown). */
    protected function bill(PaymentService $service, ?Voucher $voucher): ?Payment
    {
        try {
            return $service->createCheckout(TenantContext::current(), $this->plan, $voucher);
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 502) {
                throw $e;
            }
            $this->gatewayDown = true;

            return null;
        }
    }

    /** Tombol "Coba lagi" setelah gateway gagal membuat tagihan. */
    public function retryBill(PaymentService $service): void
    {
        if (! $this->payment) {
            $this->resetErrorBag();
            $this->prepareOrDropVoucher($service);
        }
    }

    protected function voucher(): ?Voucher
    {
        return $this->voucherId ? Voucher::find($this->voucherId) : null;
    }

    public function applyVoucher(PaymentService $service, VoucherService $vouchers): void
    {
        $this->validate(['code' => ['required', 'string', 'max:30']], [], ['code' => 'Kode voucher']);

        $voucher = $vouchers->resolve($this->code, TenantContext::current(), $this->plan);
        $this->code = $voucher->code;
        if ($voucher->id === $this->voucherId) {
            return;
        }

        $old = $this->payment;
        $previous = $this->voucherId;
        $this->voucherId = $voucher->id;
        try {
            $this->prepare($service);
        } catch (ValidationException $e) {
            $this->voucherId = $previous;
            throw $e;
        }
        if ($old && $this->gatewayDown) {
            // Tagihan sebelumnya masih bisa dibayar: jangan sampai hilang karena yang baru gagal dibuat
            [$this->payment, $this->voucherId, $this->gatewayDown] = [$old, $previous, false];
            $this->addError('code', 'Voucher belum bisa dipasang. '.PaymentService::UNAVAILABLE);
            return;
        }
        if ($old && ! $old->is($this->payment)) {
            $service->cancel($old->fresh());
        }
    }

    public function removeVoucher(PaymentService $service): void
    {
        if (! $this->voucherId) {
            return;
        }
        $old = $this->payment;
        $previous = [$this->voucherId, $this->code];
        $this->voucherId = null;
        $this->code = '';
        $this->resetErrorBag();
        $this->prepare($service);
        if ($old && $this->gatewayDown) {
            [$this->payment, $this->gatewayDown] = [$old, false];
            [$this->voucherId, $this->code] = $previous;
            $this->dispatch('toast', message: 'Voucher belum bisa dilepas. '.PaymentService::UNAVAILABLE, type: 'error');
            return;
        }
        $service->cancel($old?->fresh());
    }

    /** Voucher menutup seluruh tagihan: paket langsung aktif tanpa pembayaran. */
    public function activateFree(PaymentService $service): void
    {
        $voucher = $this->voucher();
        abort_unless($voucher && ! $this->payment, 403);
        abort_unless($voucher->quote(PlanLimits::price($this->plan, TenantContext::current()))['amount'] === 0 || $service->available(), 503,
            'Pembayaran belum tersedia. Hubungi tim Tosellba.');

        $payment = $this->bill($service, $voucher);
        if ($payment?->status !== 'paid') {
            // Harga berubah sejak halaman dibuka dan voucher tidak lagi menutup semuanya
            $this->payment = $payment;
            return;
        }

        session()->flash('toast', ['type' => 'success', 'message' => 'Voucher dipakai · Paket '.$this->planConfig['name']
            .' aktif sampai '.$payment->tenant->subscription_ends_at->translatedFormat('j M Y')]);
        $this->redirectRoute('more.plan', navigate: false);
    }

    public function markPaidDemo(PaymentService $service): void
    {
        abort_unless((bool) config('services.payments.demo_enabled', false), 403,
            'Pembayaran demo tidak aktif.');

        $payment = $this->payment?->fresh();
        abort_unless($payment && $payment->gateway === 'demo', 403,
            'Payment tidak valid.');
        abort_unless($payment->tenant_id === TenantContext::id(), 403,
            'Payment tidak valid.');

        $service->markPaid($payment);
        $this->redirectRoute('dashboard', navigate: false);
    }

    public function with(): array
    {
        $pricing = PlanLimits::pricing($this->plan, TenantContext::current());
        $voucher = $this->voucher();
        // Nominal yang sudah dikunci di order lebih dipercaya daripada hitungan ulang
        $quote = $this->payment
            ? ['discount' => $this->payment->discount, 'amount' => $this->payment->amount, 'days' => $this->payment->days]
            : ($voucher?->quote($pricing['price']) ?? ['discount' => 0, 'amount' => $pricing['price'], 'days' => 30]);

        // Tagihan yang sudah lunas: masa aktifnya sudah bertambah, jangan dihitung dua kali
        $until = $this->payment?->status === 'paid' ? null : TenantContext::current()->paidUntil($quote['days']);

        return compact('pricing', 'voucher', 'quote', 'until');
    }
};
?>

@php $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp

@push('head')
    @include('partials.font')
@endpush

<div class="min-h-screen flex items-start sm:items-center justify-center bg-bg font-display px-5 py-10">
    <div class="w-full max-w-md">
        <div class="flex items-center gap-2 mb-5">
            {{-- Tujuan tetap: url()->previous() menunjuk ke halaman ini sendiri setelah voucher dipasang --}}
            <a href="{{ route('more.plan') }}" aria-label="Kembali ke Paket Langganan" class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="font-semibold">Bayar Paket</div>
        </div>

        @if($resumed && $payment)
            <div class="mb-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-[13px] px-4 py-3">
                <div class="font-semibold">Melanjutkan tagihan {{ $payment->created_at->translatedFormat('j M, H:i') }}</div>
                <p class="mt-0.5">Nomor bayarnya sama seperti sebelumnya, jadi tidak ada tagihan dobel. Sudah membayar?
                    <a href="{{ route('billing.finish', [$payment->gateway === 'duitku' ? 'merchantOrderId' : 'order_id' => $payment->order_id]) }}"
                       class="font-semibold underline decoration-amber-400 underline-offset-2">Cek status pembayaran</a>.</p>
            </div>
        @endif

        <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-5">
            <div class="text-sm text-muted">Paket dipilih</div>
            <div class="mt-1 text-[24px] font-bold tracking-[-0.02em]">{{ $planConfig['name'] }}</div>
            <div class="text-muted text-[13px]">{{ $planConfig['desc'] }}</div>

            <div class="mt-4 border-t border-line pt-4 space-y-2.5 text-[14px]">
                <div class="flex items-start justify-between gap-3">
                    <span class="text-muted">Paket {{ $planConfig['name'] }} · 30 hari</span>
                    <span class="text-right">
                        @if($pricing['discounted'])
                            <span class="block text-xs text-muted line-through">{{ $rp($pricing['normal']) }}</span>
                        @endif
                        <span class="font-semibold">{{ $rp($pricing['price']) }}</span>
                    </span>
                </div>

                @if($voucher)
                    <div class="flex items-start justify-between gap-3">
                        <span class="min-w-0">
                            <span class="inline-flex items-center gap-1.5 h-7 pl-2 pr-1 rounded-full bg-zest-soft border border-zest text-[12px] font-bold text-forest-900 whitespace-nowrap">
                                <x-icon name="ticket" class="w-3.5 h-3.5 shrink-0" /> <span class="font-mono tracking-wide">{{ $voucher->code }}</span>
                                <button type="button" wire:click="removeVoucher" wire:loading.attr="disabled" aria-label="Lepas voucher"
                                        class="w-5 h-5 shrink-0 rounded-full hover:bg-forest-900/10 flex items-center justify-center"><x-icon name="x" class="w-3 h-3" stroke="2.4" /></button>
                            </span>
                            <span class="mt-1 block text-[12px] text-muted">{{ $voucher->summary() }}</span>
                        </span>
                        <span class="shrink-0 pt-1 font-semibold text-primary">
                            {{ $voucher->isFreeDays() ? 'Gratis' : '−'.$rp($quote['discount']) }}
                        </span>
                    </div>
                @endif

                <div class="pt-2.5 border-t border-dashed border-line flex items-center justify-between">
                    <div class="text-sm text-muted">Total Bayar <span class="text-xs">/ {{ $quote['days'] }} hari</span></div>
                    {{-- Nominal tagihan yang sebenarnya (sudah dikunci di payment) --}}
                    <div class="text-[24px] font-bold tracking-[-0.02em] text-primary">{{ $rp($quote['amount']) }}</div>
                </div>
                @if($until)
                    <p class="text-[12px] text-muted">
                        Kalau {{ $quote['amount'] === 0 ? 'diaktifkan' : 'dibayar' }} hari ini, paket aktif sampai <span class="font-semibold text-ink">{{ $until->translatedFormat('j F Y') }}</span>{{ $until->gt(now()->addDays($quote['days'] + 1)) ? ', sudah termasuk sisa '.(TenantContext::current()->isOnTrial() ? 'trial' : 'masa aktif').' Anda' : '' }}.
                    </p>
                @endif
            </div>
            @if($pricing['discounted'])
                <div class="mt-2 text-[12px] text-primary">
                    {{ $pricing['locked'] ? 'Harga perkenalan Anda tetap berlaku.' : $pricing['label'].' s.d. '.$pricing['until']->translatedFormat('j F Y').', tetap berlaku saat perpanjang.' }}
                </div>
            @endif

            {{-- Kode voucher --}}
            @unless($voucher)
                <div x-data="{ open: @js($code !== '' || $errors->has('code')) }" class="mt-4 pt-4 border-t border-line">
                    <button type="button" x-show="!open" @click="open = true; $nextTick(() => $refs.code.focus())"
                            class="inline-flex items-center gap-2 text-[13px] font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">
                        <x-icon name="ticket" class="w-4 h-4" /> Punya kode voucher?
                    </button>
                    <form novalidate x-show="open" x-cloak wire:submit="applyVoucher">
                        <label for="voucher-code" class="text-[13px] font-semibold">Kode voucher</label>
                        <div class="mt-1.5 flex gap-2">
                            <input id="voucher-code" x-ref="code" type="text" wire:model="code" maxlength="30" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                   placeholder="Contoh: TSB-HEMAT50"
                                   class="min-w-0 flex-1 h-11 rounded-2xl border-forest-900/10 bg-canvas px-4 font-mono uppercase tracking-wide text-[14px] placeholder:normal-case placeholder:tracking-normal placeholder:font-sans focus:border-forest-700 focus:ring-4 focus:ring-zest/40
                                          @error('code') border-rose-300 bg-rose-50/50 @enderror">
                            <button type="submit" wire:loading.attr="disabled" wire:target="applyVoucher"
                                    class="tap shrink-0 h-11 px-5 rounded-lg bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">
                                <span wire:loading.remove wire:target="applyVoucher">Pakai</span>
                                <span wire:loading wire:target="applyVoucher">Cek…</span>
                            </button>
                        </div>
                        @error('code')<p data-error="code" class="mt-1.5 text-[12px] text-rose-600">{{ $message }}</p>@enderror
                    </form>
                </div>
            @endunless

            @if($payment)
                <div class="mt-4 text-xs text-muted">
                    Order ID: <span class="font-mono">{{ $payment->order_id }}</span>
                </div>
            @endif
        </div>

        @if(! $payment && $quote['amount'] === 0)
            {{-- Voucher menutup seluruh tagihan --}}
            <button wire:click="activateFree" wire:loading.attr="disabled" wire:target="activateFree"
                    class="tap mt-4 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold disabled:opacity-60">
                <span wire:loading.remove wire:target="activateFree">Aktifkan Paket {{ $planConfig['name'] }} {{ $quote['days'] }} Hari</span>
                <span wire:loading wire:target="activateFree">Mengaktifkan…</span>
            </button>
            <p class="mt-2 text-center text-[12px] text-muted">Tanpa pembayaran. Masa aktif ditambahkan ke paket Anda sekarang.</p>
        @elseif($payment?->gateway === 'demo' && config('services.payments.demo_enabled'))
            <div class="mt-4 rounded-lg bg-info/10 border border-info/30 p-4 text-[13px] text-info">
                Mode demo: pembayaran hanya disimulasikan, tidak ada uang yang berpindah. Setelah QiosPay, Duitku, atau Midtrans dipasang, tombol bayarnya muncul di sini.
            </div>
            <button wire:click="markPaidDemo"
                    class="tap mt-3 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                    wire:loading.attr="disabled" wire:target="markPaidDemo">
                <span wire:loading.remove wire:target="markPaidDemo">Tandai Sudah Bayar</span>
                <span wire:loading wire:target="markPaidDemo">Memproses…</span>
            </button>
        @elseif($payment?->redirect_url)
            {{-- Halaman bayar QiosPay / Duitku / Midtrans (QRIS, e-wallet, VA, kartu). Setelah bayar kembali ke billing.finish --}}
            @php $popup = $payment->gateway === 'duitku' && $payment->reference; @endphp
            @if($popup)
                {{-- Duitku POP: halaman bayar tampil sebagai popup di sini. Status lunas tetap dari callback server;
                     kalau script gagal dimuat, link di bawah tetap membuka halaman Duitku --}}
                @assets
                    <script src="{{ config('services.duitku.sandbox', true) ? 'https://app-sandbox.duitku.com/lib/js/duitku.js' : 'https://app-prod.duitku.com/lib/js/duitku.js' }}"></script>
                @endassets
            @endif
            <div x-data="{ error: '' }">
                <a href="{{ $payment->redirect_url }}"
                   @if($popup)
                       @click="if (window.checkout?.process) { $event.preventDefault(); error = ''; checkout.process(@js($payment->reference), {
                           defaultLanguage: 'id',
                           successEvent: () => window.location = @js(route('billing.finish', ['merchantOrderId' => $payment->order_id])),
                           pendingEvent: () => window.location = @js(route('billing.finish', ['merchantOrderId' => $payment->order_id])),
                           errorEvent: () => error = 'Pembayaran gagal. Coba lagi atau pilih metode lain.',
                       }) }"
                   @endif
                   class="tap mt-4 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold flex items-center justify-center">
                    Lanjut Bayar
                </a>
                <p x-show="error" x-cloak x-text="error" class="mt-2 text-center text-[12px] text-rose-600"></p>
            </div>
            @if($payment->gateway === 'qiospay')
                <p class="mt-2 text-center text-[12px] text-muted">Bayar dengan QRIS dari aplikasi e-wallet atau m-banking apa pun. Nominal ditambah kode unik beberapa rupiah supaya pembayaran Anda dikenali otomatis. Diproses oleh QiosPay.</p>
            @elseif($payment->gateway === 'duitku' && in_array(config('services.duitku.payment_method'), ['SP', 'NQ', 'SQ'], true))
                <p class="mt-2 text-center text-[12px] text-muted">Bayar dengan QRIS dari aplikasi e-wallet atau m-banking apa pun. Diproses oleh Duitku.</p>
            @else
                <p class="mt-2 text-center text-[12px] text-muted">QRIS, e-wallet, transfer bank (VA), atau kartu. Diproses oleh {{ $payment->gatewayName() }}.</p>
            @endif
        @elseif($gatewayDown)
            <div role="alert" class="mt-4 rounded-lg bg-amber-50 border border-amber-200 p-4 text-[13px] text-amber-900">
                <div class="font-semibold">Halaman pembayaran belum bisa dibuka</div>
                <p class="mt-0.5">Layanan pembayaran sedang gangguan. Anda belum membayar apa-apa. Coba lagi beberapa saat.</p>
            </div>
            <button type="button" wire:click="retryBill" wire:loading.attr="disabled" wire:target="retryBill"
                    class="tap mt-3 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold disabled:opacity-60">
                <span wire:loading.remove wire:target="retryBill">Coba lagi</span>
                <span wire:loading wire:target="retryBill">Menghubungi layanan pembayaran…</span>
            </button>
        @else
            {{-- Gateway belum dipasang (atau order belum punya halaman bayar) --}}
            <div class="mt-4 rounded-lg bg-warning/10 border border-warning/30 p-4 text-[13px] text-warning">
                Pembayaran online sedang disiapkan. Hubungi tim Tosellba untuk melanjutkan upgrade paket.
            </div>
        @endif
    </div>
</div>

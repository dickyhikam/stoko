<?php

use App\Models\Payment;
use App\Services\PaymentService;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Bayar Paket')]
class extends Component
{
    public string $plan = '';

    public ?Payment $payment = null;
    public ?array $planConfig = null;

    public function mount(PaymentService $service, ?string $plan = null): void
    {
        $this->plan = $plan ?: (string) request()->query('plan', '');
        $this->planConfig = PlanLimits::plan($this->plan);

        if (! $this->planConfig || $this->plan === 'trial') {
            abort(422, 'Paket tidak valid.');
        }

        $tenant = TenantContext::current();
        $this->payment = $service->createCheckout($tenant, $this->plan);
    }

    public function markPaidDemo(PaymentService $service): void
    {
        $service->markPaid($this->payment->fresh());
        $this->redirectRoute('dashboard', navigate: false);
    }
};
?>

<div class="min-h-screen flex items-start sm:items-center justify-center bg-bg px-5 py-10">
    <div class="w-full max-w-md">
        <div class="flex items-center gap-2 mb-5">
            <a href="{{ url()->previous() }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="font-semibold">Bayar Paket</div>
        </div>

        <div class="rounded-lg bg-surface border border-line p-5">
            <div class="text-sm text-muted">Paket dipilih</div>
            <div class="mt-1 text-[22px] font-semibold">{{ $planConfig['name'] }}</div>
            <div class="text-muted text-[13px]">{{ $planConfig['desc'] }}</div>

            <div class="mt-4 border-t border-line pt-4 flex items-center justify-between">
                <div class="text-sm text-muted">Total Bayar</div>
                <div class="text-[22px] font-semibold text-primary">{{ $planConfig['price_label'] }}</div>
            </div>

            <div class="mt-4 text-xs text-muted">
                Order ID: <span class="font-mono">{{ $payment->order_id }}</span>
            </div>
        </div>

        @if($payment->gateway === 'demo')
            <div class="mt-4 rounded-lg bg-info/10 border border-info/30 p-4 text-[13px] text-info">
                Mode demo: pembayaran disimulasikan. Di produksi, di sini akan muncul Midtrans Snap / Xendit Checkout.
            </div>
            <button wire:click="markPaidDemo"
                    class="tap mt-3 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                    wire:loading.attr="disabled" wire:target="markPaidDemo">
                <span wire:loading.remove wire:target="markPaidDemo">Tandai Sudah Bayar</span>
                <span wire:loading wire:target="markPaidDemo">Memproses…</span>
            </button>
        @else
            {{-- Di sini integrasi Midtrans Snap real --}}
            <button class="tap mt-4 w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                    onclick="snap.pay('{{ $payment->snap_token }}')">
                Lanjut Bayar
            </button>
        @endif
    </div>
</div>

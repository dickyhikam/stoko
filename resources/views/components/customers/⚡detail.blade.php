<?php

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Sale;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Detail Pelanggan')]
class extends Component
{
    public Customer $customer;

    public bool $showPayment = false;
    public int $payAmount = 0;
    public string $payNote = '';

    public function mount(int $id): void
    {
        $this->customer = Customer::findOrFail($id);
    }

    public function openPayment(): void
    {
        $this->reset(['payAmount', 'payNote']);
        $this->payAmount = (int) $this->customer->debt_balance;
        $this->showPayment = true;
    }

    public function recordPayment(): void
    {
        $this->validate([
            'payAmount' => ['required', 'integer', 'min:1'],
        ], [], ['payAmount' => 'Jumlah pembayaran']);

        if ($this->customer->debt_balance <= 0) {
            $this->dispatch('toast', message: 'Pelanggan tidak punya hutang', type: 'warning');
            return;
        }

        $amount = min($this->payAmount, $this->customer->debt_balance);

        DB::transaction(function () use ($amount) {
            // Alokasikan pembayaran ke sales yang belum lunas (FIFO)
            $remaining = $amount;
            $sales = $this->customer->sales()->where('is_paid_off', false)->orderBy('created_at')->get();

            foreach ($sales as $sale) {
                if ($remaining <= 0) break;

                $apply = min($remaining, (int) $sale->debt_amount);

                CustomerPayment::create([
                    'customer_id' => $this->customer->id,
                    'sale_id'     => $sale->id,
                    'user_id'     => auth()->id(),
                    'amount'      => $apply,
                    'note'        => $this->payNote ?: null,
                ]);

                $newDebt = (int) $sale->debt_amount - $apply;
                $sale->forceFill([
                    'debt_amount'  => $newDebt,
                    'paid_amount'  => $sale->paid_amount + $apply,
                    'is_paid_off'  => $newDebt <= 0,
                ])->save();

                $remaining -= $apply;
            }

            $this->customer->recalculateDebtBalance();
        });

        $this->customer->refresh();
        $this->showPayment = false;
        $this->dispatch('toast', message: 'Pembayaran tercatat');
    }

    public function with(): array
    {
        $unpaid = $this->customer->sales()
            ->where('is_paid_off', false)
            ->orderBy('created_at')
            ->get();

        $payments = CustomerPayment::where('customer_id', $this->customer->id)
            ->with('sale')
            ->latest()
            ->limit(20)
            ->get();

        return compact('unpaid', 'payments');
    }
};
?>

<div class="space-y-3">
    {{-- Header --}}
    <div class="flex items-center gap-2">
        <a href="{{ route('customers') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[20px] font-semibold leading-tight truncate">{{ $customer->name }}</h1>
            <div class="text-xs text-muted truncate">{{ $customer->phone ?: 'Tanpa nomor HP' }}</div>
        </div>
    </div>

    {{-- Saldo hutang --}}
    <div class="rounded-lg {{ $customer->debt_balance > 0 ? 'bg-warning text-white' : 'bg-primary text-white' }} p-5 shadow-soft">
        <div class="text-[11px] opacity-90">{{ $customer->debt_balance > 0 ? 'Hutang Belum Lunas' : 'Saldo Hutang' }}</div>
        <div class="text-[28px] font-semibold mt-0.5 leading-none">Rp {{ number_format($customer->debt_balance, 0, ',', '.') }}</div>
        @if($customer->debt_balance > 0)
            <button wire:click="openPayment"
                    class="tap mt-4 w-full h-11 rounded-md bg-white text-warning font-semibold">
                Catat Pembayaran
            </button>
        @else
            <div class="mt-3 text-sm opacity-90">Pelanggan lunas ✅</div>
        @endif
    </div>

    @if($customer->note)
        <div class="rounded-lg bg-surface border border-line p-3 text-sm text-muted">
            {{ $customer->note }}
        </div>
    @endif

    {{-- Transaksi belum lunas --}}
    @if($unpaid->isNotEmpty())
        <div class="rounded-lg bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Belum Lunas ({{ $unpaid->count() }})</div>
            <ul class="divide-y divide-line">
                @foreach($unpaid as $s)
                    <li class="px-4 py-3">
                        <div class="flex items-center justify-between">
                            <a href="{{ route('sales.detail', $s->id) }}" wire:navigate class="min-w-0 flex-1">
                                <div class="font-medium truncate">{{ $s->invoice_number }}</div>
                                <div class="text-xs text-muted">{{ $s->created_at->translatedFormat('d M Y') }} · Total Rp {{ number_format($s->total_amount, 0, ',', '.') }}</div>
                            </a>
                            <div class="text-right shrink-0">
                                <div class="text-[11px] text-muted">Sisa</div>
                                <div class="font-semibold text-warning text-sm">Rp {{ number_format($s->debt_amount, 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Riwayat pembayaran --}}
    @if($payments->isNotEmpty())
        <div class="rounded-lg bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Riwayat Pembayaran</div>
            <ul class="divide-y divide-line">
                @foreach($payments as $p)
                    <li class="px-4 py-3 flex items-center justify-between">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $p->created_at->translatedFormat('d M Y H:i') }}</div>
                            <div class="text-xs text-muted">{{ $p->sale?->invoice_number ?? 'Pembayaran umum' }}{{ $p->note ? ' · '.$p->note : '' }}</div>
                        </div>
                        <div class="font-semibold text-primary">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Payment modal --}}
    <div x-data x-show="$wire.showPayment" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40">
        <div x-show="$wire.showPayment"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showPayment = false"
             class="w-full sm:max-w-sm bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">
            <div class="px-5 py-3 border-b border-line font-semibold">Catat Pembayaran</div>
            <form wire:submit="recordPayment" class="px-5 py-4 space-y-3">
                <div class="rounded-md bg-surface-soft p-3 flex justify-between text-sm">
                    <span class="text-muted">Sisa hutang</span>
                    <span class="font-semibold text-warning">Rp {{ number_format($customer->debt_balance, 0, ',', '.') }}</span>
                </div>
                <label class="block">
                    <span class="text-sm font-medium">Jumlah bayar</span>
                    <div class="mt-1">
                        <x-ui.rupiah-input wireModel="payAmount" :max="$customer->debt_balance" placeholder="0" />
                    </div>
                    @error('payAmount') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                </label>
                <button type="button" wire:click="$set('payAmount', {{ $customer->debt_balance }})"
                        class="tap w-full h-10 rounded-md bg-surface-soft text-sm font-medium">
                    Bayar Semua (Rp {{ number_format($customer->debt_balance, 0, ',', '.') }})
                </button>
                <label class="block">
                    <span class="text-sm font-medium">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
                    <input type="text" wire:model.blur="payNote" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showPayment', false)" class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-md bg-primary text-white font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\LoyaltyProgram;
use App\Services\LoyaltyService;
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

    public string $pointDelta = '';
    public string $pointNote = '';

    /** Koreksi poin manual (owner/admin), mis. hadiah atau salah catat. */
    public function adjustPoints(LoyaltyService $loyalty): void
    {
        abort_unless(TenantContext::hasRole(['owner', 'admin']), 403);
        $this->validate([
            'pointDelta' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'pointNote'  => ['required', 'string', 'min:3', 'max:150'],
        ], [], ['pointDelta' => 'Jumlah poin', 'pointNote' => 'Alasan']);

        $loyalty->adjust($this->customer, (int) $this->pointDelta, $this->pointNote);
        $this->customer->refresh();
        $this->reset(['pointDelta', 'pointNote']);
        $this->dispatch('toast', message: 'Poin diperbarui');
    }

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
            // Hanya hutang dari transaksi selesai (bukan tagihan terbuka / void)
            $sales = $this->customer->sales()->completed()->where('is_paid_off', false)->orderBy('created_at')->get();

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
        $unpaid = $this->customer->sales()->completed()
            ->where('is_paid_off', false)
            ->orderBy('created_at')
            ->get();

        $payments = CustomerPayment::where('customer_id', $this->customer->id)
            ->with('sale')
            ->latest()
            ->limit(20)
            ->get();

        $loyalty = LoyaltyProgram::active();
        $pointLogs = $loyalty || $this->customer->points ? $this->customer->pointLogs()->with('sale:id,invoice_number')->limit(20)->get() : collect();
        $canManage = TenantContext::hasRole(['owner', 'admin']);

        return compact('unpaid', 'payments', 'loyalty', 'pointLogs', 'canManage');
    }
};
?>

<div class="space-y-3">
    {{-- Header --}}
    <div class="flex items-center gap-2">
        <a href="{{ route('customers') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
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

    {{-- Poin member --}}
    @if($loyalty || $customer->points)
        <div class="rounded-[22px] bg-white border border-forest-900/5 p-4">
            <div class="flex items-baseline justify-between">
                <div class="text-sm font-semibold">Poin member</div>
                <div class="text-right">
                    <div class="text-[22px] font-extrabold tracking-tight">{{ number_format($customer->points, 0, ',', '.') }} <span class="text-sm font-semibold text-muted">poin</span></div>
                    @if($loyalty)<div class="text-[11px] text-muted">≈ Rp {{ number_format($customer->points * $loyalty->point_value, 0, ',', '.') }} potongan</div>@endif
                </div>
            </div>
            @if($pointLogs->isNotEmpty())
                <ul class="mt-3 divide-y divide-forest-900/5 text-sm">
                    @foreach($pointLogs as $log)
                        <li class="py-2 flex justify-between gap-2">
                            <span class="min-w-0 truncate">{{ \App\Models\CustomerPointLog::TYPES[$log->type] ?? $log->type }} <span class="text-xs text-muted">· {{ $log->note }} · {{ $log->created_at->translatedFormat('d M') }}</span></span>
                            <span class="shrink-0 font-bold {{ $log->points < 0 ? 'text-rose-600' : 'text-forest-700' }}">{{ $log->points > 0 ? '+' : '' }}{{ $log->points }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($canManage)
                <form novalidate wire:submit="adjustPoints" class="mt-3 pt-3 border-t border-line flex flex-wrap gap-2">
                    <input type="number" wire:model="pointDelta" placeholder="+/− poin" class="w-24 h-10 rounded-xl border-forest-900/10 text-sm focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    <input type="text" wire:model="pointNote" maxlength="150" placeholder="Alasan, mis. hadiah ulang tahun" class="flex-1 min-w-[140px] h-10 rounded-xl border-forest-900/10 text-sm focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    <button type="submit" class="tap h-10 px-4 rounded-xl border border-forest-900/15 text-sm font-semibold">Koreksi</button>
                    @error('pointDelta') <div data-error="pointDelta" class="w-full text-rose-600 text-xs">{{ $message }}</div> @enderror
                    @error('pointNote') <div data-error="pointNote" class="w-full text-rose-600 text-xs">{{ $message }}</div> @enderror
                </form>
            @endif
        </div>
    @endif

    @if($customer->note)
        <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-3 text-sm text-muted">
            {{ $customer->note }}
        </div>
    @endif

    {{-- Transaksi belum lunas --}}
    @if($unpaid->isNotEmpty())
        <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Belum Lunas ({{ $unpaid->count() }})</div>
            <ul class="divide-y divide-forest-900/5">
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
        <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Riwayat Pembayaran</div>
            <ul class="divide-y divide-forest-900/5">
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
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm">
        <div x-show="$wire.showPayment"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showPayment = false"
             class="w-full sm:max-w-sm bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl shadow-forest-950/20 ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 text-[17px] font-bold tracking-[-0.01em]">Catat Pembayaran</div>
            <form novalidate wire:submit="recordPayment" class="px-5 py-4 space-y-3">
                <div class="rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition p-3 flex justify-between text-sm">
                    <span class="text-muted">Sisa hutang</span>
                    <span class="font-semibold text-warning">Rp {{ number_format($customer->debt_balance, 0, ',', '.') }}</span>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Jumlah bayar<x-ui.req /></span>
                    <div class="mt-1">
                        <x-ui.rupiah-input wireModel="payAmount" :max="$customer->debt_balance" placeholder="0" />
                    </div>
                    @error('payAmount') <span data-error="payAmount" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <button type="button" wire:click="$set('payAmount', {{ $customer->debt_balance }})"
                        class="tap w-full h-10 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-sm font-medium">
                    Bayar Semua (Rp {{ number_format($customer->debt_balance, 0, ',', '.') }})
                </button>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
                    <input type="text" wire:model.blur="payNote" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showPayment', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white shadow-lg shadow-forest-900/15 hover:bg-forest-800 transition font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

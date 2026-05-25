<?php

use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Detail Transaksi')]
class extends Component
{
    public Sale $sale;

    public function mount(int $id): void
    {
        // findOrFail otomatis tenant-scoped via BelongsToTenant
        $this->sale = Sale::with(['items', 'user', 'customer'])->findOrFail($id);
    }

    public function with(): array
    {
        $profit = (int) $this->sale->items->sum(
            fn($i) => ($i->selling_price - $i->purchase_price) * $i->quantity
        );

        // Tentukan role di komponen — jangan bergantung view-share (yang hanya di-set saat lewat middleware)
        $role = TenantContext::role();
        if (! $role) {
            /** @var User|null $u */
            $u = auth()->user();
            $t = TenantContext::current();
            $role = ($u && $t) ? $u->roleIn($t) : null;
        }

        return [
            'profit'     => $profit,
            'itemCount'  => $this->sale->items->sum('quantity'),
            'canSeeProfit' => in_array($role, ['owner', 'admin'], true),
        ];
    }
};
?>

<div class="space-y-4">
    {{-- Header --}}
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <a href="{{ route('reports') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[20px] font-semibold leading-tight truncate">Detail Transaksi</h1>
        </div>
        @if(PlanLimits::can(TenantContext::current(), 'print_receipt'))
            <a href="{{ route('sales.receipt', $sale->id) }}" target="_blank"
               class="tap shrink-0 h-9 px-3 rounded-md bg-surface-soft text-ink text-sm font-medium flex items-center gap-1.5">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-4 h-4"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Cetak
            </a>
        @endif
    </div>

    {{-- Ringkasan --}}
    <div class="rounded-lg bg-primary text-white p-5 shadow-soft">
        <div class="text-[11px] opacity-80">Total</div>
        <div class="text-[28px] font-semibold mt-0.5 leading-none">Rp {{ number_format($sale->total_amount, 0, ',', '.') }}</div>
        <div class="mt-3 text-[12px] opacity-90">{{ $sale->invoice_number }}</div>
        <div class="text-[12px] opacity-80">{{ $sale->created_at->translatedFormat('l, d M Y · H:i') }}</div>
    </div>

    {{-- Pembayaran --}}
    <div class="rounded-lg bg-surface border border-line p-4 space-y-2">
        @if($sale->customer)
            <div class="flex justify-between text-sm pb-2 border-b border-line">
                <span class="text-muted">Pelanggan</span>
                <a href="{{ route('customers.detail', $sale->customer_id) }}" wire:navigate class="font-medium text-primary">{{ $sale->customer->name }}</a>
            </div>
        @endif
        <div class="flex justify-between text-sm">
            <span class="text-muted">Metode Bayar</span>
            <span class="font-medium capitalize">{{ $sale->payment_method }}</span>
        </div>
        <div class="flex justify-between text-sm">
            <span class="text-muted">Dibayar</span>
            <span class="font-medium">Rp {{ number_format($sale->paid_amount, 0, ',', '.') }}</span>
        </div>
        @if($sale->debt_amount > 0)
            <div class="flex justify-between text-sm">
                <span class="text-muted">Sisa Hutang</span>
                <span class="font-semibold text-warning">Rp {{ number_format($sale->debt_amount, 0, ',', '.') }}</span>
            </div>
        @else
            <div class="flex justify-between text-sm">
                <span class="text-muted">Kembalian</span>
                <span class="font-medium">Rp {{ number_format($sale->change_amount, 0, ',', '.') }}</span>
            </div>
        @endif
        @if($sale->user)
            <div class="flex justify-between text-sm pt-2 border-t border-line">
                <span class="text-muted">Kasir</span>
                <span class="font-medium">{{ $sale->user->name }}</span>
            </div>
        @endif
    </div>

    {{-- Daftar barang --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between">
            <div class="font-semibold">Barang ({{ $itemCount }})</div>
            <span class="text-xs text-muted">{{ $sale->items->count() }} jenis</span>
        </div>
        <ul class="divide-y divide-line">
            @foreach($sale->items as $item)
                <li class="px-4 py-3">
                    <div class="flex justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $item->product_name }}</div>
                            <div class="text-xs text-muted mt-0.5">
                                Rp {{ number_format($item->selling_price, 0, ',', '.') }} × {{ $item->quantity }}
                            </div>
                        </div>
                        <div class="font-semibold shrink-0">
                            Rp {{ number_format($item->subtotal, 0, ',', '.') }}
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="px-4 py-3 border-t border-line bg-surface-soft space-y-1.5 text-sm">
            @if($sale->discount_amount > 0)
                <div class="flex justify-between">
                    <span class="text-muted">Subtotal</span>
                    <span>Rp {{ number_format($sale->subtotal_amount ?: $sale->total_amount + $sale->discount_amount, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-muted">Diskon{{ $sale->discount_note ? ' ('.$sale->discount_note.')' : '' }}</span>
                    <span class="text-danger">−Rp {{ number_format($sale->discount_amount, 0, ',', '.') }}</span>
                </div>
            @endif
            <div class="flex justify-between font-semibold pt-1">
                <span>Total</span>
                <span class="text-primary">Rp {{ number_format($sale->total_amount, 0, ',', '.') }}</span>
            </div>
        </div>
    </div>

    {{-- Estimasi untung — hanya owner/admin --}}
    @if($canSeeProfit)
        <div class="rounded-lg bg-info/10 border border-info/20 p-4 flex items-center justify-between">
            <div>
                <div class="text-xs text-info font-medium">Estimasi Untung</div>
                <div class="text-[11px] text-muted mt-0.5">Selisih harga jual − harga beli</div>
            </div>
            <div class="text-lg font-semibold text-info">Rp {{ number_format(max(0, $profit), 0, ',', '.') }}</div>
        </div>
    @endif
</div>

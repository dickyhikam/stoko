<?php

use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Laporan')]
class extends Component
{
    public string $range = 'today'; // today | week | month

    public function with(): array
    {
        [$start, $end] = match ($this->range) {
            'week'  => [now()->startOfWeek(), now()->endOfWeek()],
            'month' => [now()->startOfMonth(), now()->endOfMonth()],
            default => [now()->startOfDay(), now()->endOfDay()],
        };

        $sales = Sale::whereBetween('created_at', [$start, $end])->latest()->get();

        $total = (int) $sales->sum('total_amount');
        $count = $sales->count();

        $profit = (int) SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', TenantContext::id())
            ->whereBetween('sales.created_at', [$start, $end])
            ->selectRaw('SUM((sale_items.selling_price - sale_items.purchase_price) * sale_items.quantity) as profit')
            ->value('profit') ?? 0;

        // Daily breakdown for chart
        $daily = $sales->groupBy(fn($s) => $s->created_at->format('Y-m-d'))
            ->map(fn($g) => $g->sum('total_amount'));

        return compact('sales', 'total', 'count', 'profit', 'daily');
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center justify-between">
        <h1 class="text-[22px] font-semibold">Laporan</h1>
        <a href="{{ route('reports.stock') }}" wire:navigate class="tap h-9 px-3 rounded-md bg-surface-soft text-ink text-sm font-medium">
            Riwayat Stok
        </a>
    </div>

    {{-- Range tabs --}}
    <div class="grid grid-cols-3 gap-2">
        @foreach([['today','Hari Ini'],['week','Minggu Ini'],['month','Bulan Ini']] as [$k, $l])
            <button wire:click="$set('range', '{{ $k }}')"
                    class="tap h-10 rounded-md text-sm font-medium {{ $range === $k ? 'bg-primary text-white' : 'bg-surface border border-line text-ink' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    {{-- Summary --}}
    <div class="rounded-lg bg-primary text-white p-5 shadow-soft">
        <div class="text-[12px] opacity-80">Total Penjualan</div>
        <div class="text-[26px] font-semibold leading-none mt-1">Rp {{ number_format($total, 0, ',', '.') }}</div>
        <div class="mt-3 grid grid-cols-2 gap-3 text-[12px]">
            <div>
                <div class="opacity-80">Transaksi</div>
                <div class="text-base font-semibold">{{ $count }}</div>
            </div>
            <div>
                <div class="opacity-80">Estimasi Untung</div>
                <div class="text-base font-semibold">Rp {{ number_format(max(0, (int)$profit), 0, ',', '.') }}</div>
            </div>
        </div>
    </div>

    {{-- Daily bar --}}
    @if($daily->count() > 1)
        @php $max = $daily->max() ?: 1; @endphp
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted font-medium mb-3">Penjualan per Hari</div>
            <div class="flex items-end gap-1.5 h-24">
                @foreach($daily as $date => $val)
                    <div class="flex-1 flex flex-col items-center gap-1">
                        <div class="w-full bg-primary/80 rounded-t transition-all duration-300 ease-out-soft"
                             style="height: {{ max(6, ($val / $max) * 100) }}%"></div>
                        <div class="text-[10px] text-muted">{{ Carbon::parse($date)->format('d/m') }}</div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Transaksi list --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden">
        <div class="px-4 py-3 border-b border-line font-semibold">Daftar Transaksi</div>
        <div class="divide-y divide-line">
            @forelse($sales as $s)
                <a href="{{ route('sales.detail', $s->id) }}"
                   wire:navigate
                   class="tap flex items-center justify-between px-4 py-3 hover:bg-surface-soft transition-colors">
                    <div class="min-w-0 flex-1">
                        <div class="font-medium truncate">{{ $s->invoice_number }}</div>
                        <div class="text-xs text-muted">{{ $s->created_at->translatedFormat('d M H:i') }}</div>
                    </div>
                    <div class="text-right shrink-0 mr-2">
                        <div class="font-semibold text-primary">Rp {{ number_format($s->total_amount, 0, ',', '.') }}</div>
                        <div class="text-[11px] text-muted">{{ $s->payment_method }}</div>
                    </div>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-muted shrink-0"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            @empty
                <div class="px-4 py-6 text-center text-muted text-sm">Belum ada transaksi.</div>
            @endforelse
        </div>
    </div>
</div>

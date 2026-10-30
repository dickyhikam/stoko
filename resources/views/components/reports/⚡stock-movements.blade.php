<?php

use App\Models\Product;
use App\Models\StockMovement;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Riwayat Stok')]
class extends Component
{
    use WithPagination;

    public string $type = 'all';        // all | in | out | adjust
    public string $range = 'week';      // today | week | month | all
    public ?int $productId = null;

    public function updating(string $name): void
    {
        if (in_array($name, ['type', 'range', 'productId'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $q = StockMovement::with('product')->latest();

        if ($this->type !== 'all') {
            $q->where('type', $this->type);
        }

        if ($this->productId) {
            $q->where('product_id', $this->productId);
        }

        if ($this->range === 'today') {
            $q->whereDate('created_at', today());
        } elseif ($this->range === 'week') {
            $q->where('created_at', '>=', now()->startOfWeek());
        } elseif ($this->range === 'month') {
            $q->where('created_at', '>=', now()->startOfMonth());
        }

        return [
            'movements' => $q->paginate(25),
            'products'  => Product::orderBy('name')->limit(200)->get(),
        ];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a href="{{ route('reports') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Riwayat Stok</h1>
    </div>

    {{-- Filters --}}
    <div class="grid grid-cols-3 gap-2">
        @foreach([['today','Hari Ini'],['week','Minggu Ini'],['month','Bulan Ini']] as [$k, $l])
            <button wire:click="$set('range', '{{ $k }}')"
                    class="tap h-9 rounded-md text-sm font-medium {{ $range === $k ? 'bg-primary text-white' : 'bg-surface border border-line' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    <div class="flex gap-2 overflow-x-auto -mx-4 px-4 pb-1">
        @foreach([['all','Semua'],['in','Masuk'],['out','Keluar'],['adjust','Penyesuaian']] as [$k, $l])
            <button wire:click="$set('type', '{{ $k }}')"
                    class="tap shrink-0 h-8 px-3 rounded-full text-sm font-medium
                           {{ $type === $k ? 'bg-primary text-white' : 'bg-surface border border-line text-ink' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    <x-ui.select wire:model.live="productId" placeholder="Semua Barang" class="h-11 text-sm" :searchable="true"
                 :options="[null => 'Semua Barang'] + $products->pluck('name', 'id')->all()" />

    {{-- List --}}
    <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($movements as $m)
            <div class="px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <div class="font-medium truncate">{{ $m->product?->name ?? '—' }}</div>
                    <div class="text-xs text-muted truncate">
                        {{ $m->created_at?->translatedFormat('d M H:i') }}{{ $m->note ? ' · '.$m->note : '' }}
                    </div>
                </div>
                <div class="text-right shrink-0">
                    @php
                        $isIn = $m->type === 'in';
                        $isOut = $m->type === 'out';
                        $isAdj = $m->type === 'adjust';
                        $label = $isIn ? 'Masuk' : ($isOut ? 'Keluar' : 'Penyesuaian');
                        $color = $isIn ? 'primary' : ($isOut ? 'danger' : 'warning');
                        $sign  = $isIn ? '+' : ($isOut ? '−' : ($m->quantity >= 0 ? '+' : ''));
                        $qty   = $isOut ? $m->quantity : ($isIn ? $m->quantity : $m->quantity);
                    @endphp
                    <div class="font-semibold text-{{ $color }} text-sm">{{ $sign }}{{ abs((int)$qty) }}</div>
                    <div class="text-[10px] text-{{ $color }}">{{ $label }}</div>
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada pergerakan stok pada periode ini.</div>
        @endforelse
    </div>

    @if($movements->hasPages())
        <div>{{ $movements->links() }}</div>
    @endif
</div>

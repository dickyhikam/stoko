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
        <a href="{{ route('reports') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Riwayat Stok</h1>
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

    <select wire:model.live="productId" class="block w-full h-10 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-sm">
        <option value="">Semua Barang</option>
        @foreach($products as $p)
            <option value="{{ $p->id }}">{{ $p->name }}</option>
        @endforeach
    </select>

    {{-- List --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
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

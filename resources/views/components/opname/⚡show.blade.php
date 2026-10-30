<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Detail Opname')]
class extends Component
{
    public StockOpname $opname;

    public function mount(int $id): void
    {
        $this->opname = StockOpname::with(['user', 'items'])->findOrFail($id);
    }

    public function post(): void
    {
        if ($this->opname->status === 'posted') return;

        DB::transaction(function () {
            foreach ($this->opname->items as $it) {
                if ($it->difference === 0) continue;
                $p = Product::where('id', $it->product_id)->lockForUpdate()->first();
                if ($p) {
                    $p->forceFill(['stock' => $it->actual_stock])->save();
                }
                StockMovement::create([
                    'product_id'   => $it->product_id,
                    'type'         => 'adjust',
                    'quantity'     => $it->difference,
                    'note'         => 'Opname '.$this->opname->reference_number,
                    'reference_id' => $this->opname->id,
                ]);
            }
            $this->opname->forceFill(['status' => 'posted', 'posted_at' => now()])->save();
        });

        $this->opname->refresh();
        $this->dispatch('toast', message: 'Opname diposting & stok disesuaikan');
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <a href="{{ route('opname') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[20px] font-semibold leading-tight truncate">{{ $opname->reference_number }}</h1>
                <div class="text-xs text-muted">{{ $opname->created_at->translatedFormat('d M Y H:i') }} · {{ $opname->user?->name }}</div>
            </div>
        </div>
        <span class="text-[11px] px-2 py-0.5 rounded-full font-medium shrink-0
            {{ $opname->status === 'posted' ? 'bg-primary/10 text-primary' : 'bg-warning/10 text-warning' }}">
            {{ $opname->status === 'posted' ? 'Tersimpan' : 'Draft' }}
        </span>
    </div>

    @php
        $totalDiff = $opname->items->sum('difference');
        $surplus = $opname->items->where('difference', '>', 0)->count();
        $minus   = $opname->items->where('difference', '<', 0)->count();
    @endphp

    {{-- Ringkasan --}}
    <div class="grid grid-cols-3 gap-2">
        <div class="rounded-xl bg-white border border-forest-900/10 hover:border-forest-900/25 transition p-3 text-center">
            <div class="text-[11px] text-muted">Total Item</div>
            <div class="font-semibold mt-0.5">{{ $opname->items->count() }}</div>
        </div>
        <div class="rounded-md bg-primary/10 p-3 text-center">
            <div class="text-[11px] text-primary">Lebih</div>
            <div class="font-semibold text-primary mt-0.5">{{ $surplus }}</div>
        </div>
        <div class="rounded-md bg-danger/10 p-3 text-center">
            <div class="text-[11px] text-danger">Kurang</div>
            <div class="font-semibold text-danger mt-0.5">{{ $minus }}</div>
        </div>
    </div>

    @if($opname->note)
        <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-3 text-sm text-muted">{{ $opname->note }}</div>
    @endif

    {{-- Items --}}
    <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
        <div class="px-4 py-3 border-b border-line font-semibold">Hasil Hitung</div>
        <ul class="divide-y divide-forest-900/5">
            @foreach($opname->items as $it)
                <li class="px-4 py-3">
                    <div class="flex justify-between items-center gap-3">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $it->product_name }}</div>
                            <div class="text-xs text-muted">Sistem: {{ $it->expected_stock }} · Fisik: {{ $it->actual_stock }}</div>
                        </div>
                        <div class="font-semibold text-sm shrink-0
                            {{ $it->difference > 0 ? 'text-primary' : ($it->difference < 0 ? 'text-danger' : 'text-muted') }}">
                            {{ $it->difference > 0 ? '+' : '' }}{{ $it->difference }}
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    @if($opname->status === 'draft')
        <button wire:click="post"
                wire:confirm="Posting opname ini? Stok sistem akan disesuaikan ke jumlah fisik."
                class="tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold">
            Posting Opname (Sesuaikan Stok)
        </button>
    @endif
</div>

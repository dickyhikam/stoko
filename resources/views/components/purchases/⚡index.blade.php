<?php

use App\Models\Purchase;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Pembelian')]
class extends Component
{
    use WithPagination;

    public string $status = 'all'; // all | draft | posted

    public function with(): array
    {
        $q = Purchase::with('supplier')->latest();
        if ($this->status !== 'all') {
            $q->where('status', $this->status);
        }
        return ['purchases' => $q->paginate(20)];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a href="{{ route('more') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[22px] font-semibold">Pembelian</h1>
        </div>
        <a href="{{ route('purchases.create') }}" wire:navigate class="tap h-10 px-3 rounded-md bg-primary text-white text-sm font-medium">+ Tambah</a>
    </div>

    <div class="flex gap-2">
        @foreach([['all','Semua'],['draft','Draft'],['posted','Tersimpan']] as [$k, $l])
            <button wire:click="$set('status', '{{ $k }}')"
                    class="tap h-9 px-3 rounded-full text-sm font-medium {{ $status === $k ? 'bg-primary text-white' : 'bg-surface border border-line' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @forelse($purchases as $p)
            <a href="{{ route('purchases.show', $p->id) }}" wire:navigate
               class="tap flex items-center justify-between px-4 py-3 hover:bg-surface-soft">
                <div class="min-w-0 flex-1">
                    <div class="font-medium truncate">{{ $p->reference_number }}</div>
                    <div class="text-xs text-muted truncate">
                        {{ $p->supplier?->name ?? 'Tanpa supplier' }} · {{ $p->created_at->translatedFormat('d M Y') }}
                    </div>
                </div>
                <div class="text-right shrink-0 mr-2">
                    <div class="font-semibold">Rp {{ number_format($p->total_amount, 0, ',', '.') }}</div>
                    <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                        {{ $p->status === 'posted' ? 'bg-primary/10 text-primary' : 'bg-warning/10 text-warning' }}">
                        {{ $p->status === 'posted' ? 'Tersimpan' : 'Draft' }}
                    </span>
                </div>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-muted shrink-0"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada pembelian.</div>
        @endforelse
    </div>

    @if($purchases->hasPages())
        <div>{{ $purchases->links() }}</div>
    @endif
</div>

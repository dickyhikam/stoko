<?php

use App\Models\StockOpname;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Stok Opname')]
class extends Component
{
    use WithPagination;

    public function with(): array
    {
        return ['opnames' => StockOpname::with('user')->latest()->paginate(20)];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a href="{{ route('more') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[22px] font-semibold">Stok Opname</h1>
        </div>
        <a href="{{ route('opname.create') }}" wire:navigate class="tap h-10 px-3 rounded-md bg-primary text-white text-sm font-medium">+ Mulai</a>
    </div>

    <p class="text-sm text-muted">Hitung fisik vs sistem. Bantuan untuk cek selisih stok di gudang.</p>

    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @forelse($opnames as $o)
            <a href="{{ route('opname.show', $o->id) }}" wire:navigate
               class="tap flex items-center justify-between px-4 py-3 hover:bg-surface-soft">
                <div class="min-w-0 flex-1">
                    <div class="font-medium truncate">{{ $o->reference_number }}</div>
                    <div class="text-xs text-muted truncate">
                        {{ $o->user?->name ?? '—' }} · {{ $o->created_at->translatedFormat('d M Y H:i') }}
                    </div>
                </div>
                <span class="text-[11px] px-2 py-0.5 rounded-full font-medium shrink-0 mr-2
                    {{ $o->status === 'posted' ? 'bg-primary/10 text-primary' : 'bg-warning/10 text-warning' }}">
                    {{ $o->status === 'posted' ? 'Tersimpan' : 'Draft' }}
                </span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-muted shrink-0"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada opname.</div>
        @endforelse
    </div>

    @if($opnames->hasPages())
        <div>{{ $opnames->links() }}</div>
    @endif
</div>

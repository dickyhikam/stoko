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
            <a aria-label="Kembali" href="{{ route('more') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[24px] font-bold tracking-[-0.02em]">Stok Opname</h1>
        </div>
        <a href="{{ route('opname.create') }}" wire:navigate class="tap h-10 px-3 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-sm font-medium">+ Mulai</a>
    </div>

    <p class="text-sm text-muted">Hitung fisik vs sistem. Bantuan untuk cek selisih stok di gudang.</p>

    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($opnames as $o)
            <a href="{{ route('opname.show', $o->id) }}" wire:navigate
               class="tap flex items-center justify-between px-4 py-3 hover:bg-surface-soft">
                <div class="min-w-0 flex-1">
                    <div class="font-medium truncate">{{ $o->reference_number }}</div>
                    <div class="text-xs text-muted truncate">
                        {{ $o->user?->name ?? '—' }} · {{ $o->created_at->translatedFormat('d M Y H:i') }}
                    </div>
                </div>
                <span class="text-[11px] px-2 py-0.5 rounded-lg font-medium shrink-0 mr-2
                    {{ ['posted' => 'bg-primary/10 text-primary', 'canceled' => 'bg-danger/10 text-danger'][$o->status] ?? 'bg-warning/10 text-warning' }}">
                    {{ \App\Services\StockDocumentService::LABELS[$o->status] ?? $o->status }}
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

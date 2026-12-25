<?php

use App\Models\StockOpname;
use App\Services\StockDocumentService;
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

    public function post(StockDocumentService $docs): void
    {
        if ($this->opname->status === 'draft' && ! $this->opname->items->contains('counted', true)) {
            $this->dispatch('toast', message: 'Belum ada barang yang dihitung. Buka "Ubah draft" dan isi jumlah fisiknya dulu.', type: 'warning');
            return;
        }
        $ok = $docs->postOpname($this->opname);
        $this->dispatch('toast', message: $ok ? 'Opname diposting & stok disesuaikan' : 'Opname ini sudah tidak berstatus draft', type: $ok ? 'success' : 'warning');
    }

    /** Yang sudah diposting tidak dihapus: stoknya dibalik dan catatannya tetap ada. */
    public function cancel(StockDocumentService $docs): void
    {
        $ok = $docs->cancelOpname($this->opname);
        $this->dispatch('toast', message: $ok ? 'Opname dibatalkan & stok dikembalikan' : 'Opname ini tidak bisa dibatalkan', type: $ok ? 'success' : 'warning');
    }

    public function deleteDraft(StockDocumentService $docs): void
    {
        if (! $docs->deleteDraft($this->opname)) {
            $this->opname->refresh();
            $this->dispatch('toast', message: 'Hanya draft yang bisa dihapus', type: 'warning');
            return;
        }
        session()->flash('toast', ['message' => 'Draft dihapus', 'type' => 'success']);
        $this->redirectRoute('opname', navigate: true);
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <a aria-label="Kembali" href="{{ route('opname') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[20px] font-semibold leading-tight truncate">{{ $opname->reference_number }}</h1>
                <div class="text-xs text-muted">{{ $opname->created_at->translatedFormat('d M Y H:i') }} · {{ $opname->user?->name }}</div>
            </div>
        </div>
        <span class="text-[11px] px-2 py-0.5 rounded-lg font-medium shrink-0
            {{ ['posted' => 'bg-primary/10 text-primary', 'canceled' => 'bg-danger/10 text-danger'][$opname->status] ?? 'bg-warning/10 text-warning' }}">
            {{ \App\Services\StockDocumentService::LABELS[$opname->status] ?? $opname->status }}
        </span>
    </div>

    @php
        $totalDiff = $opname->items->sum('difference');
        $surplus = $opname->items->where('difference', '>', 0)->count();
        $minus   = $opname->items->where('difference', '<', 0)->count();
        $uncounted = $opname->items->where('counted', false)->count();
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

    @if($uncounted > 0)
        <p data-uncounted class="rounded-xl bg-amber-50 text-amber-900 px-3 py-2 text-[13px] leading-snug">{{ $uncounted }} barang belum dihitung. {{ $opname->status === 'draft' ? 'Kalau diposting sekarang, stoknya tidak diubah.' : 'Stoknya tidak diubah oleh opname ini.' }}</p>
    @endif

    @if($opname->note)
        <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-3 text-sm text-muted">{{ $opname->note }}</div>
    @endif

    {{-- Items --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
        <div class="px-4 py-3 border-b border-line font-semibold">Hasil Hitung</div>
        <ul class="divide-y divide-forest-900/5">
            @foreach($opname->items as $it)
                <li class="px-4 py-3">
                    <div class="flex justify-between items-center gap-3">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $it->product_name }}</div>
                            <div class="text-xs text-muted">Sistem: {{ $it->expected_stock }} · Fisik: {{ $it->counted ? $it->actual_stock : 'belum dihitung' }}</div>
                        </div>
                        @if($it->counted)
                            <div class="font-semibold text-sm shrink-0
                                {{ $it->difference > 0 ? 'text-primary' : ($it->difference < 0 ? 'text-danger' : 'text-muted') }}">
                                {{ $it->difference > 0 ? '+' : '' }}{{ $it->difference }}
                            </div>
                        @else
                            <div class="text-[11px] px-2 py-0.5 rounded-lg font-medium shrink-0 bg-amber-50 text-amber-800">Belum</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>

    @if($opname->status === 'draft')
        <button wire:click="post" wire:loading.attr="disabled"
                wire:confirm="{{ $uncounted > 0 ? $uncounted.' barang belum dihitung, stoknya tidak diubah. ' : '' }}Posting opname ini? Stok sistem akan disesuaikan ke jumlah fisik."
                class="tap w-full h-12 rounded-xl bg-primary hover:bg-primary-hover text-white font-semibold">
            Posting Opname (Sesuaikan Stok)
        </button>
        <div class="grid grid-cols-2 gap-2">
            <a href="{{ route('opname.edit', $opname->id) }}" wire:navigate class="tap h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold">Ubah draft</a>
            <button type="button" wire:click="deleteDraft" wire:confirm="Hapus draft ini? Stok tidak berubah." class="tap h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold text-rose-600">Hapus draft</button>
        </div>
    @elseif($opname->status === 'posted')
        <button type="button" wire:click="cancel" wire:loading.attr="disabled" wire:confirm="Batalkan opname ini? Selisih yang sudah diterapkan ke stok akan dibalik."
                class="tap w-full h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold text-rose-600">Batalkan opname</button>
    @elseif($opname->canceled_at)
        <p class="text-center text-[13px] text-forest-900/55">Dibatalkan {{ $opname->canceled_at->translatedFormat('d M Y H:i') }}. Stoknya sudah dikembalikan.</p>
    @endif
</div>

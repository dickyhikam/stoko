<?php

use App\Models\Purchase;
use App\Services\StockDocumentService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Detail Pembelian')]
class extends Component
{
    public Purchase $purchase;

    public function mount(int $id): void
    {
        $this->purchase = Purchase::with(['supplier', 'user', 'items'])->findOrFail($id);
    }

    public function post(StockDocumentService $docs): void
    {
        $ok = $docs->postPurchase($this->purchase);
        $this->dispatch('toast', message: $ok ? 'Pembelian diposting & stok ditambah' : 'Pembelian ini sudah tidak berstatus draft', type: $ok ? 'success' : 'warning');
    }

    /** Yang sudah diposting tidak dihapus: stoknya dibalik dan catatannya tetap ada. */
    public function cancel(StockDocumentService $docs): void
    {
        $ok = $docs->cancelPurchase($this->purchase);
        $this->dispatch('toast', message: $ok ? 'Pembelian dibatalkan & stok dikurangi lagi' : 'Pembelian ini tidak bisa dibatalkan', type: $ok ? 'success' : 'warning');
    }

    public function deleteDraft(StockDocumentService $docs): void
    {
        if (! $docs->deleteDraft($this->purchase)) {
            $this->purchase->refresh();
            $this->dispatch('toast', message: 'Hanya draft yang bisa dihapus', type: 'warning');
            return;
        }
        session()->flash('toast', ['message' => 'Draft dihapus', 'type' => 'success']);
        $this->redirectRoute('purchases', navigate: true);
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <a aria-label="Kembali" href="{{ route('purchases') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[20px] font-semibold leading-tight truncate">{{ $purchase->reference_number }}</h1>
                <div class="text-xs text-muted">{{ $purchase->created_at->translatedFormat('d M Y H:i') }}</div>
            </div>
        </div>
        <span class="text-[11px] px-2 py-0.5 rounded-lg font-medium shrink-0
            {{ ['posted' => 'bg-primary/10 text-primary', 'canceled' => 'bg-danger/10 text-danger'][$purchase->status] ?? 'bg-warning/10 text-warning' }}">
            {{ \App\Services\StockDocumentService::LABELS[$purchase->status] ?? $purchase->status }}
        </span>
    </div>

    {{-- Info --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 space-y-2 text-sm">
        <div class="flex justify-between">
            <span class="text-muted">Supplier</span>
            <span class="font-medium">{{ $purchase->supplier?->name ?? '—' }}</span>
        </div>
        <div class="flex justify-between">
            <span class="text-muted">Dicatat oleh</span>
            <span class="font-medium">{{ $purchase->user?->name ?? '—' }}</span>
        </div>
        @if($purchase->note)
            <div class="flex justify-between gap-2">
                <span class="text-muted">Catatan</span>
                <span class="font-medium text-right">{{ $purchase->note }}</span>
            </div>
        @endif
    </div>

    {{-- Items --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
        <div class="px-4 py-3 border-b border-line font-semibold">Barang ({{ $purchase->items->sum('quantity') }})</div>
        <ul class="divide-y divide-forest-900/5">
            @foreach($purchase->items as $it)
                <li class="px-4 py-3">
                    <div class="flex justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $it->product_name }}</div>
                            <div class="text-xs text-muted">Rp {{ number_format($it->purchase_price, 0, ',', '.') }} × {{ $it->quantity }}</div>
                        </div>
                        <div class="font-semibold shrink-0">Rp {{ number_format($it->subtotal, 0, ',', '.') }}</div>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="px-4 py-3 border-t border-line bg-surface-soft flex justify-between text-sm font-semibold">
            <span>Total</span>
            <span class="text-primary">Rp {{ number_format($purchase->total_amount, 0, ',', '.') }}</span>
        </div>
    </div>

    @if($purchase->status === 'draft')
        <button wire:click="post" wire:loading.attr="disabled"
                wire:confirm="Posting pembelian ini? Stok akan otomatis bertambah."
                class="tap w-full h-12 rounded-xl bg-primary hover:bg-primary-hover text-white font-semibold">
            Posting Pembelian (Stok +)
        </button>
        <div class="grid grid-cols-2 gap-2">
            <a href="{{ route('purchases.edit', $purchase->id) }}" wire:navigate class="tap h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold">Ubah draft</a>
            <button type="button" wire:click="deleteDraft" wire:confirm="Hapus draft ini? Stok tidak berubah." class="tap h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold text-rose-600">Hapus draft</button>
        </div>
    @elseif($purchase->status === 'posted')
        <button type="button" wire:click="cancel" wire:loading.attr="disabled" wire:confirm="Batalkan pembelian ini? Stok barangnya dikurangi lagi, dan harga beli kembali ke harga sebelumnya kalau belum diganti lagi."
                class="tap w-full h-11 rounded-xl bg-white border border-forest-900/15 text-[14px] font-semibold text-rose-600">Batalkan pembelian</button>
    @elseif($purchase->canceled_at)
        <p class="text-center text-[13px] text-forest-900/55">Dibatalkan {{ $purchase->canceled_at->translatedFormat('d M Y H:i') }}. Stoknya sudah dikembalikan.</p>
    @endif
</div>

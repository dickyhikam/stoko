<?php

use App\Models\IngredientPurchase;
use App\Services\IngredientPurchaseService;
use App\Support\Limits;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Terima Barang')]
class extends Component
{
    public IngredientPurchase $purchase;
    /** @var array<int, array{packs:int, pack_size:int, pack_price:int, note:string}> [item_id => ...] */
    public array $received = [];

    public function mount(int $id): void
    {
        $this->purchase = IngredientPurchase::with(['items.ingredient', 'supplier'])->findOrFail($id);
        abort_if($this->purchase->isVoid() || $this->purchase->status === 'received', 404);

        // Bawaan: diterima sesuai pesanan; kasir tinggal mengubah yang beda
        foreach ($this->purchase->items as $item) {
            $this->received[$item->id] = [
                'packs' => (int) $item->ordered_packs, 'pack_size' => $item->pack_size,
                'pack_price' => $item->pack_price, 'note' => '',
            ];
        }
    }

    public function receive(IngredientPurchaseService $service): void
    {
        $this->validate([
            'received.*.packs'      => ['required', 'integer', 'min:0', 'max:'.Limits::PACKS],
            'received.*.pack_size'  => ['required', 'integer', 'min:1', 'max:'.Limits::PACK_SIZE],
            'received.*.pack_price' => ['required', 'integer', 'min:0', 'max:'.Limits::PACK_PRICE],
            'received.*.note'       => ['nullable', 'string', 'max:150'],
        ], [], ['received.*.packs' => 'Jumlah diterima', 'received.*.pack_size' => 'Isi per kemasan', 'received.*.pack_price' => 'Harga']);

        try {
            $service->receive($this->purchase, $this->received);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        session()->flash('toast', ['message' => 'Barang diterima · stok & HPP menu diperbarui', 'type' => 'success']);
        $this->redirectRoute('fnb.purchases', navigate: true);
    }

    public function with(): array
    {
        return [
            'total'     => collect($this->received)->sum(fn ($r) => (int) $r['packs'] * (int) $r['pack_price']),
            'storeroom' => \App\Support\Storeroom::enabled(),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $items = $purchase->items;
    $mismatch = $items->filter(fn ($it) => (int) ($received[$it->id]['packs'] ?? 0) !== (int) $it->ordered_packs)->count();
@endphp

<form novalidate wire:submit="receive" class="space-y-4">
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('fnb.purchases') }}" wire:navigate aria-label="Kembali"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[22px] sm:text-[26px] font-bold tracking-[-0.02em] leading-tight">Terima & Cek Barang</h1>
            <p class="text-[13px] text-forest-900/50 truncate">{{ $purchase->place }} · dipesan {{ ($purchase->ordered_at ?? $purchase->created_at)->translatedFormat('l, j M · H:i') }}</p>
        </div>
    </div>

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-5">
            <h2 class="text-[15px] font-bold">Cocokkan dengan barang yang datang</h2>
            <p class="text-[12px] text-forest-900/50">Ubah jumlah kalau kurang/lebih, dan beri catatan kalau ada yang rusak. Yang masuk stok hanya yang diterima.</p>

            <div class="mt-4 space-y-3">
                @foreach($items as $it)
                    @php
                        $r = $received[$it->id];
                        $diff = (int) $r['packs'] - (int) $it->ordered_packs;
                        $unit = $it->ingredient?->unit ?? 'gram';
                    @endphp
                    <div wire:key="rcv-{{ $it->id }}" class="rounded-2xl bg-canvas p-3.5 space-y-2.5">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-[14px] font-semibold truncate">{{ $it->ingredient?->name ?? '—' }}</div>
                                <div class="text-[12px] text-forest-900/50">Dipesan {{ $it->ordered_packs }} × {{ number_format($it->pack_size, 0, ',', '.') }} {{ $unit }}</div>
                            </div>
                            <span class="shrink-0 h-6 px-2 rounded-lg text-[11px] font-bold flex items-center {{ $diff === 0 ? 'bg-zest-soft text-forest-800' : ($diff < 0 ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-700') }}">
                                {{ $diff === 0 ? 'Sesuai' : ($diff < 0 ? 'Kurang '.abs($diff) : 'Lebih '.$diff) }}
                            </span>
                        </div>
                        <div class="grid grid-cols-3 gap-2">
                            <label class="block">
                                <span class="text-[11px] font-semibold text-forest-900/60">Diterima<x-ui.req /></span>
                                <div class="mt-1"><x-ui.number-input wireModel="received.{{ $it->id }}.packs" :max="Limits::PACKS" suffix="kmsn" placeholder="0" /></div>
                            </label>
                            <label class="block">
                                <span class="text-[11px] font-semibold text-forest-900/60">Isi per kemasan<x-ui.req /></span>
                                <div class="mt-1"><x-ui.number-input wireModel="received.{{ $it->id }}.pack_size" :max="Limits::PACK_SIZE" :suffix="$unit" placeholder="1000" /></div>
                            </label>
                            <label class="block">
                                <span class="text-[11px] font-semibold text-forest-900/60">Harga per kemasan<x-ui.req /></span>
                                <div class="mt-1"><x-ui.rupiah-input wireModel="received.{{ $it->id }}.pack_price" :max="Limits::PACK_PRICE" placeholder="0" class="!text-[15px]" /></div>
                            </label>
                        </div>
                        <input aria-label="Catatan penerimaan" type="text" wire:model.blur="received.{{ $it->id }}.note" maxlength="150" placeholder="Catatan (opsional), mis. 1 ikat layu, dikembalikan"
                               class="w-full h-10 rounded-xl border-forest-900/10 bg-white text-[13px] placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    </div>
                @endforeach
            </div>
        </section>

        <aside class="enter-rise [--d:80ms] lg:sticky lg:top-[var(--pos-top,4.5rem)] relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5">
            <div class="relative">
                <div class="text-[12px] text-white/55">Total diterima</div>
                <div class="mt-1 text-[32px] font-extrabold tracking-[-0.03em] leading-none"><span class="text-[15px] text-zest align-top mr-1">Rp</span>{{ number_format($total, 0, ',', '.') }}</div>
                <div class="mt-2 text-[12px] text-white/50">Perkiraan saat pesan {{ $rp($purchase->total) }}</div>
                <div class="mt-4 rounded-2xl px-3.5 py-2.5 text-[13px] font-semibold {{ $mismatch ? 'bg-amber-400/15 text-amber-200' : 'bg-white/[0.08] text-white/80' }}">
                    {{ $mismatch ? $mismatch.' bahan tidak sesuai pesanan' : 'Semua sesuai pesanan' }}
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="receive"
                        class="tap mt-5 w-full h-12 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-60">
                    <span wire:loading.remove wire:target="receive">Konfirmasi terima</span>
                    <span wire:loading wire:target="receive">Menyimpan…</span>
                </button>
                <p class="mt-2.5 text-[11px] text-white/45">Stok masuk {{ $storeroom ? 'gudang' : 'dapur' }}, HPP menu ikut harga yang diterima.</p>
            </div>
        </aside>
    </div>
</form>

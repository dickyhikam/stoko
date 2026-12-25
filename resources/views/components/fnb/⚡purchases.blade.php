<?php

use App\Models\IngredientPurchase;
use App\Services\IngredientPurchaseService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Belanja Bahan')]
class extends Component
{
    public string $source = '';     // '' = semua | pasar | supplier | menunggu (pesanan supplier belum diterima)
    public int $limit = 20;
    public ?int $voidId = null;      // belanja yang sedang dikonfirmasi untuk dibatalkan

    public function updatingSource(): void
    {
        $this->limit = 20;
    }

    public function void(IngredientPurchaseService $service): void
    {
        $purchase = IngredientPurchase::findOrFail($this->voidId);   // terbatas ke toko aktif

        try {
            $service->void($purchase);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        $this->voidId = null;
        $this->dispatch('toast', message: $purchase->status === 'received' ? 'Belanja dibatalkan · stok bahan dikurangi lagi' : 'Pesanan dibatalkan');
    }

    /**
     * Permintaan disetujui → dipesan. Dengan $whatsapp, tautan WhatsApp-nya dikembalikan untuk dibuka di tab yang sudah disiapkan
     * tombolnya (jendela yang dibuka sesudah menunggu server diblokir sebagian browser HP).
     */
    public function markOrdered(int $id, bool $whatsapp = false): ?string
    {
        $service = app(IngredientPurchaseService::class);
        $purchase = IngredientPurchase::findOrFail($id);
        try {
            $service->markOrdered($purchase);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return null;
        }
        if ($purchase->supplier?->phone) {
            $this->dispatch('toast', message: $whatsapp ? 'Ditandai sudah dipesan. Kirim pesannya di WhatsApp.' : 'Ditandai sudah dipesan');

            return $whatsapp ? $service->whatsappUrl($purchase->fresh(), \App\Support\TenantContext::current()->name) : null;
        }
        $this->dispatch('toast', message: 'Ditandai sudah dipesan · supplier belum punya nomor WA');

        return null;
    }

    public function with(): array
    {
        $month = IngredientPurchase::active()->where('status', 'received')->where('purchased_on', '>=', now()->startOfMonth()->toDateString());   // tanggal ke depan tidak bisa diisi

        $rows = IngredientPurchase::with(['items.ingredient:id,name,unit', 'user:id,name', 'supplier:id,name,phone'])
            ->when($this->source === 'menunggu', fn ($q) => $q->whereNull('voided_at')->where('status', '!=', 'received'))
            ->when(in_array($this->source, ['pasar', 'supplier'], true), fn ($q) => $q->where('source', $this->source))
            ->orderByDesc('purchased_on')->orderByDesc('id')
            ->limit($this->limit + 1)->get();

        return [
            'purchases'  => $rows->take($this->limit),
            'hasMore'    => $rows->count() > $this->limit,
            'monthTotal' => (int) (clone $month)->sum('total'),
            'monthCount' => (clone $month)->count(),
            'monthBySource' => (clone $month)->selectRaw('source, SUM(total) as total')->groupBy('source')->pluck('total', 'source'),
            'confirming' => $this->voidId ? IngredientPurchase::find($this->voidId) : null,
            'pendingCount' => IngredientPurchase::whereNull('voided_at')->where('status', '!=', 'received')->count(),
            'service'    => app(IngredientPurchaseService::class),
            'storeName'  => \App\Support\TenantContext::current()->name,
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $perUnit = fn ($v) => 'Rp '.rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
@endphp

<div class="space-y-4">
    {{-- Header --}}
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Belanja Bahan</h1>
            <p class="text-[13px] text-forest-900/50">Catat belanja di pasar atau dari supplier. Stok & HPP menu ikut otomatis.</p>
        </div>
        <div class="flex items-center gap-2">
        <a href="{{ route('fnb.purchases.create', ['pesan' => 1]) }}" wire:navigate
           class="tap h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center gap-2 transition">
            <x-icon name="truck" class="w-4 h-4 text-forest-900/60" /> Pesan ke supplier
        </a>
        <a href="{{ route('fnb.purchases.create') }}" wire:navigate
           class="tap h-11 pl-4 pr-1.5 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2.5 transition">
            Catat belanja
            <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-4 h-4" stroke="2.6" /></span>
        </a>
        </div>
    </div>

    {{-- Ringkasan bulan ini --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
        <div class="enter-rise col-span-2 relative overflow-hidden rounded-2xl bg-forest-900 text-white p-4">
            <div class="relative text-[12px] text-white/55">Belanja {{ now()->translatedFormat('F') }}</div>
            <div class="relative mt-1 text-[28px] font-extrabold tracking-[-0.03em] leading-none"><span class="text-[14px] text-zest align-top mr-1">Rp</span>{{ number_format($monthTotal, 0, ',', '.') }}</div>
            <div class="relative mt-1.5 text-[12px] text-white/50">{{ $monthCount }} kali belanja</div>
        </div>
        @foreach(\App\Models\IngredientPurchase::SOURCES as $key => $label)
            <div class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-4" style="--d: {{ 50 + $loop->index * 50 }}ms">
                <span class="w-9 h-9 rounded-xl flex items-center justify-center {{ $key === 'pasar' ? 'bg-zest-soft text-forest-800' : 'bg-sky-100 text-sky-700' }}"><x-icon :name="$key === 'pasar' ? 'store' : 'truck'" class="w-[18px] h-[18px]" /></span>
                <div class="mt-3 text-[18px] font-extrabold tracking-tight">{{ $rp($monthBySource[$key] ?? 0) }}</div>
                <div class="text-[12px] text-forest-900/50">{{ $label }} bulan ini</div>
            </div>
        @endforeach
    </div>

    {{-- Filter sumber --}}
    <div class="inline-flex max-w-full gap-1 p-1 rounded-lg bg-white border border-forest-900/5 overflow-x-auto [scrollbar-width:none]">
        @foreach(['' => 'Semua', 'menunggu' => 'Menunggu'] + \App\Models\IngredientPurchase::SOURCES as $key => $label)
            <button type="button" wire:click="$set('source', '{{ $key }}')"
                    class="tap shrink-0 whitespace-nowrap h-9 px-3 xs:px-3.5 rounded-lg text-[13px] font-semibold transition-colors flex items-center gap-1.5 {{ $source === $key ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">
                {{ $label }}
                @if($key === 'menunggu' && $pendingCount)<span class="min-w-5 h-5 px-1 rounded-lg bg-amber-400 text-forest-900 text-[10px] font-bold flex items-center justify-center">{{ $pendingCount }}</span>@endif
            </button>
        @endforeach
    </div>

    {{-- Riwayat --}}
    <div class="space-y-2.5" wire:loading.class="opacity-60" wire:target="source">
        @forelse($purchases as $p)
            <section wire:key="pur-{{ $p->id }}" x-data="{ open: false }"
                     class="enter-rise rounded-2xl bg-white border border-forest-900/5 overflow-hidden {{ $p->isVoid() ? 'opacity-60' : '' }}" style="--d: {{ min($loop->index, 6) * 40 }}ms">
                <button type="button" @click="open = ! open" :aria-expanded="open" class="w-full px-4 py-3.5 flex items-center gap-3 text-left hover:bg-canvas/60 transition-colors">
                    <span class="w-12 h-12 shrink-0 rounded-2xl bg-canvas flex flex-col items-center justify-center leading-none">
                        <span class="text-[16px] font-extrabold">{{ $p->purchased_on->format('d') }}</span>
                        <span class="mt-0.5 text-[10px] font-semibold uppercase text-forest-900/50">{{ $p->purchased_on->translatedFormat('M') }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        {{-- Label turun ke baris kedua kalau tidak muat, supaya tidak menimpa jumlahnya --}}
                        <span class="flex flex-wrap items-center gap-x-1.5 gap-y-1 min-w-0">
                            <span class="max-w-full font-semibold text-[14px] truncate {{ $p->isVoid() ? 'line-through' : '' }}">{{ $p->place }}</span>
                            <span class="shrink-0 h-5 px-1.5 rounded-lg text-[10px] font-bold flex items-center {{ $p->source === 'pasar' ? 'bg-zest-soft text-forest-800' : 'bg-sky-100 text-sky-700' }}">{{ $p->source === 'pasar' ? 'Pasar' : 'Supplier' }}</span>
                            @if($p->isVoid())
                                <span class="shrink-0 h-5 px-1.5 rounded-lg bg-rose-100 text-rose-700 text-[10px] font-bold flex items-center">Dibatalkan</span>
                            @elseif($p->status === 'requested')
                                <span class="shrink-0 h-5 px-1.5 rounded-lg bg-violet-100 text-violet-700 text-[10px] font-bold flex items-center">Permintaan</span>
                            @elseif($p->status === 'ordered')
                                <span class="shrink-0 h-5 px-1.5 rounded-lg bg-amber-100 text-amber-700 text-[10px] font-bold flex items-center">Dipesan · belum datang</span>
                            @endif
                        </span>
                        <span class="block text-[12px] text-forest-900/50 truncate">{{ $p->items->count() }} bahan · {{ $p->items->pluck('ingredient.name')->filter()->take(3)->implode(', ') }}{{ $p->items->count() > 3 ? ', …' : '' }}</span>
                    </span>
                    <span class="text-right shrink-0">
                        <span class="block text-[15px] font-extrabold tracking-tight {{ $p->isVoid() ? 'line-through' : '' }}">{{ $rp($p->total) }}</span>
                        <span class="block text-[11px] text-forest-900/40">{{ $p->user?->name }}</span>
                    </span>
                    <svg class="w-4 h-4 shrink-0 text-forest-900/35 transition-transform duration-200" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>

                <div x-show="open" x-collapse x-cloak>
                    <div class="px-4 pb-4">
                        <ul class="rounded-2xl bg-canvas divide-y divide-forest-900/5">
                            @foreach($p->items as $it)
                                <li class="px-3.5 py-2.5 flex items-center justify-between gap-3 text-[13px]">
                                    <span class="min-w-0">
                                        <span class="block font-semibold truncate">{{ $it->ingredient?->name ?? '—' }}</span>
                                        <span class="block text-[12px] text-forest-900/50">
                                            @if($p->status === 'received')
                                                {{ $it->packs }} × {{ number_format($it->pack_size, 0, ',', '.') }} {{ $it->ingredient?->unit }} @ {{ $rp($it->pack_price) }}@if($it->pack_price > 0) · {{ $perUnit($it->unitCost()) }}/{{ $it->ingredient?->unit }}@endif
                                                @if($it->ordered_packs !== null && $it->ordered_packs !== $it->packs)
                                                    <span class="ml-1 font-semibold {{ $it->packs < $it->ordered_packs ? 'text-rose-600' : 'text-sky-700' }}">(dipesan {{ $it->ordered_packs }})</span>
                                                @endif
                                            @else
                                                Dipesan {{ $it->ordered_packs }} × {{ number_format($it->pack_size, 0, ',', '.') }} {{ $it->ingredient?->unit }} · perkiraan {{ $rp($it->pack_price) }}/kemasan
                                            @endif
                                        </span>
                                        @if($it->received_note)<span class="block text-[12px] italic text-amber-700">“{{ $it->received_note }}”</span>@endif
                                    </span>
                                    <span class="font-bold shrink-0">{{ $rp($p->status === 'received' ? $it->subtotal : $it->ordered_packs * $it->pack_price) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        {{-- Tanggal di depan = barang datang; kapan dipesannya ditulis di sini --}}
                        @if($p->status === 'received' && $p->received_at && $p->items->contains(fn ($it) => $it->ordered_packs !== null))
                            <p class="mt-2.5 text-[12px] text-forest-900/55">Dipesan {{ ($p->ordered_at ?? $p->created_at)->translatedFormat('j M Y') }} · datang {{ $p->received_at->translatedFormat('j M Y') }}</p>
                        @endif
                        @if($p->note)<p class="mt-2.5 text-[12px] italic text-forest-900/55">“{{ $p->note }}”</p>@endif
                        @unless($p->isVoid())
                            <div class="mt-3 flex flex-wrap justify-end gap-2">
                                <button type="button" wire:click="$set('voidId', {{ $p->id }})" class="tap h-9 px-4 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 text-[12px] font-semibold transition">{{ $p->status === 'received' ? 'Batalkan belanja' : 'Batalkan pesanan' }}</button>
                                @if($p->status === 'ordered' && $p->supplier?->phone)
                                    <a href="{{ $service->whatsappUrl($p, $storeName) }}" target="_blank" rel="noopener" class="tap h-9 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[12px] font-semibold flex items-center gap-1.5 transition">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" class="w-4 h-4"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" stroke-linejoin="round"/></svg> Kirim WA
                                    </a>
                                @endif
                                @if($p->status === 'requested')
                                    @php $phone = (bool) $p->supplier?->phone; @endphp
                                    <button type="button" wire:click="markOrdered({{ $p->id }})" wire:loading.attr="disabled" wire:target="markOrdered"
                                            class="tap h-9 px-4 rounded-lg text-[12px] font-semibold transition {{ $phone ? 'bg-white border border-forest-900/10 hover:border-forest-900/25' : 'bg-forest-900 text-white' }}">Tandai sudah dipesan</button>
                                    @if($phone)
                                        <button type="button" x-data="{ busy: false }" :disabled="busy"
                                                @click="busy = true; const tab = window.open('', '_blank'); $wire.markOrdered({{ $p->id }}, true)
                                                    .then((url) => { if (! url) return tab?.close(); if (tab) { tab.opener = null; tab.location.href = url } else window.location.href = url }, () => tab?.close())
                                                    .finally(() => busy = false)"
                                                class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[12px] font-semibold flex items-center gap-1.5 transition disabled:opacity-60">Pesan lewat WA</button>
                                    @endif
                                @elseif($p->status === 'ordered')
                                    <a href="{{ route('fnb.purchases.receive', $p->id) }}" wire:navigate class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[12px] font-semibold flex items-center transition">Barang datang · terima & cek</a>
                                @endif
                            </div>
                        @endunless
                    </div>
                </div>
            </section>
        @empty
            <div class="enter-rise rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-12 text-center">
                <span class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="cart" class="w-6 h-6" /></span>
                <div class="mt-4 font-semibold">Belum ada belanja tercatat</div>
                <p class="mt-1 text-sm text-forest-900/50 max-w-xs mx-auto">Catat belanja bahan supaya stok bertambah dan HPP menu selalu sesuai harga pasar terbaru.</p>
                <a href="{{ route('fnb.purchases.create') }}" wire:navigate class="tap mt-5 inline-flex h-11 px-5 rounded-lg bg-forest-900 text-white text-sm font-semibold items-center">+ Catat belanja pertama</a>
            </div>
        @endforelse
    </div>

    @if($hasMore)
        <button type="button" wire:click="$set('limit', {{ $limit + 20 }})" class="tap w-full h-12 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold transition">Tampilkan lebih banyak</button>
    @endif

    {{-- Konfirmasi batal --}}
    @if($confirming)
        <div x-data x-transition.opacity.duration.200ms class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('voidId', null)">
            <div @click.outside="$wire.set('voidId', null)" role="dialog" aria-modal="true"
                 class="enter-rise w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                <span class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center"><x-icon name="ban" class="w-5 h-5" stroke="2" /></span>
                <h3 class="mt-3 text-[18px] font-bold">{{ $confirming->status === 'received' ? 'Batalkan belanja ini?' : 'Batalkan pesanan ini?' }}</h3>
                <p class="mt-1 text-[13px] text-forest-900/55">{{ $confirming->place }} · {{ $confirming->purchased_on->translatedFormat('j M Y') }} · {{ $rp($confirming->total) }}.
                    {{ $confirming->status === 'received' ? 'Stok bahan dikurangi lagi dan harga kembali seperti sebelum belanja ini.' : 'Stok belum pernah berubah, jadi tidak ada yang dikembalikan.' }} Riwayat tetap tersimpan.</p>
                <div class="mt-4 flex gap-2">
                    <button type="button" wire:click="$set('voidId', null)" class="tap flex-1 h-12 rounded-lg bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition">Kembali</button>
                    <button type="button" wire:click="void" wire:loading.attr="disabled" wire:target="void"
                            class="tap flex-1 h-12 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold text-[14px] transition disabled:opacity-60">Ya, batalkan</button>
                </div>
            </div>
        </div>
    @endif
</div>

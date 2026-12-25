<?php

use App\Models\Ingredient;
use App\Services\StockControlService;
use App\Support\Storeroom;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Gudang & Dapur')]
class extends Component
{
    public string $search = '';
    // Keluarkan ke dapur
    public ?int $moveId = null;
    public int $moveQty = 0;
    public string $moveNote = '';
    // Hitung ulang isi gudang: kemasan utuh + sisa kemasan yang sudah dibuka
    public ?int $countId = null;
    public int $countPacks = 0;
    public int $countLoose = 0;
    public bool $confirmOff = false;

    public function setMode(bool $on, StockControlService $service): void
    {
        $service->setStoreroom($on);
        $this->confirmOff = false;
        $this->dispatch('toast', message: $on ? 'Gudang & dapur dinyalakan · belanja berikutnya masuk gudang' : 'Gudang dimatikan · isi gudang digabung ke dapur');
    }

    public function openMove(int $id): void
    {
        $ing = Ingredient::findOrFail($id);
        $this->moveId = $ing->id;
        $this->moveQty = min(max(1, $ing->pack_size), max(0, $ing->storeroom_stock));
        $this->moveNote = '';
        $this->resetErrorBag();
    }

    public function move(StockControlService $service): void
    {
        $this->validate(['moveQty' => ['required', 'integer', 'min:1']], [], ['moveQty' => 'Jumlah']);

        try {
            $service->transfer(Ingredient::findOrFail($this->moveId), $this->moveQty, $this->moveNote);
        } catch (\RuntimeException $e) {
            $this->addError('moveQty', $e->getMessage());
            return;
        }

        $name = Ingredient::find($this->moveId)?->name;
        $this->moveId = null;
        $this->dispatch('toast', message: "$name dikeluarkan ke dapur");
    }

    public function openCount(int $id): void
    {
        $ing = Ingredient::findOrFail($id);
        $stock = max(0, $ing->storeroom_stock);
        $this->countId = $ing->id;
        $this->countPacks = $ing->pack_size > 1 ? intdiv($stock, $ing->pack_size) : 0;
        $this->countLoose = $stock - $this->countPacks * $ing->pack_size;
        $this->resetErrorBag();
    }

    public function saveCount(StockControlService $service): void
    {
        $this->validate(['countPacks' => ['integer', 'min:0', 'max:1000000'], 'countLoose' => ['integer', 'min:0', 'max:100000000']],
            [], ['countPacks' => 'Kemasan utuh', 'countLoose' => 'Jumlah']);

        $ing = Ingredient::findOrFail($this->countId);
        $total = $this->countPacks * ($ing->pack_size > 1 ? $ing->pack_size : 0) + $this->countLoose;
        if ($total > 1_000_000_000) {
            $this->addError('countPacks', 'Jumlahnya terlalu besar.');
            return;
        }
        try {
            $diff = $service->recountStoreroom($ing, $total);
        } catch (\RuntimeException $e) {
            $this->addError('countLoose', $e->getMessage());
            return;
        }

        $this->countId = null;
        $loss = (int) round(-$diff * $ing->unitCost());
        $this->dispatch('toast', type: $loss > 0 ? 'warning' : 'success',
            message: $diff === 0 ? "Isi gudang $ing->name sudah cocok" : "Isi gudang $ing->name diperbarui".($loss > 0 ? ' · susut Rp '.number_format($loss, 0, ',', '.') : ''));
    }

    public function with(): array
    {
        return [
            'enabled'     => Storeroom::enabled(),
            'ingredients' => Ingredient::when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
                ->orderBy('name')->get(),
            'moving'      => $this->moveId ? Ingredient::find($this->moveId) : null,
            'counting'    => $this->countId ? Ingredient::find($this->countId) : null,
        ];
    }
};
?>

@php $num = fn ($n) => number_format((int) $n, 0, ',', '.'); @endphp

<div class="space-y-4">
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Gudang & Dapur</h1>
            <p class="text-[13px] text-forest-900/50">Pisahkan stok cadangan di gudang dari bahan yang sedang dipakai di dapur/display.</p>
        </div>
        @if($enabled)
            <a href="{{ route('fnb.counts.create') }}" wire:navigate class="tap h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center gap-2 transition">
                <x-icon name="clipboard" class="w-4 h-4 text-forest-900/60" /> Hitung sisa dapur
            </a>
        @endif
    </div>

    @unless($enabled)
        {{-- Belum dipakai: jelaskan alurnya --}}
        <section class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-6">
            <div class="relative max-w-xl">
                <span class="w-12 h-12 rounded-2xl bg-white/[0.08] border border-white/10 text-zest flex items-center justify-center"><x-icon name="package" class="w-6 h-6" /></span>
                <h2 class="mt-4 text-[20px] font-bold">Punya gudang atau lemari stok?</h2>
                <ol class="mt-3 space-y-2 text-[14px] text-white/75">
                    <li class="flex gap-2.5"><span class="w-6 h-6 shrink-0 rounded-full bg-zest text-forest-900 text-[12px] font-bold flex items-center justify-center">1</span> <span>Belanja & barang supplier masuk <b class="text-white">gudang</b>.</span></li>
                    <li class="flex gap-2.5"><span class="w-6 h-6 shrink-0 rounded-full bg-zest text-forest-900 text-[12px] font-bold flex items-center justify-center">2</span> <span>Keluarkan ke <b class="text-white">dapur/display</b> sesuai kebutuhan, mis. 1 bungkus atau 500 gram.</span></li>
                    <li class="flex gap-2.5"><span class="w-6 h-6 shrink-0 rounded-full bg-zest text-forest-900 text-[12px] font-bold flex items-center justify-center">3</span> <span>Menu terjual memotong stok dapur; saat tutup, sisa dapur dihitung.</span></li>
                </ol>
                <button type="button" wire:click="setMode(true)" class="tap mt-6 h-12 px-6 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition">Nyalakan gudang & dapur</button>
                <p class="mt-2 text-[12px] text-white/45">Stok sekarang dianggap stok dapur. Bisa dimatikan kapan saja.</p>
            </div>
        </section>
    @else
        <div class="enter-rise [--d:60ms] rounded-2xl bg-white border border-forest-900/5 p-2">
            <div class="relative">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                <input aria-label="Cari bahan" type="text" wire:model.live.debounce.300ms="search" placeholder="Cari bahan…" class="w-full h-12 pl-12 pr-4 rounded-2xl border-0 bg-canvas placeholder:text-forest-900/35 focus:ring-4 focus:ring-zest/50 text-[15px]">
            </div>
        </div>

        <section class="enter-rise [--d:100ms] rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <div class="hidden sm:grid grid-cols-[minmax(0,1fr)_120px_120px_220px] gap-3 px-5 pt-4 pb-2 text-[11px] font-semibold uppercase tracking-wide text-forest-900/45">
                <span>Bahan</span><span class="text-right">Gudang</span><span class="text-right">Dapur</span><span></span>
            </div>
            <ul class="divide-y divide-forest-900/5">
                @forelse($ingredients as $ing)
                    @php $lowKitchen = $ing->min_stock > 0 && $ing->stock <= $ing->min_stock; @endphp
                    <li wire:key="st-{{ $ing->id }}" class="px-5 py-3 grid grid-cols-2 sm:grid-cols-[minmax(0,1fr)_120px_120px_220px] gap-x-3 gap-y-2 items-center">
                        <div class="col-span-2 sm:col-span-1 min-w-0">
                            <div class="text-[14px] font-semibold truncate">{{ $ing->name }}</div>
                            <div class="text-[12px] text-forest-900/45">1 kemasan = {{ $num($ing->pack_size) }} {{ $ing->unit }}</div>
                        </div>
                        <div class="sm:text-right">
                            <div class="sm:hidden text-[11px] text-forest-900/45">Gudang</div>
                            <div class="text-[15px] font-extrabold">{{ $num($ing->storeroom_stock) }} <span class="text-[11px] font-semibold text-forest-900/45">{{ $ing->unit }}</span></div>
                        </div>
                        <div class="sm:text-right">
                            <div class="sm:hidden text-[11px] text-forest-900/45">Dapur</div>
                            <div class="text-[15px] font-extrabold {{ $lowKitchen ? 'text-amber-600' : '' }}">{{ $num($ing->stock) }} <span class="text-[11px] font-semibold text-forest-900/45">{{ $ing->unit }}</span></div>
                        </div>
                        <div class="col-span-2 sm:col-span-1 flex gap-2 sm:justify-end">
                            <button type="button" wire:click="openCount({{ $ing->id }})" aria-label="Hitung ulang isi gudang {{ $ing->name }}"
                                    class="tap h-9 px-3.5 rounded-lg border border-forest-900/15 text-[12px] font-semibold">Hitung</button>
                            <button type="button" wire:click="openMove({{ $ing->id }})" @disabled($ing->storeroom_stock <= 0)
                                    class="tap h-9 px-3.5 rounded-lg bg-forest-900 text-white text-[12px] font-semibold disabled:bg-canvas disabled:text-forest-900/30 transition">Keluarkan ke dapur</button>
                        </div>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-[14px] text-forest-900/50">Belum ada bahan. <a href="{{ route('fnb.ingredients') }}" wire:navigate class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Tambah bahan</a></li>
                @endforelse
            </ul>
        </section>

        <div class="flex justify-end">
            <button type="button" wire:click="$set('confirmOff', true)" class="text-[12px] font-semibold text-forest-900/45 hover:text-rose-600">Matikan gudang & dapur</button>
        </div>
    @endunless

    {{-- Keluarkan ke dapur --}}
    @if($moving)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('moveId', null)">
            <form novalidate wire:submit="move" @click.outside="$wire.set('moveId', null)" role="dialog" aria-modal="true"
                  class="enter-rise w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5 space-y-3">
                <div>
                    <h3 class="text-[18px] font-bold">Keluarkan {{ $moving->name }}</h3>
                    <p class="text-[13px] text-forest-900/55">Gudang {{ $num($moving->storeroom_stock) }} {{ $moving->unit }} → dapur {{ $num($moving->stock) }} {{ $moving->unit }}</p>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach([1, 2, 3] as $n)
                        @php $q = $n * max(1, $moving->pack_size); @endphp
                        @if($q <= $moving->storeroom_stock)
                            <button type="button" wire:click="$set('moveQty', {{ $q }})"
                                    class="tap h-9 px-3.5 rounded-lg text-[12px] font-semibold transition {{ $moveQty === $q ? 'bg-forest-900 text-white' : 'bg-canvas text-forest-900/70' }}">{{ $n }} kemasan</button>
                        @endif
                    @endforeach
                    <button type="button" wire:click="$set('moveQty', {{ $moving->storeroom_stock }})"
                            class="tap h-9 px-3.5 rounded-lg text-[12px] font-semibold transition {{ $moveQty === $moving->storeroom_stock ? 'bg-forest-900 text-white' : 'bg-canvas text-forest-900/70' }}">Semua</button>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Jumlah<x-ui.req /></span>
                    <div class="mt-1"><x-ui.number-input wireModel="moveQty" :suffix="$moving->unit" :max="$moving->storeroom_stock" /></div>
                    @error('moveQty') <span data-error="moveQty" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <input aria-label="Catatan pemindahan" type="text" wire:model="moveNote" maxlength="100" placeholder="Catatan (opsional), mis. untuk display pagi"
                       class="w-full h-11 rounded-xl border-forest-900/10 text-[14px] placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                <div class="flex gap-2 pt-1">
                    <button type="button" wire:click="$set('moveId', null)" class="tap flex-1 h-12 rounded-lg bg-canvas font-semibold text-[14px]">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="move" class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Keluarkan</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Hitung ulang isi gudang --}}
    @if($counting)
        @php
            $total = $countPacks * ($counting->pack_size > 1 ? $counting->pack_size : 0) + $countLoose;
            $diff = $total - $counting->storeroom_stock;
            $value = (int) round(abs($diff) * $counting->unitCost());
        @endphp
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('countId', null)">
            <form novalidate wire:submit="saveCount" @click.outside="$wire.set('countId', null)" role="dialog" aria-modal="true" aria-label="Hitung isi gudang"
                  class="enter-rise w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5 space-y-3">
                <div>
                    <h3 class="text-[18px] font-bold">Hitung isi gudang</h3>
                    <p class="text-[13px] text-forest-900/55">{{ $counting->name }} · tercatat {{ $num($counting->storeroom_stock) }} {{ $counting->unit }}</p>
                </div>
                @if($counting->pack_size > 1)
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Kemasan utuh <span class="font-normal text-forest-900/50">({{ $num($counting->pack_size) }} {{ $counting->unit }})</span></span>
                        <div class="mt-1"><x-ui.number-input wireModel="countPacks" suffix="kemasan" class="!pr-24" :max="1000000" /></div>
                        @error('countPacks') <span data-error="countPacks" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                @endif
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">{{ $counting->pack_size > 1 ? 'Sisa di kemasan yang sudah dibuka' : 'Jumlah yang ada sekarang' }}</span>
                    <div class="mt-1"><x-ui.number-input wireModel="countLoose" :suffix="$counting->unit" :max="100000000" /></div>
                    @error('countLoose') <span data-error="countLoose" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <p class="text-[13px] text-forest-900/70">Jadi {{ $num($total) }} {{ $counting->unit }}.
                    @if($diff === 0) Sama dengan catatan.
                    @else <b class="{{ $diff < 0 ? 'text-rose-600' : 'text-sky-700' }}">{{ $diff < 0 ? 'Kurang' : 'Lebih' }} {{ $num(abs($diff)) }} {{ $counting->unit }}{{ $value ? ' (Rp '.$num($value).')' : '' }}</b>{{ $diff < 0 ? ', dicatat sebagai susut.' : '.' }} @endif</p>
                <div class="flex gap-2 pt-1">
                    <button type="button" wire:click="$set('countId', null)" class="tap flex-1 h-12 rounded-lg bg-canvas font-semibold text-[14px]">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="saveCount" class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Simpan</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Matikan --}}
    @if($confirmOff)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('confirmOff', false)">
            <div @click.outside="$wire.set('confirmOff', false)" role="dialog" aria-modal="true"
                 class="enter-rise w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                <h3 class="text-[18px] font-bold">Matikan gudang & dapur?</h3>
                <p class="mt-1 text-[13px] text-forest-900/55">Isi gudang semua bahan digabung ke stok dapur, lalu stok kembali jadi satu.</p>
                <div class="mt-4 flex gap-2">
                    <button type="button" wire:click="$set('confirmOff', false)" class="tap flex-1 h-12 rounded-lg bg-canvas font-semibold text-[14px]">Kembali</button>
                    <button type="button" wire:click="setMode(false)" class="tap flex-1 h-12 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold text-[14px] transition">Ya, matikan</button>
                </div>
            </div>
        </div>
    @endif
</div>

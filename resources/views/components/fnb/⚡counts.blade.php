<?php

use App\Models\IngredientCount;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Hitung Sisa Bahan')]
class extends Component
{
    public int $limit = 20;

    public function with(): array
    {
        $month = IngredientCount::where('created_at', '>=', now()->startOfMonth());
        // Cara hitungnya sama dengan susut di Analisa usaha: per bahan, kurang dan lebihnya sebulan dijumlah dulu
        $monthLoss = IngredientCount::shortage(IngredientCount::netByMonth(TenantContext::id(), [now()->startOfMonth(), now()->endOfMonth()])[now()->format('Y-m')] ?? []);
        $rows = IngredientCount::with(['items.ingredient:id,name,unit', 'user:id,name'])->latest()->limit($this->limit + 1)->get();

        return [
            'counts'    => $rows->take($this->limit),
            'hasMore'   => $rows->count() > $this->limit,
            'monthLoss' => $monthLoss,
            'monthOffset' => max(0, -(int) (clone $month)->sum('loss_value') - $monthLoss),
            'monthCount' => (clone $month)->count(),
            'countedToday' => IngredientCount::whereDate('created_at', today())->exists(),
        ];
    }
};
?>

@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $rp = fn ($n) => 'Rp '.number_format(abs((int) $n), 0, ',', '.');
@endphp

<div class="space-y-4">
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Hitung Sisa Bahan</h1>
            <p class="text-[13px] text-forest-900/50">Cocokkan sisa bahan dengan pemakaian menurut resep. Selisihnya ketahuan: susut, terbuang, atau resep kurang pas.</p>
        </div>
        <a href="{{ route('fnb.counts.create') }}" wire:navigate
           class="tap h-11 pl-4 pr-1.5 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2.5 transition">
            Hitung sisa sekarang
            <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="clipboard" class="w-4 h-4" stroke="2.2" /></span>
        </a>
    </div>

    <div class="grid grid-cols-2 gap-2.5">
        <div class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-4">
            <div class="relative text-[12px] text-white/55">Susut {{ now()->translatedFormat('F') }}</div>
            <div class="relative mt-1 text-[22px] sm:text-[26px] whitespace-nowrap font-extrabold tracking-[-0.03em] leading-none {{ $monthLoss > 0 ? 'text-rose-300' : '' }}">{{ $monthLoss > 0 ? '−' : '' }}{{ $rp($monthLoss) }}</div>
            <div class="relative mt-1.5 text-[12px] text-white/70">{{ $monthCount }} kali hitung.@if($monthOffset > 10) {{ $rp($monthOffset) }} tidak ikut, karena bahannya lebih di hitungan lain.@endif</div>
        </div>
        <div class="enter-rise [--d:50ms] rounded-2xl bg-white border border-forest-900/5 p-4 flex flex-col justify-between">
            <span class="w-9 h-9 rounded-xl flex items-center justify-center {{ $countedToday ? 'bg-zest-soft text-forest-800' : 'bg-amber-100 text-amber-700' }}"><x-icon :name="$countedToday ? 'check' : 'clock'" class="w-[18px] h-[18px]" stroke="2" /></span>
            <div>
                <div class="mt-3 text-[15px] font-bold">{{ $countedToday ? 'Sudah dihitung hari ini' : 'Belum dihitung hari ini' }}</div>
                <div class="text-[12px] text-forest-900/50">Biasanya dilakukan saat tutup.</div>
            </div>
        </div>
    </div>

    <div class="space-y-2.5">
        @forelse($counts as $c)
            @php $changed = $c->items->filter(fn ($i) => $i->difference() !== 0); $surplus = $c->surplus(); @endphp
            <section wire:key="cnt-{{ $c->id }}" x-data="{ open: false }" class="enter-rise rounded-2xl bg-white border border-forest-900/5 overflow-hidden" style="--d: {{ min($loop->index, 6) * 40 }}ms">
                <button type="button" @click="open = ! open" :aria-expanded="open" class="w-full px-4 py-3.5 flex items-center gap-3 text-left hover:bg-canvas/60 transition-colors">
                    <span class="w-12 h-12 shrink-0 rounded-2xl bg-canvas flex flex-col items-center justify-center leading-none">
                        <span class="text-[16px] font-extrabold">{{ $c->created_at->format('d') }}</span>
                        <span class="mt-0.5 text-[10px] font-semibold uppercase text-forest-900/50">{{ $c->created_at->translatedFormat('M') }}</span>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block font-semibold text-[14px] truncate">{{ $c->items->count() }} bahan dihitung · {{ $c->created_at->format('H:i') }}</span>
                        <span class="block text-[12px] text-forest-900/50 truncate">{{ $changed->isEmpty() ? 'Semua cocok' : $changed->count().' bahan berbeda' }} · {{ $c->user?->name }}</span>
                    </span>
                    <span class="shrink-0 flex flex-col items-end gap-1">
                        @if($c->loss_value < 0)<span class="h-7 px-2.5 rounded-lg text-[12px] font-bold flex items-center bg-rose-100 text-rose-700">−{{ $rp($c->loss_value) }}</span>
                        @elseif($changed->isEmpty())<span class="h-7 px-2.5 rounded-lg text-[12px] font-bold flex items-center bg-zest-soft text-forest-800">Cocok</span>@endif
                        @if($surplus > 0)<span class="text-[12px] font-semibold text-sky-700">lebih {{ $rp($surplus) }}</span>@endif
                    </span>
                    <svg class="w-4 h-4 shrink-0 text-forest-900/35 transition-transform duration-200" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <div x-show="open" x-collapse x-cloak>
                    <div class="px-4 pb-4">
                        <ul class="rounded-2xl bg-canvas divide-y divide-forest-900/5">
                            @foreach($c->items as $it)
                                @php $d = $it->difference(); $u = $it->ingredient?->unit; @endphp
                                <li class="px-3.5 py-2.5 flex items-center justify-between gap-3 text-[13px]">
                                    <span class="min-w-0">
                                        <span class="block font-semibold truncate">{{ $it->ingredient?->name ?? '—' }}</span>
                                        <span class="block text-[12px] text-forest-900/50">Terpakai {{ $num($it->used_today) }} {{ $u }} · seharusnya {{ $num($it->expected) }} · dihitung {{ $num($it->counted) }} {{ $u }}</span>
                                    </span>
                                    <span class="shrink-0 text-right">
                                        <span class="block font-bold {{ $d < 0 ? 'text-rose-600' : ($d > 0 ? 'text-sky-700' : 'text-forest-800') }}">{{ $d === 0 ? 'Cocok' : ($d > 0 ? '+' : '−').$num(abs($d)).' '.$u }}</span>
                                        @if($d !== 0)<span class="block text-[11px] text-forest-900/45">{{ $d < 0 ? '−' : '+' }}{{ $rp($it->value()) }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        @if($c->note)<p class="mt-2.5 text-[12px] italic text-forest-900/55">“{{ $c->note }}”</p>@endif
                    </div>
                </div>
            </section>
        @empty
            <div class="enter-rise rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-12 text-center">
                <span class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="clipboard" class="w-6 h-6" /></span>
                <div class="mt-4 font-semibold">Belum pernah hitung sisa</div>
                <p class="mt-1 text-sm text-forest-900/50 max-w-xs mx-auto">Saat tutup, timbang sisa bahan. App membandingkan dengan pemakaian menurut resep.</p>
            </div>
        @endforelse
    </div>

    @if($hasMore)
        <button type="button" wire:click="$set('limit', {{ $limit + 20 }})" class="tap w-full h-12 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold transition">Tampilkan lebih banyak</button>
    @endif
</div>

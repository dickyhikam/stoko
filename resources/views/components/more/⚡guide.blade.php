<?php

use App\Support\BusinessType;
use App\Support\GuideTopics;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Lainnya › Panduan: cara pakai per topik (App\Support\GuideTopics), bisa dicari, dan tur bisa diputar ulang. */
new
#[Layout('components.layouts.app')]
#[Title('Panduan')]
class extends Component
{
    public function with(): array
    {
        $tenant = TenantContext::current();

        return [
            'sections' => GuideTopics::sections($tenant, TenantContext::role()),
            'isOwner'  => TenantContext::role() === 'owner',
            // Tur yang bisa diputar ulang dari kartu atas
            'tours'    => array_filter([
                'home'                                                       => 'Beranda',
                BusinessType::allows('fnb_cashier') ? 'fnb_cashier' : 'pos' => 'Layar kasir',
                'products' => TenantContext::hasRole(['owner', 'admin']) ? 'Halaman '.mb_strtolower(BusinessType::term('product')) : null,
            ]),
        ];
    }
};
?>

@php
    // Teks yang dicari per topik (judul, ringkasan, langkah, tips)
    $haystack = fn ($t) => mb_strtolower(implode(' ', [$t['title'], $t['summary'], ...$t['steps'], ...$t['tips']]));
@endphp
<div class="space-y-4"
     x-data="{
        q: '',
        open: null,
        match(text) { return this.q.trim() === '' || this.q.toLowerCase().split(/\s+/).filter(Boolean).every((w) => text.includes(w)) },
        any(texts) { return texts.some((t) => this.match(t)) },
     }"
     x-init="open = location.hash.slice(1) || null; if (open) $nextTick(() => document.getElementById('topik-' + open)?.scrollIntoView({ block: 'start' }))">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" wire:navigate class="tap w-10 h-10 shrink-0 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Panduan</h1>
            <p class="text-[13px] text-forest-900/55">Cara pakai Tosellba, langkah demi langkah.</p>
        </div>
    </div>

    {{-- Cari + tur singkat --}}
    <section class="relative overflow-hidden rounded-[24px] bg-forest-900 text-white p-5">
        <div class="pointer-events-none absolute -top-24 -right-16 w-64 h-64 rounded-full bg-zest/20 blur-3xl"></div>
        <div class="relative">
            <h2 class="text-[17px] font-bold">Mau melakukan apa hari ini?</h2>
            <div class="mt-3 relative">
                <x-icon name="search" class="w-4 h-4 text-forest-900/45 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" stroke="2" />
                <input type="search" x-model="q" placeholder="Cari: struk, hutang, stok, QRIS…" aria-label="Cari panduan"
                       class="w-full h-12 pl-11 pr-4 rounded-full border-0 bg-white text-forest-900 text-[14px] placeholder:text-forest-900/40 focus:ring-2 focus:ring-zest">
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <span class="text-[12px] text-white/55 self-center mr-1">Putar tur:</span>
                @foreach($tours as $tour => $label)
                    <form method="post" action="{{ route('guide.replay', $tour) }}">@csrf
                        <button type="submit" class="tap h-9 px-3.5 rounded-full bg-white/10 hover:bg-white/15 border border-white/10 text-[13px] font-semibold inline-flex items-center gap-1.5">
                            <x-icon name="sparkles" class="w-3.5 h-3.5 text-zest" /> {{ $label }}
                        </button>
                    </form>
                @endforeach
            </div>
        </div>
    </section>

    @foreach($sections as $section)
        <section x-show="any(@js(array_map($haystack, $section['topics'])))" class="space-y-2">
            <h2 class="px-1 pt-2 text-[12px] font-bold uppercase tracking-[0.08em] text-forest-900/45">{{ $section['title'] }}</h2>
            <div class="rounded-[22px] bg-white border border-forest-900/5 overflow-hidden divide-y divide-forest-900/5">
                @foreach($section['topics'] as $t)
                    <article id="topik-{{ $t['key'] }}" x-show="match(@js($haystack($t)))" class="scroll-mt-24">
                        <button type="button" @click="open = open === @js($t['key']) ? null : @js($t['key'])"
                                :aria-expanded="open === @js($t['key'])" aria-controls="isi-{{ $t['key'] }}"
                                class="w-full flex items-center gap-3 px-4 py-3.5 text-left hover:bg-canvas/50 transition">
                            <span class="w-10 h-10 shrink-0 rounded-xl bg-canvas text-forest-900/75 flex items-center justify-center">
                                <x-icon :name="$t['icon']" class="w-[18px] h-[18px]" />
                            </span>
                            <span class="flex-1 min-w-0">
                                <span class="flex items-center gap-2">
                                    <span class="font-semibold text-[15px]">{{ $t['title'] }}</span>
                                    @if($t['locked'])
                                        <span class="inline-flex items-center gap-1 h-5 px-2 rounded-full bg-zest-soft text-[10.5px] font-bold text-forest-800"><x-icon name="lock" class="w-3 h-3" stroke="2.4" /> Paket berbayar</span>
                                    @endif
                                </span>
                                <span class="block text-[12.5px] text-forest-900/55 leading-snug mt-0.5">{{ $t['summary'] }}</span>
                            </span>
                            <span class="shrink-0 text-forest-900/35 transition-transform" :class="open === @js($t['key']) ? 'rotate-180' : ''"><x-icon name="chevron-down" class="w-4 h-4" /></span>
                        </button>

                        <div id="isi-{{ $t['key'] }}" x-show="open === @js($t['key']) || q.trim() !== ''" x-collapse x-cloak>
                            <div class="px-4 pb-4 pl-[68px]">
                                <ol class="space-y-2.5">
                                    @foreach($t['steps'] as $n => $step)
                                        <li class="flex gap-2.5 text-[14px] leading-relaxed text-forest-900/80">
                                            <span class="w-6 h-6 shrink-0 rounded-full bg-forest-900 text-zest text-[11.5px] font-bold flex items-center justify-center mt-px">{{ $n + 1 }}</span>
                                            <span>{{ $step }}</span>
                                        </li>
                                    @endforeach
                                </ol>

                                @if($t['tips'])
                                    <div class="mt-3 rounded-2xl bg-zest-soft/60 px-3.5 py-3 space-y-1.5">
                                        @foreach($t['tips'] as $tip)
                                            <p class="flex gap-2 text-[13px] leading-relaxed text-forest-900/75"><x-icon name="sparkles" class="w-3.5 h-3.5 mt-1 shrink-0 text-forest-800" /><span>{{ $tip }}</span></p>
                                        @endforeach
                                    </div>
                                @endif

                                @if($t['link'] || $t['tour'] || ($t['locked'] && $isOwner))
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @if($t['locked'] && $isOwner)
                                            <a href="{{ route('more.plan') }}" wire:navigate class="tap h-10 px-4 rounded-full bg-zest text-forest-900 text-[13px] font-bold inline-flex items-center">Lihat paket</a>
                                        @endif
                                        @if($t['link'])
                                            <a href="{{ route($t['link']['route']) }}" wire:navigate class="tap h-10 px-4 rounded-full bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-1.5">
                                                {{ $t['link']['label'] }} <x-icon name="chevron-right" class="w-3.5 h-3.5" stroke="2.4" />
                                            </a>
                                        @endif
                                        @if($t['tour'])
                                            <form method="post" action="{{ route('guide.replay', $t['tour']) }}">@csrf
                                                <button type="submit" class="tap h-10 px-4 rounded-full bg-white border border-forest-900/15 text-[13px] font-semibold inline-flex items-center gap-1.5">
                                                    <x-icon name="sparkles" class="w-3.5 h-3.5" /> Tunjukkan di layar
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    <div x-show="! any(@js(collect($sections)->flatMap(fn ($s) => array_map($haystack, $s['topics']))->values()->all()))" x-cloak
         class="rounded-[22px] bg-white border border-dashed border-forest-900/15 p-6 text-center text-[14px] text-forest-900/55">
        Tidak ada panduan untuk "<span x-text="q"></span>". Coba kata lain, atau tanya tim kami di bawah.
    </div>

    {{-- Masih bingung → Bantuan --}}
    <a href="{{ route('support') }}" wire:navigate class="tap flex items-center gap-3 rounded-[22px] bg-white border border-forest-900/5 p-4 hover:border-forest-900/15 transition">
        <span class="w-10 h-10 shrink-0 rounded-xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="help" class="w-5 h-5" /></span>
        <span class="flex-1 min-w-0">
            <span class="block font-semibold text-[15px]">Masih bingung?</span>
            <span class="block text-[12.5px] text-forest-900/55">Tanya tim Tosellba lewat Bantuan. Kami balas di aplikasi.</span>
        </span>
        <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/35" />
    </a>
</div>

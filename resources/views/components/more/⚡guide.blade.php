<?php

use App\Support\BusinessType;
use App\Support\GuideTopics;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Lainnya › Panduan: daftar topik (App\Support\GuideTopics) yang bisa dicari. Isi tiap topik di more.guide-topic. */
new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Panduan')]
class extends Component
{
    public function with(): array
    {
        $tenant = TenantContext::current();
        $sections = GuideTopics::sections($tenant, TenantContext::role());

        return [
            'sections' => $sections,
            'featured' => GuideTopics::featured($sections),
            'tenant'   => $tenant,
            // Tur yang bisa diputar ulang; kasir tidak punya Beranda & halaman barang
            'tours'    => array_filter([
                'home'     => TenantContext::hasRole(['owner', 'admin']) ? 'Beranda' : null,
                BusinessType::allows('fnb_cashier') ? 'fnb_cashier' : 'pos' => 'Layar kasir',
                'products' => TenantContext::hasRole(['owner', 'admin']) ? 'Halaman '.mb_strtolower(BusinessType::term('product')) : null,
            ]),
        ];
    }
};
?>

@php
    $haystacks = fn ($topics) => array_map(GuideTopics::haystack(...), $topics);
    $chip = 'tap shrink-0 h-9 px-4 rounded-full border text-[13px] font-semibold whitespace-nowrap transition-colors';
@endphp
<div class="max-w-4xl mx-auto space-y-5"
     x-data="{
        q: '',
        section: '',
        get searching() { return this.q.trim() !== '' },
        match(text) { return this.q.toLowerCase().split(/\s+/).filter(Boolean).every((w) => text.includes(w)) },
        shows(key, texts) { return (this.searching || this.section === '' || this.section === key) && texts.some((t) => this.match(t)) },
     }">
    {{-- ===== Judul + cari ===== --}}
    <section class="enter-fade relative rounded-[28px] bg-forest-900 text-white p-5 lg:p-7">
        {{-- Hiasan dipotong di bungkusnya sendiri: kalau kartunya yang overflow-hidden, isinya ikut tergeser saat kolom cari difokus --}}
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 overflow-hidden rounded-[28px]">
            <div class="absolute -top-28 -right-20 w-72 h-72 rounded-full bg-zest/20 blur-3xl"></div>
            <x-icon name="compass" class="absolute -right-8 -bottom-10 w-40 h-40 text-white/[0.04]" stroke="1" />
        </div>
        <div class="relative">
            <h1 class="text-[24px] lg:text-[28px] font-extrabold tracking-[-0.02em] leading-tight">Panduan</h1>
            <p class="mt-1 text-[14px] text-white/65">Cara pakai Tosellba, langkah demi langkah dengan gambar.</p>
            <div class="mt-4 relative max-w-xl">
                <x-icon name="search" class="w-[18px] h-[18px] text-forest-900/45 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" stroke="2" />
                <input type="search" x-model="q" placeholder="Cari: struk, stok, QRIS…" aria-label="Cari panduan" autocomplete="off"
                       class="w-full h-[52px] pl-11 pr-4 rounded-2xl border-0 bg-white text-forest-900 text-[16px] placeholder:text-forest-900/40 focus:ring-4 focus:ring-zest/60">
            </div>
        </div>
    </section>

    {{-- ===== Paling sering dicari (bergambar) ===== --}}
    @if($featured)
        <section x-show="! searching" class="enter-rise [--d:60ms]">
            <h2 class="text-[16px] font-bold">Paling sering dicari</h2>
            {{-- HP & tablet: digeser ke samping sampai tepi layar; laptop: berjajar --}}
            <div class="mt-2.5 -mx-4 px-4 scroll-px-4 flex gap-3 overflow-x-auto snap-x [scrollbar-width:none] lg:mx-0 lg:px-0 lg:grid lg:grid-cols-4 lg:overflow-visible">
                @foreach($featured as $t)
                    <a href="{{ route('guide.topic', $t['key']) }}" wire:navigate
                       class="tap group w-[232px] shrink-0 snap-start lg:w-auto rounded-[22px] bg-white border border-forest-900/10 overflow-hidden hover:border-forest-900/25 hover:shadow-lg hover:shadow-forest-900/5 transition">
                        <img src="{{ GuideTopics::image(GuideTopics::cover($t), $tenant) }}" alt="" width="{{ GuideTopics::SHOT_W }}" height="{{ GuideTopics::SHOT_H }}"
                             loading="lazy" decoding="async" class="w-full aspect-[5/4] object-cover bg-canvas border-b border-forest-900/5">
                        <span class="block p-3.5">
                            <span class="block font-semibold text-[14.5px] leading-snug">{{ $t['title'] }}</span>
                            <span class="mt-1 block text-[12.5px] text-forest-900/55">{{ count($t['steps']) }} langkah</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ===== Semua topik ===== --}}
    <div class="enter-rise [--d:120ms] space-y-5">
        <div x-show="! searching" class="-mx-4 px-4 flex gap-2 overflow-x-auto [scrollbar-width:none] sm:mx-0 sm:px-0 sm:flex-wrap" role="group" aria-label="Bagian panduan">
            @foreach(['' => 'Semua'] + array_column($sections, 'title', 'key') as $key => $title)
                <button type="button" @click="section = @js($key)" :aria-pressed="section === @js($key)" class="{{ $chip }}"
                        :class="section === @js($key) ? 'bg-forest-900 border-forest-900 text-white' : 'bg-white border-forest-900/10 text-forest-900/65 hover:border-forest-900/25 hover:text-forest-900'">{{ $title }}</button>
            @endforeach
        </div>

        @foreach($sections as $section)
            <section x-show="shows(@js($section['key']), @js($haystacks($section['topics'])))">
                <h2 class="text-[16px] font-bold">{{ $section['title'] }}</h2>
                {{-- HP: satu kartu berisi daftar; tablet & laptop: dua kolom kartu --}}
                <div class="mt-2.5 grid max-sm:rounded-[22px] max-sm:bg-white max-sm:border max-sm:border-forest-900/10 max-sm:divide-y max-sm:divide-forest-900/5 max-sm:overflow-hidden sm:grid-cols-2 sm:gap-3">
                    @foreach($section['topics'] as $t)
                        <a href="{{ route('guide.topic', $t['key']) }}" wire:navigate x-show="match(@js(GuideTopics::haystack($t)))"
                           class="group flex items-center gap-3.5 px-4 py-3.5 hover:bg-canvas/60 transition
                                  sm:rounded-[22px] sm:bg-white sm:border sm:border-forest-900/10 sm:hover:bg-white sm:hover:border-forest-900/25 sm:hover:shadow-lg sm:hover:shadow-forest-900/5">
                            <span class="w-11 h-11 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon :name="$t['icon']" class="w-5 h-5" /></span>
                            <span class="flex-1 min-w-0">
                                <span class="block font-semibold text-[15px] leading-snug">{{ $t['title'] }}</span>
                                <span class="block mt-0.5 text-[13px] text-forest-900/60 leading-snug">{{ $t['summary'] }}</span>
                                @if($t['locked'])
                                    <span class="mt-1.5 inline-flex items-center gap-1 h-[22px] px-2 rounded-full bg-forest-900/[0.06] whitespace-nowrap text-[11px] font-semibold text-forest-900/70"><x-icon name="lock" class="w-3 h-3" stroke="2.4" /> Paket berbayar</span>
                                @endif
                            </span>
                            <x-icon name="chevron-right" class="w-4 h-4 shrink-0 text-forest-900/30 group-hover:text-forest-900 transition-colors" stroke="2.2" />
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach

        <div x-show="searching && ! @js(collect($sections)->flatMap(fn ($s) => $haystacks($s['topics']))->values()->all()).some((t) => match(t))" x-cloak
             class="rounded-[22px] bg-white border border-dashed border-forest-900/15 p-6 text-center">
            <div class="font-semibold">Tidak ada panduan untuk "<span x-text="q.trim()"></span>"</div>
            <p class="mt-1 text-[14px] text-forest-900/55">Coba kata lain, atau tanya tim kami di bawah.</p>
        </div>
    </div>

    {{-- ===== Ditunjukkan langsung di layar, atau tanya orang ===== --}}
    <div class="grid gap-3 sm:grid-cols-2 pt-1">
        <section class="rounded-[22px] bg-white border border-forest-900/10 p-4">
            <div class="flex items-center gap-3">
                <span class="w-11 h-11 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="sparkles" class="w-5 h-5" /></span>
                <div>
                    <h2 class="font-semibold text-[15px]">Tunjukkan langsung di layar</h2>
                    <p class="text-[13px] text-forest-900/60">Tur singkat, kurang dari 1 menit.</p>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($tours as $tour => $label)
                    <form method="post" action="{{ route('guide.replay', $tour) }}">@csrf
                        <button type="submit" class="tap h-9 px-3.5 rounded-full bg-canvas hover:bg-zest-soft text-[13px] font-semibold transition">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </section>
        @include('partials.guide.ask')
    </div>
</div>

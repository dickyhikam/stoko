<?php

use App\Support\Site;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.admin')]
#[Title('Landing Page')]
class extends Component
{
    public string $tab = 'hero'; // hero | stats | seo | testimonials

    public array $hero = [];
    public string $rotatorText = '';
    public array $stats = [];
    public array $seo = [];
    public bool $showTestimonials = true;

    public function mount(): void
    {
        $this->hero = Site::get('hero');
        $this->rotatorText = implode("\n", $this->hero['rotator']);
        $this->stats = Site::get('stats');
        $this->seo = Site::get('seo');
        $this->showTestimonials = (bool) Site::get('testimonials')['show'];
    }

    public function saveHero(): void
    {
        $this->validate([
            'hero.badge'     => ['required', 'string', 'max:80'],
            'hero.title_1'   => ['required', 'string', 'max:40'],
            'hero.title_2'   => ['required', 'string', 'max:40'],
            'hero.highlight' => ['nullable', 'string', 'max:30'],
            'hero.subtitle'  => ['required', 'string', 'max:300'],
            'rotatorText'    => ['required', 'string', 'max:500'],
        ], [], [
            'hero.badge' => 'Badge', 'hero.title_1' => 'Judul baris 1', 'hero.title_2' => 'Judul baris 2',
            'hero.subtitle' => 'Sub-judul', 'rotatorText' => 'Daftar "Cocok untuk"',
        ]);

        $rotator = collect(preg_split('/\R/', $this->rotatorText))->map(fn ($l) => trim($l))->filter()->take(10)->values()->all();
        $this->hero['rotator'] = $rotator;
        $this->hero['highlight'] = (string) ($this->hero['highlight'] ?? '');

        Site::put('hero', $this->hero);
        $this->dispatch('toast', message: 'Hero disimpan');
    }

    public function saveStats(): void
    {
        $this->validate([
            'stats'          => ['array', 'size:4'],
            'stats.*.value'  => ['required', 'integer', 'min:0', 'max:9999999'],
            'stats.*.suffix' => ['nullable', 'string', 'max:8'],
            'stats.*.label'  => ['required', 'string', 'max:90'],
        ], [], ['stats.*.value' => 'Angka', 'stats.*.label' => 'Keterangan']);

        Site::put('stats', array_map(fn ($s) => [
            'value' => (int) $s['value'], 'suffix' => (string) ($s['suffix'] ?? ''), 'label' => $s['label'],
        ], $this->stats));
        $this->dispatch('toast', message: 'Angka statistik disimpan');
    }

    public function saveSeo(): void
    {
        $this->validate([
            'seo.title'       => ['required', 'string', 'max:70'],
            'seo.description' => ['required', 'string', 'max:160'],
        ], [], ['seo.title' => 'Judul halaman', 'seo.description' => 'Deskripsi']);

        Site::put('seo', $this->seo);
        $this->dispatch('toast', message: 'SEO disimpan');
    }

    public function saveTestimonials(): void
    {
        Site::put('testimonials', ['show' => $this->showTestimonials]);
        $this->dispatch('toast', message: 'Pengaturan testimoni disimpan');
    }

    public function with(): array
    {
        return [
            'showingSample' => Site::showingSampleTestimonials(),
        ];
    }
};
?>

@php
    $input = 'mt-1 block w-full h-11 rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm';
    $err = fn ($k) => $errors->first($k);
@endphp

<div class="space-y-4">
    <x-admin.ui.page-header icon="monitor" title="Landing Page" subtitle="Perubahan langsung tampil di halaman depan. Tata letak & desain tetap di kode.">
        <a href="{{ url('/') }}" target="_blank" class="tap h-10 pl-4 pr-1.5 rounded-full bg-white border border-forest-900/5 text-[13px] font-semibold inline-flex items-center gap-2">
            Lihat landing <span class="w-7 h-7 rounded-full bg-zest flex items-center justify-center"><x-icon name="arrow-up-right" class="w-3.5 h-3.5" stroke="2.4" /></span>
        </a>
    </x-admin.ui.page-header>

    <div class="flex gap-1 overflow-x-auto p-1 rounded-[24px] bg-white border border-forest-900/5 text-sm">
        @foreach(['hero' => 'Hero', 'stats' => 'Angka', 'seo' => 'SEO', 'testimonials' => 'Testimoni'] as $k => $l)
            <button type="button" wire:click="$set('tab', '{{ $k }}')"
                    class="shrink-0 h-9 px-4 rounded-md font-medium {{ $tab === $k ? 'bg-forest-900 text-white' : 'text-forest-900/50 hover:text-ink' }}">{{ $l }}</button>
        @endforeach
    </div>

    {{-- Hero --}}
    @if($tab === 'hero')
        <form wire:submit="saveHero" class="rounded-[24px] bg-white border border-forest-900/5 p-5 space-y-4">
            <label class="block"><span class="text-sm font-medium">Badge kecil di atas judul<x-ui.req /></span>
                <input type="text" wire:model="hero.badge" class="{{ $input }}">
                @if($err('hero.badge'))<span class="text-danger text-xs">{{ $err('hero.badge') }}</span>@endif</label>
            <div class="grid sm:grid-cols-2 gap-3">
                <label class="block"><span class="text-sm font-medium">Judul baris 1<x-ui.req /></span>
                    <input type="text" wire:model="hero.title_1" class="{{ $input }}">
                    @if($err('hero.title_1'))<span class="text-danger text-xs">{{ $err('hero.title_1') }}</span>@endif</label>
                <label class="block"><span class="text-sm font-medium">Judul baris 2<x-ui.req /></span>
                    <input type="text" wire:model="hero.title_2" class="{{ $input }}">
                    @if($err('hero.title_2'))<span class="text-danger text-xs">{{ $err('hero.title_2') }}</span>@endif</label>
            </div>
            <label class="block"><span class="text-sm font-medium">Kata yang diberi warna lime</span>
                <input type="text" wire:model="hero.highlight" class="{{ $input }}" placeholder="mis. Tosellba">
                <span class="text-[11px] text-forest-900/50">Harus ada di judul baris 2. Kosongkan kalau tidak perlu.</span></label>
            <label class="block"><span class="text-sm font-medium">Sub-judul<x-ui.req /></span>
                <textarea wire:model="hero.subtitle" rows="3" class="mt-1 block w-full rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm"></textarea>
                @if($err('hero.subtitle'))<span class="text-danger text-xs">{{ $err('hero.subtitle') }}</span>@endif</label>
            <label class="block"><span class="text-sm font-medium">Daftar "Cocok untuk …"<x-ui.req /> (satu per baris, maks. 10)</span>
                <textarea wire:model="rotatorText" rows="6" class="mt-1 block w-full rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm"></textarea>
                @if($err('rotatorText'))<span class="text-danger text-xs">{{ $err('rotatorText') }}</span>@endif</label>
            <button type="submit" class="tap h-11 px-5 rounded-md bg-forest-900 text-white font-semibold text-sm">Simpan Hero</button>
        </form>
    @endif

    {{-- Angka --}}
    @if($tab === 'stats')
        <form wire:submit="saveStats" class="rounded-[24px] bg-white border border-forest-900/5 p-5 space-y-4">
            <p class="text-sm text-forest-900/50">Pastikan angkanya benar — angka yang dilebih-lebihkan bisa dianggap iklan menyesatkan.</p>
            @foreach($stats as $i => $st)
                <div wire:key="stat-{{ $i }}" class="grid grid-cols-[110px_80px_1fr] gap-2 items-start">
                    <label class="block"><span class="text-xs text-forest-900/50">Angka<x-ui.req /></span>
                        <input type="number" min="0" wire:model="stats.{{ $i }}.value" class="{{ $input }}"></label>
                    <label class="block"><span class="text-xs text-forest-900/50">Akhiran</span>
                        <input type="text" wire:model="stats.{{ $i }}.suffix" class="{{ $input }}" placeholder="+"></label>
                    <label class="block"><span class="text-xs text-forest-900/50">Keterangan<x-ui.req /></span>
                        <input type="text" wire:model="stats.{{ $i }}.label" class="{{ $input }}"></label>
                </div>
                @if($err("stats.$i.value") || $err("stats.$i.label"))<div class="text-danger text-xs -mt-2">{{ $err("stats.$i.value") ?: $err("stats.$i.label") }}</div>@endif
            @endforeach
            <button type="submit" class="tap h-11 px-5 rounded-md bg-forest-900 text-white font-semibold text-sm">Simpan Angka</button>
        </form>
    @endif

    {{-- SEO --}}
    @if($tab === 'seo')
        <form wire:submit="saveSeo" class="rounded-[24px] bg-white border border-forest-900/5 p-5 space-y-4">
            <label class="block"><span class="text-sm font-medium flex justify-between"><span>Judul halaman<x-ui.req /></span> <span class="text-xs text-forest-900/50" x-data x-text="($wire.seo.title?.length || 0) + '/70'"></span></span>
                <input type="text" wire:model="seo.title" maxlength="70" class="{{ $input }}">
                @if($err('seo.title'))<span class="text-danger text-xs">{{ $err('seo.title') }}</span>@endif</label>
            <label class="block"><span class="text-sm font-medium flex justify-between"><span>Deskripsi<x-ui.req /> (Google & pratinjau WhatsApp)</span> <span class="text-xs text-forest-900/50" x-data x-text="($wire.seo.description?.length || 0) + '/160'"></span></span>
                <textarea wire:model="seo.description" maxlength="160" rows="3" class="mt-1 block w-full rounded-md border-forest-900/10 bg-surface focus:border-forest-700 focus:ring-zest/50 text-sm"></textarea>
                @if($err('seo.description'))<span class="text-danger text-xs">{{ $err('seo.description') }}</span>@endif</label>
            <div class="rounded-md bg-canvas p-3 text-sm">
                <div class="text-xs text-forest-900/50 mb-1">Pratinjau hasil pencarian</div>
                <div class="text-[#1a0dab] text-[16px] truncate">{{ $seo['title'] ?? '' }}</div>
                <div class="text-[#006621] text-xs">{{ url('/') }}</div>
                <div class="text-forest-900/50 text-[13px] line-clamp-2">{{ $seo['description'] ?? '' }}</div>
            </div>
            <button type="submit" class="tap h-11 px-5 rounded-md bg-forest-900 text-white font-semibold text-sm">Simpan SEO</button>
        </form>
    @endif

    {{-- Testimoni --}}
    @if($tab === 'testimonials')
        <form wire:submit="saveTestimonials" class="rounded-[24px] bg-white border border-forest-900/5 p-5 space-y-4">
            @if($showingSample)
                <div class="rounded-md bg-warning/10 border border-warning/30 p-3 text-sm text-warning">
                    Landing sedang menampilkan <b>testimoni contoh</b> (bukan pelanggan asli). Tambahkan testimoni asli di menu
                    <a href="{{ route('admin.testimonials') }}" class="underline font-semibold">Testimoni</a>, atau sembunyikan bagian ini.
                </div>
            @endif
            <label class="flex items-center justify-between gap-3 cursor-pointer">
                <span>
                    <span class="block text-sm font-medium">Tampilkan bagian testimoni di landing</span>
                    <span class="block text-xs text-forest-900/50">Testimoni contoh hanya muncul selama belum ada testimoni asli yang disetujui.</span>
                </span>
                <input type="checkbox" wire:model="showTestimonials" class="rounded border-forest-900/10 text-forest-900 focus:ring-zest">
            </label>
            <button type="submit" class="tap h-11 px-5 rounded-md bg-forest-900 text-white font-semibold text-sm">Simpan</button>
        </form>
    @endif
</div>

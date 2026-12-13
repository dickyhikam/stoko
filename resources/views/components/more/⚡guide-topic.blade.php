<?php

use App\Support\GuideTopics;
use App\Support\TenantContext;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Satu topik panduan: langkah bergambar, tips, dan tombol menuju halamannya. Isi: App\Support\GuideTopics. */
new
#[Layout('components.layouts.app', ['wide' => true])]
class extends Component
{
    #[Locked]
    public string $topic;

    public function mount(string $topic): void
    {
        $this->topic = $topic;
        // Tautan dari teman bisa saja bukan untuk peran / jenis usaha ini: arahkan ke daftar, bukan halaman 404
        if (! $this->find()) {
            $this->redirectRoute('guide');
        }
    }

    public function rendering(View $view): void
    {
        $view->title($this->find()['title'] ?? 'Panduan');
    }

    private function find(): ?array
    {
        return GuideTopics::find(TenantContext::current(), TenantContext::role(), $this->topic);
    }

    public function with(): array
    {
        return [
            't'       => $this->find(),
            'tenant'  => TenantContext::current(),
            'isOwner' => TenantContext::role() === 'owner',
        ];
    }
};
?>

<div class="max-w-4xl mx-auto space-y-5">
@if($t)
    <header class="enter-fade">
        <a href="{{ route('guide') }}" wire:navigate class="tap -ml-1 h-9 pl-1 pr-3 rounded-full hover:bg-forest-900/[0.05] text-[13.5px] font-semibold text-forest-900/65 hover:text-forest-900 transition gap-1">
            <x-icon name="chevron-right" class="w-4 h-4 rotate-180" stroke="2.2" /> Semua panduan
        </a>
        <div class="mt-2 flex items-start gap-3.5">
            <span class="w-12 h-12 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon :name="$t['icon']" class="w-6 h-6" /></span>
            <div class="min-w-0">
                <h1 class="text-[22px] lg:text-[28px] font-extrabold tracking-[-0.02em] leading-tight">{{ $t['title'] }}</h1>
                <p class="mt-1 text-[14px] lg:text-[15px] leading-relaxed text-forest-900/65 max-w-xl">{{ $t['summary'] }}</p>
            </div>
        </div>

        @if($t['locked'])
            <div class="mt-4 flex items-center gap-3 rounded-2xl bg-zest-soft px-4 py-3 text-[14px]">
                <x-icon name="lock" class="w-[18px] h-[18px] shrink-0 text-forest-800" stroke="2" />
                <span class="flex-1">Fitur ini ada di paket berbayar.{{ $isOwner ? '' : ' Minta pemilik untuk naik paket.' }}</span>
                @if($isOwner)
                    <a href="{{ route('more.plan') }}" wire:navigate class="tap h-9 px-4 rounded-full bg-forest-900 text-white text-[13px] font-semibold">Lihat paket</a>
                @endif
            </div>
        @elseif($t['link'] || $t['tour'])
            <div class="mt-4 flex flex-wrap gap-2">
                @if($t['link'])
                    <a href="{{ route($t['link']['route']) }}" wire:navigate class="tap h-11 px-5 rounded-full bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold gap-1.5 transition">
                        {{ $t['link']['label'] }} <x-icon name="chevron-right" class="w-4 h-4" stroke="2.2" />
                    </a>
                @endif
                @if($t['tour'])
                    <form method="post" action="{{ route('guide.replay', $t['tour']) }}">@csrf
                        <button type="submit" class="tap h-11 px-5 rounded-full bg-white border border-forest-900/15 hover:border-forest-900/30 text-[14px] font-semibold gap-1.5 transition">
                            <x-icon name="sparkles" class="w-4 h-4" /> Tunjukkan di layar
                        </button>
                    </form>
                @endif
            </div>
        @endif
    </header>

    {{-- ===== Langkah ===== --}}
    <div class="enter-rise [--d:60ms] grid gap-4 sm:grid-cols-2">
        <ol class="contents">
        @foreach($t['steps'] as $step)
            @php $image = GuideTopics::image($step['shot'], $tenant); @endphp
            <li class="rounded-[22px] bg-white border border-forest-900/10 overflow-hidden">
                @if($image)
                    <img src="{{ $image }}" alt="Contoh layar langkah {{ $loop->iteration }}" width="{{ GuideTopics::SHOT_W }}" height="{{ GuideTopics::SHOT_H }}"
                         loading="{{ $loop->index < 2 ? 'eager' : 'lazy' }}" decoding="async" class="block w-full h-auto bg-canvas border-b border-forest-900/10">
                @endif
                <div class="flex gap-3 p-4">
                    <span class="w-7 h-7 shrink-0 rounded-full bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">{{ $loop->iteration }}</span>
                    <div class="min-w-0 pt-0.5">
                        <p class="text-[15px] leading-relaxed text-forest-900/80">{{ GuideTopics::html($step['text']) }}</p>
                        @if($step['route'])
                            <a href="{{ route($step['route']) }}" wire:navigate class="mt-1.5 inline-flex items-center gap-1 text-[13.5px] font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">
                                Buka halamannya <x-icon name="chevron-right" class="w-3.5 h-3.5" stroke="2.4" />
                            </a>
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
        </ol>

        @if($t['tips'])
            {{-- Jumlah langkah ganjil: tips mengisi kotak yang kosong di sebelahnya --}}
            <aside class="{{ count($t['steps']) % 2 === 0 ? 'sm:col-span-2' : 'sm:self-start' }} rounded-[22px] bg-zest-soft p-4 lg:p-5">
                <div class="flex items-center gap-2 text-[15px] font-bold"><x-icon name="sparkles" class="w-[18px] h-[18px]" /> Tips</div>
                <ul class="mt-2 space-y-2.5">
                    @foreach($t['tips'] as $tip)
                        <li class="text-[14px] leading-relaxed text-forest-900/80">{{ GuideTopics::html($tip) }}</li>
                    @endforeach
                </ul>
            </aside>
        @endif
    </div>

    {{-- ===== Topik sebelum & sesudahnya ===== --}}
    <nav aria-label="Panduan lain" class="grid gap-3 sm:grid-cols-2">
        @foreach(['next' => 'Selanjutnya', 'prev' => 'Sebelumnya'] as $dir => $label)
            @if($o = $t[$dir])
                <a href="{{ route('guide.topic', $o['key']) }}" wire:navigate rel="{{ $dir }}"
                   class="tap flex items-center gap-3 rounded-[22px] bg-white border border-forest-900/10 hover:border-forest-900/25 p-4 transition {{ $dir === 'next' ? 'sm:order-2' : 'sm:order-1 sm:flex-row-reverse sm:text-right' }}">
                    <span class="flex-1 min-w-0">
                        <span class="block text-[12.5px] text-forest-900/55">{{ $label }}</span>
                        <span class="block font-semibold text-[15px] leading-snug">{{ $o['title'] }}</span>
                    </span>
                    <span class="w-9 h-9 shrink-0 rounded-full bg-canvas flex items-center justify-center"><x-icon name="chevron-right" class="w-4 h-4 {{ $dir === 'prev' ? 'rotate-180' : '' }}" stroke="2.2" /></span>
                </a>
            @elseif($dir === 'prev')
                <span class="hidden sm:block"></span>
            @endif
        @endforeach
    </nav>

    @include('partials.guide.ask')
@endif
</div>

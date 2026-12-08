<?php

use App\Support\BusinessType;
use App\Support\Guide;
use App\Support\TenantContext;
use Livewire\Component;

/** Daftar "Mulai di sini" untuk pemilik usaha baru di Beranda. Langkah tercentang otomatis dari data toko. */
new class extends Component
{
    public function hide(): void
    {
        abort_unless(TenantContext::role() === 'owner', 403);
        Guide::hideChecklist(auth()->user(), TenantContext::current());
        $this->dispatch('toast', message: 'Daftar disembunyikan. Panduan bisa diulang dari menu Lainnya.');
    }

    public function with(): array
    {
        $tenant = TenantContext::current();
        $show = Guide::showChecklist(auth()->user(), $tenant, TenantContext::role());
        $steps = $show ? Guide::steps($tenant) : [];

        return [
            'steps' => $steps,
            'done'  => count(array_filter($steps, fn ($s) => $s['done'])),
            'store' => mb_strtolower(BusinessType::term('store', $tenant)),
        ];
    }
};
?>

@php
    $total = count($steps);
    $next = collect($steps)->firstWhere('done', false);
@endphp

<div>
    @if($total && $done < $total)
        <section class="rise relative overflow-hidden rounded-[28px] bg-white border border-forest-900/5 p-5 sm:p-6" style="--d:1" aria-labelledby="guide-title" data-tour="home-checklist">
            <div class="pointer-events-none absolute -top-24 -right-16 w-64 h-64 rounded-full bg-zest/25 blur-3xl"></div>

            <div class="relative flex items-start justify-between gap-4">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1.5 h-7 px-3 rounded-full bg-zest-soft border border-zest text-[12px] font-bold text-forest-800">
                        <x-icon name="sparkles" class="w-3.5 h-3.5" /> Mulai di sini
                    </span>
                    <h2 id="guide-title" class="mt-2.5 text-[19px] sm:text-[21px] font-extrabold tracking-[-0.02em] leading-snug">Siapkan {{ $store }} Anda dalam {{ $total }} langkah</h2>
                    <p class="mt-0.5 text-[13px] text-forest-900/55">Langkah tercentang sendiri begitu selesai.</p>
                </div>
                <div class="shrink-0 flex items-center gap-3">
                    {{-- Cincin kemajuan --}}
                    <div class="relative w-14 h-14" role="img" aria-label="{{ $done }} dari {{ $total }} langkah selesai">
                        <svg class="w-14 h-14 -rotate-90" viewBox="0 0 36 36">
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3.5" class="text-forest-900/[0.07]" />
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" pathLength="100"
                                    class="text-forest-900 transition-[stroke-dasharray] duration-700" stroke-dasharray="{{ round($done / $total * 100) }} 100" />
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center text-[12px] font-extrabold">{{ $done }}/{{ $total }}</span>
                    </div>
                    <button type="button" wire:click="hide" title="Sembunyikan" aria-label="Sembunyikan daftar"
                            class="w-9 h-9 rounded-full bg-canvas text-forest-900/50 hover:text-forest-900 flex items-center justify-center"><x-icon name="x" class="w-4 h-4" /></button>
                </div>
            </div>

            <ol class="relative mt-5 grid sm:grid-cols-2 xl:grid-cols-3 gap-2.5">
                @foreach($steps as $n => $s)
                    @php $isNext = $next && $next['key'] === $s['key']; @endphp
                    <li>
                        <a href="{{ route($s['route']) }}" wire:navigate
                           class="group h-full flex items-start gap-3 rounded-[20px] p-3.5 border transition-all duration-200
                                  {{ $isNext ? 'bg-forest-900 border-forest-900 text-white shadow-xl shadow-forest-900/15' : ($s['done'] ? 'bg-canvas/60 border-transparent' : 'bg-white border-forest-900/10 hover:border-forest-900/25 hover:-translate-y-0.5') }}">
                            <span class="w-9 h-9 shrink-0 rounded-xl flex items-center justify-center
                                         {{ $s['done'] ? 'bg-zest text-forest-900' : ($isNext ? 'bg-zest text-forest-900' : 'bg-canvas text-forest-900/60') }}">
                                @if($s['done'])
                                    <x-icon name="check" class="w-4 h-4" stroke="2.8" />
                                @else
                                    <x-icon :name="$s['icon']" class="w-[18px] h-[18px]" />
                                @endif
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5">
                                    <span class="text-[11px] font-bold {{ $isNext ? 'text-zest' : 'text-forest-900/35' }}">{{ $n + 1 }}</span>
                                    <span class="text-[14px] font-bold leading-snug {{ $s['done'] ? 'text-forest-900/45 line-through decoration-forest-900/25' : '' }}">{{ $s['title'] }}</span>
                                </span>
                                <span class="mt-0.5 block text-[12.5px] leading-relaxed {{ $isNext ? 'text-white/65' : 'text-forest-900/50' }}">{{ $s['done'] ? 'Selesai' : $s['desc'] }}</span>
                                @if($isNext)
                                    <span class="mt-2 inline-flex items-center gap-1 text-[12.5px] font-bold text-zest">Mulai <x-icon name="chevron-right" class="w-3.5 h-3.5 transition-transform group-hover:translate-x-0.5" stroke="2.6" /></span>
                                @endif
                            </span>
                        </a>
                    </li>
                @endforeach
            </ol>
            <a href="{{ route('guide') }}" wire:navigate class="relative mt-4 inline-flex items-center gap-1.5 text-[13px] font-semibold text-forest-900/60 hover:text-forest-900">
                <x-icon name="compass" class="w-4 h-4" /> Lihat panduan lengkap <x-icon name="chevron-right" class="w-3.5 h-3.5" stroke="2.4" />
            </a>
        </section>
    @endif
</div>

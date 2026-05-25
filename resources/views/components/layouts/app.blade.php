@props(['title' => null, 'subtitle' => null])

@php
    $trialDays = isset($currentTenant) && $currentTenant->isOnTrial()
        ? $currentTenant->trialDaysLeft()
        : null;
@endphp

<x-layouts.base :title="$title">
    <div class="min-h-screen flex flex-col">
        {{-- Header --}}
        <header class="sticky top-0 z-30 bg-surface/95 backdrop-blur border-b border-line">
            <div class="max-w-md mx-auto px-4 h-14 flex items-center justify-between">
                <div class="flex items-center gap-2 min-w-0">
                    <div class="w-8 h-8 rounded-md bg-primary/10 text-primary flex items-center justify-center font-bold shrink-0">S</div>
                    <livewire:layout.tenant-switcher />
                </div>
                <div class="flex items-center gap-2">
                    @if($trialDays !== null)
                        <a href="{{ route('more.plan') }}"
                           class="tap hidden xs:flex items-center text-[11px] font-medium px-2 py-1 rounded-full
                                  {{ $trialDays <= 3 ? 'bg-warning/15 text-warning' : 'bg-primary/10 text-primary' }}">
                            Trial: {{ $trialDays }}h
                        </a>
                    @endif
                    <a href="{{ route('more') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center" aria-label="Akun">
                        <svg class="w-5 h-5 text-ink" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16" stroke-linecap="round"/></svg>
                    </a>
                </div>
            </div>

            @if($trialDays !== null && $trialDays <= 3)
                <a href="{{ route('more.plan') }}"
                   class="block bg-warning/10 text-warning text-xs font-medium px-4 py-2 text-center border-t border-warning/20">
                    Trial Anda tinggal {{ $trialDays }} hari. <span class="underline">Naikkan paket</span>
                </a>
            @endif
        </header>

        <main class="flex-1 max-w-md mx-auto w-full px-4 pt-4 pb-28">
            {{ $slot }}
        </main>

        @include('partials.bottom-nav')
    </div>
</x-layouts.base>

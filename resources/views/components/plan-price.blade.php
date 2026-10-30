@props(['plan' => 'lengkap', 'tenant' => null, 'dark' => false, 'size' => 'lg', 'showLabel' => true, 'animate' => false])

{{-- Harga paket + harga normal dicoret saat promo/harga terkunci berlaku. Lihat PlanLimits::pricing(). --}}
@php
    $p = \App\Support\PlanLimits::pricing($plan, $tenant);
    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $big = $size === 'lg';
    // animate: garis coret ditarik + angka turun dari harga normal (dijalankan skrip landing)
    $anim = $animate && $p['discounted'];
@endphp

<div {{ $attributes }} @if($anim) data-price-wrap @endif>
    @if($p['discounted'])
        <div class="flex items-center gap-2 {{ $big ? 'text-[15px]' : 'text-[12px]' }}">
            <span class="{{ $anim ? 'strike-draw' : 'line-through' }} {{ $dark ? 'text-white/45' : 'text-forest-900/40' }}">{{ $rp($p['normal']) }}</span>
            @if($p['normal'] > 0)
                <span class="px-1.5 py-0.5 rounded-md text-[11px] font-bold {{ $dark ? 'bg-zest text-forest-900' : 'bg-rose-100 text-rose-700' }}">
                    −{{ round((1 - $p['price'] / $p['normal']) * 100) }}%
                </span>
            @endif
        </div>
    @endif
    <div class="flex items-baseline gap-1">
        <span class="{{ $big ? 'text-[38px]' : 'text-[22px]' }} font-extrabold tracking-tight leading-none tabular-nums {{ $dark && $p['discounted'] ? 'text-zest' : '' }}"
              @if($anim) data-price-from="{{ $p['normal'] }}" data-price-to="{{ $p['price'] }}" @endif>{{ $rp($p['price']) }}</span>
        <span class="text-sm {{ $dark ? 'text-white/55' : 'text-forest-900/50' }}">/bulan</span>
    </div>
    @if($showLabel && $p['discounted'])
        <div class="mt-1.5 text-[12px] {{ $dark ? 'text-white/60' : 'text-forest-900/55' }}">
            @if($p['locked'])
                Harga perkenalan Anda tetap berlaku
            @else
                {{ $p['label'] }} s.d. {{ $p['until']->translatedFormat('j M Y') }}
            @endif
        </div>
    @endif
</div>

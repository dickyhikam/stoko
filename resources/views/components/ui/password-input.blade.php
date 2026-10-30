@props([
    'wireModel' => null,
    'wireModifier' => null,     // mis. 'live.blur': nilai tetap tersinkron saat mengetik, dicek server saat kolom ditinggalkan
    'autocomplete' => 'current-password',
    'placeholder' => null,
    'id' => null,
])

@php
    // ID stabil per wireModel (bukan random per render — supaya tidak ganti tiap morph).
    $inputId = $id ?? 'pwd-' . preg_replace('/[^a-z0-9]/i', '-', $wireModel ?? 'field');

    // `class` dari pemanggil menggantikan gaya default (bukan digabung) supaya tidak bentrok
    // utility (mis. rounded-md vs rounded-2xl). pr-12 selalu ada untuk ruang tombol mata.
    $inputClass = $attributes->get('class')
        ?? 'block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-base';
@endphp

<div x-data="{ show: false }" wire:ignore.self class="relative">
    <input
        x-bind:type="show ? 'text' : 'password'"
        type="password"
        id="{{ $inputId }}"
        @if($wireModel) wire:model{{ $wireModifier ? '.'.$wireModifier : '' }}="{{ $wireModel }}" @endif
        autocomplete="{{ $autocomplete }}"
        @if($placeholder) placeholder="{{ $placeholder }}" @endif
        {{ $attributes->except('class') }}
        class="{{ $inputClass }} pr-12"
    >
    <button type="button"
            @click="show = !show"
            tabindex="-1"
            x-bind:aria-label="show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
            class="absolute inset-y-0 right-0 w-12 flex items-center justify-center text-muted hover:text-ink active:text-ink">
        {{-- Eye (terlihat) --}}
        <svg x-show="!show" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5">
            <path d="M2.5 12s3.5-7 9.5-7 9.5 7 9.5 7-3.5 7-9.5 7S2.5 12 2.5 12z" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="12" cy="12" r="3"/>
        </svg>
        {{-- Eye-off (disembunyikan) --}}
        <svg x-show="show" x-cloak viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5">
            <path d="M3 3l18 18 M10.6 10.6a2 2 0 0 0 2.8 2.8 M9.4 5.6A10 10 0 0 1 12 5c6 0 9.5 7 9.5 7a16 16 0 0 1-3 3.7 M6.4 6.4A16 16 0 0 0 2.5 12s3.5 7 9.5 7c1.4 0 2.7-.3 3.9-.8" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>
    </button>
</div>

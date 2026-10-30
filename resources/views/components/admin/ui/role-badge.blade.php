@props(['role'])

{{-- "Admin Toko" supaya tidak tertukar dengan Super Admin Tosellba --}}
@php
    [$label, $class] = match ($role) {
        'owner' => ['Owner', 'bg-forest-900 text-zest'],
        'admin' => ['Admin Toko', 'bg-sky-100 text-sky-800'],
        default => ['Kasir', 'bg-canvas text-forest-900/60'],
    };
@endphp

<span class="inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-full whitespace-nowrap {{ $class }}">{{ $label }}</span>

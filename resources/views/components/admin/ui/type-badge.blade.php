@props(['tenant'])

@php $isFnb = \App\Support\BusinessType::isFnb($tenant); @endphp

<span class="inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-full whitespace-nowrap {{ $isFnb ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">{{ $isFnb ? 'Warung' : 'Toko' }}</span>

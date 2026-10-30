@props(['businesses' => [], 'new' => null])

{{-- Pratinjau rail kiri aplikasi: usaha yang sudah ada + usaha baru yang sedang dibuat.
     $businesses: list of ['name', 'fnb', 'branches']; $new: ['name', 'fnb', 'type'] atau null (slot kosong). --}}
<div {{ $attributes->merge(['class' => 'flex items-start gap-5']) }}>
    <div class="w-[68px] shrink-0 rounded-[26px] bg-white p-3 shadow-2xl shadow-black/30 flex flex-col items-center gap-2.5">
        <span class="w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
            <x-icon name="package" class="w-[18px] h-[18px]" stroke="2.2" />
        </span>
        <span class="w-8 h-px bg-forest-900/10"></span>
        @foreach($businesses as $b)
            <span class="relative w-10 h-10 rounded-xl ring-1 ring-forest-900/10 text-forest-900/60 flex items-center justify-center text-[13px] font-extrabold">
                {{ mb_strtoupper(mb_substr($b['name'], 0, 1)) }}
                @if($b['fnb'])<span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-amber-400 ring-2 ring-white"></span>@endif
            </span>
            @for($i = 0; $i < min($b['branches'], 2); $i++)
                <span class="w-7 h-7 rounded-lg ring-1 ring-forest-900/10 text-forest-900/40 flex items-center justify-center text-[10px] font-extrabold">{{ mb_strtoupper(mb_substr($b['name'], 0, 1)) }}</span>
            @endfor
        @endforeach

        @if($new)
            <span class="brp-new relative w-10 h-10 rounded-xl bg-forest-900 text-zest flex items-center justify-center text-[13px] font-extrabold shadow-lg shadow-forest-900/30">
                <span class="absolute -inset-1.5 rounded-[14px] ring-2 ring-zest animate-pulse"></span>
                {{ trim($new['name']) !== '' ? mb_strtoupper(mb_substr(trim($new['name']), 0, 1)) : '?' }}
                @if($new['fnb'])<span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-amber-400 ring-2 ring-white"></span>@endif
            </span>
        @else
            <span class="w-10 h-10 rounded-xl border border-dashed border-forest-900/25 text-forest-900/40 flex items-center justify-center">
                <x-icon name="plus" class="w-[18px] h-[18px]" />
            </span>
        @endif
        <span class="h-16"></span>
    </div>

    @if($new)
        {{-- Tooltip seperti di aplikasi, menunjuk ke ikon usaha baru --}}
        @php
            // Sejajarkan dengan ikon baru: padding + logo + garis, lalu tiap usaha (40px) & cabang (28px) + jarak 10px
            $top = 12 + 40 + 10 + 1 + 10 + collect($businesses)->sum(fn ($b) => 50 + min($b['branches'], 2) * 38) - 4;
        @endphp
        <div style="margin-top: {{ $top }}px" class="brp-tip relative max-w-[260px] rounded-2xl bg-white/10 border border-white/15 backdrop-blur px-4 py-3">
            <span class="absolute -left-1.5 top-4 w-3 h-3 rotate-45 bg-white/10 border-l border-b border-white/15"></span>
            <span class="block text-[15px] font-bold break-words {{ trim($new['name']) === '' ? 'text-white/35' : '' }}">{{ trim($new['name']) !== '' ? $new['name'] : 'Nama usaha baru' }}</span>
            <span class="block text-[12px] text-white/50">{{ $new['type'] }} · Pusat · Owner</span>
        </div>
    @endif
</div>

@once
    <style>
        @keyframes brpIn { from { opacity: 0; transform: scale(.6) translateY(6px); } to { opacity: 1; transform: none; } }
        .brp-new { animation: brpIn .5s cubic-bezier(.34,1.56,.64,1) both; }
        .brp-tip { animation: brpIn .5s .1s cubic-bezier(.22,1,.36,1) both; }
        @media (prefers-reduced-motion: reduce) { .brp-new, .brp-tip { animation: none; } }
    </style>
@endonce

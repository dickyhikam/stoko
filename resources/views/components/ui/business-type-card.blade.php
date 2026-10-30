@props(['type', 'on' => false])

{{-- Kartu pilihan jenis usaha dengan cuplikan tampilan kasirnya (onboarding & tambah usaha).
     Atribut lain (wire:click, dsb.) diteruskan ke tombol. --}}
@php
    $t = \App\Support\BusinessType::all()[$type] ?? [];
    $fnb = $type === \App\Support\BusinessType::FNB;
    $examples = $fnb ? ['Seblak', 'Mie ayam', 'Kopi', 'Es teh'] : ['Sembako', 'Minuman', 'Rokok', 'Sabun'];
    $panel = $on ? 'bg-white/[.07] ring-white/10' : 'bg-canvas ring-forest-900/5';
    $row = $on ? 'bg-white/10' : 'bg-white';
    $muted = $on ? 'text-white/45' : 'text-forest-900/40';
@endphp

<button type="button" aria-pressed="{{ $on ? 'true' : 'false' }}"
        {{ $attributes->merge(['class' => 'btc group relative w-full text-left rounded-[26px] border p-3 transition-all duration-300 '
            .($on ? 'bg-forest-900 border-forest-900 text-white shadow-2xl shadow-forest-900/25' : 'bg-white border-forest-900/10 hover:border-forest-900/25 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-forest-900/5')]) }}>

    {{-- Cuplikan layar kasir --}}
    <span class="relative block h-[158px] rounded-[20px] ring-1 overflow-hidden p-3 {{ $panel }}">
        @if($fnb)
            <span class="grid grid-cols-3 gap-1.5">
                @foreach([['Seblak', '12rb', true], ['Mie Ayam', '12rb', false], ['Es Teh', '4rb', false], ['Geprek', '15rb', false], ['Bakso', '15rb', false], ['Kopi', '5rb', false]] as [$m, $p, $hot])
                    <span class="relative rounded-xl px-2 py-1.5 {{ $hot ? ($on ? 'bg-zest text-forest-900' : 'bg-forest-900 text-white') : $row }} {{ $hot ? 'btc-pop' : '' }}">
                        <span class="block text-[10px] font-bold leading-tight truncate">{{ $m }}</span>
                        <span class="block text-[9px] {{ $hot ? 'opacity-70' : $muted }}">{{ $p }}</span>
                    </span>
                @endforeach
            </span>
            <span class="mt-2 flex items-center gap-1">
                @foreach(['Level 3', '+ Ceker', '+ Telur', 'Kuah kental'] as $i => $c)
                    <span class="btc-chip px-1.5 py-0.5 rounded-full text-[9px] font-semibold whitespace-nowrap {{ $on ? 'bg-amber-300/90 text-forest-900' : 'bg-amber-100 text-amber-800' }}" style="animation-delay: {{ .15 * $i }}s">{{ $c }}</span>
                @endforeach
            </span>
        @else
            <span class="block space-y-1.5">
                @foreach([['Indomie Goreng', '3.500', 'Stok 48', false], ['Aqua 600 ml', '4.000', 'Stok 6', true], ['Minyakita 1 L', '17.500', 'Stok 21', false]] as [$n, $p, $s, $low])
                    <span class="flex items-center gap-2 rounded-xl px-2 py-1.5 {{ $row }}">
                        <x-icon name="barcode" class="w-3.5 h-3.5 shrink-0 {{ $muted }}" />
                        <span class="flex-1 min-w-0 text-[10px] font-bold truncate">{{ $n }}</span>
                        <span class="text-[10px] font-semibold">{{ $p }}</span>
                        <span class="px-1.5 py-0.5 rounded-full text-[9px] font-semibold {{ $low ? 'bg-amber-100 text-amber-800' : ($on ? 'bg-zest/20 text-zest' : 'bg-zest-soft text-forest-800') }}">{{ $s }}</span>
                    </span>
                @endforeach
            </span>
            {{-- Garis pemindai barcode --}}
            <span class="btc-scan absolute inset-x-3 top-3 h-px bg-rose-500/80 shadow-[0_0_10px_2px_rgba(244,63,94,.45)]"></span>
        @endif

        <span class="absolute right-2.5 bottom-2.5 inline-flex items-center gap-1 px-2 py-1 rounded-full text-[9px] font-bold {{ $on ? 'bg-zest text-forest-900' : 'bg-forest-900 text-zest' }}">
            <x-icon :name="$fnb ? 'utensils' : 'barcode'" class="w-3 h-3" stroke="2.4" />
            {{ $fnb ? 'Pesanan + topping' : 'Scan & stok' }}
        </span>
    </span>

    <span class="flex items-start gap-3 px-2 pt-4 pb-2">
        <span class="w-11 h-11 shrink-0 rounded-2xl flex items-center justify-center transition-colors {{ $on ? 'bg-zest text-forest-900' : 'bg-zest-soft text-forest-800 group-hover:bg-zest' }}">
            <x-icon :name="$fnb ? 'soup' : 'store'" class="w-6 h-6" />
        </span>
        <span class="min-w-0 flex-1">
            <span class="block font-bold text-[17px] leading-tight">{{ $t['label'] ?? $type }}</span>
            <span class="mt-1 block text-[12.5px] leading-snug {{ $on ? 'text-white/60' : 'text-forest-900/55' }}">{{ $t['desc'] ?? '' }}</span>
            <span class="mt-2.5 flex flex-wrap gap-1">
                @foreach($examples as $ex)
                    <span class="px-2 py-0.5 rounded-full text-[11px] {{ $on ? 'bg-white/10 text-white/75' : 'bg-canvas text-forest-900/55' }}">{{ $ex }}</span>
                @endforeach
            </span>
        </span>
        <span class="mt-0.5 w-6 h-6 shrink-0 rounded-full border-2 flex items-center justify-center transition {{ $on ? 'border-zest bg-zest text-forest-900' : 'border-forest-900/15 group-hover:border-forest-900/35' }}">
            @if($on)<x-icon name="check" class="w-3.5 h-3.5" stroke="3.2" />@endif
        </span>
    </span>
</button>

@once
    <style>
        @keyframes btcScan { 0%, 100% { transform: translateY(4px); opacity: 0; } 15%, 85% { opacity: 1; } 50% { transform: translateY(104px); } }
        @keyframes btcChip { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-2px); } }
        @keyframes btcPop { 0%, 100% { transform: scale(1); } 50% { transform: scale(1.06); } }
        .btc-scan { animation: btcScan 3.2s ease-in-out infinite; }
        .btc-chip { animation: btcChip 2.4s ease-in-out infinite; }
        .btc-pop { animation: btcPop 2.4s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) { .btc-scan, .btc-chip, .btc-pop { animation: none; } .btc-scan { display: none; } }
    </style>
@endonce

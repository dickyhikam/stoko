{{-- Satu meja di denah (kanvas ber-container-type, satuan cqw = % lebar kanvas).
     Butuh: $t (DiningTable), $box (x,y,w,h satuan kanvas), $status ('free'|'reserved'|'occupied'|'edit'),
     opsional $canvasH (tinggi kanvas, bawaan 640), $guests (kursi terisi), $detail (teks kecil), $selected, $attrs (atribut tambahan untuk elemen meja). --}}
@php
    $chairs = \App\Support\FloorPlan::chairs($t);
    $unitY = ($canvasH ?? \App\Models\DiningTable::CANVAS_H) / 100;   // satuan kanvas per 1% tinggi
    $guests ??= null;
    $selected ??= false;
    $detail ??= null;
    $round = $t->shape === 'round';
    [$body, $chairFull] = match ($status) {
        'reserved' => ['bg-sky-50 border-sky-300 text-sky-900', 'bg-sky-300 border-sky-400'],
        'occupied' => ['bg-amber-50 border-amber-300 text-amber-900', 'bg-amber-400 border-amber-500'],
        default    => ['bg-white border-forest-900/15 text-forest-900', 'bg-forest-900 border-forest-900'],
    };
    if ($status === 'edit') {
        $body = $selected ? 'bg-white border-forest-900 text-forest-900 ring-4 ring-zest' : 'bg-white border-forest-900/20 text-forest-900';
    }
    $chairEmpty = 'bg-white border-forest-900/20';
    $seat = 0;   // kursi ke-n, untuk mewarnai jumlah tamu
    $chair = function (string $side) use (&$seat, $guests, $chairFull, $chairEmpty) {
        $full = $guests !== null && $seat++ < $guests;
        $size = in_array($side, ['left', 'right'], true) ? 'w-[1.8cqw] h-[2.6cqw]' : 'w-[2.6cqw] h-[1.8cqw]';
        return '<span class="block '.$size.' rounded-[0.6cqw] border-[0.2cqw] '.($full ? $chairFull : $chairEmpty).'"></span>';
    };
@endphp
<div {{ ($attrs ?? new \Illuminate\View\ComponentAttributeBag())->merge([
        'class' => 'absolute group '.($t->is_active ? '' : 'opacity-40'),
        'style' => 'left: '.($box['x'] / 10).'%; top: '.round($box['y'] / $unitY, 3).'%; width: '.($box['w'] / 10).'%; height: '.round($box['h'] / $unitY, 3).'%',
     ]) }}>
    @if($round)
        {{-- Kursi melingkar --}}
        @for($i = 0; $i < $t->seats; $i++)
            <span class="absolute left-1/2 top-1/2 -ml-[1.3cqw] -mt-[0.9cqw]"
                  style="transform: rotate({{ round(360 / max(1, $t->seats) * $i, 2) }}deg) translateY(calc(-{{ $box['h'] / 20 }}cqw - 1.6cqw))">{!! $chair('top') !!}</span>
        @endfor
    @else
        <div class="absolute inset-x-[10%] bottom-full mb-[0.7cqw] flex justify-around">@for($i = 0; $i < $chairs['top']; $i++){!! $chair('top') !!}@endfor</div>
        <div class="absolute inset-y-[12%] left-full ml-[0.7cqw] flex flex-col justify-around">@for($i = 0; $i < $chairs['right']; $i++){!! $chair('right') !!}@endfor</div>
        <div class="absolute inset-x-[10%] top-full mt-[0.7cqw] flex justify-around">@for($i = 0; $i < $chairs['bottom']; $i++){!! $chair('bottom') !!}@endfor</div>
        <div class="absolute inset-y-[12%] right-full mr-[0.7cqw] flex flex-col justify-around">@for($i = 0; $i < $chairs['left']; $i++){!! $chair('left') !!}@endfor</div>
    @endif

    <div class="absolute inset-0 {{ $round ? 'rounded-full' : 'rounded-[1.4cqw]' }} border-[0.25cqw] {{ $body }} flex flex-col items-center justify-center text-center px-[0.6cqw] transition-shadow duration-200 {{ $t->is_active ? '' : 'border-dashed' }}">
        <span class="font-bold text-[max(12px,1.45cqw)] leading-tight truncate max-w-full">{{ $t->name }}</span>
        <span class="mt-[0.2cqw] text-[max(10px,1.15cqw)] font-semibold opacity-70 flex items-center gap-[0.35cqw]">
            <svg class="w-[max(11px,1.25cqw)] h-[max(11px,1.25cqw)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.3-5.5 6.5-5.5s5.9 2.1 6.5 5.5M16 11.5a3 3 0 1 0-.5-6M18.5 14.8c1.7.7 2.8 2.4 3 5.2" stroke-linecap="round"/></svg>
            {{ $guests !== null ? $guests.'/'.$t->seats : $t->seats }}
        </span>
        @if($detail && $status !== 'free')
            <span class="mt-[0.15cqw] text-[max(9px,1cqw)] font-medium truncate max-w-full opacity-80">{{ $detail }}</span>
        @endif
    </div>
</div>

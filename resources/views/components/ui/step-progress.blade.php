@props([
    'current' => 1,
    'labels'  => ['Akun', 'Jenis usaha', 'Data usaha', 'Paket'],
])

{{-- Progres alur daftar → onboarding. Langkah selesai terisi penuh + centang,
     langkah aktif terisi setengah, sisanya kosong.
     Saat halaman dibuka: garis terisi bergantian dari kiri dengan kecepatan sama di semua ruas
     (ruas penuh 360ms, setengah ruas 180ms); hanya ujung garis (langkah aktif) yang melambat.
     Setelah itu kelas .steps-ready mematikan animasi buka-halaman, jadi saat pindah langkah (Livewire)
     lebar berpindah lewat transition: ruas sebelumnya penuh dalam 180ms, ruas aktif menyambung tepat
     sesudahnya (delay 180ms) tanpa menunggu jeda animasi awal. wire:ignore.self menjaga kelas itu. --}}
<div {{ $attributes->merge(['class' => 'steps flex gap-1.5']) }} wire:ignore.self
     x-data x-init="setTimeout(() => $el.classList.add('steps-ready'), {{ 400 + max(0, $current - 1) * 360 }})">
    @foreach($labels as $i => $label)
        @php
            $n      = $i + 1;
            $done   = $n < $current;
            $active = $n === $current;
        @endphp
        <div class="flex-1 min-w-0">
            <div class="h-1.5 rounded-full bg-forest-900/10 overflow-hidden">
                <span class="block h-full rounded-full bg-forest-900 transition-[width] duration-[180ms]
                             {{ $done ? 'w-full step-fill ease-linear' : ($active ? 'w-1/2 step-fill ease-out delay-[180ms]' : 'w-0') }}"
                      style="--d: {{ 200 + $i * 360 }}ms; --dur: {{ $active ? 180 : 360 }}ms; --ease: {{ $active ? 'cubic-bezier(0.22, 1, 0.36, 1)' : 'linear' }}"></span>
            </div>
            <div class="mt-2 flex items-center gap-1 text-[12px] transition-colors duration-300
                        {{ $active ? 'font-semibold text-forest-900 whitespace-nowrap sm:truncate' : 'max-sm:invisible truncate' }}
                        {{ $active ? '' : ($done ? 'text-forest-900/55' : 'text-forest-900/35') }}">
                @if($done)
                    <svg class="w-3.5 h-3.5 shrink-0 text-forest-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                @else
                    <span class="shrink-0">{{ $n }}.</span>
                @endif
                {{ $label }}
            </div>
        </div>
    @endforeach
</div>

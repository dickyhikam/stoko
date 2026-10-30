@props(['id', 'steps' => []])

{{-- Tur singkat sekali per pengguna (lihat App\Support\Guide). Langkah: [['target' => kunci data-tour|null, 'title' => …, 'body' => …]].
     wire:ignore supaya pembaruan Livewire di halaman tidak mengganggu tur yang sedang berjalan. --}}
@if(count($steps) && ! \App\Support\Guide::hasSeen(auth()->user(), $id))
    <div wire:ignore x-data="guideTour(@js(array_values($steps)), @js(route('guide.seen', $id)))" x-init="start()"
         @keydown.escape.window="if (open) finish()">
        <template x-teleport="body">
            <div x-show="open" x-cloak class="fixed inset-0 z-[80]" role="dialog" aria-modal="true" aria-labelledby="tour-title-{{ $id }}">
                {{-- Lapisan gelap: berlubang di target (bayangan besar), atau penuh kalau tanpa target --}}
                <div class="absolute inset-0" :class="rect ? '' : 'bg-forest-950/60'" x-transition.opacity></div>
                <div x-show="rect" class="absolute rounded-[18px] ring-2 ring-zest transition-all duration-300 ease-out" :style="holeStyle">
                    <span class="absolute -inset-1.5 rounded-[22px] ring-2 ring-zest/40 animate-pulse motion-reduce:animate-none"></span>
                </div>

                <div x-trap.noscroll="open" class="absolute rounded-[22px] bg-white shadow-2xl p-5 transition-all duration-300 ease-out" :style="cardStyle">
                    <div class="flex items-center justify-between gap-3">
                        <span class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full bg-zest-soft text-[11px] font-bold text-forest-800">
                            <x-icon name="sparkles" class="w-3 h-3" /> Panduan <span x-text="(i + 1) + '/' + steps.length"></span>
                        </span>
                        <button type="button" @click="finish()" class="text-[12px] font-semibold text-forest-900/45 hover:text-forest-900">Lewati</button>
                    </div>
                    <h2 id="tour-title-{{ $id }}" class="mt-3 text-[16px] font-bold leading-snug" x-text="step.title"></h2>
                    <p class="mt-1 text-[13.5px] text-forest-900/65 leading-relaxed" x-text="step.body"></p>

                    <div class="mt-4 flex items-center gap-2">
                        <div class="flex gap-1 mr-auto" aria-hidden="true">
                            <template x-for="(s, n) in steps" :key="n">
                                <span class="h-1.5 rounded-full transition-all duration-300" :class="n === i ? 'w-5 bg-forest-900' : 'w-1.5 bg-forest-900/15'"></span>
                            </template>
                        </div>
                        <button type="button" x-show="i > 0" @click="prev()" class="tap h-10 px-4 rounded-full bg-canvas text-[13px] font-semibold">Kembali</button>
                        <button type="button" @click="next()" class="tap h-10 px-5 rounded-full bg-forest-900 text-white text-[13px] font-semibold" x-text="last ? 'Selesai' : 'Lanjut'"></button>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endif

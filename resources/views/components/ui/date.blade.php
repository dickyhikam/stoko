@props([
    'placeholder' => 'Pilih tanggal',
    'min'         => null,     // 'Y-m-d'
    'max'         => null,     // 'Y-m-d'
    'clearable'   => false,    // tampilkan tombol Hapus
    'ariaLabel'   => null,
    'wrapper'     => '',       // kelas tata letak untuk pembungkus
])

{{-- Pengganti <input type="date"> bawaan browser. Nilai 'Y-m-d' (sama seperti input date), ikat dengan wire:model / x-model.
     Kalender berbahasa Indonesia (minggu mulai Senin), di-teleport ke <body> & menempel ke tombol (x-anchor). --}}
@php
    $model = $attributes->filter(fn ($v, $k) => str_starts_with($k, 'wire:model') || str_starts_with($k, 'x-model'));
    $trigger = $attributes
        ->filter(fn ($v, $k) => ! str_starts_with($k, 'wire:model') && ! str_starts_with($k, 'x-model'))
        ->merge(['class' => 'w-full h-12 px-4 rounded-xl border border-forest-900/10 bg-white text-left text-[15px] flex items-center justify-between gap-2 transition hover:border-forest-900/25 focus:outline-none focus:border-forest-900 focus:ring-4 focus:ring-zest/50 disabled:opacity-60']);
@endphp

<div x-data="{
        value: null, open: false,
        view: { y: 0, m: 0 },          // bulan yang sedang ditampilkan (m: 0-11)
        cursor: null,                  // tanggal yang disorot keyboard ('Y-m-d')
        min: @js($min), max: @js($max),
        months: ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'],
        days: ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'],
        iso(y, m, d) { const t = new Date(y, m, d); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0') },
        parse(s) { const [y, m, d] = String(s || '').split('-').map(Number); return y ? new Date(y, m - 1, d) : null },
        get today() { const t = new Date(); return this.iso(t.getFullYear(), t.getMonth(), t.getDate()) },
        get label() {
            const d = this.parse(this.value);
            return d ? this.days[d.getDay()] + ', ' + d.getDate() + ' ' + this.months[d.getMonth()].slice(0, 3) + ' ' + d.getFullYear() : null;
        },
        // 6 minggu × 7 hari, mulai Senin
        get grid() {
            const first = new Date(this.view.y, this.view.m, 1);
            const offset = (first.getDay() + 6) % 7;
            return Array.from({ length: 42 }, (_, i) => {
                const d = new Date(this.view.y, this.view.m, 1 - offset + i);
                const iso = this.iso(d.getFullYear(), d.getMonth(), d.getDate());
                return { iso, day: d.getDate(), inMonth: d.getMonth() === this.view.m, weekend: d.getDay() === 0 };
            });
        },
        allowed(iso) { return (! this.min || iso >= this.min) && (! this.max || iso <= this.max) },
        show() {
            if (this.$refs.trigger.disabled) return;
            const base = this.parse(this.value) || this.parse(this.today);
            this.view = { y: base.getFullYear(), m: base.getMonth() };
            this.cursor = this.value || this.today;
            this.open = true;
            this.$nextTick(() => this.$refs.panel.focus());
        },
        close(refocus = true) { this.open = false; if (refocus) this.$refs.trigger.focus() },
        pick(iso) { if (! this.allowed(iso)) return; this.value = iso; this.close() },
        shiftMonth(n) { const d = new Date(this.view.y, this.view.m + n, 1); this.view = { y: d.getFullYear(), m: d.getMonth() } },
        moveCursor(days) {
            const d = this.parse(this.cursor); d.setDate(d.getDate() + days);
            this.cursor = this.iso(d.getFullYear(), d.getMonth(), d.getDate());
            this.view = { y: d.getFullYear(), m: d.getMonth() };
        },
     }"
     x-modelable="value" {{ $model }}
     class="relative {{ $wrapper }}">
    <button type="button" x-ref="trigger" @click="open ? close() : show()" @keydown.arrow-down.prevent="show()"
            aria-haspopup="dialog" :aria-expanded="open" @if($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
            {{ $trigger }}>
        <span class="truncate" :class="label ? '' : 'text-forest-900/35'" x-text="label || @js($placeholder)"></span>
        <svg class="w-[18px] h-[18px] shrink-0 text-forest-900/45" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4.5" width="18" height="16.5" rx="3"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak x-ref="panel" tabindex="-1" role="dialog" aria-label="Pilih tanggal"
             x-anchor.bottom-start.offset.6="$refs.trigger"
             @click.stop
             @click.outside="if (! $refs.trigger.contains($event.target)) close(false)"
             @keydown.escape.prevent.stop="close()"
             @keydown.arrow-left.prevent="moveCursor(-1)" @keydown.arrow-right.prevent="moveCursor(1)"
             @keydown.arrow-up.prevent="moveCursor(-7)" @keydown.arrow-down.prevent="moveCursor(7)"
             @keydown.page-up.prevent="shiftMonth(-1)" @keydown.page-down.prevent="shiftMonth(1)"
             @keydown.enter.prevent="pick(cursor)"
             x-transition:enter="transition ease-out-soft duration-150"
             x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="z-[70] w-[300px] rounded-[22px] bg-white border border-forest-900/10 shadow-2xl shadow-forest-950/15 p-3 font-display text-forest-900 outline-none">
            {{-- Bulan --}}
            <div class="flex items-center justify-between gap-2 px-1">
                <button type="button" @click="shiftMonth(-1)" aria-label="Bulan sebelumnya" class="w-9 h-9 rounded-full hover:bg-canvas flex items-center justify-center transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m15 6-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <div class="text-[14px] font-bold" x-text="months[view.m] + ' ' + view.y"></div>
                <button type="button" @click="shiftMonth(1)" aria-label="Bulan berikutnya" class="w-9 h-9 rounded-full hover:bg-canvas flex items-center justify-center transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m9 6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>

            {{-- Hari --}}
            <div class="mt-2 grid grid-cols-7 text-center text-[11px] font-semibold text-forest-900/40">
                <template x-for="d in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="d"><span class="h-7 leading-7" :class="d === 'Min' && 'text-rose-400'" x-text="d"></span></template>
            </div>
            <div class="grid grid-cols-7 gap-0.5">
                <template x-for="c in grid" :key="c.iso">
                    <button type="button" @click="pick(c.iso)" :disabled="! allowed(c.iso)" :aria-pressed="c.iso === value" :aria-label="c.iso"
                            class="h-9 rounded-xl text-[13px] font-semibold transition-colors relative disabled:cursor-not-allowed"
                            :class="[
                                c.iso === value ? 'bg-forest-900 text-zest' : (allowed(c.iso) ? 'hover:bg-canvas' : 'text-forest-900/20 line-through'),
                                c.iso !== value && allowed(c.iso) ? (c.inMonth ? (c.weekend ? 'text-rose-500' : 'text-forest-900') : 'text-forest-900/30') : '',
                                c.iso === cursor && c.iso !== value ? 'ring-2 ring-zest' : '',
                            ]">
                        <span x-text="c.day"></span>
                        <span x-show="c.iso === today && c.iso !== value" class="absolute bottom-1 left-1/2 -translate-x-1/2 w-1 h-1 rounded-full bg-forest-700"></span>
                    </button>
                </template>
            </div>

            <div class="mt-2 pt-2 border-t border-forest-900/5 flex items-center justify-between">
                <button type="button" @click="pick(today)" :disabled="! allowed(today)" class="h-9 px-3 rounded-full text-[12px] font-semibold text-forest-900/70 hover:bg-canvas disabled:opacity-40 transition">Hari ini</button>
                @if($clearable)
                    <button type="button" @click="value = null; close()" class="h-9 px-3 rounded-full text-[12px] font-semibold text-rose-600 hover:bg-rose-50 transition">Hapus</button>
                @endif
            </div>
        </div>
    </template>
</div>

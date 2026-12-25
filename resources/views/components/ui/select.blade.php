@props([
    'options'     => [],       // [value => label], atau list [['value' => …, 'label' => …]]
    'placeholder' => 'Pilih…',
    'searchable'  => null,     // null = otomatis kalau pilihan lebih dari 8
    'ariaLabel'   => null,
    'wrapper'     => '',       // kelas tata letak untuk pembungkus (mis. flex-1, w-1/2)
])

{{-- Pengganti <select> bawaan browser. Ikat dengan wire:model / x-model seperti input biasa (lewat x-modelable).
     Keyboard: panah, Enter, Esc; ketik untuk mencari. Daftar dipindah ke <body> dan menempel ke tombol (x-anchor),
     jadi tidak terpotong kartu ber-overflow dan otomatis membuka ke atas kalau mentok di bawah layar.
     @click.stop: daftar ada di luar pop-up yang memuatnya, jadi tanpa itu memilih isi daftar dianggap klik di luar
     dan pop-up-nya ikut tertutup. --}}
@php
    $items = collect($options)
        ->map(fn ($label, $value) => is_array($label) ? $label : ['value' => $value, 'label' => (string) $label])
        ->values();
    $searchable ??= $items->count() > 8;
    $model = $attributes->filter(fn ($v, $k) => str_starts_with($k, 'wire:model') || str_starts_with($k, 'x-model'));
    // Ukuran bawaan dilepas kalau pemakai menentukan sendiri (h-11 kalah dari h-12 di CSS, jadi tidak cukup ditambahkan)
    $own = ' '.$attributes->get('class');
    $size = collect(['h-12' => '/\sh-/', 'px-4' => '/\spx-/', 'text-[15px]' => '/\stext-(\[\d|xs|sm|base)/', 'rounded-xl' => '/\srounded-/'])
        ->reject(fn ($pattern) => preg_match($pattern, $own))->keys()->implode(' ');
    $trigger = $attributes
        ->filter(fn ($v, $k) => ! str_starts_with($k, 'wire:model') && ! str_starts_with($k, 'x-model'))
        ->merge(['class' => $size.' w-full border border-forest-900/10 bg-white text-left flex items-center justify-between gap-2 transition hover:border-forest-900/25 focus:outline-none focus:border-forest-900 focus:ring-4 focus:ring-zest/50 disabled:opacity-60 disabled:cursor-not-allowed']);
@endphp

<div x-data="{
        value: null, open: false, q: '', active: 0,
        items: @js($items),
        searchable: @js($searchable),
        get filtered() {
            const q = this.q.trim().toLowerCase();
            return q ? this.items.filter(i => String(i.label).toLowerCase().includes(q)) : this.items;
        },
        // null dan '' dianggap sama (pilihan kosong); dibandingkan sebagai teks supaya 0 tidak tertukar dengan ''
        same(a, b) { return String(a ?? '') === String(b ?? '') },
        get selected() { return this.items.find(i => this.same(i.value, this.value)) },
        show(query = '') {
            if (this.$refs.trigger.disabled) return;
            this.q = query;
            this.open = true;
            this.active = Math.max(0, this.filtered.findIndex(i => this.same(i.value, this.value)));
            this.$nextTick(() => { (this.$refs.search || this.$refs.list).focus(); this.reveal(); });
        },
        close(refocus = true) { this.open = false; if (refocus) this.$refs.trigger.focus(); },
        pick(item) { this.value = item.value; this.close(); },
        move(step) {
            const n = this.filtered.length;
            if (! n) return;
            this.active = (this.active + step + n) % n;
            this.reveal();
        },
        reveal() { this.$nextTick(() => this.$refs.list?.querySelector('.is-active')?.scrollIntoView({ block: 'nearest' })) },
     }"
     x-modelable="value" {{ $model }}
     class="relative {{ $wrapper }}">
    <button type="button" x-ref="trigger" @click="open ? close() : show()"
            @keydown.arrow-down.prevent="show()" @keydown.arrow-up.prevent="show()"
            @keydown="if (searchable && $event.key.length === 1 && ! $event.metaKey && ! $event.ctrlKey && $event.key !== ' ') { $event.preventDefault(); show($event.key) }"
            aria-haspopup="listbox" :aria-expanded="open" @if($ariaLabel) aria-label="{{ $ariaLabel }}" @endif
            {{ $trigger }}>
        <span class="truncate" :class="selected ? '' : 'text-forest-900/35'" x-text="selected ? selected.label : @js($placeholder)"></span>
        <svg class="w-4 h-4 shrink-0 text-forest-900/45 transition-transform duration-200" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
    </button>

    <template x-teleport="body">
        <div x-show="open" x-cloak
             x-anchor.bottom-start.offset.6="$refs.trigger"
             :style="{ width: Math.max($refs.trigger.offsetWidth, 200) + 'px' }"
             @click.stop
             @click.outside="if (! $refs.trigger.contains($event.target)) close(false)"
             @keydown.escape.prevent.stop="close()"
             @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
             @keydown.enter.prevent="filtered[active] && pick(filtered[active])"
             @keydown.tab="close(false)"
             x-transition:enter="transition ease-out-soft duration-150"
             x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
             x-transition:leave="transition ease-in duration-100"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="z-[70] rounded-2xl bg-white border border-forest-900/10 shadow-2xl p-1.5 font-display text-forest-900">
            <template x-if="searchable">
                <div class="relative mb-1">
                    <svg class="w-4 h-4 text-forest-900/35 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                    <input aria-label="Cari pilihan" x-ref="search" type="text" x-model="q" @input="active = 0" placeholder="Cari…" autocomplete="off"
                           class="w-full h-10 pl-9 pr-3 rounded-xl border-0 bg-canvas text-[14px] placeholder:text-forest-900/35 focus:ring-2 focus:ring-zest/60">
                </div>
            </template>
            <ul x-ref="list" tabindex="-1" role="listbox" class="max-h-64 overflow-y-auto overscroll-contain outline-none">
                <template x-for="(item, idx) in filtered" :key="String(item.value) + idx">
                    <li role="option" :aria-selected="same(item.value, value)" @click="pick(item)" @mousemove="active = idx"
                        class="flex items-center justify-between gap-2 px-3 min-h-10 py-2 rounded-xl text-[14px] cursor-pointer transition-colors"
                        :class="[idx === active ? 'is-active bg-canvas' : '', same(item.value, value) ? 'font-semibold' : 'text-forest-900/80']">
                        <span class="truncate" x-text="item.label"></span>
                        <svg x-show="same(item.value, value)" class="w-4 h-4 shrink-0 text-forest-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </li>
                </template>
                <li x-show="! filtered.length" class="px-3 py-3 text-[13px] text-forest-900/45" x-text="items.length ? 'Tidak ada yang cocok' : 'Belum ada pilihan'"></li>
            </ul>
        </div>
    </template>
</div>

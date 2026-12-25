@props([
    'model' => 'address',
    'lat' => 'latitude',
    'lng' => 'longitude',
    'label' => 'Alamat',
    'placeholder' => 'Nama jalan, nomor, kelurahan, kota',
    'optional' => true,
])

{{-- Isian alamat + peta OpenStreetMap: cari alamat, klik/geser pin untuk isi alamat otomatis, atau pakai lokasi HP.
     Dipakai di dalam komponen Livewire; $model/$lat/$lng = nama properti Livewire-nya. --}}
<div x-data="addressMap({ model: @js($model), lat: @js($lat), lng: @js($lng), searchUrl: @js(route('geo.search')), reverseUrl: @js(route('geo.reverse')) })"
     x-intersect.once="initMap()" x-effect="sync($wire.{{ $lat }}, $wire.{{ $lng }})" {{ $attributes->merge(['class' => 'space-y-2']) }}>
    <label class="block">
        <span class="text-[13px] font-semibold">{{ $label }} @if($optional)<span class="text-forest-900/40 font-normal">(opsional)</span>@endif</span>
        <textarea wire:model.blur="{{ $model }}" rows="2" maxlength="200" placeholder="{{ $placeholder }}"
                  class="mt-1.5 block w-full rounded-2xl border-forest-900/10 bg-white text-[14px] focus:border-forest-700 focus:ring-zest/50 resize-none"></textarea>
        @error($model) <span data-error="{{ $model }}" class="text-rose-600 text-xs">{{ $message }}</span> @enderror
    </label>

    <div class="rounded-2xl border border-forest-900/10 bg-white overflow-hidden">
        <div class="p-2 flex gap-2 border-b border-forest-900/5">
            <div class="relative flex-1">
                <x-icon name="search" class="w-4 h-4 text-forest-900/35 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input aria-label="Cari alamat di peta" type="search" x-model="q" @keydown.enter.prevent="search()" placeholder="Cari di peta, mis. Jl. Mawar Sleman"
                       class="w-full h-10 pl-9 pr-3 rounded-xl border-0 bg-canvas text-[13px] focus:ring-2 focus:ring-zest">
            </div>
            <button type="button" @click="search()" :disabled="busy" class="tap h-10 px-3.5 rounded-xl bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">Cari</button>
            <button type="button" @click="locate()" :disabled="busy" title="Pakai lokasi saya sekarang"
                    class="tap h-10 w-10 shrink-0 rounded-xl bg-zest-soft text-forest-900 flex items-center justify-center disabled:opacity-60" aria-label="Lokasi saya">
                <x-icon name="compass" class="w-[18px] h-[18px]" />
            </button>
        </div>

        <ul x-show="results.length" x-cloak class="max-h-48 overflow-y-auto divide-y divide-forest-900/5 border-b border-forest-900/5">
            <template x-for="r in results" :key="r.lat + ',' + r.lng">
                <li>
                    <button type="button" @click="pick(r)" class="w-full text-left px-3 py-2.5 text-[13px] hover:bg-zest-soft/60 flex gap-2">
                        <x-icon name="store" class="w-4 h-4 mt-0.5 text-forest-900/40 shrink-0" />
                        <span x-text="r.label"></span>
                    </button>
                </li>
            </template>
        </ul>

        <div wire:ignore class="relative">
            <div x-ref="map" class="h-56 w-full bg-canvas z-0"></div>
            <div x-show="busy" x-cloak class="absolute top-2 right-2 z-[500] h-7 px-2.5 rounded-lg bg-white/95 shadow text-[11px] font-semibold flex items-center">Memuat…</div>
        </div>

        <div class="px-3 py-2 flex items-center justify-between gap-2 text-[11px]">
            <span x-show="! error" class="text-forest-900/50" x-text="hasPin ? 'Geser pin atau klik peta untuk menyesuaikan titik.' : 'Klik peta untuk menandai lokasi — alamat terisi otomatis.'"></span>
            <span x-show="error" x-cloak class="text-rose-600" x-text="error"></span>
            <button type="button" x-show="hasPin" x-cloak @click="clearPin()" class="shrink-0 font-semibold text-forest-900/50 hover:text-rose-600">Hapus titik</button>
        </div>
    </div>
</div>

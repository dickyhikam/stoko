@props([
    'value' => 0,
    'min'   => 0,      // dipakai saat kotak dikosongkan
    'max'   => \App\Support\Limits::STOCK,
    'blank' => false,  // true: value '' tampil kosong dan kotaknya boleh tetap kosong (belum diisi). Bukan null: null diganti nilai bawaan.
])
{{-- Angka bulat dengan titik ribuan otomatis, untuk daftar yang disimpan lewat wire:change. Server membuang titiknya sendiri. --}}
<input type="text" inputmode="numeric" autocomplete="off"
       value="{{ $blank && $value === '' ? '' : number_format((int) $value, 0, ',', '.') }}"
       x-data="{ format(v) { const d = String(v).replace(/\D/g, ''); return d === '' ? '' : new Intl.NumberFormat('id-ID').format(Math.min(parseInt(d, 10), @js($max))) } }"
       x-on:input="const f = format($el.value); if ($el.value !== f) $el.value = f"
       @unless($blank) x-on:blur="if ($el.value === '') $el.value = @js((string) $min)" @endunless
       {{ $attributes }}>

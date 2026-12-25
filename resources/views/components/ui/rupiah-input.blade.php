@props([
    'wireModel' => null,
    'placeholder' => '0',
    'max'       => \App\Support\Limits::PRICE,   // angka yang lebih besar berhenti di sini
    'autofocus' => false,
])

<div class="relative"
     x-data="{
        value: $wire.entangle(@js($wireModel)).live,
        max: @js($max),
        format(n) {
            n = parseInt(n, 10);
            if (!Number.isFinite(n) || n <= 0) return '';
            return new Intl.NumberFormat('id-ID').format(n);
        },
        parse(s) {
            const d = String(s ?? '').replace(/\D/g, '');
            return d === '' ? 0 : parseInt(d, 10);
        },
        onInput(e) {
            let n = this.parse(e.target.value);
            if (this.max !== null && this.max !== undefined && n > this.max) {
                n = this.max;
            }
            // Update display immediately (sebelum re-render dari server)
            const formatted = this.format(n);
            if (e.target.value !== formatted) {
                e.target.value = formatted;
            }
            // Push ke Livewire via entangle
            this.value = n;
        },
     }"
     x-init="$refs.input.value = format(value)"
     x-effect="
        const next = format(value);
        if ($refs.input.value !== next) $refs.input.value = next;
     ">

    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-[15px] font-medium text-muted pointer-events-none select-none">Rp</span>

    <input x-ref="input"
           type="text"
           inputmode="numeric"
           autocomplete="off"
           @input.stop="onInput($event)"
           placeholder="{{ $placeholder }}"
           @if($autofocus) autofocus @endif
           {{ $attributes->merge(['class' => 'block w-full h-12 pl-10 pr-3 rounded-xl border-forest-900/10 bg-white text-forest-900 placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-[18px] font-semibold tracking-wide']) }}>
</div>

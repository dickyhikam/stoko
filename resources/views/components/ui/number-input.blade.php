@props([
    'wireModel' => null,           // nama properti Livewire (mis. 'stock', 'min_stock')
    'placeholder' => '0',
    'min'       => 0,
    'max'       => \App\Support\Limits::PRICE,   // angka yang lebih besar berhenti di sini
    'suffix'    => null,           // mis. 'pcs', 'botol' — ditampilkan di kanan
    'autofocus' => false,
    'nullable'  => false,          // true: kolom yang dikosongkan tetap kosong (null), bukan 0
])

<div class="relative"
     x-data="{
        modelName: @js($wireModel),
        max: @js($max),
        min: @js((int) $min),
        nullable: @js((bool) $nullable),
        format(n) {
            n = parseInt(n, 10);
            if (!Number.isFinite(n) || n < 0) return '';
            return new Intl.NumberFormat('id-ID').format(n);
        },
        parse(s) {
            const d = String(s ?? '').replace(/\D/g, '');
            return d === '' ? 0 : parseInt(d, 10);
        },
        onInput(e) {
            if (this.nullable && ! /\d/.test(e.target.value)) {
                e.target.value = '';
                if (this.modelName) this.$wire.set(this.modelName, null);
                return;
            }
            let n = this.parse(e.target.value);
            if (this.max !== null && this.max !== undefined && n > this.max) n = this.max;
            if (n < this.min) n = this.min;
            const formatted = this.format(n);
            if (e.target.value !== formatted) e.target.value = formatted;
            if (this.modelName) this.$wire.set(this.modelName, n);
        },
     }"
     x-init="
        if (modelName) {
            const v = $wire.get(modelName);
            $refs.input.value = format(v);
        }
        const off = Livewire.hook('commit', ({ component, succeed }) => {
            if (modelName && component && component.id === $wire.__instance.id) {
                succeed(() => queueMicrotask(() => {
                    if (! $refs.input) return off?.();   // jendelanya sudah ditutup
                    const next = format($wire.get(modelName));
                    if ($refs.input.value !== next) $refs.input.value = next;
                }));
            }
        });
     ">

    <input x-ref="input"
           type="text"
           inputmode="numeric"
           autocomplete="off"
           @input.stop="onInput($event)"
           placeholder="{{ $placeholder }}"
           @if($autofocus) autofocus @endif
           {{ $attributes->merge(['class' => 'block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-[16px] font-semibold ' . ($suffix ? 'pr-14' : 'px-3')]) }}>

    @if($suffix)
        <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] font-medium text-muted pointer-events-none select-none">{{ $suffix }}</span>
    @endif
</div>

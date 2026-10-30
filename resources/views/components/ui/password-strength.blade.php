@props(['min' => 6])

{{-- Bungkus <x-ui.password-input> untuk menampilkan meter kekuatan kata sandi.
     Nilai dibaca dari event input yang bubble — tidak perlu wire:model tambahan. --}}
<div x-data="{
        pw: '',
        get score() {
            if (this.pw.length < {{ (int) $min }}) return this.pw.length ? 1 : 0;
            let s = 2;
            if (/\d/.test(this.pw) && /[A-Z]|[^A-Za-z0-9]/.test(this.pw)) s++;
            if (this.pw.length >= 10) s++;
            return s;
        },
        get label() { return ['', 'Terlalu pendek', 'Cukup', 'Kuat', 'Sangat kuat'][this.score] },
     }"
     @input="pw = $event.target.value">
    {{ $slot }}

    <div class="mt-2.5 flex items-center gap-3" x-show="pw.length" x-cloak x-transition.opacity>
        <div class="flex-1 grid grid-cols-4 gap-1.5">
            @for($i = 1; $i <= 4; $i++)
                <span class="h-1.5 rounded-full transition-colors duration-300"
                      :class="score >= {{ $i }}
                          ? (score === 1 ? 'bg-rose-400' : (score === 2 ? 'bg-amber-400' : 'bg-forest-700'))
                          : 'bg-forest-900/10'"></span>
            @endfor
        </div>
        <span class="text-[12px] font-medium w-20 text-right"
              :class="score === 1 ? 'text-rose-500' : (score === 2 ? 'text-amber-600' : 'text-forest-700')"
              x-text="label"></span>
    </div>
</div>

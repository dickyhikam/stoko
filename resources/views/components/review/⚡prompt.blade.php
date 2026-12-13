<?php

use App\Models\Testimonial;
use App\Support\ReviewPrompt;
use App\Support\TenantContext;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Pengingat penilaian untuk pemilik usaha (tampil di Beranda). Jadwalnya diatur
 * di panel admin › Testimoni; lihat ReviewPrompt. "Nanti saja" menunda sampai jeda berikutnya.
 */
new class extends Component
{
    public bool $show = false;
    public bool $done = false;
    public string $since = '';

    public int $rating = 0;
    public string $quote = '';
    public bool $publishable = false;
    public string $name = '';
    public string $business = '';

    public function mount(): void
    {
        $user = auth()->user();
        $this->show = ReviewPrompt::shouldShow($user, TenantContext::role());
        if ($this->show) {
            $this->since = ReviewPrompt::usingSince($user);
            $this->name = (string) $user->name;
            $this->business = (string) TenantContext::current()?->name;
        }
    }

    public function later(): void
    {
        if (! $this->done) {
            ReviewPrompt::snooze(auth()->user());
        }
        $this->show = false;
    }

    public function submit(): void
    {
        $user = auth()->user();
        abort_unless(TenantContext::role() === 'owner', 403);
        if (ReviewPrompt::hasReviewed($user)) {
            $this->done = true;
            return;
        }

        // Izin tampil di situs hanya ditawarkan untuk penilaian 4–5 bintang
        $publish = $this->publishable && $this->rating >= 4;
        $this->validate([
            'rating'   => ['required', 'integer', 'between:1,5'],
            'quote'    => ['required', 'string', 'min:10', 'max:500'],
            'name'     => [Rule::requiredIf($publish), 'nullable', 'string', 'max:80'],
            'business' => [Rule::requiredIf($publish), 'nullable', 'string', 'max:120'],
        ], ['rating.between' => 'Pilih jumlah bintang dulu.'], [
            'quote' => 'Cerita Anda', 'name' => 'Nama', 'business' => 'Nama usaha & kota',
        ]);

        Testimonial::create([
            'name'         => trim($this->name) ?: $user->name,
            'business'     => trim($this->business) ?: TenantContext::current()?->name,
            'quote'        => trim($this->quote),
            'rating'       => $this->rating,
            'using_since'  => ReviewPrompt::usingSince($user),
            // Tetap ditinjau admin sebelum tampil di landing
            'status'       => Testimonial::PENDING,
            'is_active'    => false,
            'publishable'  => $publish,
            'source'       => 'app',
            'user_id'      => $user->id,
            'tenant_id'    => TenantContext::id(),
            'submitted_at' => now(),
        ]);
        $this->done = true;
    }
};
?>

@php
    $star = '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>';
    $input = 'mt-1.5 block w-full rounded-2xl border-forest-900/10 bg-canvas text-[14px] focus:bg-white focus:border-forest-700 focus:ring-4 focus:ring-zest/40';
@endphp

<div>
    @if($show)
        <div x-data="{ open: false, hover: 0, labels: ['', 'Kurang', 'Cukup', 'Lumayan', 'Bagus', 'Luar biasa'] }"
             x-init="setTimeout(() => open = true, 1200)"
             @keydown.escape.window="if (open) { open = false; $wire.later() }">
            <div x-show="open" x-cloak x-transition.opacity.duration.300ms
                 class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm p-0 sm:p-4"
                 @click.self="open = false; $wire.later()">
                <div x-show="open" x-trap.noscroll="open" role="dialog" aria-modal="true" aria-labelledby="review-title"
                     x-transition:enter="transition ease-out duration-300" x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-2 sm:scale-95" x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
                     class="relative w-full sm:max-w-md max-h-[92vh] overflow-y-auto bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl">

                    @if($done)
                        <div class="p-6 sm:p-7 text-center">
                            <span class="mx-auto w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="check" class="w-7 h-7" stroke="2.6" /></span>
                            <h2 id="review-title" class="mt-4 text-[20px] font-bold">Terima kasih!</h2>
                            <p class="mt-1 text-[14px] text-forest-900/60">Penilaian Anda sudah kami terima dan dibaca langsung oleh tim Tosellba.</p>
                            <button type="button" @click="open = false" class="tap mt-6 w-full h-12 rounded-full bg-forest-900 text-white font-semibold">Tutup</button>
                        </div>
                    @else
                        {{-- Kepala gelap dengan bintang --}}
                        <div class="relative overflow-hidden bg-forest-900 text-white px-6 pt-6 pb-5 text-center">
                            <div class="pointer-events-none absolute -top-16 -right-10 w-48 h-48 rounded-full bg-zest/20 blur-3xl"></div>
                            <button type="button" @click="open = false; $wire.later()" aria-label="Nanti saja"
                                    class="absolute top-3.5 right-3.5 w-9 h-9 rounded-full bg-white/10 hover:bg-white/15 flex items-center justify-center"><x-icon name="x" class="w-4 h-4" /></button>
                            <span class="relative inline-flex items-center gap-1.5 h-7 px-3 rounded-full bg-white/10 text-[11.5px] font-semibold text-zest"><x-icon name="sparkles" class="w-3.5 h-3.5" /> {{ $since }}</span>
                            <h2 id="review-title" class="relative mt-3 text-[20px] font-bold leading-snug">Bagaimana pengalaman Anda memakai Tosellba?</h2>
                            <p class="relative mt-1 text-[13px] text-white/60">Penilaian Anda membantu kami jadi lebih baik.</p>

                            <div class="relative mt-4 flex justify-center gap-1.5" @mouseleave="hover = 0" role="radiogroup" aria-label="Jumlah bintang">
                                @foreach(range(1, 5) as $n)
                                    <button type="button" role="radio" :aria-checked="$wire.rating === {{ $n }}" aria-label="{{ $n }} bintang"
                                            @click="$wire.rating = {{ $n }}" @mouseenter="hover = {{ $n }}"
                                            class="w-11 h-11 rounded-xl flex items-center justify-center transition-transform duration-150 hover:scale-110 active:scale-95"
                                            :class="(hover || $wire.rating) >= {{ $n }} ? 'text-zest' : 'text-white/20'">
                                        <svg class="w-9 h-9" viewBox="0 0 24 24" fill="currentColor">{!! $star !!}</svg>
                                    </button>
                                @endforeach
                            </div>
                            <div class="relative mt-1 h-5 text-[13px] font-semibold text-white/80" x-text="labels[hover || $wire.rating] || 'Ketuk bintang'"></div>
                            @error('rating')<p data-error="rating" class="relative mt-1 text-[12px] text-rose-300">{{ $message }}</p>@enderror
                        </div>

                        <form novalidate wire:submit="submit" class="p-5 sm:p-6 space-y-3.5">
                            <label class="block">
                                <span class="text-[13px] font-semibold" x-text="$wire.rating && $wire.rating <= 3 ? 'Apa yang perlu kami perbaiki?' : 'Apa yang paling membantu usaha Anda?'">Apa yang paling membantu usaha Anda?</span><x-ui.req />
                                <textarea wire:model="quote" rows="3" maxlength="500" class="{{ $input }}"
                                          :placeholder="$wire.rating && $wire.rating <= 3 ? 'Ceritakan bagian yang masih menyulitkan…' : 'Misal: stok jadi rapi, tutup kasir lebih cepat…'"></textarea>
                                @error('quote')<span data-error="quote" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror
                            </label>

                            <div x-show="$wire.rating >= 4" x-collapse>
                                <label class="flex items-start gap-2.5 rounded-2xl bg-zest-soft/60 border border-zest/60 p-3 text-[13px] cursor-pointer">
                                    <input type="checkbox" wire:model="publishable" class="mt-0.5 rounded border-forest-900/25 text-forest-900 focus:ring-zest">
                                    <span>Boleh ditampilkan di situs Tosellba beserta nama & usaha saya</span>
                                </label>
                                <div x-show="$wire.publishable" x-collapse>
                                    <div class="pt-3 grid grid-cols-2 gap-2.5">
                                        <label class="block"><span class="text-[13px] font-semibold">Nama<x-ui.req /></span>
                                            <input type="text" wire:model="name" maxlength="80" class="{{ $input }} h-11">
                                            @error('name')<span data-error="name" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror</label>
                                        <label class="block"><span class="text-[13px] font-semibold">Usaha & kota<x-ui.req /></span>
                                            <input type="text" wire:model="business" maxlength="120" placeholder="Warung Seblak, Bandung" class="{{ $input }} h-11">
                                            @error('business')<span data-error="business" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror</label>
                                    </div>
                                </div>
                            </div>

                            <div class="flex gap-2 pt-1">
                                <button type="button" @click="open = false; $wire.later()" class="tap h-12 px-5 rounded-full bg-canvas text-[14px] font-semibold text-forest-900/70">Nanti saja</button>
                                <button type="submit" wire:loading.attr="disabled" wire:target="submit"
                                        class="tap flex-1 h-12 rounded-full bg-forest-900 text-white text-[14px] font-semibold disabled:opacity-60">
                                    <span wire:loading.remove wire:target="submit">Kirim penilaian</span>
                                    <span wire:loading wire:target="submit">Mengirim…</span>
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>

<?php

use App\Models\Testimonial;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Tulis Testimoni')]
class extends Component
{
    public string $token = '';
    public bool $done = false;

    public string $name = '';
    public string $business = '';
    public string $quote = '';
    public int $rating = 5;
    public string $using_since = '';
    public bool $consent = false;

    public function mount(string $token): void
    {
        $this->token = $token;
        $t = $this->invitation();
        $this->business = (string) $t?->business;
    }

    /** Undangan yang masih bisa diisi (token cocok, belum pernah dikirim, belum lewat masanya). */
    protected function invitation(): ?Testimonial
    {
        return Testimonial::where('invite_token', $this->token)->openInvite()->first();
    }

    public function submit(): void
    {
        $t = $this->invitation();
        abort_unless($t, 404);

        $data = $this->validate([
            'name'        => ['required', 'string', 'min:2', 'max:80'],
            'business'    => ['required', 'string', 'max:120'],
            'quote'       => ['required', 'string', 'min:20', 'max:500'],
            'rating'      => ['required', 'integer', 'between:1,5'],
            'using_since' => ['nullable', 'string', 'max:40'],
            'consent'     => ['accepted'],
        ], [
            'consent.accepted' => 'Centang persetujuan supaya testimoni boleh ditampilkan.',
        ], ['name' => 'Nama', 'business' => 'Nama usaha & kota', 'quote' => 'Cerita Anda']);

        unset($data['consent']);
        // Tetap pending: tampil di landing hanya setelah disetujui admin
        $t->update($data + ['submitted_at' => now()]);
        $this->done = true;
    }

    public function with(): array
    {
        return ['valid' => $this->done || $this->invitation() !== null];
    }
};
?>

<x-layouts.auth>
    @if($done)
        <div class="auth-anim auth-anim-1 text-center">
            <span class="mx-auto w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h1 class="mt-5 text-[28px] font-bold tracking-[-0.02em]">Terima kasih!</h1>
            <p class="mt-2 text-[15px] text-forest-900/55">Testimoni Anda sudah kami terima dan akan ditinjau sebelum tampil di website.</p>
        </div>
    @elseif(! $valid)
        <div class="auth-anim auth-anim-1 text-center">
            <h1 class="text-[28px] font-bold tracking-[-0.02em]">Link tidak berlaku</h1>
            <p class="mt-2 text-[15px] text-forest-900/55">Link ini sudah dipakai, dibatalkan, atau lewat {{ Testimonial::INVITE_DAYS }} hari. Minta link baru ke tim Tosellba kalau masih ingin menulis testimoni.</p>
        </div>
    @else
        <div class="auth-anim auth-anim-1">
            <h1 class="text-[30px] font-bold leading-[1.1] tracking-[-0.025em]">Ceritakan pengalaman Anda</h1>
            <p class="mt-2 text-[15px] text-forest-900/55">1 menit saja. Cerita Anda membantu pemilik usaha lain memutuskan.</p>
        </div>

        <form novalidate wire:submit="submit" class="mt-7 space-y-4">
            <div class="auth-anim auth-anim-2 grid grid-cols-2 gap-3">
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                    <input type="text" wire:model="name" maxlength="80" placeholder="Bu Sri" class="auth-input mt-1.5 px-4">
                    @error('name')<span data-error="name" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Lama pakai</span>
                    <input type="text" wire:model="using_since" maxlength="40" placeholder="3 bulan" class="auth-input mt-1.5 px-4"></label>
            </div>
            <label class="auth-anim auth-anim-2 block"><span class="text-[13px] font-semibold text-forest-900/80">Nama usaha & kota<x-ui.req /></span>
                <input type="text" wire:model="business" maxlength="120" placeholder="Warung Seblak, Bandung" class="auth-input mt-1.5 px-4">
                @error('business')<span data-error="business" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span>@enderror</label>
            <div class="auth-anim auth-anim-3">
                <span class="text-[13px] font-semibold text-forest-900/80">Penilaian<x-ui.req /></span>
                <div class="mt-1.5 flex gap-1" x-data>
                    @for($r = 1; $r <= 5; $r++)
                        <button type="button" wire:click="$set('rating', {{ $r }})" aria-label="{{ $r }} bintang"
                                class="text-[30px] leading-none {{ $rating >= $r ? 'text-amber-400' : 'text-forest-900/15' }}">★</button>
                    @endfor
                </div>
            </div>
            <label class="auth-anim auth-anim-3 block"><span class="text-[13px] font-semibold text-forest-900/80">Cerita Anda<x-ui.req /></span>
                <textarea wire:model="quote" rows="5" maxlength="500" placeholder="Apa yang berubah sejak pakai Tosellba?"
                          class="mt-1.5 block w-full rounded-2xl border-forest-900/10 bg-white text-[15px] focus:border-forest-700 focus:ring-4 focus:ring-zest/50"></textarea>
                @error('quote')<span data-error="quote" class="text-rose-600 text-[13px] mt-1 block">{{ $message }}</span>@enderror</label>
            <label class="auth-anim auth-anim-4 flex items-start gap-2.5 text-[13px] text-forest-900/70 cursor-pointer">
                <input type="checkbox" wire:model="consent" class="mt-0.5 w-5 h-5 rounded-md border-forest-900/20 text-forest-900 focus:ring-zest">
                <span>Saya setuju nama, usaha, dan cerita ini ditampilkan di website Tosellba.</span>
            </label>
            @error('consent')<span data-error="consent" class="text-rose-600 text-[13px] block">{{ $message }}</span>@enderror
            <button type="submit" class="auth-anim auth-anim-5 tap w-full h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] transition">Kirim testimoni</button>
        </form>
    @endif
</x-layouts.auth>

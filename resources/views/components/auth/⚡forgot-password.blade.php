<?php

use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Lupa Kata Sandi')]
class extends Component
{
    public string $email = '';
    public ?string $status = null;

    public function submit(): void
    {
        $this->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [], [
            'email' => 'Email',
        ]);

        // Broker sudah membatasi 1 email/menit per alamat; ini membatasi per IP
        // supaya form tidak dipakai untuk membanjiri banyak alamat email.
        $key = 'forgot-password|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('email', 'Terlalu banyak permintaan. Coba lagi dalam beberapa menit.');
            return;
        }
        RateLimiter::hit($key, 600);

        // Jawabannya selalu sama dan tidak menunggu email terkirim: terdaftar atau tidak, server email
        // sedang sehat atau tidak, tidak bisa dibedakan dari pesan maupun dari lamanya menunggu.
        $email = $this->email;
        defer(function () use ($email) {
            try {
                Password::sendResetLink(['email' => $email]);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        $this->status = 'Jika email terdaftar, tautan untuk membuat kata sandi baru akan dikirim. Belum masuk dalam beberapa menit? Cek folder spam, lalu coba lagi.';
    }
};
?>

<x-layouts.auth>
    <div class="auth-anim auth-anim-1">
        <span class="w-14 h-14 rounded-2xl bg-zest text-forest-900 flex items-center justify-center">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7M16 7l2.5 2.5M18.5 4.5 21 7"/></svg>
        </span>
        <h1 class="mt-6 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Lupa kata sandi?</h1>
        <p class="mt-2 text-[15px] text-forest-900/55">Masukkan email akun Anda. Kami kirim tautan untuk membuat kata sandi baru, berlaku {{ \App\Notifications\ResetPasswordNotification::durationLabel((int) config('auth.passwords.users.expire', 60)) }}.</p>
    </div>

    @if($status)
        <div class="mt-6 flex items-start gap-3 rounded-2xl bg-zest-soft border border-zest p-4 text-sm text-forest-800">
            <span class="w-6 h-6 shrink-0 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span class="pt-0.5">{{ $status }} Cek juga folder spam.</span>
        </div>
    @endif

    <form novalidate wire:submit="submit" class="mt-8 space-y-5">
        <label class="auth-anim auth-anim-2 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" wire:model.live="email" maxlength="255" autocomplete="email" inputmode="email"
                       placeholder="nama@email.com"
                       class="auth-input pl-12">
            </div>
            @error('email') <span data-error="email" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <button type="submit"
                class="auth-anim auth-anim-3 group tap relative w-full h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-70"
                wire:loading.attr="disabled" wire:target="submit">
            {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai, jadi jangan taruh di elemen flex --}}
            <span wire:loading.remove wire:target="submit">
                Kirim Tautan Reset
                <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </span>
            <span wire:loading.flex wire:target="submit" class="items-center gap-2">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                Mengirim…
            </span>
        </button>
    </form>

    <a href="{{ route('login') }}" wire:navigate
       class="auth-anim auth-anim-4 mt-6 flex items-center justify-center gap-1.5 text-sm font-semibold text-forest-900/60 hover:text-forest-900 transition">
        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M11 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        Kembali masuk
    </a>

    <x-slot:aside>
        @include('partials.auth-secure-aside')
    </x-slot:aside>
</x-layouts.auth>

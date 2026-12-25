<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Akun milik orang yang sedang masuk (semua peran), bukan data toko. */
new
#[Layout('components.layouts.app')]
#[Title('Akun Saya')]
class extends Component
{
    public string $name = '';
    public string $phone = '';

    public string $email = '';
    public string $emailPassword = '';

    public string $currentPassword = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(): void
    {
        $this->fill(['name' => auth()->user()->name, 'phone' => (string) auth()->user()->phone, 'email' => auth()->user()->email]);
    }

    public function saveProfile(): void
    {
        $data = $this->validate([
            'name'  => ['required', 'string', 'min:2', 'max:100'],
            'phone' => ['nullable', 'string', 'max:30'],
        ], [], ['name' => 'Nama', 'phone' => 'Nomor HP']);

        auth()->user()->update($data);
        $this->dispatch('toast', message: 'Akun diperbarui');
    }

    public function saveEmail(): void
    {
        $user = auth()->user();
        $this->email = trim($this->email);
        $this->validate([
            'email'         => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user->id)],
            'emailPassword' => ['required'],
        ], [], ['email' => 'Email', 'emailPassword' => 'Kata sandi']);

        if ($this->email === $user->email) {
            $this->addError('email', 'Ini email yang sekarang dipakai.');
            return;
        }
        if (! $this->confirmPassword($this->emailPassword, 'emailPassword')) {
            return;
        }

        // Tautan lupa kata sandi yang telanjur dikirim ke email lama tidak berlaku lagi
        Password::broker()->deleteToken($user);
        $user->forceFill(['email' => $this->email, 'email_verified_at' => null])->save();
        $this->emailPassword = '';

        // Hanya pemilik yang diminta mengonfirmasi email, sama seperti saat mendaftar
        $message = 'Email diganti. Pakai email baru saat masuk.';
        if ($user->ownedTenants()->exists()) {
            try {
                $user->sendEmailVerificationNotification();
                $message = 'Email diganti. Cek '.$user->email.' untuk mengonfirmasi.';
            } catch (\Throwable $e) {
                report($e);
                $message = 'Email diganti, tetapi tautan konfirmasi gagal dikirim. Kirim ulang dari Beranda.';
            }
        }
        $this->dispatch('toast', message: $message);
    }

    /** Kata sandi dicek ulang begitu diubah; kecocokan baru dicek setelah kolom "ulangi" diisi. */
    public function updatedPassword(): void
    {
        if ($this->password === '') {
            $this->resetErrorBag('password');
            return;
        }
        $rules = ['required', 'min:8', ...($this->password_confirmation !== '' ? ['confirmed'] : [])];
        $this->validateOnly('password', ['password' => $rules], [], ['password' => 'Kata sandi baru']);
    }

    public function updatedPasswordConfirmation(): void
    {
        $this->updatedPassword();
    }

    public function savePassword(): void
    {
        $this->validate([
            'currentPassword' => ['required'],
            'password'        => ['required', 'min:8', 'confirmed'],
        ], [], ['currentPassword' => 'Kata sandi sekarang', 'password' => 'Kata sandi baru']);

        if (! $this->confirmPassword($this->currentPassword, 'currentPassword')) {
            return;
        }

        $user = auth()->user();
        $user->forceFill(['password' => $this->password])->save();
        Password::broker()->deleteToken($user);
        // Perangkat lain keluar di permintaan berikutnya (AuthenticateSingleSession); perangkat ini tetap masuk
        Auth::logoutOtherDevices($this->password);

        $this->reset(['currentPassword', 'password', 'password_confirmation']);
        $this->dispatch('toast', message: 'Kata sandi diganti. Perangkat lain otomatis keluar.');
    }

    /** Dibatasi: HP yang tertinggal terbuka tidak bisa dipakai menebak kata sandi. */
    private function confirmPassword(string $password, string $field): bool
    {
        $key = 'account-password|'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError($field, 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.');
            return false;
        }
        if (! Hash::check($password, auth()->user()->password)) {
            RateLimiter::hit($key, 60);
            $this->addError($field, 'Kata sandi salah.');
            return false;
        }
        RateLimiter::clear($key);

        return true;
    }
};
?>

@php
    $field = 'mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $pwd = 'block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $card = 'rounded-2xl bg-white border border-forest-900/5 p-5 space-y-3';
    $button = 'tap w-full h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-sm font-semibold disabled:opacity-60';
@endphp

<div class="max-w-xl mx-auto space-y-4">
    <div>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Akun saya</h1>
        <p class="text-[13px] text-forest-900/50">Nama, email, dan kata sandi yang kamu pakai untuk masuk.</p>
    </div>

    <form novalidate wire:submit="saveProfile" class="{{ $card }}">
        <h2 class="font-semibold">Data diri</h2>
        <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
            <input type="text" wire:model="name" maxlength="100" autocomplete="name" class="{{ $field }}">
            @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </label>
        <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nomor HP <span class="text-muted text-xs font-normal">(opsional)</span></span>
            <input type="tel" wire:model="phone" maxlength="30" autocomplete="tel" class="{{ $field }}">
            @error('phone') <span data-error="phone" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </label>
        <button type="submit" wire:loading.attr="disabled" wire:target="saveProfile" class="{{ $button }}">Simpan</button>
    </form>

    <form novalidate wire:submit="saveEmail" class="{{ $card }}">
        <h2 class="font-semibold">Email untuk masuk</h2>
        <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <input type="email" wire:model="email" maxlength="255" autocomplete="email" inputmode="email" class="{{ $field }}">
            @error('email') <span data-error="email" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </label>
        <div><label for="pwd-emailPassword" class="text-[13px] font-semibold text-forest-900/80">Kata sandi sekarang<x-ui.req /></label>
            <div class="mt-1"><x-ui.password-input wireModel="emailPassword" class="{{ $pwd }}" /></div>
            @error('emailPassword') <span data-error="emailPassword" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </div>
        <button type="submit" wire:loading.attr="disabled" wire:target="saveEmail" class="{{ $button }}">Ganti email</button>
    </form>

    <form novalidate wire:submit="savePassword" class="{{ $card }}">
        <h2 class="font-semibold">Kata sandi</h2>
        <div><label for="pwd-currentPassword" class="text-[13px] font-semibold text-forest-900/80">Kata sandi sekarang<x-ui.req /></label>
            <div class="mt-1"><x-ui.password-input wireModel="currentPassword" class="{{ $pwd }}" /></div>
            @error('currentPassword') <span data-error="currentPassword" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </div>
        <div><label for="pwd-password" class="text-[13px] font-semibold text-forest-900/80">Kata sandi baru<x-ui.req /></label>
            <div class="mt-1"><x-ui.password-strength :min="8"><x-ui.password-input wireModel="password" wireModifier="live.blur" autocomplete="new-password" placeholder="Minimal 8 karakter" class="{{ $pwd }}" /></x-ui.password-strength></div>
            @error('password') <span data-error="password" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </div>
        <div><label for="pwd-password-confirmation" class="text-[13px] font-semibold text-forest-900/80">Ulangi kata sandi baru<x-ui.req /></label>
            <div class="mt-1"><x-ui.password-input wireModel="password_confirmation" wireModifier="live.blur" autocomplete="new-password" class="{{ $pwd }}" /></div>
        </div>
        <button type="submit" wire:loading.attr="disabled" wire:target="savePassword" class="{{ $button }}">Ganti kata sandi</button>
        <p class="text-[12px] text-forest-900/50">Setelah diganti, perangkat lain yang memakai akun ini otomatis keluar.</p>
    </form>
</div>

<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Reset Password')]
class extends Component
{
    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public ?string $error = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
    }

    /** Kata sandi dicek ulang begitu diubah; kecocokan baru dicek setelah kolom "ulangi" diisi. */
    public function updatedPassword(): void
    {
        if ($this->password === '') {
            $this->resetErrorBag('password');
            return;
        }
        $rules = ['required', 'min:8', ...($this->password_confirmation !== '' ? ['confirmed'] : [])];
        $this->validateOnly('password', ['password' => $rules], [], ['password' => 'Kata sandi']);
    }

    public function updatedPasswordConfirmation(): void
    {
        $this->updatedPassword();
    }

    public function submit()
    {
        $data = $this->validate([
            'token'    => ['required'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'confirmed', 'min:8'],
        ], [], [
            'email' => 'Email',
            'password' => 'Kata sandi',
        ]);

        $key = 'reset-password|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->error = 'Terlalu banyak percobaan. Coba lagi dalam satu menit.';
            return;
        }
        RateLimiter::hit($key, 60);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => $password,
                'remember_token' => Str::random(60),
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            $this->error = 'Tautan reset tidak valid atau sudah kedaluwarsa.';
            return;
        }

        session()->flash('status', 'Kata sandi berhasil diganti. Silakan masuk kembali.');
        return $this->redirectRoute('login', navigate: true);
    }
};
?>

<x-layouts.auth>
    <div class="auth-anim auth-anim-1">
        <span class="w-14 h-14 rounded-2xl bg-zest text-forest-900 flex items-center justify-center">
            <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2.5"/><path d="M8 11V7.5a4 4 0 0 1 8 0V11"/><circle cx="12" cy="16" r="1.2" fill="currentColor"/></svg>
        </span>
        <h1 class="mt-6 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Buat kata sandi baru</h1>
        <p class="mt-2 text-[15px] text-forest-900/55">Gunakan kata sandi yang kuat dan tidak dipakai di tempat lain.</p>
    </div>

    @if($error)
        <div class="mt-6 flex items-start gap-3 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-700">
            <span class="w-6 h-6 shrink-0 rounded-full bg-rose-500 text-white flex items-center justify-center">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M12 7v6M12 17h.01" stroke-linecap="round"/></svg>
            </span>
            <span class="pt-0.5">
                {{ $error }}
                <a href="{{ route('password.request') }}" wire:navigate class="font-semibold underline underline-offset-2">Minta tautan baru</a>
            </span>
        </div>
    @endif

    <form novalidate wire:submit="submit" class="mt-8 space-y-5">
        <label class="auth-anim auth-anim-2 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" wire:model.live="email" autocomplete="email" inputmode="email"
                       class="auth-input pl-12">
            </div>
            @error('email') <span data-error="email" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-3 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Kata sandi baru<x-ui.req /></span>
            <div class="mt-1.5">
                <x-ui.password-strength :min="8">
                    <x-ui.password-input wireModel="password" wireModifier="live.blur" autocomplete="new-password" placeholder="Minimal 8 karakter" class="auth-input" />
                </x-ui.password-strength>
            </div>
            @error('password') <span data-error="password" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-4 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Ulangi kata sandi<x-ui.req /></span>
            <div class="mt-1.5">
                <x-ui.password-input wireModel="password_confirmation" wireModifier="live.blur" autocomplete="new-password" placeholder="Ulangi kata sandi" class="auth-input" />
            </div>
        </label>

        <button type="submit"
                class="auth-anim auth-anim-5 group tap relative w-full h-[52px] rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl shadow-forest-900/15 transition disabled:opacity-70"
                wire:loading.attr="disabled" wire:target="submit">
            {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai, jadi jangan taruh di elemen flex --}}
            <span wire:loading.remove wire:target="submit">
                Simpan Kata Sandi
                <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </span>
            <span wire:loading.flex wire:target="submit" class="items-center gap-2">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                Menyimpan…
            </span>
        </button>
    </form>

    <x-slot:aside>
        @include('partials.auth-secure-aside')
    </x-slot:aside>
</x-layouts.auth>

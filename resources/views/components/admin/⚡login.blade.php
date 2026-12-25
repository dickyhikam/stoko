<?php

use App\Models\Admin;
use App\Models\AdminActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Masuk Super Admin')]
class extends Component
{
    public string $email = '';
    public string $password = '';

    public function submit()
    {
        $data = $this->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ], [], [
            'email'    => 'Email',
            'password' => 'Kata sandi',
        ]);

        $key = 'admin-login|'.Str::lower($this->email).'|'.request()->ip();

        // Batas kedua per alamat IP: menebak dengan banyak email berbeda dari satu tempat juga berhenti
        $ipKey = 'admin-login-ip|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            $seconds = max(RateLimiter::availableIn($key), RateLimiter::availableIn($ipKey));
            $this->addError('email', "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.");
            return;
        }

        // Tanpa "ingat saya": sesi berakhir setelah SESSION_LIFETIME menit tidak dipakai (bawaan 8 jam), bukan saat browser ditutup
        if (! Auth::guard('admin')->attempt($data)) {
            RateLimiter::hit($key, 300);
            RateLimiter::hit($ipKey, 300);
            AdminActivityLog::record('admin.login_failed', $this->email);
            $this->addError('email', 'Email atau kata sandi salah.');
            return;
        }

        RateLimiter::clear($key);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }
        // Sesi ini berakhir begitu kata sandinya diganti (lihat EnsureSuperAdmin)
        session([Admin::SESSION_KEY => Auth::guard('admin')->user()->sessionStamp()]);
        AdminActivityLog::record('admin.login', $this->email);

        // Tanpa navigate: panel bisa di subdomain lain (ADMIN_DOMAIN)
        return $this->redirectRoute('admin.dashboard');
    }
};
?>

<x-layouts.auth>
    <x-slot:topAction><span></span></x-slot:topAction>

    <div class="auth-anim auth-anim-1">
        <span class="inline-flex items-center gap-2 text-[12px] font-semibold text-forest-800 bg-zest-soft border border-zest px-3 py-1 rounded-lg">
            <span class="w-1.5 h-1.5 rounded-full bg-forest-700"></span>
            Super Admin Tosellba
        </span>
        <h1 class="mt-4 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Masuk panel admin</h1>
        <p class="mt-2 text-[15px] text-forest-900/55">Khusus tim internal Tosellba.</p>
    </div>

    <form novalidate wire:submit="submit" class="mt-8 space-y-5">
        <label class="auth-anim auth-anim-2 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" wire:model="email" autocomplete="username" inputmode="email"
                       placeholder="nama@tosellba.com"
                       class="auth-input pl-12">
            </div>
            @error('email') <span data-error="email" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-3 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Kata sandi<x-ui.req /></span>
            <div class="mt-1.5">
                <x-ui.password-input wireModel="password" autocomplete="current-password" placeholder="••••••••" class="auth-input" />
            </div>
            @error('password') <span data-error="password" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <button type="submit"
                class="auth-anim auth-anim-4 group tap relative w-full h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-70"
                wire:loading.attr="disabled" wire:target="submit">
            {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai, jadi jangan taruh di elemen flex --}}
            <span wire:loading.remove wire:target="submit">
                Masuk
                <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
            </span>
            <span wire:loading.flex wire:target="submit" class="items-center gap-2">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                Memproses…
            </span>
        </button>
    </form>

    @if(config('app.debug'))
        <div class="auth-anim auth-anim-5 mt-6 rounded-2xl bg-white border border-forest-900/5 p-4 text-xs font-mono">
            <span class="text-forest-900/50">Akun demo:</span> admin@stoko.test / password
        </div>
    @endif

    <x-slot:aside>
        <div class="auth-anim auth-anim-2">
            <span class="inline-flex items-center gap-2 text-[12px] font-medium text-zest bg-zest/10 border border-zest/25 px-3.5 py-1.5 rounded-lg">
                <x-icon name="lock" class="w-3.5 h-3.5" stroke="2.2" />
                Panel internal
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-6 text-[40px] xl:text-[50px] font-bold leading-[1.05] tracking-[-0.025em]">
            Kelola langganan<br><span class="text-zest">semua toko Tosellba.</span>
        </h2>
        <p class="auth-anim auth-anim-4 mt-5 text-white/65 text-[17px] leading-relaxed max-w-md">
            Pantau toko, atur paket & trial, dan perbarui isi landing page dari satu tempat.
        </p>

        <ul class="auth-anim auth-anim-5 mt-12 grid grid-cols-2 gap-3 max-w-md">
            @foreach([
                ['store',   'Toko & langganan'],
                ['monitor', 'Landing & promo'],
                ['message', 'FAQ & testimoni'],
                ['history', 'Log aktivitas'],
            ] as [$icon, $label])
                <li class="flex items-center gap-3 rounded-2xl bg-white/5 border border-white/10 p-4">
                    <span class="w-9 h-9 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                        <x-icon :name="$icon" class="w-4 h-4" stroke="2.2" />
                    </span>
                    <span class="text-[14px] font-medium text-white/85">{{ $label }}</span>
                </li>
            @endforeach
        </ul>
    </x-slot:aside>
</x-layouts.auth>

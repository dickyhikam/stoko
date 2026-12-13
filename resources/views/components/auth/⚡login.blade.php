<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Masuk')]
class extends Component
{
    public string $email = '';
    public string $password = '';
    // Bawaan: tetap masuk. Kasir di HP warung tidak perlu login ulang tiap pagi (antrean offline juga tidak tertahan "sesi habis").
    public bool $remember = true;

    public const SUSPENDED = 'Akun Anda sedang ditangguhkan. Hubungi tim Tosellba untuk informasi lebih lanjut.';

    public function submit()
    {
        $data = $this->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ], [], [
            'email'    => 'Email',
            'password' => 'Kata sandi',
        ]);

        $key = $this->throttleKey();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            $this->addError('email', "Terlalu banyak percobaan masuk. Coba lagi dalam {$seconds} detik.");
            return;
        }

        if (! Auth::attempt($data, $this->remember)) {
            RateLimiter::hit($key, 60);
            $this->addError('email', 'Email atau kata sandi salah.');
            return;
        }

        RateLimiter::clear($key);

        if (auth()->user()->isSuspended()) {
            Auth::logout();
            $this->addError('email', self::SUSPENDED);
            return;
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        // Akun kasir: satu perangkat aktif. Perangkat lama keluar di request berikutnya (AuthenticateSingleSession).
        if (auth()->user()->isCashierOnly()) {
            Auth::logoutOtherDevices($data['password']);
        }

        // Kasir langsung ke halaman jual, tidak lewat beranda
        $user = auth()->user();
        $tenant = $user->currentTenant();
        if ($tenant && $user->roleIn($tenant) === 'kasir') {
            return $this->redirectRoute(\App\Support\CashierMode::sellRoute($tenant), navigate: true);
        }

        return $this->redirectRoute('dashboard', navigate: true);
    }

    protected function throttleKey(): string
    {
        return Str::lower($this->email).'|'.request()->ip();
    }
};
?>

<x-layouts.auth>
    <div class="auth-anim auth-anim-1">
        <span class="inline-flex items-center gap-2 text-[12px] font-semibold text-forest-800 bg-zest-soft border border-zest px-3 py-1 rounded-full">
            <span class="w-1.5 h-1.5 rounded-full bg-forest-700"></span>
            Masuk ke toko
        </span>
        <h1 class="mt-4 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Selamat datang kembali</h1>
        <p class="mt-2 text-[15px] text-forest-900/55">Masuk dan lanjut kelola toko Anda.</p>
    </div>

    @if(session('account_suspended'))
        <div class="auth-anim auth-anim-2 mt-6 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm text-rose-700">{{ $this::SUSPENDED }}</div>
    @endif

    @if(session('status'))
        <div class="auth-anim auth-anim-2 mt-6 flex items-start gap-3 rounded-2xl bg-zest-soft border border-zest p-4 text-sm text-forest-800">
            <span class="w-6 h-6 shrink-0 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span class="pt-0.5">{{ session('status') }}</span>
        </div>
    @endif

    <form novalidate wire:submit="submit" class="mt-8 space-y-5">
        <label class="auth-anim auth-anim-2 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" wire:model.live="email" autocomplete="email" inputmode="email"
                       placeholder="nama@email.com"
                       class="auth-input pl-12">
            </div>
            @error('email') <span data-error="email" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-3 block">
            <div class="flex items-center justify-between">
                <span class="text-[13px] font-semibold text-forest-900/80">Kata sandi<x-ui.req /></span>
                <a href="{{ route('password.request') }}" wire:navigate class="text-[13px] font-semibold text-forest-700 hover:text-forest-900 underline-offset-4 hover:underline">Lupa kata sandi?</a>
            </div>
            <div class="mt-1.5">
                <x-ui.password-input wireModel="password" autocomplete="current-password" placeholder="••••••••" class="auth-input" />
            </div>
            @error('password') <span data-error="password" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-4 flex items-start gap-2.5 text-sm text-forest-900/70 cursor-pointer select-none">
            <input type="checkbox" wire:model="remember" class="mt-0.5 w-5 h-5 shrink-0 rounded-md border-forest-900/20 text-forest-900 focus:ring-zest focus:ring-offset-0">
            <span>
                Tetap masuk di HP ini
                <span class="block text-[12px] text-forest-900/45">Hapus centang kalau HP ini dipakai bersama orang lain.</span>
            </span>
        </label>

        <button type="submit"
                class="auth-anim auth-anim-5 group tap relative w-full h-[52px] rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl shadow-forest-900/15 transition disabled:opacity-70"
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

    <a href="{{ route('register') }}" wire:navigate
       class="auth-anim auth-anim-5 group mt-8 flex items-center justify-between gap-3 rounded-2xl border border-forest-900/10 bg-white p-4 hover:border-forest-900/25 transition">
        <span>
            <span class="block text-[13px] text-forest-900/55">Belum punya toko?</span>
            <span class="block text-[15px] font-bold">Daftar gratis {{ \App\Support\PlanLimits::trialDays() }} hari</span>
        </span>
        <span class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center group-hover:translate-x-0.5 transition-transform">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
    </a>

    @if(config('app.debug'))
        {{-- Demo credentials hint (helper untuk dev) --}}
        <details class="auth-anim auth-anim-6 mt-6 group">
            <summary class="text-xs text-forest-900/50 cursor-pointer hover:text-forest-900 select-none flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Akun demo untuk uji coba
            </summary>
            <div class="mt-2 rounded-2xl bg-white border border-forest-900/5 p-4 text-xs space-y-1 font-mono">
                <div><span class="text-forest-900/50">Owner:</span> owner@toko.test / password</div>
                <div><span class="text-forest-900/50">Kasir:</span> kasir@toko.test / password</div>
                <div><span class="text-forest-900/50">Warung (F&B):</span> warung@toko.test / password</div>
                <div><span class="text-forest-900/50">Kasir warung:</span> kasirwarung@toko.test / password</div>
            </div>
        </details>
    @endif

    <x-slot:aside>
        <div class="auth-anim auth-anim-2">
            <span class="inline-flex items-center gap-2 text-[12px] font-medium text-zest bg-zest/10 border border-zest/25 px-3.5 py-1.5 rounded-full">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full rounded-full bg-zest opacity-70 animate-ping"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-zest"></span>
                </span>
                Kasir tetap jalan saat internet putus
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-6 text-[40px] xl:text-[50px] font-bold leading-[1.05] tracking-[-0.025em]">
            Toko Anda<br><span class="text-zest">menunggu di dalam.</span>
        </h2>
        <p class="auth-anim auth-anim-4 mt-5 text-white/65 text-[17px] leading-relaxed max-w-md">
            Cek penjualan hari ini, lihat stok yang menipis, atau lanjut transaksi yang tertunda.
        </p>

        {{-- Mock ringkasan toko --}}
        <div class="auth-anim auth-anim-5 relative mt-12 max-w-md">
            <div class="rounded-[28px] bg-white text-forest-900 p-2 shadow-2xl shadow-black/30">
                <div class="rounded-[22px] bg-zest p-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[12px] font-semibold text-forest-900/60">Penjualan Hari Ini</span>
                        <span class="text-[11px] px-2 py-0.5 rounded-full bg-forest-900 text-zest font-semibold">+12%</span>
                    </div>
                    <div class="mt-1 text-[30px] font-extrabold tracking-tight">Rp 1.284.500</div>
                    <div class="mt-3 flex items-end gap-1.5 h-10">
                        @foreach([35, 55, 40, 70, 60, 85, 100] as $h)
                            <span class="flex-1 rounded-t {{ $loop->last ? 'bg-forest-900' : 'bg-forest-900/20' }}" style="height: {{ $h }}%"></span>
                        @endforeach
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2 p-2 pt-3">
                    <div class="rounded-2xl bg-canvas p-3.5">
                        <div class="text-[11px] text-forest-900/50">Transaksi</div>
                        <div class="text-lg font-bold">32</div>
                    </div>
                    <div class="rounded-2xl bg-amber-50 p-3.5">
                        <div class="text-[11px] text-amber-700">Stok menipis</div>
                        <div class="text-lg font-bold">4 barang</div>
                    </div>
                </div>
            </div>

            <div class="auth-float absolute -right-6 xl:-right-10 top-full -mt-4 w-64 rounded-2xl bg-forest-800/90 backdrop-blur border border-white/10 p-4 shadow-2xl shadow-black/30">
                <div class="flex gap-0.5 text-zest">
                    @for($s = 0; $s < 5; $s++)
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="currentColor"><path d="m12 2 2.7 5.6 6.2.9-4.5 4.3 1.1 6.1L12 17l-5.5 2.9 1.1-6.1L3.1 9.5l6.2-.9z"/></svg>
                    @endfor
                </div>
                <p class="mt-2 text-[12px] leading-relaxed text-white/80">"Sekarang tinggal buka HP. Anak saya yang jaga sore pun langsung paham."</p>
                <div class="mt-3 flex items-center gap-2">
                    <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center text-[11px] font-bold">M</span>
                    <span class="text-[11px] text-white/60"><span class="font-semibold text-white">Pak Madun</span> · Surabaya</span>
                </div>
            </div>
        </div>
    </x-slot:aside>
</x-layouts.auth>

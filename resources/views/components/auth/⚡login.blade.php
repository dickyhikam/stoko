<?php

use Illuminate\Support\Facades\Auth;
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
    public bool $remember = false;

    public function submit()
    {
        $data = $this->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ], [], [
            'email'    => 'Email',
            'password' => 'Kata sandi',
        ]);

        if (! Auth::attempt($data, $this->remember)) {
            $this->addError('email', 'Email atau kata sandi salah.');
            return;
        }

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $user = auth()->user();
        if ($user && $user->isSuperAdmin()) {
            return $this->redirectRoute('admin.dashboard', navigate: true);
        }

        return $this->redirectRoute('dashboard', navigate: true);
    }
};
?>

<div class="min-h-screen bg-bg relative overflow-hidden">
    {{-- Styles khusus auth --}}
    <style>
        .auth-mesh {
            background:
                radial-gradient(at 15% 15%, rgba(22, 163, 74, 0.12) 0px, transparent 50%),
                radial-gradient(at 85% 85%, rgba(245, 158, 11, 0.08) 0px, transparent 50%);
        }
        .auth-dots {
            background-image: radial-gradient(rgba(15, 23, 42, 0.06) 1px, transparent 1px);
            background-size: 22px 22px;
        }
        @keyframes authFadeUp {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .auth-anim { animation: authFadeUp .6s cubic-bezier(.22,1,.36,1) both; }
        .auth-anim-1 { animation-delay: .05s; }
        .auth-anim-2 { animation-delay: .12s; }
        .auth-anim-3 { animation-delay: .20s; }
        .auth-anim-4 { animation-delay: .28s; }
        .auth-anim-5 { animation-delay: .36s; }
        @keyframes drift {
            0%, 100% { transform: translate(0, 0); }
            50% { transform: translate(15px, -8px); }
        }
        .auth-blob { animation: drift 16s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) {
            .auth-anim { animation: none; }
            .auth-blob { animation: none; }
        }
    </style>

    {{-- Decorative blobs (mobile + desktop) --}}
    <div class="absolute inset-0 auth-mesh pointer-events-none"></div>
    <div class="absolute -top-32 -left-32 w-80 h-80 rounded-full bg-primary/10 blur-3xl auth-blob pointer-events-none"></div>
    <div class="absolute -bottom-32 -right-32 w-80 h-80 rounded-full bg-warning/10 blur-3xl auth-blob pointer-events-none" style="animation-delay: -8s;"></div>

    <div class="relative min-h-screen flex">

        {{-- ===== LEFT: Form ===== --}}
        <div class="flex-1 flex items-center justify-center px-5 py-10 md:px-10">
            <div class="w-full max-w-sm">

                {{-- Header --}}
                <div class="auth-anim flex items-center justify-between mb-8">
                    <a href="/" class="flex items-center gap-2">
                        <div class="w-10 h-10 rounded-lg bg-primary text-white flex items-center justify-center font-bold text-lg shadow-md shadow-primary/20">S</div>
                        <div class="text-lg font-semibold">Stoko</div>
                    </a>
                    <a href="/" class="text-xs text-muted hover:text-ink transition flex items-center gap-1">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Beranda
                    </a>
                </div>

                <div class="auth-anim auth-anim-1">
                    <h1 class="text-[28px] leading-tight font-semibold tracking-tight">Selamat datang kembali 👋</h1>
                    <p class="text-muted mt-1.5 text-[15px]">Masuk dan lanjut kelola toko Anda.</p>
                </div>

                <form wire:submit="submit" class="mt-8 space-y-4">

                    <label class="auth-anim auth-anim-2 block">
                        <span class="text-sm font-medium">Email</span>
                        <div class="relative mt-1">
                            <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                            <input type="email" wire:model.live="email" autocomplete="email" inputmode="email"
                                   placeholder="nama@email.com"
                                   class="block w-full rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-base h-12 pl-10">
                        </div>
                        @error('email') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <label class="auth-anim auth-anim-3 block">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium">Kata sandi</span>
                            {{-- Spot for forgot link kalau ada nanti --}}
                        </div>
                        <div class="mt-1">
                            <x-ui.password-input wireModel="password" autocomplete="current-password" placeholder="••••••••" />
                        </div>
                        @error('password') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <label class="auth-anim auth-anim-4 flex items-center gap-2 text-sm cursor-pointer select-none">
                        <input type="checkbox" wire:model="remember" class="rounded border-line text-primary focus:ring-primary">
                        <span>Ingat saya di perangkat ini</span>
                    </label>

                    <button type="submit"
                            class="auth-anim auth-anim-5 tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold text-base shadow-lg shadow-primary/25 transition flex items-center justify-center gap-2"
                            wire:loading.attr="disabled" wire:target="submit">
                        <span wire:loading.remove wire:target="submit" class="flex items-center gap-2">
                            Masuk
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <span wire:loading wire:target="submit" class="flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                            Memproses…
                        </span>
                    </button>
                </form>

                <div class="auth-anim auth-anim-5 mt-7 text-center">
                    <p class="text-sm text-muted">
                        Belum punya toko?
                        <a href="{{ route('register') }}" wire:navigate class="text-primary font-semibold hover:underline">Daftar gratis →</a>
                    </p>
                </div>

                {{-- Demo credentials hint (helper untuk dev) --}}
                <details class="auth-anim auth-anim-5 mt-6 group">
                    <summary class="text-xs text-muted cursor-pointer hover:text-ink select-none flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 transition-transform group-open:rotate-90" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Akun demo untuk uji coba
                    </summary>
                    <div class="mt-2 rounded-md bg-surface-soft p-3 text-xs space-y-1 font-mono">
                        <div><span class="text-muted">Owner:</span> owner@toko.test / password</div>
                        <div><span class="text-muted">Kasir:</span> kasir@toko.test / password</div>
                        <div><span class="text-muted">Admin:</span> admin@stoko.test / password</div>
                    </div>
                </details>
            </div>
        </div>

        {{-- ===== RIGHT: Hero panel (desktop only) ===== --}}
        <div class="hidden lg:flex lg:flex-1 relative overflow-hidden">
            <div class="absolute inset-0 bg-gradient-to-br from-primary via-primary to-primary-hover"></div>
            <div class="absolute inset-0 auth-dots opacity-15"></div>
            <div class="absolute -top-20 -right-20 w-72 h-72 rounded-full bg-white/10 blur-3xl auth-blob"></div>
            <div class="absolute -bottom-20 -left-20 w-80 h-80 rounded-full bg-white/10 blur-3xl auth-blob" style="animation-delay: -10s;"></div>

            <div class="relative flex flex-col justify-center p-12 xl:p-16 text-white max-w-xl">
                <div class="auth-anim auth-anim-2">
                    <div class="inline-flex items-center gap-2 text-xs font-medium bg-white/15 backdrop-blur px-3 py-1.5 rounded-full">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full rounded-full bg-white opacity-70 animate-ping"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-white"></span>
                        </span>
                        500+ toko aktif
                    </div>
                </div>

                <h2 class="auth-anim auth-anim-3 mt-5 text-4xl xl:text-5xl font-semibold leading-[1.1] tracking-tight">
                    Toko Anda<br>menunggu di dalam.
                </h2>
                <p class="auth-anim auth-anim-4 mt-5 text-white/85 text-lg leading-relaxed">
                    Cek penjualan hari ini, lihat stok yang menipis, atau lanjut transaksi yang tertunda.
                </p>

                {{-- Testimoni card --}}
                <div class="auth-anim auth-anim-5 mt-10 rounded-2xl bg-white/10 backdrop-blur border border-white/20 p-6">
                    <div class="flex text-warning mb-3">
                        @for($s = 0; $s < 5; $s++)
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><path d="m12 2 2.7 5.6 6.2.9-4.5 4.3 1.1 6.1L12 17l-5.5 2.9 1.1-6.1L3.1 9.5l6.2-.9z"/></svg>
                        @endfor
                    </div>
                    <blockquote class="text-[15px] leading-relaxed">
                        "Awalnya catat di buku, sering kelewat. Sekarang tinggal buka HP. Anak saya yang jaga sore pun langsung paham."
                    </blockquote>
                    <div class="mt-4 flex items-center gap-3 pt-4 border-t border-white/15">
                        <div class="w-10 h-10 rounded-full bg-white/20 flex items-center justify-center font-bold">M</div>
                        <div>
                            <div class="font-semibold text-sm">Pak Madun</div>
                            <div class="text-xs text-white/70">Toko Madura · Surabaya</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

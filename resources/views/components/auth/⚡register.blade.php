<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Daftar')]
class extends Component
{
    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $password = '';

    public function submit()
    {
        $data = $this->validate([
            'name'     => ['required', 'string', 'min:2'],
            'email'    => ['required', 'email', 'unique:users,email'],
            'phone'    => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'min:6'],
        ], [], [
            'name'     => 'Nama',
            'email'    => 'Email',
            'phone'    => 'Nomor HP',
            'password' => 'Kata sandi',
        ]);

        $user = User::create($data);
        Auth::login($user);

        return $this->redirectRoute('onboarding.create', navigate: true);
    }
};
?>

<div class="min-h-screen bg-bg relative overflow-hidden">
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
        .auth-anim-6 { animation-delay: .44s; }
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

    <div class="absolute inset-0 auth-mesh pointer-events-none"></div>
    <div class="absolute -top-32 -left-32 w-80 h-80 rounded-full bg-primary/10 blur-3xl auth-blob pointer-events-none"></div>
    <div class="absolute -bottom-32 -right-32 w-80 h-80 rounded-full bg-warning/10 blur-3xl auth-blob pointer-events-none" style="animation-delay: -8s;"></div>

    <div class="relative min-h-screen flex">

        {{-- ===== LEFT: Form ===== --}}
        <div class="flex-1 flex items-center justify-center px-5 py-10 md:px-10">
            <div class="w-full max-w-sm">

                {{-- Header --}}
                <div class="auth-anim flex items-center justify-between mb-7">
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
                    <div class="inline-flex items-center gap-1.5 text-[11px] font-medium text-primary bg-primary/10 px-2.5 py-1 rounded-full">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        14 hari gratis, tanpa kartu kredit
                    </div>
                    <h1 class="mt-3 text-[28px] leading-tight font-semibold tracking-tight">Mulai pakai Stoko</h1>
                    <p class="text-muted mt-1.5 text-[15px]">Cukup 1 menit. Toko bisa Anda buat di langkah berikutnya.</p>
                </div>

                <form wire:submit="submit" class="mt-7 space-y-4">

                    <label class="auth-anim auth-anim-2 block">
                        <span class="text-sm font-medium">Nama lengkap</span>
                        <div class="relative mt-1">
                            <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/></svg>
                            <input type="text" wire:model.live="name" autocomplete="name"
                                   placeholder="Nama Anda"
                                   class="block w-full rounded-md border-line bg-surface focus:border-primary focus:ring-primary h-12 pl-10">
                        </div>
                        @error('name') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <label class="auth-anim auth-anim-3 block">
                        <span class="text-sm font-medium">Email</span>
                        <div class="relative mt-1">
                            <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                            <input type="email" wire:model.live="email" autocomplete="email" inputmode="email"
                                   placeholder="nama@email.com"
                                   class="block w-full rounded-md border-line bg-surface focus:border-primary focus:ring-primary h-12 pl-10">
                        </div>
                        @error('email') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <label class="auth-anim auth-anim-4 block">
                        <span class="text-sm font-medium flex items-center justify-between">
                            <span>Nomor HP</span>
                            <span class="text-muted text-xs font-normal">opsional</span>
                        </span>
                        <div class="relative mt-1">
                            <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                            <input type="tel" wire:model.live="phone" autocomplete="tel" inputmode="tel"
                                   placeholder="0812-xxxx-xxxx"
                                   class="block w-full rounded-md border-line bg-surface focus:border-primary focus:ring-primary h-12 pl-10">
                        </div>
                    </label>

                    <label class="auth-anim auth-anim-5 block">
                        <span class="text-sm font-medium">Kata sandi</span>
                        <div class="mt-1">
                            <x-ui.password-input wireModel="password" autocomplete="new-password" placeholder="Minimal 6 karakter" />
                        </div>
                        @error('password') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <button type="submit"
                            class="auth-anim auth-anim-6 tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold text-base shadow-lg shadow-primary/25 transition flex items-center justify-center gap-2"
                            wire:loading.attr="disabled" wire:target="submit">
                        <span wire:loading.remove wire:target="submit" class="flex items-center gap-2">
                            Lanjut Buat Toko
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                        <span wire:loading wire:target="submit" class="flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                            Memproses…
                        </span>
                    </button>
                </form>

                <div class="auth-anim auth-anim-6 mt-6 text-center">
                    <p class="text-sm text-muted">
                        Sudah punya akun?
                        <a href="{{ route('login') }}" wire:navigate class="text-primary font-semibold hover:underline">Masuk →</a>
                    </p>
                </div>

                <p class="auth-anim auth-anim-6 mt-5 text-center text-[11px] text-muted">
                    Dengan mendaftar, Anda menyetujui ketentuan layanan & kebijakan privasi Stoko.
                </p>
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
                        <span>🎁</span>
                        Gratis 14 hari penuh
                    </div>
                </div>

                <h2 class="auth-anim auth-anim-3 mt-5 text-4xl xl:text-5xl font-semibold leading-[1.1] tracking-tight">
                    Tutup buku tulis.<br>
                    Jualan lebih rapi.
                </h2>
                <p class="auth-anim auth-anim-4 mt-5 text-white/85 text-lg leading-relaxed">
                    Bergabung dengan 500+ pemilik toko yang sudah pindah dari catatan kertas ke Stoko.
                </p>

                {{-- Benefit checklist --}}
                <ul class="auth-anim auth-anim-5 mt-8 space-y-3.5">
                    @foreach([
                        ['⚡', 'Transaksi 3 detik', 'Cari/scan barcode, simpan. Selesai.'],
                        ['📦', 'Stok otomatis', 'Tidak perlu catat manual stok masuk/keluar.'],
                        ['📊', 'Laporan harian', 'Penjualan & untung dalam satu glance.'],
                        ['👥', 'Banyak kasir', 'Tambah kasir/admin sesuai kebutuhan.'],
                    ] as $b)
                        <li class="flex items-start gap-3">
                            <div class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center text-lg shrink-0">{{ $b[0] }}</div>
                            <div class="min-w-0">
                                <div class="font-semibold text-[15px]">{{ $b[1] }}</div>
                                <div class="text-white/75 text-[13px] leading-snug">{{ $b[2] }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>

                {{-- Trust badges --}}
                <div class="auth-anim auth-anim-6 mt-10 flex flex-wrap gap-x-5 gap-y-2 text-xs text-white/85">
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Tanpa kartu kredit
                    </span>
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Setup &lt; 1 menit
                    </span>
                    <span class="flex items-center gap-1.5">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Stop kapan saja
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>

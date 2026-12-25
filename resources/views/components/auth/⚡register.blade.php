<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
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

    public function mount(): void
    {
        // Dari tombol "Daftar sebagai Toko/Warung" di landing: diingat untuk onboarding
        $type = request()->query('usaha');
        if (in_array($type, \App\Support\BusinessType::keys(), true)) {
            session(['preferred_business_type' => $type]);
        }
    }

    /** Kata sandi dicek ulang begitu diubah, supaya pesan "minimal 8 karakter" yang lama tidak tertinggal. */
    public function updatedPassword(): void
    {
        $this->password === ''
            ? $this->resetErrorBag('password')
            : $this->validateOnly('password', ['password' => ['required', 'min:8']], [], ['password' => 'Kata sandi']);
    }

    /** Pendaftaran per jaringan per jam. Satu Wi-Fi bisa dipakai banyak orang (pelatihan, pameran). */
    private const PER_HOUR = 20;

    /** Berapa kali satu jaringan boleh mendapat jawaban "email sudah dipakai" per jam. */
    private const TAKEN_PER_HOUR = 10;

    public function submit()
    {
        // Form ini tidak boleh jadi alat untuk mengecek email siapa saja yang sudah terdaftar
        $takenKey = 'register-taken|'.request()->ip();
        if (RateLimiter::tooManyAttempts($takenKey, self::TAKEN_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($takenKey) / 60);
            $this->addError('email', "Terlalu banyak percobaan dari jaringan ini. Coba lagi dalam {$minutes} menit.");
            return;
        }
        if ($this->email !== '' && User::where('email', $this->email)->exists()) {
            RateLimiter::hit($takenKey, 3600);
        }

        $data = $this->validate([
            'name'     => ['required', 'string', 'min:2', 'max:100'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone'    => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'min:8'],
        ], [], [
            'name'     => 'Nama',
            'email'    => 'Email',
            'phone'    => 'Nomor HP',
            'password' => 'Kata sandi',
        ]);

        // Cegah pembuatan akun massal dari satu IP (bot/spam)
        $key = 'register|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, self::PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($key) / 60);
            $this->addError('email', "Terlalu banyak pendaftaran dari jaringan ini. Coba lagi dalam {$minutes} menit.");
            return;
        }
        RateLimiter::hit($key, 3600);

        $user = User::create($data);
        Auth::login($user, remember: true);   // pemilik baru tidak perlu login ulang besok

        // Server email bermasalah tidak boleh menggagalkan pendaftaran; bisa kirim ulang dari banner
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $e) {
            report($e);
        }

        return $this->redirectRoute('onboarding.create', navigate: true);
    }
};
?>

<x-layouts.auth>
    <div class="auth-anim auth-anim-1">
        {{-- Progres: akun -> data toko -> paket (2 langkah terakhir di onboarding) --}}
        <x-ui.step-progress :current="1" />

        <span class="mt-6 inline-flex items-center gap-1.5 text-[12px] font-semibold text-forest-800 bg-zest-soft border border-zest px-3 py-1 rounded-lg">
            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            {{ \App\Support\PlanLimits::trialDays() }} hari gratis, tanpa kartu kredit
        </span>
        <h1 class="mt-4 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Mulai pakai Tosellba</h1>
        <p class="mt-2 text-[15px] text-forest-900/55">Toko bisa Anda buat di langkah berikutnya.</p>
    </div>

    <form novalidate wire:submit="submit" class="mt-8 space-y-5">
        <label class="auth-anim auth-anim-2 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Nama lengkap<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="8" r="3.2"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/></svg>
                <input type="text" wire:model.live="name" maxlength="100" autocomplete="name"
                       placeholder="Nama Anda"
                       class="auth-input pl-12">
            </div>
            @error('name') <span data-error="name" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-3 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                <input type="email" wire:model.live="email" maxlength="255" autocomplete="email" inputmode="email"
                       placeholder="nama@email.com"
                       class="auth-input pl-12">
            </div>
            @error('email') <span data-error="email" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <label class="auth-anim auth-anim-4 block">
            <span class="flex items-center justify-between">
                <span class="text-[13px] font-semibold text-forest-900/80">Nomor HP</span>
                <span class="text-[12px] text-forest-900/40">opsional</span>
            </span>
            <div class="relative mt-1.5">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                <input type="tel" wire:model.live="phone" maxlength="30" autocomplete="tel" inputmode="tel"
                       placeholder="0812-xxxx-xxxx"
                       class="auth-input pl-12">
            </div>
        </label>

        <label class="auth-anim auth-anim-5 block">
            <span class="text-[13px] font-semibold text-forest-900/80">Kata sandi<x-ui.req /></span>
            <div class="mt-1.5">
                <x-ui.password-strength :min="8">
                    <x-ui.password-input wireModel="password" wireModifier="live.blur" autocomplete="new-password" placeholder="Minimal 8 karakter" class="auth-input" />
                </x-ui.password-strength>
            </div>
            @error('password') <span data-error="password" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
        </label>

        <button type="submit"
                class="auth-anim auth-anim-6 group tap relative w-full h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-70"
                wire:loading.attr="disabled" wire:target="submit">
            {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai, jadi jangan taruh di elemen flex --}}
            <span wire:loading.remove wire:target="submit">
                Lanjut Buat Toko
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

    <p class="auth-anim auth-anim-6 mt-6 text-center text-sm text-forest-900/55">
        Sudah punya akun?
        <a href="{{ route('login') }}" wire:navigate class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4 hover:decoration-forest-900">Masuk</a>
    </p>

    <p class="auth-anim auth-anim-6 mt-4 text-center text-[11px] text-forest-900/40">
        Dengan mendaftar, Anda menyetujui <a href="{{ route('legal.terms') }}" target="_blank" class="underline">Syarat & Ketentuan</a> dan <a href="{{ route('legal.privacy') }}" target="_blank" class="underline">Kebijakan Privasi</a> Tosellba.
    </p>

    <x-slot:aside>
        <div class="auth-anim auth-anim-2">
            <span class="inline-flex items-center gap-2 text-[12px] font-medium text-zest bg-zest/10 border border-zest/25 px-3.5 py-1.5 rounded-lg">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8S10.5 3 7.5 3a2.5 2.5 0 0 0 0 5M12 8s1.5-5 4.5-5a2.5 2.5 0 0 1 0 5" stroke-linecap="round"/></svg>
                Gratis {{ \App\Support\PlanLimits::trialDays() }} hari penuh
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-6 text-[40px] xl:text-[50px] font-bold leading-[1.05] tracking-[-0.025em]">
            Tutup buku tulis.<br><span class="text-zest">Jualan lebih rapi.</span>
        </h2>
        <p class="auth-anim auth-anim-4 mt-5 text-white/65 text-[17px] leading-relaxed max-w-md">
            Catat jualan, stok, dan pesanan dari HP. Coba semua fitur gratis, tanpa kartu kredit.
        </p>

        {{-- Alur singkat --}}
        <ol class="auth-anim auth-anim-5 mt-10 max-w-md space-y-2">
            @foreach([
                ['Buat akun', 'Nama, email, kata sandi.', 'Sekarang'],
                ['Jenis & data usaha', 'Toko atau warung makan, nama & alamat.', ''],
                ['Pilih paket', 'Mulai dari trial gratis '.\App\Support\PlanLimits::trialDays().' hari.', ''],
            ] as $i => $step)
                <li class="flex items-center gap-4 rounded-2xl p-3.5 {{ $i === 0 ? 'bg-white/10 border border-white/10' : '' }}">
                    <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center text-sm font-bold
                                 {{ $i === 0 ? 'bg-zest text-forest-900' : 'border border-white/20 text-white/60' }}">{{ $i + 1 }}</span>
                    <span class="flex-1 min-w-0">
                        <span class="block font-semibold text-[15px] {{ $i === 0 ? '' : 'text-white/80' }}">{{ $step[0] }}</span>
                        <span class="block text-[13px] text-white/50">{{ $step[1] }}</span>
                    </span>
                    @if($step[2])<span class="text-[11px] font-medium text-zest">{{ $step[2] }}</span>@endif
                </li>
            @endforeach
        </ol>

        <div class="auth-anim auth-anim-6 mt-10 grid grid-cols-2 gap-x-6 gap-y-5 max-w-md">
            @foreach([
                ['<path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/>', 'Kasir dan struk'],
                ['<path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round" stroke-linecap="round"/>', 'Stok otomatis'],
                ['<path d="M4 19h16 M7 16V9 M12 16V5 M17 16v-4" stroke-linecap="round"/>', 'Laporan harian'],
                ['<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3 2.7-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2.6"/><path d="M15 20c0-2 2-3.5 4-3.5s2 1 2 3"/>', 'Banyak kasir'],
            ] as $b)
                <div class="flex items-center gap-3">
                    <span class="w-9 h-9 shrink-0 rounded-full bg-white/10 text-zest flex items-center justify-center">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">{!! $b[0] !!}</svg>
                    </span>
                    <span class="text-sm text-white/80">{{ $b[1] }}</span>
                </div>
            @endforeach
        </div>
    </x-slot:aside>
</x-layouts.auth>

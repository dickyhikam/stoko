<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\PlanLimits;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Buat Toko')]
class extends Component
{
    public int $step = 1;
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public string $plan = 'trial';

    public function next()
    {
        $this->validate([
            'name' => ['required', 'string', 'min:2'],
        ], [], ['name' => 'Nama toko']);
        $this->step = 2;
    }

    public function back() { $this->step = 1; }

    public function submit()
    {
        $this->validate([
            'name' => ['required', 'string', 'min:2'],
            'plan' => ['required', 'in:trial,basic,pro,premium'],
        ]);

        $user = auth()->user();

        $slug = Str::slug($this->name) . '-' . Str::lower(Str::random(4));

        $tenant = Tenant::create([
            'name' => $this->name,
            'slug' => $slug,
            'owner_user_id' => $user->id,
            'phone' => $this->phone ?: null,
            'address' => $this->address ?: null,
            'subscription_plan' => $this->plan,
            'subscription_status' => $this->plan === 'trial' ? 'trial' : 'active',
            'trial_ends_at' => $this->plan === 'trial' ? now()->addDays(config('plans.trial_days', 14)) : null,
            'subscription_ends_at' => $this->plan !== 'trial' ? now()->addDays(30) : null,
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => 'owner',
        ]);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        return $this->redirectRoute('dashboard', navigate: true);
    }

    public function with(): array
    {
        return [
            'plans' => [
                [
                    'key'      => 'trial',
                    'name'     => 'Coba Gratis',
                    'desc'     => '14 hari penuh untuk eksplorasi semua fitur.',
                    'price'    => 'Rp 0',
                    'period'   => '14 hari',
                    'icon'     => '🎁',
                    'features' => ['100 barang', '2 kasir', 'Semua fitur terbuka'],
                    'badge'    => 'Direkomendasikan',
                ],
                [
                    'key'      => 'basic',
                    'name'     => 'Basic',
                    'desc'     => 'Cocok untuk toko kecil yang sudah jalan.',
                    'price'    => 'Rp 25.000',
                    'period'   => 'per bulan',
                    'icon'     => '🏪',
                    'features' => ['500 barang', '2 kasir', 'Cetak struk'],
                    'badge'    => null,
                ],
                [
                    'key'      => 'pro',
                    'name'     => 'Pro',
                    'desc'     => 'Untuk toko yang lebih ramai & butuh fitur lengkap.',
                    'price'    => 'Rp 49.000',
                    'period'   => 'per bulan',
                    'icon'     => '🚀',
                    'features' => ['2.000 barang', '5 kasir', 'Diskon + hutang'],
                    'badge'    => null,
                ],
            ],
        ];
    }
};
?>

<div class="min-h-screen bg-bg relative overflow-hidden">

    {{-- ===== STYLES ===== --}}
    <style>
        .onb-mesh {
            background:
                radial-gradient(at 15% 15%, rgba(22, 163, 74, 0.10) 0px, transparent 50%),
                radial-gradient(at 85% 85%, rgba(245, 158, 11, 0.08) 0px, transparent 50%);
        }
        @keyframes onbStepIn {
            from { opacity: 0; transform: translateY(12px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .onb-step { animation: onbStepIn .45s cubic-bezier(.22,1,.36,1) both; }
        .onb-anim { animation: onbStepIn .55s cubic-bezier(.22,1,.36,1) both; }
        .onb-anim-1 { animation-delay: .06s; }
        .onb-anim-2 { animation-delay: .14s; }
        .onb-anim-3 { animation-delay: .22s; }
        .onb-anim-4 { animation-delay: .30s; }
        @keyframes drift {
            0%, 100% { transform: translate(0, 0); }
            50% { transform: translate(15px, -10px); }
        }
        .onb-blob { animation: drift 18s ease-in-out infinite; }
        @media (prefers-reduced-motion: reduce) {
            .onb-step, .onb-anim, .onb-blob { animation: none; }
        }
    </style>

    {{-- Decorative background --}}
    <div class="absolute inset-0 onb-mesh pointer-events-none"></div>
    <div class="absolute -top-32 -left-20 w-72 h-72 rounded-full bg-primary/12 blur-3xl onb-blob pointer-events-none"></div>
    <div class="absolute -bottom-32 -right-20 w-80 h-80 rounded-full bg-warning/10 blur-3xl onb-blob pointer-events-none" style="animation-delay: -9s;"></div>

    <div class="relative min-h-screen flex flex-col">

        {{-- ===== HEADER ===== --}}
        <header class="px-5 py-5 md:px-10">
            <div class="max-w-2xl mx-auto flex items-center justify-between">
                <div class="onb-anim flex items-center gap-2">
                    <div class="w-10 h-10 rounded-lg bg-primary text-white flex items-center justify-center font-bold text-lg shadow-md shadow-primary/20">S</div>
                    <div class="font-semibold">Stoko</div>
                </div>
                <div class="onb-anim text-xs text-muted">
                    Halo, <span class="font-medium text-ink">{{ explode(' ', auth()->user()->name)[0] }}</span> 👋
                </div>
            </div>
        </header>

        {{-- ===== BODY ===== --}}
        <div class="flex-1 flex items-start sm:items-center justify-center px-5 pb-12 md:px-10">
            <div class="w-full max-w-md">

                {{-- ===== STEP INDICATOR ===== --}}
                <div class="onb-anim onb-anim-1 mb-8">
                    @php
                        $steps = [
                            1 => ['label' => 'Data Toko',  'icon' => '🏪'],
                            2 => ['label' => 'Paket',      'icon' => '🎁'],
                        ];
                    @endphp
                    <div class="flex items-center justify-center gap-3">
                        @foreach($steps as $i => $s)
                            @php
                                $isActive = $step === $i;
                                $isDone   = $step > $i;
                            @endphp
                            <div class="flex items-center gap-2">
                                <div class="relative flex items-center justify-center w-9 h-9 rounded-full text-sm font-bold transition-all duration-300
                                            {{ $isDone ? 'bg-primary text-white' : ($isActive ? 'bg-primary text-white shadow-lg shadow-primary/30 ring-4 ring-primary/15' : 'bg-surface border-2 border-line text-muted') }}">
                                    @if($isDone)
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    @else
                                        {{ $i }}
                                    @endif
                                </div>
                                <div class="hidden sm:block">
                                    <div class="text-[11px] uppercase tracking-wide {{ $isActive ? 'text-primary font-semibold' : ($isDone ? 'text-ink' : 'text-muted') }}">
                                        Langkah {{ $i }}
                                    </div>
                                    <div class="text-sm font-medium {{ $isActive || $isDone ? 'text-ink' : 'text-muted' }}">
                                        {{ $s['label'] }}
                                    </div>
                                </div>
                            </div>
                            @if(!$loop->last)
                                <div class="flex-1 h-0.5 rounded-full transition-all duration-500 {{ $step > $i ? 'bg-primary' : 'bg-line' }}"></div>
                            @endif
                        @endforeach
                    </div>
                </div>

                {{-- ===== STEP 1: DATA TOKO ===== --}}
                @if($step === 1)
                    <div class="onb-step" wire:key="step-1">
                        <div class="text-center mb-8">
                            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-primary/10 text-3xl mb-4">
                                🏪
                            </div>
                            <h1 class="text-[26px] leading-tight font-semibold tracking-tight">
                                Beri nama toko Anda
                            </h1>
                            <p class="text-muted mt-2 text-[15px] max-w-sm mx-auto">
                                Nama ini akan tampil di aplikasi, struk, dan pengaturan. Bisa diubah nanti.
                            </p>
                        </div>

                        <div class="space-y-4">
                            <label class="onb-anim onb-anim-2 block">
                                <span class="text-sm font-medium">Nama toko</span>
                                <div class="relative mt-1">
                                    <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    <input type="text" wire:model.live="name"
                                           placeholder="Toko Berkah"
                                           autofocus
                                           class="block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary pl-10">
                                </div>
                                @error('name') <span class="text-danger text-[13px] mt-1 block">{{ $message }}</span> @enderror

                                @if(trim($name) !== '')
                                    <div class="mt-2 text-xs text-muted flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5 text-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        Toko akan dikenal sebagai <span class="font-medium text-ink">"{{ $name }}"</span>
                                    </div>
                                @endif
                            </label>

                            <label class="onb-anim onb-anim-3 block">
                                <span class="text-sm font-medium flex items-center justify-between">
                                    <span>Nomor HP toko</span>
                                    <span class="text-muted text-xs font-normal">opsional</span>
                                </span>
                                <div class="relative mt-1">
                                    <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                                    <input type="tel" wire:model.live="phone" inputmode="tel"
                                           placeholder="0812-xxxx-xxxx"
                                           class="block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary pl-10">
                                </div>
                                <div class="text-[11px] text-muted mt-1">Muncul di header struk untuk dihubungi pelanggan.</div>
                            </label>

                            <label class="onb-anim onb-anim-4 block">
                                <span class="text-sm font-medium flex items-center justify-between">
                                    <span>Alamat toko</span>
                                    <span class="text-muted text-xs font-normal">opsional</span>
                                </span>
                                <div class="relative mt-1">
                                    <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2C8 2 5 5 5 9c0 5 7 13 7 13s7-8 7-13c0-4-3-7-7-7z"/><circle cx="12" cy="9" r="2.5"/></svg>
                                    <input type="text" wire:model.live="address"
                                           placeholder="Jl. Mawar No. 12"
                                           class="block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary pl-10">
                                </div>
                            </label>

                            <button wire:click="next" type="button"
                                    class="onb-anim onb-anim-4 tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold shadow-lg shadow-primary/25 flex items-center justify-center gap-2 mt-6">
                                Lanjut Pilih Paket
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        </div>
                    </div>
                @endif

                {{-- ===== STEP 2: PILIH PAKET ===== --}}
                @if($step === 2)
                    <div class="onb-step" wire:key="step-2">
                        <div class="text-center mb-7">
                            <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-primary/10 text-3xl mb-4">
                                🎁
                            </div>
                            <h1 class="text-[26px] leading-tight font-semibold tracking-tight">Pilih paket untuk mulai</h1>
                            <p class="text-muted mt-2 text-[15px] max-w-sm mx-auto">
                                Mulai dari trial gratis 14 hari. Bisa upgrade atau downgrade kapan saja.
                            </p>
                        </div>

                        <div class="space-y-2.5">
                            @foreach($plans as $i => $p)
                                @php $active = $plan === $p['key']; @endphp
                                <button type="button" wire:click="$set('plan', '{{ $p['key'] }}')"
                                        class="onb-anim onb-anim-{{ min($i + 2, 4) }} tap w-full text-left rounded-xl border-2 p-4 transition-all relative
                                               {{ $active ? 'border-primary bg-primary/5 shadow-lg shadow-primary/10' : 'border-line bg-surface hover:border-primary/30' }}">

                                    @if($p['badge'])
                                        <div class="absolute -top-2.5 left-4 px-2.5 py-0.5 rounded-full bg-warning text-white text-[10px] font-bold tracking-wide">
                                            {{ strtoupper($p['badge']) }}
                                        </div>
                                    @endif

                                    <div class="flex items-start gap-3">
                                        <div class="w-11 h-11 rounded-lg flex items-center justify-center text-xl shrink-0
                                                    {{ $active ? 'bg-primary text-white' : 'bg-surface-soft' }}">
                                            {{ $p['icon'] }}
                                        </div>

                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-start justify-between gap-2">
                                                <div>
                                                    <div class="font-semibold text-[15px]">{{ $p['name'] }}</div>
                                                    <div class="text-muted text-[12px] mt-0.5">{{ $p['desc'] }}</div>
                                                </div>
                                                <div class="text-right shrink-0">
                                                    <div class="font-bold text-primary text-[15px]">{{ $p['price'] }}</div>
                                                    <div class="text-[10px] text-muted">{{ $p['period'] }}</div>
                                                </div>
                                            </div>

                                            <ul class="mt-3 flex flex-wrap gap-x-3 gap-y-1 text-[11px] text-muted">
                                                @foreach($p['features'] as $feat)
                                                    <li class="flex items-center gap-1">
                                                        <svg class="w-3 h-3 text-primary shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                        {{ $feat }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>

                                        {{-- Radio indicator --}}
                                        <div class="w-5 h-5 rounded-full border-2 shrink-0 flex items-center justify-center transition
                                                    {{ $active ? 'border-primary bg-primary' : 'border-line' }}">
                                            @if($active)
                                                <div class="w-2 h-2 rounded-full bg-white"></div>
                                            @endif
                                        </div>
                                    </div>
                                </button>
                            @endforeach
                        </div>

                        <div class="onb-anim onb-anim-4 mt-6 flex gap-2">
                            <button wire:click="back" type="button"
                                    class="tap h-12 px-5 rounded-md bg-surface border border-line text-ink font-medium flex items-center justify-center gap-1.5 hover:bg-surface-soft transition">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                Kembali
                            </button>
                            <button wire:click="submit" type="button"
                                    class="tap flex-1 h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold shadow-lg shadow-primary/25 flex items-center justify-center gap-2"
                                    wire:loading.attr="disabled" wire:target="submit">
                                <span wire:loading.remove wire:target="submit" class="flex items-center gap-2">
                                    Buat Toko Saya
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span wire:loading wire:target="submit" class="flex items-center gap-2">
                                    <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                                    Membuat…
                                </span>
                            </button>
                        </div>

                        <p class="onb-anim onb-anim-4 mt-5 text-center text-[11px] text-muted">
                            Tidak ada penalty kalau ganti pikiran. Anda bisa pindah paket atau berhenti kapan saja.
                        </p>
                    </div>
                @endif

            </div>
        </div>
    </div>
</div>

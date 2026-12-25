<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\PlanLimits;
use App\Support\BusinessType;
use App\Support\TimeZone;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Buat Usaha')]
class extends Component
{
    // 1 = jenis usaha, 2 = data usaha, 3 = paket
    public int $step = 1;
    public string $businessType = '';
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public ?float $latitude = null;
    public ?float $longitude = null;
    public string $plan = 'trial';
    /** Zona waktu HP saat mendaftar (Intl). Bisa diganti di Pengaturan. */
    public string $browserZone = '';

    public function mount(): void
    {
        // Onboarding hanya untuk toko pertama. Outlet tambahan lewat menu Outlet (Premium).
        if ($this->alreadyHasStore()) {
            $this->redirectRoute('dashboard', navigate: true);
            return;
        }

        // Jenis usaha sudah dipilih di landing → langsung ke data usaha (masih bisa diganti)
        $preferred = session()->pull('preferred_business_type');
        if (in_array($preferred, BusinessType::keys(), true)) {
            $this->businessType = $preferred;
            $this->step = 2;
        }
    }

    protected function alreadyHasStore(): bool
    {
        return TenantUser::where('user_id', auth()->id())->exists();
    }

    /** Tap kartu jenis usaha langsung lanjut — hemat satu tap. */
    public function chooseType(string $type): void
    {
        $this->businessType = $type;
        $this->validateOnly('businessType', $this->typeRules());
        $this->step = 2;
    }

    public function next()
    {
        if ($this->step === 1) {
            $this->validate($this->typeRules());
            $this->step = 2;
            return;
        }

        $this->validate($this->storeRules(), [], ['name' => 'Nama '.mb_strtolower($this->storeTerm())]);
        $this->step = 3;
    }

    public function back() { $this->step = max(1, $this->step - 1); }

    protected function storeRules(): array
    {
        return [
            'name'    => ['required', 'string', 'min:2', 'max:80'],
            'phone'   => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:200'],
        ];
    }

    protected function typeRules(): array
    {
        return ['businessType' => ['required', Rule::in(BusinessType::keys())]];
    }

    /** "Toko" / "Warung" sesuai pilihan (tenant belum ada, jadi baca langsung dari config). */
    public function storeTerm(): string
    {
        return BusinessType::all()[$this->businessType]['terms']['store'] ?? 'Toko';
    }

    public function submit()
    {
        $this->validate([
            ...$this->storeRules(),
            'plan' => ['required', Rule::in(['trial', ...array_keys(\App\Support\PlanLimits::paidPlans())])],
            'latitude'  => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            ...$this->typeRules(),
        ]);

        // mount() hanya jalan sekali; submit() bisa dipanggil langsung, jadi cek ulang
        if ($this->alreadyHasStore()) {
            return $this->redirectRoute('dashboard', navigate: true);
        }

        $user = auth()->user();

        $slug = Str::slug($this->name) . '-' . Str::lower(Str::random(4));

        $tenant = Tenant::create([
            'name' => $this->name,
            'slug' => $slug,
            'business_type' => $this->businessType,
            'owner_user_id' => $user->id,
            'phone' => $this->phone ?: null,
            'address' => $this->address ?: null,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'timezone' => TimeZone::fromBrowser($this->browserZone),
            // Toko selalu mulai dari trial. Paket berbayar baru aktif setelah
            // pembayaran terkonfirmasi di checkout (PaymentService::markPaid).
            'subscription_plan' => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at' => now()->addDays(\App\Support\PlanLimits::trialDays()),
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => 'owner',
        ]);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        if ($this->plan !== 'trial') {
            return $this->redirectRoute('billing.checkout', ['plan' => $this->plan], navigate: true);
        }

        return $this->redirectRoute('dashboard', navigate: true);
    }

    public function with(): array
    {
        // Ikut batas paket trial yang berlaku (config / panel admin)
        $limits = \App\Support\PlanLimits::plan('trial')['limits'];
        $limit = fn (string $key, string $unit) => ($n = $limits[$key] ?? null) === null
            ? ucfirst($unit).' tanpa batas'
            : number_format($n, 0, ',', '.').' '.$unit;

        return [
            'plans' => [
                [
                    'key'      => 'trial',
                    'name'     => 'Coba Gratis',
                    'desc'     => \App\Support\PlanLimits::trialDays().' hari penuh untuk eksplorasi semua fitur.',
                    'price'    => 'Rp 0',
                    'period'   => \App\Support\PlanLimits::trialDays().' hari',
                    'icon'     => '<rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8S10.5 3 7.5 3a2.5 2.5 0 0 0 0 5M12 8s1.5-5 4.5-5a2.5 2.5 0 0 1 0 5" stroke-linecap="round"/>',
                    'features' => [$limit('products', $this->businessType === \App\Support\BusinessType::FNB ? 'menu' : 'barang'), $limit('kasir', 'kasir'), 'Semua fitur terbuka'],
                    'badge'    => 'Direkomendasikan',
                ],
                (function () {
                    $pr = \App\Support\PlanLimits::pricing('lengkap');
                    $rp = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
                    return [
                        'key'      => 'lengkap',
                        'name'     => \App\Support\PlanLimits::label('lengkap'),
                        'desc'     => 'Semua fitur, tanpa batas. Bayar setelah '.mb_strtolower($this->storeTerm()).' dibuat.',
                        'price'    => $rp($pr['price']),
                        'normal'   => $pr['discounted'] ? $rp($pr['normal']) : null,
                        'period'   => 'per bulan',
                        'icon'     => '<path d="M4 19h16M7 16V9M12 16V5M17 16v-4" stroke-linecap="round"/>',
                        'features' => ['Tanpa batas', 'Semua fitur', $pr['discounted'] ? $pr['label'] : 'Bisa tambah outlet'],
                        'badge'    => null,
                    ];
                })(),
            ],
        ];
    }
};
?>

@php
    $selected   = collect($plans)->firstWhere('key', $plan);
    $isFnb      = $businessType === \App\Support\BusinessType::FNB;
    $storeTerm  = $this->storeTerm();
    $storeName  = trim($name) !== '' ? $name : 'Nama '.$storeTerm.' Anda';
    $firstName  = explode(' ', auth()->user()->name)[0];
    $arrowPath  = '<path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>';
@endphp

<x-layouts.auth>
    <x-slot:topAction>
        <div class="flex items-center gap-1.5 rounded-lg border border-forest-900/10 bg-white/70 p-1 pr-1">
            <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center text-[13px] font-bold">{{ mb_strtoupper(mb_substr($firstName, 0, 1)) }}</span>
            <span class="hidden xs:block text-[13px] font-medium pr-1">Halo, {{ $firstName }}</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="h-8 px-3 rounded-lg text-[12px] font-medium text-forest-900/55 hover:text-forest-900 hover:bg-forest-900/5 transition">Keluar</button>
            </form>
        </div>
    </x-slot:topAction>

    {{-- Progres: akun (selesai) -> jenis usaha -> data usaha -> paket --}}
    <x-ui.step-progress :current="$step + 1" class="auth-anim" />
    <span hidden x-data x-init="$wire.browserZone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''"></span>

    {{-- ===== STEP 1: JENIS USAHA ===== --}}
    @if($step === 1)
        <div wire:key="step-type">
            <div class="auth-anim auth-anim-1 mt-8">
                <h1 class="text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Usaha Anda apa?</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Kami sesuaikan menu, istilah, dan alur kasirnya untuk usaha Anda.</p>
            </div>

            <div class="mt-8 space-y-3">
                @foreach(array_keys(\App\Support\BusinessType::all()) as $i => $key)
                    <x-ui.business-type-card :type="$key" :on="$businessType === $key" wire:click="chooseType('{{ $key }}')"
                                             class="auth-anim auth-anim-{{ $i + 2 }}" />
                @endforeach
                @error('businessType') <span data-error="businessType" class="text-rose-600 text-[13px] block">{{ $message }}</span> @enderror
            </div>
        </div>
    @endif

    {{-- ===== STEP 2: DATA USAHA ===== --}}
    @if($step === 2)
        <div wire:key="step-1">
            <button type="button" wire:click="back"
                    class="auth-anim mt-6 inline-flex items-center gap-1.5 text-[13px] font-semibold text-forest-900/55 hover:text-forest-900 transition">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M19 12H5M11 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                {{ \App\Support\BusinessType::label($businessType) }} · ganti
            </button>
            <div class="auth-anim auth-anim-1 mt-5">
                <span class="w-14 h-14 rounded-2xl bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/><path d="M10 20v-5h4v5"/></svg>
                </span>
                <h1 class="mt-6 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Beri nama {{ mb_strtolower($storeTerm) }} Anda</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Nama ini tampil di aplikasi, struk, dan pengaturan. Bisa diubah nanti.</p>
            </div>

            <div class="mt-8 space-y-5">
                <label class="auth-anim auth-anim-2 block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Nama {{ mb_strtolower($storeTerm) }}<x-ui.req /></span>
                    <div class="relative mt-1.5">
                        <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <input type="text" wire:model.live="name" maxlength="80"
                               placeholder="{{ $isFnb ? 'Warung Bu Sri' : 'Toko Berkah' }}"
                               autofocus
                               class="auth-input pl-12">
                    </div>
                    @error('name') <span data-error="name" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
                </label>

                <label class="auth-anim auth-anim-3 block">
                    <span class="flex items-center justify-between">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nomor HP {{ mb_strtolower($storeTerm) }}</span>
                        <span class="text-[12px] text-forest-900/40">opsional</span>
                    </span>
                    <div class="relative mt-1.5">
                        <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>
                        <input type="tel" wire:model.live="phone" maxlength="30" inputmode="tel"
                               placeholder="0812-xxxx-xxxx"
                               class="auth-input pl-12">
                    </div>
                    <span class="mt-1.5 block text-[12px] text-forest-900/45">Muncul di header struk untuk dihubungi pelanggan.</span>
                </label>

                <x-ui.address-map class="auth-anim auth-anim-4" :label="'Alamat '.mb_strtolower($storeTerm)" placeholder="Jl. Mawar No. 12" />

                <button wire:click="next" type="button"
                        class="auth-anim auth-anim-5 group tap relative w-full h-[52px] mt-2 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition">
                    Lanjut Pilih Paket
                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                        <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrowPath !!}</svg>
                    </span>
                </button>
            </div>
        </div>
    @endif

    {{-- ===== STEP 3: PILIH PAKET ===== --}}
    @if($step === 3)
        <div wire:key="step-2">
            <div class="auth-anim auth-anim-1 mt-8">
                <span class="w-14 h-14 rounded-2xl bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="8" width="18" height="13" rx="2"/><path d="M12 8v13M3 12h18M12 8S10.5 3 7.5 3a2.5 2.5 0 0 0 0 5M12 8s1.5-5 4.5-5a2.5 2.5 0 0 1 0 5" stroke-linecap="round"/></svg>
                </span>
                <h1 class="mt-6 text-[32px] sm:text-[36px] leading-[1.1] font-bold tracking-[-0.025em]">Pilih paket untuk mulai</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Pilih paket berbayar untuk langsung lanjut ke pembayaran, atau mulai dari trial gratis {{ \App\Support\PlanLimits::trialDays() }} hari.</p>
            </div>

            <div class="mt-8 space-y-3" role="radiogroup" aria-label="Paket">
                @foreach($plans as $i => $p)
                    @php $active = $plan === $p['key']; @endphp
                    <button type="button" wire:click="$set('plan', '{{ $p['key'] }}')"
                            role="radio" aria-checked="{{ $active ? 'true' : 'false' }}"
                            class="auth-anim auth-anim-{{ min($i + 2, 5) }} relative w-full text-left rounded-2xl border p-4 pr-5 transition-all duration-300
                                   {{ $active ? 'bg-forest-900 border-forest-900 text-white shadow-xl' : 'bg-white border-forest-900/10 hover:border-forest-900/30' }}">

                        @if($p['badge'])
                            <span class="absolute -top-2.5 left-[4.25rem] px-2.5 py-0.5 rounded-lg bg-zest text-forest-900 text-[10px] font-bold tracking-wide">
                                {{ strtoupper($p['badge']) }}
                            </span>
                        @endif

                        <div class="flex items-start gap-3.5">
                            <span class="w-11 h-11 shrink-0 rounded-full flex items-center justify-center transition-colors
                                         {{ $active ? 'bg-zest text-forest-900' : 'bg-zest-soft text-forest-800' }}">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">{!! $p['icon'] !!}</svg>
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="flex items-start justify-between gap-3">
                                    <span>
                                        <span class="block font-bold text-[15px]">{{ $p['name'] }}</span>
                                        <span class="block text-[12px] mt-0.5 {{ $active ? 'text-white/60' : 'text-forest-900/55' }}">{{ $p['desc'] }}</span>
                                    </span>
                                    <span class="text-right shrink-0">
                                        @if(! empty($p['normal']))
                                            <span class="block text-[11px] line-through {{ $active ? 'text-white/45' : 'text-forest-900/40' }}">{{ $p['normal'] }}</span>
                                        @endif
                                        <span class="block font-extrabold text-[16px] {{ $active ? 'text-zest' : '' }}">{{ $p['price'] }}</span>
                                        <span class="block text-[11px] {{ $active ? 'text-white/50' : 'text-forest-900/45' }}">{{ $p['period'] }}</span>
                                    </span>
                                </span>

                                <span class="mt-3 flex flex-wrap gap-1.5">
                                    @foreach($p['features'] as $feat)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px]
                                                     {{ $active ? 'bg-white/10 text-white/80' : 'bg-canvas text-forest-900/60' }}">
                                            <svg class="w-3 h-3 shrink-0 {{ $active ? 'text-zest' : 'text-forest-700' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            {{ $feat }}
                                        </span>
                                    @endforeach
                                </span>
                            </span>

                            {{-- Indikator radio --}}
                            <span class="mt-0.5 w-5 h-5 shrink-0 rounded-full border-2 flex items-center justify-center transition
                                         {{ $active ? 'border-zest bg-zest' : 'border-forest-900/20' }}">
                                @if($active)
                                    <span class="w-2 h-2 rounded-full bg-forest-900"></span>
                                @endif
                            </span>
                        </div>
                    </button>
                @endforeach
            </div>

            <div class="auth-anim auth-anim-5 mt-7 flex gap-2">
                <button wire:click="back" type="button" aria-label="Kembali"
                        class="tap w-[52px] h-[52px] shrink-0 rounded-full border border-forest-900/15 bg-white hover:border-forest-900/30 text-forest-900 transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M11 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button wire:click="submit" type="button"
                        class="group tap relative flex-1 h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-70"
                        wire:loading.attr="disabled" wire:target="submit">
                    {{-- Satu pembungkus: wire:loading menimpa display elemen yang ditandai, jadi jangan taruh di elemen flex --}}
                    <span wire:loading.remove wire:target="submit">
                        {{ $plan === 'trial' ? 'Buat '.$storeTerm.' Saya' : 'Buat '.$storeTerm.' & Bayar' }}
                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </span>
                    <span wire:loading.flex wire:target="submit" class="items-center gap-2">
                        <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                        Membuat…
                    </span>
                </button>
            </div>

            <p class="auth-anim auth-anim-6 mt-5 text-center text-[12px] text-forest-900/45">
                @if($plan === 'trial')
                    Setelah trial, {{ mb_strtolower($storeTerm) }} tetap bisa dipakai di {{ \App\Support\PlanLimits::label('gratis') }} (1 pengguna, ada iklan). Tidak ada tagihan otomatis.
                @else
                    {{ $storeTerm }} dibuat dengan trial dulu. Paket {{ $selected['name'] }} aktif setelah pembayaran terkonfirmasi.
                @endif
            </p>
        </div>
    @endif

    {{-- ===== PANEL KANAN: pratinjau struk live ===== --}}
    <x-slot:aside>
        <div class="auth-anim auth-anim-2">
            <span class="inline-flex items-center gap-2 text-[12px] font-medium text-zest bg-zest/10 border border-zest/25 px-3.5 py-1.5 rounded-lg">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full rounded-full bg-zest opacity-70 animate-ping"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-zest"></span>
                </span>
                Pratinjau langsung
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-6 text-[40px] xl:text-[48px] font-bold leading-[1.05] tracking-[-0.025em]">
            {{ $storeTerm }} Anda,<br><span class="text-zest">siap dipakai jualan.</span>
        </h2>

        <div class="auth-anim auth-anim-4 mt-10 flex items-start gap-6">
            {{-- Struk --}}
            <div class="relative w-[270px] shrink-0 rotate-[-3deg]">
                <div class="rounded-t-2xl bg-white text-forest-900 px-6 pt-6 pb-5 shadow-2xl font-mono text-[11px]">
                    <div class="text-center">
                        <div class="font-display font-extrabold text-[17px] tracking-tight break-words {{ trim($name) === '' ? 'text-forest-900/30' : '' }}">{{ $storeName }}</div>
                        @if(trim($address) !== '')
                            <div class="mt-1 text-forest-900/60 break-words">{{ $address }}</div>
                        @endif
                        @if(trim($phone) !== '')
                            <div class="text-forest-900/60">Telp. {{ $phone }}</div>
                        @endif
                    </div>
                    <div class="my-3 border-t border-dashed border-forest-900/25"></div>
                    <div class="flex justify-between text-forest-900/55">
                        <span>INV-0001</span><span>{{ now()->translatedFormat('d M Y H:i') }}</span>
                    </div>
                    <div class="my-3 border-t border-dashed border-forest-900/25"></div>
                    <div class="space-y-1.5">
                        @foreach($isFnb ? [['Mie Ayam', '2 x 3.500', '7.000'], ['Kerupuk', '1 x 4.000', '4.000'], ['Es Teh Manis', '1 x 5.000', '5.000']] : [['Indomie Goreng', '2 x 3.500', '7.000'], ['Aqua 600ml', '1 x 4.000', '4.000'], ['Teh Pucuk', '1 x 5.000', '5.000']] as $it)
                            <div>
                                <div>{{ $it[0] }}</div>
                                <div class="flex justify-between text-forest-900/55"><span>{{ $it[1] }}</span><span class="text-forest-900">{{ $it[2] }}</span></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="my-3 border-t border-dashed border-forest-900/25"></div>
                    <div class="flex justify-between font-bold text-[13px]"><span>TOTAL</span><span>Rp 16.000</span></div>
                    <div class="flex justify-between text-forest-900/55 mt-1"><span>Tunai</span><span>20.000</span></div>
                    <div class="flex justify-between text-forest-900/55"><span>Kembali</span><span>4.000</span></div>
                    <div class="mt-4 text-center text-forest-900/50">{{ $isFnb ? 'Terima kasih, selamat menikmati!' : 'Terima kasih sudah belanja!' }}</div>
                </div>
                {{-- Sobekan bawah struk --}}
                <div class="h-3 bg-white [mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [mask-size:12px_12px] [mask-repeat:repeat-x] [-webkit-mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [-webkit-mask-size:12px_12px] [-webkit-mask-repeat:repeat-x]"></div>
            </div>

            {{-- Ringkasan sesuai langkah --}}
            <div class="hidden xl:block flex-1 min-w-0 pt-6 space-y-3">
                @if($step !== 3)
                    @foreach([
                        ['Nama '.mb_strtolower($storeTerm), 'Tampil di struk & aplikasi.', trim($name) !== ''],
                        ['Nomor HP', 'Untuk dihubungi pelanggan.', trim($phone) !== ''],
                        ['Alamat', 'Muncul di bawah nama '.mb_strtolower($storeTerm).'.', trim($address) !== ''],
                    ] as $c)
                        <div class="flex items-start gap-3 rounded-2xl p-3.5 border transition-colors {{ $c[2] ? 'bg-white/10 border-white/15' : 'border-white/10' }}">
                            <span class="mt-0.5 w-5 h-5 shrink-0 rounded-full flex items-center justify-center transition-colors {{ $c[2] ? 'bg-zest text-forest-900' : 'border border-white/25' }}">
                                @if($c[2])
                                    <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                @endif
                            </span>
                            <span>
                                <span class="block text-[14px] font-semibold">{{ $c[0] }}</span>
                                <span class="block text-[12px] text-white/50">{{ $c[1] }}</span>
                            </span>
                        </div>
                    @endforeach
                @else
                    <div class="rounded-2xl bg-zest text-forest-900 p-5">
                        <div class="text-[12px] font-semibold text-forest-900/60">Paket dipilih</div>
                        <div class="mt-1 text-[22px] font-extrabold leading-tight">{{ $selected['name'] }}</div>
                        <div class="text-[14px] font-semibold">{{ $selected['price'] }} <span class="font-normal text-forest-900/60">/ {{ $selected['period'] }}</span></div>
                    </div>
                    <div class="rounded-2xl bg-white/5 border border-white/10 p-5 text-[13px] text-white/70 leading-relaxed">
                        @if($plan === 'trial')
                            Trial berakhir <span class="font-semibold text-white">{{ now()->addDays(\App\Support\PlanLimits::trialDays())->translatedFormat('j F Y') }}</span>. Setelah itu, pilih paket berbayar kapan saja.
                        @else
                            Setelah {{ mb_strtolower($storeTerm) }} dibuat, Anda lanjut ke pembayaran. Paket aktif 30 hari sejak pembayaran terkonfirmasi. Sampai saat itu {{ mb_strtolower($storeTerm) }} tetap bisa dipakai dengan trial.
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </x-slot:aside>
</x-layouts.auth>

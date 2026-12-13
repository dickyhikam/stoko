<?php

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BranchService;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.guest')]
#[Title('Usaha Baru')]
class extends Component
{
    // 1 = jenis usaha, 2 = identitas, 3 = isi awal & ringkasan, 4 = selesai
    public int $step = 1;
    public string $businessType = '';
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public ?float $latitude = null;
    public ?float $longitude = null;
    /** empty | copy:{tenant_id} */
    public string $starter = 'empty';
    public ?array $created = null;

    public function mount(): void
    {
        $this->authorizeOwner();
    }

    /** Hanya owner dengan paket multi outlet (dicek juga di aksi, bukan hanya mount). */
    protected function authorizeOwner(): void
    {
        $tenant = TenantContext::current();
        abort_unless($tenant && PlanLimits::can($tenant, 'multi_outlet'), 403, 'Tambah usaha tersedia di paket dengan fitur multi outlet.');
        abort_unless(TenantContext::role() === 'owner', 403, 'Hanya pemilik toko yang dapat menambah usaha.');
    }

    public function chooseType(string $type): void
    {
        $this->businessType = $type;
        $this->validateOnly('businessType', ['businessType' => ['required', Rule::in(BusinessType::keys())]]);
        $this->starter = 'empty';
        $this->step = 2;
    }

    public function next(): void
    {
        $this->validate([
            'name'      => ['required', 'string', 'min:2', 'max:80'],
            'phone'     => ['nullable', 'string', 'max:30'],
            'address'   => ['nullable', 'string', 'max:200'],
        ], [], ['name' => 'Nama usaha']);
        $this->step = 3;
    }

    public function back(): void
    {
        $this->step = max(1, $this->step - 1);
    }

    /** Usaha milik owner ini yang jenisnya sama: katalognya boleh disalin ke usaha baru. */
    protected function copySources()
    {
        return Tenant::where('owner_user_id', Auth::id())->whereNull('parent_id')
            ->where('business_type', $this->businessType ?: '-')->orderBy('id')->get(['id', 'name'])
            ->each(fn ($t) => $t->setAttribute('items', Product::withoutGlobalScopes()->where('tenant_id', $t->id)->where('is_active', true)->count()))
            ->filter(fn ($t) => $t->items > 0)->values();
    }

    public function save(): void
    {
        $this->authorizeOwner();

        $sources = $this->copySources();
        $data = $this->validate([
            'businessType' => ['required', Rule::in(BusinessType::keys())],
            'name'         => ['required', 'string', 'min:2', 'max:80'],
            'phone'        => ['nullable', 'string', 'max:30'],
            'address'      => ['nullable', 'string', 'max:200'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180'],
            // Sumber salinan hanya usaha sendiri yang jenisnya sama (dicek ulang di server)
            'starter'      => ['required', Rule::in(['empty', ...$sources->map(fn ($t) => 'copy:'.$t->id)])],
        ], ['businessType.required' => 'Pilih jenis usaha dulu.'], ['name' => 'Nama usaha', 'starter' => 'Isi awal']);

        $copyFrom = str_starts_with($data['starter'], 'copy:') ? Tenant::find((int) substr($data['starter'], 5)) : null;

        /** @var User $user */
        $user = Auth::user();
        $from = TenantContext::current();
        $tenant = app(BranchService::class)->createBusiness($user, $from, [
            'business_type' => $data['businessType'],
        ] + $data, $copyFrom);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        $this->created = [
            'name'  => $tenant->name,
            'fnb'   => $tenant->business_type === BusinessType::FNB,
            'items' => Product::withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(),
            'until' => $tenant->subscription_ends_at?->translatedFormat('j F Y') ?? $tenant->trial_ends_at?->translatedFormat('j F Y'),
            'from'  => $from->name,
        ];
        $this->step = 4;
        $this->dispatch('toast', message: $tenant->name.' siap dibuka');
    }

    public function with(): array
    {
        $current = TenantContext::current();
        $businesses = Tenant::where('owner_user_id', Auth::id())->whereNull('parent_id')->withCount('branches')->orderBy('id')->get()
            ->map(fn ($t) => ['name' => $t->name, 'fnb' => BusinessType::isFnb($t), 'branches' => $t->branches_count]);

        return [
            'current'    => $current,
            'businesses' => $this->created ? $businesses->slice(0, -1)->values() : $businesses,
            'sources'    => $this->step >= 3 ? $this->copySources() : collect(),
            'until'      => $current->subscription_ends_at ?? $current->trial_ends_at,
        ];
    }
};
?>

@php
    $isFnb = $businessType === \App\Support\BusinessType::FNB;
    $typeLabel = $businessType ? \App\Support\BusinessType::label($businessType) : '';
    $term = $isFnb ? 'Menu' : 'Barang';
    $arrow = '<path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>';
@endphp

<x-layouts.auth>
    <x-slot:topAction>
        @if($step < 4)
            <a href="{{ route('dashboard') }}" wire:navigate
               class="h-10 pl-1.5 pr-4 rounded-full border border-forest-900/10 bg-white/70 hover:bg-white text-[13px] font-medium text-forest-900/70 hover:text-forest-900 flex items-center gap-2 transition">
                <span class="w-7 h-7 rounded-full bg-forest-900 text-zest flex items-center justify-center text-[11px] font-extrabold">{{ mb_strtoupper(mb_substr($current->name, 0, 1)) }}</span>
                <span class="sm:hidden font-semibold">Batal</span>
                <span class="hidden sm:inline whitespace-nowrap">Batal, kembali ke <span class="font-semibold">{{ \Illuminate\Support\Str::limit($current->name, 22) }}</span></span>
            </a>
        @endif
    </x-slot:topAction>

    @if($step < 4)
        <x-ui.step-progress :current="$step" :labels="['Jenis usaha', 'Identitas', 'Isi awal']" class="auth-anim" />
    @endif

    {{-- ===== 1. JENIS USAHA ===== --}}
    @if($step === 1)
        <div wire:key="biz-type">
            <div class="auth-anim auth-anim-1 mt-8">
                <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-zest-soft text-forest-800 text-[12px] font-semibold">
                    <x-icon name="sparkles" class="w-3.5 h-3.5" /> Usaha ke-{{ count($businesses) + 1 }}
                </span>
                <h1 class="mt-4 text-[32px] sm:text-[36px] leading-[1.08] font-bold tracking-[-0.025em]">Buka usaha baru</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Usaha terpisah dengan barang/menu, kasir, dan laporan sendiri. Mau buka cabang {{ $current->name }}? Pakai <a href="{{ route('outlets.create') }}" wire:navigate class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-2">Tambah cabang</a>.</p>
            </div>

            <div class="mt-7 space-y-3">
                @foreach(array_keys(\App\Support\BusinessType::all()) as $i => $key)
                    <x-ui.business-type-card :type="$key" :on="$businessType === $key" wire:click="chooseType('{{ $key }}')"
                                             class="auth-anim auth-anim-{{ $i + 2 }}" />
                @endforeach
                @error('businessType') <span data-error="businessType" class="text-rose-600 text-[13px] block">{{ $message }}</span> @enderror
            </div>
        </div>
    @endif

    {{-- ===== 2. IDENTITAS ===== --}}
    @if($step === 2)
        <div wire:key="biz-identity">
            <button type="button" wire:click="back"
                    class="auth-anim mt-6 inline-flex items-center gap-2 h-8 pl-1 pr-3 rounded-full bg-white border border-forest-900/10 text-[12px] font-semibold text-forest-900/70 hover:text-forest-900 transition">
                <span class="w-6 h-6 rounded-full flex items-center justify-center {{ $isFnb ? 'bg-amber-100 text-amber-800' : 'bg-zest-soft text-forest-800' }}"><x-icon :name="$isFnb ? 'soup' : 'store'" class="w-3.5 h-3.5" /></span>
                {{ $typeLabel }} · ganti
            </button>
            <div class="auth-anim auth-anim-1 mt-5">
                <h1 class="text-[32px] sm:text-[36px] leading-[1.08] font-bold tracking-[-0.025em]">Kenalkan {{ $isFnb ? 'warung' : 'toko' }} barunya</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Nama tampil di rail usaha, struk, dan laporan. Semua bisa diubah nanti.</p>
            </div>

            {{-- Pratinjau ringkas di HP (panel kanan hanya di layar lebar) --}}
            <div class="auth-anim auth-anim-2 lg:hidden mt-6 flex items-center gap-3 rounded-[22px] bg-forest-900 text-white p-3 pr-4">
                <span class="relative w-12 h-12 shrink-0 rounded-2xl bg-zest text-forest-900 flex items-center justify-center text-[18px] font-extrabold">
                    {{ trim($name) !== '' ? mb_strtoupper(mb_substr(trim($name), 0, 1)) : '?' }}
                    @if($isFnb)<span class="absolute -bottom-0.5 -right-0.5 w-3.5 h-3.5 rounded-full bg-amber-400 ring-2 ring-forest-900"></span>@endif
                </span>
                <span class="min-w-0">
                    <span class="block font-bold truncate {{ trim($name) === '' ? 'text-white/40' : '' }}">{{ trim($name) !== '' ? $name : 'Nama usaha baru' }}</span>
                    <span class="block text-[12px] text-white/50">{{ $typeLabel }} · usaha ke-{{ count($businesses) + 1 }}</span>
                </span>
            </div>

            <div class="mt-7 space-y-5">
                <label class="auth-anim auth-anim-2 block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Nama usaha<x-ui.req /></span>
                    <div class="relative mt-1.5">
                        <x-icon :name="$isFnb ? 'soup' : 'store'" class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input type="text" wire:model.live.debounce.250ms="name" maxlength="80" autofocus
                               placeholder="{{ $isFnb ? 'Warung Seblak Bu Sri' : 'Toko Sembako Berkah' }}" class="auth-input pl-12">
                    </div>
                    @error('name') <span data-error="name" class="text-rose-600 text-[13px] mt-1.5 block">{{ $message }}</span> @enderror
                </label>

                <label class="auth-anim auth-anim-3 block">
                    <span class="flex items-center justify-between">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nomor HP usaha</span>
                        <span class="text-[12px] text-forest-900/40">opsional</span>
                    </span>
                    <div class="relative mt-1.5">
                        <x-icon name="phone" class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input type="tel" wire:model.blur="phone" inputmode="tel" maxlength="30" placeholder="0812-xxxx-xxxx" class="auth-input pl-12">
                    </div>
                </label>

                <x-ui.address-map class="auth-anim auth-anim-4" label="Alamat usaha" placeholder="Jl. Mawar No. 12" />

                <button wire:click="next" type="button"
                        class="auth-anim auth-anim-5 group tap relative w-full h-[52px] mt-1 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl shadow-forest-900/15 transition">
                    Lanjut
                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                        <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform duration-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                    </span>
                </button>
            </div>
        </div>
    @endif

    {{-- ===== 3. ISI AWAL & RINGKASAN ===== --}}
    @if($step === 3)
        <div wire:key="biz-starter">
            <div class="auth-anim auth-anim-1 mt-8">
                <h1 class="text-[32px] sm:text-[36px] leading-[1.08] font-bold tracking-[-0.025em]">Mulai dengan apa?</h1>
                <p class="mt-2 text-[15px] text-forest-900/55">Pilih isi {{ mb_strtolower($term) }} untuk <span class="font-semibold text-forest-900">{{ $name }}</span>. Stok tidak ikut disalin.</p>
            </div>

            @php
                $options = collect();
                foreach ($sources as $s) {
                    $options->push(['copy:'.$s->id, 'layers', 'Salin dari '.$s->name, $s->items.' '.mb_strtolower($term).' beserta kategori'.($isFnb ? ' & pilihan menu' : '').'.', null]);
                }
                $options->push(['empty', 'plus', 'Mulai kosong', 'Isi '.mb_strtolower($term).' sendiri, satu per satu atau impor.', null]);
            @endphp

            <div class="mt-7 space-y-2.5" role="radiogroup" aria-label="Isi awal">
                @foreach($options as $i => [$key, $icon, $title, $desc, $badge])
                    @php $on = $starter === $key; @endphp
                    <button type="button" wire:click="$set('starter', '{{ $key }}')" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}"
                            class="auth-anim auth-anim-{{ min($i + 2, 5) }} relative w-full text-left rounded-[22px] border p-4 transition-all duration-300
                                   {{ $on ? 'bg-forest-900 border-forest-900 text-white shadow-xl shadow-forest-900/20' : 'bg-white border-forest-900/10 hover:border-forest-900/30' }}">
                        @if($badge)
                            <span class="absolute -top-2.5 right-5 px-2.5 py-0.5 rounded-full bg-zest text-forest-900 text-[10px] font-bold tracking-wide">{{ strtoupper($badge) }}</span>
                        @endif
                        <span class="flex items-start gap-3.5">
                            <span class="w-11 h-11 shrink-0 rounded-2xl flex items-center justify-center {{ $on ? 'bg-zest text-forest-900' : 'bg-zest-soft text-forest-800' }}">
                                <x-icon :name="$icon" class="w-5 h-5" />
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-bold text-[15px] truncate">{{ $title }}</span>
                                <span class="block text-[12.5px] mt-0.5 {{ $on ? 'text-white/60' : 'text-forest-900/55' }}">{{ $desc }}</span>
                            </span>
                            <span class="mt-0.5 w-5 h-5 shrink-0 rounded-full border-2 flex items-center justify-center {{ $on ? 'border-zest bg-zest' : 'border-forest-900/20' }}">
                                @if($on)<span class="w-2 h-2 rounded-full bg-forest-900"></span>@endif
                            </span>
                        </span>
                    </button>
                @endforeach
                @error('starter') <span data-error="starter" class="text-rose-600 text-[13px] block">{{ $message }}</span> @enderror
            </div>

            <div class="auth-anim auth-anim-5 mt-5 flex items-start gap-3 rounded-[20px] bg-white border border-forest-900/10 p-4">
                <span class="w-9 h-9 shrink-0 rounded-xl bg-canvas text-forest-800 flex items-center justify-center"><x-icon name="calendar" class="w-[18px] h-[18px]" /></span>
                <span class="text-[12.5px] text-forest-900/60 leading-relaxed">
                    Langsung aktif, ikut masa aktif <span class="font-semibold text-forest-900">{{ $current->name }}</span>
                    @if($until) sampai <span class="font-semibold text-forest-900">{{ $until->translatedFormat('j F Y') }}</span>@endif.
                    Setelah itu berlangganan sendiri.
                </span>
            </div>

            <div class="auth-anim auth-anim-6 mt-6 flex gap-2">
                <button wire:click="back" type="button" aria-label="Kembali"
                        class="tap w-[52px] h-[52px] shrink-0 rounded-full border border-forest-900/15 bg-white hover:border-forest-900/30 text-forest-900 flex items-center justify-center transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M19 12H5M11 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
                <button wire:click="save" type="button" wire:loading.attr="disabled" wire:target="save"
                        class="group tap relative flex-1 h-[52px] rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl shadow-forest-900/15 transition disabled:opacity-70">
                    <span wire:loading.remove wire:target="save">
                        Buka {{ $isFnb ? 'Warung' : 'Toko' }}
                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                            <x-icon name="check" class="w-4 h-4" stroke="2.8" />
                        </span>
                    </span>
                    <span wire:loading.flex wire:target="save" class="items-center justify-center gap-2">
                        <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                        Menyiapkan…
                    </span>
                </button>
            </div>
        </div>
    @endif

    {{-- ===== 4. SELESAI ===== --}}
    @if($step === 4 && $created)
        <div wire:key="biz-done" class="text-center">
            <div class="auth-anim relative mx-auto mt-6 w-28 h-28">
                <span class="biz-ring absolute inset-0 rounded-full bg-zest/40"></span>
                <span class="biz-ring absolute inset-0 rounded-full bg-zest/30" style="animation-delay: .6s"></span>
                <span class="biz-pop relative w-28 h-28 rounded-full bg-forest-900 text-zest flex items-center justify-center text-[40px] font-extrabold shadow-2xl shadow-forest-900/30">
                    {{ mb_strtoupper(mb_substr($created['name'], 0, 1)) }}
                    <span class="absolute -bottom-1 -right-1 w-10 h-10 rounded-full bg-zest text-forest-900 ring-4 ring-canvas flex items-center justify-center">
                        <x-icon name="check" class="w-5 h-5" stroke="3" />
                    </span>
                </span>
            </div>
            <h1 class="auth-anim auth-anim-2 mt-7 text-[30px] sm:text-[34px] leading-[1.1] font-bold tracking-[-0.025em] break-words">{{ $created['name'] }} siap dibuka</h1>
            <p class="auth-anim auth-anim-3 mt-2 text-[14.5px] text-forest-900/55">
                {{ $created['items'] ? $created['items'].' '.($created['fnb'] ? 'menu' : 'barang').' sudah masuk.' : 'Belum ada '.($created['fnb'] ? 'menu' : 'barang').', mulai dari langkah pertama di bawah.' }}
                @if($created['until']) Aktif sampai {{ $created['until'] }}.@endif
            </p>

            <div class="auth-anim auth-anim-4 mt-7 text-left rounded-[24px] bg-white border border-forest-900/10 divide-y divide-forest-900/5">
                @foreach(array_filter([
                    $created['fnb']
                        ? [route('products'), 'soup', $created['items'] ? 'Sesuaikan menu & harga' : 'Tambah menu pertama', 'Ubah nama, harga, dan foto menu']
                        : [route('products'), 'package', $created['items'] ? 'Isi stok barang' : 'Tambah barang pertama', 'Scan barcode atau impor dari Excel'],
                    $created['fnb'] ? [route('menu.options'), 'layers', 'Atur level & topping', 'Pilihan yang ditanyakan kasir'] : null,
                    [route('more.users'), 'users', 'Ajak karyawan', 'Kasir dari usaha lain bisa langsung ditambahkan'],
                    [route('more.settings'), 'receipt', 'Struk & QRIS', 'Catatan kaki struk dan gambar QRIS'],
                ]) as [$href, $icon, $title, $desc])
                    <a href="{{ $href }}" wire:navigate class="group flex items-center gap-3.5 p-4 hover:bg-canvas/60 first:rounded-t-[24px] last:rounded-b-[24px] transition">
                        <span class="w-10 h-10 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon :name="$icon" class="w-5 h-5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[14px] font-semibold">{{ $title }}</span>
                            <span class="block text-[12px] text-forest-900/50">{{ $desc }}</span>
                        </span>
                        <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/30 group-hover:translate-x-0.5 transition" />
                    </a>
                @endforeach
            </div>

            <a href="{{ route('dashboard') }}" wire:navigate
               class="auth-anim auth-anim-5 group tap relative mt-6 w-full h-[52px] rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl shadow-forest-900/15 transition flex items-center justify-center">
                Masuk ke {{ $created['name'] }}
                <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">{!! $arrow !!}</svg>
                </span>
            </a>
        </div>

        <style>
            @keyframes bizPop { 0% { transform: scale(.4); opacity: 0; } 70% { transform: scale(1.08); opacity: 1; } 100% { transform: scale(1); } }
            @keyframes bizRing { 0% { transform: scale(1); opacity: .9; } 100% { transform: scale(1.9); opacity: 0; } }
            .biz-pop { animation: bizPop .7s cubic-bezier(.34,1.56,.64,1) both; }
            .biz-ring { animation: bizRing 1.8s cubic-bezier(.22,1,.36,1) infinite; }
            @media (prefers-reduced-motion: reduce) { .biz-pop, .biz-ring { animation: none; } .biz-ring { display: none; } }
        </style>
    @endif

    {{-- ===== PANEL KANAN ===== --}}
    <x-slot:aside>
        <div class="auth-anim auth-anim-2">
            <span class="inline-flex items-center gap-2 text-[12px] font-medium text-zest bg-zest/10 border border-zest/25 px-3.5 py-1.5 rounded-full">
                <span class="relative flex h-2 w-2">
                    <span class="absolute inline-flex h-full w-full rounded-full bg-zest opacity-70 animate-ping"></span>
                    <span class="relative inline-flex rounded-full h-2 w-2 bg-zest"></span>
                </span>
                {{ $step === 4 ? 'Sudah di rail usaha' : 'Pratinjau langsung' }}
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-6 text-[40px] xl:text-[48px] font-bold leading-[1.05] tracking-[-0.025em]">
            @if($step === 1)
                Satu akun,<br><span class="text-zest">banyak usaha.</span>
            @elseif($step === 4)
                Pindah usaha<br><span class="text-zest">cukup satu klik.</span>
            @else
                Tampil di rail,<br><span class="text-zest">terpisah rapi.</span>
            @endif
        </h2>
        <p class="auth-anim auth-anim-3 mt-4 max-w-md text-[15px] text-white/55">
            Setiap usaha punya {{ $step > 1 ? mb_strtolower($term) : 'barang/menu' }}, kasir, laporan, dan cabangnya sendiri. Anda memantau semuanya dari satu akun.
        </p>

        <div class="auth-anim auth-anim-4 mt-10 flex items-start gap-8">
            <x-ui.business-rail-preview :businesses="$businesses"
                                        :new="$businessType ? ['name' => $created['name'] ?? $name, 'fnb' => $isFnb, 'type' => $typeLabel] : null" />

            @if($step === 3 || $step === 4)
                <div class="hidden xl:block flex-1 min-w-0 space-y-3 pt-2">
                    @foreach([
                        [$isFnb ? 'utensils' : 'barcode', $isFnb ? 'Kasir pesanan' : 'Kasir scan barcode', $isFnb ? 'Makan di sini / bungkus, level & topping' : 'Scan, stok otomatis berkurang'],
                        ['chart', 'Laporan sendiri', 'Omzet & untung tidak tercampur'],
                        ['users', 'Karyawan sendiri', 'Kasir hanya melihat usaha tempatnya bekerja'],
                    ] as [$icon, $title, $desc])
                        <div class="flex items-start gap-3 rounded-2xl p-3.5 bg-white/[.06] border border-white/10">
                            <span class="w-9 h-9 shrink-0 rounded-xl bg-zest text-forest-900 flex items-center justify-center"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                            <span>
                                <span class="block text-[14px] font-semibold">{{ $title }}</span>
                                <span class="block text-[12px] text-white/50">{{ $desc }}</span>
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </x-slot:aside>
</x-layouts.auth>

<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.guest')]
#[Title('Paket Sudah Habis')]
class extends Component
{
    public function mount(): void
    {
        // Halaman ini hanya untuk toko yang paketnya habis. Kalau dibuka manual
        // (atau dari tab lama setelah bayar) saat paket masih aktif, balik ke beranda.
        $tenant = TenantContext::current();
        if ($tenant?->isActive() && PlanLimits::hasSeat($tenant, auth()->id(), TenantContext::role())) {
            $this->redirectRoute('dashboard', navigate: true);
        }
    }

    /** Pindah ke toko lain yang masih aktif. */
    public function switchTo(int $tenantId): void
    {
        if ($route = auth()->user()->openTenant($tenantId)) {
            $this->redirectRoute($route);
        }
    }

    public function with(): array
    {
        return [
            // Toko lain yang bisa langsung dibuka akun ini
            'others' => auth()->user()->tenants()->whereKeyNot(TenantContext::id())->get()
                ->filter(function ($t) {
                    $t->lapse();

                    return $t->isActive() && PlanLimits::hasSeat($t, auth()->id(), $t->pivot->role);
                }),
            'tenant' => TenantContext::current(),
            'plans'  => PlanLimits::paidPlans(),
            // Data yang "menunggu" di toko — pengingat bahwa tidak ada yang hilang
            'stats'  => [
                'products'  => Product::count(),
                'sales'     => Sale::count(),
                'customers' => Customer::count(),
            ],
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $isTrial   = ! $tenant?->subscription_plan || $tenant->subscription_plan === 'trial';
    $endedAt   = $isTrial ? $tenant?->trial_ends_at : $tenant?->subscription_ends_at;
    $lastPlan  = \App\Support\PlanLimits::plan($tenant?->subscription_plan ?: 'trial')['name'] ?? '';
    $isOwner   = \App\Support\TenantContext::role() === 'owner';
    $firstName = explode(' ', auth()->user()->name)[0];
    $featureLabels = config('plans.features', []);
    // Toko aktif tapi karyawan ini tidak kebagian jatah (mis. toko turun ke Paket Gratis)
    $noSeat    = $tenant?->isActive();
    $suspended = $tenant?->isSuspended();
    $role      = TenantContext::role();
    $seats     = PlanLimits::limit($tenant, (string) $role);
    $item      = \App\Support\BusinessType::term('product', $tenant);
@endphp

<x-layouts.auth>
    <x-slot:topAction>
        <div class="flex items-center gap-1.5 rounded-lg border border-forest-900/10 bg-white/70 p-1">
            <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center text-[13px] font-bold">{{ mb_strtoupper(mb_substr($firstName, 0, 1)) }}</span>
            <span class="hidden xs:block text-[13px] font-medium pr-1">Halo, {{ $firstName }}</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="h-8 px-3 rounded-lg text-[12px] font-medium text-forest-900/55 hover:text-forest-900 hover:bg-forest-900/5 transition">Keluar</button>
            </form>
        </div>
    </x-slot:topAction>

    @if($noSeat || $suspended)
        <div class="auth-anim auth-anim-1">
            <span class="inline-flex items-center gap-2 text-[12px] font-semibold px-3 py-1 rounded-lg border {{ $suspended ? 'text-rose-700 bg-rose-50 border-rose-200' : 'text-amber-800 bg-amber-100 border-amber-200' }}">
                <x-icon :name="$suspended ? 'ban' : 'lock'" class="w-3.5 h-3.5" />
                {{ $suspended ? 'Toko disuspend' : 'Paket '.$lastPlan }}
            </span>
            <h1 class="mt-4 text-[30px] sm:text-[34px] leading-[1.1] font-bold tracking-[-0.025em]">
                {{ $suspended ? $tenant->name.' sedang disuspend' : 'Akun Anda belum bisa masuk ke '.$tenant->name }}
            </h1>
            <p class="mt-2 text-[15px] text-forest-900/55">
                @if($suspended)
                    Akses toko dihentikan sementara oleh tim Tosellba. Data tetap aman. Hubungi kami untuk informasi lebih lanjut.
                @else
                    @if($seats)
                        Paket {{ $lastPlan }} di {{ $tenant->name }} hanya memuat {{ $seats }} {{ $role }}, dan semuanya sudah terisi. Minta pemilik {{ array_key_exists((string) $tenant->subscription_plan, $plans) ? '' : 'naik ke '.PlanLimits::label().' atau ' }}mengurangi akun {{ $role }} yang lain.
                    @else
                        {{ $tenant->name }} memakai Paket {{ $lastPlan }}, yang tidak memuat akun {{ $role }}. Minta pemilik {{ array_key_exists((string) $tenant->subscription_plan, $plans) ? 'menghubungi tim Tosellba' : 'naik ke '.PlanLimits::label() }} supaya Anda bisa masuk lagi.
                    @endif
                @endif
            </p>
            <a href="{{ route('dashboard') }}" class="mt-6 inline-flex items-center gap-1.5 text-[13px] font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Cek lagi</a>
        </div>
    @else
    <div class="auth-anim auth-anim-1">
        <span class="inline-flex items-center gap-2 text-[12px] font-semibold text-amber-800 bg-amber-100 border border-amber-200 px-3 py-1 rounded-lg">
            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2" stroke-linecap="round"/></svg>
            {{ $isTrial ? 'Masa trial berakhir' : 'Paket '.$lastPlan.' berakhir' }}
            @if($endedAt) · {{ $endedAt->translatedFormat('j M Y') }} @endif
        </span>
        <h1 class="mt-4 text-[30px] sm:text-[34px] leading-[1.1] font-bold tracking-[-0.025em]">
            Paket {{ $tenant?->name ?? 'toko' }} sudah habis
        </h1>
        <p class="mt-2 text-[15px] text-forest-900/55">
            @if($isOwner)
                Data toko tetap aman. Pilih paket di bawah untuk lanjut jualan.
            @else
                Data toko tetap aman. Minta pemilik toko memperpanjang paket supaya Anda bisa lanjut jualan.
            @endif
        </p>
    </div>

    @if($isOwner)
        <div class="mt-7 space-y-3">
            @foreach($plans as $key => $p)
                @php
                    $popular = true; // hanya ada satu paket berbayar
                    $limits = $p['limits'] ?? [];
                    $chips = [
                        ($limits['products'] ?? null) === null ? $item.' tanpa batas' : number_format($limits['products'], 0, ',', '.').' '.mb_strtolower($item),
                        ($limits['kasir'] ?? null) === null ? 'Kasir tanpa batas' : $limits['kasir'].' kasir',
                    ];
                    foreach (($p['features'] ?? []) as $f => $on) {
                        if ($on && $f !== 'print_receipt') $chips[] = $featureLabels[$f] ?? $f;
                    }
                @endphp
                <a href="{{ route('billing.checkout', ['plan' => $key]) }}"
                   class="auth-anim auth-anim-{{ min($loop->index + 2, 5) }} group relative block rounded-2xl border p-5 transition-all duration-300
                          {{ $popular ? 'bg-forest-900 border-forest-900 text-white shadow-xl' : 'bg-white border-forest-900/10 hover:border-forest-900/30 hover:-translate-y-0.5' }}">
                    @if($popular)
                        @php $pr = \App\Support\PlanLimits::pricing($key, $tenant); @endphp
                        @if($pr['discounted'])
                            <span class="absolute -top-2.5 left-5 px-2.5 py-0.5 rounded-lg bg-zest text-forest-900 text-[10px] font-bold tracking-wide uppercase">{{ $pr['locked'] ? 'Harga Anda' : $pr['label'] }}</span>
                        @endif
                    @endif

                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="font-bold text-[17px]">Paket {{ $p['name'] }}</div>
                            <div class="mt-0.5 text-[13px] {{ $popular ? 'text-white/60' : 'text-forest-900/55' }}">{{ $p['desc'] }}</div>
                        </div>
                        <div class="text-right shrink-0">
                            <x-plan-price :plan="$key" :tenant="$tenant" :dark="$popular" size="sm" :show-label="false" />
                        </div>
                    </div>

                    <div class="mt-4 flex items-end justify-between gap-3">
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($chips as $chip)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[11px] {{ $popular ? 'bg-white/10 text-white/80' : 'bg-canvas text-forest-900/60' }}">
                                    <svg class="w-3 h-3 shrink-0 {{ $popular ? 'text-zest' : 'text-forest-700' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    {{ $chip }}
                                </span>
                            @endforeach
                        </div>
                        <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center transition-transform duration-300 group-hover:translate-x-0.5
                                     {{ $popular ? 'bg-zest text-forest-900' : 'bg-forest-900 text-zest' }}">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </div>
                </a>
            @endforeach
        </div>

        @if($plans)
            <div class="auth-anim auth-anim-6 mt-3"><livewire:billing.voucher /></div>
        @endif

        {{-- Data penjualan tidak ikut terkunci: tetap bisa diambil tanpa memperpanjang --}}
        <a href="{{ route('billing.export') }}"
           class="auth-anim auth-anim-6 mt-3 flex items-center gap-3 rounded-2xl bg-white border border-forest-900/10 p-4 hover:border-forest-900/30 transition">
            <span class="w-10 h-10 shrink-0 rounded-full bg-zest-soft text-forest-800 flex items-center justify-center">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 4v11m0 0-4-4m4 4 4-4M5 20h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span class="min-w-0">
                <span class="block font-bold text-[14px]">Unduh data penjualan</span>
                <span class="block text-[12px] text-forest-900/55">Excel 12 bulan terakhir. Data tetap milik Anda, tanpa harus memperpanjang.</span>
            </span>
        </a>

        <p class="auth-anim auth-anim-6 mt-6 text-center text-[12px] text-forest-900/45">
            Paket aktif 30 hari sejak pembayaran terkonfirmasi.
            <a href="{{ route('support', ['dari' => '/paket-habis']) }}" class="font-semibold text-forest-900/70 underline decoration-zest decoration-2 underline-offset-4 hover:text-forest-900">Ada masalah? Laporkan</a> ·
            <a href="{{ route('billing.history') }}" class="font-semibold text-forest-900/70 underline decoration-zest decoration-2 underline-offset-4 hover:text-forest-900">Riwayat pembayaran</a>
        </p>
    @else
        <div class="auth-anim auth-anim-2 mt-7 rounded-2xl bg-white border border-forest-900/10 p-5 flex items-start gap-4">
            <span class="w-11 h-11 shrink-0 rounded-full bg-zest-soft text-forest-800 flex items-center justify-center">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="8" r="3.2"/><path d="M4 21c0-4 3.5-6 8-6s8 2 8 6"/></svg>
            </span>
            <div>
                <div class="font-bold text-[15px]">Hanya pemilik toko yang bisa membayar</div>
                <p class="mt-1 text-[13px] text-forest-900/55 leading-relaxed">
                    Setelah paket diperpanjang, muat ulang halaman ini dan Anda bisa langsung masuk lagi.
                </p>
                <a href="{{ route('dashboard') }}" class="mt-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">
                    Cek lagi
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M4 12a8 8 0 0 1 14-5.3M20 12a8 8 0 0 1-14 5.3M18 3v4h-4M6 21v-4h4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </a>
            </div>
        </div>
    @endif

    @endif

    @if($others->isNotEmpty())
        <div class="auth-anim auth-anim-6 mt-6 rounded-2xl bg-white border border-forest-900/10 p-2">
            <div class="px-3 pt-2 pb-1 text-[13px] font-semibold text-forest-900/55">Buka toko Anda yang lain</div>
            @foreach($others as $t)
                <button type="button" wire:key="other-{{ $t->id }}" wire:click="switchTo({{ $t->id }})" wire:loading.attr="disabled"
                        class="tap w-full flex items-center gap-3 rounded-2xl px-3 py-2.5 text-left hover:bg-canvas transition">
                    <span class="w-10 h-10 shrink-0 rounded-xl bg-zest-soft text-forest-800 flex items-center justify-center font-bold">{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}</span>
                    <span class="min-w-0 flex-1 font-semibold text-[14px] truncate">{{ $t->name }}</span>
                    <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/35" />
                </button>
            @endforeach
        </div>
    @endif

    {{-- ===== Panel kanan ===== --}}
    <x-slot:aside>
        <div class="auth-anim auth-anim-2 relative w-24 h-24">
            <span class="absolute inset-0 rounded-2xl bg-zest/20 rotate-6"></span>
            <span class="relative w-24 h-24 rounded-2xl bg-zest text-forest-900 flex items-center justify-center shadow-2xl">
                <svg class="w-11 h-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round">
                    <path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9"/><path d="M10 20v-5h4v5"/>
                </svg>
            </span>
        </div>

        <h2 class="auth-anim auth-anim-3 mt-10 text-[40px] xl:text-[48px] font-bold leading-[1.05] tracking-[-0.025em]">
            Toko Anda<br><span class="text-zest">tinggal satu langkah lagi.</span>
        </h2>
        <p class="auth-anim auth-anim-4 mt-5 text-white/65 text-[17px] leading-relaxed max-w-md">
            Semua data tersimpan utuh dan siap dipakai lagi begitu paket aktif.
        </p>

        <div class="auth-anim auth-anim-5 mt-10 grid grid-cols-3 gap-3 max-w-md">
            @foreach([
                [number_format($stats['products'], 0, ',', '.'), $item],
                [number_format($stats['sales'], 0, ',', '.'), 'Transaksi'],
                [number_format($stats['customers'], 0, ',', '.'), 'Pelanggan'],
            ] as $s)
                <div class="rounded-2xl bg-white/5 border border-white/10 p-4">
                    <div class="text-[26px] font-extrabold tracking-tight leading-none">{{ $s[0] }}</div>
                    <div class="mt-1.5 text-[12px] text-white/55">{{ $s[1] }}</div>
                </div>
            @endforeach
        </div>

        <ul class="auth-anim auth-anim-6 mt-8 max-w-md space-y-3">
            @foreach([
                'Data '.mb_strtolower($item).', stok & laporan tidak dihapus',
                'Aktif lagi otomatis setelah pembayaran terkonfirmasi',
                'Bisa ganti paket kapan saja',
            ] as $item)
                <li class="flex items-center gap-3 text-[14px] text-white/80">
                    <span class="w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    {{ $item }}
                </li>
            @endforeach
        </ul>
    </x-slot:aside>
</x-layouts.auth>

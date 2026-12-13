@props(['title' => null, 'wide' => false])

{{-- Kerangka mode kasir: rail menu gelap di kiri (desktop/tablet) atau nav bawah (HP), tanpa sidebar & info paket.
     Dipilih otomatis oleh layouts.app saat CashierMode::active(). --}}
@use('App\Models\Sale')
@use('App\Support\BusinessType')
@use('App\Support\CashierMode')
@php
    $tenant = $currentTenant ?? null;
    $role = $currentRole ?? null;
    $user = auth()->user();
    $roleLabel = ['owner' => 'Owner', 'admin' => 'Admin Toko', 'kasir' => 'Kasir'][$role] ?? '';
    $isFnb = BusinessType::isFnb($tenant);
    $shiftOpen = $user && app(\App\Services\ShiftService::class)->current($user) !== null;

    $items = array_values(array_filter([
        ['route' => CashierMode::sellRoute(), 'label' => $isFnb ? 'Kasir' : 'Jual', 'icon' => 'cart', 'active' => ['pos', 'fnb.cashier', 'sales.detail']],
        BusinessType::allows('tables')
            ? ['route' => 'fnb.tables', 'label' => 'Meja', 'icon' => 'utensils', 'active' => ['fnb.tables'], 'badge' => Sale::open()->count() ?: null]
            : null,
        BusinessType::allows('order_board')
            ? ['route' => 'fnb.orders', 'label' => 'Pesanan', 'icon' => 'flame', 'active' => ['fnb.orders'],
               'badge' => Sale::where('source', 'self_order')->where('fulfillment_status', 'waiting')->where('status', '!=', 'void')->whereDate('created_at', today())->count() ?: null]
            : null,
        ['route' => 'shifts', 'label' => 'Shift', 'icon' => 'wallet', 'active' => ['shifts'], 'dot' => $shiftOpen],
    ]));
    $current = request()->route()?->getName();
    $isActive = fn (array $it) => in_array($current, $it['active'], true);

    $content = $wide ? 'max-w-md sm:max-w-none' : 'max-w-md lg:max-w-4xl';
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@endpush

<x-layouts.base :title="$title">
    {{-- --pos-*: posisi panel pesanan yang menempel di halaman jual (tanpa top bar, jadi lebih tinggi dari layout biasa) --}}
    <div x-data="{ account: false }" @keydown.escape.window="account = false"
         data-cashier-mode
         style="--pos-top: 1.25rem; --pos-max: calc(100vh - 3.5rem)"
         class="min-h-screen bg-canvas font-display text-forest-900 lg:flex lg:p-3">

        <div class="relative lg:flex-1 lg:min-w-0 lg:flex lg:rounded-[26px] lg:bg-forest-950 lg:p-2 lg:min-h-[calc(100vh-1.5rem)]">
            <div class="hidden lg:block pointer-events-none absolute inset-0 rounded-[26px] overflow-hidden">
                <div class="absolute -top-32 -left-24 w-80 h-80 rounded-full bg-zest/10 blur-3xl"></div>
                <div class="absolute bottom-10 -left-24 w-72 h-72 rounded-full bg-forest-600/30 blur-3xl"></div>
            </div>

            {{-- ===== Rail (tablet landscape & desktop) ===== --}}
            <nav aria-label="Menu kasir"
                 class="hidden lg:flex relative z-10 w-[72px] shrink-0 flex-col items-center sticky top-5 h-[calc(100vh-2.5rem)] py-2 text-white">
                <a href="{{ route(CashierMode::sellRoute()) }}" wire:navigate aria-label="{{ $tenant?->name }}" title="{{ $tenant?->name }}"
                   class="w-10 h-10 rounded-full bg-zest text-forest-900 flex items-center justify-center shadow-lg shadow-zest/20">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
                </a>

                <ul class="mt-5 w-full px-2 space-y-1">
                    @foreach($items as $it)
                        <li>
                            <a href="{{ route($it['route']) }}" wire:navigate @if($isActive($it)) aria-current="page" @endif
                               class="tap relative flex flex-col items-center gap-1 py-2 rounded-2xl text-[11px] font-semibold transition
                                      {{ $isActive($it) ? 'bg-zest text-forest-900 shadow-lg shadow-zest/20' : 'text-white/60 hover:text-white hover:bg-white/5' }}">
                                <x-icon :name="$it['icon']" class="w-5 h-5" />
                                {{ $it['label'] }}
                                @if(! empty($it['badge']))
                                    <span class="absolute top-1 right-1.5 min-w-5 h-5 px-1 rounded-full bg-amber-400 text-forest-900 text-[10px] font-bold flex items-center justify-center">{{ $it['badge'] }}</span>
                                @elseif(! empty($it['dot']))
                                    <span class="absolute top-1.5 right-3.5 w-2 h-2 rounded-full bg-emerald-400 ring-2 ring-forest-950" title="Shift sedang buka"></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>

                {{-- Owner/admin: jalan keluar yang kelihatan, bukan hanya di panel Akun --}}
                @if(CashierMode::canToggle())
                    <form method="post" action="{{ route('cashier-mode') }}" class="mt-auto w-full px-2">@csrf
                        <button type="submit" title="Kembali ke tampilan lengkap"
                                class="tap w-full flex flex-col items-center gap-1 py-2 rounded-2xl text-[10px] leading-tight text-center font-semibold text-white/60 hover:text-white hover:bg-white/5 transition">
                            <x-icon name="dashboard" class="w-5 h-5" />
                            Keluar<br>mode kasir
                        </button>
                    </form>
                @endif
                <button type="button" @click="account = ! account" :aria-expanded="account" aria-label="Akun"
                        class="tap {{ CashierMode::canToggle() ? 'mt-1' : 'mt-auto' }} flex flex-col items-center gap-1 py-2 text-[11px] font-semibold text-white/60 hover:text-white">
                    <span class="w-9 h-9 rounded-full bg-white/10 ring-1 ring-white/15 text-zest font-bold text-sm flex items-center justify-center">{{ mb_strtoupper(mb_substr($user?->name ?? 'A', 0, 1)) }}</span>
                    Akun
                </button>
            </nav>

            <div class="relative flex-1 min-w-0 flex flex-col">
                {{-- Header HP --}}
                <header class="lg:hidden sticky top-0 z-30 bg-canvas/90 backdrop-blur border-b border-forest-900/5">
                    <div class="{{ $wide ? 'max-w-md sm:max-w-none sm:px-6' : 'max-w-md' }} mx-auto px-4 h-16 flex items-center gap-3">
                        <span class="w-10 h-10 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z"/><path d="M3 7.5 12 12l9-4.5M12 12v9"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="text-[15px] font-bold truncate leading-tight">{{ $tenant?->name ?? 'Toko Saya' }}</div>
                            <div class="text-[11px] text-forest-900/50 truncate">{{ $user?->name }} · {{ $roleLabel }}</div>
                        </div>
                        @if($shiftOpen)
                            <span class="h-8 px-2.5 rounded-full bg-zest-soft text-forest-800 text-[11px] font-bold flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Shift buka
                            </span>
                        @endif
                        @if(CashierMode::canToggle())
                            <form method="post" action="{{ route('cashier-mode') }}" class="shrink-0">@csrf
                                <button type="submit" class="tap h-8 px-2.5 rounded-full bg-forest-900 text-white text-[11px] font-bold flex items-center gap-1.5">
                                    <x-icon name="dashboard" class="w-3.5 h-3.5 text-zest" /> Keluar mode kasir
                                </button>
                            </form>
                        @endif
                    </div>
                </header>

                {{-- Panel utama --}}
                <div class="flex-1 flex flex-col lg:relative lg:z-10 lg:rounded-[22px] lg:bg-white lg:shadow-[0_10px_40px_-12px_rgba(0,0,0,0.45)]">
                    <main class="flex-1 w-full px-4 lg:px-6 pt-4 lg:pt-5 pb-28 lg:pb-6">
                        <div class="{{ $content }} mx-auto">
                            @include('partials.announcement')
                            {{ $slot }}
                        </div>
                    </main>
                </div>
            </div>
        </div>

        {{-- ===== Nav bawah (HP); tinggi sama dengan nav biasa supaya bar keranjang tetap pas di atasnya ===== --}}
        <nav aria-label="Menu kasir" class="lg:hidden fixed bottom-0 inset-x-0 z-30 px-3 pb-safe">
            <div class="max-w-md mx-auto rounded-[26px] bg-forest-900 shadow-2xl shadow-forest-900/30 border border-white/5">
                <ul class="grid h-16 {{ [3 => 'grid-cols-3', 4 => 'grid-cols-4', 5 => 'grid-cols-5'][count($items) + 1] ?? 'grid-cols-5' }}">
                    @foreach($items as $it)
                        <li class="flex items-stretch">
                            <a href="{{ route($it['route']) }}" wire:navigate @if($isActive($it)) aria-current="page" @endif
                               class="tap relative flex-1 flex flex-col items-center justify-center gap-0.5 {{ $isActive($it) ? 'text-zest' : 'text-white/55' }}">
                                <x-icon :name="$it['icon']" class="w-6 h-6" />
                                <span class="text-[11px] font-medium">{{ $it['label'] }}</span>
                                @if(! empty($it['badge']))
                                    <span class="absolute top-1.5 left-1/2 ml-2 min-w-5 h-5 px-1 rounded-full bg-amber-400 text-forest-900 text-[10px] font-bold flex items-center justify-center">{{ $it['badge'] }}</span>
                                @elseif(! empty($it['dot']))
                                    <span class="absolute top-2.5 left-1/2 ml-2.5 w-2 h-2 rounded-full bg-emerald-400 ring-2 ring-forest-900"></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                    <li class="flex items-stretch">
                        <button type="button" @click="account = ! account" :aria-expanded="account"
                                class="tap flex-1 flex flex-col items-center justify-center gap-0.5" :class="account ? 'text-zest' : 'text-white/55'">
                            <x-icon name="users" class="w-6 h-6" />
                            <span class="text-[11px] font-medium">Akun</span>
                        </button>
                    </li>
                </ul>
            </div>
        </nav>

        {{-- ===== Panel akun: di atas nav bawah (HP), di samping rail (desktop) ===== --}}
        <div x-show="account" x-cloak @click="account = false" class="fixed inset-0 z-40"></div>
        <div x-show="account" x-cloak
             x-transition:enter="transition ease-out-soft duration-200"
             x-transition:enter-start="opacity-0 translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed z-50 inset-x-3 bottom-[5.5rem] lg:inset-x-auto lg:left-[96px] lg:bottom-6 lg:w-72 max-w-md mx-auto lg:mx-0 rounded-[22px] bg-white border border-forest-900/5 shadow-2xl shadow-forest-950/20 p-2">
            <div class="px-3 pt-2 pb-3 flex items-center gap-3">
                <span class="w-10 h-10 shrink-0 rounded-full bg-zest text-forest-900 font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($user?->name ?? 'A', 0, 1)) }}</span>
                <div class="min-w-0">
                    <div class="text-[14px] font-semibold truncate">{{ $user?->name }}</div>
                    <div class="text-[12px] text-forest-900/50 truncate">{{ $user?->email }}</div>
                </div>
            </div>
            @if($user && $user->tenants()->count() > 1)
                {{-- Kasir yang bertugas di beberapa toko: pindah dari sini (mode kasir tidak punya rail toko) --}}
                <livewire:layout.tenant-switcher variant="panel" />
            @else
                <div class="mx-1 mb-1 rounded-xl bg-canvas px-3 py-2.5 flex items-center justify-between gap-2">
                    <span class="text-[13px] font-semibold truncate">{{ $tenant?->name }}</span>
                    <span class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-forest-900 text-zest">{{ $roleLabel }}</span>
                </div>
            @endif
            @if(CashierMode::canToggle())
                <form method="post" action="{{ route('cashier-mode') }}">@csrf
                    <button type="submit" class="w-full flex items-center gap-2.5 px-3 h-11 rounded-xl text-[14px] font-medium hover:bg-canvas transition">
                        <x-icon name="dashboard" class="w-[18px] h-[18px] text-forest-900/60" /> Keluar mode kasir
                    </button>
                </form>
            @endif
            @php $unseenSupport = $user && $tenant ? \App\Models\SupportTicket::unseenFor($user, $tenant) : 0; @endphp
            <a href="{{ route('guide') }}" wire:navigate class="w-full flex items-center gap-2.5 px-3 h-11 rounded-xl text-[14px] font-medium hover:bg-canvas transition">
                <x-icon name="compass" class="w-[18px] h-[18px] text-forest-900/60" /> <span class="flex-1">Panduan</span>
            </a>
            <a href="{{ route('whats-new') }}" wire:navigate class="w-full flex items-center gap-2.5 px-3 h-11 rounded-xl text-[14px] font-medium hover:bg-canvas transition">
                <x-icon name="sparkles" class="w-[18px] h-[18px] text-forest-900/60" /> <span class="flex-1">Yang baru</span>
                @if(\App\Support\WhatsNew::hasUnseen($user))<span class="w-2.5 h-2.5 rounded-full bg-zest ring-2 ring-white"></span>@endif
            </a>
            <a href="{{ route('support', ['dari' => '/'.request()->path()]) }}" wire:navigate class="w-full flex items-center gap-2.5 px-3 h-11 rounded-xl text-[14px] font-medium hover:bg-canvas transition">
                <x-icon name="help" class="w-[18px] h-[18px] text-forest-900/60" /> <span class="flex-1">Bantuan &amp; laporkan masalah</span>
                @if($unseenSupport)<span class="min-w-5 h-5 px-1.5 rounded-full bg-zest text-forest-900 text-[11px] font-bold flex items-center justify-center">{{ $unseenSupport }}</span>@endif
            </a>
            <form method="post" action="{{ route('logout') }}">@csrf
                <button type="submit" class="w-full flex items-center gap-2.5 px-3 h-11 rounded-xl text-[14px] font-medium text-rose-600 hover:bg-rose-50 transition">
                    <x-icon name="logout" class="w-[18px] h-[18px]" /> Keluar akun
                </button>
            </form>
        </div>
    </div>
</x-layouts.base>

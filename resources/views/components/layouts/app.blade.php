@props(['title' => null, 'subtitle' => null, 'wide' => false])

{{-- Mode kasir (akun kasir, atau owner/admin yang menyalakannya): kerangka khusus transaksi --}}
@if(\App\Support\CashierMode::active())
    <x-layouts.cashier :title="$title" :wide="$wide">{{ $slot }}</x-layouts.cashier>
@else
@php
    $tenant = $currentTenant ?? null;
    $role = $currentRole ?? null;
    $user = auth()->user();
    $isOwner = $role === 'owner';
    $isFnb = \App\Support\BusinessType::isFnb($tenant);
    $roleLabel = \App\Models\TenantUser::ROLE_LABELS[$role] ?? '';

    $trialDays = $tenant?->isOnTrial() ? $tenant->trialDaysLeft() : null;
    $trialPct = $trialDays !== null ? max(4, min(100, (int) round($trialDays / max(1, \App\Support\PlanLimits::trialDays()) * 100))) : 0;
    $plan = $tenant ? \App\Support\PlanLimits::plan($tenant->subscription_plan ?: 'trial') : null;
    // Paket berbayar yang mau habis (≤ 7 hari): kartu sidebar berubah jadi ajakan perpanjang
    $subDays = $tenant?->subscriptionDaysLeft();
    $renewSoon = $subDays !== null && $subDays <= 7;

    $canAddOutlet = $isOwner && $tenant && \App\Support\PlanLimits::can($tenant, 'multi_outlet');
    $tenantCount = $user ? $user->tenants()->count() : 0;

    // Grup usaha: pusat + cabang (yang bisa dibuka akun ini)
    $root = $tenant ? ($tenant->isBranch() ? $tenant->parent : $tenant) : null;
    $branches = $root ? $user->tenants()->where('parent_id', $root->id)->orderBy('tenants.id')->get() : collect();
    $groupSize = $root ? 1 + $branches->count() : 0;
    $sellRoute = \App\Support\BusinessType::allows('fnb_cashier') ? 'fnb.cashier' : 'pos';

    // Pemakaian kuota barang/menu (seperti indikator penyimpanan)
    $productLimit = $tenant ? \App\Support\PlanLimits::limit($tenant, 'products') : null;
    $productCount = $tenant && in_array($role, ['owner', 'admin'], true) ? \App\Models\Product::active()->count() : null;
    $productPct = $productLimit ? min(100, (int) round(($productCount ?? 0) / max(1, $productLimit) * 100)) : null;

    // Warung: pesanan dari meja & tagihan yang belum dibayar; angkanya ikut berubah tanpa pindah halaman (partials/fnb/order-alert)
    $pulse = $isFnb ? \App\Support\SelfOrder::pulse() : null;
    $live = $pulse ? ['fnb.orders' => 'waiting', 'fnb.tables' => 'bills'] : [];

    $badges = array_filter([
        'products' => $productCount,
        'reports'  => $productCount !== null ? \App\Models\Sale::completed()->where('paid_at', '>=', today())->count() : null,
    ], fn ($v) => $v !== null);
    $groups = \App\Support\AppNav::groups($role, $groupSize, $badges);
    $activeGroup = \App\Support\AppNav::activeGroup($groups);

    // `wide`: halaman yang butuh lebar penuh (kasir); lainnya dibatasi supaya nyaman dibaca
    $content = $wide ? 'max-w-md sm:max-w-none' : 'max-w-md lg:max-w-4xl';
@endphp

@push('head')
    @include('partials.font')
@endpush

<x-layouts.base :title="$title">
    @includeWhen($pulse, 'partials.fnb.order-alert')
    <div x-data="{
            drawer: false,
            collapsed: (() => { try { return localStorage.getItem('tosellba.sidebar') === 'closed' } catch (e) { return false } })(),
            toggle() { this.collapsed = ! this.collapsed; try { localStorage.setItem('tosellba.sidebar', this.collapsed ? 'closed' : 'open') } catch (e) {} },
         }"
         @keydown.escape.window="drawer = false"
         class="min-h-screen bg-canvas font-display text-forest-900 lg:flex lg:p-3">

        @include('partials.app.rail')

        {{-- Desktop: bidang gelap selebar sisa layar; sidebar di kiri, kartu putih menumpang di atasnya --}}
        <div class="lg:relative lg:flex-1 lg:min-w-0 lg:flex lg:rounded-2xl lg:bg-forest-950 lg:p-2 lg:min-h-[calc(100vh-1.5rem)]">
            <div class="hidden lg:block pointer-events-none absolute inset-0 rounded-2xl overflow-hidden">
            </div>

        @include('partials.app.sidebar')

        <div class="relative flex-1 min-w-0 flex flex-col">
            {{-- Header HP --}}
            <header class="lg:hidden sticky top-0 z-30 bg-canvas border-b border-forest-900/5">
                <div class="{{ $wide ? 'max-w-md sm:max-w-none sm:px-6' : 'max-w-md' }} mx-auto px-4 h-16 flex items-center gap-3">
                    <button type="button" @click="drawer = true" class="tap w-10 h-10 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center" aria-label="Buka menu">
                        <x-icon name="menu" class="w-5 h-5" stroke="2" />
                    </button>
                    <div class="min-w-0 flex-1">
                        <div class="text-[15px] font-bold truncate leading-tight">{{ $tenant?->name ?? 'Toko Saya' }}</div>
                        <div class="text-[11px] text-forest-900/50 truncate">{{ $roleLabel }}@if($tenantCount > 1) · {{ $tenantCount }} toko @endif</div>
                    </div>
                    @if($trialDays !== null)
                        <a href="{{ $isOwner ? route('more.plan') : '#' }}" @if($isOwner) wire:navigate @endif
                           class="tap h-8 px-2.5 rounded-lg text-[11px] font-bold {{ $trialDays <= 3 ? 'bg-amber-100 text-amber-800' : 'bg-zest-soft text-forest-800' }}">
                            Trial {{ $trialDays }}h
                        </a>
                    @elseif($tenant?->isFree() && $isOwner)
                        <a href="{{ route('more.plan') }}" wire:navigate class="tap h-8 px-2.5 rounded-lg text-[11px] font-bold bg-forest-900 text-zest flex items-center">Upgrade</a>
                    @endif
                </div>
            </header>

            {{-- Panel utama (desktop: kartu putih besar seperti dashboard modern) --}}
            <div class="flex-1 flex flex-col lg:relative lg:z-10 lg:rounded-2xl lg:bg-white">
            {{-- Top bar desktop --}}
            <header class="hidden lg:flex sticky top-0 z-30 items-center gap-4 rounded-t-2xl bg-white border-b border-forest-900/5 px-5 h-16">
                <button type="button" x-show="collapsed" x-cloak @click="toggle()" class="w-10 h-10 rounded-lg bg-canvas flex items-center justify-center text-forest-900/70 hover:text-forest-900" aria-label="Buka sidebar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="m13 17 5-5-5-5M6 17l5-5-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>

                {{-- Indikator paket (seperti indikator penyimpanan) --}}
                <div class="flex items-center gap-3.5 min-w-0">
                    <span class="w-9 h-9 shrink-0 rounded-lg bg-canvas text-forest-900 flex items-center justify-center"><x-icon name="layers" class="w-4 h-4" stroke="2" /></span>
                    <div class="min-w-0 w-[220px]">
                        <div class="flex items-baseline gap-3">
                            <span class="text-[14px] font-semibold truncate">Paket {{ $plan['name'] ?? '' }}</span>
                            @if($productCount !== null)
                                <span class="text-[12px] text-forest-900/50 whitespace-nowrap">
                                    <b class="font-semibold text-forest-900/70">{{ $productCount }}</b> / <b class="font-semibold text-forest-900">{{ $productLimit ?? '∞' }}</b>
                                </span>
                            @endif
                        </div>
                        <div class="mt-1 h-1.5 rounded-full bg-forest-900/[0.07] overflow-hidden">
                            <div class="h-full rounded-full {{ ($productPct ?? 0) >= 90 ? 'bg-amber-500' : 'bg-forest-900' }}" style="width: {{ $productPct ?? 100 }}%; {{ $productPct === null ? 'opacity:.35' : '' }}"></div>
                        </div>
                    </div>
                </div>

                <div class="ml-auto flex items-center gap-2">
                    @if($trialDays !== null)
                        <a href="{{ $isOwner ? route('more.plan') : '#' }}" @if($isOwner) wire:navigate @endif
                           class="h-9 px-3 rounded-lg text-[12px] font-semibold flex items-center gap-1.5 {{ $trialDays <= 3 ? 'bg-amber-100 text-amber-800' : 'bg-zest-soft text-forest-800' }}">
                            <x-icon name="hourglass" class="w-4 h-4" /> Trial {{ $trialDays }} hari
                        </a>
                    @elseif($tenant?->isFree() && $isOwner)
                        <a href="{{ route('more.plan') }}" wire:navigate
                           class="h-9 pl-3 pr-1 rounded-lg text-[12px] font-semibold flex items-center gap-2 bg-forest-900 text-white hover:bg-forest-800 transition">
                            Hapus iklan & batas <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="arrow-up-right" class="w-3.5 h-3.5" /></span>
                        </a>
                    @endif
                    @php
                        $unseenSupport = $user && $tenant ? \App\Models\SupportTicket::unseenFor($user, $tenant) : 0;
                        $hasNews = $user && \App\Support\WhatsNew::hasUnseen($user);
                    @endphp
                    <div x-data="{ open: false }" class="relative">
                        @if($unseenSupport || $hasNews)<span class="pointer-events-none absolute -top-0.5 -right-0.5 z-10 w-3 h-3 rounded-full border-2 border-white {{ $unseenSupport ? 'bg-rose-500' : 'bg-zest-hover' }}"></span>@endif
                        <button type="button" @click="open = ! open" class="h-9 pl-1 pr-2.5 rounded-full bg-canvas hover:bg-zest-soft flex items-center gap-2 transition" aria-label="Akun">
                            <span class="w-7 h-7 rounded-full bg-zest text-forest-900 font-bold text-sm flex items-center justify-center">{{ mb_strtoupper(mb_substr($user?->name ?? 'A', 0, 1)) }}</span>
                            <span class="text-[13px] font-semibold max-w-[120px] truncate">{{ $user?->name }}</span>
                            <x-icon name="chevron-down" class="w-4 h-4 text-forest-900/40" />
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
                             class="absolute right-0 mt-2 w-64 rounded-2xl bg-white border border-forest-900/5 shadow-xl p-2 z-50">
                            <div class="px-3 py-2">
                                <div class="text-sm font-semibold truncate">{{ $user?->name }}</div>
                                <div class="text-xs text-forest-900/50 truncate">{{ $user?->email }}</div>
                            </div>
                            {{-- Hanya info akun; menu toko ada di sidebar (halaman "Lainnya" khusus HP) --}}
                            <div class="mx-1 mb-1 rounded-xl bg-canvas px-3 py-2.5">
                                <div class="text-[11px] text-forest-900/45">Sedang membuka</div>
                                <div class="mt-0.5 flex items-center justify-between gap-2">
                                    <span class="text-[13px] font-semibold truncate">{{ $tenant?->name }}</span>
                                    <span class="shrink-0 inline-flex text-[11px] font-semibold px-2 py-0.5 rounded-lg bg-forest-900 text-zest">{{ $roleLabel }}</span>
                                </div>
                                @if($tenantCount > 1)<div class="mt-1 text-[11px] text-forest-900/45">Terdaftar di {{ $tenantCount }} toko — pindah lewat rail kiri</div>@endif
                            </div>
                            <a href="{{ route('account') }}" wire:navigate class="block px-3 py-2 rounded-xl text-sm hover:bg-canvas">Akun saya</a>
                            <a href="{{ route('support') }}" wire:navigate class="flex items-center justify-between px-3 py-2 rounded-xl text-sm hover:bg-canvas">Bantuan
                                @if($unseenSupport)<span class="text-[11px] font-bold px-2 py-0.5 rounded-lg bg-zest text-forest-900">{{ $unseenSupport }} balasan baru</span>@endif</a>
                            <a href="{{ route('whats-new') }}" wire:navigate class="flex items-center justify-between px-3 py-2 rounded-xl text-sm hover:bg-canvas">Yang baru
                                @if($hasNews)<span class="w-2.5 h-2.5 rounded-full bg-zest-hover"></span>@endif</a>
                            <form method="post" action="{{ route('guide.reset') }}">@csrf
                                <button type="submit" class="w-full text-left px-3 py-2 rounded-xl text-sm hover:bg-canvas">Ulangi panduan</button>
                            </form>
                            <form method="post" action="{{ route('logout') }}">@csrf
                                <button type="submit" class="w-full text-left px-3 py-2 rounded-xl text-sm text-rose-600 hover:bg-rose-50">Keluar</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Breadcrumb desktop. Di Beranda isinya hanya nama toko, jadi tidak ditampilkan --}}
            @unless(request()->routeIs('dashboard'))
            <nav class="hidden lg:flex items-center gap-2 px-6 h-11 border-b border-forest-900/5 text-[13px]">
                <a href="{{ route('dashboard') }}" wire:navigate class="text-forest-900/50 hover:text-forest-900 truncate max-w-[200px]">{{ $tenant?->name }}</a>
                @if($activeGroup && $activeGroup['route'] && ! request()->routeIs($activeGroup['route']))
                    {{-- Grup tanpa submenu (Panduan): dari halaman anaknya cukup tautan ke induk --}}
                    <span class="text-forest-900/25">/</span>
                    <a href="{{ route($activeGroup['route']) }}" wire:navigate class="text-forest-900/50 hover:text-forest-900">{{ $activeGroup['title'] }}</a>
                @elseif($activeGroup && $activeGroup['items'])
                    <span class="text-forest-900/25">/</span>
                    <div x-data="{ open: false }" class="relative">
                        <button type="button" @click="open = ! open" class="flex items-center gap-1 text-forest-900/50 hover:text-forest-900">
                            {{ $activeGroup['title'] }} <x-icon name="chevron-down" class="w-4 h-4" />
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
                             class="absolute left-0 mt-2 w-52 rounded-2xl bg-white border border-forest-900/5 shadow-xl p-1.5 z-40">
                            @foreach($activeGroup['items'] as $it)
                                <a href="{{ route($it['route']) }}" wire:navigate
                                   class="flex items-center justify-between px-3 py-2 rounded-xl text-[13px] {{ \App\Support\AppNav::isActive($it) ? 'bg-zest-soft font-semibold' : 'hover:bg-canvas' }}">
                                    {{ $it['label'] }}
                                    @if($key = $live[$it['route']] ?? null)<span data-live="{{ $key }}" class="text-[11px] text-forest-900/50">{{ $pulse[$key] ?: '' }}</span>
                                    @elseif($it['badge'] !== null)<span class="text-[11px] text-forest-900/50">{{ $it['badge'] }}</span>@endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                @if($title)
                    <span class="text-forest-900/25">/</span>
                    <span class="font-semibold text-forest-900 truncate">{{ $title }}</span>
                    @php $activeItem = $activeGroup ? collect($activeGroup['items'])->first(fn ($i) => \App\Support\AppNav::isActive($i)) : null; @endphp
                    @if($key = $live[$activeItem['route'] ?? ''] ?? null)
                        <span data-live="{{ $key }}" class="empty:hidden h-6 px-2 rounded-lg bg-canvas text-[12px] font-semibold text-forest-900/60 flex items-center">{{ $pulse[$key] ?: '' }}</span>
                    @elseif($activeItem && $activeItem['badge'] !== null)
                        <span class="h-6 px-2 rounded-lg bg-canvas text-[12px] font-semibold text-forest-900/60 flex items-center">{{ $activeItem['badge'] }}</span>
                    @endif
                @endif
            </nav>
            @endunless

            @if($trialDays !== null && $trialDays <= 3)
                <div class="lg:mt-4 px-4 lg:px-6">
                    <div class="{{ $content }} mx-auto mt-3 lg:mt-0 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-[13px] px-4 py-2.5 flex items-center justify-between gap-3">
                        <span>Trial {{ $isOwner ? 'Anda' : 'toko' }} tinggal <b>{{ $trialDays }} hari</b>.{{ $isOwner ? '' : ' Hubungi owner untuk perpanjang paket.' }}</span>
                        @if($isOwner)<a href="{{ route('more.plan') }}" wire:navigate class="font-semibold underline shrink-0">Naikkan paket</a>@endif
                    </div>
                </div>
            @elseif($subDays !== null && $subDays <= 3)
                <div class="lg:mt-4 px-4 lg:px-6">
                    <div class="{{ $content }} mx-auto mt-3 lg:mt-0 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-[13px] px-4 py-2.5 flex items-center justify-between gap-3">
                        <span>Paket {{ $plan['name'] ?? '' }} {{ $subDays > 0 ? 'berakhir '.$subDays.' hari lagi' : 'berakhir hari ini' }}.{{ $isOwner ? '' : ' Hubungi owner untuk perpanjang paket.' }}</span>
                        @if($isOwner)<a href="{{ route('more.plan') }}" wire:navigate class="font-semibold underline shrink-0">Perpanjang</a>@endif
                    </div>
                </div>
            @endif

            {{-- Verifikasi email lunak: owner tetap bisa bekerja, hanya diingatkan --}}
            @if($isOwner && $user && ! $user->hasVerifiedEmail())
                <div class="lg:mt-4 px-4 lg:px-6">
                    <div class="{{ $content }} mx-auto mt-3 lg:mt-0 rounded-2xl bg-zest-soft border border-zest text-forest-800 text-[13px] px-4 py-2.5 flex items-center justify-between gap-3">
                        <span>Konfirmasi email <b class="break-all">{{ $user->email }}</b> lewat tautan yang kami kirim, supaya lupa kata sandi bisa dipulihkan.</span>
                        <div class="shrink-0 flex flex-wrap justify-end gap-x-3 gap-y-1">
                            <a href="{{ route('account') }}" wire:navigate class="font-semibold underline">Ganti email</a>
                            <form method="POST" action="{{ route('verification.send') }}">
                                @csrf
                                <button type="submit" class="font-semibold underline">Kirim ulang</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endif

            <main class="flex-1 w-full px-4 lg:px-6 pt-4 lg:pt-5 pb-28 lg:pb-8">
                <div class="{{ $content }} mx-auto">
                    @include('partials.announcement')
                    {{ $slot }}
                </div>
            </main>
            </div>
        </div>
        </div>

        <div class="lg:hidden">
            @include('partials.bottom-nav')
        </div>
    </div>
</x-layouts.base>
@endif

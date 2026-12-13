@props(['title' => null])

@php
    $active = request()->route()?->getName();
    $nav = [
        ['admin.dashboard',    'dashboard', 'Dashboard'],
        ['admin.tenants',      'store',     'Toko'],
        ['admin.owners',       'users',     'Pendaftar'],
        ['admin.plans',        'layers',    'Paket & Akses'],
        ['admin.vouchers',     'ticket',    'Voucher'],
        ['admin.support',      'message',   'Bantuan'],
        ['admin.ads',          'zap',       'Iklan'],
        ['admin.landing',      'monitor',   'Landing Page'],
        ['admin.faqs',         'help',      'FAQ'],
        ['admin.testimonials', 'message',   'Testimoni'],
        ['admin.activity',     'history',   'Log Aktivitas'],
    ];
    // Halaman detail ikut menandai menu induknya
    $isActive = fn ($route) => $active === $route
        || ($route === 'admin.tenants' && $active === 'admin.tenant.detail')
        || ($route === 'admin.owners' && $active === 'admin.owner.detail');
    $admin = auth('admin')->user();
    $pendingTestimonials = \App\Models\Testimonial::where('status', 'pending')->whereNotNull('submitted_at')->count();
    $openTickets = \App\Models\SupportTicket::withoutGlobalScope('tenant')->where('status', 'open')->count();
@endphp

@push('head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
@endpush

<x-layouts.base :title="$title ?? 'Super Admin Tosellba'">
    <div class="min-h-screen bg-canvas font-display text-forest-900">
        {{-- Sidebar ikon (desktop) --}}
        <aside class="hidden lg:flex fixed left-4 top-4 bottom-4 z-40 w-[72px] flex-col items-center rounded-[28px] bg-white border border-forest-900/5 shadow-sm py-4">
            <a href="{{ route('admin.dashboard') }}" class="w-11 h-11 rounded-full bg-forest-900 text-zest flex items-center justify-center" aria-label="Super Admin Tosellba">
                <x-icon name="package" class="w-5 h-5" stroke="2.2" />
            </a>
            <nav class="mt-6 flex-1 flex flex-col items-center gap-2">
                @foreach($nav as [$route, $icon, $label])
                    <a href="{{ route($route) }}" wire:navigate title="{{ $label }}"
                       class="group relative w-11 h-11 rounded-2xl flex items-center justify-center transition
                              {{ $isActive($route) ? 'bg-zest text-forest-900 shadow-md shadow-zest/30' : 'text-forest-900/45 hover:text-forest-900 hover:bg-canvas' }}">
                        <x-icon :name="$icon" class="w-5 h-5" />
                        @if($route === 'admin.testimonials' && $pendingTestimonials)
                            <span class="absolute -top-0.5 -right-0.5 min-w-4 h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center">{{ $pendingTestimonials }}</span>
                        @endif
                        @if($route === 'admin.support' && $openTickets)
                            <span class="absolute -top-0.5 -right-0.5 min-w-4 h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center">{{ $openTickets }}</span>
                        @endif
                        {{-- Label saat disorot --}}
                        <span class="pointer-events-none absolute left-full ml-3 px-2.5 py-1 rounded-lg bg-forest-900 text-white text-xs font-medium whitespace-nowrap opacity-0 -translate-x-1 group-hover:opacity-100 group-hover:translate-x-0 transition">{{ $label }}</span>
                    </a>
                @endforeach
            </nav>
            <form method="post" action="{{ route('admin.logout') }}">@csrf
                <button type="submit" title="Keluar" class="w-11 h-11 rounded-2xl text-forest-900/45 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition">
                    <x-icon name="logout" class="w-5 h-5" />
                </button>
            </form>
        </aside>

        <div class="lg:pl-[104px] px-4 lg:pr-4 pt-4 pb-10">
            {{-- Top bar --}}
            <header class="rounded-[24px] bg-white border border-forest-900/5 shadow-sm px-4 py-3 flex items-center gap-3">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 shrink-0">
                    <span class="lg:hidden w-9 h-9 rounded-full bg-forest-900 text-zest flex items-center justify-center"><x-icon name="package" class="w-4 h-4" stroke="2.2" /></span>
                    <span class="font-extrabold text-[18px] tracking-[-0.03em]">Tosellba<span class="text-forest-600">.</span></span>
                    <span class="hidden sm:inline text-[11px] font-semibold px-2 py-0.5 rounded-full bg-zest-soft text-forest-800">Super Admin</span>
                </a>

                {{-- Cari toko --}}
                <form method="GET" action="{{ route('admin.tenants') }}" class="hidden md:flex flex-1 max-w-md ml-auto relative">
                    <x-icon name="search" class="w-4 h-4 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari toko atau email owner…"
                           class="w-full h-10 pl-10 pr-4 rounded-full border-0 bg-canvas text-[13px] focus:ring-2 focus:ring-zest">
                </form>

                <div class="flex items-center gap-2 ml-auto md:ml-0">
                    <span class="hidden sm:flex h-10 px-3.5 rounded-full bg-canvas text-[12px] font-medium items-center gap-1.5 text-forest-900/70">
                        <x-icon name="calendar" class="w-4 h-4" /> {{ now()->translatedFormat('D, j M') }}
                    </span>
                    <a href="{{ route('admin.testimonials') }}" wire:navigate title="Testimoni perlu ditinjau"
                       class="relative w-10 h-10 rounded-full bg-canvas flex items-center justify-center text-forest-900/70 hover:text-forest-900">
                        <x-icon name="bell" class="w-[18px] h-[18px]" />
                        @if($pendingTestimonials)<span class="absolute top-2 right-2.5 w-2 h-2 rounded-full bg-rose-500 ring-2 ring-white"></span>@endif
                    </a>
                    <div x-data="{ open: false }" class="relative">
                        <button type="button" @click="open = !open" class="w-10 h-10 rounded-full bg-zest text-forest-900 font-bold text-sm flex items-center justify-center" aria-label="Akun">
                            {{ mb_strtoupper(mb_substr($admin?->name ?? 'A', 0, 1)) }}
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity
                             class="absolute right-0 mt-2 w-56 rounded-2xl bg-white border border-forest-900/5 shadow-xl p-2 z-50">
                            <div class="px-3 py-2">
                                <div class="text-sm font-semibold truncate">{{ $admin?->name }}</div>
                                <div class="text-xs text-forest-900/50 truncate">{{ $admin?->email }}</div>
                            </div>
                            <a href="{{ \App\Support\Site::url('welcome') }}" target="_blank" class="block px-3 py-2 rounded-xl text-sm hover:bg-canvas">Lihat landing ↗</a>
                            <form method="post" action="{{ route('admin.logout') }}">@csrf
                                <button type="submit" class="w-full text-left px-3 py-2 rounded-xl text-sm text-rose-600 hover:bg-rose-50">Keluar</button>
                            </form>
                        </div>
                    </div>
                </div>
            </header>

            {{-- Navigasi HP/tablet --}}
            <nav class="lg:hidden mt-3 -mx-4 px-4 flex gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach($nav as [$route, $icon, $label])
                    <a href="{{ route($route) }}" wire:navigate
                       class="shrink-0 h-9 px-3.5 rounded-full text-[13px] font-medium flex items-center gap-1.5
                              {{ $isActive($route) ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/5 text-forest-900/60' }}">
                        <x-icon :name="$icon" class="w-4 h-4" /> {{ $label }}
                    </a>
                @endforeach
            </nav>

            <main class="mt-5">
                {{ $slot }}
            </main>
        </div>
    </div>
</x-layouts.base>

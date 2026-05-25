@props(['title' => null])

<x-layouts.base :title="$title ?? 'Admin Stoko'">
    <div class="min-h-screen bg-bg">
        <header class="bg-ink text-white">
            <div class="max-w-6xl mx-auto px-5 h-14 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-md bg-primary/20 text-primary flex items-center justify-center font-bold">S</div>
                    <div>
                        <div class="text-[14px] font-semibold leading-tight">Stoko Admin</div>
                        <div class="text-[11px] opacity-60 -mt-0.5">Panel internal</div>
                    </div>
                </div>
                <nav class="flex items-center gap-1 text-sm">
                    @php $active = request()->route()?->getName(); @endphp
                    <a href="{{ route('admin.dashboard') }}"
                       class="tap px-3 h-8 rounded-md flex items-center {{ $active === 'admin.dashboard' ? 'bg-white/15' : 'hover:bg-white/10' }}">Dashboard</a>
                    <a href="{{ route('admin.tenants') }}"
                       class="tap px-3 h-8 rounded-md flex items-center {{ str_starts_with((string)$active, 'admin.tenants') || str_starts_with((string)$active, 'admin.tenant') ? 'bg-white/15' : 'hover:bg-white/10' }}">Toko</a>
                    <form method="post" action="{{ route('logout') }}" class="ml-2">@csrf
                        <button class="tap px-3 h-8 rounded-md text-white/80 hover:bg-white/10 text-sm">Keluar</button>
                    </form>
                </nav>
            </div>
        </header>

        <main class="max-w-6xl mx-auto px-5 py-6">
            {{ $slot }}
        </main>
    </div>
</x-layouts.base>

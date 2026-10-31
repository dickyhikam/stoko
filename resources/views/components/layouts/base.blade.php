@props(['title' => null])

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0c2629">
    <title>{{ $title ?? config('app.name', 'Tosellba') }}</title>
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="login-url" content="{{ route('login') }}">
    @if(auth()->check() && \App\Support\TenantContext::current())
        {{-- Kasir tetap jalan offline: public/sw.js + resources/js/offline-queue.js. Tanpa meta ini, cache halaman dihapus. --}}
        <meta name="offline-sync" content="{{ route('cashier.sync') }}" data-tenant="{{ \App\Support\TenantContext::id() }}" data-user="{{ auth()->id() }}">
        <link rel="manifest" href="{{ asset('manifest.json') }}">
    @endif
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" href="{{ asset('favicon.ico') }}">
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-bg text-ink antialiased">
    {{ $slot }}

    {{-- Toast dari halaman sebelumnya (mis. simpan barang lalu kembali ke daftar) --}}
    @if(is_array($flashToast = session('toast')))
        <div x-data x-init="$nextTick(() => $store.toast.push(@js($flashToast['message'] ?? ''), @js($flashToast['type'] ?? 'success')))"></div>
    @endif

    {{-- Toast global --}}
    <div x-data class="fixed top-3 left-0 right-0 z-50 flex flex-col items-center gap-2 px-4 pointer-events-none">
        <template x-for="t in $store.toast.items" :key="t.id">
            <div x-transition:enter="transition ease-out duration-[260ms]"
                 x-transition:enter-start="opacity-0 -translate-y-2"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition ease-in duration-[180ms]"
                 x-transition:leave-start="opacity-100"
                 x-transition:leave-end="opacity-0"
                 class="pointer-events-auto max-w-sm w-full rounded-md shadow-soft px-4 py-3 text-sm font-medium"
                 :class="{
                    'bg-primary text-white': t.type === 'success',
                    'bg-danger text-white': t.type === 'error',
                    'bg-warning text-white': t.type === 'warning',
                    'bg-info text-white': t.type === 'info',
                 }">
                <span x-text="t.message"></span>
            </div>
        </template>
    </div>

    {{-- Modal sesi habis (dipicu interceptor 419 di app.js). Isi & gaya mengikuti errors/419. --}}
    <div x-data x-show="$store.session.expired" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-forest-950/60 backdrop-blur-sm">
        <div x-show="$store.session.expired"
             x-transition:enter="transition ease-out-soft duration-[260ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             role="alertdialog" aria-modal="true" aria-labelledby="session-expired-title" aria-describedby="session-expired-msg"
             class="relative w-full sm:max-w-sm overflow-hidden bg-forest-900 text-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl shadow-forest-950/40 ring-1 ring-white/10">
            <div aria-hidden="true" class="pointer-events-none absolute -top-24 -right-20 w-56 h-56 rounded-full bg-zest/15 blur-3xl"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -bottom-24 -left-20 w-56 h-56 rounded-full bg-forest-600/50 blur-3xl"></div>

            <div class="relative px-6 pt-8 pb-6 text-center">
                <div class="mx-auto w-16 h-16 rounded-[20px] bg-white/[0.06] border border-white/10 text-zest flex items-center justify-center">
                    <x-icon name="clock" stroke="2" class="w-[30px] h-[30px]" />
                </div>
                <h2 id="session-expired-title" class="mt-5 text-[24px] font-bold tracking-[-0.025em] leading-tight">Sesi Anda sudah habis</h2>
                <p id="session-expired-msg" class="mt-2 text-[15px] leading-relaxed text-white/65">Demi keamanan, sesi berakhir karena halaman terlalu lama dibiarkan. Muat ulang lalu coba lagi.</p>

                <div class="mt-7 flex flex-col gap-2.5">
                    <button type="button" @click="window.location.reload()"
                            x-init="$watch('$store.session.expired', v => v && $nextTick(() => $el.focus()))"
                            class="tap relative w-full h-[52px] rounded-full bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition focus:outline-none focus-visible:ring-4 focus-visible:ring-zest/40">
                        Coba lagi
                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
                        </span>
                    </button>
                    <a href="{{ request()->routeIs('admin.*') ? route('admin.login') : route('login') }}"
                       class="tap w-full h-[52px] rounded-full border border-white/20 hover:bg-white/[0.06] hover:border-white/30 flex items-center justify-center font-semibold text-[15px] transition">Masuk lagi</a>
                </div>
            </div>
        </div>
    </div>

    @livewireScripts
</body>
</html>

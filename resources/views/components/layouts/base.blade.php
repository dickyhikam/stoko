@props(['title' => null])

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0c2629">
    <title>{{ $title ?? config('app.name', 'Tosellba') }}</title>
    {{-- Hanya halaman depan, legal, masuk, dan daftar yang boleh muncul di mesin pencari.
         Sisanya butuh login, atau link bertoken (undangan testimoni, pesan dari meja) yang tidak boleh ikut terindeks kalau tersebar. --}}
    @unless(request()->routeIs('welcome', 'legal.*', 'login', 'register'))
        <meta name="robots" content="noindex, nofollow">
    @endunless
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
                 class="pointer-events-auto max-w-sm w-full rounded-md px-4 py-3 text-sm font-medium"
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

    {{-- Modal sesi habis / toko aktif berganti di tab lain (dipicu interceptor 419 & 409 di app.js). Isi & gaya mengikuti errors/419. --}}
    @php $buyer = request()->routeIs('self-order'); /* pembeli di meja: tidak punya akun, keranjangnya disimpan di tab (fnb-cart.js) */ @endphp
    <div x-data x-show="$store.session.expired" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-forest-950/60">
        <div x-show="$store.session.expired"
             x-transition:enter="transition ease-out-soft duration-[260ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             role="alertdialog" aria-modal="true" aria-labelledby="session-expired-title" aria-describedby="session-expired-msg"
             class="relative w-full sm:max-w-sm overflow-hidden bg-forest-900 text-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-white/10">

            <div class="relative px-6 pt-8 pb-6 text-center">
                <div class="mx-auto w-16 h-16 rounded-2xl bg-white/[0.06] border border-white/10 text-zest flex items-center justify-center">
                    <x-icon name="clock" stroke="2" class="w-[30px] h-[30px]" />
                </div>
                <h2 id="session-expired-title" class="mt-5 text-[24px] font-bold tracking-[-0.025em] leading-tight" x-text="$store.session.switched ? 'Anda sudah pindah toko' : @js($buyer ? 'Halaman ini sudah terlalu lama terbuka' : 'Sesi Anda sudah habis')"></h2>
                <p id="session-expired-msg" class="mt-2 text-[15px] leading-relaxed text-white/65" x-text="$store.session.switched
                    ? 'Anda membuka toko lain di tab lain. Isian terakhir di halaman ini tidak disimpan supaya tidak masuk ke toko yang salah. Muat ulang untuk lanjut.'
                    : @js($buyer ? 'Muat ulang dulu, lalu kirim pesanan lagi. Menu yang sudah dipilih tidak hilang.' : 'Demi keamanan, sesi berakhir karena halaman terlalu lama dibiarkan. Muat ulang lalu coba lagi.')"></p>

                <div class="mt-7 flex flex-col gap-2.5">
                    <button type="button" @click="window.location.reload()"
                            x-init="$watch('$store.session.expired', v => v && $nextTick(() => $el.focus()))"
                            class="tap relative w-full h-[52px] rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition focus:outline-none focus-visible:ring-4 focus-visible:ring-zest/40">
                        <span x-text="$store.session.switched ? 'Muat ulang' : @js($buyer ? 'Muat ulang' : 'Coba lagi')"></span>
                        <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
                        </span>
                    </button>
                    @unless($buyer)
                    <a x-show="! $store.session.switched" href="{{ request()->routeIs('admin.*') ? route('admin.login') : route('login') }}"
                       class="tap w-full h-[52px] rounded-lg border border-white/20 hover:bg-white/[0.06] hover:border-white/30 flex items-center justify-center font-semibold text-[15px] transition">Masuk lagi</a>
                    @endunless
                </div>
            </div>
        </div>
    </div>

    @livewireScripts
</body>
</html>

{{-- Rail kiri (desktop): semua usaha & cabang akun ini sebagai ikon, + tambah usaha baru. Variabel dari layouts.app --}}
<aside class="hidden lg:flex sticky top-3 mr-3 h-[calc(100vh-1.5rem)] w-[60px] shrink-0 flex-col items-center rounded-[24px] bg-white border border-forest-900/5 shadow-sm py-4">
    <a href="{{ route('dashboard') }}" wire:navigate class="w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center" aria-label="Tosellba">
        <x-icon name="package" class="w-[18px] h-[18px]" stroke="2.2" />
    </a>

    <div class="mt-4 w-8 h-px bg-forest-900/10"></div>

    <div class="mt-4 flex-1 w-full flex flex-col items-center">
        <livewire:layout.tenant-switcher variant="rail" />

        @if($canAddOutlet)
            <a href="{{ route('businesses.create') }}" wire:navigate title="Tambah usaha baru (toko atau warung)"
               class="mt-2 w-10 h-10 shrink-0 rounded-2xl border border-dashed border-forest-900/20 text-forest-900/45 hover:text-forest-900 hover:border-forest-900/40 flex items-center justify-center transition">
                <x-icon name="plus" class="w-[18px] h-[18px]" />
            </a>
        @elseif($isOwner)
            <a href="{{ route('more.plan') }}" wire:navigate title="Tambah usaha tersedia di paket berbayar"
               class="mt-2 w-10 h-10 shrink-0 rounded-2xl border border-dashed border-forest-900/15 text-forest-900/30 hover:text-forest-900/60 flex items-center justify-center transition">
                <x-icon name="lock" class="w-4 h-4" />
            </a>
        @endif
    </div>

    <div class="w-8 h-px bg-forest-900/10 mb-3"></div>
    <button type="button" @click="toggle()" :title="collapsed ? 'Buka sidebar' : 'Tutup sidebar'"
            class="w-10 h-10 rounded-2xl text-forest-900/45 hover:text-forest-900 hover:bg-canvas flex items-center justify-center transition">
        <x-icon name="panel-left" class="w-[18px] h-[18px]" />
    </button>
    <form method="post" action="{{ route('logout') }}" class="mt-1">@csrf
        <button type="submit" title="Keluar" class="w-10 h-10 rounded-2xl text-forest-900/45 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition">
            <x-icon name="logout" class="w-[18px] h-[18px]" />
        </button>
    </form>
</aside>

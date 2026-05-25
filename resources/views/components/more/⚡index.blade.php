<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Lainnya')]
class extends Component
{
    public function logout()
    {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();
        return $this->redirectRoute('login', navigate: true);
    }
};
?>

<div class="space-y-4">
    <h1 class="text-[22px] font-semibold">Lainnya</h1>

    {{-- Profile card --}}
    <div class="rounded-lg bg-surface border border-line p-4 flex items-center gap-3">
        <div class="w-12 h-12 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold text-lg">
            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
        </div>
        <div class="min-w-0 flex-1">
            <div class="font-semibold truncate">{{ auth()->user()->name }}</div>
            <div class="text-xs text-muted truncate">{{ auth()->user()->email }}</div>
        </div>
        <span class="text-[11px] px-2 py-0.5 rounded-full bg-primary/10 text-primary font-medium">{{ ucfirst($currentRole ?? '') }}</span>
    </div>

    {{-- Menu --}}
    @php
        $isOwner = ($currentRole ?? '') === 'owner';
        $canMultiOutlet = $currentTenant && \App\Support\PlanLimits::can($currentTenant, 'multi_outlet');
        $items = collect([
            ['route' => 'customers',      'label' => 'Pelanggan',          'desc' => 'Daftar & hutang pelanggan',  'icon' => 'people', 'owner' => false, 'show' => true],
            ['route' => 'suppliers',      'label' => 'Supplier',           'desc' => 'Daftar pemasok barang',      'icon' => 'people', 'owner' => false, 'show' => true],
            ['route' => 'purchases',      'label' => 'Pembelian',          'desc' => 'Catat restok dari supplier', 'icon' => 'box',    'owner' => false, 'show' => true],
            ['route' => 'opname',         'label' => 'Stok Opname',        'desc' => 'Audit fisik vs sistem',      'icon' => 'box',    'owner' => false, 'show' => true],
            ['route' => 'reports.stock',  'label' => 'Riwayat Stok',       'desc' => 'Pergerakan stok masuk/keluar','icon' => 'chart', 'owner' => false, 'show' => true],
            ['route' => 'outlets.create', 'label' => 'Tambah Outlet',      'desc' => 'Buat outlet/cabang baru',    'icon' => 'shop',   'owner' => true,  'show' => $canMultiOutlet],
            ['route' => 'more.settings',  'label' => 'Pengaturan Toko',    'desc' => 'Nama, alamat, kontak',       'icon' => 'shop',   'owner' => true,  'show' => true],
            ['route' => 'more.users',     'label' => 'Kasir & Admin',      'desc' => 'Atur siapa yang bisa pakai', 'icon' => 'people', 'owner' => true,  'show' => true],
            ['route' => 'more.plan',      'label' => 'Paket Langganan',    'desc' => 'Paket aktif & ganti paket',  'icon' => 'star',   'owner' => true,  'show' => true],
            ['route' => 'billing.history','label' => 'Riwayat Pembayaran', 'desc' => 'Daftar pembayaran toko',     'icon' => 'star',   'owner' => true,  'show' => true],
        ])->filter(fn($i) => $i['show'] && (!$i['owner'] || $isOwner));
    @endphp

    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @foreach($items as $it)
            <a href="{{ route($it['route']) }}" class="tap flex items-center gap-3 px-4 py-3.5">
                <div class="w-9 h-9 rounded-md bg-surface-soft flex items-center justify-center text-ink">
                    @if($it['icon']==='shop')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @elseif($it['icon']==='people')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3 2.7-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2.6"/><path d="M15 20c0-2 2-3.5 4-3.5s2 1 2 3"/></svg>
                    @elseif($it['icon']==='box')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round" stroke-linecap="round"/></svg>
                    @elseif($it['icon']==='chart')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="M4 19h16 M7 16V9 M12 16V5 M17 16v-4" stroke-linecap="round"/></svg>
                    @else
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="m12 3 2.7 5.6 6.2.9-4.5 4.3 1.1 6.1L12 17l-5.5 2.9 1.1-6.1L3.1 9.5l6.2-.9z" stroke-linejoin="round"/></svg>
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium text-[15px]">{{ $it['label'] }}</div>
                    <div class="text-xs text-muted">{{ $it['desc'] }}</div>
                </div>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-muted"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @endforeach
    </div>

    <button wire:click="logout" class="tap w-full h-12 rounded-md bg-surface border border-line text-danger font-medium">
        Keluar
    </button>

    <div class="text-center text-xs text-muted pt-2">Stoko · v0.1</div>
</div>

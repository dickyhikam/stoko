<?php

use App\Support\BusinessType;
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
        return $this->redirectRoute('welcome');   // sama dengan tombol Keluar di tempat lain
    }
};
?>

<div class="space-y-4">
    <h1 class="text-[24px] font-bold tracking-[-0.02em]">Lainnya</h1>

    {{-- Profile card --}}
    <a href="{{ route('account') }}" wire:navigate class="tap rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 flex items-center gap-3">
        <div class="w-12 h-12 rounded-full bg-primary/10 text-primary flex items-center justify-center font-bold text-lg">
            {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
        </div>
        <div class="min-w-0 flex-1">
            <div class="font-semibold truncate">{{ auth()->user()->name }}</div>
            <div class="text-xs text-muted truncate">{{ auth()->user()->email }}</div>
        </div>
        <span class="text-[11px] px-2 py-0.5 rounded-lg bg-primary/10 text-primary font-medium">{{ ucfirst($currentRole ?? '') }}</span>
        <span class="text-[13px] font-semibold underline">Akun saya</span>
    </a>

    {{-- Menu --}}
    @php
        $role = $currentRole ?? '';
        $isOwner = $role === 'owner';
        $canMultiOutlet = $currentTenant && \App\Support\PlanLimits::can($currentTenant, 'multi_outlet');
        $unseenSupport = $currentTenant ? \App\Models\SupportTicket::unseenFor(auth()->user(), $currentTenant) : 0;
        $hasNews = \App\Support\WhatsNew::hasUnseen(auth()->user());
        $items = collect([
            ['route' => 'guide',          'label' => 'Panduan',            'desc' => 'Cara pakai Tosellba, langkah demi langkah', 'icon' => 'compass', 'roles' => ['owner', 'admin', 'kasir'], 'show' => true],
            ['route' => 'whats-new',      'label' => 'Yang Baru',          'desc' => $hasNews ? 'Ada pembaruan, ketuk untuk membaca' : 'Perubahan terbaru di Tosellba', 'icon' => 'bell', 'roles' => ['owner', 'admin', 'kasir'], 'show' => true],
            ['route' => 'support',        'label' => 'Bantuan',            'desc' => $unseenSupport ? $unseenSupport.' balasan baru dari tim Tosellba' : 'Laporkan masalah ke tim Tosellba', 'icon' => 'help', 'roles' => ['owner', 'admin', 'kasir'], 'show' => true],
            ['route' => 'reports.analysis', 'label' => 'Analisa Usaha',     'desc' => 'Laba bersih, balik modal & saran',   'icon' => 'chart', 'roles' => ['owner'], 'show' => true],
            ['route' => 'more.payments',  'label' => 'Metode Pembayaran',  'desc' => 'QRIS, transfer & kartu',     'icon' => 'star',   'roles' => ['owner', 'admin'], 'show' => true],
            ['route' => 'customers',      'label' => 'Pelanggan',          'desc' => 'Daftar & hutang pelanggan',  'icon' => 'people', 'roles' => ['owner', 'admin'], 'show' => true],
            ['route' => 'suppliers',      'label' => 'Supplier',           'desc' => 'Daftar pemasok barang',      'icon' => 'people', 'roles' => ['owner', 'admin'], 'show' => BusinessType::allows('suppliers')],
            ['route' => 'purchases',      'label' => 'Pembelian',          'desc' => 'Catat restok dari supplier', 'icon' => 'box',    'roles' => ['owner', 'admin'], 'show' => BusinessType::allows('purchases')],
            ['route' => 'opname',         'label' => 'Stok Opname',        'desc' => 'Audit fisik vs sistem',      'icon' => 'box',    'roles' => ['owner', 'admin'], 'show' => BusinessType::allows('opname')],
            ['route' => 'reports.stock',  'label' => 'Riwayat Stok',       'desc' => 'Pergerakan stok masuk/keluar','icon' => 'chart', 'roles' => ['owner', 'admin'], 'show' => BusinessType::allows('stock_movements')],
            ['route' => 'reports.activity', 'label' => 'Catatan Perubahan', 'desc' => 'Siapa ubah harga, stok & batalkan transaksi', 'icon' => 'chart', 'roles' => ['owner', 'admin'], 'show' => true],
            ['route' => 'outlets.create', 'label' => 'Tambah Cabang',      'desc' => 'Cabang dari toko ini',       'icon' => 'shop',   'roles' => ['owner'], 'show' => $canMultiOutlet],
            ['route' => 'businesses.create', 'label' => 'Tambah Usaha Baru', 'desc' => 'Toko atau warung terpisah', 'icon' => 'shop',   'roles' => ['owner'], 'show' => $canMultiOutlet],
            ['route' => 'more.settings',  'label' => 'Pengaturan '.BusinessType::term('store'), 'desc' => 'Nama, logo, alamat & kontak',      'icon' => 'shop',   'roles' => ['owner'], 'show' => true],
            ['route' => 'more.receipt',   'label' => 'Tampilan Struk & Invoice', 'desc' => 'Logo, kertas, QR & info toko', 'icon' => 'shop', 'roles' => ['owner'], 'show' => true],
            ['route' => 'more.users',     'label' => 'Kasir & Admin',      'desc' => 'Atur siapa yang bisa pakai', 'icon' => 'people', 'roles' => ['owner'], 'show' => true],
            ['route' => 'more.plan',      'label' => 'Paket Langganan',    'desc' => 'Paket aktif & ganti paket',  'icon' => 'star',   'roles' => ['owner'], 'show' => true],
            ['route' => 'billing.history','label' => 'Riwayat Pembayaran', 'desc' => 'Daftar pembayaran toko',     'icon' => 'star',   'roles' => ['owner'], 'show' => true],
        ])->filter(fn($i) => $i['show'] && in_array($role, $i['roles'], true));
    @endphp

    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @foreach($items as $it)
            <a href="{{ route($it['route']) }}" class="tap flex items-center gap-3 px-4 py-3.5">
                <div class="w-9 h-9 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition flex items-center justify-center text-ink">
                    @if($it['icon']==='shop')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="M3 9h18l-1.5-5h-15zM5 9v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @elseif($it['icon']==='people')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3 2.7-5 6-5s6 2 6 5"/><circle cx="17" cy="9" r="2.6"/><path d="M15 20c0-2 2-3.5 4-3.5s2 1 2 3"/></svg>
                    @elseif($it['icon']==='box')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-5 h-5"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round" stroke-linecap="round"/></svg>
                    @elseif(in_array($it['icon'], ['help', 'bell', 'compass'], true))
                        <x-icon :name="$it['icon']" class="w-5 h-5" />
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

    {{-- Ulangi tur panduan (layar kasir, halaman barang) & daftar langkah awal --}}
    <form method="post" action="{{ route('guide.reset') }}">@csrf
        <button type="submit" class="tap w-full rounded-2xl bg-white border border-forest-900/5 px-4 py-3.5 flex items-center gap-3 text-left">
            <span class="w-9 h-9 rounded-xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="compass" class="w-[18px] h-[18px]" /></span>
            <span class="flex-1 min-w-0">
                <span class="block font-medium text-[15px]">Ulangi panduan</span>
                <span class="block text-xs text-muted">Tampilkan lagi tur singkat di Beranda, layar kasir & halaman {{ mb_strtolower(BusinessType::term('product')) }}</span>
            </span>
            <x-icon name="refresh" class="w-4 h-4 text-muted" />
        </button>
    </form>

    <livewire:ads.slot placement="more" :key="'ad-more'" />

    <button wire:click="logout" class="tap w-full h-12 rounded-xl bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-danger font-medium">
        Keluar
    </button>

    <div class="text-center text-xs text-muted pt-2">Tosellba · {{ BusinessType::label() }} · v0.1</div>
</div>

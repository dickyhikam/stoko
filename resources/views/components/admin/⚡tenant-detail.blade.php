<?php

use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.admin')]
#[Title('Detail Toko')]
class extends Component
{
    public Tenant $tenant;

    public function mount(int $id): void
    {
        $this->tenant = Tenant::with('owner')->findOrFail($id);
    }

    public function suspend(): void
    {
        // Status sendiri (bukan expired) supaya tidak ikut turun ke Paket Gratis
        $this->tenant->forceFill([
            'subscription_status' => \App\Models\Tenant::SUSPENDED,
        ])->save();
        $this->tenant->refresh();
        AdminActivityLog::record('tenant.suspend', $this->tenant->name, target: $this->tenant);
        $this->dispatch('toast', message: 'Toko disuspend');
    }

    public function activate(): void
    {
        // Paket Gratis tidak punya masa aktif: cukup buka lagi.
        // Sisa masa aktif yang lebih dari 30 hari (termasuk yang dibayar selagi disuspend) tidak boleh terpotong
        $end = now()->addDays(30)->max($this->tenant->subscription_ends_at ?? now());
        $this->tenant->forceFill($this->tenant->isFree()
            ? ['subscription_status' => 'active']
            : ['subscription_status' => 'active', 'subscription_ends_at' => $end])->save();
        $this->tenant->refresh();
        AdminActivityLog::record('tenant.activate', $this->tenant->name, ['berakhir' => $this->tenant->subscription_ends_at?->toDateString() ?? 'Paket Gratis'], $this->tenant);
        $this->dispatch('toast', message: 'Toko diaktifkan');
    }

    /** Hanya untuk trial (termasuk yang sudah habis) & Paket Gratis: pada toko berbayar, masa yang sudah dibayar akan hilang. */
    public function canExtendTrial(): bool
    {
        return in_array($this->tenant->subscription_plan, ['trial', PlanLimits::FREE], true);
    }

    public function extendTrial(): void
    {
        $this->tenant->refresh();
        if (! $this->canExtendTrial()) {
            $this->dispatch('toast', message: 'Toko ini berlangganan paket berbayar, jadi tidak bisa dijadikan trial', type: 'error');
            return;
        }

        $days = 14;
        $newEnd = ($this->tenant->trial_ends_at && $this->tenant->trial_ends_at->isFuture())
            ? $this->tenant->trial_ends_at->copy()->addDays($days)
            : now()->addDays($days);

        $this->tenant->forceFill([
            'subscription_plan'   => 'trial',
            'subscription_status' => 'trial',
            'trial_ends_at'       => $newEnd,
            'subscription_ends_at' => null,
        ])->save();
        $this->tenant->refresh();
        AdminActivityLog::record('tenant.extend_trial', $this->tenant->name, ['hari' => $days, 'berakhir' => $newEnd->toDateString()], $this->tenant);
        $this->dispatch('toast', message: "Trial diperpanjang $days hari");
    }

    public function with(): array
    {
        $id = $this->tenant->id;

        // Hitung pakai tenant_id agar tidak terpengaruh scope
        $users = TenantUser::with('user')->where('tenant_id', $id)
            ->orderByRaw("CASE role WHEN 'owner' THEN 1 WHEN 'admin' THEN 2 ELSE 3 END")->get();

        return [
            'productsCount' => Product::withoutGlobalScopes()->active()->where('tenant_id', $id)->count(),
            'salesCount'    => Sale::withoutGlobalScopes()->where('tenant_id', $id)->completed()->count(),
            'salesTotal'    => (int) Sale::withoutGlobalScopes()->where('tenant_id', $id)->completed()->sum('total_amount'),
            'lastSale'      => Sale::withoutGlobalScopes()->where('tenant_id', $id)->completed()->latest()->value('created_at'),
            'users'         => $users,
            'payments'      => Payment::withoutGlobalScopes()->with('voucher:id,code')->where('tenant_id', $id)->latest()->limit(10)->get(),
            'refunded'      => Tenant::whereRefunded()->whereKey($id)->exists(),
            'planConfig'    => PlanLimits::plan($this->tenant->subscription_plan ?: 'trial'),
            'pricing'       => PlanLimits::pricing($this->tenant->subscription_plan ?: 'trial', $this->tenant),
            'otherOutlets'  => Tenant::where('owner_user_id', $this->tenant->owner_user_id)->whereKeyNot($id)->orderBy('id')->get(),
            'modules'       => BusinessType::all()[BusinessType::of($this->tenant)]['modules'] ?? [],
            'history'       => AdminActivityLog::with('admin:id,name')->for($this->tenant)->latest('id')->limit(20)->get(),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $onTrial = $tenant->isOnTrial();
    $end = $onTrial ? $tenant->trial_ends_at : $tenant->subscription_ends_at;
    $daysLeft = $end ? (int) now()->startOfDay()->diffInDays($end->copy()->startOfDay(), false) : null;
    $usage = [
        ['Akun kasir', $users->where('role', 'kasir')->count(), PlanLimits::limit($tenant, 'kasir')],
        ['Akun admin toko', $users->where('role', 'admin')->count(), PlanLimits::limit($tenant, 'admin')],
        [BusinessType::term('product', $tenant), $productsCount, PlanLimits::limit($tenant, 'products')],
    ];
    $moduleLabels = [
        'suppliers' => 'Supplier', 'purchases' => 'Pembelian', 'opname' => 'Stok opname',
        'stock_movements' => 'Riwayat stok', 'menu_options' => 'Pilihan menu', 'fnb_cashier' => 'Kasir warung',
        'tables' => 'Meja & pesan dari QR', 'order_board' => 'Papan pesanan', 'channel_prices' => 'Harga ojol', 'recipes' => 'Bahan & resep',
    ];
    $check = fn ($on) => $on
        ? '<span class="inline-flex w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 items-center justify-center"><svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>'
        : '<span class="inline-flex w-5 h-5 shrink-0 rounded-full bg-canvas text-forest-900/30 items-center justify-center"><svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></span>';
@endphp

<div class="space-y-5">
    <x-admin.ui.page-header :back="route('admin.tenants')" :title="$tenant->name">
        <x-slot:meta>
            <x-admin.ui.status-badge :tenant="$tenant" />
            <x-admin.ui.type-badge :tenant="$tenant" />
            <span>{{ $tenant->slug }}</span>
        </x-slot:meta>
    </x-admin.ui.page-header>

    {{-- Metrik --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach([
            ['box', BusinessType::term('product', $tenant), number_format($productsCount, 0, ',', '.')],
            ['receipt', 'Transaksi', number_format($salesCount, 0, ',', '.')],
            ['chart', 'Total penjualan', $rp($salesTotal)],
            ['clock', 'Transaksi terakhir', $lastSale ? \Illuminate\Support\Carbon::parse($lastSale)->diffForHumans() : 'Belum ada'],
        ] as [$icon, $label, $value])
            <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 shrink-0 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon :name="$icon === 'box' ? 'package' : $icon" class="w-[18px] h-[18px]" /></span>
                    <span class="text-[13px] font-semibold text-forest-900/70">{{ $label }}</span>
                </div>
                <div class="mt-4 text-[20px] sm:text-[26px] font-extrabold tracking-tight leading-tight">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid xl:grid-cols-3 gap-3 [&>*]:min-w-0">
        {{-- Info toko & pemilik --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
            <x-admin.ui.card-title icon="store" title="Info toko" />
            <dl class="mt-4 space-y-3 text-[13px]">
                <div>
                    <dt class="text-[11px] text-forest-900/45">Pemilik</dt>
                    <dd class="font-medium">
                        @if($tenant->owner)
                            <a href="{{ route('admin.owner.detail', $tenant->owner->id) }}" wire:navigate class="hover:underline">{{ $tenant->owner->name }}</a>
                            <span class="block text-[12px] font-normal text-forest-900/50">{{ $tenant->owner->email }}</span>
                        @else — @endif
                    </dd>
                </div>
                @foreach([
                    ['Jenis usaha', BusinessType::label(BusinessType::of($tenant))],
                    ['No. HP toko', $tenant->phone ?: '—'],
                    ['Alamat', $tenant->address ?: '—'],
                    ['Dibuat', $tenant->created_at->translatedFormat('j M Y H:i')],
                ] as [$label, $value])
                    <div><dt class="text-[11px] text-forest-900/45">{{ $label }}</dt><dd class="font-medium break-words">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </div>

        {{-- Langganan & aksi --}}
        <div class="rounded-2xl bg-forest-900 text-white p-5 flex flex-col">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-white/10 flex items-center justify-center text-zest"><x-icon name="card" class="w-[18px] h-[18px]" /></span>
                <span class="font-semibold">Langganan</span>
            </div>
            <div class="mt-4 text-[26px] font-extrabold tracking-tight">{{ $planConfig['name'] ?? $tenant->subscription_plan }}</div>
            <div class="text-[13px] text-white/60">
                {{ $onTrial ? 'Gratis selama trial' : ($tenant->isFree() ? 'Rp 0 · tanpa masa aktif, dengan iklan' : $rp($pricing['price']).' / bulan') }}
                @if(! $onTrial && $pricing['discounted']) · <span class="text-zest">{{ $pricing['locked'] ? 'harga promo terkunci' : ($pricing['label'] ?? 'promo') }}</span>@endif
            </div>
            <div class="mt-4 rounded-2xl bg-white/5 border border-white/10 p-3 text-[13px]">
                <div class="flex justify-between"><span class="text-white/60">{{ $onTrial ? 'Trial berakhir' : 'Aktif sampai' }}</span><span class="font-semibold">{{ $end?->translatedFormat('j M Y') ?? '—' }}</span></div>
                @if($daysLeft !== null && $tenant->isActive())
                    <div class="mt-1 flex justify-between"><span class="text-white/60">Sisa</span><span class="font-semibold {{ $daysLeft <= 3 ? 'text-amber-300' : 'text-zest' }}">{{ max(0, $daysLeft) }} hari</span></div>
                @endif
            </div>
            <div class="mt-auto pt-4 space-y-2">
                @if(! $tenant->isActive())
                    <button wire:click="activate" wire:confirm="{{ $tenant->isFree() ? 'Buka lagi toko ini di Paket Gratis?' : 'Aktifkan ulang toko ini dengan masa aktif 30 hari?' }}"
                            class="tap w-full h-10 rounded-lg bg-zest text-forest-900 font-semibold text-[13px]">{{ $tenant->isSuspended() ? 'Cabut suspend' : 'Aktifkan ulang 30 hari' }}{{ $tenant->isSuspended() && ! $tenant->isFree() ? ' (+30 hari)' : '' }}</button>
                @else
                    <button wire:click="suspend" wire:confirm="Suspend toko ini? Pengguna toko akan diarahkan ke halaman paket habis."
                            class="tap w-full h-10 rounded-lg border border-rose-300/60 text-rose-200 hover:bg-rose-500/10 font-semibold text-[13px]">Suspend toko</button>
                @endif
                @if($this->canExtendTrial())
                <button wire:click="extendTrial" wire:confirm="Jadikan toko ini trial dan perpanjang 14 hari?"
                        class="tap w-full h-10 rounded-lg bg-white/10 hover:bg-white/15 font-semibold text-[13px]">Perpanjang trial 14 hari</button>
                @endif
            </div>
        </div>

        {{-- Akses paket --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
            <x-admin.ui.card-title icon="layers" title="Yang bisa diakses">
                <a href="{{ route('admin.plans') }}" wire:navigate class="text-[12px] font-semibold text-forest-900/50 hover:text-forest-900">Semua paket</a>
            </x-admin.ui.card-title>
            <div class="mt-4 space-y-3">
                @foreach($usage as [$label, $used, $limit])
                    @php $pct = $limit ? min(100, (int) round($used / max(1, $limit) * 100)) : null; @endphp
                    <div>
                        <div class="flex justify-between text-[13px]">
                            <span class="text-forest-900/60">{{ $label }}</span>
                            <span class="font-semibold">{{ $used }} <span class="text-forest-900/40 font-normal">/ {{ $limit ?? '∞' }}</span></span>
                        </div>
                        <div class="mt-1.5 h-1.5 rounded-full bg-canvas overflow-hidden">
                            <div class="h-full rounded-full {{ $pct === null ? 'bg-forest-900/15' : ($pct >= 100 ? 'bg-rose-400' : 'bg-forest-900') }}" style="width: {{ $pct ?? 100 }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 pt-4 border-t border-forest-900/5 grid grid-cols-2 gap-x-3 gap-y-2 text-[12px]">
                @foreach(config('plans.features', []) as $fk => $fl)
                    @php $on = PlanLimits::can($tenant, $fk); @endphp
                    <div class="flex items-center gap-2 {{ $on ? '' : 'text-forest-900/35' }}">{!! $check($on) !!} {{ $fl }}</div>
                @endforeach
                @foreach($moduleLabels as $mk => $ml)
                    @php $on = (bool) ($modules[$mk] ?? false); @endphp
                    <div class="flex items-center gap-2 {{ $on ? '' : 'text-forest-900/35' }}">{!! $check($on) !!} {{ $ml }}</div>
                @endforeach
            </div>
        </div>
    </div>

    <div class="grid xl:grid-cols-2 gap-3 [&>*]:min-w-0">
        {{-- Pengguna toko --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="users" title="Pengguna toko">
                <span class="text-[12px] text-forest-900/45">{{ $users->count() }} akun</span>
            </x-admin.ui.card-title>
            <div class="mt-4 -mx-5 overflow-x-auto">
                <table class="w-full text-[13px] min-w-[420px]">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                            <th class="px-5 py-2 font-semibold">Nama</th><th class="py-2 font-semibold">Peran</th><th class="px-5 py-2 font-semibold text-right">Bergabung</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $tu)
                            <tr class="border-t border-forest-900/5">
                                <td class="px-5 py-2.5">
                                    @if($tu->user)
                                        <a href="{{ route('admin.owner.detail', $tu->user->id) }}" wire:navigate class="font-medium hover:underline">{{ $tu->user->name }}</a>
                                        @if($tu->user->isSuspended())<span class="ml-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-lg bg-rose-50 text-rose-600">Ditangguhkan</span>@endif
                                        <div class="text-[12px] text-forest-900/50">{{ $tu->user->email }}</div>
                                    @endif
                                </td>
                                <td class="py-2.5"><x-admin.ui.role-badge :role="$tu->role" /></td>
                                <td class="px-5 py-2.5 text-right text-forest-900/50 whitespace-nowrap">{{ $tu->created_at?->translatedFormat('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="space-y-3 min-w-0">
            {{-- Outlet lain milik pemilik yang sama --}}
            @if($otherOutlets->isNotEmpty())
                <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                    <x-admin.ui.card-title icon="stores" title="Outlet lain milik pemilik ini" />
                    <div class="mt-4 space-y-2">
                        @foreach($otherOutlets as $o)
                            <a href="{{ route('admin.tenant.detail', $o->id) }}" wire:navigate
                               class="flex items-center justify-between gap-3 rounded-2xl bg-canvas/70 hover:bg-zest-soft/60 px-4 py-3 transition">
                                <span class="font-semibold text-[13px] truncate">{{ $o->name }}</span>
                                <span class="flex items-center gap-1.5 shrink-0">
                                    <x-admin.ui.type-badge :tenant="$o" />
                                    <x-admin.ui.status-badge :tenant="$o" />
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- Pembayaran --}}
            <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <x-admin.ui.card-title icon="wallet" title="Riwayat pembayaran" />
                @if($refunded)
                    <p class="mt-4 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-[13px] text-rose-800">Uang paketnya sudah dikembalikan ke pembeli, tetapi paket toko ini masih aktif{{ $tenant->subscription_ends_at ? ' sampai '.$tenant->subscription_ends_at->translatedFormat('j F Y') : '' }}. Paket tidak dihentikan otomatis. Kalau memang harus berhenti, suspend tokonya.</p>
                @endif
                <x-admin.ui.payment-list :payments="$payments" class="mt-4" />
            </div>

            <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <x-admin.ui.card-title icon="history" title="Riwayat tindakan admin" />
                <x-admin.ui.history :logs="$history" class="mt-4" />
            </div>
        </div>
    </div>
</div>

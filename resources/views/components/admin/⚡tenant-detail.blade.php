<?php

use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\TenantUser;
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
        $this->tenant->forceFill([
            'subscription_status' => 'expired',
        ])->save();
        $this->tenant->refresh();
        $this->dispatch('toast', message: 'Toko disuspend');
    }

    public function activate(): void
    {
        $this->tenant->forceFill([
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->addDays(30),
        ])->save();
        $this->tenant->refresh();
        $this->dispatch('toast', message: 'Toko diaktifkan');
    }

    public function extendTrial(int $days = 14): void
    {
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
        $this->dispatch('toast', message: "Trial diperpanjang $days hari");
    }

    public function with(): array
    {
        // Hitung pakai tenant_id agar tidak terpengaruh scope
        $productsCount = Product::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count();
        $salesCount    = Sale::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->count();
        $salesTotal    = (int) Sale::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->sum('total_amount');
        $users         = TenantUser::with('user')->where('tenant_id', $this->tenant->id)->get();
        $payments      = Payment::withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->latest()->limit(10)->get();

        return [
            'productsCount' => $productsCount,
            'salesCount'    => $salesCount,
            'salesTotal'    => $salesTotal,
            'users'         => $users,
            'payments'      => $payments,
            'planConfig'    => PlanLimits::plan($this->tenant->subscription_plan),
        ];
    }
};
?>

<div class="space-y-5">
    <div class="flex items-center gap-3">
        <a href="{{ route('admin.tenants') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[22px] font-semibold">{{ $tenant->name }}</h1>
            <div class="text-xs text-muted">{{ $tenant->slug }}</div>
        </div>
    </div>

    {{-- Info + actions --}}
    <div class="grid md:grid-cols-3 gap-3">
        <div class="md:col-span-2 rounded-lg bg-surface border border-line p-4">
            <div class="font-semibold mb-3">Info Toko</div>
            <dl class="grid grid-cols-2 gap-y-2 text-sm">
                <dt class="text-muted">Owner</dt>
                <dd>{{ $tenant->owner?->name }} <span class="text-muted">({{ $tenant->owner?->email }})</span></dd>
                <dt class="text-muted">HP / Alamat</dt>
                <dd>{{ $tenant->phone ?? '—' }} · {{ $tenant->address ?? '—' }}</dd>
                <dt class="text-muted">Paket</dt>
                <dd>{{ $planConfig['name'] ?? $tenant->subscription_plan }}</dd>
                <dt class="text-muted">Status</dt>
                <dd>
                    <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                        @class([
                            'bg-primary/10 text-primary' => $tenant->subscription_status === 'active',
                            'bg-info/10 text-info'        => $tenant->subscription_status === 'trial',
                            'bg-danger/10 text-danger'    => $tenant->subscription_status === 'expired',
                        ])">{{ ucfirst($tenant->subscription_status) }}</span>
                </dd>
                <dt class="text-muted">Trial / Sub berakhir</dt>
                <dd>{{ optional($tenant->trial_ends_at)->translatedFormat('d M Y') ?? optional($tenant->subscription_ends_at)->translatedFormat('d M Y') ?? '—' }}</dd>
                <dt class="text-muted">Dibuat</dt>
                <dd>{{ $tenant->created_at->translatedFormat('d M Y H:i') }}</dd>
            </dl>
        </div>

        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="font-semibold mb-3">Aksi Admin</div>
            <div class="space-y-2">
                @if($tenant->subscription_status === 'expired')
                    <button wire:click="activate"
                            wire:confirm="Aktifkan ulang toko ini dengan masa aktif 30 hari?"
                            class="tap w-full h-10 rounded-md bg-primary text-white font-medium text-sm">
                        Aktifkan Ulang
                    </button>
                @else
                    <button wire:click="suspend"
                            wire:confirm="Suspend toko ini? Mereka akan diarahkan ke halaman paket habis."
                            class="tap w-full h-10 rounded-md border border-danger text-danger font-medium text-sm">
                        Suspend Toko
                    </button>
                @endif
                <button wire:click="extendTrial(14)"
                        class="tap w-full h-10 rounded-md bg-surface-soft font-medium text-sm">
                    Perpanjang Trial 14 Hari
                </button>
            </div>
        </div>
    </div>

    {{-- Metrik usage --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Barang</div>
            <div class="text-[22px] font-semibold mt-1">{{ $productsCount }}</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Transaksi</div>
            <div class="text-[22px] font-semibold mt-1">{{ $salesCount }}</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Total Penjualan</div>
            <div class="text-[22px] font-semibold mt-1">Rp {{ number_format($salesTotal, 0, ',', '.') }}</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Pengguna</div>
            <div class="text-[22px] font-semibold mt-1">{{ $users->count() }}</div>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-3">
        {{-- Users --}}
        <div class="rounded-lg bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Pengguna Toko</div>
            <ul class="divide-y divide-line">
                @foreach($users as $tu)
                    <li class="px-4 py-2.5 flex items-center justify-between">
                        <div>
                            <div class="font-medium">{{ $tu->user?->name }}</div>
                            <div class="text-xs text-muted">{{ $tu->user?->email }}</div>
                        </div>
                        <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                            @class([
                                'bg-primary/10 text-primary' => $tu->role === 'owner',
                                'bg-info/10 text-info'        => $tu->role === 'admin',
                                'bg-surface-soft text-muted'  => $tu->role === 'kasir',
                            ])">{{ ucfirst($tu->role) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Payments --}}
        <div class="rounded-lg bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Riwayat Pembayaran</div>
            <ul class="divide-y divide-line">
                @forelse($payments as $p)
                    <li class="px-4 py-2.5 flex items-center justify-between">
                        <div>
                            <div class="font-medium">{{ PlanLimits::plan($p->plan)['name'] ?? $p->plan }}</div>
                            <div class="text-xs text-muted">{{ $p->order_id }} · {{ $p->created_at->translatedFormat('d M Y') }}</div>
                        </div>
                        <div class="text-right">
                            <div class="text-sm font-semibold">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                            <span class="text-[10px] px-2 py-0.5 rounded-full font-medium
                                @class([
                                    'bg-primary/10 text-primary' => $p->status === 'paid',
                                    'bg-warning/10 text-warning' => $p->status === 'pending',
                                    'bg-danger/10 text-danger'   => $p->status === 'failed',
                                ])">{{ ucfirst($p->status) }}</span>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-muted text-center">Belum ada pembayaran.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

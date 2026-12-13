<?php

use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\PlanLimits;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.admin')]
#[Title('Detail Akun')]
class extends Component
{
    public User $user;

    public bool $showSuspend = false;
    public string $reason = '';

    public function mount(int $id): void
    {
        $this->user = User::with(['ownedTenants' => fn ($t) => $t->orderBy('id')])->findOrFail($id);
    }

    public function suspend(): void
    {
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:255']], [], ['reason' => 'Alasan']);

        $this->user->forceFill(['suspended_at' => now(), 'suspended_reason' => trim($this->reason)])->save();
        AdminActivityLog::record('user.suspend', $this->user->email, ['alasan' => $this->user->suspended_reason], $this->user);

        $this->reset(['showSuspend', 'reason']);
        $this->dispatch('toast', message: 'Akun ditangguhkan. Session yang sedang login langsung keluar.');
    }

    public function unsuspend(): void
    {
        $reason = $this->user->suspended_reason;
        $this->user->forceFill(['suspended_at' => null, 'suspended_reason' => null])->save();
        AdminActivityLog::record('user.unsuspend', $this->user->email, ['alasan_sebelumnya' => $reason], $this->user);

        $this->dispatch('toast', message: 'Akun diaktifkan kembali.');
    }

    public function with(): array
    {
        $tenantIds = $this->user->ownedTenants->pluck('id');

        // Hitung pakai tenant_id agar tidak terpengaruh scope toko aktif
        $count = fn ($model) => $model::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return [
            'staff'       => TenantUser::with(['user', 'tenant:id,name'])->whereIn('tenant_id', $tenantIds)->where('role', '!=', 'owner')
                ->orderBy('tenant_id')->orderByRaw("CASE role WHEN 'admin' THEN 1 ELSE 2 END")->get(),
            'products'    => $count(Product::class),
            'salesTotal'  => (int) Sale::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->completed()->sum('total_amount'),
            'paidTotal'   => (int) Payment::withoutGlobalScopes()->whereIn('tenant_id', $tenantIds)->where('status', 'paid')->sum('amount'),
            'payments'    => Payment::withoutGlobalScopes()->with(['tenant:id,name', 'voucher:id,code'])->whereIn('tenant_id', $tenantIds)->latest()->limit(10)->get(),
            // Akun ini juga bisa jadi karyawan di toko orang lain
            'memberships' => TenantUser::with('tenant:id,name')->where('user_id', $this->user->id)->whereNotIn('tenant_id', $tenantIds)->get(),
            // Riwayat tindakan admin pada akun ini dan toko-tokonya
            'history'     => AdminActivityLog::with('admin:id,name')
                ->where(fn ($q) => $q->for($this->user)
                    ->orWhere(fn ($t) => $t->where('subject_type', 'tenant')->whereIn('subject_id', $tenantIds)))
                ->latest('id')->limit(20)->get(),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $tenants = $user->ownedTenants;
    $staffPer = $staff->countBy('tenant_id');
    $kpis = [
        ['store', 'Toko / outlet', $tenants->count()],
        ['users', 'Karyawan', $staff->count()],
        ['chart', 'Total penjualan', $rp($salesTotal)],
        ['wallet', 'Total dibayar', $rp($paidTotal)],
    ];
@endphp

<div class="space-y-5">
    <x-admin.ui.page-header :back="route('admin.owners')" :title="$user->name">
        <x-slot:meta>
            @if($user->isSuspended())
                <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-rose-50 text-rose-600"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Ditangguhkan</span>
            @else
                <span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>Akun aktif</span>
            @endif
            <span>{{ $user->email }}</span>
            <span>·</span>
            <span>Daftar {{ $user->created_at?->translatedFormat('j M Y') }}</span>
        </x-slot:meta>
    </x-admin.ui.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach($kpis as [$icon, $label, $value])
            <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 shrink-0 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                    <span class="text-[13px] font-semibold text-forest-900/70">{{ $label }}</span>
                </div>
                <div class="mt-4 text-[22px] sm:text-[26px] font-extrabold tracking-tight leading-none truncate">{{ $value }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid xl:grid-cols-[320px_minmax(0,1fr)] gap-3">
        {{-- Profil --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5 h-fit">
            <x-admin.ui.card-title icon="users" title="Profil akun" />
            <dl class="mt-4 space-y-3 text-[13px]">
                @foreach([
                    ['mail', 'Email', $user->email],
                    ['phone', 'No. HP', $user->phone ?: '—'],
                    ['check', 'Email terverifikasi', $user->email_verified_at ? $user->email_verified_at->translatedFormat('j M Y') : 'Belum'],
                    ['calendar', 'Terdaftar', $user->created_at?->translatedFormat('j M Y H:i')],
                ] as [$icon, $label, $value])
                    <div class="flex items-start gap-3">
                        <x-icon :name="$icon" class="w-4 h-4 mt-0.5 text-forest-900/40 shrink-0" />
                        <div class="min-w-0">
                            <dt class="text-[11px] text-forest-900/45">{{ $label }}</dt>
                            <dd class="font-medium break-words">{{ $value }}</dd>
                        </div>
                    </div>
                @endforeach
            </dl>
            {{-- Status akun --}}
            <div class="mt-4 pt-4 border-t border-forest-900/5">
                @if($user->isSuspended())
                    <div class="rounded-2xl bg-rose-50 border border-rose-200 p-3 text-[12px] text-rose-700">
                        <div class="font-semibold">Ditangguhkan sejak {{ $user->suspended_at->translatedFormat('j M Y H:i') }}</div>
                        <div class="mt-1">Alasan: {{ $user->suspended_reason }}</div>
                    </div>
                    <button type="button" wire:click="unsuspend" wire:confirm="Aktifkan kembali akun ini? Pemiliknya bisa masuk lagi."
                            class="tap mt-3 w-full h-10 rounded-full bg-forest-900 text-white text-[13px] font-semibold">Aktifkan kembali</button>
                @elseif($showSuspend)
                    <label class="block">
                        <span class="text-[12px] font-semibold text-forest-900/70">Alasan penangguhan<x-ui.req /></span>
                        <textarea wire:model="reason" rows="3" maxlength="255" placeholder="mis. laporan penipuan, tunggakan, permintaan pemilik"
                                  class="mt-1 w-full rounded-xl border border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50"></textarea>
                        @error('reason')<span data-error="reason" class="block text-[12px] text-rose-600">{{ $message }}</span>@enderror
                    </label>
                    <p class="mt-1 text-[11px] text-forest-900/45">Akun langsung keluar dan tidak bisa masuk. Karyawan tetap bisa memakai toko — untuk menghentikan toko, suspend tokonya.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button type="button" wire:click="$set('showSuspend', false)" class="tap h-10 rounded-full bg-canvas text-[13px] font-semibold">Batal</button>
                        <button type="button" wire:click="suspend" class="tap h-10 rounded-full bg-rose-600 text-white text-[13px] font-semibold">Tangguhkan</button>
                    </div>
                @else
                    <button type="button" wire:click="$set('showSuspend', true)"
                            class="tap w-full h-10 rounded-full border border-rose-200 text-rose-600 hover:bg-rose-50 text-[13px] font-semibold">Tangguhkan akun</button>
                @endif
            </div>

            @if($memberships->isNotEmpty())
                <div class="mt-4 pt-4 border-t border-forest-900/5 text-[12px] text-forest-900/60">
                    Juga terdaftar sebagai karyawan di:
                    @foreach($memberships as $m)
                        <a href="{{ route('admin.tenant.detail', $m->tenant_id) }}" wire:navigate class="font-semibold underline">{{ $m->tenant?->name }}</a>
                        (<x-admin.ui.role-badge :role="$m->role" />)@if(! $loop->last),@endif
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Toko --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="store" title="Toko yang didaftarkan" />
            @if($tenants->isEmpty())
                <div class="mt-4 rounded-2xl border border-dashed border-forest-900/15 p-6 text-center text-[13px] text-forest-900/50">
                    Akun ini sudah daftar tapi belum menyelesaikan pembuatan toko.
                </div>
            @else
                <div class="mt-4 grid md:grid-cols-2 gap-3">
                    @foreach($tenants as $t)
                        @php $end = $t->isOnTrial() ? $t->trial_ends_at : $t->subscription_ends_at; @endphp
                        <a href="{{ route('admin.tenant.detail', $t->id) }}" wire:navigate
                           class="block rounded-2xl border border-forest-900/5 bg-canvas/60 hover:bg-zest-soft/60 p-4 transition">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-semibold truncate">{{ $t->name }}</div>
                                    <div class="text-[12px] text-forest-900/50 truncate">{{ $t->address ?: 'Alamat belum diisi' }}</div>
                                </div>
                                <x-admin.ui.status-badge :tenant="$t" />
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                <x-admin.ui.type-badge :tenant="$t" />
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-white">{{ PlanLimits::plan($t->subscription_plan)['name'] ?? $t->subscription_plan }}</span>
                                @if($loop->first && $tenants->count() > 1)<span class="text-[11px] font-semibold px-2 py-0.5 rounded-full bg-white text-forest-900/50">Outlet utama</span>@endif
                            </div>
                            <div class="mt-3 grid grid-cols-3 gap-2 text-[12px]">
                                <div><div class="text-forest-900/45">Karyawan</div><div class="font-semibold">{{ $staffPer[$t->id] ?? 0 }}</div></div>
                                <div><div class="text-forest-900/45">Barang</div><div class="font-semibold">{{ $products[$t->id] ?? 0 }}</div></div>
                                <div><div class="text-forest-900/45">Berakhir</div><div class="font-semibold">{{ $end?->translatedFormat('j M Y') ?? '—' }}</div></div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <div class="grid xl:grid-cols-2 gap-3">
        {{-- Karyawan --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="users" title="Karyawan">
                <span class="text-[12px] text-forest-900/45">Dibuat oleh owner</span>
            </x-admin.ui.card-title>
            <div class="mt-4 -mx-5 overflow-x-auto">
                <table class="w-full text-[13px] min-w-[480px]">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                            <th class="px-5 py-2 font-semibold">Nama</th><th class="py-2 font-semibold">Peran</th>
                            <th class="py-2 font-semibold">Toko</th><th class="px-5 py-2 font-semibold text-right">Ditambahkan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($staff as $s)
                            <tr class="border-t border-forest-900/5">
                                <td class="px-5 py-2.5">
                                    <div class="font-medium">{{ $s->user?->name }}</div>
                                    <div class="text-[12px] text-forest-900/50">{{ $s->user?->email }}</div>
                                </td>
                                <td class="py-2.5"><x-admin.ui.role-badge :role="$s->role" /></td>
                                <td class="py-2.5 text-forest-900/70">{{ $s->tenant?->name }}</td>
                                <td class="px-5 py-2.5 text-right text-forest-900/50 whitespace-nowrap">{{ $s->created_at?->translatedFormat('j M Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-6 text-center text-forest-900/50">Belum ada karyawan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Pembayaran --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="wallet" title="Pembayaran langganan" />
            <x-admin.ui.payment-list :payments="$payments" show-tenant class="mt-4" />
        </div>
    </div>

    <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
        <x-admin.ui.card-title icon="history" title="Riwayat tindakan admin">
            <span class="text-[12px] text-forest-900/45">Akun & tokonya</span>
        </x-admin.ui.card-title>
        <x-admin.ui.history :logs="$history" class="mt-4" />
    </div>
</div>

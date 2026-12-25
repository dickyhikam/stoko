<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\PlanLimits;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

new
#[Layout('components.layouts.admin')]
#[Title('Daftar Toko')]
class extends Component
{
    use WithPagination;

    // #[Url]: pencarian dari top bar admin (?q=...) langsung terisi
    #[Url(as: 'q')]
    public string $search = '';
    #[Url(as: 'saring', except: 'all')]
    public string $filter = 'all'; // all | active | trial | free | expired, dari Dashboard: ending | awaiting | refunded

    public function updating($name)
    {
        if (in_array($name, ['search', 'filter'])) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $q = Tenant::query()->with('owner')->latest();

        if ($this->search !== '') {
            $q->where(function ($qq) {
                $qq->where('name', 'like', '%'.$this->search.'%')
                   ->orWhereHas('owner', fn($oo) => $oo->where('email', 'like', '%'.$this->search.'%')->orWhere('name', 'like', '%'.$this->search.'%'));
            });
        }

        // Kelompok yang sama dengan Dashboard: setiap toko masuk Aktif atau Terkunci, tidak keduanya
        $group = fn ($q, string $key) => match ($key) {
            'active'   => $q->whereActive(),
            'trial'    => $q->whereActive()->where('subscription_plan', 'trial'),
            'free'     => $q->whereActive()->where('subscription_plan', PlanLimits::FREE),
            'expired'  => $q->whereNot(fn ($w) => $w->whereActive()),
            'ending'   => $q->whereTrialEnding(),
            'refunded' => $q->whereRefunded(),
            'awaiting' => $q->whereHas('payments', fn ($p) => $p->withoutGlobalScope('tenant')->where('status', 'pending')),
            default    => $q,
        };
        $group($q, $this->filter);

        $tenants = $q->paginate(20);

        return [
            'tenants' => $tenants,
            'staff'   => TenantUser::whereIn('tenant_id', $tenants->pluck('id'))->where('role', '!=', 'owner')
                ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id'),
            'counts'  => collect(['all', 'active', 'trial', 'free', 'expired'])
                ->mapWithKeys(fn ($k) => [$k => $group(Tenant::query(), $k)->count()]),
        ];
    }
};
?>

<div class="space-y-5">
    <x-admin.ui.page-header icon="store" title="Daftar Toko" subtitle="Semua toko & warung yang terdaftar di Tosellba.">
        <div class="relative w-full sm:w-72">
            <x-icon name="search" class="w-4 h-4 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input aria-label="Cari usaha" type="search" wire:model.live.debounce.300ms="search" placeholder="Nama toko, owner, atau email…"
                   class="w-full h-10 pl-10 pr-4 rounded-full border border-forest-900/5 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50">
        </div>
    </x-admin.ui.page-header>

    {{-- Ringkasan sekaligus filter --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3">
        @foreach([
            ['all', 'Semua toko', 'store', 'bg-canvas text-forest-900/70'],
            ['active', 'Aktif', 'check', 'bg-emerald-50 text-emerald-700'],
            ['trial', 'Sedang trial', 'hourglass', 'bg-zest-soft text-forest-800'],
            ['free', 'Paket Gratis', 'gift', 'bg-sky-50 text-sky-700'],
            ['expired', 'Expired & suspend', 'ban', 'bg-rose-50 text-rose-600'],
        ] as [$k, $label, $icon, $tone])
            <button type="button" wire:click="$set('filter', '{{ $k }}')"
                    class="tap text-left rounded-2xl p-5 border transition
                           {{ $filter === $k ? 'bg-forest-900 border-forest-900 text-white' : 'bg-white border-forest-900/5 hover:border-forest-900/15' }}">
                <div class="flex items-center justify-between">
                    <span class="w-9 h-9 rounded-xl flex items-center justify-center {{ $filter === $k ? 'bg-white/10 text-zest' : $tone }}"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                    @if($filter === $k)<span class="text-[11px] font-semibold text-zest">Ditampilkan</span>@endif
                </div>
                <div class="mt-4 text-[28px] font-extrabold tracking-tight leading-none">{{ $counts[$k] }}</div>
                <div class="mt-1 text-[13px] {{ $filter === $k ? 'text-white/60' : 'text-forest-900/50' }}">{{ $label }}</div>
            </button>
        @endforeach
    </div>

    @if($extra = ['ending' => 'Trial habis dalam 3 hari', 'awaiting' => 'Punya tagihan yang belum dibayar', 'refunded' => 'Uang paketnya sudah dikembalikan, tetapi masih aktif'][$filter] ?? null)
        <div class="flex items-center justify-between gap-3 rounded-2xl bg-zest-soft px-4 py-3 text-[13px]">
            <span><span class="font-semibold">{{ $extra }}</span> · {{ $tenants->total() }} toko</span>
            <button type="button" wire:click="$set('filter', 'all')" class="tap shrink-0 font-semibold underline">Tampilkan semua</button>
        </div>
    @endif

    <div class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[860px]">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                        <th class="px-5 py-3 font-semibold">Toko</th>
                        <th class="py-3 font-semibold">Pemilik</th>
                        <th class="py-3 font-semibold">Paket</th>
                        <th class="py-3 font-semibold">Status</th>
                        <th class="py-3 font-semibold text-center">Karyawan</th>
                        <th class="py-3 font-semibold">Berakhir</th>
                        <th class="py-3 font-semibold">Daftar</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($tenants as $t)
                        @php
                            $end = $t->isOnTrial() ? $t->trial_ends_at : $t->subscription_ends_at;
                            $left = $end ? (int) now()->startOfDay()->diffInDays($end->copy()->startOfDay(), false) : null;
                            $url = route('admin.tenant.detail', $t->id);
                        @endphp
                        <tr class="group border-t border-forest-900/5 hover:bg-canvas/60 cursor-pointer align-middle"
                            x-data @click="$event.target.closest('a') || Livewire.navigate('{{ $url }}')">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-10 h-10 shrink-0 rounded-2xl bg-forest-900 text-zest font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <a href="{{ $url }}" wire:navigate class="block font-semibold truncate group-hover:underline">{{ $t->name }}</a>
                                        <div class="mt-0.5"><x-admin.ui.type-badge :tenant="$t" /></div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 max-w-[220px]">
                                <div class="font-medium truncate">{{ $t->owner?->name ?? '—' }}</div>
                                <div class="text-[12px] text-forest-900/50 truncate">{{ $t->owner?->email }}</div>
                            </td>
                            <td class="py-3 font-medium">{{ PlanLimits::plan($t->subscription_plan)['name'] ?? $t->subscription_plan }}</td>
                            <td class="py-3"><x-admin.ui.status-badge :tenant="$t" /></td>
                            <td class="py-3 text-center font-semibold">{{ $staff[$t->id] ?? 0 }}</td>
                            <td class="py-3 whitespace-nowrap">
                                <div>{{ $end?->translatedFormat('j M Y') ?? '—' }}</div>
                                @if($left !== null && $t->subscription_status !== 'expired')
                                    <div class="text-[11px] font-semibold {{ $left <= 3 ? 'text-amber-600' : 'text-forest-900/45' }}">{{ $left >= 0 ? 'sisa '.$left.' hari' : 'lewat' }}</div>
                                @endif
                            </td>
                            <td class="py-3 text-forest-900/50 whitespace-nowrap">{{ $t->created_at->translatedFormat('j M Y') }}</td>
                            <td class="px-5 py-3 text-right">
                                <span class="inline-flex w-8 h-8 rounded-full bg-canvas group-hover:bg-zest text-forest-900 items-center justify-center transition">
                                    <x-icon name="arrow-up-right" class="w-4 h-4" stroke="2.2" />
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-12 text-center text-forest-900/50">Tidak ada toko yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($tenants->hasPages())
        <div>{{ $tenants->links() }}</div>
    @endif
</div>

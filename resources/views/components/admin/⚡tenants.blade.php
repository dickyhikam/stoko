<?php

use App\Models\Tenant;
use App\Support\PlanLimits;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new
#[Layout('components.layouts.admin')]
#[Title('Daftar Toko')]
class extends Component
{
    use WithPagination;

    public string $search = '';
    public string $filter = 'all'; // all | active | expired | trial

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
                   ->orWhereHas('owner', fn($oo) => $oo->where('email', 'like', '%'.$this->search.'%'));
            });
        }

        if ($this->filter === 'active') {
            $q->where('subscription_status', '!=', 'expired');
        } elseif ($this->filter === 'expired') {
            $q->where('subscription_status', 'expired');
        } elseif ($this->filter === 'trial') {
            $q->where('subscription_plan', 'trial');
        }

        return [
            'tenants' => $q->paginate(20),
            'plans'   => PlanLimits::plans(),
        ];
    }
};
?>

<div class="space-y-4">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div>
            <h1 class="text-[24px] font-semibold">Daftar Toko</h1>
            <p class="text-muted text-sm">{{ $tenants->total() }} toko</p>
        </div>
        <div class="relative md:w-72">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama / email owner…"
                   class="w-full h-10 pl-9 pr-3 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
            <svg class="w-4 h-4 text-muted absolute left-3 top-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
        </div>
    </div>

    {{-- Filter pills --}}
    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach([['all','Semua'],['active','Aktif'],['expired','Expired'],['trial','Trial']] as [$k, $l])
            <button wire:click="$set('filter', '{{ $k }}')"
                    class="tap shrink-0 h-8 px-3 rounded-full text-sm font-medium
                           {{ $filter === $k ? 'bg-primary text-white' : 'bg-surface border border-line text-ink' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    {{-- Tabel (desktop) / card (mobile) --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden">
        <div class="hidden md:grid grid-cols-12 px-4 py-2.5 text-xs font-medium text-muted bg-surface-soft border-b border-line">
            <div class="col-span-3">Nama Toko</div>
            <div class="col-span-3">Owner</div>
            <div class="col-span-2">Paket</div>
            <div class="col-span-2">Status</div>
            <div class="col-span-2">Dibuat</div>
        </div>

        <div class="divide-y divide-line">
            @forelse($tenants as $t)
                <a href="{{ route('admin.tenant.detail', $t->id) }}"
                   class="tap block md:grid md:grid-cols-12 px-4 py-3 hover:bg-surface-soft">
                    <div class="md:col-span-3 font-medium">{{ $t->name }}</div>
                    <div class="md:col-span-3 text-sm text-muted truncate">{{ $t->owner?->email }}</div>
                    <div class="md:col-span-2 text-sm">{{ $plans[$t->subscription_plan]['name'] ?? $t->subscription_plan }}</div>
                    <div class="md:col-span-2 mt-1 md:mt-0">
                        <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                            @class([
                                'bg-primary/10 text-primary' => $t->subscription_status === 'active',
                                'bg-info/10 text-info'        => $t->subscription_status === 'trial',
                                'bg-danger/10 text-danger'    => $t->subscription_status === 'expired',
                            ])">
                            {{ ucfirst($t->subscription_status) }}
                        </span>
                    </div>
                    <div class="md:col-span-2 text-xs text-muted mt-1 md:mt-0">{{ $t->created_at->translatedFormat('d M Y') }}</div>
                </a>
            @empty
                <div class="px-4 py-8 text-center text-muted text-sm">Tidak ada toko cocok.</div>
            @endforelse
        </div>
    </div>

    @if($tenants->hasPages())
        <div>{{ $tenants->links() }}</div>
    @endif
</div>

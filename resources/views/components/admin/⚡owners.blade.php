<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\PlanLimits;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.admin')]
#[Title('Pendaftar')]
class extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';
    public string $filter = 'all'; // all | owner | no_store | suspended

    public function updating($name)
    {
        if (in_array($name, ['search', 'filter'])) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        // Pendaftar = pemilik toko + akun yang daftar tapi belum membuat toko.
        // Kasir/admin toko dibuat owner, jadi tidak dihitung sebagai pendaftar.
        $owners = Tenant::query()->select('owner_user_id');
        $members = TenantUser::query()->select('user_id');

        $q = User::query()
            ->where(fn ($w) => match ($this->filter) {
                'owner'    => $w->whereIn('id', $owners),
                'no_store' => $w->whereNotIn('id', $members)->whereNotIn('id', $owners),
                // Termasuk karyawan yang ditangguhkan, supaya semua akun tertangguh terlihat
                'suspended' => $w->whereNotNull('suspended_at'),
                default    => $w->whereIn('id', $owners)->orWhere(fn ($n) => $n->whereNotIn('id', $members)),
            })
            ->with(['ownedTenants' => fn ($t) => $t->orderBy('id')])
            ->latest();

        if ($this->search !== '') {
            $s = '%'.$this->search.'%';
            $q->where(fn ($w) => $w->where('name', 'like', $s)->orWhere('email', 'like', $s)->orWhere('phone', 'like', $s)
                ->orWhereHas('ownedTenants', fn ($t) => $t->where('name', 'like', $s)));
        }

        $users = $q->paginate(20);

        // Jumlah karyawan (admin toko + kasir) per pemilik, satu query untuk satu halaman
        $tenantIds = $users->getCollection()->flatMap->ownedTenants->pluck('id');
        $staffPerTenant = TenantUser::whereIn('tenant_id', $tenantIds)->where('role', '!=', 'owner')
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return [
            'users'          => $users,
            'staffPerTenant' => $staffPerTenant,
            'counts'         => [
                'all'      => User::whereIn('id', $owners)->orWhere(fn ($n) => $n->whereNotIn('id', $members))->count(),
                'owner'    => User::whereIn('id', $owners)->count(),
                'no_store' => User::whereNotIn('id', $members)->whereNotIn('id', $owners)->count(),
                'suspended' => User::whereNotNull('suspended_at')->count(),
            ],
        ];
    }
};
?>

<div class="space-y-5">
    <x-admin.ui.page-header icon="users" title="Pendaftar"
        subtitle="Siapa yang mendaftar, toko yang dibuat, dan jumlah karyawannya.">
        <div class="relative w-full sm:w-72">
            <x-icon name="search" class="w-4 h-4 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input aria-label="Cari pendaftar" type="search" wire:model.live.debounce.300ms="search" placeholder="Nama, email, HP, atau toko…"
                   class="w-full h-10 pl-10 pr-4 rounded-full border border-forest-900/5 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50">
        </div>
    </x-admin.ui.page-header>

    <div class="flex gap-2 overflow-x-auto pb-1">
        @foreach([['all', 'Semua'], ['owner', 'Punya toko'], ['no_store', 'Belum buat toko'], ['suspended', 'Ditangguhkan']] as [$k, $l])
            <button type="button" wire:click="$set('filter', '{{ $k }}')"
                    class="tap shrink-0 h-9 px-3.5 rounded-lg text-[13px] font-medium inline-flex items-center gap-1.5 transition
                           {{ $filter === $k ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/5 text-forest-900/60 hover:text-forest-900' }}">
                {{ $l }} <span class="text-[11px] {{ $filter === $k ? 'text-zest' : 'text-forest-900/40' }}">{{ $counts[$k] }}</span>
            </button>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[760px]">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                        <th class="px-5 py-3 font-semibold">Pendaftar</th>
                        <th class="py-3 font-semibold">No. HP</th>
                        <th class="py-3 font-semibold">Toko / outlet</th>
                        <th class="py-3 font-semibold text-center">Karyawan</th>
                        <th class="px-5 py-3 font-semibold text-right">Daftar</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        @php $staff = $u->ownedTenants->sum(fn ($t) => $staffPerTenant[$t->id] ?? 0); @endphp
                        <tr class="border-t border-forest-900/5 hover:bg-canvas/60 align-middle">
                            <td class="px-5 py-3">
                                <a href="{{ route('admin.owner.detail', $u->id) }}" wire:navigate class="flex items-center gap-3 group">
                                    <span class="w-9 h-9 shrink-0 rounded-full bg-zest text-forest-900 font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($u->name, 0, 1)) }}</span>
                                    <span class="min-w-0">
                                        <span class="block font-semibold group-hover:underline truncate">{{ $u->name }}
                                            @if($u->isSuspended())<span class="ml-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-lg bg-rose-50 text-rose-600 no-underline">Ditangguhkan</span>@endif
                                        </span>
                                        <span class="block text-[12px] text-forest-900/50 truncate">{{ $u->email }}</span>
                                    </span>
                                </a>
                            </td>
                            <td class="py-3 text-forest-900/60 whitespace-nowrap">{{ $u->phone ?: '—' }}</td>
                            <td class="py-3">
                                @if($u->ownedTenants->isEmpty())
                                    <span class="text-[12px] text-amber-700 bg-amber-50 px-2 py-0.5 rounded-lg font-semibold">Belum buat toko</span>
                                @else
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($u->ownedTenants->take(3) as $t)
                                            <a href="{{ route('admin.tenant.detail', $t->id) }}" wire:navigate
                                               class="inline-flex items-center gap-1.5 h-7 pl-2.5 pr-1 rounded-full bg-canvas hover:bg-zest-soft text-[12px] font-medium">
                                                {{ $t->name }}
                                                <span class="text-[10px] text-forest-900/50">{{ PlanLimits::plan($t->subscription_plan)['name'] ?? $t->subscription_plan }}</span>
                                                <x-admin.ui.status-badge :tenant="$t" />
                                            </a>
                                        @endforeach
                                        @if($u->ownedTenants->count() > 3)
                                            <span class="h-7 px-2.5 rounded-lg bg-canvas text-[12px] text-forest-900/50 inline-flex items-center">+{{ $u->ownedTenants->count() - 3 }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 text-center font-semibold">{{ $staff }}</td>
                            <td class="px-5 py-3 text-right text-forest-900/50 whitespace-nowrap">{{ $u->created_at?->translatedFormat('j M Y') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-forest-900/50">Tidak ada pendaftar yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if($users->hasPages())
        <div>{{ $users->links() }}</div>
    @endif
</div>

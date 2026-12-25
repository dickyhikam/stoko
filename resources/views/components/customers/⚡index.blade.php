<?php

use App\Models\Customer;
use App\Models\LoyaltyProgram;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Pelanggan')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    // Form
    public bool $showForm = false;
    public string $name = '';
    public string $phone = '';
    public string $note = '';

    // Program poin member
    public bool $loyaltyOpen = false;
    public bool $loyaltyActive = false;
    public string $earnPer = '10000';
    public string $pointValue = '100';
    public string $minRedeem = '10';

    public function mount(): void
    {
        $p = LoyaltyProgram::current();
        $this->fill([
            'loyaltyActive' => $p->is_active, 'earnPer' => (string) $p->earn_per,
            'pointValue' => (string) $p->point_value, 'minRedeem' => (string) $p->min_redeem,
        ]);
    }

    public function saveLoyalty(): void
    {
        $this->validate([
            'earnPer'    => ['required', 'integer', 'min:1000', 'max:10000000'],
            'pointValue' => ['required', 'integer', 'min:1', 'max:1000000'],
            'minRedeem'  => ['required', 'integer', 'min:1', 'max:100000'],
        ], [], ['earnPer' => 'Belanja per poin', 'pointValue' => 'Nilai 1 poin', 'minRedeem' => 'Minimal tukar']);

        LoyaltyProgram::current()->update([
            'is_active' => $this->loyaltyActive, 'earn_per' => (int) $this->earnPer,
            'point_value' => (int) $this->pointValue, 'min_redeem' => (int) $this->minRedeem,
        ]);
        $this->loyaltyOpen = false;
        $this->dispatch('toast', message: $this->loyaltyActive ? 'Poin member aktif' : 'Poin member dimatikan');
    }

    public function updating($name)
    {
        if ($name === 'search') $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->reset(['name', 'phone', 'note']);
        $this->resetErrorBag();
        $this->showForm = true;
    }

    public function save(): void
    {
        Customer::create($this->validate(Customer::rules(), [], Customer::FIELDS));
        $this->dispatch('toast', message: 'Pelanggan ditambahkan');
        $this->showForm = false;
    }

    public function with(): array
    {
        $q = Customer::query()->orderBy('name');
        if ($this->search !== '') {
            $q->where(function ($qq) {
                $qq->where('name', 'like', '%'.$this->search.'%')
                   ->orWhere('phone', 'like', '%'.$this->search.'%');
            });
        }

        $totalDebt = (int) Customer::sum('debt_balance');

        return [
            'customers'   => $q->paginate(20),
            'totalDebt'   => $totalDebt,
            'canUseDebt'  => PlanLimits::can(TenantContext::current(), 'customer_debt'),
            'loyalty'     => LoyaltyProgram::active(),
            'canManage'   => TenantContext::hasRole(['owner', 'admin']),
        ];
    }
};
?>

<div class="space-y-3">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a aria-label="Kembali" href="{{ route('more') }}" class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[24px] font-bold tracking-[-0.02em]">Pelanggan</h1>
        </div>
        <button wire:click="openCreate" class="tap h-10 px-3 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-medium text-sm">+ Tambah</button>
    </div>

    {{-- Total hutang --}}
    @if($canUseDebt)
        <div class="rounded-lg bg-warning/10 border border-warning/20 p-4 flex items-center justify-between">
            <div>
                <div class="text-xs text-warning font-medium">Total Hutang Pelanggan</div>
                <div class="text-[11px] text-muted mt-0.5">Semua hutang yang belum lunas</div>
            </div>
            <div class="text-lg font-semibold text-warning">Rp {{ number_format($totalDebt, 0, ',', '.') }}</div>
        </div>
    @else
        <a href="{{ route('more.plan') }}" class="block rounded-lg bg-info/10 border border-info/20 p-3 text-sm text-info">
            Mencatat hutang pelanggan tersedia di <strong>{{ PlanLimits::label() }}</strong>. <span class="underline">Naikkan paket</span>.
        </a>
    @endif

    {{-- Poin member --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 p-4">
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="font-semibold text-sm">Poin member {!! $loyalty ? '<span class="ml-1 px-2 py-0.5 rounded-lg bg-zest-soft text-forest-800 text-[11px] font-bold">AKTIF</span>' : '<span class="ml-1 text-[11px] text-muted">mati</span>' !!}</div>
                <div class="text-xs text-muted">
                    @if($loyalty)
                        Belanja Rp {{ number_format($loyalty->earn_per, 0, ',', '.') }} = 1 poin · 1 poin = Rp {{ number_format($loyalty->point_value, 0, ',', '.') }} · tukar min. {{ $loyalty->min_redeem }} poin
                    @else
                        Pelanggan dapat poin setiap belanja, lalu ditukar jadi potongan di kasir.
                    @endif
                </div>
            </div>
            @if($canManage)
                <button type="button" wire:click="$toggle('loyaltyOpen')" class="tap shrink-0 h-9 px-3 rounded-xl border border-forest-900/15 text-sm font-semibold">Atur</button>
            @endif
        </div>
        @if($loyaltyOpen && $canManage)
            <form novalidate wire:submit="saveLoyalty" class="mt-3 pt-3 border-t border-line space-y-3">
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" wire:model="loyaltyActive" class="w-[18px] h-[18px] rounded-md border-forest-900/20 text-forest-900 focus:ring-zest focus:ring-offset-0">
                    Aktifkan poin member
                </label>
                <div class="grid grid-cols-3 gap-2">
                    @foreach([['earnPer', 'Belanja per 1 poin (Rp)'], ['pointValue', 'Nilai 1 poin (Rp)'], ['minRedeem', 'Minimal tukar (poin)']] as [$f, $l])
                        <label class="block"><span class="text-[11px] text-muted">{{ $l }}<x-ui.req /></span>
                            <input type="number" min="1" wire:model="{{ $f }}" class="mt-1 w-full h-10 rounded-xl border-forest-900/10 text-sm focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                            @error($f) <span data-error="{{ $f }}" class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-muted">Contoh bawaan: belanja Rp 10.000 dapat 1 poin, 1 poin = Rp 100 → kembali 1% ke pelanggan.</p>
                <button type="submit" class="tap w-full h-10 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
            </form>
        @endif
    </div>

    {{-- Search --}}
    <div class="relative">
        <input aria-label="Cari pelanggan" type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama / HP…"
               class="w-full h-12 pl-10 pr-4 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
        <svg class="w-5 h-5 text-muted absolute left-3 top-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
    </div>

    {{-- List --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($customers as $c)
            <a href="{{ route('customers.detail', $c->id) }}" wire:navigate
               class="tap flex items-center gap-3 px-4 py-3 hover:bg-surface-soft transition-colors">
                <div class="w-10 h-10 rounded-full bg-surface-soft text-ink flex items-center justify-center font-bold shrink-0">
                    {{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium truncate">{{ $c->name }}</div>
                    <div class="text-xs text-muted truncate">{{ $c->phone ?: 'Tanpa nomor HP' }}</div>
                </div>
                @if($loyalty && $c->points > 0)
                    <span class="shrink-0 px-2 py-0.5 rounded-lg bg-zest-soft text-forest-800 text-[11px] font-bold">{{ number_format($c->points, 0, ',', '.') }} poin</span>
                @endif
                @if($c->debt_balance > 0)
                    <div class="text-right shrink-0">
                        <div class="text-[11px] text-muted">Hutang</div>
                        <div class="font-semibold text-warning text-sm">Rp {{ number_format($c->debt_balance, 0, ',', '.') }}</div>
                    </div>
                @endif
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-muted shrink-0"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada pelanggan.</div>
        @endforelse
    </div>

    @if($customers->hasPages())
        <div>{{ $customers->links() }}</div>
    @endif

    @include('partials.customers.form', ['title' => 'Tambah Pelanggan'])
</div>

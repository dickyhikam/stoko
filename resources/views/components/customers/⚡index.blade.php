<?php

use App\Models\Customer;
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
    public ?int $editingId = null;
    public string $name = '';
    public string $phone = '';
    public string $note = '';

    public function updating($name)
    {
        if ($name === 'search') $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'phone', 'note']);
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $c = Customer::findOrFail($id);
        $this->editingId = $c->id;
        $this->name = $c->name;
        $this->phone = (string) $c->phone;
        $this->note = (string) $c->note;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'  => ['required', 'string', 'min:2'],
            'phone' => ['nullable', 'string', 'max:30'],
            'note'  => ['nullable', 'string', 'max:200'],
        ], [], ['name' => 'Nama']);

        if ($this->editingId) {
            Customer::findOrFail($this->editingId)->update($data);
            $this->dispatch('toast', message: 'Pelanggan diperbarui');
        } else {
            Customer::create($data);
            $this->dispatch('toast', message: 'Pelanggan ditambahkan');
        }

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
        ];
    }
};
?>

<div class="space-y-3">
    {{-- Header --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a href="{{ route('more') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[22px] font-semibold">Pelanggan</h1>
        </div>
        <button wire:click="openCreate" class="tap h-10 px-3 rounded-md bg-primary text-white font-medium text-sm">+ Tambah</button>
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
            Pelanggan + hutang adalah fitur paket <strong>Pro</strong>. <span class="underline">Naikkan paket</span>.
        </a>
    @endif

    {{-- Search --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama / HP…"
               class="w-full h-11 pl-10 pr-4 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        <svg class="w-5 h-5 text-muted absolute left-3 top-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
    </div>

    {{-- List --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @forelse($customers as $c)
            <a href="{{ route('customers.detail', $c->id) }}" wire:navigate
               class="tap flex items-center gap-3 px-4 py-3 hover:bg-surface-soft transition-colors">
                <div class="w-10 h-10 rounded-full bg-surface-soft text-ink flex items-center justify-center font-bold shrink-0">
                    {{ strtoupper(substr($c->name, 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium truncate">{{ $c->name }}</div>
                    <div class="text-xs text-muted truncate">{{ $c->phone ?: 'Tanpa nomor HP' }}</div>
                </div>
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

    {{-- Form modal --}}
    <div x-data x-show="$wire.showForm" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40">
        <div x-show="$wire.showForm"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showForm = false"
             class="w-full sm:max-w-md bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">
            <div class="px-5 py-3 border-b border-line font-semibold">
                {{ $editingId ? 'Ubah Pelanggan' : 'Tambah Pelanggan' }}
            </div>
            <form wire:submit="save" class="px-5 py-4 space-y-3">
                <label class="block"><span class="text-sm font-medium">Nama</span>
                    <input type="text" wire:model.blur="name" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                    @error('name') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-sm font-medium">Nomor HP <span class="text-muted text-xs font-normal">(opsional)</span></span>
                    <input type="tel" wire:model.blur="phone" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                </label>
                <label class="block"><span class="text-sm font-medium">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
                    <input type="text" wire:model.blur="note" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-md bg-primary text-white font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

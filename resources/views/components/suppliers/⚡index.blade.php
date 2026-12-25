<?php

use App\Models\Supplier;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Supplier')]
class extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public ?float $latitude = null;
    public ?float $longitude = null;
    public string $note = '';

    public function updating(string $name): void
    {
        if ($name === 'search') $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'phone', 'address', 'latitude', 'longitude', 'note']);
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $s = Supplier::findOrFail($id);
        $this->editingId = $s->id;
        $this->name = $s->name;
        $this->phone = (string) $s->phone;
        $this->address = (string) $s->address;
        $this->latitude = $s->latitude !== null ? (float) $s->latitude : null;
        $this->longitude = $s->longitude !== null ? (float) $s->longitude : null;
        $this->note = (string) $s->note;
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'    => ['required', 'string', 'min:2', 'max:80'],
            'phone'   => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:200'],
            'latitude'       => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'      => ['nullable', 'numeric', 'between:-180,180'],
            'note'    => ['nullable', 'string', 'max:200'],
        ], [], ['name' => 'Nama supplier']);

        if ($this->editingId) {
            Supplier::findOrFail($this->editingId)->update($data);
            $this->dispatch('toast', message: 'Supplier diperbarui');
        } else {
            Supplier::create($data);
            $this->dispatch('toast', message: 'Supplier ditambahkan');
        }

        $this->showForm = false;
    }

    public function delete(int $id): void
    {
        $s = Supplier::findOrFail($id);
        $s->delete();
        $this->dispatch('toast', message: 'Supplier dihapus');
    }

    public function with(): array
    {
        $q = Supplier::query()->orderBy('name');
        if ($this->search !== '') {
            $q->where(function ($qq) {
                $qq->where('name', 'like', '%'.$this->search.'%')
                   ->orWhere('phone', 'like', '%'.$this->search.'%');
            });
        }

        return ['suppliers' => $q->paginate(20)];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a aria-label="Kembali" href="{{ route('more') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[24px] font-bold tracking-[-0.02em]">Supplier</h1>
        </div>
        <button wire:click="openCreate" class="tap h-10 px-3 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-sm font-medium">+ Tambah</button>
    </div>

    <div class="relative">
        <input aria-label="Cari supplier" type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama / HP…"
               class="w-full h-12 pl-10 pr-4 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
        <svg class="w-5 h-5 text-muted absolute left-3 top-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
    </div>

    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($suppliers as $s)
            <div class="px-4 py-3 flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-ink flex items-center justify-center font-bold shrink-0">
                    {{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium truncate">{{ $s->name }}</div>
                    <div class="text-xs text-muted truncate">{{ $s->phone ?: '—' }}{{ $s->address ? ' · '.$s->address : '' }}</div>
                </div>
                <button wire:click="openEdit({{ $s->id }})" class="tap h-9 px-3 rounded-md border border-line text-ink text-xs font-medium">Ubah</button>
                <button wire:click="delete({{ $s->id }})" wire:confirm="Hapus {{ $s->name }} dari daftar supplier? Pembelian lama tetap mencatat namanya." aria-label="Hapus {{ $s->name }}"
                        class="tap w-9 h-9 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-danger flex items-center justify-center">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 7h16M9 7V4h6v3m-7 0v13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </button>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada supplier.</div>
        @endforelse
    </div>

    @if($suppliers->hasPages())
        <div>{{ $suppliers->links() }}</div>
    @endif

    {{-- Form modal --}}
    <div x-data x-show="$wire.showForm" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50">
        <div x-show="$wire.showForm"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showForm = false"
             class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 text-[17px] font-bold tracking-[-0.01em]">
                {{ $editingId ? 'Ubah Supplier' : 'Tambah Supplier' }}
            </div>
            <form novalidate wire:submit="save" class="px-5 py-4 space-y-3">
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                    <input type="text" wire:model.blur="name" maxlength="80" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nomor HP</span>
                    <input type="tel" wire:model.blur="phone" maxlength="30" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                </label>
                <x-ui.address-map label="Alamat supplier" />
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Catatan</span>
                    <input type="text" wire:model.blur="note" maxlength="200" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

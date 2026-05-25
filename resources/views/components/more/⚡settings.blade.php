<?php

use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Pengaturan Toko')]
class extends Component
{
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public string $receipt_footer = '';

    public function mount(): void
    {
        $t = TenantContext::current();
        $this->name = $t->name;
        $this->phone = (string) $t->phone;
        $this->address = (string) $t->address;
        $this->receipt_footer = (string) $t->receipt_footer;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'           => ['required', 'string', 'min:2'],
            'phone'          => ['nullable', 'string', 'max:30'],
            'address'        => ['nullable', 'string', 'max:200'],
            'receipt_footer' => ['nullable', 'string', 'max:300'],
        ], [], [
            'name'           => 'Nama toko',
            'receipt_footer' => 'Pesan bawah struk',
        ]);

        // Empty string → null biar konsisten
        $data['receipt_footer'] = trim($data['receipt_footer'] ?? '') ?: null;

        $t = TenantContext::current();
        $t->update($data);

        $this->dispatch('toast', message: 'Pengaturan tersimpan');
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Pengaturan Toko</h1>
    </div>

    <form wire:submit="save" class="rounded-lg bg-surface border border-line p-4 space-y-3">
        <label class="block">
            <span class="text-sm font-medium">Nama toko</span>
            <input type="text" wire:model.blur="name" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
            @error('name') <span class="text-danger text-xs">{{ $message }}</span> @enderror
        </label>

        <label class="block">
            <span class="text-sm font-medium">Nomor HP</span>
            <input type="tel" wire:model.blur="phone" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        </label>

        <label class="block">
            <span class="text-sm font-medium">Alamat</span>
            <input type="text" wire:model.blur="address" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        </label>

        <label class="block">
            <span class="text-sm font-medium flex items-center justify-between">
                <span>Pesan bawah struk</span>
                <span class="text-[11px] text-muted font-normal" x-data x-text="`${$wire.receipt_footer?.length || 0}/300`"></span>
            </span>
            <textarea wire:model.live.debounce.300ms="receipt_footer"
                      rows="3"
                      maxlength="300"
                      placeholder="Contoh: Terima kasih sudah belanja. Barang yang sudah dibeli tidak dapat ditukar."
                      class="mt-1 block w-full rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-sm"></textarea>
            <span class="text-[11px] text-muted block mt-1">
                Muncul di bawah struk. Boleh berisi ucapan terima kasih, jam buka, atau kebijakan toko. Kosongkan jika tidak ingin tampil.
            </span>
            @error('receipt_footer') <span class="text-danger text-xs">{{ $message }}</span> @enderror
        </label>

        {{-- Preview struk mini --}}
        @if(trim($receipt_footer) !== '')
            <div class="rounded-md bg-surface-soft p-3 border border-dashed border-line">
                <div class="text-[11px] text-muted font-medium mb-2">Preview struk</div>
                <div class="font-mono text-[11px] leading-relaxed text-center whitespace-pre-line border-t border-dashed border-line pt-2">{{ $receipt_footer }}</div>
            </div>
        @endif

        <button type="submit" class="tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Simpan</span>
            <span wire:loading wire:target="save">Menyimpan…</span>
        </button>
    </form>
</div>

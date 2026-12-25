{{-- Form pelanggan: dipakai halaman Pelanggan (tambah) dan Detail Pelanggan (ubah). Butuh properti showForm, name, phone, note dan aksi save. --}}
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
            {{ $title }}
        </div>
        <form novalidate wire:submit="save" class="px-5 py-4 space-y-3">
            <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                <input type="text" wire:model.blur="name" maxlength="100" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
            </label>
            <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nomor HP <span class="text-muted text-xs font-normal">(opsional)</span></span>
                <input type="tel" wire:model.blur="phone" maxlength="20" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                @error('phone') <span data-error="phone" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
            </label>
            <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
                <input type="text" wire:model.blur="note" maxlength="200" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                @error('note') <span data-error="note" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
            </label>
            <div class="pt-2 flex gap-2">
                <button type="button" wire:click="$set('showForm', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-semibold">Simpan</button>
            </div>
        </form>
    </div>
</div>

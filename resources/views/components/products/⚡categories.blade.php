<?php

use App\Models\Category;
use App\Support\BusinessType;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Kelola kategori: halaman sendiri untuk toko, dan bagian dari "Kategori & pilihan menu" untuk warung (embedded). */
new
#[Layout('components.layouts.app')]
#[Title('Kategori')]
class extends Component
{
    #[Locked]
    public bool $embedded = false;

    public string $newCategory = '';
    public ?int $editingId = null;
    public string $editName = '';

    public function addCategory(): void
    {
        $this->newCategory = trim($this->newCategory);
        $this->validate(['newCategory' => Category::nameRules()], [], ['newCategory' => 'Nama kategori']);
        Category::create(['name' => $this->newCategory]);
        $this->newCategory = '';
        $this->dispatch('toast', message: 'Kategori ditambahkan');
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        $this->editingId = $id;
        $this->editName = Category::findOrFail($id)->name;
    }

    public function rename(): void
    {
        $category = Category::findOrFail($this->editingId);
        $this->editName = trim($this->editName);
        $this->validate(['editName' => Category::nameRules($category->id)], [], ['editName' => 'Nama kategori']);
        $category->update(['name' => $this->editName]);
        $this->editingId = null;
        $this->dispatch('toast', message: 'Nama kategori diperbarui');
    }

    public function toggleMode(int $id): void
    {
        $c = Category::findOrFail($id);
        $c->update(['display_mode' => $c->isPrasmanan() ? Category::MODE_GRID : Category::MODE_PRASMANAN]);
    }

    public function deleteCategory(int $id): void
    {
        // Barang/menu di kategori ini tidak ikut terhapus (category_id → null)
        Category::findOrFail($id)->delete();
        $this->dispatch('toast', message: 'Kategori dihapus');
    }

    public function with(): array
    {
        return [
            'categories' => Category::withCount('products')->orderBy('name')->get(),
            'fnb'        => BusinessType::allows('menu_options'),
            'term'       => mb_strtolower(BusinessType::term('product')),
        ];
    }
};
?>

<div class="space-y-4">
    @unless($embedded)
        <div class="enter-fade flex items-center gap-3">
            <a href="{{ route('products') }}" wire:navigate class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0" aria-label="Kembali">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Kategori</h1>
                <p class="text-[13px] text-forest-900/50">Kelompokkan {{ $term }} supaya mudah dicari di daftar dan di kasir.</p>
            </div>
        </div>
    @endunless

    <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="px-5 pt-5 pb-3 flex items-center gap-2.5">
            <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="layers" class="w-[18px] h-[18px]" /></span>
            <h2 class="font-semibold text-[15px]">Kategori</h2>
            <span class="h-6 px-2 rounded-lg bg-canvas text-[11px] font-bold flex items-center">{{ $categories->count() }}</span>
        </div>

        <ul class="px-3 space-y-1">
            @forelse($categories as $c)
                <li wire:key="cat-{{ $c->id }}" class="group flex max-sm:flex-wrap items-center gap-x-3 gap-y-1.5 rounded-2xl px-2 py-2 hover:bg-canvas/70 transition-colors">
                    <span class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center text-[13px] font-extrabold {{ $c->isPrasmanan() ? 'bg-amber-100 text-amber-800' : 'bg-zest-soft text-forest-800' }}">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
                    @if($editingId === $c->id)
                        <form novalidate wire:submit="rename" class="flex-1 min-w-0 flex flex-wrap gap-2">
                            <input type="text" wire:model="editName" maxlength="60" aria-label="Nama kategori" x-init="$el.focus()" @keydown.escape="$wire.set('editingId', null)"
                                   class="flex-1 min-w-[120px] h-10 rounded-xl border-forest-900/10 bg-white text-[14px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                            <button type="submit" class="tap h-10 px-3 rounded-xl bg-forest-900 text-white text-[13px] font-semibold">Simpan</button>
                            <button type="button" wire:click="$set('editingId', null)" class="tap h-10 px-3 rounded-xl bg-canvas text-[13px] font-semibold">Batal</button>
                            @error('editName') <div data-error="editName" class="w-full text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
                        </form>
                    @else
                    <button type="button" wire:click="edit({{ $c->id }})" class="flex-1 max-sm:basis-[55%] min-w-0 text-left" title="Ubah nama" aria-label="Ubah nama {{ $c->name }}">
                        <span class="block text-[14px] font-semibold truncate">{{ $c->name }}</span>
                        <span class="block text-[12px] text-forest-900/50">{{ $c->products_count }} {{ $term }} · <span class="underline">ubah nama</span></span>
                    </button>
                    @if($fnb)
                    {{-- Mode tampil di kasir: dua pilihan, yang aktif disorot --}}
                    <div class="shrink-0 max-sm:order-last max-sm:ml-[52px] flex p-0.5 rounded-lg bg-canvas text-[11px] font-semibold" role="radiogroup" aria-label="Tampilan {{ $c->name }} di kasir">
                        @foreach([false => 'Biasa', true => 'Prasmanan'] as $prasmanan => $label)
                            @php $on = $c->isPrasmanan() === (bool) $prasmanan; @endphp
                            <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" @if(! $on) wire:click="toggleMode({{ $c->id }})" @endif
                                    class="h-7 px-2.5 rounded-lg transition-colors {{ $on ? ($prasmanan ? 'bg-amber-400 text-forest-900 shadow-sm' : 'bg-white text-forest-900 shadow-sm') : 'text-forest-900/45 hover:text-forest-900' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    @endif
                    <button type="button" wire:click="deleteCategory({{ $c->id }})"
                            wire:confirm="Hapus kategori {{ $c->name }}? {{ ucfirst($term) }} di dalamnya tetap ada, hanya tanpa kategori."
                            class="tap shrink-0 w-8 h-8 rounded-full text-forest-900/35 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors" aria-label="Hapus {{ $c->name }}">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                    </button>
                    @endif
                </li>
            @empty
                <li class="px-2 py-6 text-center text-[13px] text-forest-900/50">Belum ada kategori. Tambahkan, mis. {{ $fnb ? 'Makanan dan Minuman' : 'Sembako dan Sabun' }}.</li>
            @endforelse
        </ul>

        <form novalidate wire:submit="addCategory" class="m-3 mt-2 flex gap-2">
            <input type="text" wire:model="newCategory" maxlength="60" aria-label="Kategori baru" placeholder="Kategori baru, mis. Minuman"
                   class="flex-1 min-w-0 h-11 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-[14px]">
            <button type="submit" class="tap h-11 px-4 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-[13px] font-semibold">Tambah</button>
        </form>
        @error('newCategory') <div data-error="newCategory" class="px-5 -mt-1 pb-3 text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror

        @if($fnb)
        <div class="mx-3 mb-3 rounded-2xl bg-amber-50 border border-amber-100 px-3.5 py-3 flex gap-2.5 text-[12px] text-amber-900">
            <x-icon name="soup" class="w-4 h-4 shrink-0 mt-0.5 text-amber-700" />
            <span><b>Prasmanan</b>: menu di kategori ini tampil di kasir sebagai topping yang di-tap per mangkuk. Cocok untuk seblak atau prasmanan.</span>
        </div>
        @endif
    </section>
</div>

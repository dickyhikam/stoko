<?php

use App\Models\Category;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Kategori & Pilihan')]
class extends Component
{
    // Kategori
    public string $newCategory = '';

    // Form grup pilihan
    public bool $showGroup = false;
    public ?int $groupId = null;
    public string $groupName = '';
    public bool $groupRequired = false;
    public string $groupMode = 'single'; // single = pilih 1 | multiple = boleh banyak
    public ?int $groupMax = null;        // hanya untuk multiple; null = bebas
    /** @var array<int, array{id:?int, name:string, price:int, is_active:bool}> */
    public array $options = [];

    public function addCategory(): void
    {
        $this->validate(['newCategory' => ['required', 'string', 'min:2', 'max:60']], [], ['newCategory' => 'Nama kategori']);
        Category::create(['name' => trim($this->newCategory)]);
        $this->newCategory = '';
        $this->dispatch('toast', message: 'Kategori ditambahkan');
    }

    public function toggleMode(int $id): void
    {
        $c = Category::findOrFail($id);
        $c->update(['display_mode' => $c->isPrasmanan() ? Category::MODE_GRID : Category::MODE_PRASMANAN]);
    }

    public function deleteCategory(int $id): void
    {
        // Menu di kategori ini tidak ikut terhapus (category_id → null)
        Category::findOrFail($id)->delete();
        $this->dispatch('toast', message: 'Kategori dihapus');
    }

    public function openGroup(?int $id = null): void
    {
        $this->resetValidation();
        $this->reset(['groupId', 'groupName', 'groupRequired', 'groupMode', 'groupMax', 'options']);

        if ($id) {
            $g = ModifierGroup::with('modifiers')->findOrFail($id);
            $this->groupId = $g->id;
            $this->groupName = $g->name;
            $this->groupRequired = $g->is_required;
            $this->groupMode = $g->max_select === 1 ? 'single' : 'multiple';
            $this->groupMax = $g->max_select === 1 ? null : $g->max_select;
            $this->options = $g->modifiers->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'price' => $m->price, 'is_active' => $m->is_active,
            ])->all();
        } else {
            $this->options = [['id' => null, 'name' => '', 'price' => 0, 'is_active' => true]];
        }

        $this->showGroup = true;
    }

    public function addOption(): void
    {
        $this->options[] = ['id' => null, 'name' => '', 'price' => 0, 'is_active' => true];
    }

    public function removeOption(int $i): void
    {
        unset($this->options[$i]);
        $this->options = array_values($this->options);
    }

    public function saveGroup(): void
    {
        $this->options = array_values(array_filter($this->options, fn ($o) => trim((string) $o['name']) !== ''));

        $this->validate([
            'groupName'           => ['required', 'string', 'min:2', 'max:60'],
            'groupMode'           => ['required', 'in:single,multiple'],
            'groupMax'            => ['nullable', 'integer', 'min:1', 'max:50'],
            'options'             => ['required', 'array', 'min:1'],
            'options.*.name'      => ['required', 'string', 'max:60'],
            'options.*.price'     => ['required', 'integer', 'min:0'],
        ], [
            'options.required' => 'Tambahkan minimal 1 pilihan.',
        ], [
            'groupName' => 'Nama grup',
            'groupMax'  => 'Maksimal pilihan',
            'options.*.name'  => 'Nama pilihan',
            'options.*.price' => 'Harga tambahan',
        ]);

        DB::transaction(function () {
            $max = $this->groupMode === 'single' ? 1 : $this->groupMax;
            $data = [
                'name'        => trim($this->groupName),
                'is_required' => $this->groupRequired,
                'min_select'  => $this->groupRequired ? 1 : 0,
                'max_select'  => $max,
            ];

            $group = $this->groupId
                ? tap(ModifierGroup::findOrFail($this->groupId))->update($data)
                : ModifierGroup::create($data);

            // Sinkron opsi: update yang ada, buat yang baru, hapus yang dibuang.
            // Transaksi lama aman karena nama & harga sudah di-snapshot.
            $keep = [];
            foreach ($this->options as $sort => $o) {
                $payload = [
                    'name'       => trim($o['name']),
                    'price'      => (int) $o['price'],
                    'is_active'  => (bool) ($o['is_active'] ?? true),
                    'sort_order' => $sort,
                ];
                $m = ! empty($o['id'])
                    ? tap($group->modifiers()->findOrFail($o['id']))->update($payload)
                    : $group->modifiers()->create($payload);
                $keep[] = $m->id;
            }
            $group->modifiers()->whereNotIn('id', $keep)->delete();
        });

        $this->showGroup = false;
        $this->dispatch('toast', message: 'Grup pilihan disimpan');
    }

    public function deleteGroup(int $id): void
    {
        ModifierGroup::findOrFail($id)->delete();
        $this->showGroup = false;
        $this->dispatch('toast', message: 'Grup pilihan dihapus');
    }

    public function with(): array
    {
        return [
            'categories' => Category::withCount('products')->orderBy('name')->get(),
            'groups'     => ModifierGroup::with('modifiers')->withCount('products')->orderBy('sort_order')->orderBy('name')->get(),
        ];
    }
};
?>

@php $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp

<div class="space-y-4">
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('products') }}" wire:navigate class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Kategori & pilihan menu</h1>
            <p class="text-[13px] text-forest-900/50">Kelompokkan menu, lalu atur pilihan yang ditanyakan kasir: level pedas, kuah, topping.</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-12 gap-4 items-start">
        {{-- ===== Kategori ===== --}}
        <section class="enter-rise lg:col-span-6 rounded-[24px] bg-white border border-forest-900/5 overflow-hidden">
            <div class="px-5 pt-5 pb-3 flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="layers" class="w-[18px] h-[18px]" /></span>
                <h2 class="font-semibold text-[15px]">Kategori</h2>
                <span class="h-6 px-2 rounded-full bg-canvas text-[11px] font-bold flex items-center">{{ $categories->count() }}</span>
            </div>

            <ul class="px-3 space-y-1">
                @forelse($categories as $c)
                    <li wire:key="cat-{{ $c->id }}" class="group flex items-center gap-3 rounded-2xl px-2 py-2 hover:bg-canvas/70 transition-colors">
                        <span class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center text-[13px] font-extrabold {{ $c->isPrasmanan() ? 'bg-amber-100 text-amber-800' : 'bg-zest-soft text-forest-800' }}">{{ mb_strtoupper(mb_substr($c->name, 0, 1)) }}</span>
                        <div class="flex-1 min-w-0">
                            <div class="text-[14px] font-semibold truncate">{{ $c->name }}</div>
                            <div class="text-[12px] text-forest-900/50">{{ $c->products_count }} menu</div>
                        </div>
                        {{-- Mode tampil di kasir: dua pilihan, yang aktif disorot --}}
                        <div class="shrink-0 flex p-0.5 rounded-full bg-canvas text-[11px] font-semibold" role="radiogroup" aria-label="Tampilan {{ $c->name }} di kasir">
                            @foreach([false => 'Biasa', true => 'Prasmanan'] as $prasmanan => $label)
                                @php $on = $c->isPrasmanan() === (bool) $prasmanan; @endphp
                                <button type="button" role="radio" aria-checked="{{ $on ? 'true' : 'false' }}" @if(! $on) wire:click="toggleMode({{ $c->id }})" @endif
                                        class="h-7 px-2.5 rounded-full transition-colors {{ $on ? ($prasmanan ? 'bg-amber-400 text-forest-900 shadow-sm' : 'bg-white text-forest-900 shadow-sm') : 'text-forest-900/45 hover:text-forest-900' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        <button type="button" wire:click="deleteCategory({{ $c->id }})"
                                wire:confirm="Hapus kategori {{ $c->name }}? Menunya tetap ada, hanya tanpa kategori."
                                class="tap shrink-0 w-8 h-8 rounded-full text-forest-900/35 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition-colors" aria-label="Hapus {{ $c->name }}">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                        </button>
                    </li>
                @empty
                    <li class="px-2 py-6 text-center text-[13px] text-forest-900/50">Belum ada kategori. Tambahkan, mis. Makanan dan Minuman.</li>
                @endforelse
            </ul>

            <form novalidate wire:submit="addCategory" class="m-3 mt-2 flex gap-2">
                <input type="text" wire:model="newCategory" placeholder="Kategori baru, mis. Minuman"
                       class="flex-1 min-w-0 h-11 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-[14px]">
                <button type="submit" class="tap h-11 px-4 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-[13px] font-semibold">Tambah</button>
            </form>
            @error('newCategory') <div data-error="newCategory" class="px-5 -mt-1 pb-3 text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror

            <div class="mx-3 mb-3 rounded-2xl bg-amber-50 border border-amber-100 px-3.5 py-3 flex gap-2.5 text-[12px] text-amber-900">
                <x-icon name="soup" class="w-4 h-4 shrink-0 mt-0.5 text-amber-700" />
                <span><b>Prasmanan</b>: menu di kategori ini tampil di kasir sebagai topping yang di-tap per mangkuk. Cocok untuk seblak atau prasmanan.</span>
            </div>
        </section>

        {{-- ===== Grup pilihan ===== --}}
        <section class="enter-rise [--d:80ms] lg:col-span-6 rounded-[24px] bg-white border border-forest-900/5">
            <div class="px-5 pt-5 pb-3 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="flame" class="w-[18px] h-[18px]" /></span>
                        <h2 class="font-semibold text-[15px]">Grup pilihan</h2>
                        <span class="h-6 px-2 rounded-full bg-canvas text-[11px] font-bold flex items-center">{{ $groups->count() }}</span>
                    </div>
                    <p class="mt-1.5 text-[12px] text-forest-900/50">Ditanyakan kasir saat menu dipilih. Pasang ke menu lewat form ubah menu.</p>
                </div>
                <button type="button" wire:click="openGroup"
                        class="tap shrink-0 h-10 pl-4 pr-1.5 rounded-full bg-forest-900 hover:bg-forest-800 text-white text-[13px] font-semibold flex items-center gap-2 transition">
                    Grup baru
                    <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.6" /></span>
                </button>
            </div>

            <div class="p-3 pt-1 grid sm:grid-cols-2 gap-3">
                @forelse($groups as $g)
                    @php $required = $g->minRequired() > 0; @endphp
                    <button type="button" wire:key="grp-{{ $g->id }}" wire:click="openGroup({{ $g->id }})"
                            class="group text-left rounded-[20px] border border-forest-900/[0.07] hover:border-forest-900/20 hover:-translate-y-0.5 hover:shadow-lg hover:shadow-forest-900/5 p-4 transition-all duration-200 flex flex-col">
                        <div class="flex items-start justify-between gap-2">
                            <span class="text-[15px] font-bold leading-tight">{{ $g->name }}</span>
                            <span class="shrink-0 w-8 h-8 -mt-1 -mr-1 rounded-full bg-canvas text-forest-900/50 group-hover:bg-forest-900 group-hover:text-white flex items-center justify-center transition-colors">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </span>
                        </div>
                        <div class="mt-1.5 flex flex-wrap gap-1 text-[10.5px] font-bold">
                            <span class="h-5 px-2 rounded-full flex items-center {{ $required ? 'bg-forest-900 text-white' : 'bg-canvas text-forest-900/60' }}">{{ $required ? 'Wajib' : 'Opsional' }}</span>
                            <span class="h-5 px-2 rounded-full bg-canvas text-forest-900/60 flex items-center">{{ \Illuminate\Support\Str::after($g->ruleLabel(), ' · ') }}</span>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach($g->modifiers as $m)
                                <span class="h-7 px-2.5 rounded-lg border text-[12px] flex items-center gap-1 {{ $m->is_active ? 'border-forest-900/10 bg-white' : 'border-dashed border-forest-900/15 text-forest-900/40 line-through' }}">
                                    {{ $m->name }}@if($m->price > 0)<span class="font-semibold text-forest-600">+{{ number_format($m->price, 0, ',', '.') }}</span>@endif
                                </span>
                            @endforeach
                        </div>
                        <div class="mt-auto pt-3 text-[11.5px] text-forest-900/50 flex items-center gap-1.5">
                            <x-icon name="utensils" class="w-3.5 h-3.5" />
                            {{ $g->products_count ? 'Dipakai di '.$g->products_count.' menu' : 'Belum dipasang ke menu' }}
                        </div>
                    </button>
                @empty
                    <div class="sm:col-span-2 rounded-[20px] border border-dashed border-forest-900/15 px-6 py-10 text-center">
                        <span class="mx-auto w-12 h-12 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="flame" class="w-5 h-5" /></span>
                        <div class="mt-3 text-[15px] font-semibold">Belum ada grup pilihan</div>
                        <div class="mt-1 text-[13px] text-forest-900/50 max-w-xs mx-auto">Contoh: "Level pedas" (wajib, pilih 1) atau "Topping" (boleh banyak, ada harga tambahan).</div>
                        <button type="button" wire:click="openGroup" class="tap mt-4 h-10 px-5 rounded-full bg-forest-900 text-white text-[13px] font-semibold">Buat grup pertama</button>
                    </div>
                @endforelse
            </div>
        </section>
    </div>

    {{-- ===== Modal grup ===== --}}
    <div x-data x-show="$wire.showGroup" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm">
        <div @click.outside="$wire.showGroup = false"
             class="w-full sm:max-w-md bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl shadow-forest-950/20 ring-1 ring-forest-900/5 max-h-[90vh] flex flex-col">
            <div class="px-5 py-3 border-b border-line flex items-center justify-between">
                <div class="font-semibold">{{ $groupId ? 'Ubah Grup' : 'Grup Pilihan Baru' }}</div>
                <button type="button" wire:click="$set('showGroup', false)" class="tap w-8 h-8 rounded-full bg-surface-soft flex items-center justify-center" aria-label="Tutup">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <form novalidate wire:submit="saveGroup" class="flex-1 overflow-y-auto px-5 py-4 space-y-4">
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Nama grup<x-ui.req /></span>
                    <input type="text" wire:model="groupName" placeholder="Level pedas / Topping / Kuah"
                           class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm">
                    @error('groupName') <span data-error="groupName" class="text-rose-600 text-xs font-medium mt-1 inline-block mt-1 block">{{ $message }}</span> @enderror
                </label>

                <div class="grid grid-cols-2 gap-2">
                    @foreach(['single' => ['Pilih 1', 'Level, kuah, ukuran'], 'multiple' => ['Boleh banyak', 'Topping, tambahan']] as $mode => [$label, $hint])
                        <button type="button" wire:click="$set('groupMode', '{{ $mode }}')"
                                class="text-left rounded-2xl border-2 p-3 transition {{ $groupMode === $mode ? 'border-forest-900 bg-zest-soft/60' : 'border-forest-900/10 hover:border-forest-900/25' }}">
                            <div class="text-sm font-semibold">{{ $label }}</div>
                            <div class="text-[11px] text-muted">{{ $hint }}</div>
                        </button>
                    @endforeach
                </div>

                <div class="flex items-center gap-4">
                    <label class="flex items-center gap-2 text-sm cursor-pointer">
                        <input type="checkbox" wire:model="groupRequired" class="w-[18px] h-[18px] rounded-md border-forest-900/20 text-forest-900 focus:ring-zest focus:ring-offset-0">
                        Wajib dipilih
                    </label>
                    @if($groupMode === 'multiple')
                        <label class="flex items-center gap-2 text-sm">
                            Maks.
                            <input type="number" min="1" wire:model="groupMax" placeholder="bebas"
                                   class="w-20 h-9 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm">
                        </label>
                    @endif
                </div>
                @error('groupMax') <span data-error="groupMax" class="text-rose-600 text-xs font-medium mt-1 inline-block block">{{ $message }}</span> @enderror

                <div>
                    <div class="text-sm font-medium mb-2">Pilihan<x-ui.req /></div>
                    <div class="space-y-2">
                        @foreach($options as $i => $o)
                            <div wire:key="opt-{{ $i }}-{{ $o['id'] ?? 'new' }}" class="flex items-center gap-2">
                                <input type="text" wire:model="options.{{ $i }}.name" placeholder="Nama, mis. Level 3"
                                       class="flex-1 min-w-0 h-10 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm">
                                <div class="relative w-28 shrink-0">
                                    <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-[11px] text-muted">+Rp</span>
                                    <input type="number" min="0" wire:model="options.{{ $i }}.price"
                                           class="w-full h-10 pl-9 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm text-right">
                                </div>
                                <label class="shrink-0" title="Tersedia">
                                    <input type="checkbox" wire:model="options.{{ $i }}.is_active" class="w-[18px] h-[18px] rounded-md border-forest-900/20 text-forest-900 focus:ring-zest focus:ring-offset-0">
                                </label>
                                <button type="button" wire:click="removeOption({{ $i }})" class="tap shrink-0 w-8 h-8 rounded-full text-muted hover:text-danger flex items-center justify-center" aria-label="Hapus pilihan">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                                </button>
                            </div>
                            @error("options.$i.name") <span data-error="{{ "options.$i.name" }}" class="text-rose-600 text-xs font-medium mt-1 inline-block block">{{ $message }}</span> @enderror
                        @endforeach
                    </div>
                    @error('options') <span data-error="options" class="text-rose-600 text-xs font-medium mt-1 inline-block mt-1 block">{{ $message }}</span> @enderror
                    <button type="button" wire:click="addOption" class="tap mt-2 h-9 px-3.5 rounded-full bg-canvas hover:bg-zest-soft text-[13px] font-semibold flex items-center gap-1.5 transition"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.4" /> Tambah pilihan</button>
                    <p class="text-[11px] text-muted mt-1">Centang = tersedia. Hilangkan centang kalau sedang habis.</p>
                </div>

                <div class="flex gap-2 pt-2">
                    @if($groupId)
                        <button type="button" wire:click="deleteGroup({{ $groupId }})" wire:confirm="Hapus grup ini? Menu yang memakainya tidak lagi punya pilihan ini."
                                class="tap h-11 px-4 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 text-sm font-semibold transition">Hapus</button>
                    @endif
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white shadow-lg shadow-forest-900/15 hover:bg-forest-800 transition font-semibold text-sm">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

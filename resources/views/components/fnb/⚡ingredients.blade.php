<?php

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Services\RecipeService;
use App\Support\TenantContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Bahan & Resep')]
class extends Component
{
    #[Url]
    public string $tab = 'bahan';

    /** ingredient | restock | adjust | recipe */
    public ?string $modal = null;
    public ?int $editId = null;

    // Form bahan
    public string $name = '';
    public string $unit = 'gram';
    public string $packSize = '1000';
    public string $packPrice = '';
    public string $minStock = '';
    public string $stock = '';

    // Tambah stok / hitung ulang
    public string $qty = '';
    public string $totalPrice = '';

    // Resep: [ingredient_id => qty]
    public ?int $productId = null;
    /** @var array<int, array{ingredient_id:int|string, quantity:int|string}> */
    public array $rows = [];

    private function int(string $v): int
    {
        return (int) preg_replace('/\D/', '', $v);
    }

    public function openIngredient(?int $id = null): void
    {
        $this->resetValidation();
        $this->reset(['name', 'unit', 'packSize', 'packPrice', 'minStock', 'stock']);
        $this->editId = $id;
        if ($id) {
            $i = Ingredient::findOrFail($id);
            $this->fill(['name' => $i->name, 'unit' => $i->unit, 'packSize' => (string) $i->pack_size,
                'packPrice' => (string) $i->pack_price, 'minStock' => (string) $i->min_stock]);
        }
        $this->modal = 'ingredient';
    }

    public function saveIngredient(RecipeService $recipes): void
    {
        $this->validate([
            'name'     => ['required', 'string', 'max:80', Rule::unique('fnb_ingredients', 'name')->where('tenant_id', TenantContext::id())->ignore($this->editId)],
            'unit'     => ['required', Rule::in(array_keys(Ingredient::UNITS))],
            'packSize' => ['required'],
        ], [], ['name' => 'Nama bahan', 'packSize' => 'Isi kemasan']);

        $data = [
            'name' => trim($this->name), 'unit' => $this->unit,
            'pack_size' => max(1, $this->int($this->packSize)), 'pack_price' => $this->int($this->packPrice),
            'min_stock' => $this->int($this->minStock),
        ];
        if ($this->editId) {
            $i = Ingredient::findOrFail($this->editId);
            $i->update($data);
            $recipes->syncCostsUsing($i);
        } else {
            $i = Ingredient::create($data);
            if ($this->int($this->stock) > 0) {
                $recipes->adjust($i, $this->int($this->stock), 'Stok awal');
            }
        }
        $this->modal = null;
        $this->dispatch('toast', message: 'Bahan disimpan');
    }

    public function deleteIngredient(int $id): void
    {
        Ingredient::findOrFail($id)->delete();
        $this->modal = null;
        $this->dispatch('toast', message: 'Bahan dihapus');
    }

    public function openStock(int $id, string $mode): void
    {
        $this->resetValidation();
        $this->reset(['qty', 'totalPrice']);
        $this->editId = Ingredient::findOrFail($id)->id;
        $this->modal = $mode === 'adjust' ? 'adjust' : 'restock';
    }

    public function saveStock(RecipeService $recipes): void
    {
        $this->validate(['qty' => ['required']], [], ['qty' => 'Jumlah']);
        $i = Ingredient::findOrFail($this->editId);
        try {
            $this->modal === 'adjust'
                ? $recipes->adjust($i, $this->int($this->qty))
                : $recipes->restock($i, $this->int($this->qty), $this->int($this->totalPrice));
        } catch (\RuntimeException $e) {
            $this->addError('qty', $e->getMessage());
            return;
        }
        $this->modal = null;
        $this->dispatch('toast', message: 'Stok '.$i->name.' diperbarui');
    }

    public function openRecipe(int $productId): void
    {
        $p = Product::with('recipeItems')->findOrFail($productId);
        $this->resetValidation();
        $this->productId = $p->id;
        $this->rows = $p->recipeItems->map(fn ($r) => ['ingredient_id' => $r->ingredient_id, 'quantity' => $r->quantity])->all()
            ?: [['ingredient_id' => '', 'quantity' => '']];
        $this->tab = 'resep';
        $this->modal = 'recipe';
    }

    public function addRow(): void
    {
        $this->rows[] = ['ingredient_id' => '', 'quantity' => ''];
    }

    public function removeRow(int $i): void
    {
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
    }

    public function saveRecipe(RecipeService $recipes): void
    {
        $map = [];
        foreach ($this->rows as $r) {
            if ((int) $r['ingredient_id'] > 0 && (int) $r['quantity'] > 0) {
                $map[(int) $r['ingredient_id']] = ($map[(int) $r['ingredient_id']] ?? 0) + (int) $r['quantity'];
            }
        }
        try {
            $cost = $recipes->saveRecipe(Product::findOrFail($this->productId), $map);
        } catch (\RuntimeException $e) {
            $this->addError('rows', $e->getMessage());
            return;
        }
        $this->modal = null;
        $this->dispatch('toast', message: $map ? 'Resep disimpan · HPP Rp '.number_format($cost, 0, ',', '.') : 'Resep dikosongkan');
    }

    public function with(): array
    {
        $ingredients = Ingredient::withCount('recipeItems')->orderBy('name')->get();
        $data = ['ingredients' => $ingredients, 'lowCount' => $ingredients->filter->isLow()->count()];

        if ($this->tab === 'resep') {
            $data['menus'] = Product::active()->with(['category:id,name', 'recipeItems'])->orderBy('name')->get();
        }
        if ($this->tab === 'riwayat') {
            $data['movements'] = IngredientMovement::with(['ingredient:id,name,unit', 'user:id,name'])->latest('created_at')->latest('id')->limit(60)->get();
        }
        if ($this->modal === 'recipe') {
            $byId = $ingredients->keyBy('id');
            $data['recipeProduct'] = Product::find($this->productId);
            $data['recipeCost'] = (int) round(collect($this->rows)->sum(fn ($r) => (int) $r['quantity'] * ($byId[(int) $r['ingredient_id']] ?? null)?->unitCost()));
        }
        if (in_array($this->modal, ['restock', 'adjust'], true)) {
            $data['stockIngredient'] = $ingredients->firstWhere('id', $this->editId);
        }

        return $data;
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $per = fn ($i) => 'Rp '.rtrim(rtrim(number_format($i->unitCost(), 1, ',', '.'), '0'), ',').'/'.$i->unit;
    $input = 'w-full h-11 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm';
@endphp

<div class="space-y-5">
    <div class="flex items-center justify-between gap-2">
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Bahan & Resep</h1>
            <p class="text-[13px] text-forest-900/50">Isi resep per menu → HPP & untung dihitung otomatis, stok bahan berkurang tiap menu terjual.</p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            {{-- Belanja lengkap (banyak bahan, pasar/supplier) ada di halaman sendiri --}}
            <a href="{{ route('fnb.purchases.create') }}" wire:navigate
               class="tap h-10 px-4 rounded-xl bg-white border border-forest-900/10 hover:border-forest-900/25 text-sm font-semibold flex items-center gap-1.5 transition">
                <x-icon name="cart" class="w-4 h-4 text-forest-900/60" /> Catat belanja
                @unless(\App\Support\PlanLimits::can(\App\Support\TenantContext::current(), 'ingredient_purchases'))<x-icon name="lock" class="w-3.5 h-3.5 text-forest-900/40" />@endunless
            </a>
            @if($tab === 'bahan')
                <button type="button" wire:click="openIngredient" class="tap h-10 px-4 rounded-xl bg-forest-900 text-white text-sm font-semibold">+ Bahan</button>
            @endif
        </div>
    </div>

    <div class="inline-flex gap-1 p-1 rounded-full bg-white border border-forest-900/5">
        @foreach(['bahan' => 'Bahan', 'resep' => 'Resep & HPP', 'riwayat' => 'Riwayat'] as $k => $l)
            <button type="button" wire:click="$set('tab', '{{ $k }}')"
                    class="h-9 px-4 rounded-full text-[13px] font-semibold transition {{ $tab === $k ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">
                {{ $l }}@if($k === 'bahan' && $lowCount) <span class="ml-1 px-1.5 rounded-full bg-amber-400 text-forest-900 text-[11px]">{{ $lowCount }}</span>@endif
            </button>
        @endforeach
    </div>

    @if($tab === 'bahan')
        <section class="rounded-[22px] bg-white border border-forest-900/5 overflow-hidden">
            <ul class="divide-y divide-forest-900/5">
                @forelse($ingredients as $i)
                    <li wire:key="ing-{{ $i->id }}" class="px-4 py-3 flex items-center gap-3">
                        <button type="button" wire:click="openIngredient({{ $i->id }})" class="flex-1 min-w-0 text-left">
                            <div class="font-medium truncate">{{ $i->name }}</div>
                            <div class="text-xs text-muted">{{ $per($i) }} · dipakai {{ $i->recipe_items_count }} menu</div>
                        </button>
                        <div class="text-right shrink-0">
                            <div class="font-bold text-[15px] {{ $i->stock < 0 ? 'text-rose-600' : ($i->isLow() ? 'text-amber-600' : '') }}">{{ number_format($i->stock, 0, ',', '.') }} <span class="text-xs font-medium text-muted">{{ $i->unit }}</span></div>
                            {{-- Mode gudang & dapur: angka di atas = dapur, gudang di bawahnya --}}
                            @if(\App\Support\Storeroom::enabled())<div class="text-[11px] text-muted">dapur · gudang {{ number_format($i->storeroom_stock, 0, ',', '.') }}</div>@endif
                            @if($i->isLow())<div class="text-[11px] font-semibold text-amber-600">Hampir habis</div>@endif
                        </div>
                        <div class="flex gap-1 shrink-0">
                            <button type="button" wire:click="openStock({{ $i->id }}, 'restock')" class="tap h-8 px-3 rounded-full bg-zest text-forest-900 text-xs font-bold">+ Stok</button>
                            <button type="button" wire:click="openStock({{ $i->id }}, 'adjust')" class="tap h-8 px-3 rounded-full border border-forest-900/15 text-xs font-semibold">Hitung</button>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-sm text-muted text-center">Belum ada bahan. Tambahkan bahan yang sering dibeli: ayam, mie, tepung, minyak, cabai.</li>
                @endforelse
            </ul>
        </section>
    @elseif($tab === 'resep')
        <section class="rounded-[22px] bg-white border border-forest-900/5 overflow-hidden">
            <ul class="divide-y divide-forest-900/5">
                @foreach($menus as $m)
                    @php $margin = $m->selling_price > 0 ? (int) round(($m->selling_price - $m->purchase_price) / $m->selling_price * 100) : 0; @endphp
                    <li wire:key="menu-{{ $m->id }}">
                        <button type="button" wire:click="openRecipe({{ $m->id }})" class="w-full text-left px-4 py-3 flex items-center gap-3 hover:bg-surface-soft transition">
                            <div class="flex-1 min-w-0">
                                <div class="font-medium truncate">{{ $m->name }}</div>
                                <div class="text-xs text-muted">{{ $m->recipeItems->count() ? $m->recipeItems->count().' bahan' : 'Belum ada resep' }}</div>
                            </div>
                            <div class="text-right shrink-0 text-sm">
                                <div>HPP <b>{{ $m->purchase_price ? $rp($m->purchase_price) : '—' }}</b> · jual {{ $rp($m->selling_price) }}</div>
                                @if($m->purchase_price)
                                    <div class="text-xs font-semibold {{ $margin < 30 ? 'text-rose-600' : 'text-forest-700' }}">untung {{ $margin }}%</div>
                                @endif
                            </div>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @else
        <section class="rounded-[22px] bg-white border border-forest-900/5 overflow-hidden">
            <ul class="divide-y divide-forest-900/5">
                @forelse($movements as $mv)
                    <li class="px-4 py-2.5 flex items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $mv->ingredient?->name }}</div>
                            <div class="text-xs text-muted truncate">{{ $mv->created_at->translatedFormat('d M H:i') }} · {{ $mv->note }}{{ $mv->user ? ' · '.$mv->user->name : '' }}</div>
                        </div>
                        <span class="shrink-0 font-bold {{ $mv->quantity < 0 ? 'text-rose-600' : 'text-forest-700' }}">{{ $mv->quantity > 0 ? '+' : '' }}{{ number_format($mv->quantity, 0, ',', '.') }} {{ $mv->ingredient?->unit }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-sm text-muted text-center">Belum ada riwayat.</li>
                @endforelse
            </ul>
        </section>
    @endif

    {{-- ===== Modal ===== --}}
    @if($modal)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
            <div @click.outside="$wire.set('modal', null)" class="w-full sm:max-w-md bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl max-h-[90vh] flex flex-col">
                <div class="px-5 py-3 border-b border-line flex items-center justify-between">
                    <div class="font-semibold">
                        @if($modal === 'ingredient') {{ $editId ? 'Ubah bahan' : 'Bahan baru' }}
                        @elseif($modal === 'restock') Tambah stok · {{ $stockIngredient?->name }}
                        @elseif($modal === 'adjust') Hitung ulang · {{ $stockIngredient?->name }}
                        @else Resep · {{ $recipeProduct?->name }} @endif
                    </div>
                    <button type="button" wire:click="$set('modal', null)" class="tap w-8 h-8 rounded-full bg-surface-soft flex items-center justify-center" aria-label="Tutup">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-5 py-4 space-y-3">
                    @if($modal === 'ingredient')
                        <form wire:submit="saveIngredient" class="space-y-3">
                            <input type="text" wire:model="name" placeholder="Nama bahan, mis. Daging ayam" class="{{ $input }}">
                            @error('name') <span class="text-rose-600 text-xs font-medium">{{ $message }}</span> @enderror
                            <div class="grid grid-cols-3 gap-2">
                                <label class="block col-span-1"><span class="text-[12px] text-muted">Satuan<x-ui.req /></span>
                                    <x-ui.select wire:model.live="unit" :options="\App\Models\Ingredient::UNITS" wrapper="mt-1" class="h-11 px-3 text-sm" /></label>
                                <label class="block"><span class="text-[12px] text-muted">Isi kemasan ({{ $unit }})<x-ui.req /></span>
                                    <input type="text" inputmode="numeric" wire:model="packSize" class="{{ $input }}"></label>
                                <label class="block"><span class="text-[12px] text-muted">Harga kemasan</span>
                                    <input type="text" inputmode="numeric" wire:model="packPrice" placeholder="Rp" class="{{ $input }}"></label>
                            </div>
                            <p class="text-[11px] text-muted">Mis. beli ayam 1000 gram Rp 38.000 → HPP dihitung per gram.</p>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="block"><span class="text-[12px] text-muted">Peringatan bila stok ≤</span>
                                    <input type="text" inputmode="numeric" wire:model="minStock" class="{{ $input }}"></label>
                                @unless($editId)
                                    <label class="block"><span class="text-[12px] text-muted">Stok awal ({{ $unit }})</span>
                                        <input type="text" inputmode="numeric" wire:model="stock" class="{{ $input }}"></label>
                                @endunless
                            </div>
                            <div class="flex gap-2 pt-1">
                                @if($editId)
                                    <button type="button" wire:click="deleteIngredient({{ $editId }})" wire:confirm="Hapus bahan ini? Baris resep yang memakainya ikut terhapus."
                                            class="tap h-11 px-4 rounded-xl border border-danger/30 text-danger text-sm font-medium">Hapus</button>
                                @endif
                                <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
                            </div>
                        </form>
                    @elseif(in_array($modal, ['restock', 'adjust'], true))
                        <form wire:submit="saveStock" class="space-y-3">
                            <div class="text-sm text-muted">Stok sekarang <b class="text-forest-900">{{ number_format($stockIngredient?->stock ?? 0, 0, ',', '.') }} {{ $stockIngredient?->unit }}</b></div>
                            <input type="text" inputmode="numeric" wire:model="qty" autofocus
                                   placeholder="{{ $modal === 'adjust' ? 'Jumlah fisik sekarang ('.$stockIngredient?->unit.')' : 'Jumlah dibeli ('.$stockIngredient?->unit.')' }}" class="{{ $input }} !h-12 !text-[16px]">
                            @error('qty') <span class="text-rose-600 text-xs font-medium">{{ $message }}</span> @enderror
                            @if($modal === 'restock')
                                <input type="text" inputmode="numeric" wire:model="totalPrice" placeholder="Total harga beli (opsional, memperbarui HPP)" class="{{ $input }}">
                            @endif
                            <button type="submit" class="tap w-full h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
                        </form>
                    @else
                        <form wire:submit="saveRecipe" class="space-y-3">
                            <p class="text-[12px] text-muted">Bahan untuk <b>1 porsi</b>. Jual {{ $rp($recipeProduct?->selling_price) }}.</p>
                            @foreach($rows as $idx => $r)
                                @php $ing = $ingredients->firstWhere('id', (int) $r['ingredient_id']); @endphp
                                <div wire:key="row-{{ $idx }}" class="flex items-center gap-2">
                                    <x-ui.select wire:model.live="rows.{{ $idx }}.ingredient_id" placeholder="Pilih bahan" wrapper="flex-1 min-w-0" class="h-11 px-3 text-sm"
                                                 :options="$ingredients->pluck('name', 'id')->all()" />
                                    <input type="text" inputmode="numeric" wire:model.live.debounce.400ms="rows.{{ $idx }}.quantity" placeholder="0" class="{{ $input }} !w-20 text-right">
                                    <span class="w-9 text-xs text-muted">{{ $ing?->unit }}</span>
                                    <button type="button" wire:click="removeRow({{ $idx }})" class="tap w-8 h-8 rounded-full text-muted hover:text-danger flex items-center justify-center shrink-0" aria-label="Hapus">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                                    </button>
                                </div>
                            @endforeach
                            @error('rows') <span class="text-rose-600 text-xs font-medium">{{ $message }}</span> @enderror
                            <button type="button" wire:click="addRow" class="text-sm font-semibold text-primary">+ Tambah bahan</button>
                            @if($ingredients->isEmpty())
                                <p class="text-[12px] text-amber-700">Belum ada bahan. Tambahkan dulu di tab Bahan.</p>
                            @endif
                            <div class="rounded-2xl bg-canvas p-3 flex justify-between text-sm">
                                <span>HPP per porsi</span>
                                <span class="font-bold">{{ $rp($recipeCost) }}
                                    @if($recipeProduct?->selling_price > 0)
                                        <span class="text-xs font-semibold text-muted">· untung {{ (int) round(($recipeProduct->selling_price - $recipeCost) / $recipeProduct->selling_price * 100) }}%</span>
                                    @endif
                                </span>
                            </div>
                            <button type="submit" class="tap w-full h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan resep</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>

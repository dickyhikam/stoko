<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Barang')]
class extends Component
{
    public string $search = '';
    public string $filter = 'all'; // all | low | out | expiring
    public int $limit = 20;        // berapa barang yang ditampilkan saat ini

    // Form
    public bool $showForm = false;
    public ?int $editingId = null;
    public string $name = '';
    public ?int $category_id = null;
    public string $barcode = '';
    public string $unit = 'pcs';
    public int $purchase_price = 0;
    public int $selling_price = 0;
    public int $stock = 0;
    public int $min_stock = 0;
    public bool $has_expiry = false;
    public ?string $expiry_date = null;

    // Quick stock modal
    public bool $showStock = false;
    public ?int $stockProductId = null;
    public int $stockQty = 0;
    public string $stockType = 'in';
    public string $stockNote = '';

    public function updating(string $name): void
    {
        // Saat user search/ganti filter, reset limit ke awal lagi
        if (in_array($name, ['search', 'filter'], true)) {
            $this->limit = 20;
        }
    }

    public function loadMore(): void
    {
        $this->limit += 20;
    }

    public function openCreate(): void
    {
        $this->reset(['editingId', 'name', 'barcode', 'category_id', 'unit', 'purchase_price', 'selling_price', 'stock', 'min_stock', 'has_expiry', 'expiry_date']);
        $this->unit = 'pcs';
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $p = Product::findOrFail($id);
        $this->editingId = $p->id;
        $this->name = $p->name;
        $this->barcode = (string) ($p->barcode ?? '');
        $this->category_id = $p->category_id;
        $this->unit = $p->unit;
        $this->purchase_price = $p->purchase_price;
        $this->selling_price = $p->selling_price;
        $this->stock = $p->stock;
        $this->min_stock = $p->min_stock;
        $this->has_expiry = (bool) $p->has_expiry;
        $this->expiry_date = $p->expiry_date?->toDateString();
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'           => ['required', 'string', 'min:2'],
            'barcode'        => ['nullable', 'string', 'max:64'],
            'category_id'    => ['nullable', 'exists:categories,id'],
            'unit'           => ['required', 'string', 'max:20'],
            'purchase_price' => ['required', 'integer', 'min:0'],
            'selling_price'  => ['required', 'integer', 'min:0'],
            'stock'          => ['required', 'integer', 'min:0'],
            'min_stock'      => ['required', 'integer', 'min:0'],
            'has_expiry'     => ['boolean'],
            'expiry_date'    => ['nullable', 'date'],
        ], [], [
            'name' => 'Nama barang',
            'barcode' => 'Barcode',
            'unit' => 'Satuan',
            'purchase_price' => 'Harga beli',
            'selling_price'  => 'Harga jual',
            'stock'          => 'Stok',
            'min_stock'      => 'Stok minimum',
        ]);

        $data['barcode'] = trim((string) ($data['barcode'] ?? '')) ?: null;

        if ($this->editingId) {
            Product::findOrFail($this->editingId)->update($data);
            $this->dispatch('toast', message: 'Barang berhasil diperbarui');
        } else {
            $tenant = TenantContext::current();
            if (PlanLimits::isLimitReached($tenant, 'products', Product::count())) {
                $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, 'products'), type: 'warning');
                return;
            }

            Product::create($data);
            $this->dispatch('toast', message: 'Barang berhasil ditambahkan');
        }

        $this->showForm = false;
    }

    public function openStock(int $id): void
    {
        $this->reset(['stockQty', 'stockNote']);
        $this->stockProductId = $id;
        $this->stockType = 'in';
        $this->showStock = true;
    }

    public function saveStock(): void
    {
        $this->validate([
            'stockType' => ['required', 'in:in,out,adjust'],
            'stockQty'  => ['required', 'integer', 'min:1'],
        ], [], [
            'stockQty' => 'Jumlah',
        ]);

        $p = Product::findOrFail($this->stockProductId);

        if ($this->stockType === 'in') {
            $p->stock += $this->stockQty;
        } elseif ($this->stockType === 'out') {
            $p->stock = max(0, $p->stock - $this->stockQty);
        } else {
            $p->stock = $this->stockQty;
        }
        $p->save();

        StockMovement::create([
            'product_id' => $p->id,
            'type'       => $this->stockType,
            'quantity'   => $this->stockQty,
            'note'       => $this->stockNote ?: null,
        ]);

        $this->dispatch('toast', message: 'Stok berhasil diperbarui');
        $this->showStock = false;
    }

    /** Estimasi untung per item (untuk live hint). */
    public function getMarginProperty(): int
    {
        return (int) max(0, $this->selling_price - $this->purchase_price);
    }

    public function getMarginPctProperty(): ?int
    {
        if ($this->purchase_price <= 0) return null;
        return (int) round((($this->selling_price - $this->purchase_price) / $this->purchase_price) * 100);
    }

    /** Detail produk yang sedang ditambah stoknya (untuk modal info). */
    public function getStockProductProperty(): ?Product
    {
        return $this->stockProductId ? Product::find($this->stockProductId) : null;
    }

    public function with(): array
    {
        // Query utama — hanya select kolom yang dipakai di list + eager load category
        $q = Product::query()
            ->select([
                'id', 'tenant_id', 'category_id', 'name', 'barcode', 'unit',
                'purchase_price', 'selling_price', 'stock', 'min_stock',
                'has_expiry', 'expiry_date',
            ])
            ->with(['category:id,name'])
            ->orderBy('name');

        if ($this->search !== '') {
            $q->where('name', 'like', '%'.$this->search.'%');
        }
        if ($this->filter === 'low') {
            $q->whereColumn('stock', '<=', 'min_stock')->where('stock', '>', 0);
        } elseif ($this->filter === 'out') {
            $q->where('stock', '<=', 0);
        } elseif ($this->filter === 'expiring') {
            $q->where('has_expiry', true)
              ->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(30)->toDateString()]);
        }

        // Hitung semua chip dalam 1 query pakai CASE/SUM (kompatibel MySQL & SQLite)
        $expiryFrom = now()->toDateString();
        $expiryTo   = now()->addDays(30)->toDateString();

        $row = Product::query()
            ->selectRaw('
                COUNT(*) as all_count,
                SUM(CASE WHEN stock <= min_stock AND stock > 0 THEN 1 ELSE 0 END) as low_count,
                SUM(CASE WHEN stock <= 0 THEN 1 ELSE 0 END) as out_count,
                SUM(CASE WHEN has_expiry = 1 AND expiry_date BETWEEN ? AND ? THEN 1 ELSE 0 END) as expiring_count
            ', [$expiryFrom, $expiryTo])
            ->first();

        $counts = [
            'all'      => (int) ($row->all_count ?? 0),
            'low'      => (int) ($row->low_count ?? 0),
            'out'      => (int) ($row->out_count ?? 0),
            'expiring' => (int) ($row->expiring_count ?? 0),
        ];

        // Load $limit+1 untuk deteksi "ada lebih banyak" tanpa COUNT query terpisah
        $rows = $q->limit($this->limit + 1)->get();
        $hasMore = $rows->count() > $this->limit;
        $products = $rows->take($this->limit);

        return [
            'products'   => $products,
            'hasMore'    => $hasMore,
            'categories' => Category::select(['id', 'name'])->orderBy('name')->get(),
            'counts'     => $counts,
        ];
    }
};
?>

<div class="space-y-3">

    {{-- ===== Header ===== --}}
    <div class="flex items-center justify-between gap-2">
        <h1 class="text-[22px] font-semibold">Barang</h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('products.import') }}" wire:navigate
               class="tap h-10 px-3 rounded-md bg-surface border border-line text-ink font-medium text-sm flex items-center gap-1.5 hover:bg-surface-soft transition" title="Import dari Excel/CSV">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span class="hidden xs:inline">Import</span>
            </a>
            <button wire:click="openCreate" class="tap h-10 px-3.5 rounded-md bg-primary hover:bg-primary-hover text-white font-medium text-sm flex items-center gap-1.5 shadow-md shadow-primary/15">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="w-4 h-4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                Tambah
            </button>
        </div>
    </div>

    {{-- ===== Search ===== --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama barang…"
               class="w-full h-11 pl-10 pr-4 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-[15px]">
        <svg class="w-5 h-5 text-muted absolute left-3 top-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
        <div wire:loading wire:target="search" class="absolute right-3 top-3.5 text-xs text-muted">…</div>
    </div>

    {{-- ===== Filter chips dengan counter ===== --}}
    <div class="flex gap-2 overflow-x-auto -mx-4 px-4 pb-1 scrollbar-hide">
        @php
            $filters = [
                ['all',      'Semua',          $counts['all']],
                ['low',      'Stok Menipis',   $counts['low']],
                ['out',      'Stok Habis',     $counts['out']],
                ['expiring', 'Hampir Expired', $counts['expiring']],
            ];
        @endphp
        @foreach($filters as [$k, $l, $n])
            <button wire:click="$set('filter', '{{ $k }}')"
                    class="tap shrink-0 h-9 px-3 rounded-full text-sm font-medium flex items-center gap-1.5 transition
                           {{ $filter === $k
                              ? 'bg-primary text-white shadow-md shadow-primary/15'
                              : 'bg-surface border border-line text-ink hover:border-primary/30' }}">
                {{ $l }}
                @if($n > 0)
                    <span class="text-[10px] px-1.5 py-0.5 rounded-full {{ $filter === $k ? 'bg-white/25' : 'bg-surface-soft' }} font-bold">{{ $n }}</span>
                @endif
            </button>
        @endforeach
    </div>

    {{-- ===== List ===== --}}
    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line"
         wire:loading.class="opacity-60"
         wire:target="search,filter">
        @forelse($products as $p)
            @php
                $status = $p->stock <= 0 ? 'habis' : ($p->stock <= $p->min_stock ? 'menipis' : 'aman');
                $pctFull = $p->min_stock > 0 ? min(100, round(($p->stock / max(1, $p->min_stock * 2)) * 100)) : 100;
            @endphp
            <div wire:key="prod-{{ $p->id }}"
                 class="flex items-center gap-3 px-3 py-3 hover:bg-surface-soft transition group">

                {{-- Avatar inisial dengan warna status --}}
                <div class="w-10 h-10 rounded-lg flex items-center justify-center font-bold text-[15px] shrink-0
                            {{ $status === 'habis' ? 'bg-danger/10 text-danger'
                             : ($status === 'menipis' ? 'bg-warning/10 text-warning'
                             : 'bg-primary/10 text-primary') }}">
                    {{ strtoupper(substr($p->name, 0, 1)) }}
                </div>

                {{-- Info utama --}}
                <button wire:click="openEdit({{ $p->id }})" type="button"
                        class="flex-1 min-w-0 text-left">
                    <div class="flex items-center gap-1.5">
                        <span class="font-medium text-[14px] truncate">{{ $p->name }}</span>
                        @if($status === 'habis')
                            <span class="shrink-0 text-[9px] px-1.5 py-0.5 rounded bg-danger text-white font-bold tracking-wide leading-none">HABIS</span>
                        @elseif($status === 'menipis')
                            <span class="shrink-0 text-[9px] px-1.5 py-0.5 rounded bg-warning text-white font-bold tracking-wide leading-none">MENIPIS</span>
                        @endif
                    </div>
                    <div class="text-[12px] text-muted truncate mt-0.5">
                        <span class="text-primary font-semibold">Rp {{ number_format($p->selling_price, 0, ',', '.') }}</span>
                        · {{ number_format($p->stock, 0, ',', '.') }} {{ $p->unit }}
                        @if($p->has_expiry && $p->expiry_date && $p->expiry_date->isBefore(now()->addDays(30)))
                            · <span class="text-danger">exp {{ $p->expiry_date->translatedFormat('d M') }}</span>
                        @endif
                    </div>
                    {{-- Stock bar (hanya kalau menipis, tipis) --}}
                    @if($status === 'menipis')
                        <div class="mt-1.5 h-0.5 bg-surface-soft rounded-full overflow-hidden"
                             x-init="$el.querySelector('[data-w]').style.width = $el.querySelector('[data-w]').dataset.w + '%'">
                            <div class="h-full bg-warning rounded-full" data-w="{{ $pctFull }}"></div>
                        </div>
                    @endif
                </button>

                {{-- Aksi: icon-only --}}
                <div class="flex items-center gap-1 shrink-0">
                    <button wire:click="openStock({{ $p->id }})" type="button"
                            class="tap w-9 h-9 rounded-md bg-primary/10 text-primary flex items-center justify-center hover:bg-primary/20 transition"
                            title="Atur stok">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                    </button>
                    <button wire:click="openEdit({{ $p->id }})" type="button"
                            class="tap w-9 h-9 rounded-md bg-surface-soft text-ink flex items-center justify-center hover:bg-line transition"
                            title="Ubah">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                </div>
            </div>
        @empty
            <div class="rounded-lg bg-surface border-2 border-dashed border-line p-10 text-center">
                <div class="text-4xl mb-2">📦</div>
                <div class="font-semibold">{{ $search !== '' ? 'Tidak ada barang cocok' : 'Belum ada barang' }}</div>
                <div class="text-muted text-sm mt-1 max-w-xs mx-auto">
                    {{ $search !== '' ? 'Coba kata kunci lain atau tambah barang baru.' : 'Mulai catat barang yang dijual. Bisa tambah satu-satu atau import dari Excel.' }}
                </div>
                @if($search === '' && $filter === 'all')
                    <div class="mt-5 flex flex-col sm:flex-row gap-2 justify-center">
                        <button wire:click="openCreate" class="tap h-10 px-4 rounded-md bg-primary text-white text-sm font-semibold">
                            + Tambah Barang
                        </button>
                        <a href="{{ route('products.import') }}" wire:navigate class="tap h-10 px-4 rounded-md bg-surface border border-line text-ink text-sm font-medium flex items-center justify-center">
                            Import dari Excel
                        </a>
                    </div>
                @endif
            </div>
        @endforelse
    </div>

    {{-- ===== Load more ===== --}}
    @if($hasMore)
        <button wire:click="loadMore" type="button"
                class="tap w-full h-11 rounded-md bg-surface border border-line hover:bg-surface-soft text-ink text-sm font-medium flex items-center justify-center gap-2 transition mt-2"
                wire:loading.attr="disabled" wire:target="loadMore">
            <span wire:loading.remove wire:target="loadMore" class="flex items-center gap-2">
                Tampilkan lebih banyak
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span wire:loading wire:target="loadMore" class="flex items-center gap-2 text-muted">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                Memuat…
            </span>
        </button>
    @elseif($products->count() > 0 && $counts[$filter === 'all' ? 'all' : $filter] > 5)
        <div class="text-center text-xs text-muted pt-2">— semua barang sudah tampil —</div>
    @endif

    {{-- ===== Form Modal ===== --}}
    <div x-data x-show="$wire.showForm" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40 px-0 sm:px-4">
        <div x-show="$wire.showForm"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             x-transition:leave="transition ease-in duration-[180ms]"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click.outside="$wire.showForm = false"
             class="w-full sm:max-w-md bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">

            <div class="px-5 py-4 border-b border-line flex items-center justify-between bg-surface">
                <div>
                    <div class="font-semibold text-[16px]">{{ $editingId ? 'Ubah Barang' : 'Tambah Barang' }}</div>
                    <div class="text-xs text-muted">{{ $editingId ? 'Perbarui informasi barang' : 'Isi data barang baru' }}</div>
                </div>
                <button wire:click="$set('showForm', false)" class="tap w-9 h-9 rounded-full bg-surface-soft hover:bg-line flex items-center justify-center transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <form wire:submit="save" class="max-h-[80vh] overflow-y-auto">

                {{-- Section: Identitas --}}
                <div class="px-5 py-4 space-y-3">
                    <div class="text-[11px] uppercase tracking-wide text-muted font-semibold flex items-center gap-1.5">
                        <span class="w-1 h-3 bg-primary rounded-full"></span>
                        Identitas
                    </div>

                    <label class="block">
                        <span class="text-sm font-medium">Nama barang</span>
                        <input type="text" wire:model="name" placeholder="Misal: Indomie Goreng"
                               class="mt-1 block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-base">
                        @error('name') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <label class="block">
                        <span class="text-sm font-medium flex items-center justify-between">
                            <span>Barcode</span>
                            <span class="text-muted text-xs font-normal">opsional</span>
                        </span>
                        <div class="relative mt-1">
                            <svg class="w-5 h-5 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 5v14M7 5v14M11 5v14M14 5v14M18 5v14M22 5v14"/></svg>
                            <input type="text" wire:model="barcode" placeholder="Scan atau ketik" inputmode="numeric"
                                   class="block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary font-mono pl-10">
                        </div>
                        @error('barcode') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                    </label>

                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="text-sm font-medium">Kategori</span>
                            <select wire:model="category_id" class="mt-1 block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-sm">
                                <option value="">— Tidak ada —</option>
                                @foreach($categories as $c)
                                    <option value="{{ $c->id }}">{{ $c->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium">Satuan</span>
                            <input type="text" wire:model="unit" placeholder="pcs / botol"
                                   class="mt-1 block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                        </label>
                    </div>
                </div>

                {{-- Section: Harga --}}
                <div class="px-5 py-4 space-y-3 border-t border-line bg-surface-soft/40">
                    <div class="text-[11px] uppercase tracking-wide text-muted font-semibold flex items-center gap-1.5">
                        <span class="w-1 h-3 bg-primary rounded-full"></span>
                        Harga
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="text-sm font-medium">Harga beli</span>
                            <div class="mt-1">
                                <x-ui.rupiah-input wireModel="purchase_price" placeholder="0" />
                            </div>
                            @error('purchase_price') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium">Harga jual</span>
                            <div class="mt-1">
                                <x-ui.rupiah-input wireModel="selling_price" placeholder="0" />
                            </div>
                            @error('selling_price') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                        </label>
                    </div>

                    {{-- Live margin hint --}}
                    @if($purchase_price > 0 && $selling_price > 0)
                        <div class="rounded-md bg-surface border border-line p-3 flex items-center justify-between text-sm">
                            <div class="flex items-center gap-2">
                                <div class="w-7 h-7 rounded-md bg-primary/10 text-primary flex items-center justify-center">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 14l6-6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </div>
                                <div>
                                    <div class="text-muted text-[11px]">Untung per pcs</div>
                                    <div class="font-semibold text-primary">Rp {{ number_format($this->margin, 0, ',', '.') }}</div>
                                </div>
                            </div>
                            @if($this->marginPct !== null)
                                <div class="text-right">
                                    <div class="text-[11px] text-muted">Margin</div>
                                    <div class="font-semibold {{ $this->marginPct >= 20 ? 'text-primary' : ($this->marginPct >= 10 ? 'text-warning' : 'text-danger') }}">
                                        {{ $this->marginPct }}%
                                    </div>
                                </div>
                            @endif
                        </div>
                    @elseif($selling_price > 0 && $purchase_price === 0)
                        <div class="rounded-md bg-info/10 border border-info/20 p-3 text-xs text-info">
                            💡 Isi harga beli untuk lihat estimasi untung otomatis
                        </div>
                    @endif
                </div>

                {{-- Section: Stok --}}
                <div class="px-5 py-4 space-y-3 border-t border-line">
                    <div class="text-[11px] uppercase tracking-wide text-muted font-semibold flex items-center gap-1.5">
                        <span class="w-1 h-3 bg-primary rounded-full"></span>
                        Stok
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="text-sm font-medium">Stok saat ini</span>
                            <div class="mt-1">
                                <x-ui.number-input wireModel="stock" :suffix="$unit ?: 'pcs'" placeholder="0" />
                            </div>
                            @error('stock') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="text-sm font-medium">Min. stok</span>
                            <div class="mt-1">
                                <x-ui.number-input wireModel="min_stock" :suffix="$unit ?: 'pcs'" placeholder="0" />
                            </div>
                            <span class="text-[11px] text-muted mt-1 block">Alarm saat stok ≤ angka ini</span>
                            @error('min_stock') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </div>

                {{-- Section: Expired --}}
                <div class="px-5 py-4 space-y-3 border-t border-line bg-surface-soft/40">
                    <div class="text-[11px] uppercase tracking-wide text-muted font-semibold flex items-center gap-1.5">
                        <span class="w-1 h-3 bg-primary rounded-full"></span>
                        Kadaluarsa
                    </div>

                    <label class="flex items-start gap-3 p-3 rounded-md bg-surface border border-line cursor-pointer hover:border-primary/30 transition">
                        <input type="checkbox" wire:model.live="has_expiry"
                               class="mt-0.5 rounded border-line text-primary focus:ring-primary shrink-0">
                        <div class="min-w-0">
                            <div class="text-sm font-medium">Barang punya tanggal kadaluarsa</div>
                            <div class="text-[12px] text-muted mt-0.5">Aktifkan untuk barang yang bisa expired (makanan, minuman, obat).</div>
                        </div>
                    </label>

                    @if($has_expiry)
                        <label class="block">
                            <span class="text-sm font-medium">Tanggal expired</span>
                            <input type="date" wire:model="expiry_date"
                                   class="mt-1 block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                        </label>
                    @endif
                </div>

                {{-- Sticky bottom action --}}
                <div class="sticky bottom-0 px-5 py-4 border-t border-line bg-surface flex gap-2">
                    <button type="button" wire:click="$set('showForm', false)" class="tap flex-1 h-11 rounded-md bg-surface-soft hover:bg-line text-ink font-medium transition">
                        Batal
                    </button>
                    <button type="submit" class="tap flex-[2] h-11 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold shadow-md shadow-primary/20 transition"
                            wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">{{ $editingId ? 'Simpan Perubahan' : 'Tambah Barang' }}</span>
                        <span wire:loading wire:target="save" class="inline-flex items-center gap-2">
                            <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                            Menyimpan…
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- ===== Stock Modal ===== --}}
    <div x-data x-show="$wire.showStock" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40 px-0 sm:px-4">
        <div x-show="$wire.showStock"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showStock = false"
             class="w-full sm:max-w-sm bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">

            <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                <div>
                    <div class="font-semibold">Atur Stok</div>
                    @if($this->stockProduct)
                        <div class="text-xs text-muted truncate">{{ $this->stockProduct->name }}</div>
                    @endif
                </div>
                <button wire:click="$set('showStock', false)" class="tap w-9 h-9 rounded-full bg-surface-soft hover:bg-line flex items-center justify-center">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <form wire:submit="saveStock" class="px-5 py-4 space-y-3">

                {{-- Stok sekarang & preview hasil --}}
                @if($this->stockProduct)
                    @php
                        $current = (int) $this->stockProduct->stock;
                        $unit = $this->stockProduct->unit;
                        $after = match($stockType) {
                            'in'     => $current + $stockQty,
                            'out'    => max(0, $current - $stockQty),
                            'adjust' => $stockQty,
                        };
                        $diff = $after - $current;
                    @endphp
                    <div class="rounded-md bg-surface-soft p-3 flex items-center justify-between text-sm">
                        <div>
                            <div class="text-[11px] text-muted">Stok sekarang</div>
                            <div class="font-semibold">{{ number_format($current, 0, ',', '.') }} {{ $unit }}</div>
                        </div>
                        <svg class="w-4 h-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <div class="text-right">
                            <div class="text-[11px] text-muted">Jadi</div>
                            <div class="font-semibold flex items-center gap-1.5 justify-end
                                {{ $diff > 0 ? 'text-primary' : ($diff < 0 ? 'text-danger' : 'text-ink') }}">
                                {{ number_format($after, 0, ',', '.') }} {{ $unit }}
                                @if($diff !== 0 && $stockQty > 0)
                                    <span class="text-[10px] px-1.5 py-0.5 rounded {{ $diff > 0 ? 'bg-primary/10' : 'bg-danger/10' }}">
                                        {{ $diff > 0 ? '+' : '' }}{{ $diff }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Type selector --}}
                <div class="grid grid-cols-3 gap-2">
                    @foreach([
                        ['in',     'Masuk',  '↗', 'primary'],
                        ['out',    'Keluar', '↘', 'danger'],
                        ['adjust', 'Set',    '=', 'warning'],
                    ] as [$k, $l, $arrow, $color])
                        <button type="button" wire:click="$set('stockType', '{{ $k }}')"
                                class="tap h-12 rounded-md text-sm font-semibold flex flex-col items-center justify-center gap-0.5 transition
                                       {{ $stockType === $k ? "bg-$color text-white shadow-md" : 'bg-surface-soft text-ink hover:bg-line' }}">
                            <span class="text-base leading-none">{{ $arrow }}</span>
                            <span>{{ $l }}</span>
                        </button>
                    @endforeach
                </div>

                <label class="block">
                    <span class="text-sm font-medium flex items-center justify-between">
                        <span>Jumlah</span>
                        @if($this->stockProduct)
                            <span class="text-muted text-xs font-normal">{{ $this->stockProduct->unit }}</span>
                        @endif
                    </span>
                    <div class="mt-1">
                        <x-ui.number-input wireModel="stockQty" :suffix="$this->stockProduct?->unit ?: 'pcs'" placeholder="0" :min="1" />
                    </div>
                    @error('stockQty') <span class="text-danger text-xs mt-1 block">{{ $message }}</span> @enderror

                    {{-- Quick chips --}}
                    <div class="mt-2 flex gap-1.5 flex-wrap">
                        @foreach([5, 10, 20, 50, 100] as $q)
                            <button type="button" wire:click="$set('stockQty', {{ $q }})"
                                    class="tap text-xs px-2.5 py-1 rounded-md bg-surface-soft hover:bg-line font-medium transition">
                                +{{ $q }}
                            </button>
                        @endforeach
                    </div>
                </label>

                <label class="block">
                    <span class="text-sm font-medium flex items-center justify-between">
                        <span>Catatan</span>
                        <span class="text-muted text-xs font-normal">opsional</span>
                    </span>
                    <input type="text" wire:model="stockNote" placeholder="Misal: Restok dari supplier"
                           class="mt-1 block w-full h-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                </label>

                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showStock', false)" class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium">Batal</button>
                    <button type="submit" class="tap flex-[2] h-11 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold shadow-md shadow-primary/20">
                        <span wire:loading.remove wire:target="saveStock">Simpan Stok</span>
                        <span wire:loading wire:target="saveStock">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

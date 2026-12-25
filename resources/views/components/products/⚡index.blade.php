<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVisual;
use App\Services\VisualMatcher;
use App\Models\StockMovement;
use App\Support\Limits;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
class extends Component
{
    /** Judul ikut jenis usaha: "Menu" untuk warung, "Barang" untuk toko. */
    public function rendering($view): void
    {
        $view->title(\App\Support\BusinessType::term('product'));
    }

    public string $search = '';
    public string $filter = 'all'; // all | low | out | expiring
    public ?int $categoryFilter = null; // null = semua, 0 = tanpa kategori
    public int $limit = 20;        // berapa barang yang ditampilkan saat ini

    // Quick stock modal
    public bool $showStock = false;
    public ?int $stockProductId = null;
    public ?int $stockQty = null;
    public string $stockType = 'in';
    public string $stockNote = '';

    public function updating(string $name): void
    {
        // Saat user search/ganti filter, reset limit ke awal lagi
        if (in_array($name, ['search', 'filter', 'categoryFilter'], true)) {
            $this->limit = 20;
        }
    }

    public function loadMore(): void
    {
        $this->limit += 20;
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
            // "Set" boleh 0 (stok habis); masuk/keluar minimal 1
            'stockQty'  => ['required', 'integer', 'min:'.($this->stockType === 'adjust' ? 0 : 1), 'max:'.Limits::STOCK],
            'stockNote' => ['nullable', 'string', 'max:200'],
        ], [], [
            'stockQty' => 'Jumlah', 'stockNote' => 'Catatan',
        ]);

        $short = null;

        DB::transaction(function () use (&$short) {
            // Dikunci: penjualan yang masuk bersamaan tidak tertimpa, dan selisih "Set" dihitung dari stok terbaru
            $p = Product::lockForUpdate()->findOrFail($this->stockProductId);
            $before = (int) $p->stock;
            // Keluar melebihi stok: dulu stoknya jadi 0 tapi riwayat mencatat jumlah penuh
            if ($this->stockType === 'out' && $this->stockQty > $before) {
                $short = 'Stok '.$p->name.' hanya '.number_format($before, 0, ',', '.').' '.$p->unit.'.';
                return;
            }
            if ($this->stockType === 'in' && $before + $this->stockQty > Limits::STOCK) {
                $short = 'Stok '.$p->name.' tidak boleh lebih dari '.Limits::show(Limits::STOCK).' '.$p->unit.'.';
                return;
            }
            $p->stock = match ($this->stockType) {
                'in'    => $before + $this->stockQty,
                'out'   => $before - $this->stockQty,
                default => $this->stockQty,
            };
            $set = $this->stockType === 'adjust';
            if ($set && $p->stock === $before) {
                return;   // sudah sama, tidak ada yang berubah
            }
            $p->save();

            StockMovement::create([
                'product_id'  => $p->id,
                'type'        => $this->stockType,
                // Masuk/keluar: jumlahnya. Set: selisih bertanda, sama dengan opname
                'quantity'    => $set ? $p->stock - $before : $this->stockQty,
                'stock_after' => $p->stock,
                'note'        => $this->stockNote ?: null,
            ]);
        });

        if ($short) {
            $this->addError('stockQty', $short);
            return;
        }

        $this->dispatch('toast', message: 'Stok berhasil diperbarui');
        $this->showStock = false;
    }

    /** Detail produk yang sedang ditambah stoknya (untuk modal info). */
    public function getStockProductProperty(): ?Product
    {
        return $this->stockProductId ? Product::find($this->stockProductId) : null;
    }

    /**
     * "Ajari kamera": simpan sidik jari visual barang dari beberapa foto di HP.
     *
     * @param  array<int, string>  $vectors  base64 float32 per foto
     * @return array{total:int}
     */
    public function saveVisuals(int $productId, array $vectors): array
    {
        abort_unless(PlanLimits::can(TenantContext::current(), 'visual_scan') && ! \App\Support\BusinessType::isFnb(), 403);
        $product = Product::findOrFail($productId); // terbatas ke toko aktif (global scope)
        abort_if(count($vectors) < 1 || count($vectors) > VisualMatcher::TEACH_MAX, 422);

        $decoded = array_map(fn ($v) => VisualMatcher::decode((string) $v), $vectors);
        $matcher = app(VisualMatcher::class);
        $matcher->store($product, $decoded, 'teach');

        return ['total' => $matcher->counts($product->tenant_id)[$product->id] ?? 0];
    }

    public function clearVisuals(int $productId): void
    {
        $product = Product::findOrFail($productId);
        ProductVisual::where('product_id', $product->id)->delete();
        $this->dispatch('toast', message: 'Data kamera '.$product->name.' dihapus');
    }

    public function showAll(): void
    {
        $this->reset('search', 'filter', 'categoryFilter');
    }

    public function with(): array
    {
        // Query utama — hanya select kolom yang dipakai di list + eager load category
        $q = Product::query()
            ->select([
                'id', 'tenant_id', 'category_id', 'name', 'image_path', 'is_active', 'barcode', 'unit',
                'purchase_price', 'selling_price', 'stock', 'track_stock', 'min_stock',
                'has_expiry', 'expiry_date',
            ])
            ->with(['category:id,name,display_mode'])
            // Warung: tampilkan grup pilihan (level, topping) di kartu menu
            ->when(\App\Support\BusinessType::isFnb(), fn ($q) => $q->with('modifierGroups:id,name'));

        // F&B: daftar menu dikelompokkan per kategori (tanpa kategori paling bawah)
        $groupByCategory = \App\Support\BusinessType::isFnb() && $this->search === '' && $this->categoryFilter === null;
        if ($groupByCategory) {
            $q->orderByRaw('category_id IS NULL')
              ->orderBy(Category::select('name')->whereColumn('categories.id', 'products.category_id'));
        }
        $q->orderBy('name');

        if ($this->categoryFilter === 0) {
            $q->whereNull('category_id');
        } elseif ($this->categoryFilter !== null) {
            $q->where('category_id', $this->categoryFilter);
        }

        // Barcode dicocokkan persis: hasil scan atau ketikan lengkap langsung ketemu barangnya
        $find = trim($this->search);
        if ($find !== '') {
            $q->where(fn ($w) => $w->where('name', 'like', '%'.$find.'%')->orWhere('barcode', $find));
        }
        if ($this->filter === 'low') {
            $q->active()->lowStock();
        } elseif ($this->filter === 'out') {
            $q->active()->outOfStock();
        } elseif ($this->filter === 'expiring') {
            $q->active()->expiringSoon(30);
        }

        // Hitung semua chip dalam 1 query pakai CASE/SUM (kompatibel MySQL & SQLite)
        $expiryTo   = now()->addDays(30)->toDateString();

        $row = Product::query()
            ->selectRaw('
                COUNT(*) as all_count,
                SUM(CASE WHEN is_active = 1 AND track_stock = 1 AND stock <= min_stock AND stock > 0 THEN 1 ELSE 0 END) as low_count,
                SUM(CASE WHEN is_active = 1 AND track_stock = 1 AND stock <= 0 THEN 1 ELSE 0 END) as out_count,
                SUM(CASE WHEN is_active = 1 AND has_expiry = 1 AND expiry_date <= ? AND (track_stock = 0 OR stock > 0) THEN 1 ELSE 0 END) as expiring_count
            ', [$expiryTo])
            ->first();

        $counts = [
            'all'      => (int) ($row->all_count ?? 0),
            'low'      => (int) ($row->low_count ?? 0),
            'out'      => (int) ($row->out_count ?? 0),
            'expiring' => (int) ($row->expiring_count ?? 0),
        ];

        // Lencana tiap kategori menghitung semua isinya, bukan hanya yang sudah dimuat ke layar
        $groupCounts = $groupByCategory
            ? (clone $q)->reorder()->toBase()->select('category_id')->selectRaw('COUNT(*) as n')->groupBy('category_id')->pluck('n', 'category_id')
            : collect();

        // Load $limit+1 untuk deteksi "ada lebih banyak" tanpa COUNT query terpisah
        $rows = $q->limit($this->limit + 1)->get();
        $hasMore = $rows->count() > $this->limit;
        $products = $rows->take($this->limit);

        return [
            'term'       => \App\Support\BusinessType::term('product'),
            'products'   => $products,
            'hasMore'    => $hasMore,
            'categories' => Category::select(['id', 'name'])->orderBy('name')->get(),
            'counts'     => $counts,
            'groupByCategory' => $groupByCategory,
            'groupCounts' => $groupCounts,
            'visualCounts' => app(VisualMatcher::class)->counts(TenantContext::id()),
            // Kenali dari kamera hanya ada di kasir toko; kasir warung memakai tombol menu
            'canVisual'    => PlanLimits::can(TenantContext::current(), 'visual_scan') && ! \App\Support\BusinessType::isFnb(),
        ];
    }
};
?>

@php
    $isFnb = \App\Support\BusinessType::isFnb();
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    // Monogram (barang tanpa foto): warna stabil per id, sama dengan kartu di halaman jual
    $tones = ['bg-zest-soft text-forest-800', 'bg-amber-100 text-amber-800', 'bg-sky-100 text-sky-800', 'bg-rose-100 text-rose-800', 'bg-violet-100 text-violet-800', 'bg-emerald-100 text-emerald-800'];
    $tone = fn ($id) => $tones[$id % count($tones)];
    $initials = function ($name) {
        $words = collect(preg_split('/\s+/', trim($name)))->filter(fn ($w) => preg_match('/^\p{L}/u', $w));
        $letters = $words->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('');
        return mb_strtoupper($letters !== '' ? $letters : mb_substr(trim($name), 0, 2));
    };
    // Ringkasan stok sekaligus filter. Warung jarang menghitung stok: kartu hanya tampil kalau ada isinya
    $filters = collect([
        ['all',      'Semua',          $counts['all'],      'package',   'bg-forest-900 text-zest'],
        ['low',      'Stok Menipis',   $counts['low'],      'alert',     'bg-amber-100 text-amber-700'],
        ['out',      'Stok Habis',     $counts['out'],      'ban',       'bg-rose-100 text-rose-700'],
        ['expiring', 'Cek Expired', $counts['expiring'], 'hourglass', 'bg-sky-100 text-sky-700'],
    ])->filter(fn ($f) => ! $isFnb || $f[0] === 'all' || $f[2] > 0 || $filter === $f[0]);
    // Kosong = tanpa kelompok sama sekali, supaya penjelasan di @empty tampil
    $groups = match (true) {
        $products->isEmpty() => collect(),
        $groupByCategory     => $products->groupBy(fn ($p) => $p->category_id ?? 0),
        default              => collect([null => $products]),
    };
    $narrowed = $search !== '' || $filter !== 'all' || $categoryFilter !== null;
@endphp

<div class="space-y-4">

    {{-- ===== Header ===== --}}
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">{{ $term }}</h1>
            <p class="text-[13px] text-forest-900/50">{{ $counts['all'] }} {{ mb_strtolower($term) }} · {{ $categories->count() }} kategori</p>
        </div>
        <div class="flex items-center gap-2">
            @php $hasOptions = \App\Support\BusinessType::allows('menu_options'); @endphp
                <a href="{{ route($hasOptions ? 'menu.options' : 'products.categories') }}" wire:navigate title="{{ $hasOptions ? 'Kategori & pilihan menu' : 'Kelola kategori' }}"
                   class="tap h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-[14px] font-semibold flex items-center gap-2">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-forest-900/60"><path d="M4 6h16M4 12h10M4 18h6" stroke-linecap="round"/></svg>
                    <span class="hidden xs:inline">{{ $hasOptions ? 'Pilihan' : 'Kategori' }}</span>
                </a>
            <a href="{{ route('products.import') }}" wire:navigate title="Import dari Excel/CSV" data-tour="products-import"
               class="tap h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-[14px] font-semibold flex items-center gap-2">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-forest-900/60"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span class="hidden xs:inline">Import</span>
            </a>
            <a href="{{ route('products.create') }}" wire:navigate data-tour="products-add"
                    class="tap h-11 pl-4 pr-1.5 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2.5 transition">
                Tambah
                <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-4 h-4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                </span>
            </a>
        </div>
    </div>

    {{-- Fitur baru "kenali barang dari kamera": banner sampai cara pakainya dibuka atau ditutup --}}
    @if($canVisual && ! \App\Support\Guide::hasSeen(auth()->user(), 'visual'))
        <div x-data="{ hide: false }" x-show="! hide" @visual-howto-closed.window="hide = true"
             class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-4 pr-12 flex items-start gap-3.5">
            <span class="w-11 h-11 shrink-0 rounded-2xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="camera" class="w-5 h-5" /></span>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="text-[10px] font-extrabold tracking-wide px-2 py-0.5 rounded-lg bg-zest text-forest-900">BARU</span>
                    <span class="font-bold text-[15px] leading-snug">Barang tanpa barcode? Ajari kamera</span>
                </div>
                <p class="mt-1 text-[13px] text-white/65 leading-snug">Gorengan, rokok ketengan, atau barang curah bisa dikenali kamera HP di layar jual. Mulai dari ikon kamera di tiap barang.</p>
                <button type="button" @click="$dispatch('visual-howto')" class="tap mt-3 h-9 px-4 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 text-[13px] font-semibold transition">Lihat caranya</button>
            </div>
            <button type="button" @click="hide = true; $dispatch('visual-howto-dismiss')" aria-label="Tutup"
                    class="absolute top-3 right-3 w-8 h-8 rounded-lg text-white/50 hover:text-white hover:bg-white/10 flex items-center justify-center">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
            </button>
        </div>
    @endif

    {{-- ===== Ringkasan stok = filter ===== --}}
    @if($filters->count() > 1)
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5" data-tour="products-filter">
            @foreach($filters as [$k, $l, $n, $icon, $iconTone])
                @php $on = $filter === $k; @endphp
                <button wire:click="$set('filter', '{{ $k }}')" type="button" aria-pressed="{{ $on ? 'true' : 'false' }}"
                        class="enter-rise tap text-left rounded-2xl p-4 border transition-all duration-200
                               {{ $on ? 'bg-forest-900 border-forest-900 text-white shadow-xl' : 'bg-white border-forest-900/5 hover:border-forest-900/15 hover:-translate-y-0.5' }}"
                        style="--d: {{ $loop->index * 50 }}ms">
                    <span class="w-9 h-9 rounded-xl flex items-center justify-center {{ $on ? 'bg-white/10 text-zest' : $iconTone }}"><x-icon :name="$icon" class="w-[18px] h-[18px]" stroke="2" /></span>
                    <span class="mt-3 block text-[24px] font-extrabold tracking-tight leading-none">{{ number_format($n, 0, ',', '.') }}</span>
                    <span class="mt-1 block text-[12px] font-medium {{ $on ? 'text-white/60' : 'text-forest-900/50' }}">{{ $l }}</span>
                </button>
            @endforeach
        </div>
    @endif

    {{-- ===== Cari + kategori ===== --}}
    <div class="enter-rise [--d:120ms] rounded-2xl bg-white border border-forest-900/5 p-2 space-y-2">
        <div class="relative">
            <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ $isFnb ? 'Cari nama menu…' : 'Cari nama atau barcode…' }}" aria-label="Cari {{ mb_strtolower($term) }}"
                   class="w-full h-12 pl-12 pr-10 rounded-2xl border-0 bg-canvas placeholder:text-forest-900/35 focus:ring-4 focus:ring-zest/50 text-[15px]">
            <svg wire:loading wire:target="search" class="w-4 h-4 animate-spin text-forest-900/40 absolute right-4 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
        </div>
        @if($categories->isNotEmpty())
            <div class="flex gap-1 overflow-x-auto px-0.5 pb-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach(collect([[null, 'Semua kategori']])->concat($categories->map(fn ($c) => [$c->id, $c->name]))->push([0, 'Tanpa kategori']) as [$cid, $cname])
                    <button wire:click="$set('categoryFilter', {{ $cid === null ? 'null' : $cid }})" type="button"
                            class="tap shrink-0 h-9 px-4 rounded-lg text-[13px] font-semibold whitespace-nowrap transition-colors
                                   {{ $categoryFilter === $cid ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900 hover:bg-canvas' }}">
                        {{ $cname }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ===== Daftar (warung: satu kartu per kategori) ===== --}}
    <div class="space-y-4" wire:loading.class="opacity-60" wire:target="search,filter,categoryFilter" data-tour="products-list">
        @forelse($groups as $groupId => $items)
            <section wire:key="grp-{{ $groupId ?? 'all' }}" class="enter-rise rounded-2xl bg-white border border-forest-900/5 overflow-hidden" style="--d: {{ 160 + min($loop->index, 4) * 60 }}ms">
                @if($groupByCategory)
                    <div class="px-4 pt-4 pb-2 flex items-center justify-between">
                        <h2 class="text-[15px] font-bold flex items-center gap-2">
                            {{ $items->first()->category?->name ?? 'Tanpa kategori' }}
                            @if($items->first()->category?->isPrasmanan())
                                <span class="h-5 px-2 rounded-lg bg-amber-100 text-amber-800 text-[10px] font-bold flex items-center">Prasmanan</span>
                            @endif
                        </h2>
                        <span class="h-6 px-2.5 rounded-lg bg-canvas text-[11px] font-semibold text-forest-900/55 flex items-center">{{ number_format((int) ($groupCounts[$items->first()->category_id ?? ''] ?? $items->count()), 0, ',', '.') }} {{ mb_strtolower($term) }}</span>
                    </div>
                @endif
                @if($isFnb)
                    <ul class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 px-3 pb-3 {{ $groupByCategory ? 'pt-1' : 'pt-3' }}">
                        @foreach($items as $p)
                            @php
                                $status = ! $p->track_stock ? 'bebas' : ($p->stock <= 0 ? 'habis' : ($p->stock <= $p->min_stock ? 'menipis' : 'ok'));
                                $vc = $visualCounts[$p->id] ?? 0;
                                $mods = $p->modifierGroups;
                            @endphp
                            <li wire:key="prod-{{ $p->id }}" class="group relative rounded-2xl bg-white border border-forest-900/[0.07] hover:border-forest-900/20 hover:-translate-y-0.5 transition-all duration-200 overflow-hidden">
                                <a href="{{ route('products.edit', $p->id) }}" wire:navigate class="block" aria-label="Ubah {{ $p->name }}">
                                    <div class="relative aspect-[16/10] flex items-center justify-center {{ $p->image_path ? 'bg-canvas' : ($p->is_active ? $tone($p->id) : 'bg-canvas text-forest-900/35') }}">
                                        @if($p->image_path)
                                            <img src="{{ $p->image_url }}" alt="" loading="lazy" class="absolute inset-0 w-full h-full object-cover {{ $p->is_active ? '' : 'opacity-50 grayscale' }}">
                                        @else
                                            <span class="text-[26px] font-extrabold tracking-tight">{{ $initials($p->name) }}</span>
                                        @endif
                                        @if(! $p->is_active)
                                            <span class="absolute top-2 left-2 h-6 px-2 rounded-lg bg-white/90 text-forest-900/60 text-[10.5px] font-bold flex items-center">Nonaktif</span>
                                        @elseif($status === 'habis')
                                            <span class="absolute top-2 left-2 h-6 px-2 rounded-lg bg-rose-600 text-white text-[10.5px] font-bold flex items-center">Habis</span>
                                        @elseif($status === 'menipis')
                                            <span class="absolute top-2 left-2 h-6 px-2 rounded-lg bg-amber-400 text-forest-900 text-[10.5px] font-bold flex items-center">Sisa {{ number_format($p->stock, 0, ',', '.') }}</span>
                                        @endif
                                    </div>
                                    <div class="p-3">
                                        <div class="text-[14px] font-semibold leading-snug line-clamp-2 min-h-[2.6em] {{ $p->is_active ? '' : 'text-forest-900/45' }}">{{ $p->name }}</div>
                                        <div class="mt-1 text-[16px] font-extrabold tracking-tight tabular-nums"><span class="text-[10px] font-bold text-forest-600 align-top mr-0.5">Rp</span>{{ number_format($p->selling_price, 0, ',', '.') }}</div>
                                        @if($mods->isNotEmpty())
                                            <div class="mt-2 flex flex-wrap gap-1">
                                                @foreach($mods->take(2) as $m)
                                                    <span class="h-5 px-2 rounded-lg bg-canvas text-[10.5px] font-semibold text-forest-900/60 flex items-center truncate max-w-full">{{ $m->name }}</span>
                                                @endforeach
                                                @if($mods->count() > 2)
                                                    <span class="h-5 px-2 rounded-lg bg-canvas text-[10.5px] font-semibold text-forest-900/60 flex items-center">+{{ $mods->count() - 2 }}</span>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </a>
                                {{-- Aksi cepat di pojok foto (di luar <a> supaya tidak ikut membuka form) --}}
                                <div class="absolute top-2 right-2 flex gap-1">
                                    @if($p->track_stock)
                                        <button wire:click="openStock({{ $p->id }})" type="button" title="Atur stok" aria-label="Atur stok {{ $p->name }}"
                                                class="tap w-8 h-8 rounded-full bg-white text-forest-900 hover:bg-zest shadow-sm flex items-center justify-center transition-colors">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                        </button>
                                    @endif
                                    @if($canVisual)
                                        <button type="button" @click="$dispatch('teach-visual', { id: {{ $p->id }}, name: @js($p->name), count: {{ $vc }} })"
                                                title="{{ $vc ? 'Dikenali kamera ('.$vc.' foto) · ajari lagi' : 'Ajari kamera mengenali menu ini' }}" aria-label="Ajari kamera"
                                                class="tap relative w-8 h-8 rounded-full bg-white shadow-sm flex items-center justify-center transition-colors {{ $vc ? 'text-forest-900' : 'text-forest-900/50 hover:text-forest-900' }}">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg>
                                            @if($vc)<span class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-forest-900 text-zest text-[9px] font-bold flex items-center justify-center ring-2 ring-white">✓</span>@endif
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @else
                <ul class="divide-y divide-forest-900/5 {{ $groupByCategory ? '' : 'pt-1' }}">
                    @foreach($items as $p)
                        @php
                            $status = ! $p->track_stock ? 'bebas' : ($p->stock <= 0 ? 'habis' : ($p->stock <= $p->min_stock ? 'menipis' : 'ok'));
                            $pctFull = $p->min_stock > 0 ? min(100, (int) round(($p->stock / max(1, $p->min_stock * 2)) * 100)) : 100;
                            $vc = $visualCounts[$p->id] ?? 0;
                        @endphp
                        <li wire:key="prod-{{ $p->id }}" class="group flex items-center gap-3 px-4 py-3 hover:bg-canvas/70 transition-colors">
                            {{-- Foto atau monogram --}}
                            <a href="{{ route('products.edit', $p->id) }}" wire:navigate class="shrink-0" aria-label="Ubah {{ $p->name }}">
                                @if($p->image_path)
                                    <img src="{{ $p->image_url }}" alt="" loading="lazy" class="w-12 h-12 rounded-2xl object-cover ring-1 ring-forest-900/5 {{ $p->is_active ? '' : 'opacity-50 grayscale' }}">
                                @else
                                    <span class="w-12 h-12 rounded-2xl flex items-center justify-center text-[14px] font-extrabold tracking-tight {{ $p->is_active ? $tone($p->id) : 'bg-canvas text-forest-900/35' }}">{{ $initials($p->name) }}</span>
                                @endif
                            </a>

                            {{-- Info --}}
                            <a href="{{ route('products.edit', $p->id) }}" wire:navigate class="flex-1 min-w-0 text-left">
                                <span class="flex items-center gap-1.5 min-w-0">
                                    <span class="font-semibold text-[14px] truncate {{ $p->is_active ? '' : 'text-forest-900/45' }}">{{ $p->name }}</span>
                                    @if(! $p->is_active)
                                        <span class="shrink-0 h-5 px-1.5 rounded-lg bg-canvas text-forest-900/50 text-[10px] font-bold flex items-center">Nonaktif</span>
                                    @elseif($status === 'habis')
                                        <span class="shrink-0 h-5 px-1.5 rounded-lg bg-rose-100 text-rose-700 text-[10px] font-bold flex items-center">Habis</span>
                                    @elseif($status === 'menipis')
                                        <span class="shrink-0 h-5 px-1.5 rounded-lg bg-amber-100 text-amber-700 text-[10px] font-bold flex items-center">Menipis</span>
                                    @endif
                                </span>
                                <span class="mt-0.5 flex items-center gap-1.5 text-[12px] text-forest-900/50 min-w-0">
                                    @if(! $groupByCategory && $p->category)<span class="truncate">{{ $p->category->name }}</span><span class="text-forest-900/20">·</span>@endif
                                    <span class="shrink-0">{{ $p->unit }}</span>
                                    @if($p->barcode)<span class="text-forest-900/20 hidden sm:inline">·</span><span class="hidden sm:inline truncate font-mono text-[11px]">{{ $p->barcode }}</span>@endif
                                    @if($p->has_expiry && $p->expiry_date && $p->expiry_date->isBefore(now()->addDays(30)))
                                        <span class="text-forest-900/20">·</span><span class="shrink-0 text-rose-600 font-medium">{{ $p->expiry_date->isBefore(today()) ? 'sudah expired' : 'exp' }} {{ $p->expiry_date->translatedFormat('d M') }}</span>
                                    @endif
                                </span>
                            </a>

                            {{-- Harga + stok --}}
                            <div class="hidden sm:block w-32 shrink-0 text-right">
                                <div class="text-[15px] font-extrabold tracking-tight"><span class="text-[10px] font-bold text-forest-600 align-top mr-0.5">Rp</span>{{ number_format($p->selling_price, 0, ',', '.') }}</div>
                                @if($p->track_stock)
                                    <div class="mt-1 flex items-center justify-end gap-1.5">
                                        <span class="h-1 w-12 rounded-full bg-forest-900/[0.07] overflow-hidden"><span class="block h-full rounded-full {{ $status === 'habis' ? 'bg-rose-500' : ($status === 'menipis' ? 'bg-amber-400' : 'bg-forest-700') }}" style="width: {{ $status === 'habis' ? 0 : max(8, $pctFull) }}%"></span></span>
                                        <span class="text-[11px] font-semibold {{ $status === 'habis' ? 'text-rose-600' : ($status === 'menipis' ? 'text-amber-600' : 'text-forest-900/50') }}">{{ number_format($p->stock, 0, ',', '.') }}</span>
                                    </div>
                                @else
                                    <div class="mt-1 text-[11px] text-forest-900/40">tanpa stok</div>
                                @endif
                            </div>

                            {{-- Aksi --}}
                            <div class="flex items-center gap-1 shrink-0">
                                <div class="sm:hidden text-right mr-1">
                                    <div class="text-[13px] font-extrabold">{{ $rp($p->selling_price) }}</div>
                                    @if($p->track_stock)<div class="text-[11px] {{ $status === 'habis' ? 'text-rose-600' : ($status === 'menipis' ? 'text-amber-600' : 'text-forest-900/45') }}">Stok {{ number_format($p->stock, 0, ',', '.') }}</div>@endif
                                </div>
                                @if($p->track_stock)
                                    <button wire:click="openStock({{ $p->id }})" type="button" title="Atur stok" aria-label="Atur stok {{ $p->name }}"
                                            class="tap w-9 h-9 rounded-full bg-zest-soft text-forest-800 hover:bg-zest flex items-center justify-center transition-colors">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                    </button>
                                @endif
                                @if($canVisual)
                                    <button type="button" @click="$dispatch('teach-visual', { id: {{ $p->id }}, name: @js($p->name), count: {{ $vc }} })"
                                            title="{{ $vc ? 'Dikenali kamera ('.$vc.' foto) · ajari lagi' : 'Ajari kamera mengenali barang ini' }}" aria-label="Ajari kamera"
                                            class="tap relative w-9 h-9 rounded-full flex items-center justify-center transition-colors {{ $vc ? 'bg-zest-soft text-forest-900' : 'bg-canvas text-forest-900/50 hover:text-forest-900' }}">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3z"/><circle cx="12" cy="13" r="3"/></svg>
                                        @if($vc)<span class="absolute -top-1 -right-1 w-4 h-4 rounded-full bg-forest-900 text-zest text-[9px] font-bold flex items-center justify-center ring-2 ring-white">✓</span>@endif
                                    </button>
                                @endif
                                <a href="{{ route('products.edit', $p->id) }}" wire:navigate title="Ubah" aria-label="Ubah {{ $p->name }}"
                                        class="tap w-9 h-9 rounded-full bg-canvas text-forest-900/70 hover:bg-forest-900 hover:text-white flex items-center justify-center transition-colors">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 20h9 M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4 12.5-12.5z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </a>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @endif
            </section>
        @empty
            <div class="enter-rise rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-12 text-center">
                <span class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="package" class="w-6 h-6" /></span>
                <div class="mt-4 font-semibold">{{ $narrowed ? 'Tidak ada '.mb_strtolower($term).' yang cocok' : 'Belum ada '.mb_strtolower($term) }}</div>
                <div class="text-forest-900/50 text-sm mt-1 max-w-xs mx-auto">
                    {{ $narrowed ? 'Coba kata kunci lain, atau tampilkan semuanya.' : 'Mulai catat '.mb_strtolower($term).' yang dijual. Bisa tambah satu-satu atau import dari Excel.' }}
                </div>
                @if($narrowed)
                    <button type="button" wire:click="showAll" class="tap mt-5 h-11 px-5 rounded-lg bg-forest-900 text-white text-sm font-semibold">Tampilkan semua</button>
                @else
                    <div class="mt-5 flex flex-col sm:flex-row gap-2 justify-center">
                        <a href="{{ route('products.create') }}" wire:navigate class="tap h-11 px-5 rounded-lg bg-forest-900 text-white hover:bg-forest-800 transition text-sm font-semibold flex items-center justify-center">
                            + Tambah {{ $term }}
                        </a>
                        <a href="{{ route('products.import') }}" wire:navigate class="tap h-11 px-5 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-sm font-semibold flex items-center justify-center">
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
                class="tap w-full h-12 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center justify-center gap-2 transition"
                wire:loading.attr="disabled" wire:target="loadMore">
            <span wire:loading.remove.flex wire:target="loadMore" class="items-center gap-2">
                Tampilkan lebih banyak
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span wire:loading.flex wire:target="loadMore" class="items-center gap-2 text-forest-900/50">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                Memuat…
            </span>
        </button>
    @elseif($products->count() > 0 && $counts[$filter === 'all' ? 'all' : $filter] > 5)
        <div class="text-center text-xs text-forest-900/40 pt-1">— semua {{ mb_strtolower($term) }} sudah tampil —</div>
    @endif

    {{-- ===== Stock Modal ===== --}}
    <div x-data x-show="$wire.showStock" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50 px-0 sm:px-4">
        <div x-show="$wire.showStock"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showStock = false"
             class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 overflow-hidden">

            <div class="px-5 py-4 border-b border-line flex items-center justify-between">
                <div>
                    <div class="font-semibold">Atur Stok</div>
                    @if($this->stockProduct)
                        <div class="text-xs text-muted truncate">{{ $this->stockProduct->name }}</div>
                    @endif
                </div>
                <button aria-label="Kembali" wire:click="$set('showStock', false)" class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition hover:bg-line flex items-center justify-center">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>

            <form novalidate wire:submit="saveStock" class="px-5 py-4 space-y-3">

                {{-- Stok sekarang & preview hasil --}}
                @if($this->stockProduct)
                    @php
                        $current = (int) $this->stockProduct->stock;
                        $unit = $this->stockProduct->unit;
                        $stockQty = (int) $stockQty;
                        $after = match($stockType) {
                            'in'     => $current + $stockQty,
                            'out'    => max(0, $current - $stockQty),
                            'adjust' => $stockQty,
                        };
                        $diff = $after - $current;
                    @endphp
                    <div class="rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition p-3 flex items-center justify-between text-sm">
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
                        <span>Jumlah<x-ui.req /></span>
                        @if($this->stockProduct)
                            <span class="text-muted text-xs font-normal">{{ $this->stockProduct->unit }}</span>
                        @endif
                    </span>
                    <div class="mt-1">
                        <x-ui.number-input wireModel="stockQty" :suffix="$this->stockProduct?->unit ?: 'pcs'" placeholder="0" :min="0" nullable />
                    </div>
                    @error('stockQty') <span data-error="stockQty" class="text-rose-600 text-xs font-medium mt-1 inline-block mt-1 block">{{ $message }}</span> @enderror

                    {{-- Quick chips --}}
                    <div class="mt-2 flex gap-1.5 flex-wrap">
                        @foreach([5, 10, 20, 50, 100] as $q)
                            <button type="button" wire:click="$set('stockQty', {{ $q }})"
                                    class="tap text-xs px-2.5 py-1 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition hover:bg-line font-medium transition">
                                {{ $q }}
                            </button>
                        @endforeach
                    </div>
                </label>

                <label class="block">
                    <span class="text-sm font-medium flex items-center justify-between">
                        <span>Catatan</span>
                        <span class="text-muted text-xs font-normal">opsional</span>
                    </span>
                    <input type="text" wire:model="stockNote" maxlength="200" placeholder="Misal: Restok dari supplier"
                           class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    @error('stockNote') <span data-error="stockNote" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>

                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showStock', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-[2] h-11 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold">
                        <span wire:loading.remove wire:target="saveStock">Simpan Stok</span>
                        <span wire:loading wire:target="saveStock">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    @if($canVisual)
        {{-- ===== Ajari kamera: ambil beberapa foto barang dari berbagai sisi ===== --}}
        <div x-data="visualTeacher()" @teach-visual.window="start($event.detail)" @keydown.escape.window="open && close()">
            <div x-show="open" x-cloak x-transition.opacity.duration.200ms class="fixed inset-0 z-[70] bg-black text-white">
                <video x-ref="video" class="absolute inset-0 w-full h-full object-cover" playsinline muted></video>
                <div class="absolute inset-0 bg-gradient-to-b from-black/70 via-transparent to-black/85 pointer-events-none"></div>

                <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
                    <div class="relative w-[72vw] max-w-[340px] aspect-square rounded-3xl shadow-[0_0_0_9999px_rgba(0,0,0,0.45)]">
                        <svg class="absolute -inset-3 w-[calc(100%+24px)] h-[calc(100%+24px)] -rotate-90" viewBox="0 0 100 100" preserveAspectRatio="none">
                            <rect x="1" y="1" width="98" height="98" rx="12" fill="none" stroke="rgba(255,255,255,.25)" stroke-width="1.2" />
                            <rect x="1" y="1" width="98" height="98" rx="12" fill="none" stroke="#cdf065" stroke-width="1.8" pathLength="100"
                                  stroke-dasharray="100" :stroke-dashoffset="100 - (shots / total) * 100" style="transition: stroke-dashoffset .35s ease" />
                        </svg>
                    </div>
                </div>

                <div class="absolute top-0 inset-x-0 p-4 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-[12px] font-semibold text-zest">Ajari kamera</div>
                        <div class="text-[18px] font-bold truncate" x-text="productName"></div>
                        <div class="mt-1 text-[12px] text-white/70">Taruh barang di tengah bingkai. Saat merekam, putar pelan supaya terlihat dari beberapa sisi.</div>
                        <button type="button" @click="$dispatch('visual-howto')" class="mt-1.5 text-[12px] font-semibold text-zest underline underline-offset-2">Cara pakai</button>
                    </div>
                    <button type="button" @click="close()" class="tap w-11 h-11 shrink-0 rounded-lg bg-white/15 flex items-center justify-center" aria-label="Tutup">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12" stroke-linecap="round"/></svg>
                    </button>
                </div>

                <div class="absolute bottom-0 inset-x-0 p-4 pb-safe space-y-3">
                    <div x-show="phase === 'error'" x-cloak class="rounded-2xl bg-rose-500/90 px-4 py-3 text-[13px] font-medium" x-text="error"></div>
                    <div x-show="phase === 'loading'" class="text-center text-[13px] text-white/75">Menyiapkan kamera & pengenal barang… (sekali saja, ±8 MB)</div>
                    <div x-show="phase === 'capturing' || phase === 'saving'" x-cloak class="text-center text-[15px] font-semibold"
                         x-text="phase === 'saving' ? 'Menyimpan…' : `Merekam ${shots}/${total} — putar barang pelan-pelan`"></div>
                    <div x-show="phase === 'done'" x-cloak class="rounded-2xl bg-zest text-forest-900 px-4 py-3 text-[14px] font-bold text-center">Selesai! Barang ini sudah dikenali kamera.</div>

                    <div x-show="phase === 'ready'" class="flex flex-wrap justify-center gap-1.5 text-[11px] font-semibold">
                        @foreach(['Cahaya terang', 'Latar polos', 'Satu barang di bingkai'] as $tip)
                            <span class="px-2.5 py-1 rounded-lg bg-white/15">{{ $tip }}</span>
                        @endforeach
                    </div>
                    <button type="button" x-show="phase === 'ready'" @click="capture()" class="tap w-full h-14 rounded-2xl bg-zest text-forest-900 font-extrabold text-[16px]"><span x-text="`Mulai rekam ${total} foto`"></span></button>
                    <div x-show="phase === 'ready' && count" x-cloak class="flex items-center justify-between text-[12px] text-white/70">
                        <span x-text="'Sudah punya ' + count + ' foto. Rekam lagi untuk menambah akurasi.'"></span>
                        <button type="button" @click="$wire.clearVisuals(productId); close()" class="font-semibold text-rose-300">Hapus data</button>
                    </div>
                </div>
            </div>
        </div>

        @include('partials.guide.visual-howto', ['canTeach' => true])
    @endif

    {{-- Panduan pertama kali membuka halaman barang/menu --}}
    @php $t = mb_strtolower($term); @endphp
    <x-guide.tour id="products" :steps="[
        ['target' => null, 'title' => 'Kelola '.$t.' di sini', 'body' => 'Semua '.$t.' yang dijual ada di halaman ini: harga, stok, dan kategori.'],
        ['target' => 'products-add', 'title' => 'Tambah '.$t, 'body' => 'Isi nama, harga beli, harga jual, dan stok. Foto boleh menyusul.'],
        ['target' => 'products-import', 'title' => 'Punya daftar di Excel?', 'body' => 'Import sekaligus dari file Excel/CSV, tidak perlu ketik satu per satu.'],
        ['target' => 'products-filter', 'title' => 'Pantau stok', 'body' => 'Ketuk kartu ini untuk menampilkan '.$t.' yang stoknya menipis atau habis.'],
        ['target' => 'products-list', 'title' => 'Ubah cepat', 'body' => 'Ketuk nama untuk mengubah. Tombol + di tiap baris untuk menambah atau mengurangi stok tanpa membuka form.'],
    ]" />
</div>

<?php

use App\Models\Category;
use App\Models\Product;
use App\Models\StockMovement;
use App\Support\BusinessType;
use App\Support\Limits;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithFileUploads;

    public ?int $editingId = null;
    public string $name = '';
    public ?int $category_id = null;
    public string $newCategory = '';    // "+ Kategori baru" di form
    public string $barcode = '';
    public string $unit = 'pcs';
    public int $purchase_price = 0;
    public int $selling_price = 0;
    /** Harga jual 0 sudah ditanyakan: disimpan sekali lagi berarti memang gratis. */
    #[Locked]
    public bool $freeAsked = false;
    public int $stock = 0;
    /** Stok saat form dibuka: disimpan hanya kalau angkanya memang diganti. */
    #[Locked]
    public int $openedStock = 0;
    public int $min_stock = 0;
    public bool $track_stock = true;
    public bool $is_active = true;
    public $photo = null;               // upload baru (TemporaryUploadedFile)
    public ?string $image_path = null;  // foto yang sudah tersimpan
    public bool $removePhoto = false;
    /** @var list<int> */
    public array $modifierGroupIds = [];
    public bool $has_expiry = false;
    public ?string $expiry_date = null;

    /** Tanpa id = tambah baru; dengan id = ubah. */
    /** Judul ikut jenis usaha dan pekerjaannya: "Tambah Menu", "Ubah Barang". */
    public function rendering($view): void
    {
        $view->title(($this->editingId ? 'Ubah ' : 'Tambah ').BusinessType::term('product'));
    }

    public function mount(?int $id = null): void
    {
        if (! $id) {
            // Menu F&B dibuat saat dipesan: default tidak hitung stok
            $isFnb = BusinessType::isFnb();
            $this->unit = $isFnb ? 'porsi' : 'pcs';
            $this->track_stock = ! $isFnb;
            return;
        }

        $p = Product::findOrFail($id);   // terbatas ke toko aktif (global scope)
        $this->editingId = $p->id;
        $this->name = $p->name;
        $this->barcode = (string) ($p->barcode ?? '');
        $this->category_id = $p->category_id;
        $this->unit = $p->unit;
        $this->purchase_price = $p->purchase_price;
        $this->selling_price = $p->selling_price;
        $this->freeAsked = $p->selling_price === 0;
        $this->stock = $this->openedStock = $p->stock;
        $this->min_stock = $p->min_stock;
        $this->track_stock = (bool) $p->track_stock;
        $this->is_active = (bool) $p->is_active;
        $this->image_path = $p->image_path;
        $this->modifierGroupIds = $p->modifierGroups()->pluck('modifier_groups.id')->map(fn ($id) => (int) $id)->all();
        $this->has_expiry = (bool) $p->has_expiry;
        $this->expiry_date = $p->expiry_date?->toDateString();
    }

    /** "+ Kategori baru": dibuat langsung dan terpilih untuk barang ini. */
    public function addCategory(): void
    {
        $this->newCategory = trim($this->newCategory);
        $this->validate(['newCategory' => Category::nameRules()], [], ['newCategory' => 'Nama kategori']);
        $this->category_id = Category::create(['name' => $this->newCategory])->id;
        $this->newCategory = '';
        $this->dispatch('category-added');
        $this->dispatch('toast', message: 'Kategori ditambahkan');
    }

    private const PHOTO_RULES = ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'];
    private const PHOTO_MESSAGES = [
        'photo.image' => 'Foto harus JPG, PNG, atau WebP.',
        'photo.mimes' => 'Foto harus JPG, PNG, atau WebP.',
        'photo.max'   => 'Foto maksimal 2 MB.',
    ];

    /** Diperiksa begitu dipilih: file yang tidak bisa dipratinjau (HEIC, PDF) dulu membuat form error dan isiannya hilang. */
    public function updatedPhoto(): void
    {
        try {
            $this->validateOnly('photo', ['photo' => self::PHOTO_RULES], self::PHOTO_MESSAGES);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->photo = null;
            throw $e;
        }
    }

    /** Belum pernah dipakai transaksi: dihapus. Sudah pernah: hanya dinonaktifkan, supaya laporan lama tetap benar. */
    public function delete(): void
    {
        $product = Product::findOrFail($this->editingId);
        $term = BusinessType::term('product');
        $gone = DB::transaction(function () use ($product) {
            Product::whereKey($product->id)->lockForUpdate()->first();
            if ($product->hasHistory()) {
                $product->update(['is_active' => false]);

                return false;
            }

            return (bool) $product->delete();
        });
        if ($gone && $product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }

        session()->flash('toast', ['message' => $gone ? $term.' dihapus' : $product->name.' sudah pernah tercatat, jadi dinonaktifkan. Tidak tampil lagi di kasir.', 'type' => 'success']);
        $this->redirectRoute('products', navigate: true);
    }

    /** Harganya diganti: kalau nanti jadi 0 lagi, ditanyakan lagi. */
    public function updatedSellingPrice(): void
    {
        $this->freeAsked = false;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'           => ['required', 'string', 'min:2', 'max:255'],
            'barcode'        => ['nullable', 'string', 'max:64'],
            // exists harus dibatasi ke tenant aktif — rule bawaan tidak kenal global scope
            'category_id'    => ['nullable', Rule::exists('categories', 'id')->where('tenant_id', TenantContext::id())],
            'unit'           => ['required', 'string', 'max:20'],
            'purchase_price' => ['required', 'integer', 'min:0', 'max:'.Limits::PRICE],
            'selling_price'  => ['required', 'integer', 'min:0', 'max:'.Limits::PRICE],
            'stock'          => ['required', 'integer', 'min:0', 'max:'.Limits::STOCK],
            'min_stock'      => ['required', 'integer', 'min:0', 'max:'.Limits::STOCK],
            'track_stock'    => ['boolean'],
            'is_active'      => ['boolean'],
            'has_expiry'     => ['boolean'],
            'expiry_date'    => ['nullable', Rule::requiredIf($this->has_expiry), 'date'],
        ], [], [
            'name' => 'Nama '.mb_strtolower(BusinessType::term('product')),
            'barcode' => 'Barcode',
            'unit' => 'Satuan',
            'purchase_price' => 'Harga beli',
            'selling_price'  => 'Harga jual',
            'stock'          => 'Stok',
            'min_stock'      => 'Stok minimum',
            'expiry_date'    => 'Tanggal kedaluwarsa',
        ]);

        $data['barcode'] = trim((string) ($data['barcode'] ?? '')) ?: null;
        // Dua barang berbarcode sama: scan di kasir selalu memasukkan yang pertama
        if ($data['barcode'] && ($twin = Product::where('barcode', $data['barcode'])->when($this->editingId, fn ($q, $id) => $q->whereKeyNot($id))->first())) {
            $this->addError('barcode', 'Barcode ini sudah dipakai '.$twin->name.'.');
            return;
        }

        $this->validate([
            'photo'              => self::PHOTO_RULES,
            'modifierGroupIds'   => ['array'],
            'modifierGroupIds.*' => ['integer', Rule::exists('modifier_groups', 'id')->where('tenant_id', TenantContext::id())],
        ], self::PHOTO_MESSAGES, ['photo' => 'Foto']);

        // Harga jual yang lupa diisi tersimpan Rp 0 dan barangnya jadi gratis di kasir
        if ($data['selling_price'] === 0 && ! $this->freeAsked) {
            $this->freeAsked = true;
            $this->addError('selling_price', 'Harga jualnya masih Rp 0. Isi dulu, atau simpan sekali lagi kalau memang gratis.');
            return;
        }

        $term = BusinessType::term('product');

        if ($this->editingId) {
            $product = Product::findOrFail($this->editingId);
            // Barang nonaktif tidak memakai jatah paket, jadi mengaktifkannya lagi dicek seperti menambah barang
            if (! $product->is_active && $data['is_active'] && PlanLimits::isLimitReached(TenantContext::current(), 'products', Product::active()->count())) {
                $this->dispatch('toast', message: PlanLimits::limitMessage(TenantContext::current(), 'products'), type: 'warning');
                return;
            }
            // Stok tidak ikut ditimpa: selagi form terbuka, kasir bisa saja menjual barang ini
            unset($data['stock']);
            DB::transaction(function () use ($product, $data) {
                $product->update($data);
                $this->moveStock($product, $this->stock - $this->openedStock, 'Diganti lewat Ubah '.BusinessType::term('product'));
            });
            $message = $term.' berhasil diperbarui';
        } else {
            $tenant = TenantContext::current();
            if ($data['is_active'] && PlanLimits::isLimitReached($tenant, 'products', Product::active()->count())) {
                $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, 'products'), type: 'warning');
                return;
            }

            $product = DB::transaction(function () use ($data) {
                $product = Product::create(['stock' => 0] + $data);
                $this->moveStock($product, $data['stock'], 'Stok awal');

                return $product;
            });
            $message = $term.' berhasil ditambahkan';
        }

        $this->syncPhoto($product);

        if (BusinessType::allows('menu_options')) {
            // exists: di atas tidak tenant-aware, jadi saring lagi lewat model yang ber-scope tenant
            $ids = \App\Models\ModifierGroup::whereIn('id', $this->modifierGroupIds)->pluck('id');
            $product->modifierGroups()->sync($ids->mapWithKeys(fn ($id, $i) => [$id => ['sort_order' => $i]])->all());
        }

        // Toast dibawa lewat flash supaya tetap muncul di halaman daftar
        session()->flash('toast', ['message' => $message, 'type' => 'success']);
        $this->redirectRoute('products', navigate: true);
    }

    /** Perubahan stok dari form dicatat di Riwayat Stok (dan Catatan Perubahan lewat ActivityObserver). */
    private function moveStock(Product $product, int $diff, string $note): void
    {
        if ($diff === 0) {
            return;
        }
        $product->increment('stock', $diff);
        StockMovement::create([
            'product_id' => $product->id,
            'type'       => $diff > 0 ? 'in' : 'out',
            'quantity'   => abs($diff),
            'note'       => $note,
        ]);
    }

    private function syncPhoto(Product $product): void
    {
        $disk = Storage::disk('public');

        if ($this->photo) {
            $old = $product->image_path;
            $product->update(['image_path' => $this->photo->store('products/'.$product->tenant_id, 'public')]);
            if ($old) $disk->delete($old);
        } elseif ($this->removePhoto && $product->image_path) {
            $disk->delete($product->image_path);
            $product->update(['image_path' => null]);
        }

        $this->photo = null;
        $this->removePhoto = false;
    }

    /** Untung per item sambil diketik; minus berarti rugi. */
    public function getMarginProperty(): int
    {
        return $this->selling_price - $this->purchase_price;
    }

    public function getMarginPctProperty(): ?int
    {
        if ($this->purchase_price <= 0) return null;
        return (int) round((($this->selling_price - $this->purchase_price) / $this->purchase_price) * 100);
    }

    public function with(): array
    {
        return [
            'term'       => BusinessType::term('product'),
            'categories' => Category::select(['id', 'name'])->orderBy('name')->get(),
            'modifierGroups' => BusinessType::allows('menu_options')
                ? \App\Models\ModifierGroup::withCount('modifiers')->orderBy('name')->get()
                : collect(),
        ];
    }
};
?>

@php
    $field = 'mt-1.5 block w-full h-12 rounded-xl border-forest-900/10 bg-white text-[15px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $hasPhoto = $photo || ($image_path && ! $removePhoto);
@endphp

<form novalidate wire:submit="save" class="space-y-4">
    {{-- Header --}}
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('products') }}" wire:navigate aria-label="Kembali ke daftar"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0 flex-1">
            <h1 class="text-[22px] sm:text-[26px] font-bold tracking-[-0.02em] leading-tight truncate">{{ $editingId ? 'Ubah '.$term : 'Tambah '.$term }}</h1>
            <p class="text-[13px] text-forest-900/50 truncate">{{ $editingId ? ($name ?: 'Perbarui informasi') : 'Isi data '.mb_strtolower($term).' baru' }}</p>
        </div>
    </div>

    <div class="enter-rise [--d:60ms]">
        <div class="grid lg:grid-cols-2 gap-4 items-start">

            {{-- ===== Kolom kiri: foto & identitas ===== --}}
            <div class="space-y-4">
                <section class="rounded-2xl bg-white border border-forest-900/5 p-4">
                    <label class="group relative block aspect-[2/1] sm:aspect-[4/3] rounded-2xl overflow-hidden cursor-pointer border-2 border-dashed transition
                                  {{ $hasPhoto ? 'border-transparent' : 'border-forest-900/15 hover:border-forest-900/35 bg-canvas' }}">
                        @if($photo)
                            <img src="{{ $photo->temporaryUrl() }}" alt="" class="w-full h-full object-cover">
                        @elseif($image_path && ! $removePhoto)
                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image_path) }}" alt="" class="w-full h-full object-cover">
                        @else
                            <span class="absolute inset-0 flex flex-col items-center justify-center text-center px-4">
                                <span class="w-12 h-12 rounded-2xl bg-white text-forest-900/50 group-hover:text-forest-900 flex items-center justify-center shadow-sm transition">
                                    <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="m21 16-5-5-8 8" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="mt-2.5 text-[14px] font-semibold">Tambah foto</span>
                                <span class="text-[12px] text-forest-900/45">Opsional · foto besar dikecilkan otomatis</span>
                            </span>
                        @endif
                        @if($hasPhoto)
                            <span class="absolute inset-x-0 bottom-0 p-2 flex justify-center bg-gradient-to-t from-black/50 to-transparent opacity-0 group-hover:opacity-100 transition">
                                <span class="h-8 px-3 rounded-lg bg-white/90 text-[12px] font-semibold flex items-center">Ganti foto</span>
                            </span>
                        @endif
                        <span wire:loading.flex wire:target="photo" class="absolute inset-0 bg-white/70 items-center justify-center text-[13px] font-semibold">Mengunggah…</span>
                        <input type="file" accept="image/*" class="sr-only" aria-label="Foto" x-data
                               @change="const el = $event.target; if (el.files[0]) { const f = await shrinkPhoto(el.files[0]); el.value = ''; $wire.upload('photo', f) }">
                    </label>
                    @if($hasPhoto)
                        <button type="button" wire:click="$set('removePhoto', true); $set('photo', null)" class="mt-2 text-[12px] font-semibold text-forest-900/50 hover:text-rose-600">Hapus foto</button>
                    @endif
                    @error('photo') <span data-error="photo" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </section>

                <section class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3.5">
                    <h3 class="text-[14px] font-bold flex items-center gap-2"><x-icon name="package" class="w-4 h-4 text-forest-900/50" /> Identitas</h3>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nama {{ mb_strtolower($term) }}<x-ui.req /></span>
                        <input type="text" wire:model="name" maxlength="255" placeholder="Misal: Indomie Goreng" class="{{ $field }}">
                        @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80 flex items-center justify-between">Barcode <span class="text-[11px] font-normal text-forest-900/40">opsional</span></span>
                        <span class="relative block">
                            <svg class="w-5 h-5 text-forest-900/35 absolute left-3.5 top-1/2 -translate-y-1/2 mt-[3px] pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M3 5v14M7 5v14M11 5v14M14 5v14M18 5v14M22 5v14"/></svg>
                            <input type="text" wire:model="barcode" maxlength="64" placeholder="Scan atau ketik" inputmode="numeric" class="{{ $field }} font-mono pl-11">
                        </span>
                        @error('barcode') <span data-error="barcode" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <div class="grid grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] gap-2.5">
                        <label class="block">
                            <span class="text-[13px] font-semibold text-forest-900/80">Kategori</span>
                            <x-ui.select wire:model="category_id" placeholder="Tanpa kategori" wrapper="mt-1.5"
                                         :options="[null => 'Tanpa kategori'] + $categories->pluck('name', 'id')->all()" />
                        </label>
                        <div class="order-last col-span-full" x-data="{ adding: false }" @category-added.window="adding = false">
                            <button type="button" x-show="! adding" @click="adding = true; $nextTick(() => $refs.newCategory.focus())"
                                    class="text-[13px] font-semibold text-forest-900/60 hover:text-forest-900 underline">+ Kategori baru</button>
                            <div x-show="adding" x-cloak class="flex gap-2">
                                <input type="text" x-ref="newCategory" wire:model="newCategory" maxlength="60" placeholder="Nama kategori baru" aria-label="Nama kategori baru"
                                       @keydown.enter.prevent="$wire.addCategory()" @keydown.escape="adding = false"
                                       class="flex-1 min-w-0 h-11 rounded-xl border-forest-900/10 bg-white text-[14px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                                <button type="button" wire:click="addCategory" class="tap h-11 px-4 rounded-xl bg-forest-900 text-white text-[13px] font-semibold">Tambah</button>
                            </div>
                            @error('newCategory') <span data-error="newCategory" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                        </div>
                        <label class="block">
                            <span class="text-[13px] font-semibold text-forest-900/80">Satuan<x-ui.req /></span>
                            <input type="text" wire:model="unit" maxlength="20" placeholder="pcs / botol" class="{{ $field }}">
                        </label>
                    </div>
                </section>
            </div>

            {{-- ===== Kolom kanan: harga, pilihan, stok, status ===== --}}
            <div class="space-y-4">
                <section class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3.5">
                    <h3 class="text-[14px] font-bold flex items-center gap-2"><x-icon name="wallet" class="w-4 h-4 text-forest-900/50" /> Harga</h3>
                    <div class="grid grid-cols-2 gap-2.5">
                        <label class="block">
                            <span class="text-[13px] font-semibold text-forest-900/80">Harga beli<x-ui.req /></span>
                            <div class="mt-1.5"><x-ui.rupiah-input wireModel="purchase_price" placeholder="0" /></div>
                            @error('purchase_price') <span data-error="purchase_price" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                        </label>
                        <label class="block">
                            <span class="text-[13px] font-semibold text-forest-900/80">Harga jual<x-ui.req /></span>
                            <div class="mt-1.5"><x-ui.rupiah-input wireModel="selling_price" placeholder="0" /></div>
                            @error('selling_price') <span data-error="selling_price" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    @if($purchase_price > 0 && $selling_price > 0)
                        <div class="enter-fade rounded-2xl px-3.5 py-3 flex items-center justify-between {{ $this->margin > 0 ? 'bg-zest-soft' : 'bg-rose-50' }}">
                            <div>
                                <div class="text-[11px] text-forest-900/55">{{ $this->margin < 0 ? 'Rugi' : 'Untung' }} per {{ $unit ?: 'pcs' }}</div>
                                <div class="text-[16px] font-extrabold {{ $this->margin > 0 ? 'text-forest-800' : 'text-rose-600' }}">Rp {{ number_format(abs($this->margin), 0, ',', '.') }}</div>
                            </div>
                            @if($this->marginPct !== null)
                                <div class="text-right">
                                    <div class="text-[11px] text-forest-900/55">Dari harga beli</div>
                                    <div class="text-[16px] font-extrabold {{ $this->marginPct >= 20 ? 'text-forest-800' : ($this->marginPct >= 10 ? 'text-amber-600' : 'text-rose-600') }}">{{ $this->marginPct < 0 ? '−' : '' }}{{ abs($this->marginPct) }}%</div>
                                </div>
                            @endif
                        </div>
                    @elseif($selling_price > 0 && $purchase_price === 0)
                        <div class="rounded-2xl bg-canvas px-3.5 py-2.5 text-[12px] text-forest-900/55">Isi harga beli untuk melihat estimasi untung otomatis.</div>
                    @endif
                </section>

                @if($modifierGroups->isNotEmpty())
                    <section class="rounded-2xl bg-white border border-forest-900/5 p-4">
                        <h3 class="text-[14px] font-bold flex items-center gap-2"><x-icon name="layers" class="w-4 h-4 text-forest-900/50" /> Pilihan (topping, level, kuah)</h3>
                        <div class="mt-2.5 flex flex-wrap gap-2">
                            @foreach($modifierGroups as $g)
                                <label wire:key="mg-{{ $g->id }}" class="relative cursor-pointer">
                                    <input type="checkbox" value="{{ $g->id }}" wire:model="modifierGroupIds" class="peer sr-only">
                                    <span class="h-auto min-h-11 px-3.5 py-2 rounded-2xl border border-forest-900/10 flex flex-col justify-center transition
                                                 peer-checked:border-forest-900 peer-checked:bg-forest-900 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50">
                                        <span class="text-[13px] font-semibold">{{ $g->name }}</span>
                                        <span class="text-[11px] opacity-60">{{ $g->ruleLabel() }} · {{ $g->modifiers_count }} pilihan</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </section>
                @endif

                <section class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3">
                    <h3 class="text-[14px] font-bold flex items-center gap-2"><x-icon name="clipboard" class="w-4 h-4 text-forest-900/50" /> Stok & status</h3>
                    @foreach([
                        ['track_stock', 'Hitung stok', BusinessType::isFnb() ? 'Matikan untuk menu yang dibuat saat dipesan' : 'Matikan untuk jasa atau barang yang stoknya tidak dicatat', true],
                        ['is_active', 'Tampil di kasir', 'Matikan sementara kalau sedang tidak dijual', false],
                        ['has_expiry', 'Punya tanggal kedaluwarsa', 'Makanan, minuman, atau obat yang bisa basi', true],
                    ] as [$prop, $label, $hint, $live])
                        <label class="flex items-center justify-between gap-3 cursor-pointer">
                            <span>
                                <span class="block text-[14px] font-semibold">{{ $label }}</span>
                                <span class="block text-[12px] text-forest-900/45">{{ $hint }}</span>
                            </span>
                            <span class="relative shrink-0">
                                <input type="checkbox" @if($live) wire:model.live="{{ $prop }}" @else wire:model="{{ $prop }}" @endif class="peer sr-only">
                                <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                                <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform duration-200 peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                            </span>
                        </label>

                        @if($prop === 'track_stock' && $track_stock)
                            <div class="enter-fade grid grid-cols-2 gap-2.5 rounded-2xl bg-canvas p-3">
                                <label class="block">
                                    <span class="text-[12px] font-semibold text-forest-900/70">Stok saat ini<x-ui.req /></span>
                                    <div class="mt-1"><x-ui.number-input wireModel="stock" :suffix="$unit ?: 'pcs'" placeholder="0" /></div>
                                    @error('stock') <span data-error="stock" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                </label>
                                <label class="block">
                                    <span class="text-[12px] font-semibold text-forest-900/70">Min. stok<x-ui.req /></span>
                                    <div class="mt-1"><x-ui.number-input wireModel="min_stock" :suffix="$unit ?: 'pcs'" placeholder="0" /></div>
                                    <span class="text-[11px] text-forest-900/45 mt-1 block">Alarm saat stok ≤ angka ini</span>
                                    @error('min_stock') <span data-error="min_stock" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                </label>
                            </div>
                        @endif
                        @if($prop === 'has_expiry' && $has_expiry)
                            <label class="enter-fade block rounded-2xl bg-canvas p-3">
                                <span class="text-[12px] font-semibold text-forest-900/70">Tanggal kedaluwarsa</span>
                                <x-ui.date wire:model="expiry_date" placeholder="Pilih tanggal" wrapper="mt-1" :min="now()->toDateString()" />
                                @error('expiry_date') <span data-error="expiry_date" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                            </label>
                        @endif
                    @endforeach
                </section>
            </div>
        </div>
    </div>

    @if($editingId)
        <button type="button" wire:click="delete" wire:confirm="Hapus {{ $name }}? Kalau sudah pernah terjual atau dibeli, datanya disimpan dan hanya dinonaktifkan."
                class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/15 text-[13px] font-semibold text-rose-600">Hapus {{ mb_strtolower($term) }}</button>
    @endif

    {{-- Aksi: menempel di bawah layar (di atas nav bawah HP) --}}
    <div class="sticky bottom-24 lg:bottom-4 z-20">
        <div class="rounded-lg bg-white border border-forest-900/10 shadow-xl p-1.5 flex gap-2">
            <a href="{{ route('products') }}" wire:navigate class="tap h-12 px-6 rounded-lg bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition flex items-center">Batal</a>
            <button type="submit" wire:loading.attr="disabled" wire:target="save,photo"
                    class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] transition disabled:opacity-60">
                <span wire:loading.remove wire:target="save">{{ $editingId ? 'Simpan Perubahan' : 'Tambah '.$term }}</span>
                <span wire:loading.inline-flex wire:target="save" class="items-center gap-2">
                    <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9" opacity=".25"/><path d="M21 12a9 9 0 0 0-9-9" stroke-linecap="round"/></svg>
                    Menyimpan…
                </span>
            </button>
        </div>
    </div>
</form>

<?php

use App\Models\Ingredient;
use App\Models\IngredientPurchase;
use App\Models\Supplier;
use App\Services\IngredientPurchaseService;
use App\Support\Limits;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Catat Belanja Bahan')]
class extends Component
{
    public string $purchasedOn = '';
    public string $source = 'pasar';
    public string $place = '';
    public string $note = '';
    /** @var list<array{ingredient_id:?int, packs:int, pack_size:int, pack_price:int}> */
    public array $rows = [];

    // Supplier: pilih dari daftar (atau tambah langsung), barang sudah datang atau dipesan dulu
    public ?int $supplierId = null;
    public bool $arrived = true;
    public bool $showNewSupplier = false;
    public string $newSupplierName = '';
    public string $newSupplierPhone = '';

    public function mount(): void
    {
        $this->purchasedOn = now()->toDateString();
        $this->rows = [$this->blankRow()];

        // Dari halaman Bahan → "pesan ke supplier": langsung mode pesan, isi bahan yang menipis
        if (request('pesan')) {
            $this->source = 'supplier';
            $this->arrived = false;
            $this->addLowStock();   // tidak ada yang menipis: daftarnya kosong saja, tidak perlu pemberitahuan
        }

        // Dari halaman Bahan: ?bahan=ID langsung terisi
        if ($id = (int) request('bahan')) {
            $this->rows[0]['ingredient_id'] = $id;
            $this->prefill(0);
        }
    }

    private function blankRow(): array
    {
        return ['ingredient_id' => null, 'packs' => 1, 'pack_size' => 0, 'pack_price' => 0];
    }

    /** Pilih bahan → isi per kemasan & harga terakhir terisi otomatis (tinggal diubah kalau beda). */
    public function updatedRows($value, ?string $key = null): void
    {
        if ($key === null) {
            return;   // seluruh daftar diganti sekaligus, bukan memilih bahan
        }
        [$i, $field] = array_pad(explode('.', $key), 2, null);
        if ($field === 'ingredient_id') {
            $this->prefill((int) $i);
        }
    }

    private function prefill(int $i): void
    {
        $ing = Ingredient::find($this->rows[$i]['ingredient_id'] ?? 0);
        if ($ing) {
            $this->rows[$i]['pack_size'] = max(1, $ing->pack_size);
            $this->rows[$i]['pack_price'] = $ing->pack_price;
        }
    }

    public function fillLowStock(): void
    {
        if (! $this->addLowStock()) {
            $this->dispatch('toast', message: 'Belum ada bahan yang stoknya menipis', type: 'info');
        }
    }

    /** Isi daftar dengan bahan yang stoknya di bawah minimum (perkiraan: 1 kemasan per bahan). false = tidak ada yang menipis. */
    private function addLowStock(): bool
    {
        $low = Ingredient::low()->orderBy('name')->get();
        if ($low->isEmpty()) {
            return false;
        }

        $have = collect($this->rows)->pluck('ingredient_id')->filter()->all();
        $rows = collect($this->rows)->filter(fn ($r) => $r['ingredient_id'])->values()->all();
        foreach ($low->whereNotIn('id', $have) as $ing) {
            $rows[] = ['ingredient_id' => $ing->id, 'packs' => 1, 'pack_size' => max(1, $ing->pack_size), 'pack_price' => $ing->pack_price];
        }
        $this->rows = $rows ?: [$this->blankRow()];

        return true;
    }

    public function createSupplier(): void
    {
        $data = $this->validate([
            'newSupplierName'  => ['required', 'string', 'min:2', 'max:80'],
            'newSupplierPhone' => ['nullable', 'string', 'max:20', 'regex:/^[\d\s+\-]+$/'],
        ], ['newSupplierPhone.regex' => 'Nomor HP hanya boleh angka.'], ['newSupplierName' => 'Nama supplier', 'newSupplierPhone' => 'Nomor HP']);

        $supplier = Supplier::create(['name' => trim($data['newSupplierName']), 'phone' => trim((string) $data['newSupplierPhone']) ?: null]);
        $this->supplierId = $supplier->id;
        $this->reset(['showNewSupplier', 'newSupplierName', 'newSupplierPhone']);
        $this->dispatch('toast', message: "Supplier {$supplier->name} ditambahkan");
    }

    public function addRow(): void
    {
        $this->rows[] = $this->blankRow();
    }

    public function removeRow(int $i): void
    {
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows) ?: [$this->blankRow()];
    }

    /** @param  string  $action  receive (barang sudah di tangan) | request (permintaan) | order (langsung dipesan) */
    public function save(IngredientPurchaseService $service, ?string $action = null): void
    {
        $supplierMode = $this->source === 'supplier';
        // Tanpa aksi (mis. tekan Enter): ikut mode yang dipilih, jangan sampai pesanan tercatat sebagai diterima
        $ordering = $supplierMode && ! $this->arrived;
        $action = $ordering ? (in_array($action, ['request', 'order'], true) ? $action : 'order') : 'receive';

        $this->validate([
            'purchasedOn'          => ['required', 'date', 'before_or_equal:today'],
            'source'               => ['required', Rule::in(array_keys(IngredientPurchase::SOURCES))],
            'place'                => [$supplierMode ? 'nullable' : 'required', 'string', 'max:80'],
            'supplierId'           => [$supplierMode ? 'required' : 'nullable', 'integer'],
            'note'                 => ['nullable', 'string', 'max:200'],
            'rows'                 => ['required', 'array', 'min:1'],
            'rows.*.ingredient_id' => ['required', 'integer', 'distinct'],
            'rows.*.packs'         => ['required', 'integer', 'min:1', 'max:'.Limits::PACKS],
            'rows.*.pack_size'     => ['required', 'integer', 'min:1', 'max:'.Limits::PACK_SIZE],
            'rows.*.pack_price'    => ['required', 'integer', 'min:0', 'max:'.Limits::PACK_PRICE],
        ], [
            'rows.*.ingredient_id.required' => 'Pilih bahannya.',
            'rows.*.ingredient_id.distinct' => 'Bahan ini sudah ada di baris lain.',
            'purchasedOn.before_or_equal'   => 'Tanggal belanja tidak boleh setelah hari ini.',
            'supplierId.required'           => 'Pilih supplier, atau tambah supplier baru.',
        ], [
            'purchasedOn'       => 'Tanggal belanja',
            'place'             => $this->source === 'supplier' ? 'Nama supplier' : 'Nama pasar / toko',
            'rows.*.packs'      => 'Jumlah',
            'rows.*.pack_size'  => 'Isi per kemasan',
            'rows.*.pack_price' => 'Harga per kemasan',
        ]);

        $meta = [
            'purchased_on' => $this->purchasedOn,
            'source'       => $this->source,
            'place'        => $this->place,
            'note'         => $this->note,
            'supplier_id'  => $supplierMode ? $this->supplierId : null,
        ];

        try {
            $purchase = $action === 'receive'
                ? $service->record($meta, $this->rows)
                : $service->order($meta, $this->rows, send: $action === 'order');
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        // Belanja lama yang baru dicatat: harganya tidak dipakai kalau sudah ada belanja yang lebih baru
        $kept = $action === 'receive' ? $purchase->items()->with('ingredient')->where('pack_price', '>', 0)->whereNull('prev_pack_size')->get()->pluck('ingredient.name') : collect();
        session()->flash('toast', ['message' => match (true) {
            $action === 'request' => 'Permintaan tersimpan · pesan ke supplier dari daftar belanja',
            $action === 'order' && ! $purchase->supplier?->phone => 'Pesanan tercatat · supplier ini belum punya nomor WA, jadi hubungi langsung',
            $action === 'order' => 'Pesanan tercatat · kirim ke supplier lewat WhatsApp dari daftar belanja',
            $kept->isNotEmpty() => 'Belanja tercatat, stok bertambah. Harga '.$kept->take(3)->implode(', ').($kept->count() > 3 ? ', dll.' : '').' tidak diganti karena ada belanja yang lebih baru',
            default => 'Belanja tercatat · stok & HPP menu diperbarui',
        }, 'type' => 'success']);
        $this->redirectRoute('fnb.purchases', navigate: true);
    }

    public function with(): array
    {
        $ingredients = Ingredient::orderBy('name')->get(['id', 'name', 'unit', 'pack_size', 'pack_price']);

        return [
            'ingredients' => $ingredients->keyBy('id'),
            'suppliers'   => Supplier::orderBy('name')->get(['id', 'name', 'phone']),
            'lowCount'    => Ingredient::low()->count(),
            'storeroom'   => \App\Support\Storeroom::enabled(),
            // Tempat belanja terakhir sebagai pilihan cepat
            'recentPlaces' => IngredientPurchase::active()->where('source', $this->source)
                ->latest('id')->limit(30)->pluck('place')->unique()->take(5)->values(),
            'total' => collect($this->rows)->sum(fn ($r) => (int) $r['packs'] * (int) $r['pack_price']),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $perUnit = fn ($v) => 'Rp '.rtrim(rtrim(number_format($v, 1, ',', '.'), '0'), ',');
    $field = 'mt-1.5 block w-full h-12 rounded-xl border-forest-900/10 bg-white text-[15px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $filled = collect($rows)->filter(fn ($r) => $r['ingredient_id'] && $r['packs'] > 0);
@endphp

<form novalidate wire:submit="save" class="space-y-4">
    {{-- Header --}}
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('fnb.purchases') }}" wire:navigate aria-label="Kembali"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[22px] sm:text-[26px] font-bold tracking-[-0.02em] leading-tight">Catat Belanja Bahan</h1>
            <p class="text-[13px] text-forest-900/50">Stok bahan bertambah, HPP menu ikut harga belanja terbaru.</p>
        </div>
    </div>

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_320px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        <div class="space-y-4">
            {{-- ===== Belanja di mana ===== --}}
            <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-5 space-y-4">
                <h2 class="text-[15px] font-bold">Belanja di mana?</h2>
                <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Sumber belanja">
                    @foreach(['pasar' => ['Pasar / toko', 'Beli langsung, bayar di tempat', 'store'], 'supplier' => ['Supplier', 'Diantar / langganan', 'truck']] as $key => [$label, $hint, $icon])
                        <label class="relative cursor-pointer">
                            <input type="radio" wire:model.live="source" value="{{ $key }}" class="peer sr-only">
                            <span class="h-full rounded-2xl border border-forest-900/10 p-3.5 flex items-center gap-3 transition
                                         peer-checked:border-forest-900 peer-checked:bg-forest-900 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50">
                                <span class="w-10 h-10 shrink-0 rounded-xl flex items-center justify-center {{ $source === $key ? 'bg-white/10 text-zest' : 'bg-canvas text-forest-900/60' }}"><x-icon :name="$icon" class="w-5 h-5" /></span>
                                <span class="min-w-0">
                                    <span class="block text-[14px] font-semibold">{{ $label }}</span>
                                    <span class="block text-[11px] {{ $source === $key ? 'text-white/55' : 'text-forest-900/45' }}">{{ $hint }}</span>
                                </span>
                            </span>
                        </label>
                    @endforeach
                </div>

                @if($source === 'supplier')
                    {{-- Supplier tercatat lengkap (nama, HP, alamat) di halaman Supplier; bisa ditambah langsung di sini --}}
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-[13px] font-semibold text-forest-900/80">Supplier<x-ui.req /></span>
                            <button type="button" wire:click="$toggle('showNewSupplier')" class="text-[12px] font-semibold text-forest-900/55 hover:text-forest-900">{{ $showNewSupplier ? 'Batal' : '+ Supplier baru' }}</button>
                        </div>
                        @if($showNewSupplier)
                            <div class="enter-fade mt-1.5 rounded-2xl bg-canvas p-3 grid sm:grid-cols-[1fr_1fr_auto] gap-2 items-start">
                                <div>
                                    <input aria-label="Nama supplier baru" type="text" wire:model="newSupplierName" maxlength="80" placeholder="Nama supplier" class="{{ $field }} mt-0 h-11">
                                    @error('newSupplierName') <span data-error="newSupplierName" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <input aria-label="Nomor HP supplier baru" type="tel" wire:model="newSupplierPhone" maxlength="20" placeholder="No. HP / WA" class="{{ $field }} mt-0 h-11">
                                    @error('newSupplierPhone') <span data-error="newSupplierPhone" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <button type="button" wire:click="createSupplier" class="tap h-11 px-4 rounded-xl bg-forest-900 text-white text-[13px] font-semibold">Simpan</button>
                            </div>
                        @else
                            <x-ui.select ariaLabel="Supplier" wire:model.live="supplierId" placeholder="Pilih supplier" wrapper="mt-1.5"
                                         :options="$suppliers->mapWithKeys(fn ($x) => [$x->id => $x->name.($x->phone ? ' · '.$x->phone : '')])->all()" />
                        @endif
                        @error('supplierId') <span data-error="supplierId" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-1 p-1 rounded-2xl bg-canvas" role="radiogroup" aria-label="Status barang">
                        @foreach([true => 'Barang sudah datang', false => 'Pesan dulu'] as $val => $label)
                            <button type="button" wire:click="$set('arrived', {{ $val ? 'true' : 'false' }})" role="radio" aria-checked="{{ $arrived == $val ? 'true' : 'false' }}"
                                    class="h-10 rounded-xl text-[13px] font-semibold transition {{ $arrived == $val ? 'bg-white text-forest-900 shadow-sm' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    @unless($arrived)
                        <p class="-mt-2 text-[12px] text-forest-900/50">Stok belum berubah. Setelah barang datang, cek dan terima dari daftar belanja.</p>
                    @endunless
                @else
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Nama pasar / toko<x-ui.req /></span>
                    <input type="text" wire:model.blur="place" maxlength="80" placeholder="Mis. Pasar Wonokromo" class="{{ $field }}">
                    @error('place') <span data-error="place" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                @endif
                @if($source === 'pasar' && $recentPlaces->isNotEmpty())
                    <div class="-mt-1 flex flex-wrap gap-1.5">
                        @foreach($recentPlaces as $rp_)
                            <button type="button" wire:click="$set('place', @js($rp_))"
                                    class="tap h-8 px-3 rounded-lg text-[12px] font-semibold transition {{ $place === $rp_ ? 'bg-forest-900 text-white' : 'bg-canvas text-forest-900/60 hover:text-forest-900' }}">{{ $rp_ }}</button>
                        @endforeach
                    </div>
                @endif

                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">{{ $source === 'supplier' && ! $arrived ? 'Tanggal pesan' : 'Tanggal belanja' }}<x-ui.req /></span>
                        <x-ui.date wire:model="purchasedOn" :max="now()->toDateString()" wrapper="mt-1.5" />
                        @error('purchasedOn') <span data-error="purchasedOn" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="font-normal text-forest-900/40">(opsional)</span></span>
                        <input type="text" wire:model.blur="note" maxlength="200" placeholder="Mis. no. nota, belanja untuk 2 hari" class="{{ $field }}">
                    </label>
                </div>
            </section>

            {{-- ===== Bahan yang dibeli ===== --}}
            <section class="enter-rise [--d:60ms] rounded-2xl bg-white border border-forest-900/5 p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-[15px] font-bold">{{ $source === 'supplier' && ! $arrived ? 'Bahan yang dipesan' : 'Bahan yang dibeli' }}</h2>
                    <div class="flex items-center gap-3">
                        @if($lowCount)
                            <button type="button" wire:click="fillLowStock" class="tap h-8 px-3 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-[12px] font-semibold">Isi dari stok menipis ({{ $lowCount }})</button>
                        @endif
                        <a href="{{ route('fnb.ingredients') }}" wire:navigate class="text-[12px] font-semibold text-forest-900/50 hover:text-forest-900">Bahan belum ada? Tambah →</a>
                    </div>
                </div>

                @if($ingredients->isEmpty())
                    <div class="mt-3 rounded-2xl bg-amber-50 border border-amber-200 p-4 flex items-center gap-3">
                        <span class="w-9 h-9 shrink-0 rounded-full bg-amber-400 text-forest-900 flex items-center justify-center"><x-icon name="alert" class="w-4 h-4" stroke="2" /></span>
                        <div class="min-w-0 flex-1 text-[13px]">
                            <div class="font-semibold text-amber-900">Belum ada bahan</div>
                            <div class="text-amber-800/80">Daftarkan bahan dulu (nama & satuan), baru belanjanya bisa dicatat.</div>
                        </div>
                        <a href="{{ route('fnb.ingredients') }}" wire:navigate class="tap shrink-0 h-10 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold flex items-center">Tambah bahan</a>
                    </div>
                @endif

                <div class="mt-3 space-y-3">
                    @foreach($rows as $i => $row)
                        @php
                            $ing = $ingredients[$row['ingredient_id']] ?? null;
                            $unit = $ing?->unit ?? 'gram';
                            $newCost = $row['pack_size'] > 0 ? $row['pack_price'] / $row['pack_size'] : 0;
                            $oldCost = $ing?->unitCost() ?? 0;
                            $change = $ing && $oldCost > 0 && $row['pack_price'] > 0 ? (int) round(($newCost - $oldCost) / $oldCost * 100) : null;
                        @endphp
                        <div wire:key="row-{{ $i }}" class="rounded-2xl bg-canvas p-3 space-y-2.5">
                            <div class="flex items-start gap-2">
                                <div class="flex-1 min-w-0">
                                    <x-ui.select ariaLabel="Bahan" wire:model.live="rows.{{ $i }}.ingredient_id" placeholder="Pilih bahan" :searchable="true"
                                                 :options="$ingredients->mapWithKeys(fn ($x) => [$x->id => $x->name])->all()" />
                                    @error("rows.$i.ingredient_id") <span data-error="{{ "rows.$i.ingredient_id" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                </div>
                                <button type="button" wire:click="removeRow({{ $i }})" aria-label="Hapus baris"
                                        class="tap w-12 h-12 shrink-0 rounded-xl text-forest-900/40 hover:text-rose-600 hover:bg-white flex items-center justify-center transition">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </div>

                            <div class="grid grid-cols-3 gap-2">
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/60">{{ $source === 'supplier' && ! $arrived ? 'Dipesan' : 'Jumlah' }}<x-ui.req /></span>
                                    <div class="mt-1"><x-ui.number-input wireModel="rows.{{ $i }}.packs" :max="Limits::PACKS" suffix="kmsn" placeholder="1" /></div>
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/60">Isi per kemasan<x-ui.req /></span>
                                    <div class="mt-1"><x-ui.number-input wireModel="rows.{{ $i }}.pack_size" :max="Limits::PACK_SIZE" :suffix="$unit" placeholder="1000" /></div>
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/60">Harga per kemasan<x-ui.req /></span>
                                    <div class="mt-1"><x-ui.rupiah-input wireModel="rows.{{ $i }}.pack_price" :max="Limits::PACK_PRICE" placeholder="0" class="!text-[15px]" /></div>
                                </label>
                            </div>
                            @foreach(['packs', 'pack_size', 'pack_price'] as $f)
                                @error("rows.$i.$f") <span data-error="{{ "rows.$i.$f" }}" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            @endforeach

                            @if($ing)
                                <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-[12px]">
                                    <span class="text-forest-900/55">
                                        +{{ number_format($row['packs'] * $row['pack_size'], 0, ',', '.') }} {{ $unit }} {{ $source === 'supplier' && ! $arrived ? 'dipesan' : ($storeroom ? 'ke gudang' : 'ke stok') }}
                                        @if($row['pack_price'] > 0) · <b class="text-forest-900">{{ $perUnit($newCost) }}/{{ $unit }}</b>@endif
                                        @if($change !== null)
                                            <span class="ml-1 inline-flex h-5 px-1.5 rounded-lg text-[10px] font-bold items-center {{ $change > 0 ? 'bg-rose-100 text-rose-700' : ($change < 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-white text-forest-900/50') }}">
                                                {{ $change > 0 ? 'naik '.$change.'%' : ($change < 0 ? 'turun '.abs($change).'%' : 'harga sama') }}
                                            </span>
                                        @elseif($oldCost <= 0 && $row['pack_price'] > 0)
                                            <span class="ml-1 inline-flex h-5 px-1.5 rounded-lg text-[10px] font-bold items-center bg-zest-soft text-forest-800">harga pertama</span>
                                        @endif
                                    </span>
                                    <span class="font-bold text-[13px]">{{ $rp($row['packs'] * $row['pack_price']) }}</span>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <button type="button" wire:click="addRow"
                        class="tap mt-3 w-full h-11 rounded-2xl border border-dashed border-forest-900/20 hover:border-forest-900/40 text-[13px] font-semibold text-forest-900/70 transition">+ Tambah bahan</button>
            </section>
        </div>

        {{-- ===== Ringkasan ===== --}}
        <aside class="enter-rise [--d:120ms] lg:sticky lg:top-[var(--pos-top,4.5rem)] relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5">
            <div class="relative">
                <div class="text-[12px] text-white/55">{{ $source === 'supplier' && ! $arrived ? 'Perkiraan total pesanan' : 'Total belanja' }}</div>
                <div class="mt-1 text-[32px] font-extrabold tracking-[-0.03em] leading-none"><span class="text-[15px] text-zest align-top mr-1">Rp</span>{{ number_format($total, 0, ',', '.') }}</div>
                <div class="mt-2 text-[12px] text-white/50">{{ $filled->count() }} bahan · {{ $source === 'supplier' ? ($suppliers->firstWhere('id', $supplierId)?->name ?? 'Supplier') : ($place !== '' ? $place : 'Pasar / toko') }}</div>

                @if($filled->isNotEmpty())
                    <ul class="mt-4 space-y-1.5 text-[13px]">
                        @foreach($filled as $r)
                            <li class="flex justify-between gap-3">
                                <span class="truncate text-white/75">{{ $ingredients[$r['ingredient_id']]->name ?? '—' }} <span class="text-white/40">×{{ $r['packs'] }}</span></span>
                                <span class="font-semibold shrink-0">{{ $rp($r['packs'] * $r['pack_price']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if($source === 'supplier' && ! $arrived)
                    <button type="button" wire:click="save('order')" wire:loading.attr="disabled" wire:target="save"
                            class="tap relative mt-5 w-full h-12 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-60">Pesan sekarang</button>
                    <button type="button" wire:click="save('request')" wire:loading.attr="disabled" wire:target="save"
                            class="tap mt-2 w-full h-11 rounded-lg border border-white/20 hover:bg-white/[0.06] text-white font-semibold text-[14px] transition disabled:opacity-60">Simpan sebagai permintaan</button>
                    <p class="mt-2.5 text-[11px] text-white/45">Permintaan bisa dicek dulu sebelum dipesan. Pesanan bisa dikirim ke supplier lewat WhatsApp.</p>
                @else
                    <button type="submit" wire:loading.attr="disabled" wire:target="save"
                            class="tap relative mt-5 w-full h-12 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-60">
                        <span wire:loading.remove wire:target="save">Simpan belanja</span>
                        <span wire:loading wire:target="save">Menyimpan…</span>
                    </button>
                    <p class="mt-2.5 text-[11px] text-white/45">{{ $storeroom ? 'Stok masuk gudang. ' : '' }}Harga per kemasan terbaru dipakai untuk menghitung HPP semua menu yang memakai bahan ini.</p>
                @endif
            </div>
        </aside>
    </div>
</form>

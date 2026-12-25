<?php

use App\Models\Ingredient;
use App\Models\IngredientMovement;
use App\Models\Product;
use App\Services\RecipeService;
use App\Support\KitchenLibrary;
use App\Support\Limits;
use App\Support\TenantContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    /** ingredient | restock | adjust | recipe | sample */
    public ?string $modal = null;
    public ?int $editId = null;

    // Form bahan & kemasan
    #[Locked]
    public string $kind = 'bahan';
    public string $name = '';
    public string $unit = 'gram';
    public string $packSize = '1000';
    public string $packPrice = '';
    public string $minStock = '';
    public string $stock = '';
    /** Takaran dapur: `size` = isi 1 takaran, `yield` = dapat berapa takaran dari 1 kemasan (saling menghitung), `was` = nama lama.
     *  @var list<array{name:string, size:string, yield:string, was:string}> */
    public array $measures = [];
    /** Pilihan dari daftar bahan umum selain yang tampil sebagai tombol. */
    public string $commonPick = '';
    /** Angka di form berasal dari daftar bahan umum (perkiraan). */
    public bool $estimated = false;

    // Tambah stok / hitung ulang
    public string $qty = '';
    /** Jumlahnya ditulis dalam: '' = satuan bahan, '@' = kemasan ("2 kantong"), atau nama takaran ("20 gelas"). */
    public string $qtyIn = '';
    public string $totalPrice = '';

    // Resep 1 porsi
    public ?int $productId = null;
    /** @var array<int, array{ingredient_id:int|string, quantity:int|float|string, measure:string}> */
    public array $rows = [];
    /** Kemasan menu ini. @var array<int, array{ingredient_id:int|string, quantity:int|string, takeaway:bool}> */
    public array $packs = [];

    /** Kemasan tiap pesanan bungkus. @var array<int, array{ingredient_id:int|string, quantity:int|string}> */
    public array $orderPacks = [];

    // Isi dari contoh: menu yang dipilih & harga bahan baru yang sudah disesuaikan
    /** @var list<int> */
    public array $sampleIds = [];
    /** @var array<int, string> harga, urutannya sama dengan daftar bahan umum */
    public array $samplePrices = [];
    /** Sekalian atur 1 kresek tiap pesanan bungkus (ditawarkan kalau belum diatur). */
    public bool $sampleOrderPack = true;

    // Riwayat
    public ?int $historyOf = null;      // satu bahan saja; kosong = semua
    #[Locked]
    public int $historyLimit = 60;

    public function updatedHistoryOf(): void
    {
        $this->historyLimit = 60;
    }

    public function moreHistory(): void
    {
        $this->historyLimit += 60;
    }

    public function mount(): void
    {
        $this->loadOrderPacks();
        $this->updatedTab();
    }

    /** Tautan lama atau salah ketik (/bahan?tab=stok): kembali ke tab pertama. */
    public function updatedTab(): void
    {
        if (! in_array($this->tab, ['bahan', 'kemasan', 'resep', 'riwayat'], true)) {
            $this->tab = 'bahan';
        }
    }

    /** Yang tersimpan, tanpa kemasan yang sudah dihapus. @return array<int, int> */
    private function savedOrderPacks(): array
    {
        $saved = RecipeService::orderPackaging();

        return array_intersect_key($saved, Ingredient::whereKey(array_keys($saved))->pluck('id', 'id')->all());
    }

    private function loadOrderPacks(): void
    {
        $this->orderPacks = collect($this->savedOrderPacks())
            ->map(fn ($q, $id) => ['ingredient_id' => $id, 'quantity' => $q])->values()->all();
    }

    private function int(string $v): int
    {
        return (int) preg_replace('/\D/', '', $v);
    }

    /** "0,5", "1/2", "1 1/2", "1.5", "0.125", dan "1.000" (seribu) → angka; null kalau tidak terbaca, mis. "-5" atau "2 kg". */
    private function read(mixed $v): ?float
    {
        $v = trim(str_replace(['½', '¼', '¾'], [' 1/2', ' 1/4', ' 3/4'], (string) $v));
        if (preg_match('/^(?:(\d+)\s+)?(\d+)\s*\/\s*(\d+)$/', $v, $m)) {
            return (int) $m[3] > 0 ? (float) $m[1] + $m[2] / $m[3] : null;
        }
        // Titik pemisah ribuan, kecuali angka depannya 0: "1.000" seribu, "0.125" seperdelapan
        if (preg_match('/^[1-9]\d{0,2}(\.\d{3})+(,\d+)?$/', $v)) {
            $v = str_replace('.', '', $v);
        }

        return preg_match('/^(\d+([.,]\d*)?|[.,]\d+)$/', $v) ? (float) str_replace(',', '.', $v) : null;
    }

    private function num(mixed $v): float
    {
        return $this->read($v) ?? 0.0;
    }

    /** Aturan isian yang disimpan sebagai angka bulat: batas atas (dan minimal 1 kalau diminta). */
    private function upTo(int $max, int $min = 0): \Closure
    {
        return function ($attribute, $value, $fail) use ($max, $min) {
            $n = $this->int((string) $value);
            if ($n > $max) {
                $fail(':attribute tidak boleh lebih dari '.Limits::show($max).'.');
            } elseif ($n < $min) {
                $fail(':attribute minimal '.$min.'.');
            }
        };
    }

    /** 15000 → "15.000" untuk kolom harga & isi kemasan; nol dikosongkan. */
    private function dots(int $n): string
    {
        return $n > 0 ? number_format($n, 0, ',', '.') : '';
    }

    private function show(float $n, int $decimals = 2): string
    {
        $s = number_format($n, $decimals, ',', '');

        return str_contains($s, ',') ? rtrim(rtrim($s, '0'), ',') : $s;
    }

    public function openIngredient(?int $id = null, string $kind = 'bahan'): void
    {
        $this->resetValidation();
        $this->reset(['name', 'unit', 'packSize', 'packPrice', 'minStock', 'stock', 'measures', 'estimated', 'commonPick']);
        $this->editId = $id;
        $this->kind = $kind === 'kemasan' ? 'kemasan' : 'bahan';
        if ($this->kind === 'kemasan') {
            $this->fill(['unit' => 'pcs', 'packSize' => '50']);
        }
        if ($id) {
            $i = Ingredient::findOrFail($id);
            $this->fill(['kind' => $i->kind, 'name' => $i->name, 'unit' => $i->unit, 'packSize' => $this->dots($i->pack_size),
                'packPrice' => $this->dots($i->pack_price), 'minStock' => $this->dots($i->min_stock)]);
            $this->fillMeasures(collect($i->measures ?? [])->pluck('size', 'name')->all(), known: true);
        }
        $this->modal = 'ingredient';
    }

    /** @param array<string, int|float> $sizes */
    private function fillMeasures(array $sizes, bool $known = false): void
    {
        $this->measures = [];
        foreach ($sizes as $name => $size) {
            $this->measures[] = ['name' => (string) $name, 'size' => $this->show((float) $size), 'yield' => $this->yieldOf((float) $size), 'was' => $known ? (string) $name : ''];
        }
    }

    /** 1 kemasan jadi berapa takaran. */
    private function yieldOf(float $size): string
    {
        $n = $size > 0 ? $this->int($this->packSize) / $size : 0;

        return $n > 0 ? $this->show($n, $n < 10 ? 1 : 0) : '';
    }

    /** Pilih dari daftar bahan umum: satuan, isi kemasan, harga, dan takarannya terisi perkiraan. */
    public function pick(string $name): void
    {
        $i = KitchenLibrary::find($name);
        if (! $i || $this->editId) {
            return;
        }
        $this->resetValidation();
        $this->fill(['kind' => $i['kind'], 'name' => $i['name'], 'unit' => $i['unit'], 'packSize' => $this->dots($i['pack_size']),
            'packPrice' => $this->dots($i['pack_price']), 'minStock' => $this->dots($i['min_stock']), 'estimated' => true]);
        $this->fillMeasures($i['measures']);
    }

    public function updatedCommonPick(string $value): void
    {
        $this->pick($value);
    }

    public function addMeasure(string $name = ''): void
    {
        $size = (float) (KitchenLibrary::measuresFor($this->name, $this->unit)[$name] ?? 0);
        $this->measures[] = ['name' => $name, 'size' => $size > 0 ? $this->show($size) : '', 'yield' => $this->yieldOf($size), 'was' => ''];
    }

    public function removeMeasure(int $i): void
    {
        unset($this->measures[$i]);
        $this->measures = array_values($this->measures);
    }

    public function updatedMeasures(mixed $value, string $key): void
    {
        [$i, $field] = explode('.', $key) + [1 => ''];
        if (! isset($this->measures[$i])) {
            return;
        }
        if ($field === 'size') {
            $this->measures[$i]['yield'] = $this->yieldOf($this->num($value));
        } elseif ($field === 'yield' && $this->num($value) > 0) {
            $this->measures[$i]['size'] = $this->show($this->int($this->packSize) / $this->num($value));
        }
    }

    public function updatedPackSize(): void
    {
        foreach ($this->measures as $i => $m) {
            $this->measures[$i]['yield'] = $this->yieldOf($this->num($m['size']));
        }
    }

    /** Isi takaran terikat satuan: 1 sdm gram bukan 1 sdm pcs. */
    public function updatedUnit(): void
    {
        $this->measures = [];
    }

    public function saveIngredient(RecipeService $recipes): void
    {
        $this->measures = array_values(array_filter($this->measures, fn ($m) => trim($m['name']) !== '' || trim($m['size']) !== ''));
        $term = $this->kind === 'kemasan' ? 'Nama kemasan' : 'Nama bahan';
        $pack = $this->kind === 'kemasan' ? 'pak' : 'kemasan';
        $this->validate([
            'name'            => ['required', 'string', 'max:80', Rule::unique('fnb_ingredients', 'name')->where('tenant_id', TenantContext::id())->ignore($this->editId)],
            'unit'            => ['required', Rule::in(array_keys(Ingredient::UNITS))],
            'packSize'        => ['required', $this->upTo(Limits::PACK_SIZE, min: 1)],
            'packPrice'       => [$this->upTo(Limits::PACK_PRICE)],
            'minStock'        => [$this->upTo(Limits::STOCK)],
            'stock'           => [$this->upTo(Limits::STOCK)],
            'measures'        => ['array', 'max:12'],
            'measures.*.name' => ['required', 'string', 'max:30', 'distinct:ignore_case', Rule::notIn(array_keys(Ingredient::UNITS))],
            'measures.*.size' => ['required', fn ($a, $v, $fail) => match (true) {
                $this->num($v) < 0.01              => $fail('Isi takaran minimal 0,01.'),   // disimpan dua angka di belakang koma
                $this->num($v) > Limits::PACK_SIZE => $fail('Isi takaran terlalu besar.'),
                default                            => null,
            }],
        ], ['measures.*.name.distinct' => 'Takaran ini sudah ada.', 'measures.*.name.not_in' => 'Nama ini sudah jadi satuan bahan.'],
            ['name' => $term, 'packSize' => 'Isi 1 '.$pack, 'packPrice' => 'Harga 1 '.$pack, 'minStock' => 'Batas pengingat', 'stock' => 'Stok sekarang', 'measures.*.name' => 'Nama takaran', 'measures.*.size' => 'Isi takaran']);

        $data = [
            'name' => trim($this->name), 'kind' => $this->kind, 'unit' => $this->kind === 'kemasan' ? 'pcs' : $this->unit,
            'pack_size' => $this->int($this->packSize), 'pack_price' => $this->int($this->packPrice),
            'min_stock' => $this->int($this->minStock),
            'measures'  => $this->kind === 'kemasan' ? null
                : (array_map(fn ($m) => ['name' => trim($m['name']), 'size' => round($this->num($m['size']), 2)], $this->measures) ?: null),
        ];
        $changed = 0;
        if ($this->editId) {
            $i = Ingredient::findOrFail($this->editId);
            // Nama takaran lama => nama barunya. Yang dihapus => null, supaya resepnya tidak pindah ke takaran lain yang kebetulan memakai nama itu
            $names = collect($this->measures)->map(fn ($m) => ['was' => $m['was'], 'name' => trim($m['name'])]);
            $renamed = collect($i->measures)->mapWithKeys(fn ($m) => [$m['name'] => $names->firstWhere('was', $m['name'])['name']
                ?? $names->where('was', '')->firstWhere('name', $m['name'])['name'] ?? null])->all();
            $i->update($data);
            $changed = $recipes->syncMeasures($i, $renamed);
            $recipes->syncCostsUsing($i);
        } else {
            $i = Ingredient::create($data);
            if ($this->int($this->stock) > 0) {
                $recipes->adjust($i, $this->int($this->stock), 'Stok awal');
            }
        }
        $this->modal = null;
        $this->dispatch('toast', message: ($this->kind === 'kemasan' ? 'Kemasan' : 'Bahan').' disimpan'.($changed ? '. Jumlahnya di '.$changed.' resep ikut berubah' : ''));
    }

    public function deleteIngredient(int $id, RecipeService $recipes): void
    {
        $recipes->deleteIngredient(Ingredient::findOrFail($id));
        $this->modal = null;
        $this->loadOrderPacks();
        $this->dispatch('toast', message: 'Sudah dihapus');
    }

    public function openStock(int $id, string $mode): void
    {
        $this->resetValidation();
        $this->reset(['qty', 'qtyIn', 'totalPrice']);
        $i = Ingredient::findOrFail($id);
        $this->editId = $i->id;
        $this->modal = $mode === 'adjust' ? 'adjust' : 'restock';
        // Belanja biasanya per kemasan: "beli 2 kantong es", bukan "20.000 gram"
        $this->qtyIn = $this->modal === 'restock' && $i->pack_size > 1 ? '@' : '';
    }

    /** Jumlah di form stok → satuan bahan (gram, ml, pcs). */
    private function stockQty(Ingredient $i): int
    {
        $size = $this->qtyIn === '@' ? $i->pack_size : ($i->measureSize($this->qtyIn) ?? 1);

        return (int) round(min(Limits::STOCK + 1, $this->num($this->qty) * $size));
    }

    public function saveStock(RecipeService $recipes): void
    {
        $i = Ingredient::findOrFail($this->editId);
        $this->validate(['qty' => ['required', fn ($a, $v, $fail) => match (true) {
            $this->read($v) === null                => $fail(self::UNREADABLE),
            $this->stockQty($i) > Limits::STOCK     => $fail('Jumlahnya terlalu besar.'),
            default                                 => null,
        }]], [], ['qty' => 'Jumlah']);
        try {
            $this->modal === 'adjust'
                ? $recipes->adjust($i, $this->stockQty($i))
                : $recipes->restock($i, $this->stockQty($i), $this->int($this->totalPrice));
        } catch (\RuntimeException $e) {
            $this->addError('qty', $e->getMessage());
            return;
        }
        $this->modal = null;
        $this->dispatch('toast', message: 'Stok '.$i->name.' diperbarui');
    }

    public function openRecipe(int $productId): void
    {
        $p = Product::with('recipeItems.ingredient')->findOrFail($productId);
        $this->resetValidation();
        $this->productId = $p->id;
        [$packs, $rows] = $p->recipeItems->partition(fn ($r) => $r->ingredient?->kind === 'kemasan');
        $this->rows = $rows->map(fn ($r) => ['ingredient_id' => $r->ingredient_id, 'measure' => (string) $r->measure,
            'quantity' => $this->show($r->measure ? $r->measure_qty : $r->quantity)])->values()->all() ?: [$this->emptyRow()];
        $this->packs = $packs->map(fn ($r) => ['ingredient_id' => $r->ingredient_id, 'quantity' => (int) $r->quantity, 'takeaway' => $r->takeaway_only])->values()->all();
        $this->tab = 'resep';
        $this->modal = 'recipe';
    }

    private const UNREADABLE = 'Jumlahnya tidak terbaca. Tulis angka saja, misalnya 2, 0,5, atau 1/2.';

    private function emptyRow(): array
    {
        return ['ingredient_id' => '', 'quantity' => '', 'measure' => ''];
    }

    public function addRow(): void
    {
        $this->rows[] = $this->emptyRow();
    }

    public function removeRow(int $i): void
    {
        $this->resetErrorBag();   // nomor barisnya bergeser
        unset($this->rows[$i]);
        $this->rows = array_values($this->rows);
    }

    /** Bahan sebelum diganti, untuk updatedRows() di permintaan yang sama. */
    private ?Ingredient $replaced = null;

    public function updatingRows(mixed $value, ?string $key = null): void
    {
        [$i, $field] = explode('.', (string) $key) + [1 => ''];
        if ($field === 'ingredient_id') {
            $this->replaced = Ingredient::find((int) ($this->rows[$i]['ingredient_id'] ?? 0));
        }
    }

    /**
     * Bahan diganti: jumlahnya dipertahankan hanya kalau artinya tetap sama (takaran bernama sama, atau satuan dasarnya sama).
     * Selain itu dikosongkan, supaya "2 sdm" tidak diam-diam jadi "2 ml".
     */
    public function updatedRows(mixed $value, ?string $key = null): void
    {
        [$i, $field] = explode('.', (string) $key) + [1 => ''];
        $this->resetErrorBag("rows.$i");
        if ($field !== 'ingredient_id' || ! isset($this->rows[$i])) {
            return;
        }
        $new = Ingredient::find((int) $value);
        $row = $this->rows[$i];
        $measure = (string) ($row['measure'] ?? '');
        $same = $measure !== '' ? $new?->measureSize($measure) !== null : ($this->replaced === null || $this->replaced->unit === $new?->unit);
        if (trim((string) $row['quantity']) === '' || ! $same) {
            $this->rows[$i]['quantity'] = '';
            $this->rows[$i]['measure'] = ($new?->measures ?? [])[0]['name'] ?? '';
        }
    }

    public function addPack(): void
    {
        $this->packs[] = ['ingredient_id' => '', 'quantity' => 1, 'takeaway' => true];
    }

    public function updatedPacks(mixed $value, ?string $key = null): void
    {
        $this->resetErrorBag('packs.'.explode('.', (string) $key)[0]);
    }

    public function removePack(int $i): void
    {
        $this->resetErrorBag();
        unset($this->packs[$i]);
        $this->packs = array_values($this->packs);
    }

    public function saveRecipe(RecipeService $recipes): void
    {
        $this->resetErrorBag();
        $product = Product::findOrFail($this->productId);
        $ingredients = Ingredient::all()->keyBy('id');
        $map = [];
        foreach ($this->rows as $i => $r) {
            $id = (int) $r['ingredient_id'];
            $qty = $this->num($r['quantity']);
            $measure = ($r['measure'] ?? '') ?: null;
            // Baris kosong yang belum disentuh dilewati; yang setengah terisi harus dilengkapi, tidak dibuang diam-diam
            if ($id <= 0 && trim((string) $r['quantity']) === '') {
                continue;
            }
            $problem = match (true) {
                ! $ingredients->has($id) => 'Pilih bahannya, atau hapus baris ini.',
                trim((string) $r['quantity']) === '' => 'Isi jumlahnya, atau hapus baris ini.',
                $this->read($r['quantity']) === null => self::UNREADABLE,
                $qty <= 0 => 'Jumlahnya harus lebih dari 0. Hapus baris ini kalau tidak dipakai.',
                $qty * ($ingredients[$id]->measureSize($measure) ?? 1) > Limits::PER_PORTION => 'Jumlahnya terlalu besar untuk 1 porsi.',
                default => null,
            };
            if ($problem) {
                $this->addError("rows.$i", $problem);
                continue;
            }
            if (! isset($map[$id])) {
                $map[$id] = ['quantity' => $qty, 'measure' => $measure, 'takeaway' => false];
            } elseif ($map[$id]['measure'] === $measure) {
                $map[$id]['quantity'] += $qty;
            } else {
                // Bahan yang sama ditulis dua kali dengan takaran berbeda: dijumlah dalam satuan bahan
                $ing = $ingredients->get($id);
                $map[$id] = ['measure' => null, 'takeaway' => false, 'quantity' => RecipeService::toUnit($map[$id]['quantity'], $ing?->measureSize($map[$id]['measure']))
                    + RecipeService::toUnit($qty, $ing?->measureSize($measure))];
            }
        }
        $hasFood = $map !== [];
        foreach ($this->readPacks($this->packs, 'packs', $ingredients) as $i => [$id, $qty]) {
            $map[$id] = ['quantity' => $qty, 'measure' => null, 'takeaway' => (bool) $this->packs[$i]['takeaway']];
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        try {
            $cost = $recipes->saveRecipe($product, $map);
        } catch (\RuntimeException $e) {
            $this->addError('rows', $e->getMessage());
            return;
        }
        $this->modal = null;
        $this->dispatch('toast', message: $map === [] ? 'Resep dikosongkan'.($product->purchase_price > 0 ? '. Modal menu tetap Rp '.number_format($product->purchase_price, 0, ',', '.').', bisa diganti di form menu' : '') : ($hasFood ? 'Resep disimpan · HPP Rp '.number_format($cost, 0, ',', '.') : 'Kemasan menu disimpan'));
    }

    public function addOrderPack(): void
    {
        $this->orderPacks[] = ['ingredient_id' => '', 'quantity' => 1];
    }

    /** Sama seperti menambah: baru berlaku setelah "Simpan". */
    public function removeOrderPack(int $i): void
    {
        $this->resetErrorBag();
        unset($this->orderPacks[$i]);
        $this->orderPacks = array_values($this->orderPacks);
    }

    private const NOT_WHOLE = 'Jumlah kemasan harus angka bulat, misalnya 1.';

    /**
     * Baca baris kemasan (resep, atau tiap pesanan bungkus). Yang tidak lengkap atau dobel diberi pesan di barisnya.
     * Baris baru yang kemasannya belum dipilih (jumlahnya masih bawaan) dilewati.
     *
     * @return array<int, array{0:int, 1:int}>  [nomor baris => [id kemasan, jumlah]]
     */
    private function readPacks(array $rows, string $field, \Illuminate\Support\Collection $ingredients): array
    {
        $out = [];
        foreach ($rows as $i => $r) {
            $id = (int) $r['ingredient_id'];
            $qty = $this->whole($r['quantity']);
            if ($id <= 0 && in_array(trim((string) $r['quantity']), ['', '1'], true)) {
                continue;
            }
            $problem = match (true) {
                ! $ingredients->has($id) => 'Pilih kemasannya, atau hapus baris ini.',
                in_array($id, array_column($out, 0), true) => 'Kemasan ini sudah ada di baris lain. Gabungkan jumlahnya, atau hapus baris ini.',
                $qty === null => self::NOT_WHOLE,
                $qty <= 0 => 'Isi jumlahnya minimal 1, atau hapus baris ini.',
                default => null,
            };
            if ($problem) {
                $this->addError("$field.$i", $problem);
            } else {
                $out[$i] = [$id, $qty];
            }
        }

        return $out;
    }

    /** Jumlah kemasan: angka bulat, "1.000" seribu. Kosong = 0; null kalau tidak terbaca, pecahan, atau terlalu besar. */
    private function whole(mixed $v): ?int
    {
        $n = trim((string) $v) === '' ? 0.0 : $this->read($v);

        return $n === null || $n > Limits::PER_PORTION || floor($n) !== $n ? null : (int) $n;
    }

    public function saveOrderPacks(RecipeService $recipes): void
    {
        $this->resetErrorBag();
        $rows = $this->readPacks($this->orderPacks, 'orderPacks', Ingredient::where('kind', 'kemasan')->get()->keyBy('id'));
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }
        $recipes->saveOrderPackaging(array_column($rows, 1, 0));
        $this->loadOrderPacks();   // yang tampil = yang benar-benar tersimpan
        $this->dispatch('toast', message: $rows ? 'Kemasan per pesanan disimpan' : 'Kemasan per pesanan dikosongkan');
    }

    /** Buka contoh resep: satu menu, atau semua menu yang belum punya resep. */
    public function openSamples(?int $productId = null): void
    {
        $menus = $productId ? Product::whereKey($productId)->get() : $this->menusWithoutRecipe();
        $plan = KitchenLibrary::plan($menus);
        if (! $plan['menus']) {
            return;
        }
        $this->resetValidation();
        $this->sampleIds = array_column($plan['menus'], 'id');
        $this->samplePrices = [];
        $this->sampleOrderPack = true;
        // Harga disiapkan untuk semua menu, supaya tetap terisi kalau menu lain ikut dicentang
        foreach (KitchenLibrary::plan($this->menusWithoutRecipe()->merge($menus), perOrder: true)['new'] as $i) {
            $this->samplePrices[$this->sampleKey($i['name'])] = $this->dots($i['pack_price']);
        }
        $this->modal = 'sample';
    }

    /** Kresek per pesanan ditawarkan kalau belum diatur dan ada menu terpilih yang punya kemasan bungkus. */
    private function offersOrderPack(array $plan): bool
    {
        return RecipeService::orderPackaging() === [] && collect($plan['menus'])->contains(fn ($m) => in_array(true, array_column($m['rows'], 'takeaway'), true));
    }

    /** Nama bahan berisi spasi tidak bisa jadi kunci wire:model, jadi dipakai nomor urutnya. */
    private function sampleKey(string $name): int
    {
        return array_search($name, [...KitchenLibrary::names(), ...KitchenLibrary::names('kemasan')], true);
    }

    public function applySamples(): void
    {
        $menus = Product::whereIn('id', array_map('intval', $this->sampleIds))->get();
        $names = [...KitchenLibrary::names(), ...KitchenLibrary::names('kemasan')];
        $prices = [];
        foreach ($this->samplePrices as $k => $price) {
            if (isset($names[$k])) {
                $prices[$names[$k]] = min(Limits::PACK_PRICE, $this->int((string) $price));
            }
        }
        $n = KitchenLibrary::apply($menus, $prices, $this->sampleOrderPack && $this->offersOrderPack(KitchenLibrary::plan($menus)));
        $this->loadOrderPacks();
        $this->modal = null;
        $this->tab = 'resep';
        $this->dispatch('toast', message: $n.' resep terisi. Sesuaikan takarannya, lalu isi stok bahan.');
    }

    /** @return \Illuminate\Support\Collection<int, Product> */
    private function menusWithoutRecipe()
    {
        return Product::active()->whereDoesntHave('recipeItems')->orderBy('name')->get();
    }

    public function with(): array
    {
        $ingredients = Ingredient::withCount('recipeItems')->withExists('movements')->orderBy('name')->get();
        // Bahan yang baru didaftarkan dan stoknya belum pernah diisi bukan "hampir habis"
        $ingredients->each(fn ($i) => $i->setAttribute('unfilled', ! $i->movements_exists && $i->totalStock() === 0));
        $byKind = $ingredients->groupBy('kind');
        $data = [
            'orderPackIds' => $this->savedOrderPacks(), 'storeroom' => \App\Support\Storeroom::enabled(),
            'ingredients' => $ingredients, 'foods' => $byKind['bahan'] ?? collect(), 'packaging' => $byKind['kemasan'] ?? collect(),
            'lowCount' => $ingredients->filter(fn ($i) => $i->isLow() && ! $i->unfilled)->countBy('kind'),
        ];

        if ($this->tab === 'resep') {
            $data['menus'] = Product::active()->with(['category:id,name', 'recipeItems.ingredient'])->orderBy('name')->get();
            $empty = $data['menus']->filter(fn ($m) => $m->recipeItems->isEmpty());
            $data['emptyCount'] = $empty->count();
            $data['sampleCount'] = $empty->filter(fn ($m) => KitchenLibrary::recipeFor($m->name))->count();
        }
        if ($this->tab === 'riwayat') {
            $rows = IngredientMovement::with(['ingredient:id,name,unit', 'user:id,name'])
                ->when($this->historyOf, fn ($q, $id) => $q->where('ingredient_id', $id))
                ->latest('created_at')->latest('id')->limit($this->historyLimit + 1)->get();
            $data['movements'] = $rows->take($this->historyLimit);
            $data['moreMovements'] = $rows->count() > $this->historyLimit;
        }
        if ($this->modal === 'ingredient') {
            $have = $ingredients->map(fn ($i) => KitchenLibrary::find($i->name)['name'] ?? null)->filter()->all();
            // Yang dibutuhkan menu warung ini ditawarkan lebih dulu (kedai kopi: biji kopi, susu; seblak: kerupuk, cabai)
            $needed = $this->editId ? collect() : Product::active()->pluck('name')->flatMap(fn ($n) => array_keys(KitchenLibrary::recipeFor($n) ?? []))->countBy();
            $data['common'] = $this->editId ? [] : collect(KitchenLibrary::names($this->kind))->diff($have)->sortByDesc(fn ($n) => $needed[$n] ?? 0)->values()->all();
            $data['moreMeasures'] = $this->kind === 'kemasan' ? [] : array_diff(array_keys(KitchenLibrary::measuresFor($this->name, $this->unit)), array_column($this->measures, 'name'));
        }
        if ($this->modal === 'recipe') {
            $byId = $ingredients->keyBy('id');
            $data['recipeProduct'] = Product::find($this->productId);
            // Tiap baris: jumlah dalam satuan bahan & biayanya, dihitung langsung selagi diketik
            $data['rowInfo'] = array_map(function ($r) use ($byId) {
                $ing = $byId[(int) $r['ingredient_id']] ?? null;
                $qty = $this->num($r['quantity']);
                $unit = $ing && $qty > 0 ? RecipeService::toUnit($qty, $ing->measureSize(($r['measure'] ?? '') ?: null)) : 0;

                return ['ing' => $ing, 'unit' => $unit, 'cost' => $unit * ($ing?->unitCost() ?? 0)];
            }, $this->rows);
            $packCost = fn (bool $takeaway) => collect($this->packs)->filter(fn ($r) => (bool) $r['takeaway'] === $takeaway)
                ->sum(fn ($r) => (int) $this->whole($r['quantity']) * (($byId[(int) $r['ingredient_id']] ?? null)?->unitCost() ?? 0));
            $used = collect($data['rowInfo'])->filter(fn ($r) => $r['unit'] > 0);
            // Belum ada bahannya: HPP tetap harga modal di data menu, sama seperti yang disimpan RecipeService::syncCost
            $data['ownCost'] = $used->isEmpty();
            $data['alwaysPackCost'] = (int) round($packCost(false));
            $data['recipeCost'] = $data['ownCost'] ? (int) $data['recipeProduct']?->purchase_price : (int) round($used->sum('cost') + $packCost(false));
            $data['takeawayCost'] = (int) round($packCost(true));
            $data['portions'] = $used->isEmpty() || $used->contains(fn ($r) => $r['ing']->stock <= 0) ? null : (int) $used->min(fn ($r) => floor($r['ing']->stock / $r['unit']));
            $data['hasSample'] = (bool) KitchenLibrary::recipeFor((string) $data['recipeProduct']?->name);
        }
        if ($this->modal === 'sample') {
            // Semua menu tetap terlihat; bahan baru mengikuti menu yang dicentang
            $chosen = Product::whereIn('id', array_map('intval', $this->sampleIds))->get();
            $data['samplePlan'] = KitchenLibrary::plan($this->menusWithoutRecipe()->merge($chosen)->unique('id')->sortBy('name')->values());
            $data['offerOrderPack'] = $this->offersOrderPack(KitchenLibrary::plan($chosen));
            $data['sampleNew'] = collect(KitchenLibrary::plan($chosen, $this->sampleOrderPack && $data['offerOrderPack'])['new'])->map(fn ($i) => $i + ['key' => $this->sampleKey($i['name'])])->sortBy('kind')->all();
        }
        if (in_array($this->modal, ['restock', 'adjust'], true)) {
            $data['stockIngredient'] = $i = $ingredients->firstWhere('id', $this->editId);
            $data['stockQty'] = $i ? $this->stockQty($i) : 0;
            $data['stockUnits'] = $i ? ($i->pack_size > 1 ? ['@' => ($i->kind === 'kemasan' ? 'pak' : 'kemasan').' ('.number_format($i->pack_size, 0, ',', '.').' '.$i->unit.')'] : [])
                + ['' => $i->unit] + collect($i->measures)->where('size', '!=', 1)->mapWithKeys(fn ($m) => [$m['name'] => $m['name']])->all() : [];
        }

        return $data;
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $num = fn ($n) => number_format((float) $n, 0, ',', '.');
    $dec = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');   // resep boleh pecahan: "0,34"
    $per = fn ($i) => 'Rp '.rtrim(rtrim(number_format($i->unitCost(), 1, ',', '.'), '0'), ',').'/'.$i->unit;
    $input = 'w-full h-11 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm';
    $prefix = 'absolute left-3 top-1/2 -translate-y-1/2 text-[13px] text-forest-900/50 pointer-events-none';
    $suffix = 'absolute right-3 top-1/2 -translate-y-1/2 text-[12.5px] text-forest-900/50 pointer-events-none';
    // Titik ribuan muncul sambil mengetik; server membuang semua yang bukan angka
    $dots = 'x-on:input="$el.value = $el.value.replace(/\\D/g, \'\').replace(/\\B(?=(\\d{3})+$)/g, \'.\')"';
    $remove = 'tap w-9 h-9 shrink-0 rounded-full text-forest-900/45 hover:text-rose-600 flex items-center justify-center';
@endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Bahan & Resep</h1>
            <p class="text-[13px] text-forest-900/55">Isi takaran tiap menu. HPP, untung, dan stok bahan serta kemasan terhitung sendiri setiap menu terjual.</p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            {{-- Belanja lengkap (banyak bahan, pasar/supplier) ada di halaman sendiri --}}
            <a href="{{ route('fnb.purchases.create') }}" wire:navigate
               class="tap h-10 px-4 rounded-xl bg-white border border-forest-900/10 hover:border-forest-900/25 text-sm font-semibold flex items-center gap-1.5 transition">
                <x-icon name="cart" class="w-4 h-4 text-forest-900/60" /> Catat belanja
                @unless(\App\Support\PlanLimits::can(\App\Support\TenantContext::current(), 'ingredient_purchases'))<x-icon name="lock" class="w-3.5 h-3.5 text-forest-900/40" />@endunless
            </a>
            @if(in_array($tab, ['bahan', 'kemasan'], true))
                <button type="button" wire:click="openIngredient(null, '{{ $tab }}')" class="tap h-10 px-4 rounded-xl bg-forest-900 text-white text-sm font-semibold">+ {{ $tab === 'kemasan' ? 'Kemasan' : 'Bahan' }}</button>
            @endif
        </div>
    </div>

    <div class="-mx-1 px-1 overflow-x-auto [scrollbar-width:none]">
        <div class="inline-flex gap-1 p-1 rounded-lg bg-white border border-forest-900/5">
            @foreach(['bahan' => 'Bahan', 'kemasan' => 'Kemasan', 'resep' => 'Resep & HPP', 'riwayat' => 'Riwayat'] as $k => $l)
                <button type="button" wire:click="$set('tab', '{{ $k }}')"
                        class="h-9 px-2.5 xs:px-3 sm:px-4 rounded-lg text-[13px] font-semibold whitespace-nowrap transition {{ $tab === $k ? 'bg-forest-900 text-white' : 'text-forest-900/60 hover:text-forest-900' }}">
                    {{ $l }}@if($lowCount[$k] ?? 0) <span class="ml-1 px-1.5 rounded-lg bg-amber-400 text-forest-900 text-[11px]">{{ $lowCount[$k] }}</span>@endif
                </button>
            @endforeach
        </div>
    </div>

    @if(in_array($tab, ['bahan', 'kemasan'], true))
        @if($tab === 'kemasan')
            <p class="text-[13px] text-forest-900/60">Cup, mangkuk, box, kertas nasi, sendok, dan sejenisnya. Pasang ke menu lewat tab Resep & HPP.</p>
        @endif
        <section class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <ul class="divide-y divide-forest-900/5">
                @forelse($tab === 'kemasan' ? $packaging : $foods as $i)
                    <li wire:key="ing-{{ $i->id }}" class="px-4 py-3 flex items-center gap-3">
                        <button type="button" wire:click="openIngredient({{ $i->id }})" class="flex-1 min-w-0 text-left">
                            <div class="font-medium truncate">{{ $i->name }}</div>
                            <div class="text-xs text-muted">{{ $per($i) }} · {{ isset($orderPackIds[$i->id]) && ! $i->recipe_items_count ? 'tiap pesanan bungkus' : ($i->recipe_items_count ? $i->recipe_items_count.' menu' : 'belum dipakai') }}</div>
                            @if($sized = collect($i->measures)->where('size', '!=', 1)->all())
                                <div class="text-xs text-forest-900/60 truncate">{{ collect($sized)->map(fn ($m) => '1 '.$m['name'].' = '.rtrim(rtrim(number_format($m['size'], 2, ',', '.'), '0'), ',').' '.$i->unit)->implode(' · ') }}</div>
                            @endif
                        </button>
                        <div class="text-right shrink-0">
                            @if($i->unfilled)
                                <div class="text-[12px] text-forest-900/60">Stok belum<br>diisi</div>
                            @else
                            <div class="font-bold text-[15px] {{ $i->stock < 0 ? 'text-rose-600' : ($i->isLow() ? 'text-amber-600' : '') }}">{{ $num($i->stock) }} <span class="text-xs font-medium text-muted">{{ $i->unit }}</span></div>
                            @if($i->stockInMeasure())<div class="text-[11px] text-forest-900/60">{{ $i->stockInMeasure() }}</div>@endif
                            {{-- Mode gudang & dapur: angka di atas = dapur, gudang di bawahnya --}}
                            @if($storeroom)<div class="text-[11px] text-muted">dapur · gudang {{ $num($i->storeroom_stock) }}</div>@endif
                            @if($i->isLow())<div class="text-[11px] font-semibold text-amber-600">Hampir habis</div>@endif
                            @endif
                        </div>
                        <div class="flex flex-col sm:flex-row gap-1 shrink-0">
                            <button type="button" wire:click="openStock({{ $i->id }}, 'restock')" class="tap h-8 px-3 rounded-lg bg-zest text-forest-900 text-xs font-bold">+ Stok</button>
                            <button type="button" wire:click="openStock({{ $i->id }}, 'adjust')" class="tap h-8 px-3 rounded-lg border border-forest-900/15 text-xs font-semibold">Hitung</button>
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-8 text-center">
                        <p class="text-sm text-muted">{{ $tab === 'kemasan' ? 'Belum ada kemasan.' : 'Belum ada bahan.' }}</p>
                        <p class="mt-1 text-[13px] text-forest-900/60">Ketuk "+ {{ $tab === 'kemasan' ? 'Kemasan' : 'Bahan' }}" untuk memilih dari daftar umum, atau isi sekaligus dari contoh di tab Resep & HPP.</p>
                    </li>
                @endforelse
            </ul>
        </section>

        @if($tab === 'kemasan')
            <section class="rounded-2xl bg-white border border-forest-900/5 p-4 space-y-3">
                <div>
                    <h2 class="font-semibold">Tiap pesanan bungkus</h2>
                    <p class="text-[13px] text-forest-900/60">Dipakai sekali per pesanan, berapa pun isinya. Misalnya 1 kantong kresek. Stoknya ikut berkurang, biayanya tidak dihitung di HPP menu.</p>
                </div>
                @foreach($orderPacks as $idx => $r)
                    <div wire:key="order-pack-{{ $idx }}" class="flex items-center gap-2">
                        <x-ui.select ariaLabel="Kemasan" wire:model="orderPacks.{{ $idx }}.ingredient_id" placeholder="Pilih kemasan" wrapper="flex-1 min-w-0" class="h-11 px-3 text-sm" :options="$packaging->pluck('name', 'id')->all()" />
                        <input type="text" inputmode="numeric" wire:model="orderPacks.{{ $idx }}.quantity" aria-label="Jumlah" class="{{ $input }} !w-16 text-center">
                        <span class="text-xs text-muted">pcs</span>
                        <button type="button" wire:click="removeOrderPack({{ $idx }})" class="{{ $remove }}" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                    </div>
                    @error("orderPacks.$idx") <span data-error="orderPacks.{{ $idx }}" class="!mt-1 text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                @endforeach
                @if($orderPackIds && ! $orderPacks)
                    <p class="text-[13px] text-forest-900/60">Semua kemasan dihapus dari daftar ini. Tekan Simpan supaya berlaku.</p>
                @endif
                <div class="flex items-center gap-2">
                    @if($packaging->isNotEmpty())
                        <button type="button" wire:click="addOrderPack" class="tap h-10 px-4 rounded-xl border border-forest-900/10 hover:border-forest-900/25 text-sm font-semibold">+ Tambah</button>
                    @else
                        <p class="text-[13px] text-forest-900/60">Tambahkan kemasannya dulu di atas.</p>
                    @endif
                    @if($orderPacks || $orderPackIds)
                        <button type="button" wire:click="saveOrderPacks" class="tap h-10 px-5 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
                    @endif
                </div>
            </section>
        @endif
    @elseif($tab === 'resep')
        @if($sampleCount)
            <section class="rounded-2xl bg-zest-soft p-4 flex flex-wrap items-center gap-3">
                <span class="w-10 h-10 shrink-0 rounded-xl bg-white text-forest-800 flex items-center justify-center"><x-icon name="notebook" class="w-5 h-5" /></span>
                <div class="flex-1 min-w-[200px]">
                    <div class="font-semibold text-[15px]">{{ $emptyCount }} menu belum punya resep</div>
                    <p class="text-[13px] text-forest-900/70">Ada contoh takaran untuk {{ $sampleCount === $emptyCount ? 'semuanya' : $sampleCount.' menu' }}: 2 sdm gula, 1 gelas es, 1 cup kalau dibungkus. Tinggal disesuaikan.</p>
                </div>
                <button type="button" wire:click="openSamples" class="tap h-11 px-5 rounded-lg bg-forest-900 text-white text-sm font-semibold">Isi dari contoh</button>
            </section>
        @endif
        <section class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <ul class="divide-y divide-forest-900/5">
                @foreach($menus as $m)
                    @php
                        $margin = $m->selling_price > 0 ? (int) round(($m->selling_price - $m->purchase_price) / $m->selling_price * 100) : 0;
                        $items = $m->recipeItems->filter(fn ($r) => $r->ingredient);
                        $packCost = (int) round($items->where('takeaway_only', true)->sum(fn ($r) => $r->quantity * $r->ingredient->unitCost()));
                    @endphp
                    <li wire:key="menu-{{ $m->id }}">
                        <button type="button" wire:click="openRecipe({{ $m->id }})" class="w-full text-left px-4 py-3 flex items-center gap-3 hover:bg-surface-soft transition">
                            <div class="flex-1 min-w-0">
                                <div class="font-medium truncate">{{ $m->name }}</div>
                                @if($items->isNotEmpty())
                                    <div class="text-xs text-forest-900/60 line-clamp-2">{{ $items->sortBy('takeaway_only')->map(fn ($r) => $r->label())->implode(' · ') }}</div>
                                @else
                                    <div class="text-xs text-muted">Belum ada resep</div>
                                @endif
                            </div>
                            <div class="text-right shrink-0 text-sm">
                                <div>HPP <b>{{ $m->purchase_price ? $rp($m->purchase_price) : '—' }}</b><span class="hidden sm:inline"> · jual {{ $rp($m->selling_price) }}</span></div>
                                @if($m->purchase_price)
                                    <div class="text-xs font-semibold {{ $margin < 30 ? 'text-rose-600' : 'text-forest-700' }}">untung {{ $margin }}%</div>
                                @endif
                                @if($packCost)<div class="text-[11px] text-forest-900/60">+{{ $rp($packCost) }} kalau dibungkus</div>@endif
                            </div>
                        </button>
                    </li>
                @endforeach
            </ul>
        </section>
    @else
        <x-ui.select wire:model.live="historyOf" placeholder="Semua bahan & kemasan" wrapper="sm:w-72" class="h-11 text-[14px]" aria-label="Riwayat bahan yang mana"
                     :options="[null => 'Semua bahan & kemasan'] + $ingredients->pluck('name', 'id')->all()" />
        <section class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden" wire:loading.class="opacity-60" wire:target="historyOf">
            <ul class="divide-y divide-forest-900/5">
                @forelse($movements as $mv)
                    <li wire:key="mv-{{ $mv->id }}" class="px-4 py-2.5 flex items-center justify-between gap-3 text-sm">
                        <div class="min-w-0">
                            <div class="font-medium truncate">{{ $mv->ingredient?->name }}</div>
                            <div class="text-xs text-muted line-clamp-2">{{ $mv->created_at->translatedFormat('d M H:i') }} · {{ $mv->note }}{{ $mv->location === 'storeroom' ? ' (gudang)' : ($storeroom ? ' (dapur)' : '') }}{{ $mv->user ? ' · '.$mv->user->name : '' }}</div>
                        </div>
                        <span class="shrink-0 font-bold {{ $mv->amount() < 0 ? 'text-rose-600' : 'text-forest-700' }}">{{ $mv->amount() > 0 ? '+' : '' }}{{ $dec($mv->amount()) }} {{ $mv->ingredient?->unit }}</span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-sm text-muted text-center">{{ $historyOf ? 'Belum ada riwayat untuk bahan ini.' : 'Belum ada riwayat.' }}</li>
                @endforelse
            </ul>
        </section>
        @if($moreMovements)
            <button type="button" wire:click="moreHistory" wire:loading.attr="disabled" wire:target="moreHistory" class="tap w-full h-12 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold transition disabled:opacity-60">Tampilkan lebih banyak</button>
        @endif
    @endif

    {{-- ===== Modal ===== --}}
    @if($modal)
        {{-- Klik di luar atau tombol X: kalau isiannya sudah diubah, tanya dulu. Dibandingkan dengan isi saat dibuka, termasuk yang belum terkirim ke server --}}
        <div wire:key="modal-{{ $modal }}-{{ $editId }}-{{ $productId }}" class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50"
             x-data="{
                start: null,
                now() { return JSON.stringify(['name', 'unit', 'packSize', 'packPrice', 'minStock', 'stock', 'measures', 'qty', 'qtyIn', 'totalPrice', 'rows', 'packs', 'sampleIds', 'samplePrices', 'sampleOrderPack'].map((k) => $wire[k])) },
                init() { this.start = this.now() },
                close() { if (this.now() === this.start || confirm('Isian belum disimpan. Tutup saja?')) $wire.set('modal', null) },
             }">
            <div @click.outside="close()" role="dialog" aria-modal="true" class="w-full sm:max-w-lg bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[92vh] flex flex-col">
                <div class="px-5 py-3 border-b border-line flex items-center justify-between gap-3">
                    <div class="font-semibold min-w-0 truncate">
                        @if($modal === 'ingredient') {{ $editId ? 'Ubah' : 'Tambah' }} {{ $kind }}
                        @elseif($modal === 'restock') Tambah stok · {{ $stockIngredient?->name }}
                        @elseif($modal === 'adjust') Hitung ulang · {{ $stockIngredient?->name }}
                        @elseif($modal === 'sample') Isi resep dari contoh
                        @else Resep · {{ $recipeProduct?->name }} @endif
                    </div>
                    <button type="button" @click="close()" class="tap w-9 h-9 shrink-0 rounded-lg bg-surface-soft flex items-center justify-center" aria-label="Tutup"><x-icon name="x" class="w-4 h-4" /></button>
                </div>

                @if($modal === 'ingredient')
                    <form novalidate wire:submit="saveIngredient" class="flex-1 min-h-0 flex flex-col">
                        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-4">
                            @if($common && ! $estimated)
                                <div>
                                    <div class="text-[13px] font-semibold text-forest-900/80">Pilih dari daftar umum</div>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        @foreach(array_slice($common, 0, 8) as $c)
                                            <button type="button" wire:click="pick(@js($c))" class="tap h-9 px-3 rounded-lg bg-canvas hover:bg-forest-900/10 text-[13px] font-medium">{{ $c }}</button>
                                        @endforeach
                                        @if(count($common) > 8)
                                            <x-ui.select placeholder="Lainnya…" wrapper="w-36" class="!h-9 !rounded-lg px-3 !text-[13px]" aria-label="Bahan umum lainnya"
                                                         :options="collect(array_slice($common, 8))->mapWithKeys(fn ($c) => [$c => $c])->all()" wire:model.live="commonPick" />
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama {{ $kind }}<x-ui.req /></span>
                                <input type="text" wire:model="name" maxlength="80" placeholder="{{ $kind === 'kemasan' ? 'Mis. Cup plastik 16 oz' : 'Mis. Es batu' }}" class="{{ $input }} mt-1">
                                @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror</label>

                            <div class="grid {{ $kind === 'kemasan' ? 'grid-cols-2' : 'grid-cols-[92px_1fr_1fr] sm:grid-cols-3' }} gap-2 items-end">
                                @if($kind === 'bahan')
                                    <label class="block"><span class="block text-[12px] text-forest-900/65">Satuan<x-ui.req /></span>
                                        <x-ui.select wire:model.live="unit" :options="\App\Models\Ingredient::UNITS" wrapper="mt-1" class="h-11 px-3 text-sm" /></label>
                                @endif
                                <label class="block"><span class="block text-[12px] text-forest-900/65">Isi 1 {{ $kind === 'kemasan' ? 'pak' : 'kemasan' }}<x-ui.req /></span>
                                    <span class="relative block mt-1">
                                        <input type="text" inputmode="numeric" wire:model.live.debounce.500ms="packSize" {!! $dots !!} class="{{ $input }} pr-12">
                                        <span class="{{ $suffix }}">{{ $unit }}</span>
                                    </span></label>
                                <label class="block"><span class="block text-[12px] text-forest-900/65">Harga 1 {{ $kind === 'kemasan' ? 'pak' : 'kemasan' }}</span>
                                    <span class="relative block mt-1">
                                        <span class="{{ $prefix }}">Rp</span>
                                        <input type="text" inputmode="numeric" wire:model.live.debounce.500ms="packPrice" {!! $dots !!} class="{{ $input }} pl-9">
                                    </span></label>
                            </div>
                            @foreach(['packSize', 'packPrice'] as $f)
                                @error($f) <span data-error="{{ $f }}" class="!mt-1 text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            @endforeach
                            @if($estimated)
                                <p class="!mt-2 rounded-xl bg-amber-50 text-amber-900 px-3 py-2 text-[12.5px]">Angka ini perkiraan umum. Sesuaikan isi dan harganya dengan yang biasa Anda beli.
                                    <button type="button" wire:click="openIngredient(null, '{{ $kind }}')" class="font-semibold underline underline-offset-2">Pilih {{ $kind }} lain</button></p>
                            @endif

                            @if($kind === 'bahan')
                                <div class="rounded-2xl bg-canvas p-3.5 space-y-2.5">
                                    <div>
                                        <div class="text-[14px] font-semibold">Takaran dapur <span class="font-normal text-forest-900/50">(opsional)</span></div>
                                        <p class="text-[12.5px] text-forest-900/65">Supaya resep bisa ditulis "2 sdm", bukan "26 gram". Isi salah satu kolom saja, kolom satunya terhitung sendiri.</p>
                                    </div>
                                    @if($measures)
                                        <div class="grid grid-cols-[1fr_80px_80px_32px] gap-2 text-[11.5px] text-forest-900/65">
                                            <span>1 takaran</span><span>isinya ({{ $unit }})</span><span>1 kemasan jadi</span><span></span>
                                        </div>
                                    @endif
                                    @foreach($measures as $idx => $m)
                                        <div wire:key="measure-{{ $idx }}" class="!mt-1.5">
                                            <div class="grid grid-cols-[1fr_80px_80px_32px] gap-2 items-center">
                                                <input type="text" wire:model="measures.{{ $idx }}.name" maxlength="30" placeholder="mis. gelas" aria-label="Nama takaran" class="{{ $input }}">
                                                <input type="text" inputmode="decimal" wire:model.live.debounce.500ms="measures.{{ $idx }}.size" aria-label="Isi 1 takaran" class="{{ $input }} text-right">
                                                <input type="text" inputmode="decimal" wire:model.live.debounce.500ms="measures.{{ $idx }}.yield" aria-label="1 kemasan jadi berapa takaran" class="{{ $input }} text-right">
                                                <button type="button" wire:click="removeMeasure({{ $idx }})" class="{{ $remove }} !w-8" aria-label="Hapus takaran"><x-icon name="x" class="w-4 h-4" /></button>
                                            </div>
                                            @error('measures.'.$idx.'.name') <span data-error="measures.{{ $idx }}.name" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                            @error('measures.'.$idx.'.size') <span data-error="measures.{{ $idx }}.size" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                        </div>
                                    @endforeach
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($moreMeasures as $name)
                                            <button type="button" wire:click="addMeasure(@js((string) $name))" class="tap h-8 px-3 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/30 text-[12.5px] font-medium">+ {{ $name }}</button>
                                        @endforeach
                                        <button type="button" wire:click="addMeasure" class="tap h-8 px-3 rounded-lg border border-dashed border-forest-900/25 text-[12.5px] font-medium">+ takaran lain</button>
                                    </div>
                                </div>
                            @endif

                            <div class="grid grid-cols-2 gap-2 items-end">
                                <label class="block"><span class="text-[12px] text-forest-900/65">Ingatkan kalau stok ≤ ({{ $unit }})</span>
                                    <input type="text" inputmode="numeric" wire:model="minStock" {!! $dots !!} class="{{ $input }} mt-1"></label>
                                @unless($editId)
                                    <label class="block"><span class="text-[12px] text-forest-900/65">Stok sekarang ({{ $unit }})</span>
                                        <input type="text" inputmode="numeric" wire:model="stock" {!! $dots !!} class="{{ $input }} mt-1"></label>
                                @endunless
                            </div>
                            @foreach(['minStock', 'stock'] as $f)
                                @error($f) <span data-error="{{ $f }}" class="!mt-1 text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            @endforeach
                        </div>
                        <div class="px-5 py-4 border-t border-line flex gap-2">
                            @if($editId)
                                <button type="button" wire:click="deleteIngredient({{ $editId }})" wire:confirm="Hapus {{ $kind }} ini? Resep yang memakainya kehilangan {{ $kind }} ini dan HPP menunya dihitung ulang. Riwayat belanja & stoknya tetap tersimpan."
                                        class="tap h-11 px-4 rounded-xl border border-danger/30 text-danger text-sm font-medium">Hapus</button>
                            @endif
                            <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
                        </div>
                    </form>
                @elseif(in_array($modal, ['restock', 'adjust'], true))
                    <form novalidate wire:submit="saveStock" class="px-5 py-4 space-y-3 overflow-y-auto">
                        @if($storeroom)
                            <div class="text-sm text-forest-900/70">
                                @if($modal === 'restock') Masuk ke gudang. Isi gudang sekarang <b class="text-forest-900">{{ $num($stockIngredient?->storeroom_stock ?? 0) }} {{ $stockIngredient?->unit }}</b>
                                @else Stok dapur sekarang <b class="text-forest-900">{{ $num($stockIngredient?->stock ?? 0) }} {{ $stockIngredient?->unit }}</b>. Isi gudang dihitung di <a href="{{ route('fnb.storeroom') }}" wire:navigate class="font-semibold text-forest-900 underline underline-offset-4">Gudang & dapur</a>. @endif
                            </div>
                        @else
                        <div class="text-sm text-forest-900/70">Stok sekarang <b class="text-forest-900">{{ $num($stockIngredient?->stock ?? 0) }} {{ $stockIngredient?->unit }}</b>@if($stockIngredient?->stockInMeasure()) <span>({{ $stockIngredient->stockInMeasure() }})</span>@endif</div>
                        @endif
                        <div>
                            <div class="text-[13px] font-semibold text-forest-900/80">{{ $modal === 'adjust' ? 'Jumlah yang ada sekarang' : 'Jumlah dibeli' }}<x-ui.req /></div>
                            <div class="mt-1.5 flex gap-2">
                                <input type="text" inputmode="decimal" wire:model.live.debounce.400ms="qty" autofocus placeholder="0" aria-label="Jumlah" class="{{ $input }} !h-12 !w-24 !text-[16px] text-right">
                                <x-ui.select wire:model.live="qtyIn" wrapper="flex-1 min-w-0" ariaLabel="Dihitung dalam" class="h-12 px-3 text-[14px]" :options="$stockUnits" />
                            </div>
                            @error('qty') <span data-error="qty" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                            @if($stockQty > 0 && ($qtyIn !== '' || $stockIngredient?->measures))
                                <p class="mt-1.5 text-[13px] text-forest-900/70">= {{ $num($stockQty) }} {{ $stockIngredient->unit }}@foreach(collect($stockIngredient->measures)->filter(fn ($m) => (float) $m['size'] > 1 && $m['name'] !== $qtyIn)->take(2) as $m), ≈ {{ $num(floor($stockQty / $m['size'])) }} {{ $m['name'] }}@endforeach</p>
                            @endif
                        </div>
                        @if($modal === 'restock')
                            <label class="block"><span class="block text-[13px] font-semibold text-forest-900/80">Total harga beli <span class="font-normal text-forest-900/50">(opsional)</span></span>
                                <span class="relative block mt-1.5">
                                    <span class="{{ $prefix }}">Rp</span>
                                    <input type="text" inputmode="numeric" wire:model="totalPrice" {!! $dots !!} class="{{ $input }} pl-9">
                                </span>
                                <span class="mt-1 block text-[12.5px] text-forest-900/60">@if($stockIngredient?->pack_price)Harga terakhir {{ $rp($stockIngredient->pack_price) }} per {{ $num($stockIngredient->pack_size) }} {{ $stockIngredient->unit }}. Isi kalau harganya berubah, HPP menu ikut diperbarui.@else Diisi supaya HPP menu bisa dihitung.@endif</span></label>
                        @endif
                        <button type="submit" class="tap w-full h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan</button>
                    </form>
                @elseif($modal === 'sample')
                    <form novalidate wire:submit="applySamples" class="flex-1 min-h-0 flex flex-col">
                        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                            <p class="rounded-xl bg-amber-50 text-amber-900 px-3 py-2 text-[13px]">Takaran dan harga di sini perkiraan umum. Cek harganya sekarang, takarannya bisa diubah kapan saja lewat tiap menu.</p>
                            <div>
                                <div class="text-[14px] font-semibold">Menu yang diisi</div>
                                <p class="text-[12.5px] text-forest-900/65">HPP menu yang dicentang dihitung dari resepnya, menggantikan HPP yang diisi sendiri.</p>
                                <ul class="mt-1 divide-y divide-forest-900/5">
                                    @foreach($samplePlan['menus'] as $m)
                                        <li wire:key="sample-{{ $m['id'] }}">
                                            <label class="flex gap-3 py-2.5 cursor-pointer">
                                                <input type="checkbox" wire:model.live="sampleIds" value="{{ $m['id'] }}" class="mt-0.5 w-5 h-5 rounded-md border-forest-900/25 text-forest-900 focus:ring-zest">
                                                <span class="min-w-0">
                                                    <span class="block text-[14px] font-medium">{{ $m['name'] }}</span>
                                                    <span class="block text-[12.5px] text-forest-900/65">{{ collect($m['rows'])->map(fn ($r, $n) => $n.' '.str_replace('.', ',', (string) $r['quantity']).($r['measure'] ? ' '.$r['measure'] : ' pcs'))->implode(' · ') }}</span>
                                                </span>
                                            </label>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                            @if($offerOrderPack)
                                <label class="flex gap-3 rounded-2xl bg-canvas p-3.5 cursor-pointer">
                                    <input type="checkbox" wire:model.live="sampleOrderPack" class="mt-0.5 w-5 h-5 rounded-md border-forest-900/25 text-forest-900 focus:ring-zest">
                                    <span><span class="block text-[14px] font-medium">1 kantong kresek tiap pesanan bungkus</span>
                                        <span class="block text-[12.5px] text-forest-900/65">Dihitung sekali per pesanan, berapa pun isinya.</span></span>
                                </label>
                            @endif
                            @if($sampleNew)
                                <div>
                                    <div class="text-[14px] font-semibold">Bahan & kemasan yang ditambahkan</div>
                                    <p class="text-[12.5px] text-forest-900/65">Isi harga beli Anda supaya HPP tepat.</p>
                                    <ul class="mt-2 space-y-2">
                                        @foreach($sampleNew as $i)
                                            <li wire:key="sample-new-{{ $i['key'] }}" class="flex items-center gap-3">
                                                <span class="flex-1 min-w-0">
                                                    <span class="block text-[14px] font-medium truncate">{{ $i['name'] }}</span>
                                                    <span class="block text-[12px] text-forest-900/60">per {{ $num($i['pack_size']) }} {{ $i['unit'] }}</span>
                                                </span>
                                                <span class="relative w-32 shrink-0">
                                                    <span class="{{ $prefix }}">Rp</span>
                                                    <input type="text" inputmode="numeric" wire:model="samplePrices.{{ $i['key'] }}" {!! $dots !!} aria-label="Harga {{ $i['name'] }}" class="{{ $input }} pl-9 text-right">
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                        <div class="px-5 py-4 border-t border-line">
                            <button type="submit" @disabled(! $sampleIds) class="tap w-full h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold disabled:opacity-40">
                                <span wire:loading.remove wire:target="applySamples">Isi {{ count($sampleIds) }} resep</span><span wire:loading wire:target="applySamples">Mengisi…</span>
                            </button>
                        </div>
                    </form>
                @else
                    <form novalidate wire:submit="saveRecipe" class="flex-1 min-h-0 flex flex-col">
                        <div class="flex-1 overflow-y-auto px-5 py-4 space-y-5">
                            <section class="space-y-2.5">
                                <div class="flex items-baseline justify-between gap-2">
                                    <h3 class="text-[14px] font-semibold">Bahan untuk 1 porsi</h3>
                                    <span class="text-[12.5px] text-forest-900/60">Jual {{ $rp($recipeProduct?->selling_price) }}</span>
                                </div>
                                @if($hasSample && collect($rows)->every(fn ($r) => (int) $r['ingredient_id'] === 0) && ! $packs)
                                    <button type="button" wire:click="openSamples({{ $productId }})" class="tap w-full rounded-2xl bg-zest-soft px-4 py-3 text-left flex items-center gap-3">
                                        <x-icon name="notebook" class="w-5 h-5 shrink-0 text-forest-800" />
                                        <span class="flex-1"><span class="block text-[14px] font-semibold">Pakai contoh takaran</span><span class="block text-[12.5px] text-forest-900/70">Ada contoh untuk menu ini, tinggal disesuaikan.</span></span>
                                        <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/50" />
                                    </button>
                                @endif
                                @foreach($rows as $idx => $r)
                                    @php ['ing' => $ing, 'unit' => $inUnit, 'cost' => $cost] = $rowInfo[$idx]; @endphp
                                    <div wire:key="row-{{ $idx }}" class="rounded-2xl border border-forest-900/10 p-2.5">
                                        <div class="flex items-center gap-2">
                                            <x-ui.select ariaLabel="Bahan" wire:model.live="rows.{{ $idx }}.ingredient_id" placeholder="Pilih bahan" wrapper="flex-1 min-w-0" class="h-11 px-3 text-sm"
                                                         :options="$foods->pluck('name', 'id')->all()" />
                                            <button type="button" wire:click="removeRow({{ $idx }})" class="{{ $remove }}" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                                        </div>
                                        <div class="mt-2 flex items-center gap-2">
                                            <input type="text" inputmode="text" wire:model.live.debounce.400ms="rows.{{ $idx }}.quantity" placeholder="0" aria-label="Jumlah" class="{{ $input }} !w-20 text-right">
                                            @if($ing?->measures)
                                                <x-ui.select wire:key="measure-of-{{ $idx }}-{{ $ing->id }}" wire:model.live="rows.{{ $idx }}.measure" wrapper="w-36" class="h-11 px-3 text-sm" aria-label="Takaran"
                                                             :options="collect($ing->measures)->mapWithKeys(fn ($m) => [$m['name'] => $m['name']])->all() + ['' => $ing->unit]" />
                                            @else
                                                <span class="text-sm text-forest-900/65">{{ $ing?->unit }}</span>
                                            @endif
                                            @if($inUnit)
                                                <span class="ml-auto text-right text-[12px] leading-snug text-forest-900/65">@if(($r['measure'] ?? '') !== '')<span class="block">= {{ $dec($inUnit) }} {{ $ing->unit }}</span>@endif<span class="block font-semibold text-forest-900">{{ $rp(round($cost)) }}</span></span>
                                            @endif
                                        </div>
                                        @error("rows.$idx") <span data-error="rows.{{ $idx }}" class="text-rose-600 text-xs font-medium mt-1.5 block">{{ $message }}</span> @enderror
                                    </div>
                                @endforeach
                                @error('rows') <span data-error="rows" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                                @if($foods->isEmpty())
                                    <p class="text-[12.5px] text-amber-700">Belum ada bahan. Tambahkan dulu di tab Bahan{{ $hasSample ? ', atau pakai contoh di atas' : '' }}.</p>
                                @else
                                    <button type="button" wire:click="addRow" class="tap h-10 px-4 rounded-xl border border-forest-900/10 hover:border-forest-900/25 text-sm font-semibold">+ Bahan</button>
                                @endif
                            </section>

                            <section class="space-y-2.5">
                                <div>
                                    <h3 class="text-[14px] font-semibold">Kemasan</h3>
                                    <p class="text-[12.5px] text-forest-900/65">Cup, mangkuk, kertas nasi, sendok. "Saat dibungkus" tidak terpakai untuk makan di sini.</p>
                                </div>
                                @foreach($packs as $idx => $r)
                                    <div wire:key="pack-{{ $idx }}" class="rounded-2xl border border-forest-900/10 p-2.5">
                                        <div class="flex items-center gap-2">
                                            <x-ui.select ariaLabel="Kemasan" wire:model.live="packs.{{ $idx }}.ingredient_id" placeholder="Pilih kemasan" wrapper="flex-1 min-w-0" class="h-11 px-3 text-sm"
                                                         :options="$packaging->pluck('name', 'id')->all()" />
                                            <button type="button" wire:click="removePack({{ $idx }})" class="{{ $remove }}" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                                        </div>
                                        <div class="mt-2 flex items-center gap-2">
                                            <input type="text" inputmode="numeric" wire:model.live.debounce.400ms="packs.{{ $idx }}.quantity" aria-label="Jumlah" class="{{ $input }} !w-20 text-right">
                                            <span class="text-sm text-forest-900/65">pcs</span>
                                            <div class="ml-auto inline-flex p-1 rounded-lg bg-canvas">
                                                @foreach([true => 'Saat dibungkus', false => 'Selalu'] as $v => $l)
                                                    <button type="button" wire:click="$set('packs.{{ $idx }}.takeaway', {{ $v ? 'true' : 'false' }})" aria-pressed="{{ (bool) $r['takeaway'] === (bool) $v ? 'true' : 'false' }}"
                                                            class="h-8 px-3 rounded-lg text-[12.5px] font-semibold transition {{ (bool) $r['takeaway'] === (bool) $v ? 'bg-forest-900 text-white' : 'text-forest-900/65' }}">{{ $l }}</button>
                                                @endforeach
                                            </div>
                                        </div>
                                        @error("packs.$idx") <span data-error="packs.{{ $idx }}" class="text-rose-600 text-xs font-medium mt-1.5 block">{{ $message }}</span> @enderror
                                    </div>
                                @endforeach
                                @if($packaging->isEmpty())
                                    <p class="text-[12.5px] text-forest-900/65">Belum ada kemasan. Tambahkan di tab Kemasan.</p>
                                @else
                                    <button type="button" wire:click="addPack" class="tap h-10 px-4 rounded-xl border border-forest-900/10 hover:border-forest-900/25 text-sm font-semibold">+ Kemasan</button>
                                @endif
                            </section>
                        </div>
                        <div class="px-5 py-4 border-t border-line space-y-3">
                            <dl class="text-sm space-y-1">
                                <div class="flex justify-between gap-3"><dt>HPP per porsi</dt>
                                    <dd class="font-bold">{{ $recipeCost ? $rp($recipeCost) : '—' }}@if($recipeCost && $recipeProduct?->selling_price > 0) <span class="text-xs font-semibold text-forest-900/60">· untung {{ (int) round(($recipeProduct->selling_price - $recipeCost) / $recipeProduct->selling_price * 100) }}%</span>@endif</dd></div>
                                @if($ownCost && $recipeCost)
                                    <p class="text-[12.5px] text-forest-900/65">Resep ini belum berisi bahan, jadi HPP memakai harga modal di data menu.@if($alwaysPackCost) Kemasan yang selalu dipakai ({{ $rp($alwaysPackCost) }}) belum termasuk.@endif</p>
                                @endif
                                @if($takeawayCost)
                                    <div class="flex justify-between gap-3 text-forest-900/70"><dt>Kalau dibungkus</dt><dd class="font-semibold">{{ $rp($recipeCost + $takeawayCost) }}</dd></div>
                                @endif
                                @if($portions !== null)
                                    <div class="flex justify-between gap-3 text-forest-900/70"><dt>Stok bahan cukup untuk</dt><dd class="font-semibold">± {{ $num($portions) }} porsi</dd></div>
                                @endif
                            </dl>
                            <button type="submit" class="tap w-full h-11 rounded-xl bg-forest-900 text-white text-sm font-semibold">Simpan resep</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>

<?php

use App\Models\Category;
use App\Models\Product;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
#[Title('Import Barang')]
class extends Component
{
    use WithFileUploads;

    /** Judul kolom yang dikenali (huruf kecil). Yang pertama dipakai di contoh file. */
    private const COLUMNS = [
        'name'           => ['nama', 'name', 'nama barang', 'nama menu', 'nama produk', 'barang', 'menu', 'produk'],
        'barcode'        => ['barcode', 'kode barcode', 'kode barang', 'kode'],
        'unit'           => ['satuan', 'unit'],
        'purchase_price' => ['harga beli', 'purchase_price', 'harga modal', 'modal', 'hpp'],
        'selling_price'  => ['harga jual', 'selling_price', 'harga'],
        'stock'          => ['stok', 'stock', 'jumlah'],
        'min_stock'      => ['stok minimum', 'min_stock', 'stok minimal', 'stok min'],
        'category'       => ['kategori', 'category'],
    ];

    public $file = null;

    /** @var array<int, array<string, string|int|bool|null>> */
    public array $rows = [];

    /** @var array<int, array{row:int, message:string}> */
    public array $errors_list = [];

    public bool $previewed = false;

    private function isFnb(): bool
    {
        return BusinessType::of(TenantContext::current()) === 'fnb';
    }

    /** Menu warung dibuat saat dipesan, jadi kolom stoknya tidak wajib. @return list<string> */
    private function requiredColumns(): array
    {
        return $this->isFnb() ? ['name', 'purchase_price', 'selling_price'] : ['name', 'purchase_price', 'selling_price', 'stock'];
    }

    /** @return list<string> */
    private function templateColumns(): array
    {
        return $this->isFnb() ? ['name', 'unit', 'purchase_price', 'selling_price', 'category'] : array_keys(self::COLUMNS);
    }

    public function downloadTemplate()
    {
        $samples = $this->isFnb()
            ? [['Mie Ayam', 'porsi', 5000, 12000, 'Makanan'], ['Es Teh Manis', 'gelas', 1000, 4000, 'Minuman'], ['Kerupuk', 'pcs', 500, 2000, 'Tambahan']]
            : [['Indomie Goreng', '8990010100015', 'pcs', 2500, 3500, 50, 10, 'Makanan'], ['Aqua 600ml', '8998009000018', 'pcs', 2500, 4000, 24, 12, 'Minuman'], ['Sabun Lifebuoy', '', 'pcs', 3000, 4500, 18, 8, 'Kebutuhan Rumah']];

        return response()->streamDownload(function () use ($samples) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_map(fn ($c) => ucfirst(self::COLUMNS[$c][0]), $this->templateColumns()));
            foreach ($samples as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'template-'.mb_strtolower(BusinessType::term('product')).'-tosellba.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updatedFile(): void
    {
        $this->rows = [];
        $this->errors_list = [];
        $this->previewed = false;

        $this->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], ['file.mimes' => 'File harus CSV. Di Excel: File › Simpan sebagai › CSV. Di Google Sheets: File › Download › CSV.'], ['file' => 'File CSV']);

        $this->parseFile();
        $this->previewed = true;
    }

    /** Angka dari spreadsheet: "3500", "3.500", "Rp 3.500", "3,500", "3500,00" → 3500. Bukan angka → null. */
    private function number(string $v): ?int
    {
        $v = preg_replace('/[.,]00$/', '', trim(preg_replace('/^rp\.?\s*/i', '', trim($v))));
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $v)) {
            $v = preg_replace('/[.,]/', '', $v);
        }

        return preg_match('/^\d+([.,]\d+)?$/', $v) ? (int) round((float) str_replace(',', '.', $v)) : null;
    }

    public function parseFile(): void
    {
        $text = (string) file_get_contents($this->file->getRealPath());
        $text = preg_replace('/^\xEF\xBB\xBF/', '', mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252'));
        $firstLine = strtok($text, "\r\n") ?: '';
        // Excel berbahasa Indonesia memisahkan kolom dengan titik koma, bukan koma
        $separator = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($firstLine, $s))->first();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);

        $titles = array_map(fn ($h) => preg_replace('/\s+/', ' ', mb_strtolower(trim((string) $h, " *\t"))), fgetcsv($handle, null, $separator) ?: []);
        $column = [];   // nama kolom => posisi di file
        foreach (self::COLUMNS as $key => $names) {
            foreach ($names as $name) {
                if (($i = array_search($name, $titles, true)) !== false) {
                    $column[$key] = $i;
                    break;
                }
            }
        }
        if ($missing = array_diff($this->requiredColumns(), array_keys($column))) {
            $this->errors_list[] = ['row' => 1, 'message' => 'Kolom '.collect($missing)->map(fn ($c) => '"'.ucfirst(self::COLUMNS[$c][0]).'"')->implode(', ').' tidak ditemukan. Samakan judul kolomnya dengan contoh file.'];
            fclose($handle);

            return;
        }

        $rowNum = 1;
        while (($cols = fgetcsv($handle, null, $separator)) !== false) {
            $rowNum++;
            if (count(array_filter($cols, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $cell = fn (string $key) => isset($column[$key]) ? trim((string) ($cols[$column[$key]] ?? '')) : '';
            $stock = $cell('stock') === '' && $this->isFnb() ? 0 : $this->number($cell('stock'));
            $problem = match (true) {
                $cell('name') === ''                            => 'Nama kosong',
                $this->number($cell('purchase_price')) === null => 'Harga beli bukan angka',
                $this->number($cell('selling_price')) === null  => 'Harga jual bukan angka',
                $stock === null                                 => 'Stok bukan angka',
                default                                         => null,
            };
            if ($problem) {
                $this->errors_list[] = ['row' => $rowNum, 'message' => $problem.($cell('name') !== '' ? ' ('.$cell('name').')' : '')];
                continue;
            }

            $this->rows[] = [
                'row'            => $rowNum,
                'name'           => $cell('name'),
                'barcode'        => $cell('barcode') ?: null,
                'unit'           => $cell('unit') ?: ($this->isFnb() ? 'porsi' : 'pcs'),
                'purchase_price' => $this->number($cell('purchase_price')),
                'selling_price'  => $this->number($cell('selling_price')),
                'stock'          => $stock,
                'min_stock'      => $this->number($cell('min_stock')) ?? 0,
                'category'       => $cell('category') ?: null,
                // Menu warung tanpa stok jangan dianggap habis
                'track_stock'    => ! $this->isFnb() || $stock > 0,
            ];
        }
        fclose($handle);
    }

    public function commit(): void
    {
        if (empty($this->rows)) {
            $this->dispatch('toast', message: 'Tidak ada baris valid untuk diimport', type: 'warning');
            return;
        }

        // Check plan limit
        $tenant = TenantContext::current();
        $currentCount = Product::count();
        $limit = PlanLimits::limit($tenant, 'products');
        if ($limit !== null && $currentCount + count($this->rows) > $limit) {
            $this->dispatch('toast', message: 'Total '.mb_strtolower(BusinessType::term('product')).' setelah import akan melebihi batas paket ('.$limit.'). Naikkan paket atau kurangi baris.', type: 'warning');
            return;
        }

        DB::transaction(function () {
            $categoryCache = [];

            foreach ($this->rows as $r) {
                $categoryId = null;
                if (! empty($r['category'])) {
                    $key = strtolower($r['category']);
                    if (! isset($categoryCache[$key])) {
                        $cat = Category::firstOrCreate(['name' => $r['category']]);
                        $categoryCache[$key] = $cat->id;
                    }
                    $categoryId = $categoryCache[$key];
                }

                Product::create([
                    'category_id'    => $categoryId,
                    'name'           => $r['name'],
                    'barcode'        => $r['barcode'] ?: null,
                    'unit'           => $r['unit'],
                    'purchase_price' => $r['purchase_price'],
                    'selling_price'  => $r['selling_price'],
                    'stock'          => $r['stock'],
                    'min_stock'      => $r['min_stock'],
                    'track_stock'    => $r['track_stock'],
                ]);
            }
        });

        $count = count($this->rows);
        $this->dispatch('toast', message: $count.' '.mb_strtolower(BusinessType::term('product')).' berhasil diimport');
        $this->reset(['file', 'rows', 'errors_list', 'previewed']);
        $this->redirectRoute('products', navigate: true);
    }

    public function reset_form(): void
    {
        $this->reset(['file', 'rows', 'errors_list', 'previewed']);
    }

    public function with(): array
    {
        return [
            'term'    => BusinessType::term('product'),
            'columns' => collect($this->templateColumns())->map(fn ($c) => ['label' => ucfirst(self::COLUMNS[$c][0]), 'required' => in_array($c, $this->requiredColumns(), true)])->all(),
        ];
    }
};
?>

@php
    $no = 'w-7 h-7 shrink-0 rounded-full bg-forest-900 text-zest text-[12.5px] font-bold flex items-center justify-center';
    $card = 'rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 sm:p-5';
@endphp

<div class="space-y-4 max-w-3xl">
    <div class="flex items-center gap-2">
        <a href="{{ route('products') }}" wire:navigate class="tap w-10 h-10 shrink-0 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Import {{ $term }}</h1>
            <p class="text-[13px] text-forest-900/60">Masukkan banyak {{ mb_strtolower($term) }} sekaligus dari Excel atau Google Sheets.</p>
        </div>
    </div>

    @if(! $previewed)
        <section class="{{ $card }} flex gap-3">
            <span class="{{ $no }}">1</span>
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-[15px] leading-7">Unduh contoh file</h2>
                <p class="text-[13px] text-forest-900/65">Kolom yang tersedia (<span class="text-rose-500 font-semibold">*</span> wajib diisi):</p>
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach($columns as $c)
                        <span class="h-7 px-2.5 rounded-full bg-canvas text-[12.5px] font-medium inline-flex items-center">{{ $c['label'] }}@if($c['required'])<span class="ml-0.5 text-rose-500 font-semibold">*</span>@endif</span>
                    @endforeach
                </div>
                <button wire:click="downloadTemplate" type="button" class="tap mt-3 h-10 px-4 rounded-full bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-1.5">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Unduh contoh file
                </button>
            </div>
        </section>

        <section class="{{ $card }} flex gap-3">
            <span class="{{ $no }}">2</span>
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-[15px] leading-7">Isi, lalu simpan sebagai CSV</h2>
                <p class="text-[13px] text-forest-900/65 leading-relaxed">Satu baris untuk satu {{ mb_strtolower($term) }}. Harga boleh ditulis 3500 atau 3.500.<br>Excel: File › Simpan sebagai › CSV. Google Sheets: File › Download › CSV.</p>
            </div>
        </section>

        <section class="{{ $card }} flex gap-3">
            <span class="{{ $no }}">3</span>
            <div class="min-w-0 flex-1" x-data="{ over: false }">
                <h2 class="font-semibold text-[15px] leading-7">Unggah filenya</h2>
                <label @dragover.prevent="over = true" @dragleave="over = false"
                       @drop.prevent="over = false; $refs.file.files = $event.dataTransfer.files; $refs.file.dispatchEvent(new Event('change', { bubbles: true }))"
                       :class="over ? 'border-forest-900 bg-zest-soft' : 'border-forest-900/20 bg-canvas hover:border-forest-900/40'"
                       class="mt-2 rounded-2xl border-2 border-dashed px-4 py-6 flex flex-col items-center text-center cursor-pointer transition focus-within:ring-4 focus-within:ring-zest/50">
                    <span class="w-11 h-11 rounded-2xl bg-white text-forest-800 flex items-center justify-center"><x-icon name="layers" class="w-5 h-5" /></span>
                    <span wire:loading.remove wire:target="file" class="mt-2 text-[14px] font-semibold">Pilih file CSV</span>
                    <span wire:loading wire:target="file" class="mt-2 text-[14px] font-semibold">Membaca file…</span>
                    <span class="text-[12.5px] text-forest-900/60">Diperiksa dulu sebelum disimpan · maks. 2 MB</span>
                    <input type="file" x-ref="file" wire:model="file" accept=".csv,text/csv" id="csv-file" class="sr-only">
                </label>
                @error('file') <div data-error="file" class="mt-2 text-rose-600 text-[13px] font-medium">{{ $message }}</div> @enderror
            </div>
        </section>
    @else
        {{-- Baris yang dilewati --}}
        @if($errors_list)
            <section class="rounded-[22px] bg-rose-50 border border-rose-200 p-4">
                <div class="font-semibold text-[14px] text-rose-700">{{ $rows ? count($errors_list).' baris dilewati' : 'Belum ada yang bisa diimport' }}</div>
                <ul class="mt-1 text-[13px] text-rose-700 space-y-0.5 max-h-40 overflow-y-auto">
                    @foreach($errors_list as $e)
                        <li>Baris {{ $e['row'] }}: {{ $e['message'] }}</li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if($rows)
            <section class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
                <div class="px-4 py-3 border-b border-line flex items-center justify-between gap-3">
                    <div><div class="font-semibold text-[15px]">{{ count($rows) }} {{ mb_strtolower($term) }} siap diimport</div><div class="text-[12.5px] text-forest-900/60">Cek dulu harga dan stoknya.</div></div>
                    <button type="button" wire:click="reset_form" class="tap h-9 px-3.5 shrink-0 rounded-full border border-forest-900/15 text-[13px] font-semibold">Ganti file</button>
                </div>
                <div class="max-h-96 overflow-auto">
                    <table class="w-full text-[13px]">
                        <thead class="bg-canvas sticky top-0">
                            <tr class="text-left text-forest-900/65">
                                <th class="px-4 py-2 font-semibold">Nama</th>
                                <th class="px-3 py-2 font-semibold text-right">Beli</th>
                                <th class="px-3 py-2 font-semibold text-right">Jual</th>
                                <th class="px-3 py-2 font-semibold text-right">Stok</th>
                                <th class="px-4 py-2 font-semibold">Kategori</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-forest-900/5">
                            @foreach($rows as $r)
                                <tr>
                                    <td class="px-4 py-2 font-medium">{{ $r['name'] }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ number_format($r['purchase_price'], 0, ',', '.') }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ number_format($r['selling_price'], 0, ',', '.') }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $r['track_stock'] ? number_format($r['stock'], 0, ',', '.') : '—' }}</td>
                                    <td class="px-4 py-2 text-forest-900/65">{{ $r['category'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <button type="button" wire:click="commit" wire:loading.attr="disabled" wire:target="commit"
                    class="tap w-full h-12 rounded-2xl bg-forest-900 hover:bg-forest-800 text-white font-semibold">
                <span wire:loading.remove wire:target="commit">Import {{ count($rows) }} {{ $term }}</span>
                <span wire:loading wire:target="commit">Memproses…</span>
            </button>
        @else
            <button type="button" wire:click="reset_form" class="tap w-full h-12 rounded-2xl bg-forest-900 hover:bg-forest-800 text-white font-semibold">Pilih file lain</button>
        @endif
    @endif
</div>

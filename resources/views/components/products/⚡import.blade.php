<?php

use App\Models\Category;
use App\Models\Product;
use App\Support\BusinessType;
use App\Support\Limits;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use App\Support\XlsxReader;
use App\Support\XlsxWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithFileUploads;

    /** Judul ikut jenis usaha: "Import Menu" / "Import Barang". */
    public function rendering($view): void
    {
        $view->title('Import '.\App\Support\BusinessType::term('product'));
    }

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

    /** Yang dikirim ke browser hanya contoh awal; saat import, filenya dibaca ulang. Ribuan baris melebihi batas kiriman Livewire. */
    private const PREVIEW = 100;

    /** @var array<int, array<string, string|int|bool|null>> */
    public array $rows = [];
    public int $rowTotal = 0;
    public int $errorTotal = 0;

    /** Angka desimal yang dibulatkan. @var list<string> */
    public array $notices = [];
    public int $noticeTotal = 0;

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

        // Excel, bukan CSV: di Excel berbahasa Indonesia CSV berpemisah koma terbuka jadi satu kolom, dan barcode panjang jadi 8,99E+12
        $columns = $this->templateColumns();
        $widths = ['name' => 28, 'barcode' => 18, 'category' => 18];
        $path = tempnam(sys_get_temp_dir(), 'imp');
        (new XlsxWriter)->sheet(
            BusinessType::term('product'),
            [array_map(fn ($c) => XlsxWriter::bold(ucfirst(self::COLUMNS[$c][0])), $columns), ...$samples],
            array_map(fn ($c) => $widths[$c] ?? 14, $columns),
            freeze: true,
            text: array_keys($columns, 'barcode', true),
        )->save($path);

        return response()->download($path, 'template-'.mb_strtolower(BusinessType::term('product')).'-tosellba.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function updatedFile(): void
    {
        $this->reset(['rows', 'rowTotal', 'errors_list', 'errorTotal', 'notices', 'noticeTotal', 'previewed']);

        // Dinilai dari nama filenya: isi .xlsx kadang dikenali server sebagai zip biasa
        $this->validate([
            'file' => ['required', 'file', 'max:2048', function ($attribute, $value, $fail) {
                $type = $this->fileType();
                if (! in_array($type, ['xlsx', 'csv', 'txt'], true)) {
                    $fail($type === 'xls'
                        ? 'File Excel lama (.xls) belum bisa dibaca. Di Excel: File › Simpan sebagai › Buku Kerja Excel (.xlsx).'
                        : 'File harus Excel (.xlsx) atau CSV.');
                }
            }],
        ], [], ['file' => 'File']);

        try {
            $rows = $this->parseFile();
        } catch (\RuntimeException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => $e->getMessage().'. Coba simpan ulang filenya, lalu unggah lagi.']);
        }
        $this->rowTotal = count($rows);
        $this->errorTotal = count($this->errors_list);
        $this->noticeTotal = count($this->notices);
        $this->rows = array_slice($rows, 0, self::PREVIEW);
        $this->errors_list = array_slice($this->errors_list, 0, self::PREVIEW);
        $this->notices = array_slice($this->notices, 0, self::PREVIEW);
        $this->previewed = true;
    }

    /** Angka dari spreadsheet: "3500", "3.500", "Rp 3.500", "3,500", "3500,00" → 3500. Bukan angka → null. */
    private function number(string $v): ?int
    {
        $v = preg_replace('/[.,]00$/', '', trim(preg_replace('/^rp\.?\s*/i', '', trim($v))));
        if (preg_match('/^\d{1,3}([.,]\d{3})+$/', $v)) {
            $v = preg_replace('/[.,]/', '', $v);
        }

        // Angka yang tidak masuk akal dihentikan di satu di atas batasnya, supaya barisnya ditolak dan bukan berubah jadi angka lain
        return preg_match('/^\d+([.,]\d+)?$/', $v) ? (int) min(Limits::PRICE + 1, round((float) str_replace(',', '.', $v))) : null;
    }

    private function isRounded(string $v): bool
    {
        $n = $this->number($v);
        $v = trim(preg_replace('/^rp\.?\s*/i', '', trim($v)));

        return $n !== null && ! preg_match('/^\d{1,3}([.,]\d{3})+([.,]00)?$/', $v) && preg_match('/^\d+[.,](\d+)$/', $v, $m) === 1 && (int) $m[1] !== 0;
    }

    private function fileType(): string
    {
        return strtolower(pathinfo($this->file->getClientOriginalName(), PATHINFO_EXTENSION));
    }

    /** Isi file sebagai teks per sel. @return array<int, array<int, string>>  [nomor baris di file => isi kolomnya] */
    private function readFile(): array
    {
        $path = $this->file->getRealPath();
        if ($this->fileType() === 'xlsx' || file_get_contents($path, length: 4) === "PK\x03\x04") {
            // Pecahan ditulis dua angka di belakang koma: "1.125" akan terbaca seribu seratus dua puluh lima
            return array_map(fn ($cells) => array_map(fn ($v) => is_float($v) ? number_format($v, 2, '.', '') : (string) $v, $cells), XlsxReader::rows($path));
        }

        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252'));
        $firstLine = strtok($text, "\r\n") ?: '';
        // Excel berbahasa Indonesia memisahkan kolom dengan titik koma, bukan koma
        $separator = collect([',', ';', "\t"])->sortByDesc(fn ($s) => substr_count($firstLine, $s))->first();

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $lines = [];
        for ($n = 1; ($cols = fgetcsv($handle, null, $separator)) !== false; $n++) {
            $lines[$n] = array_map('strval', $cols);
        }
        fclose($handle);

        return $lines;
    }

    /** @return list<array<string, string|int|bool|null>> baris yang siap disimpan */
    private function parseFile(): array
    {
        $rows = $this->errors_list = $this->notices = [];
        $lines = array_filter($this->readFile(), fn ($cols) => implode('', array_map('trim', $cols)) !== '');
        $first = array_key_first($lines) ?? 1;

        $titles = array_map(fn ($h) => preg_replace('/\s+/', ' ', mb_strtolower(trim($h, " *\t"))), $lines[$first] ?? []);
        unset($lines[$first]);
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
            $this->errors_list[] = ['row' => $first, 'message' => 'Kolom '.collect($missing)->map(fn ($c) => '"'.ucfirst(self::COLUMNS[$c][0]).'"')->implode(', ').' tidak ditemukan. Samakan judul kolomnya dengan contoh file.'];

            return [];
        }

        // Barcode yang sudah dipakai di toko ini atau muncul dua kali di file: scan di kasir jadi salah barang
        $taken = Product::whereNotNull('barcode')->pluck('name', 'barcode')->all();
        // Nama yang sama dianggap barang yang sama, kecuali dua-duanya punya barcode sendiri
        $names = [];
        $remember = function (string $name, ?string $barcode, string $where) use (&$names) {
            $key = mb_strtolower($name);
            $names[$key] = ['where' => $names[$key]['where'] ?? $where, 'coded' => ($names[$key]['coded'] ?? true) && $barcode];
        };
        foreach (Product::toBase()->get(['name', 'barcode']) as $p) {
            $remember(preg_replace('/\s+/', ' ', trim($p->name)), $p->barcode, 'sudah ada di toko');
        }
        foreach ($lines as $rowNum => $cols) {
            $name = preg_replace('/\s+/', ' ', trim((string) ($cols[$column['name']] ?? '')));
            $same = $names[mb_strtolower($name)] ?? null;
            $cell = fn (string $key) => isset($column[$key]) ? trim((string) ($cols[$column[$key]] ?? '')) : '';
            $stock = $cell('stock') === '' && $this->isFnb() ? 0 : $this->number($cell('stock'));
            $problem = match (true) {
                $cell('name') === ''                            => 'Nama kosong',
                $this->number($cell('purchase_price')) === null => 'Harga beli bukan angka',
                $this->number($cell('selling_price')) === null  => 'Harga jual bukan angka',
                $stock === null                                 => 'Stok bukan angka',
                mb_strlen($name) > 255                          => 'Nama lebih dari 255 huruf',
                mb_strlen($cell('barcode')) > 64                => 'Barcode lebih dari 64 huruf',
                mb_strlen($cell('unit')) > 20                   => 'Satuan lebih dari 20 huruf',
                mb_strlen($cell('category')) > 60               => 'Kategori lebih dari 60 huruf',
                $this->number($cell('purchase_price')) > Limits::PRICE => 'Harga beli terlalu besar',
                $this->number($cell('selling_price')) > Limits::PRICE  => 'Harga jual terlalu besar',
                $stock > Limits::STOCK                          => 'Stok terlalu besar',
                $this->number($cell('min_stock')) > Limits::STOCK => 'Stok minimum terlalu besar',
                (bool) preg_match('/^\d([.,]\d+)?E\+?\d+$/i', $cell('barcode')) => 'Barcode rusak oleh Excel ('.$cell('barcode').'). Ubah kolom barcode jadi Teks lalu isi ulang',
                $cell('barcode') !== '' && isset($taken[$cell('barcode')]) => 'Barcode '.$cell('barcode').' sudah dipakai '.$taken[$cell('barcode')],
                $same && ! ($same['coded'] && $cell('barcode') !== '') => 'Nama ini '.$same['where'],
                default                                         => null,
            };
            if ($problem) {
                $this->errors_list[] = ['row' => $rowNum, 'message' => $problem.($name !== '' ? ' ('.Str::limit($name, 60).')' : '')];
                continue;
            }

            if ($cell('barcode') !== '') {
                $taken[$cell('barcode')] = $cell('name').' (baris '.$rowNum.')';
            }

            $remember($name, $cell('barcode') ?: null, 'sudah ada di baris '.$rowNum);
            foreach (['purchase_price' => 'harga beli', 'selling_price' => 'harga jual', 'stock' => 'stok', 'min_stock' => 'stok minimum'] as $key => $label) {
                if ($this->isRounded($cell($key))) {
                    $this->notices[] = 'Baris '.$rowNum.' ('.$name.'): '.$label.' '.$cell($key).' jadi '.number_format((int) $this->number($cell($key)), 0, ',', '.');
                }
            }

            $rows[] = [
                'row'            => $rowNum,
                'name'           => $name,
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

        return $rows;
    }

    /** Jangan dinamai commit(): di browser nama itu milik Livewire ($commit), jadi tombolnya tidak menyimpan apa pun. */
    public function importRows(): void
    {
        if (! $this->file || ! is_file($this->file->getRealPath())) {
            $this->reset_form();
            $this->dispatch('toast', message: 'File sudah tidak tersedia. Unggah lagi filenya.', type: 'warning');
            return;
        }
        [$errors, $notices] = [$this->errors_list, $this->notices];
        $rows = $this->parseFile();
        [$this->errors_list, $this->notices] = [$errors, $notices];
        if (empty($rows)) {
            $this->dispatch('toast', message: 'Tidak ada baris valid untuk diimport', type: 'warning');
            return;
        }

        // Check plan limit
        $tenant = TenantContext::current();
        $currentCount = Product::active()->count();
        $limit = PlanLimits::limit($tenant, 'products');
        if ($limit !== null && $currentCount + count($rows) > $limit) {
            $this->dispatch('toast', message: 'Total '.mb_strtolower(BusinessType::term('product')).' setelah import akan melebihi batas paket ('.$limit.'). Naikkan paket atau kurangi baris.', type: 'warning');
            return;
        }

        DB::transaction(function () use ($rows) {
            $categoryCache = [];

            foreach ($rows as $r) {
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

        $count = count($rows);
        $this->dispatch('toast', message: $count.' '.mb_strtolower(BusinessType::term('product')).' berhasil diimport');
        $this->reset(['file', 'rows', 'rowTotal', 'errors_list', 'errorTotal', 'notices', 'noticeTotal', 'previewed']);
        $this->redirectRoute('products', navigate: true);
    }

    public function reset_form(): void
    {
        $this->reset(['file', 'rows', 'rowTotal', 'errors_list', 'errorTotal', 'notices', 'noticeTotal', 'previewed']);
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
    $card = 'rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 sm:p-5';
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
                        <span class="h-7 px-2.5 rounded-lg bg-canvas text-[12.5px] font-medium inline-flex items-center">{{ $c['label'] }}@if($c['required'])<span class="ml-0.5 text-rose-500 font-semibold">*</span>@endif</span>
                    @endforeach
                </div>
                <button wire:click="downloadTemplate" type="button" class="tap mt-3 h-10 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-1.5">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Unduh contoh file
                </button>
            </div>
        </section>

        <section class="{{ $card }} flex gap-3">
            <span class="{{ $no }}">2</span>
            <div class="min-w-0 flex-1">
                <h2 class="font-semibold text-[15px] leading-7">Isi, lalu simpan</h2>
                <p class="text-[13px] text-forest-900/65 leading-relaxed">Satu baris untuk satu {{ mb_strtolower($term) }}. Harga boleh ditulis 3500 atau 3.500.<br>Di Excel cukup disimpan seperti biasa. Di Google Sheets: File › Download › Microsoft Excel (.xlsx).</p>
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
                    <span wire:loading.remove wire:target="file" class="mt-2 text-[14px] font-semibold">Pilih file Excel</span>
                    <span wire:loading wire:target="file" class="mt-2 text-[14px] font-semibold">Membaca file…</span>
                    <span class="text-[12.5px] text-forest-900/60">Excel (.xlsx) atau CSV · maks. 2 MB · diperiksa dulu sebelum disimpan</span>
                    <input type="file" x-ref="file" wire:model="file" accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" id="csv-file" class="sr-only">
                </label>
                @error('file') <div data-error="file" class="mt-2 text-rose-600 text-[13px] font-medium">{{ $message }}</div> @enderror
            </div>
        </section>
    @else
        {{-- Baris yang dilewati --}}
        @if($errors_list)
            <section class="rounded-2xl bg-rose-50 border border-rose-200 p-4">
                <div class="font-semibold text-[14px] text-rose-700">{{ $rows ? $errorTotal.' baris dilewati' : 'Belum ada yang bisa diimport' }}</div>
                <ul class="mt-1 text-[13px] text-rose-700 space-y-0.5 max-h-40 overflow-y-auto">
                    @foreach($errors_list as $e)
                        <li>Baris {{ $e['row'] }}: {{ $e['message'] }}</li>
                    @endforeach
                    @if($errorTotal > count($errors_list))<li>… dan {{ number_format($errorTotal - count($errors_list), 0, ',', '.') }} baris lain</li>@endif
                </ul>
            </section>
        @endif

        @if($notices)
            <section class="rounded-2xl bg-amber-50 border border-amber-200 p-4">
                <div class="font-semibold text-[14px] text-amber-800">{{ $noticeTotal }} angka dibulatkan</div>
                <ul class="mt-1 text-[13px] text-amber-800 space-y-0.5 max-h-40 overflow-y-auto">
                    @foreach($notices as $n)<li>{{ $n }}</li>@endforeach
                </ul>
            </section>
        @endif

        @if($rows)
            <section class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
                <div class="px-4 py-3 border-b border-line flex items-center justify-between gap-3">
                    <div><div class="font-semibold text-[15px]">{{ number_format($rowTotal, 0, ',', '.') }} {{ mb_strtolower($term) }} siap diimport</div><div class="text-[12.5px] text-forest-900/60">Cek dulu harga dan stoknya.{{ $rowTotal > count($rows) ? ' Ditampilkan '.count($rows).' baris pertama.' : '' }}</div></div>
                    <button type="button" wire:click="reset_form" class="tap h-9 px-3.5 shrink-0 rounded-lg border border-forest-900/15 text-[13px] font-semibold">Ganti file</button>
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

            <button type="button" wire:click="importRows" wire:loading.attr="disabled" wire:target="importRows"
                    class="tap w-full h-12 rounded-2xl bg-forest-900 hover:bg-forest-800 text-white font-semibold">
                <span wire:loading.remove wire:target="importRows">Import {{ number_format($rowTotal, 0, ',', '.') }} {{ $term }}</span>
                <span wire:loading wire:target="importRows">Memproses…</span>
            </button>
        @else
            <button type="button" wire:click="reset_form" class="tap w-full h-12 rounded-2xl bg-forest-900 hover:bg-forest-800 text-white font-semibold">Pilih file lain</button>
        @endif
    @endif
</div>

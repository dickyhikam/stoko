<?php

use App\Models\Category;
use App\Models\Product;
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

    public $file = null;

    /** @var array<int, array<string, string|int|null>> */
    public array $rows = [];

    /** @var array<int, array{row:int, message:string}> */
    public array $errors_list = [];

    public bool $previewed = false;

    public function downloadTemplate()
    {
        $csv = "name,barcode,unit,purchase_price,selling_price,stock,min_stock,category\n";
        $csv .= "Indomie Goreng,8990010100015,pcs,2500,3500,50,10,Makanan\n";
        $csv .= "Aqua 600ml,8998009000018,pcs,2500,4000,24,12,Minuman\n";
        $csv .= "Sabun Lifebuoy,,pcs,3000,4500,18,8,Kebutuhan Rumah\n";

        return response()->streamDownload(
            fn() => print($csv),
            'template-barang-tosellba.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function updatedFile(): void
    {
        $this->rows = [];
        $this->errors_list = [];
        $this->previewed = false;

        $this->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ], [], ['file' => 'File CSV']);

        $this->parseFile();
        $this->previewed = true;
    }

    public function parseFile(): void
    {
        $handle = fopen($this->file->getRealPath(), 'r');
        if (! $handle) return;

        $header = fgetcsv($handle);
        if (! $header) { fclose($handle); return; }

        // Normalize header (lowercase, trim)
        $header = array_map(fn($h) => strtolower(trim((string) $h)), $header);
        $required = ['name', 'unit', 'purchase_price', 'selling_price', 'stock'];

        foreach ($required as $col) {
            if (! in_array($col, $header, true)) {
                $this->errors_list[] = ['row' => 0, 'message' => "Kolom '$col' tidak ditemukan di file."];
                fclose($handle);
                return;
            }
        }

        $rowNum = 1;
        while (($cols = fgetcsv($handle)) !== false) {
            $rowNum++;
            if (count(array_filter($cols, fn($v) => trim((string) $v) !== '')) === 0) continue;

            $assoc = [];
            foreach ($header as $i => $key) {
                $assoc[$key] = isset($cols[$i]) ? trim((string) $cols[$i]) : '';
            }

            // Validasi sederhana per baris
            if ($assoc['name'] === '') {
                $this->errors_list[] = ['row' => $rowNum, 'message' => 'Nama barang kosong'];
                continue;
            }
            if (! is_numeric($assoc['purchase_price'] ?? '') || (int) $assoc['purchase_price'] < 0) {
                $this->errors_list[] = ['row' => $rowNum, 'message' => 'Harga beli tidak valid'];
                continue;
            }
            if (! is_numeric($assoc['selling_price'] ?? '') || (int) $assoc['selling_price'] < 0) {
                $this->errors_list[] = ['row' => $rowNum, 'message' => 'Harga jual tidak valid'];
                continue;
            }
            if (! is_numeric($assoc['stock'] ?? '') || (int) $assoc['stock'] < 0) {
                $this->errors_list[] = ['row' => $rowNum, 'message' => 'Stok tidak valid'];
                continue;
            }

            $this->rows[] = [
                'row'            => $rowNum,
                'name'           => $assoc['name'],
                'barcode'        => $assoc['barcode'] ?? null,
                'unit'           => $assoc['unit'] ?: 'pcs',
                'purchase_price' => (int) $assoc['purchase_price'],
                'selling_price'  => (int) $assoc['selling_price'],
                'stock'          => (int) $assoc['stock'],
                'min_stock'      => (int) ($assoc['min_stock'] ?? 0),
                'category'       => $assoc['category'] ?? null,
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
            $this->dispatch('toast', message: 'Total barang setelah import akan melebihi batas paket ('.$limit.'). Naikkan paket atau kurangi baris.', type: 'warning');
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
                ]);
            }
        });

        $count = count($this->rows);
        $this->dispatch('toast', message: "$count barang berhasil diimport");
        $this->reset(['file', 'rows', 'errors_list', 'previewed']);
        $this->redirectRoute('products', navigate: true);
    }

    public function reset_form(): void
    {
        $this->reset(['file', 'rows', 'errors_list', 'previewed']);
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('products') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Import Barang</h1>
    </div>

    {{-- Petunjuk + Template --}}
    <div class="rounded-lg bg-info/10 border border-info/20 p-4 space-y-2">
        <div class="text-sm">
            Format kolom: <code class="text-xs">name, barcode, unit, purchase_price, selling_price, stock, min_stock, category</code>
        </div>
        <div class="text-xs text-muted">
            Hanya kolom <strong>name, unit, purchase_price, selling_price, stock</strong> yang wajib. Sisanya boleh kosong.
        </div>
        <button wire:click="downloadTemplate" type="button"
                class="tap inline-flex items-center gap-1.5 h-9 px-3 rounded-md bg-info text-white text-sm font-medium">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
            Unduh Template CSV
        </button>
    </div>

    {{-- File picker --}}
    @if(! $previewed)
        <div class="rounded-lg bg-surface border-2 border-dashed border-line p-6 text-center">
            <input type="file" wire:model="file" accept=".csv,text/csv"
                   id="csv-file"
                   class="block w-full text-sm">
            <div class="text-xs text-muted mt-2">Maks 2 MB · format CSV</div>
            @error('file') <div class="text-rose-600 text-xs font-medium mt-1 inline-block mt-2">{{ $message }}</div> @enderror
        </div>
    @endif

    {{-- Errors --}}
    @if(! empty($errors_list))
        <div class="rounded-lg bg-danger/10 border border-danger/20 p-4">
            <div class="font-semibold text-danger mb-2">{{ count($errors_list) }} baris bermasalah:</div>
            <ul class="text-xs text-danger space-y-0.5 max-h-32 overflow-y-auto">
                @foreach($errors_list as $e)
                    <li>Baris {{ $e['row'] }}: {{ $e['message'] }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Preview --}}
    @if($previewed && ! empty($rows))
        <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center justify-between">
                <div class="font-semibold">Preview ({{ count($rows) }} baris)</div>
                <button wire:click="reset_form" class="tap text-sm text-muted">Ganti file</button>
            </div>
            <div class="max-h-80 overflow-auto">
                <table class="w-full text-xs">
                    <thead class="bg-surface-soft sticky top-0">
                        <tr class="text-left text-muted">
                            <th class="px-3 py-2">Nama</th>
                            <th class="px-3 py-2">Beli</th>
                            <th class="px-3 py-2">Jual</th>
                            <th class="px-3 py-2">Stok</th>
                            <th class="px-3 py-2">Kategori</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-forest-900/5">
                        @foreach($rows as $r)
                            <tr>
                                <td class="px-3 py-2 font-medium">{{ $r['name'] }}</td>
                                <td class="px-3 py-2">{{ number_format($r['purchase_price'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2">{{ number_format($r['selling_price'], 0, ',', '.') }}</td>
                                <td class="px-3 py-2">{{ $r['stock'] }}</td>
                                <td class="px-3 py-2 text-muted">{{ $r['category'] ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <button wire:click="commit"
                class="tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                wire:loading.attr="disabled" wire:target="commit">
            <span wire:loading.remove wire:target="commit">Import {{ count($rows) }} Barang</span>
            <span wire:loading wire:target="commit">Memproses…</span>
        </button>
    @endif
</div>

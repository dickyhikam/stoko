<?php

use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Mulai Opname')]
class extends Component
{
    public string $search = '';
    public string $note = '';

    /**
     * @var array<int, array{product_id:int,name:string,expected:int,actual:int}>
     * key by product_id (auto-set on add).
     */
    public array $items = [];

    public function addProduct(int $id): void
    {
        $p = Product::find($id);
        if (! $p) return;

        foreach ($this->items as $i => $it) {
            if ($it['product_id'] === $p->id) {
                $this->search = '';
                return; // sudah ada
            }
        }

        $this->items[] = [
            'product_id' => $p->id,
            'name'       => $p->name,
            'expected'   => (int) $p->stock,
            'actual'     => (int) $p->stock,
        ];
        $this->search = '';
    }

    public function addAll(): void
    {
        $existingIds = array_column($this->items, 'product_id');
        $products = Product::active()->orderBy('name')->get();
        foreach ($products as $p) {
            if (in_array($p->id, $existingIds, true)) continue;
            $this->items[] = [
                'product_id' => $p->id,
                'name'       => $p->name,
                'expected'   => (int) $p->stock,
                'actual'     => (int) $p->stock,
            ];
        }
        $this->dispatch('toast', message: count($products).' barang dimuat');
    }

    public function setActual(int $idx, int|string $value): void
    {
        if (! isset($this->items[$idx])) return;
        $this->items[$idx]['actual'] = max(0, (int) $value);
    }

    public function removeItem(int $idx): void
    {
        if (! isset($this->items[$idx])) return;
        array_splice($this->items, $idx, 1);
        $this->items = array_values($this->items);
    }

    public function save(string $action = 'post'): void
    {
        if (empty($this->items)) {
            $this->dispatch('toast', message: 'Belum ada item', type: 'warning');
            return;
        }

        $tenantId = TenantContext::id();
        $userId   = Auth::id();
        $status   = $action === 'post' ? 'posted' : 'draft';

        $opname = DB::transaction(function () use ($tenantId, $userId, $status) {
            $ref = 'SO-' . now()->format('Ymd') . '-' . str_pad((string) (StockOpname::where('tenant_id', $tenantId)->whereDate('created_at', today())->count() + 1), 4, '0', STR_PAD_LEFT);

            $opname = StockOpname::create([
                'reference_number' => $ref,
                'user_id'          => $userId,
                'note'             => $this->note ?: null,
                'status'           => $status,
                'posted_at'        => $status === 'posted' ? now() : null,
            ]);

            foreach ($this->items as $it) {
                $diff = (int) $it['actual'] - (int) $it['expected'];

                StockOpnameItem::create([
                    'stock_opname_id' => $opname->id,
                    'product_id'      => $it['product_id'],
                    'product_name'    => $it['name'],
                    'expected_stock'  => $it['expected'],
                    'actual_stock'    => $it['actual'],
                    'difference'      => $diff,
                ]);

                if ($status === 'posted' && $diff !== 0) {
                    $p = Product::where('id', $it['product_id'])->lockForUpdate()->first();
                    if ($p) {
                        $p->forceFill(['stock' => $it['actual']])->save();
                    }
                    StockMovement::create([
                        'product_id'   => $it['product_id'],
                        'type'         => 'adjust',
                        'quantity'     => $diff, // bisa minus
                        'note'         => 'Opname '.$opname->reference_number,
                        'reference_id' => $opname->id,
                    ]);
                }
            }

            return $opname;
        });

        $this->dispatch('toast', message: $status === 'posted' ? 'Opname disimpan & stok disesuaikan' : 'Opname disimpan sebagai draft');
        $this->redirectRoute('opname.show', ['id' => $opname->id], navigate: true);
    }

    public function with(): array
    {
        $productResults = collect();
        if (strlen($this->search) >= 1) {
            $productResults = Product::active()
                ->where(function ($q) {
                    $q->where('name', 'like', '%'.$this->search.'%')
                      ->orWhere('barcode', $this->search);
                })
                ->orderBy('name')
                ->limit(8)
                ->get();
        }

        return ['productResults' => $productResults];
    }
};
?>

<div class="space-y-4 pb-32">
    <div class="flex items-center gap-2">
        <a href="{{ route('opname') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Mulai Opname</h1>
    </div>

    <p class="text-xs text-muted">
        Cari barang lalu isi <strong>jumlah fisik</strong> yang ada di gudang. Selisih dengan sistem akan otomatis dihitung. Saat posting, stok disistem akan menyesuaikan ke jumlah fisik.
    </p>

    {{-- Search --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.200ms="search"
               placeholder="Cari / scan barang…"
               wire:keydown.enter.prevent
               class="w-full h-12 pl-11 pr-4 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        <svg class="w-5 h-5 text-muted absolute left-3.5 top-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
    </div>

    <button wire:click="addAll" type="button"
            wire:confirm="Muat semua barang aktif ke opname?"
            class="tap w-full h-10 rounded-md bg-surface-soft text-sm font-medium">
        Muat Semua Barang Aktif
    </button>

    @if(strlen($search) >= 1)
        <div class="rounded-lg bg-surface border border-line divide-y divide-line overflow-hidden">
            @forelse($productResults as $p)
                <button wire:click="addProduct({{ $p->id }})" type="button"
                        class="tap w-full text-left px-4 py-3 flex items-center justify-between">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $p->name }}</div>
                        <div class="text-xs text-muted">Stok sistem: {{ $p->stock }} {{ $p->unit }}</div>
                    </div>
                    <span class="text-primary text-sm font-medium">+ Tambah</span>
                </button>
            @empty
                <div class="px-4 py-6 text-center text-muted text-sm">Tidak ada barang cocok.</div>
            @endforelse
        </div>
    @endif

    {{-- Items --}}
    <div>
        <div class="text-xs text-muted font-medium mb-2">Daftar Opname ({{ count($items) }})</div>
        @if(count($items) === 0)
            <div class="rounded-lg bg-surface border border-line p-6 text-center text-muted text-sm">
                Belum ada item.
            </div>
        @else
            <ul class="space-y-2">
                @foreach($items as $idx => $it)
                    @php $diff = $it['actual'] - $it['expected']; @endphp
                    <li wire:key="op-{{ $it['product_id'] }}" class="rounded-lg bg-surface border border-line p-3">
                        <div class="flex items-center justify-between gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium truncate">{{ $it['name'] }}</div>
                                <div class="text-xs text-muted">Sistem: {{ $it['expected'] }}</div>
                            </div>
                            <button wire:click="removeItem({{ $idx }})" class="tap text-xs text-danger shrink-0">Hapus</button>
                        </div>
                        <div class="mt-2 grid grid-cols-2 gap-2 items-end">
                            <label class="block">
                                <span class="text-[11px] text-muted">Jumlah fisik</span>
                                <input type="number" min="0" inputmode="numeric"
                                       value="{{ $it['actual'] }}"
                                       wire:change="setActual({{ $idx }}, $event.target.value)"
                                       class="mt-0.5 block w-full h-10 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-base font-semibold">
                            </label>
                            <div class="text-right">
                                <div class="text-[11px] text-muted">Selisih</div>
                                <div class="text-base font-semibold
                                    {{ $diff > 0 ? 'text-primary' : ($diff < 0 ? 'text-danger' : 'text-muted') }}">
                                    {{ $diff > 0 ? '+' : '' }}{{ $diff }}
                                </div>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- Note --}}
    <label class="block">
        <span class="text-sm font-medium">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
        <input type="text" wire:model.blur="note" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
    </label>

    @if(count($items) > 0)
        <div class="fixed bottom-16 inset-x-0 z-20 pb-safe">
            <div class="max-w-md mx-auto px-4">
                <div class="rounded-t-xl bg-surface border border-line shadow-soft px-4 py-3 flex gap-2">
                    <button wire:click="save('draft')" type="button"
                            class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium text-sm">
                        Simpan Draft
                    </button>
                    <button wire:click="save('post')" type="button"
                            class="tap flex-[2] h-11 rounded-md bg-primary text-white font-semibold"
                            wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">Posting (Sesuaikan Stok)</span>
                        <span wire:loading wire:target="save">…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>

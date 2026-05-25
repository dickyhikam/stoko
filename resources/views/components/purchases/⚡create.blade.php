<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Tambah Pembelian')]
class extends Component
{
    public ?int $supplierId = null;
    public string $note = '';
    public string $search = '';

    /** @var array<int, array{product_id:int,name:string,price:int,qty:int}> */
    public array $items = [];

    public function addProduct(int $id): void
    {
        $p = Product::find($id);
        if (! $p) return;

        foreach ($this->items as $i => $it) {
            if ($it['product_id'] === $p->id) {
                $this->items[$i]['qty']++;
                $this->search = '';
                return;
            }
        }

        $this->items[] = [
            'product_id' => $p->id,
            'name'       => $p->name,
            'price'      => (int) $p->purchase_price,
            'qty'        => 1,
        ];
        $this->search = '';
    }

    public function updateItem(int $idx, string $field, int|string $value): void
    {
        if (! isset($this->items[$idx])) return;
        if ($field === 'qty') {
            $this->items[$idx]['qty'] = max(1, (int) $value);
        } elseif ($field === 'price') {
            $this->items[$idx]['price'] = max(0, (int) $value);
        }
    }

    public function removeItem(int $idx): void
    {
        if (! isset($this->items[$idx])) return;
        array_splice($this->items, $idx, 1);
        $this->items = array_values($this->items);
    }

    public function getTotalProperty(): int
    {
        return (int) array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $this->items));
    }

    public function save(string $action = 'post'): void
    {
        if (empty($this->items)) {
            $this->dispatch('toast', message: 'Belum ada barang', type: 'warning');
            return;
        }

        $this->validate([
            'supplierId' => ['nullable', 'exists:suppliers,id'],
            'note'       => ['nullable', 'string', 'max:200'],
        ]);

        $tenantId = TenantContext::id();
        $userId   = Auth::id();
        $status   = $action === 'post' ? 'posted' : 'draft';

        $purchase = DB::transaction(function () use ($tenantId, $userId, $status) {
            $ref = 'PO-' . now()->format('Ymd') . '-' . str_pad((string) (Purchase::where('tenant_id', $tenantId)->whereDate('created_at', today())->count() + 1), 4, '0', STR_PAD_LEFT);

            $purchase = Purchase::create([
                'reference_number' => $ref,
                'supplier_id'      => $this->supplierId,
                'user_id'          => $userId,
                'total_amount'     => $this->total,
                'note'             => $this->note ?: null,
                'status'           => $status,
                'posted_at'        => $status === 'posted' ? now() : null,
            ]);

            foreach ($this->items as $it) {
                PurchaseItem::create([
                    'purchase_id'    => $purchase->id,
                    'product_id'     => $it['product_id'],
                    'product_name'   => $it['name'],
                    'purchase_price' => $it['price'],
                    'quantity'       => $it['qty'],
                    'subtotal'       => $it['price'] * $it['qty'],
                ]);

                // Saat posted: stok bertambah + harga beli ter-update (running) + movement
                if ($status === 'posted') {
                    $p = Product::where('id', $it['product_id'])->lockForUpdate()->first();
                    if ($p) {
                        $p->increment('stock', $it['qty']);
                        // Update purchase_price agar HPP terbaru
                        $p->forceFill(['purchase_price' => $it['price']])->save();
                    }

                    StockMovement::create([
                        'product_id'   => $it['product_id'],
                        'type'         => 'in',
                        'quantity'     => $it['qty'],
                        'note'         => 'Pembelian '.$purchase->reference_number,
                        'reference_id' => $purchase->id,
                    ]);
                }
            }

            return $purchase;
        });

        $this->dispatch('toast', message: $status === 'posted' ? 'Pembelian disimpan & stok ditambah' : 'Pembelian disimpan sebagai draft');
        $this->redirectRoute('purchases.show', ['id' => $purchase->id], navigate: true);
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

        return [
            'suppliers'      => Supplier::orderBy('name')->get(),
            'productResults' => $productResults,
        ];
    }
};
?>

<div class="space-y-4 pb-32">
    <div class="flex items-center gap-2">
        <a href="{{ route('purchases') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Tambah Pembelian</h1>
    </div>

    {{-- Supplier --}}
    <label class="block">
        <span class="text-sm font-medium">Supplier <span class="text-muted text-xs font-normal">(opsional)</span></span>
        <select wire:model.live="supplierId" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
            <option value="">— Tidak ada —</option>
            @foreach($suppliers as $s)
                <option value="{{ $s->id }}">{{ $s->name }}</option>
            @endforeach
        </select>
    </label>

    {{-- Search barang --}}
    <div class="relative">
        <input type="text" wire:model.live.debounce.200ms="search"
               placeholder="Cari / scan barang…"
               wire:keydown.enter.prevent
               class="w-full h-12 pl-11 pr-4 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        <svg class="w-5 h-5 text-muted absolute left-3.5 top-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
    </div>

    @if(strlen($search) >= 1)
        <div class="rounded-lg bg-surface border border-line divide-y divide-line overflow-hidden">
            @forelse($productResults as $p)
                <button wire:click="addProduct({{ $p->id }})" type="button"
                        class="tap w-full text-left px-4 py-3 flex items-center justify-between">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $p->name }}</div>
                        <div class="text-xs text-muted">Stok kini: {{ $p->stock }} · Beli: Rp {{ number_format($p->purchase_price, 0, ',', '.') }}</div>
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
        <div class="text-xs text-muted font-medium mb-2">Daftar Beli ({{ count($items) }})</div>
        @if(count($items) === 0)
            <div class="rounded-lg bg-surface border border-line p-6 text-center text-muted text-sm">
                Belum ada barang. Cari dan tambahkan di atas.
            </div>
        @else
            <ul class="space-y-2">
                @foreach($items as $idx => $it)
                    <li wire:key="po-item-{{ $idx }}" class="rounded-lg bg-surface border border-line p-3 space-y-2">
                        <div class="flex items-center justify-between gap-3">
                            <div class="font-medium truncate">{{ $it['name'] }}</div>
                            <button wire:click="removeItem({{ $idx }})" class="tap text-xs text-danger">Hapus</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="block">
                                <span class="text-[11px] text-muted">Harga beli</span>
                                <input type="number" min="0" inputmode="numeric"
                                       value="{{ $it['price'] }}"
                                       wire:change="updateItem({{ $idx }}, 'price', $event.target.value)"
                                       class="mt-0.5 block w-full h-10 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                            </label>
                            <label class="block">
                                <span class="text-[11px] text-muted">Jumlah</span>
                                <input type="number" min="1" inputmode="numeric"
                                       value="{{ $it['qty'] }}"
                                       wire:change="updateItem({{ $idx }}, 'qty', $event.target.value)"
                                       class="mt-0.5 block w-full h-10 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                            </label>
                        </div>
                        <div class="text-right text-sm">
                            Subtotal: <span class="font-semibold">Rp {{ number_format($it['price'] * $it['qty'], 0, ',', '.') }}</span>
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

    {{-- Sticky bottom --}}
    @if(count($items) > 0)
        <div class="fixed bottom-16 inset-x-0 z-20 pb-safe">
            <div class="max-w-md mx-auto px-4">
                <div class="rounded-t-xl bg-surface border border-line shadow-soft px-4 py-3 space-y-2">
                    <div class="flex justify-between">
                        <span class="text-muted text-sm">Total</span>
                        <span class="font-semibold text-primary text-lg">Rp {{ number_format($this->total, 0, ',', '.') }}</span>
                    </div>
                    <div class="flex gap-2">
                        <button wire:click="save('draft')" type="button"
                                class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium text-sm">
                            Simpan Draft
                        </button>
                        <button wire:click="save('post')" type="button"
                                class="tap flex-[2] h-11 rounded-md bg-primary text-white font-semibold"
                                wire:loading.attr="disabled" wire:target="save">
                            <span wire:loading.remove wire:target="save">Posting (Stok +)</span>
                            <span wire:loading wire:target="save">…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

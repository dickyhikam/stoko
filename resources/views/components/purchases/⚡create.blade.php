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
            'supplierId' => ['nullable', \Illuminate\Validation\Rule::exists('suppliers', 'id')->where('tenant_id', \App\Support\TenantContext::id())],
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

@php
    $field = 'rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $card = 'rounded-[24px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)]';
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $qty = collect($items)->sum('qty');
@endphp

<div class="space-y-5 pb-36 lg:pb-0">
    <div class="flex items-center gap-3">
        <a href="{{ route('purchases') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Tambah Pembelian</h1>
            <p class="text-[13px] text-forest-900/50">Catat barang masuk dari supplier. Stok bertambah saat diposting.</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-5 items-start">
        {{-- Barang --}}
        <section class="{{ $card }} p-5">
            <div class="flex items-center gap-2.5">
                <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">1</span>
                <div>
                    <div class="font-semibold text-[15px]">Pilih barang</div>
                    <div class="text-[12px] text-forest-900/50">Cari nama atau scan barcode, lalu atur harga beli & jumlah.</div>
                </div>
            </div>

            <div class="relative mt-4">
                <x-icon name="search" class="w-[18px] h-[18px] text-forest-900/40 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="text" wire:model.live.debounce.200ms="search" placeholder="Cari / scan barang…" wire:keydown.enter.prevent
                       class="w-full h-12 pl-11 pr-4 {{ $field }}">
            </div>

            @if(strlen($search) >= 1)
                <div class="mt-2 rounded-2xl border border-forest-900/10 bg-white shadow-xl shadow-forest-900/5 divide-y divide-forest-900/5 overflow-hidden">
                    @forelse($productResults as $p)
                        <button wire:click="addProduct({{ $p->id }})" type="button" class="tap w-full text-left px-4 py-3 flex items-center justify-between gap-3 hover:bg-zest-soft/50 transition">
                            <div class="min-w-0">
                                <div class="text-[14px] font-semibold truncate">{{ $p->name }}</div>
                                <div class="text-[12px] text-forest-900/50">Stok kini {{ $p->stock }} · Beli {{ $rp($p->purchase_price) }}</div>
                            </div>
                            <span class="shrink-0 h-8 px-3 rounded-full bg-forest-900 text-white text-[12px] font-semibold flex items-center gap-1"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.6" /> Tambah</span>
                        </button>
                    @empty
                        <div class="px-4 py-6 text-center text-forest-900/50 text-sm">Tidak ada barang cocok.</div>
                    @endforelse
                </div>
            @endif

            <div class="mt-5 flex items-center justify-between">
                <span class="text-[13px] font-semibold text-forest-900/70">Daftar beli</span>
                <span class="text-[12px] font-semibold px-2 py-0.5 rounded-full bg-canvas text-forest-900/60">{{ count($items) }} barang · {{ $qty }} unit</span>
            </div>
            @if(count($items) === 0)
                <div class="mt-2 rounded-2xl border border-dashed border-forest-900/15 p-8 text-center">
                    <div class="mx-auto w-12 h-12 rounded-2xl bg-canvas text-forest-900/50 flex items-center justify-center"><x-icon name="package" class="w-5 h-5" /></div>
                    <div class="mt-2 text-[13px] font-semibold">Belum ada barang</div>
                    <div class="text-[12px] text-forest-900/50">Cari dan tambahkan di atas.</div>
                </div>
            @else
                <ul class="mt-2 space-y-2">
                    @foreach($items as $idx => $it)
                        <li wire:key="po-item-{{ $idx }}" class="rounded-2xl bg-canvas/60 border border-forest-900/5 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-8 h-8 shrink-0 rounded-lg bg-white font-bold text-[12px] flex items-center justify-center">{{ mb_strtoupper(mb_substr($it['name'], 0, 1)) }}</span>
                                    <span class="text-[14px] font-semibold truncate">{{ $it['name'] }}</span>
                                </div>
                                <button wire:click="removeItem({{ $idx }})" type="button" class="tap w-8 h-8 rounded-lg text-forest-900/40 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                            <div class="mt-2.5 grid grid-cols-[1fr_1fr_auto] gap-2 items-end">
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/50">Harga beli</span>
                                    <input type="number" min="0" inputmode="numeric" value="{{ $it['price'] }}"
                                           wire:change="updateItem({{ $idx }}, 'price', $event.target.value)" class="mt-1 block w-full h-10 {{ $field }}">
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/50">Jumlah</span>
                                    <input type="number" min="1" inputmode="numeric" value="{{ $it['qty'] }}"
                                           wire:change="updateItem({{ $idx }}, 'qty', $event.target.value)" class="mt-1 block w-full h-10 {{ $field }}">
                                </label>
                                <div class="h-10 flex flex-col justify-center text-right pl-2">
                                    <span class="text-[10px] text-forest-900/45">Subtotal</span>
                                    <span class="text-[13px] font-bold tabular-nums">{{ $rp($it['price'] * $it['qty']) }}</span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- Detail & ringkasan --}}
        <aside class="space-y-4 lg:sticky lg:top-[136px]">
            <section class="{{ $card }} p-5 space-y-4">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">2</span>
                    <div class="font-semibold text-[15px]">Detail pembelian</div>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Supplier <span class="text-forest-900/40 text-xs font-normal">(opsional)</span></span>
                    <x-ui.select wire:model.live="supplierId" placeholder="Tanpa supplier" wrapper="mt-1.5"
                                 :options="[null => 'Tanpa supplier'] + $suppliers->pluck('name', 'id')->all()" />
                </label>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="text-forest-900/40 text-xs font-normal">(opsional)</span></span>
                    <textarea wire:model.blur="note" rows="2" placeholder="mis. no. nota supplier" class="mt-1.5 block w-full resize-none {{ $field }}"></textarea>
                </label>
            </section>

            <section class="hidden lg:block rounded-[24px] bg-forest-900 text-white p-5 relative overflow-hidden">
                <div class="pointer-events-none absolute -top-16 -right-12 w-44 h-44 rounded-full bg-zest/20 blur-2xl"></div>
                <div class="relative text-[12px] text-white/60">Total pembelian</div>
                <div class="relative mt-1 text-[28px] font-extrabold tracking-tight tabular-nums">{{ $rp($this->total) }}</div>
                <div class="relative text-[12px] text-white/50">{{ count($items) }} barang · {{ $qty }} unit</div>
                <div class="relative mt-4 grid gap-2">
                    <button wire:click="save('post')" type="button" @disabled(count($items) === 0) wire:loading.attr="disabled" wire:target="save"
                            class="tap h-11 rounded-xl bg-zest text-forest-900 font-bold text-[14px] disabled:opacity-40">Posting (stok bertambah)</button>
                    <button wire:click="save('draft')" type="button" @disabled(count($items) === 0)
                            class="tap h-11 rounded-xl bg-white/10 hover:bg-white/15 font-semibold text-[13px] disabled:opacity-40">Simpan draft</button>
                </div>
            </section>
        </aside>
    </div>

    {{-- HP: ringkasan menempel di atas bottom nav --}}
    @if(count($items) > 0)
        <div class="lg:hidden fixed bottom-[88px] inset-x-0 z-20 px-3">
            <div class="max-w-md mx-auto rounded-[22px] bg-forest-900 text-white shadow-2xl shadow-forest-900/30 p-3 flex items-center gap-3">
                <div class="flex-1 min-w-0 pl-1">
                    <div class="text-[11px] text-white/55">{{ count($items) }} barang</div>
                    <div class="text-[17px] font-extrabold tabular-nums">{{ $rp($this->total) }}</div>
                </div>
                <button wire:click="save('draft')" type="button" class="tap h-11 px-3 rounded-xl bg-white/10 text-[12px] font-semibold">Draft</button>
                <button wire:click="save('post')" type="button" wire:loading.attr="disabled" wire:target="save"
                        class="tap h-11 px-4 rounded-xl bg-zest text-forest-900 text-[13px] font-bold">
                    <span wire:loading.remove wire:target="save">Posting</span><span wire:loading wire:target="save">…</span>
                </button>
            </div>
        </div>
    @endif
</div>

<?php

use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Services\SaleService;
use App\Services\StockDocumentService;
use App\Support\Limits;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    /**
     * Terkunci: diubah hanya lewat addProduct/updateItem/removeItem, yang membatasi angkanya.
     *
     * @var array<int, array{product_id:int,name:string,price:int,qty:int}>
     */
    #[Locked]
    public array $items = [];

    /** Draft yang sedang diubah; null = dokumen baru. */
    #[Locked]
    public ?int $editingId = null;

    public function mount(?int $id = null): void
    {
        if (! $id) {
            return;
        }
        $doc = Purchase::with('items')->findOrFail($id);
        abort_unless($doc->status === 'draft', 404);
        $this->editingId = $doc->id;
        $this->note = (string) $doc->note;
        $this->supplierId = $doc->supplier_id;
        $this->items = $doc->items->whereNotNull('product_id')->map(fn ($it) => [
            'product_id' => $it->product_id, 'name' => $it->product_name, 'price' => (int) $it->purchase_price, 'qty' => (int) $it->quantity,
        ])->values()->all();
    }

    /** Enter setelah scan: barcode yang persis cocok, atau satu-satunya hasil, langsung masuk daftar. */
    public function addFirst(): void
    {
        $q = trim($this->search);
        if ($q === '') {
            return;
        }
        $hit = Product::where('barcode', $q)->first();
        if (! $hit) {
            $found = $this->results();
            $hit = $found->count() === 1 ? $found->first() : null;
        }
        $hit ? $this->addProduct($hit->id) : $this->dispatch('toast', message: 'Pilih barangnya dari daftar', type: 'warning');
    }

    /** Barang nonaktif ikut dicari (paling bawah): stoknya tetap bisa datang atau dihitung. */
    private function results()
    {
        $q = trim($this->search);

        return $q === '' ? collect() : Product::where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('barcode', $q))
            ->orderByDesc('is_active')->orderBy('name')->limit(8)->get();
    }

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
        $value = preg_replace('/\D/', '', (string) $value);   // "15.000" = lima belas ribu, bukan 15
        if ($field === 'qty') {
            $this->items[$idx]['qty'] = min(Limits::PURCHASE_QTY, max(1, (int) $value));
        } elseif ($field === 'price') {
            $this->items[$idx]['price'] = min(Limits::PRICE, (int) $value);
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

    public function save(StockDocumentService $docs, string $action = 'post'): void
    {
        if (empty($this->items)) {
            $this->dispatch('toast', message: 'Belum ada barang', type: 'warning');
            return;
        }

        $this->validate([
            'supplierId' => ['nullable', \Illuminate\Validation\Rule::exists('suppliers', 'id')->where('tenant_id', \App\Support\TenantContext::id())],
            'note'       => ['nullable', 'string', 'max:200'],
        ]);
        if ($this->total > SaleService::MAX_AMOUNT) {
            $this->dispatch('toast', message: 'Total pembelian terlalu besar. Cek harga dan jumlahnya.', type: 'warning');
            return;
        }

        $purchase = DB::transaction(function () use ($docs) {
            $data = ['supplier_id' => $this->supplierId, 'total_amount' => $this->total, 'note' => $this->note ?: null];
            if ($this->editingId) {
                $purchase = Purchase::whereKey($this->editingId)->lockForUpdate()->first();
                if ($purchase?->status !== 'draft') {
                    return null;
                }
                $purchase->update($data);
                $purchase->items()->delete();
            } else {
                $purchase = Purchase::create($data + ['reference_number' => $docs->nextNumber(Purchase::class, 'PO'), 'user_id' => Auth::id(), 'status' => 'draft']);
            }
            foreach ($this->items as $it) {
                $purchase->items()->create([
                    'product_id'     => $it['product_id'],
                    'product_name'   => $it['name'],
                    'purchase_price' => $it['price'],
                    'quantity'       => $it['qty'],
                    'subtotal'       => $it['price'] * $it['qty'],
                ]);
            }

            return $purchase;
        });
        if (! $purchase) {
            $this->dispatch('toast', message: 'Pembelian ini sudah tidak berstatus draft', type: 'warning');
            return;
        }
        if ($action === 'post') {
            $docs->postPurchase($purchase);
        }

        $this->dispatch('toast', message: $action === 'post' ? 'Pembelian disimpan & stok ditambah' : 'Pembelian disimpan sebagai draft');
        $this->redirectRoute('purchases.show', ['id' => $purchase->id], navigate: true);
    }

    public function with(): array
    {
        return [
            'suppliers'      => Supplier::withTrashed()->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $this->supplierId))->orderBy('name')->get(),
            'productResults' => $this->results(),
        ];
    }
};
?>

@php
    $field = 'rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $card = 'rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)]';
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $qty = collect($items)->sum('qty');
@endphp

<div class="space-y-5 pb-36 lg:pb-0">
    <div class="flex items-center gap-3">
        <a href="{{ route('purchases') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">{{ $editingId ? 'Ubah Draft Pembelian' : 'Tambah Pembelian' }}</h1>
            <p class="text-[13px] text-forest-900/50">Catat barang masuk dari supplier. Stok bertambah saat diposting.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_320px] gap-5 items-start">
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
                <input aria-label="Cari atau scan barang" type="text" wire:model.live.debounce.200ms="search" placeholder="Cari / scan barang…" wire:keydown.enter.prevent="addFirst"
                       class="w-full h-12 pl-11 pr-4 {{ $field }}">
            </div>

            @if(strlen($search) >= 1)
                <div class="mt-2 rounded-2xl border border-forest-900/10 bg-white shadow-xl divide-y divide-forest-900/5 overflow-hidden">
                    @forelse($productResults as $p)
                        <button wire:click="addProduct({{ $p->id }})" type="button" class="tap w-full text-left px-4 py-3 flex items-center justify-between gap-3 hover:bg-zest-soft/50 transition">
                            <div class="min-w-0">
                                <div class="text-[14px] font-semibold truncate">{{ $p->name }}@unless($p->is_active)<span class="ml-1.5 text-[11px] font-medium text-forest-900/50">Nonaktif</span>@endunless</div>
                                <div class="text-[12px] text-forest-900/50">Stok kini {{ $p->stock }} · Beli {{ $rp($p->purchase_price) }}</div>
                            </div>
                            <span class="shrink-0 h-8 px-3 rounded-lg bg-forest-900 text-white text-[12px] font-semibold flex items-center gap-1"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.6" /> Tambah</span>
                        </button>
                    @empty
                        <div class="px-4 py-6 text-center text-forest-900/50 text-sm">Tidak ada barang cocok.</div>
                    @endforelse
                </div>
            @endif

            <div class="mt-5 flex items-center justify-between">
                <span class="text-[13px] font-semibold text-forest-900/70">Daftar beli</span>
                <span class="text-[12px] font-semibold px-2 py-0.5 rounded-lg bg-canvas text-forest-900/60">{{ count($items) }} barang · {{ number_format($qty, 0, ',', '.') }} unit</span>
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
                        <li wire:key="po-item-{{ $it['product_id'] }}" class="rounded-2xl bg-canvas/60 border border-forest-900/5 p-3">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <span class="w-8 h-8 shrink-0 rounded-lg bg-white font-bold text-[12px] flex items-center justify-center">{{ mb_strtoupper(mb_substr($it['name'], 0, 1)) }}</span>
                                    <span class="text-[14px] font-semibold truncate">{{ $it['name'] }}</span>
                                </div>
                                <button wire:click="removeItem({{ $idx }})" type="button" class="tap w-8 h-8 rounded-lg text-forest-900/40 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                            <div class="mt-2.5 grid grid-cols-[3fr_2fr] sm:grid-cols-[1fr_1fr_auto] gap-2 items-end">
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/50">Harga beli</span>
                                    <x-ui.int-input :value="$it['price']"
                                           wire:change="updateItem({{ $idx }}, 'price', $event.target.value)" class="mt-1 block w-full h-10 {{ $field }}" />
                                </label>
                                <label class="block">
                                    <span class="text-[11px] font-semibold text-forest-900/50">Jumlah</span>
                                    <x-ui.int-input :value="$it['qty']" :min="1" :max="Limits::PURCHASE_QTY"
                                           wire:change="updateItem({{ $idx }}, 'qty', $event.target.value)" class="mt-1 block w-full h-10 {{ $field }}" />
                                </label>
                                <div class="col-span-2 sm:col-span-1 sm:h-10 flex sm:flex-col items-baseline sm:items-end justify-between sm:justify-center sm:pl-2">
                                    <span class="text-[11px] sm:text-[10px] text-forest-900/50">Subtotal</span>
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
                                 :options="[null => 'Tanpa supplier'] + $suppliers->mapWithKeys(fn ($s) => [$s->id => $s->name.($s->trashed() ? ' (sudah dihapus)' : '')])->all()" />
                </label>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="text-forest-900/40 text-xs font-normal">(opsional)</span></span>
                    <textarea wire:model.blur="note" rows="2" maxlength="200" placeholder="mis. no. nota supplier" class="mt-1.5 block w-full resize-none {{ $field }}"></textarea>
                </label>
            </section>

            <section class="hidden lg:block rounded-2xl bg-forest-900 text-white p-5 relative overflow-hidden">
                <div class="relative text-[12px] text-white/60">Total pembelian</div>
                <div class="relative mt-1 text-[28px] font-extrabold tracking-tight tabular-nums">{{ $rp($this->total) }}</div>
                <div class="relative text-[12px] text-white/50">{{ count($items) }} barang · {{ $qty }} unit</div>
                <div class="relative mt-4 grid gap-2">
                    <button wire:click="save('post')" wire:confirm="Posting pembelian ini? Stok langsung bertambah." type="button" @disabled(count($items) === 0) wire:loading.attr="disabled" wire:target="save"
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
            <div class="max-w-md mx-auto rounded-2xl bg-forest-900 text-white shadow-2xl p-3 flex items-center gap-3">
                <div class="flex-1 min-w-0 pl-1">
                    <div class="text-[11px] text-white/55">{{ count($items) }} barang</div>
                    <div class="text-[17px] font-extrabold tabular-nums">{{ $rp($this->total) }}</div>
                </div>
                <button wire:click="save('draft')" type="button" class="tap h-11 px-3 rounded-xl bg-white/10 text-[12px] font-semibold">Draft</button>
                <button wire:click="save('post')" wire:confirm="Posting pembelian ini? Stok langsung bertambah." type="button" wire:loading.attr="disabled" wire:target="save"
                        class="tap h-11 px-4 rounded-xl bg-zest text-forest-900 text-[13px] font-bold">
                    <span wire:loading.remove wire:target="save">Posting</span><span wire:loading wire:target="save">…</span>
                </button>
            </div>
        </div>
    @endif
</div>

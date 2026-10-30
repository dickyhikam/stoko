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

@php
    $field = 'rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $card = 'rounded-[24px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)]';
    $plus = collect($items)->filter(fn ($i) => $i['actual'] > $i['expected'])->count();
    $minus = collect($items)->filter(fn ($i) => $i['actual'] < $i['expected'])->count();
    $same = count($items) - $plus - $minus;
@endphp

<div class="space-y-5 pb-36 lg:pb-0">
    <div class="flex items-center gap-3">
        <a href="{{ route('opname') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Mulai Opname</h1>
            <p class="text-[13px] text-forest-900/50">Isi <b class="text-forest-900">jumlah fisik</b> di gudang. Saat diposting, stok sistem disesuaikan ke jumlah fisik.</p>
        </div>
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-5 items-start">
        <section class="{{ $card }} p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">1</span>
                    <div>
                        <div class="font-semibold text-[15px]">Hitung barang</div>
                        <div class="text-[12px] text-forest-900/50">Cari satu per satu, atau muat semua barang aktif.</div>
                    </div>
                </div>
                <button wire:click="addAll" type="button" wire:confirm="Muat semua barang aktif ke opname?"
                        class="tap h-9 px-3.5 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-[12px] font-semibold inline-flex items-center gap-1.5">
                    <x-icon name="layers" class="w-4 h-4" /> Muat semua
                </button>
            </div>

            <div class="relative mt-4">
                <x-icon name="search" class="w-[18px] h-[18px] text-forest-900/40 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="text" wire:model.live.debounce.200ms="search" placeholder="Cari / scan barang…" wire:keydown.enter.prevent class="w-full h-12 pl-11 pr-4 {{ $field }}">
            </div>

            @if(strlen($search) >= 1)
                <div class="mt-2 rounded-2xl border border-forest-900/10 bg-white shadow-xl shadow-forest-900/5 divide-y divide-forest-900/5 overflow-hidden">
                    @forelse($productResults as $p)
                        <button wire:click="addProduct({{ $p->id }})" type="button" class="tap w-full text-left px-4 py-3 flex items-center justify-between gap-3 hover:bg-zest-soft/50 transition">
                            <div class="min-w-0">
                                <div class="text-[14px] font-semibold truncate">{{ $p->name }}</div>
                                <div class="text-[12px] text-forest-900/50">Stok sistem {{ $p->stock }} {{ $p->unit }}</div>
                            </div>
                            <span class="shrink-0 h-8 px-3 rounded-full bg-forest-900 text-white text-[12px] font-semibold flex items-center gap-1"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.6" /> Tambah</span>
                        </button>
                    @empty
                        <div class="px-4 py-6 text-center text-forest-900/50 text-sm">Tidak ada barang cocok.</div>
                    @endforelse
                </div>
            @endif

            <div class="mt-5 flex items-center justify-between">
                <span class="text-[13px] font-semibold text-forest-900/70">Daftar opname</span>
                <span class="text-[12px] font-semibold px-2 py-0.5 rounded-full bg-canvas text-forest-900/60">{{ count($items) }} barang</span>
            </div>
            @if(count($items) === 0)
                <div class="mt-2 rounded-2xl border border-dashed border-forest-900/15 p-8 text-center">
                    <div class="mx-auto w-12 h-12 rounded-2xl bg-canvas text-forest-900/50 flex items-center justify-center"><x-icon name="clipboard" class="w-5 h-5" /></div>
                    <div class="mt-2 text-[13px] font-semibold">Belum ada barang</div>
                    <div class="text-[12px] text-forest-900/50">Cari barang atau tekan "Muat semua".</div>
                </div>
            @else
                <ul class="mt-2 space-y-2">
                    @foreach($items as $idx => $it)
                        @php $diff = $it['actual'] - $it['expected']; @endphp
                        <li wire:key="op-{{ $it['product_id'] }}" class="rounded-2xl bg-canvas/60 border border-forest-900/5 p-3">
                            <div class="flex items-center gap-3">
                                <span class="w-8 h-8 shrink-0 rounded-lg bg-white font-bold text-[12px] flex items-center justify-center">{{ mb_strtoupper(mb_substr($it['name'], 0, 1)) }}</span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[14px] font-semibold truncate">{{ $it['name'] }}</div>
                                    <div class="text-[12px] text-forest-900/50">Sistem: {{ $it['expected'] }}</div>
                                </div>
                                <label class="w-24 shrink-0">
                                    <span class="sr-only">Jumlah fisik {{ $it['name'] }}</span>
                                    <input type="number" min="0" inputmode="numeric" value="{{ $it['actual'] }}" aria-label="Jumlah fisik"
                                           wire:change="setActual({{ $idx }}, $event.target.value)" class="block w-full h-10 text-center text-[15px] font-bold {{ $field }}">
                                </label>
                                <span class="w-14 shrink-0 text-center text-[13px] font-bold rounded-lg py-1
                                    {{ $diff > 0 ? 'bg-emerald-50 text-emerald-700' : ($diff < 0 ? 'bg-rose-50 text-rose-600' : 'bg-white text-forest-900/40') }}">
                                    {{ $diff > 0 ? '+' : '' }}{{ $diff }}
                                </span>
                                <button wire:click="removeItem({{ $idx }})" type="button" class="tap w-8 h-8 shrink-0 rounded-lg text-forest-900/40 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <aside class="space-y-4 lg:sticky lg:top-[136px]">
            <section class="{{ $card }} p-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">2</span>
                    <div class="font-semibold text-[15px]">Catatan</div>
                </div>
                <textarea wire:model.blur="note" rows="2" placeholder="mis. opname akhir bulan, gudang belakang" class="mt-3 block w-full resize-none {{ $field }}"></textarea>
            </section>

            <section class="hidden lg:block rounded-[24px] bg-forest-900 text-white p-5 relative overflow-hidden">
                <div class="pointer-events-none absolute -top-16 -right-12 w-44 h-44 rounded-full bg-zest/20 blur-2xl"></div>
                <div class="relative text-[12px] text-white/60">Ringkasan selisih</div>
                <div class="relative mt-3 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold text-zest">{{ $plus }}</div><div class="text-[10px] text-white/50">Lebih</div></div>
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold text-rose-300">{{ $minus }}</div><div class="text-[10px] text-white/50">Kurang</div></div>
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold">{{ $same }}</div><div class="text-[10px] text-white/50">Sama</div></div>
                </div>
                <div class="relative mt-4 grid gap-2">
                    <button wire:click="save('post')" type="button" @disabled(count($items) === 0) wire:loading.attr="disabled" wire:target="save"
                            class="tap h-11 rounded-xl bg-zest text-forest-900 font-bold text-[14px] disabled:opacity-40">Posting (sesuaikan stok)</button>
                    <button wire:click="save('draft')" type="button" @disabled(count($items) === 0)
                            class="tap h-11 rounded-xl bg-white/10 hover:bg-white/15 font-semibold text-[13px] disabled:opacity-40">Simpan draft</button>
                </div>
            </section>
        </aside>
    </div>

    @if(count($items) > 0)
        <div class="lg:hidden fixed bottom-[88px] inset-x-0 z-20 px-3">
            <div class="max-w-md mx-auto rounded-[22px] bg-forest-900 text-white shadow-2xl shadow-forest-900/30 p-3 flex items-center gap-3">
                <div class="flex-1 min-w-0 pl-1 text-[12px]">
                    <div class="text-white/55">{{ count($items) }} barang</div>
                    <div class="font-semibold"><span class="text-zest">+{{ $plus }}</span> · <span class="text-rose-300">−{{ $minus }}</span></div>
                </div>
                <button wire:click="save('draft')" type="button" class="tap h-11 px-3 rounded-xl bg-white/10 text-[12px] font-semibold">Draft</button>
                <button wire:click="save('post')" type="button" wire:loading.attr="disabled" wire:target="save" class="tap h-11 px-4 rounded-xl bg-zest text-forest-900 text-[13px] font-bold">
                    <span wire:loading.remove wire:target="save">Posting</span><span wire:loading wire:target="save">…</span>
                </button>
            </div>
        </div>
    @endif
</div>

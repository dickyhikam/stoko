<?php

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Jual')]
class extends Component
{
    public string $search = '';
    /** @var array<int, array{product_id:int, name:string, price:int, purchase:int, qty:int, stock:int}> */
    public array $cart = [];
    public int $paid = 0;
    public int $discount = 0;
    public string $discountNote = '';

    // Pelanggan / hutang
    public ?int $customerId = null;
    public bool $payAsDebt = false;
    public bool $showCustomerPicker = false;
    public string $customerSearch = '';

    // Success state
    public bool $showSuccess = false;
    public ?array $lastSale = null;

    public function selectCustomer(int $id): void
    {
        $c = Customer::find($id);
        if ($c) {
            $this->customerId = $c->id;
            $this->showCustomerPicker = false;
            $this->customerSearch = '';
        }
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
        $this->payAsDebt = false;
    }

    public function togglePayAsDebt(): void
    {
        if (! $this->canDebt()) {
            $this->dispatch('toast', message: 'Fitur hutang tersedia di paket Pro', type: 'warning');
            return;
        }
        if (! $this->customerId) {
            $this->showCustomerPicker = true;
            return;
        }
        $this->payAsDebt = ! $this->payAsDebt;
        if ($this->payAsDebt) {
            $this->paid = 0; // hutang penuh secara default
        }
    }

    public function canDebt(): bool
    {
        $tenant = TenantContext::current();
        return $tenant && PlanLimits::can($tenant, 'customer_debt');
    }

    /**
     * Coba tambahkan barang via barcode (atau nama exact). Dipanggil saat Enter di search.
     * Scanner hardware ngetik cepat lalu Enter — flow ini menangkapnya 1 klik.
     */
    public function addByBarcodeOrSearch(): void
    {
        $q = trim($this->search);
        if ($q === '') return;

        // 1. Exact barcode match
        $p = Product::active()->where('barcode', $q)->first();
        // 2. Fallback: exact name (case-insensitive)
        $p ??= Product::active()->whereRaw('LOWER(name) = ?', [strtolower($q)])->first();
        // 3. Fallback: hasil pertama dari pencarian
        $p ??= Product::active()->where('name', 'like', '%'.$q.'%')->orderBy('name')->first();

        if (! $p) {
            $this->dispatch('toast', message: 'Barang tidak ditemukan: '.$q, type: 'warning');
            return;
        }

        $this->addToCart($p->id);
    }

    public function addToCart(int $productId): void
    {
        $p = Product::find($productId);
        if (! $p) return;

        if ($p->stock <= 0) {
            $this->dispatch('toast', message: 'Stok '.$p->name.' habis', type: 'warning');
            return;
        }

        foreach ($this->cart as $i => $row) {
            if ($row['product_id'] === $p->id) {
                if ($row['qty'] + 1 > $p->stock) {
                    $this->dispatch('toast', message: 'Stok '.$p->name.' tidak cukup', type: 'warning');
                    return;
                }
                $this->cart[$i]['qty']++;
                $this->search = '';
                return;
            }
        }

        $this->cart[] = [
            'product_id' => $p->id,
            'name'       => $p->name,
            'price'      => (int) $p->selling_price,
            'purchase'   => (int) $p->purchase_price,
            'qty'        => 1,
            'stock'      => (int) $p->stock,
        ];
        $this->search = '';
    }

    public function inc(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        if ($this->cart[$idx]['qty'] + 1 > $this->cart[$idx]['stock']) {
            $this->dispatch('toast', message: 'Stok tidak cukup', type: 'warning');
            return;
        }
        $this->cart[$idx]['qty']++;
    }

    public function dec(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        $this->cart[$idx]['qty']--;
        if ($this->cart[$idx]['qty'] <= 0) {
            array_splice($this->cart, $idx, 1);
            $this->cart = array_values($this->cart);
        }
    }

    public function remove(int $idx): void
    {
        if (! isset($this->cart[$idx])) return;
        array_splice($this->cart, $idx, 1);
        $this->cart = array_values($this->cart);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->paid = 0;
        $this->discount = 0;
        $this->discountNote = '';
        $this->customerId = null;
        $this->payAsDebt = false;
    }

    /** Sisa hutang bila bayar < total dan ada pelanggan. */
    public function getDebtAmountProperty(): int
    {
        if (! $this->customerId || ! $this->canDebt()) return 0;
        if (! $this->payAsDebt && $this->paid >= $this->total) return 0;
        return (int) max(0, $this->total - $this->paid);
    }

    /** Subtotal sebelum diskon. */
    public function getSubtotalProperty(): int
    {
        $sub = 0;
        foreach ($this->cart as $r) {
            $sub += $r['price'] * $r['qty'];
        }
        return (int) $sub;
    }

    /** Diskon final — dibatasi ≤ subtotal. */
    public function getEffectiveDiscountProperty(): int
    {
        if (! $this->canDiscount()) return 0;
        return (int) max(0, min($this->discount, $this->subtotal));
    }

    /** Total setelah diskon. */
    public function getTotalProperty(): int
    {
        return (int) max(0, $this->subtotal - $this->effectiveDiscount);
    }

    public function getChangeProperty(): int
    {
        return max(0, $this->paid - $this->total);
    }

    public function canDiscount(): bool
    {
        $tenant = TenantContext::current();
        return $tenant && PlanLimits::can($tenant, 'discount');
    }

    public function save(): void
    {
        if (empty($this->cart)) {
            $this->dispatch('toast', message: 'Keranjang masih kosong', type: 'warning');
            return;
        }

        // Validasi: kalau bayar < total, harus dengan pelanggan + fitur hutang aktif
        $hasDebt = $this->debtAmount > 0;
        if ($hasDebt && (! $this->customerId || ! $this->canDebt())) {
            $this->dispatch('toast', message: 'Bayar belum cukup. Pilih pelanggan untuk dijadikan hutang.', type: 'warning');
            return;
        }
        if (! $hasDebt && $this->paid < $this->total) {
            $this->dispatch('toast', message: 'Bayar belum cukup', type: 'warning');
            return;
        }

        $tenantId = TenantContext::id();
        $userId   = Auth::id();
        $customerId = $this->customerId;
        $debtAmount = $this->debtAmount;
        // Saat hutang: paid hanya sebagian dari total (sisanya hutang). Saat tunai: paid bisa lebih dari total (ada kembalian).
        $paidAmount = $hasDebt ? min($this->paid, $this->total) : $this->paid;
        $changeAmount = $hasDebt ? 0 : max(0, $this->paid - $this->total);

        $sale = DB::transaction(function () use ($tenantId, $userId, $customerId, $debtAmount, $paidAmount, $changeAmount) {
            $invoice = 'INV-' . now()->format('Ymd') . '-' . str_pad((string) (Sale::where('tenant_id', $tenantId)->whereDate('created_at', today())->count() + 1), 4, '0', STR_PAD_LEFT);

            $sale = Sale::create([
                'invoice_number'  => $invoice,
                'user_id'         => $userId,
                'customer_id'     => $customerId,
                'subtotal_amount' => $this->subtotal,
                'discount_amount' => $this->effectiveDiscount,
                'discount_note'   => $this->effectiveDiscount > 0 ? ($this->discountNote ?: null) : null,
                'total_amount'    => $this->total,
                'paid_amount'     => $paidAmount,
                'change_amount'   => $changeAmount,
                'payment_method'  => $debtAmount > 0 ? 'hutang' : 'tunai',
                'debt_amount'     => $debtAmount,
                'is_paid_off'     => $debtAmount === 0,
            ]);

            foreach ($this->cart as $row) {
                $p = Product::where('id', $row['product_id'])->lockForUpdate()->first();
                if (! $p || $p->stock < $row['qty']) {
                    throw new \RuntimeException('Stok '.$row['name'].' tidak cukup');
                }

                SaleItem::create([
                    'sale_id'        => $sale->id,
                    'product_id'     => $p->id,
                    'product_name'   => $p->name,
                    'purchase_price' => $row['purchase'],
                    'selling_price'  => $row['price'],
                    'quantity'       => $row['qty'],
                    'subtotal'       => $row['price'] * $row['qty'],
                ]);

                $p->decrement('stock', $row['qty']);

                StockMovement::create([
                    'product_id'   => $p->id,
                    'type'         => 'out',
                    'quantity'     => $row['qty'],
                    'note'         => 'Penjualan '.$sale->invoice_number,
                    'reference_id' => $sale->id,
                ]);
            }

            return $sale;
        });

        // Update saldo hutang pelanggan kalau ada
        if ($sale->customer_id && $sale->debt_amount > 0) {
            Customer::find($sale->customer_id)?->recalculateDebtBalance();
        }

        $this->lastSale = [
            'id'      => $sale->id,
            'invoice' => $sale->invoice_number,
            'total'   => $sale->total_amount,
            'paid'    => $sale->paid_amount,
            'change'  => $sale->change_amount,
            'debt'    => $sale->debt_amount,
            'items'   => count($this->cart),
        ];
        $this->showSuccess = true;
        $this->dispatch('toast', message: $sale->debt_amount > 0 ? 'Transaksi tersimpan (hutang)' : 'Transaksi tersimpan');

        $this->cart = [];
        $this->paid = 0;
        $this->discount = 0;
        $this->discountNote = '';
        $this->customerId = null;
        $this->payAsDebt = false;
    }

    public function with(): array
    {
        $results = collect();
        if (strlen($this->search) >= 1) {
            $results = Product::active()
                ->where('name', 'like', '%'.$this->search.'%')
                ->orderBy('name')
                ->limit(8)
                ->get();
        }

        $favorites = Product::active()
            ->where('stock', '>', 0)
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get();

        // Pelanggan
        $customer = $this->customerId ? Customer::find($this->customerId) : null;
        $customerResults = collect();
        if ($this->canDebt() && $this->showCustomerPicker) {
            $cq = Customer::query()->orderBy('name')->limit(8);
            if ($this->customerSearch !== '') {
                $cq->where(function ($qq) {
                    $qq->where('name', 'like', '%'.$this->customerSearch.'%')
                       ->orWhere('phone', 'like', '%'.$this->customerSearch.'%');
                });
            }
            $customerResults = $cq->get();
        }

        return compact('results', 'favorites', 'customer', 'customerResults');
    }
};
?>

<div class="pb-40" wire:poll.keep-alive.visible="">
    <div class="flex items-center justify-between mb-3">
        <h1 class="text-[22px] font-semibold">Transaksi Penjualan</h1>
        @if(count($cart) > 0)
            <button wire:click="clearCart" class="tap text-sm text-danger font-medium">Kosongkan</button>
        @endif
    </div>

    {{-- Search / Barcode --}}
    <div class="relative">
        <input type="text"
               wire:model.live.debounce.200ms="search"
               wire:keydown.enter.prevent="addByBarcodeOrSearch"
               placeholder="Cari atau scan barcode…"
               autofocus
               autocomplete="off"
               class="w-full h-12 pl-11 pr-12 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-[16px]">
        <svg class="w-5 h-5 text-muted absolute left-3.5 top-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
        <div wire:loading wire:target="search,addByBarcodeOrSearch" class="absolute right-3 top-3.5 text-xs text-muted">…</div>
        <svg wire:loading.remove wire:target="search,addByBarcodeOrSearch"
             class="w-4 h-4 text-muted absolute right-4 top-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" title="Tekan Enter setelah scan">
            <path d="M3 5h2v14H3zM7 5h1v14H7zM10 5h2v14h-2zM14 5h1v14h-1zM17 5h2v14h-2zM21 5h0v14h0z"/>
        </svg>
    </div>

    {{-- Search results --}}
    @if(strlen($search) >= 1)
        <div class="mt-2 rounded-lg bg-surface border border-line divide-y divide-line overflow-hidden">
            @forelse($results as $p)
                <button wire:click="addToCart({{ $p->id }})"
                        class="tap w-full text-left px-4 py-3 flex items-center justify-between">
                    <div class="min-w-0">
                        <div class="font-medium truncate">{{ $p->name }}</div>
                        <div class="text-xs text-muted">Stok {{ $p->stock }} {{ $p->unit }}</div>
                    </div>
                    <div class="shrink-0 font-semibold text-primary">Rp {{ number_format($p->selling_price, 0, ',', '.') }}</div>
                </button>
            @empty
                <div class="px-4 py-6 text-center text-muted text-sm">Tidak ada barang cocok.</div>
            @endforelse
        </div>
    @else
        {{-- Quick picks --}}
        <div class="mt-3">
            <div class="text-xs text-muted font-medium mb-2">Tambah cepat</div>
            <div class="grid grid-cols-2 gap-2">
                @forelse($favorites as $p)
                    <button wire:click="addToCart({{ $p->id }})"
                            class="tap text-left rounded-lg bg-surface border border-line p-3">
                        <div class="font-medium text-[14px] line-clamp-2">{{ $p->name }}</div>
                        <div class="mt-1 text-xs text-muted">Stok {{ $p->stock }}</div>
                        <div class="mt-1 text-primary font-semibold text-[14px]">Rp {{ number_format($p->selling_price, 0, ',', '.') }}</div>
                    </button>
                @empty
                    <div class="col-span-2 rounded-lg bg-surface border border-line p-6 text-center text-muted text-sm">
                        Belum ada barang. <a href="{{ route('products') }}" class="text-primary font-medium">Tambah barang</a> dulu.
                    </div>
                @endforelse
            </div>
        </div>
    @endif

    {{-- Cart --}}
    <div class="mt-4">
        <div class="text-xs text-muted font-medium mb-2">Keranjang ({{ count($cart) }})</div>
        @if(count($cart) === 0)
            <div class="rounded-lg bg-surface border border-line p-6 text-center text-muted text-sm">
                Keranjang masih kosong. Cari atau pilih barang di atas.
            </div>
        @else
            <ul class="space-y-2">
                @foreach($cart as $idx => $row)
                    <li wire:key="cart-{{ $row['product_id'] }}"
                        class="rounded-lg bg-surface border border-line p-3 flex items-center gap-3">
                        <div class="flex-1 min-w-0">
                            <div class="font-medium truncate">{{ $row['name'] }}</div>
                            <div class="text-xs text-muted">Rp {{ number_format($row['price'], 0, ',', '.') }} × {{ $row['qty'] }} = <span class="text-ink font-medium">Rp {{ number_format($row['price'] * $row['qty'], 0, ',', '.') }}</span></div>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button wire:click="dec({{ $idx }})" class="tap w-9 h-9 rounded-md bg-surface-soft text-ink text-lg font-bold">−</button>
                            <div class="w-8 text-center font-semibold">{{ $row['qty'] }}</div>
                            <button wire:click="inc({{ $idx }})" class="tap w-9 h-9 rounded-md bg-primary text-white text-lg font-bold">+</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>

    {{-- Sticky total + pay --}}
    @if(count($cart) > 0)
        <div class="fixed bottom-16 inset-x-0 z-20 pb-safe">
            <div class="max-w-md mx-auto px-4">
                <div x-data="{open:false}"
                     class="rounded-t-xl bg-surface border border-line shadow-soft overflow-hidden">
                    <button @click="open = !open" class="w-full px-4 py-3 flex items-center justify-between">
                        <div class="text-left">
                            <div class="text-[11px] text-muted">Total Belanja</div>
                            <div class="text-[20px] font-semibold text-primary">Rp {{ number_format($this->total, 0, ',', '.') }}</div>
                        </div>
                        <div class="text-xs text-muted flex items-center gap-1">
                            <span x-text="open ? 'Tutup' : 'Bayar'"></span>
                            <svg :class="open ? 'rotate-180' : ''" class="w-4 h-4 transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </div>
                    </button>

                    <div x-show="open" x-collapse class="px-4 pb-4 border-t border-line">
                        {{-- Subtotal & diskon --}}
                        <div class="mt-3 space-y-1.5 text-sm">
                            <div class="flex justify-between">
                                <span class="text-muted">Subtotal</span>
                                <span class="font-medium">Rp {{ number_format($this->subtotal, 0, ',', '.') }}</span>
                            </div>
                            @if($this->canDiscount())
                                <label class="flex justify-between items-center gap-2">
                                    <span class="text-muted shrink-0">Diskon</span>
                                    <div class="w-36">
                                        <x-ui.rupiah-input wireModel="discount" :max="$this->subtotal" placeholder="0"
                                                           class="!h-9 !text-[14px] !text-right" />
                                    </div>
                                </label>
                                @if($this->effectiveDiscount > 0)
                                    <input type="text" wire:model.live="discountNote" placeholder="Catatan diskon (opsional)"
                                           class="w-full h-9 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-xs">
                                @endif
                            @else
                                <a href="{{ route('more.plan') }}" class="flex justify-between text-xs text-muted hover:text-primary">
                                    <span>+ Diskon</span>
                                    <span class="text-[11px]">tersedia di paket Pro</span>
                                </a>
                            @endif
                            <div class="flex justify-between pt-2 border-t border-line">
                                <span class="font-semibold">Total</span>
                                <span class="font-semibold text-primary text-base">Rp {{ number_format($this->total, 0, ',', '.') }}</span>
                            </div>
                        </div>

                        {{-- Pelanggan & hutang --}}
                        @if($this->canDebt())
                            <div class="mt-3 rounded-md bg-surface-soft p-3">
                                @if($customer)
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="text-[11px] text-muted">Pelanggan</div>
                                            <div class="font-medium truncate">{{ $customer->name }}</div>
                                        </div>
                                        <button wire:click="clearCustomer" class="tap text-xs text-danger font-medium shrink-0">Lepas</button>
                                    </div>
                                @else
                                    <button wire:click="$set('showCustomerPicker', true)"
                                            class="tap w-full text-left text-sm font-medium flex items-center justify-between">
                                        <span>+ Pilih Pelanggan</span>
                                        <span class="text-xs text-muted">opsional</span>
                                    </button>
                                @endif

                                @if($customer)
                                    <label class="flex items-center gap-2 mt-3 text-sm cursor-pointer">
                                        <input type="checkbox" wire:model.live="payAsDebt" class="rounded border-line text-primary focus:ring-primary">
                                        <span>Bayar Nanti (Hutang)</span>
                                    </label>
                                @endif
                            </div>
                        @endif

                        <div class="grid grid-cols-3 gap-2 my-3">
                            @foreach([20000, 50000, 100000] as $q)
                                <button wire:click="$set('paid', {{ max($this->total, $q) }})" class="tap h-10 rounded-md bg-surface-soft text-sm font-medium">
                                    Rp {{ number_format($q, 0, ',', '.') }}
                                </button>
                            @endforeach
                        </div>
                        <button wire:click="$set('paid', {{ $this->total }})" class="tap w-full h-10 rounded-md bg-surface-soft text-sm font-medium mb-3">
                            Uang Pas
                        </button>

                        <label class="block">
                            <span class="text-sm font-medium">Uang dibayar</span>
                            <div class="mt-1">
                                <x-ui.rupiah-input wireModel="paid" placeholder="0" />
                            </div>
                        </label>

                        @if($this->debtAmount > 0)
                            <div class="mt-3 flex items-center justify-between text-sm">
                                <span class="text-muted">Hutang</span>
                                <span class="font-semibold text-warning">Rp {{ number_format($this->debtAmount, 0, ',', '.') }}</span>
                            </div>
                        @else
                            <div class="mt-3 flex items-center justify-between text-sm">
                                <span class="text-muted">Kembalian</span>
                                <span class="font-semibold {{ $this->change > 0 ? 'text-primary' : 'text-ink' }}">Rp {{ number_format($this->change, 0, ',', '.') }}</span>
                            </div>
                        @endif

                        @php
                            $canSave = $this->paid >= $this->total || ($this->customerId && $this->canDebt() && $this->debtAmount > 0);
                            $isDebtSale = $this->debtAmount > 0;
                        @endphp

                        <button wire:click="save"
                                class="tap mt-3 w-full h-12 rounded-md {{ $isDebtSale ? 'bg-warning hover:bg-warning/90' : 'bg-primary hover:bg-primary-hover' }} text-white font-semibold text-base disabled:opacity-50"
                                wire:loading.attr="disabled" wire:target="save"
                                @if(! $canSave) disabled @endif>
                            <span wire:loading.remove wire:target="save">{{ $isDebtSale ? 'Simpan sebagai Hutang' : 'Simpan Transaksi' }}</span>
                            <span wire:loading wire:target="save">Memproses…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Customer picker modal --}}
    <div x-data x-show="$wire.showCustomerPicker" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40">
        <div x-show="$wire.showCustomerPicker"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showCustomerPicker = false"
             class="w-full sm:max-w-md bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">
            <div class="px-5 py-3 border-b border-line flex items-center justify-between">
                <div class="font-semibold">Pilih Pelanggan</div>
                <button wire:click="$set('showCustomerPicker', false)" class="tap w-8 h-8 rounded-full bg-surface-soft flex items-center justify-center">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="px-5 py-3 border-b border-line">
                <input type="text" wire:model.live.debounce.300ms="customerSearch" placeholder="Cari nama / HP…"
                       class="w-full h-10 rounded-md border-line bg-surface focus:border-primary focus:ring-primary text-sm">
            </div>
            <ul class="divide-y divide-line max-h-72 overflow-y-auto">
                @forelse($customerResults as $c)
                    <li>
                        <button wire:click="selectCustomer({{ $c->id }})"
                                class="tap w-full text-left px-5 py-3 hover:bg-surface-soft flex items-center justify-between">
                            <div class="min-w-0">
                                <div class="font-medium truncate">{{ $c->name }}</div>
                                <div class="text-xs text-muted truncate">{{ $c->phone ?: '—' }}</div>
                            </div>
                            @if($c->debt_balance > 0)
                                <div class="text-right shrink-0">
                                    <div class="text-[10px] text-muted">Hutang</div>
                                    <div class="text-xs font-semibold text-warning">Rp {{ number_format($c->debt_balance, 0, ',', '.') }}</div>
                                </div>
                            @endif
                        </button>
                    </li>
                @empty
                    <li class="px-5 py-6 text-center text-muted text-sm">
                        Tidak ada pelanggan cocok.<br>
                        <a href="{{ route('customers') }}" class="text-primary font-medium">Tambah pelanggan dulu</a>
                    </li>
                @endforelse
            </ul>
        </div>
    </div>

    {{-- Success modal --}}
    <div x-data x-show="$wire.showSuccess" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4">
        <div x-show="$wire.showSuccess"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="scale-95 opacity-0"
             x-transition:enter-end="scale-100 opacity-100"
             class="w-full max-w-sm bg-surface rounded-xl shadow-soft p-6 text-center">
            <div class="w-14 h-14 mx-auto rounded-full bg-primary/10 text-primary flex items-center justify-center mb-3">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <div class="text-lg font-semibold">Transaksi Berhasil</div>
            @if($lastSale)
                <div class="text-xs text-muted mt-1">{{ $lastSale['invoice'] }} · {{ $lastSale['items'] }} barang</div>
                <div class="mt-4 grid grid-cols-3 gap-2 text-left">
                    <div class="rounded-md bg-surface-soft p-2">
                        <div class="text-[10px] text-muted">Total</div>
                        <div class="text-sm font-semibold">Rp {{ number_format($lastSale['total'], 0, ',', '.') }}</div>
                    </div>
                    <div class="rounded-md bg-surface-soft p-2">
                        <div class="text-[10px] text-muted">Bayar</div>
                        <div class="text-sm font-semibold">Rp {{ number_format($lastSale['paid'], 0, ',', '.') }}</div>
                    </div>
                    @if(($lastSale['debt'] ?? 0) > 0)
                        <div class="rounded-md bg-warning/10 p-2">
                            <div class="text-[10px] text-warning">Hutang</div>
                            <div class="text-sm font-semibold text-warning">Rp {{ number_format($lastSale['debt'], 0, ',', '.') }}</div>
                        </div>
                    @else
                        <div class="rounded-md bg-primary/10 p-2">
                            <div class="text-[10px] text-primary">Kembali</div>
                            <div class="text-sm font-semibold text-primary">Rp {{ number_format($lastSale['change'], 0, ',', '.') }}</div>
                        </div>
                    @endif
                </div>
            @endif
            <div class="mt-5 flex gap-2">
                @if($lastSale && PlanLimits::can(TenantContext::current(), 'print_receipt'))
                    <a href="{{ route('sales.receipt', $lastSale['id']) }}" target="_blank"
                       class="tap flex-1 h-11 rounded-md bg-surface-soft text-ink font-medium flex items-center justify-center gap-1.5">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-4 h-4"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        Cetak
                    </a>
                @endif
                <button wire:click="$set('showSuccess', false)"
                        class="tap flex-1 h-11 rounded-md bg-primary text-white font-semibold">
                    Transaksi Baru
                </button>
            </div>
        </div>
    </div>
</div>

<?php

use App\Models\Sale;
use App\Services\SaleService;
use App\Services\ShiftService;
use App\Support\ReceiptText;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Detail Transaksi')]
class extends Component
{
    public Sale $sale;

    public bool $showVoid = false;
    public string $voidReason = '';
    /** Laci (ID shift) yang mengembalikan uangnya; kosong = bukan dari laci. */
    public string $refundDrawer = '';

    // Pengiriman & catatan pesanan (semua peran yang bisa membuka transaksi ini)
    public bool $editInfo = false;
    public bool $deliver = false;
    public ?string $deliveryDate = null;
    public string $deliveryTime = '09:00';
    public string $orderNote = '';

    public function mount(int $id): void
    {
        // findOrFail otomatis tenant-scoped via BelongsToTenant
        // Transaksi lama tetap bisa dibuka di semua paket: batas Paket Gratis hanya untuk layar laporan
        $this->sale = Sale::with(['items.modifiers', 'user', 'customer', 'voidedBy'])->findOrFail($id);
    }

    public function canVoid(): bool
    {
        return TenantContext::hasRole(['owner', 'admin']) && ! $this->sale->isVoid();
    }

    public function openVoid(ShiftService $shifts): void
    {
        abort_unless($this->canVoid(), 403);
        $this->reset(['voidReason', 'refundDrawer']);
        $this->resetErrorBag();
        if ($shifts->refundFor($this->sale)['source']) {
            $this->refundDrawer = (string) $shifts->suggestedDrawer(auth()->user())?->id;
        }
        $this->showVoid = true;
    }

    public function void(SaleService $service): void
    {
        abort_unless($this->canVoid(), 403);

        $this->validate(['voidReason' => ['required', 'string', 'min:3', 'max:200']], [], ['voidReason' => 'Alasan']);

        try {
            $service->void($this->sale, $this->voidReason, auth()->user(), $this->refundDrawer);
        } catch (\RuntimeException $e) {
            $this->addError('voidReason', $e->getMessage());
            return;
        }

        $this->sale = Sale::with(['items.modifiers', 'user', 'customer', 'voidedBy'])->findOrFail($this->sale->id);
        $this->reset(['showVoid', 'voidReason', 'refundDrawer']);
        $this->dispatch('toast', message: 'Transaksi dibatalkan');
    }

    public function startEditInfo(): void
    {
        $at = $this->sale->delivery_at;
        $this->deliver = (bool) $at;
        $this->deliveryDate = $at?->format('Y-m-d');
        $this->deliveryTime = $at?->format('H:i') ?? '09:00';
        $this->orderNote = (string) $this->sale->order_note;
        $this->resetErrorBag();
        $this->editInfo = true;
    }

    public function saveInfo(SaleService $service): void
    {
        $this->validate([
            'deliveryDate' => [$this->deliver ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'deliveryTime' => [$this->deliver ? 'required' : 'nullable', 'date_format:H:i'],
            'orderNote'    => ['nullable', 'string', 'max:300'],
        ], [], ['deliveryDate' => 'Tanggal kirim', 'deliveryTime' => 'Jam kirim', 'orderNote' => 'Catatan']);

        try {
            $service->updateOrderInfo($this->sale, $this->orderNote, $this->deliver ? $this->deliveryDate.' '.$this->deliveryTime : null);
        } catch (\RuntimeException $e) {
            $this->addError('deliveryDate', $e->getMessage());
            return;
        }

        $this->editInfo = false;
        $this->dispatch('toast', message: 'Pengiriman & catatan tersimpan');
    }

    public function setDelivery(SaleService $service, string $status): void
    {
        try {
            $service->setDeliveryStatus($this->sale, $status);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }
        $this->dispatch('toast', message: 'Status kirim: '.$this->sale->deliveryLabel());
    }

    public function with(): array
    {
        $profit = (int) $this->sale->items->sum(
            fn($i) => ($i->selling_price - $i->purchase_price) * $i->quantity
        ) - (int) $this->sale->discount_amount;

        // Tentukan role di komponen — jangan bergantung view-share (yang hanya di-set saat lewat middleware)
        $role = TenantContext::role();
        if (! $role) {
            /** @var User|null $u */
            $u = auth()->user();
            $t = TenantContext::current();
            $role = ($u && $t) ? $u->roleIn($t) : null;
        }

        return [
            'profit'     => $profit,
            'itemCount'  => $this->sale->items->sum('quantity'),
            'canSeeProfit' => in_array($role, ['owner', 'admin'], true),
            'repaid'     => (int) $this->sale->payments()->sum('amount'),
            'waUrl'      => ReceiptText::whatsappUrl($this->sale, TenantContext::current()),
            'groups'     => ReceiptText::groups($this->sale),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    // Kasir (dan mode kasir) kembali ke halaman jual; owner/admin ke laporan
    $backUrl = \App\Support\CashierMode::active() || ! $canSeeProfit ? route(\App\Support\CashierMode::sellRoute()) : route('reports');
    $isDebt = $sale->debt_amount > 0 && ! $sale->is_paid_off;
    [$statusLabel, $statusClass] = match (true) {
        $sale->isVoid() => ['Dibatalkan', 'bg-rose-500/15 text-rose-200 ring-1 ring-rose-300/30'],
        $sale->isOpen() => ['Belum dibayar', 'bg-amber-400/15 text-amber-200 ring-1 ring-amber-300/30'],
        $isDebt         => ['Hutang', 'bg-amber-400/15 text-amber-200 ring-1 ring-amber-300/30'],
        default         => ['Lunas', 'bg-zest text-forest-900'],
    };
@endphp

<div class="space-y-4 lg:space-y-5">
    {{-- Header --}}
    <div class="enter-fade flex max-sm:flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0 max-sm:w-full">
            <a href="{{ $backUrl }}" wire:navigate aria-label="Kembali"
               class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[20px] sm:text-[24px] font-bold tracking-[-0.02em] leading-tight truncate">Detail Transaksi</h1>
                <p class="text-[12px] text-forest-900/50 truncate">{{ $sale->invoice_number }}</p>
            </div>
        </div>
        <div class="flex items-center gap-1.5 sm:gap-2 shrink-0 max-sm:w-full">
            <a href="{{ $waUrl }}" target="_blank" rel="noopener" title="Kirim struk via WhatsApp"
               class="tap max-sm:flex-1 justify-center h-11 px-3 sm:px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-[13px] sm:text-[14px] font-semibold flex items-center gap-1.5 sm:gap-2">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" class="max-[380px]:hidden w-4 h-4 sm:w-[18px] sm:h-[18px] shrink-0"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" stroke-linejoin="round"/></svg>
                WA
            </a>
            {{-- Gambar struk, invoice, dan cetak dikunci satu fitur paket: ketiganya mengeluarkan struk yang sama --}}
            @if(PlanLimits::can(TenantContext::current(), 'print_receipt'))
            {{-- Struk gambar: menu bagikan HP (WA, dsb.); kalau tidak didukung, gambar dibuka untuk disimpan --}}
            <a href="{{ route('sales.receipt.image', $sale->id) }}" target="_blank" title="Bagikan gambar struk"
               x-data @click.prevent="shareReceiptImage($el.href, @js('struk-'.$sale->invoice_number.'.png'))"
               class="tap max-sm:flex-1 justify-center h-11 px-3 sm:px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-[13px] sm:text-[14px] font-semibold flex items-center gap-1.5 sm:gap-2">
                <x-icon name="receipt" class="max-[380px]:hidden w-4 h-4 sm:w-[18px] sm:h-[18px] shrink-0" />
                <span class="sm:hidden">Gambar</span><span class="hidden sm:inline">Bagikan gambar</span>
            </a>
            {{-- Invoice rapi untuk pelanggan: bagikan sebagai gambar / PDF atau cetak A5 --}}
            <a href="{{ route('sales.invoice', $sale->id) }}" target="_blank" title="Invoice (gambar / PDF)"
               class="tap max-sm:flex-1 justify-center h-11 px-3 sm:px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-[13px] sm:text-[14px] font-semibold flex items-center gap-1.5 sm:gap-2">
                <x-icon name="clipboard" class="max-[380px]:hidden w-4 h-4 sm:w-[18px] sm:h-[18px] shrink-0" />
                Invoice
            </a>
                <a href="{{ route('sales.receipt', $sale->id) }}" data-escpos="{{ \App\Support\ReceiptEscPos::base64($sale, \App\Support\TenantContext::current()) }}" target="_blank"
                   class="tap max-sm:flex-1 justify-center h-11 px-3 sm:px-4 rounded-lg bg-forest-900 hover:bg-forest-800 text-white transition text-[13px] sm:text-[14px] font-semibold flex items-center gap-1.5 sm:gap-2">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" class="max-[380px]:hidden w-[18px] h-[18px] text-zest"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Cetak
                </a>
            @endif
        </div>
    </div>

    @if($sale->isVoid())
        <div class="enter-fade flex items-start gap-3 rounded-2xl bg-rose-50 border border-rose-200 p-4 text-sm">
            <span class="w-8 h-8 shrink-0 rounded-full bg-rose-500 text-white flex items-center justify-center"><x-icon name="ban" class="w-4 h-4" stroke="2" /></span>
            <div>
                <div class="font-semibold text-rose-700">Transaksi dibatalkan</div>
                <div class="mt-0.5 text-forest-900">Alasan: {{ $sale->void_reason }}</div>
                <div class="mt-0.5 text-xs text-forest-900/50">
                    oleh {{ $sale->voidedBy?->name ?? '—' }} · {{ $sale->voided_at?->translatedFormat('d M Y H:i') }} · tidak dihitung di laporan
                </div>
                @if($repaid > 0)
                    <div class="mt-1 text-[13px] font-semibold text-rose-700">Cicilan hutangnya {{ $rp($repaid) }} sudah diterima. Kembalikan ke pelanggan kalau belum.</div>
                @endif
                @if($sale->refund_cash && $sale->refundShift)
                    <div class="mt-0.5 text-xs text-forest-900/50">Rp {{ number_format($sale->refund_cash, 0, ',', '.') }} dikembalikan dari laci {{ $sale->refundShift->user?->name }}</div>
                @endif
            </div>
        </div>
    @endif

    @if($sale->isOpen())
        <div class="enter-fade flex items-start gap-3 rounded-2xl bg-amber-50 border border-amber-200 p-4 text-sm">
            <span class="w-8 h-8 shrink-0 rounded-full bg-amber-400 text-forest-900 flex items-center justify-center"><x-icon name="hourglass" class="w-4 h-4" stroke="2" /></span>
            <div>
                <div class="font-semibold text-amber-800">Belum dibayar</div>
                <div class="mt-0.5 text-forest-900">
                    Tagihan ini belum dihitung di laporan.
                    @if(\App\Support\BusinessType::allows('tables'))
                        Terima pembayarannya di <a href="{{ route('fnb.tables') }}" wire:navigate class="font-semibold underline">Meja & tagihan</a>.
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Ringkasan --}}
    <section class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6 shadow-xl">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_80%_0%,#000,transparent_70%)]"></div>

        <div class="relative flex items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="text-[12px] font-medium text-white/55">Total belanja</div>
                <div class="mt-1.5 text-[34px] sm:text-[42px] font-extrabold tracking-[-0.03em] leading-none {{ $sale->isVoid() ? 'line-through decoration-2 text-white/45' : '' }}">
                    <span class="text-[15px] sm:text-[17px] font-bold text-zest align-top mr-1">Rp</span>{{ number_format($sale->total_amount, 0, ',', '.') }}
                </div>
            </div>
            <span class="shrink-0 h-8 pl-1.5 pr-3 rounded-lg text-[12px] font-bold flex items-center gap-1.5 {{ $statusClass }}">
                @if($statusLabel === 'Lunas')
                    <span class="w-5 h-5 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" class="w-3 h-3"><path class="draw-check" d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                @else
                    <span class="w-2 h-2 ml-1.5 rounded-full bg-current"></span>
                @endif
                {{ $statusLabel }}
            </span>
        </div>

        <div class="relative mt-5 flex flex-wrap gap-2 text-[12px]">
            <span class="h-8 px-3 rounded-lg bg-white/[0.08] border border-white/10 text-white/80 flex items-center gap-1.5">
                <x-icon name="calendar" class="w-3.5 h-3.5 text-zest" /> {{ $sale->created_at->translatedFormat('l, d M Y · H:i') }}
            </span>
            <span class="h-8 px-3 rounded-lg bg-white/[0.08] border border-white/10 text-white/80 flex items-center gap-1.5">
                <x-icon name="wallet" class="w-3.5 h-3.5 text-zest" /> {{ \App\Models\Sale::paymentLabel($sale->payment_method) }}
            </span>
            @if($sale->order_type || $sale->customer_label || $sale->dining_table_id)
                <span class="h-8 px-3 rounded-lg bg-white/[0.08] border border-white/10 text-white/80 flex items-center gap-1.5">
                    <x-icon name="utensils" class="w-3.5 h-3.5 text-zest" />
                    {{ $sale->orderLabel() ?? 'Pesanan' }}{{ $sale->diningTable ? ' · '.$sale->diningTable->name : '' }}{{ $sale->customer_label ? ' · '.$sale->customer_label : '' }}
                </span>
            @endif
        </div>
    </section>

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_340px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        {{-- Daftar barang, bergaya struk --}}
        <section class="enter-rise [--d:60ms] rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <div class="px-5 pt-4 pb-3 flex items-center justify-between">
                <h2 class="text-[16px] font-bold">{{ \App\Support\BusinessType::term('product') }}</h2>
                <span class="h-7 px-2.5 rounded-lg bg-canvas text-[12px] font-semibold text-forest-900/60 flex items-center">{{ $itemCount }} item · {{ $sale->items->count() }} jenis</span>
            </div>
            <ul class="px-5 divide-y divide-dashed divide-forest-900/10">
                @foreach($groups as $groupNo => $items)
                    @if($groupNo > 0)
                        <li class="pt-3 pb-1 text-[11px] font-bold uppercase tracking-wide text-amber-600">Mangkuk {{ $groupNo }}</li>
                    @endif
                    @foreach($items as $item)
                        <li class="py-3 flex items-start gap-3">
                            <span class="min-w-10 h-10 px-1.5 shrink-0 rounded-xl bg-canvas text-[13px] font-extrabold flex items-center justify-center">{{ $item->quantity }}×</span>
                            <div class="min-w-0 flex-1">
                                <div class="font-semibold text-[14px] leading-snug">{{ $item->product_name }}</div>
                                @foreach($item->modifiers as $m)
                                    <div class="text-[12px] text-forest-900/50">+ {{ $m->name }}{{ $m->quantity > 1 ? ' ×'.$m->quantity : '' }}{{ $m->price > 0 ? ' ('.$rp($m->price).')' : '' }}</div>
                                @endforeach
                                @if($item->note)
                                    <div class="text-[12px] text-amber-700 italic">“{{ $item->note }}”</div>
                                @endif
                                <div class="text-[12px] text-forest-900/45 mt-0.5">@ {{ $rp($item->selling_price) }}</div>
                            </div>
                            <div class="font-bold text-[14px] shrink-0 pt-0.5">{{ $rp($item->subtotal) }}</div>
                        </li>
                    @endforeach
                @endforeach
            </ul>
            {{-- Ringkasan bergaya potongan struk --}}
            <div class="mt-1 mx-5 rounded-t-2xl bg-canvas px-4 pt-3.5 pb-4 space-y-1.5 text-[14px]">
                @if($sale->discount_amount > 0)
                    <div class="flex justify-between">
                        <span class="text-forest-900/55">Subtotal</span>
                        <span>{{ $rp($sale->subtotal_amount ?: $sale->total_amount + $sale->discount_amount) }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-forest-900/55">Diskon{{ $sale->discount_note ? ' ('.$sale->discount_note.')' : '' }}</span>
                        <span class="text-rose-600">−{{ $rp($sale->discount_amount) }}</span>
                    </div>
                @endif
                <div class="flex items-baseline justify-between pt-1">
                    <span class="font-bold">Total</span>
                    <span class="text-[20px] font-extrabold tracking-tight">{{ $rp($sale->total_amount) }}</span>
                </div>
            </div>
            <div aria-hidden="true" class="mx-5 mb-5 h-2.5 bg-canvas [mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [mask-size:10px_10px] [mask-repeat:repeat-x] [-webkit-mask-image:linear-gradient(135deg,#000_50%,transparent_50%),linear-gradient(-135deg,#000_50%,transparent_50%)] [-webkit-mask-size:10px_10px] [-webkit-mask-repeat:repeat-x]"></div>
        </section>

        <div class="space-y-4">
            {{-- Pembayaran --}}
            <section class="enter-rise [--d:120ms] rounded-2xl bg-white border border-forest-900/5 p-5">
                <h2 class="text-[16px] font-bold">Pembayaran</h2>
                <dl class="mt-3 space-y-2.5 text-[14px]">
                    @if($sale->customer)
                        <div class="flex justify-between gap-3">
                            <dt class="text-forest-900/55">Pelanggan</dt>
                            {{-- Halaman pelanggan hanya untuk owner/admin: kasir cukup melihat namanya --}}
                            @if($canSeeProfit)
                                <dd><a href="{{ route('customers.detail', $sale->customer_id) }}" wire:navigate class="font-semibold underline decoration-zest decoration-2 underline-offset-4">{{ $sale->customer->name }}</a></dd>
                            @else
                                <dd class="font-semibold">{{ $sale->customer->name }}</dd>
                            @endif
                        </div>
                    @endif
                    <div class="flex justify-between gap-3">
                        <dt class="text-forest-900/55">Metode Bayar</dt>
                        <dd class="font-semibold">{{ \App\Models\Sale::paymentLabel($sale->payment_method) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-forest-900/55">Dibayar</dt>
                        <dd class="font-semibold">{{ $rp($sale->paid_amount) }}</dd>
                    </div>
                    @if($sale->user)
                        <div class="flex justify-between gap-3">
                            <dt class="text-forest-900/55">Kasir</dt>
                            <dd class="font-semibold">{{ $sale->user->name }}</dd>
                        </div>
                    @endif
                </dl>
                @if($sale->debt_amount > 0 && ! $sale->isVoid())
                    <div class="mt-4 flex items-center justify-between rounded-2xl bg-amber-50 px-4 py-3">
                        <span class="text-[13px] text-amber-800">Sisa Hutang</span>
                        <span class="text-[16px] font-extrabold text-amber-700">{{ $rp($sale->debt_amount) }}</span>
                    </div>
                @else
                    <div class="mt-4 flex items-center justify-between rounded-2xl {{ $sale->change_amount > 0 ? 'bg-zest-soft' : 'bg-canvas' }} px-4 py-3">
                        <span class="text-[13px] text-forest-900/65">Kembalian</span>
                        <span class="text-[16px] font-extrabold">{{ $rp($sale->change_amount) }}</span>
                    </div>
                @endif
            </section>

            {{-- Pengiriman & catatan: tampil di invoice pelanggan --}}
            @if(! $sale->isVoid() || $sale->delivery_at || $sale->order_note)
                <section class="enter-rise [--d:150ms] rounded-2xl bg-white border border-forest-900/5 p-5">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-[16px] font-bold">Pengiriman & catatan</h2>
                        @if(! $sale->isVoid() && ! $editInfo)
                            <button type="button" wire:click="startEditInfo" class="h-8 px-3 rounded-lg bg-canvas hover:bg-forest-900/[0.06] text-[12px] font-semibold transition">{{ $sale->delivery_at || $sale->order_note ? 'Ubah' : 'Isi' }}</button>
                        @endif
                    </div>

                    @if($editInfo && ! $sale->isVoid())
                        <form novalidate wire:submit="saveInfo" class="mt-3 space-y-3">
                            <label class="flex items-center justify-between gap-3 cursor-pointer">
                                <span class="text-[14px] font-semibold">Pesanan dikirim</span>
                                <span class="relative shrink-0">
                                    <input type="checkbox" wire:model="deliver" class="peer sr-only">
                                    <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                                    <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                </span>
                            </label>
                            <div x-data x-show="$wire.deliver" x-cloak class="grid grid-cols-[minmax(0,1fr)_7rem] gap-2">
                                <x-ui.date wire:model="deliveryDate" placeholder="Tanggal kirim" ariaLabel="Tanggal kirim" class="!h-11 !px-3 !text-[14px]" />
                                <input type="time" wire:model="deliveryTime" aria-label="Jam kirim" class="w-full h-11 px-2.5 rounded-xl border-forest-900/10 bg-white text-[14px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                            </div>
                            @error('deliveryDate') <span data-error="deliveryDate" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            @error('deliveryTime') <span data-error="deliveryTime" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            <label class="block">
                                <span class="text-[13px] font-semibold text-forest-900/80">Catatan pesanan</span>
                                <textarea wire:model="orderNote" rows="3" maxlength="300" placeholder="Mis. es dipisah, kirim ke lobi"
                                          class="mt-1 block w-full rounded-xl border-forest-900/10 bg-white text-[14px] focus:border-forest-900 focus:ring-4 focus:ring-zest/50"></textarea>
                            </label>
                            @error('orderNote') <span data-error="orderNote" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            <div class="flex gap-2">
                                <button type="button" wire:click="$set('editInfo', false)" class="tap flex-1 h-11 rounded-lg bg-canvas hover:bg-forest-900/[0.06] transition font-semibold text-[14px]">Batal</button>
                                <button type="submit" wire:loading.attr="disabled" wire:target="saveInfo" class="tap flex-1 h-11 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] disabled:opacity-60 transition">Simpan</button>
                            </div>
                        </form>
                    @else
                        @if($sale->delivery_at)
                            <div class="mt-3 flex items-center gap-2 text-[14px] font-semibold"><x-icon name="truck" class="w-[18px] h-[18px] text-forest-900/45" /> {{ $sale->delivery_at->translatedFormat('l, j M Y · H:i') }}</div>
                            <div class="mt-3 grid grid-cols-2 gap-1.5" role="group" aria-label="Status kirim">
                                @foreach(\App\Models\Sale::DELIVERY as $key => $label)
                                    <button type="button" wire:click="setDelivery('{{ $key }}')" wire:loading.attr="disabled" wire:target="setDelivery" @disabled($sale->isVoid()) aria-pressed="{{ $sale->delivery_status === $key ? 'true' : 'false' }}"
                                            class="h-10 rounded-xl text-[13px] font-semibold transition {{ $sale->delivery_status === $key ? 'bg-forest-900 text-zest' : 'bg-canvas text-forest-900/60 hover:text-forest-900' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        @endif
                        @if($sale->order_note)
                            <p class="mt-3 rounded-2xl bg-canvas px-4 py-3 text-[13px] whitespace-pre-line break-words">{{ $sale->order_note }}</p>
                        @endif
                        @unless($sale->delivery_at || $sale->order_note)
                            <p class="mt-1 text-[13px] text-forest-900/50">Belum ada. Kalau diisi, ikut tampil di invoice pelanggan.</p>
                        @endunless
                    @endif
                </section>
            @endif

            {{-- Estimasi untung — hanya owner/admin --}}
            {{-- Disembunyikan kalau harga modal belum diisi (umum di menu F&B) — angkanya akan sama dengan total --}}
            @if($canSeeProfit && $sale->items->sum('purchase_price') > 0)
                <section class="enter-rise [--d:180ms] rounded-2xl bg-white border border-forest-900/5 p-5 flex items-center gap-3">
                    <span class="w-11 h-11 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="trend-up" class="w-5 h-5" stroke="2" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[13px] font-semibold">Estimasi Untung</div>
                        <div class="text-[11px] text-forest-900/45">Selisih harga jual − harga beli{{ $sale->discount_amount > 0 ? ', sudah dikurangi diskon' : '' }}</div>
                    </div>
                    <div class="text-[18px] font-extrabold tracking-tight">{{ $rp(max(0, $profit)) }}</div>
                </section>
            @endif

            {{-- Batalkan (void) — owner/admin --}}
            @if($this->canVoid())
                <button type="button" wire:click="openVoid"
                        class="enter-fade [--d:200ms] tap w-full h-12 rounded-lg border border-rose-200 text-rose-600 text-[14px] font-semibold hover:bg-rose-50 transition">
                    Batalkan Transaksi
                </button>
            @endif
        </div>
    </div>

    @if($this->canVoid())
        <div x-data x-show="$wire.showVoid" x-cloak x-transition.opacity.duration.200ms
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 px-0 sm:px-4">
            <div x-show="$wire.showVoid"
                 x-transition:enter="transition ease-out-soft duration-[260ms]"
                 x-transition:enter-start="translate-y-6 opacity-0"
                 x-transition:enter-end="translate-y-0 opacity-100"
                 @click.outside="$wire.showVoid = false"
                 class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                <span class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center"><x-icon name="ban" class="w-5 h-5" stroke="2" /></span>
                <div class="mt-3 font-bold text-[18px]">Batalkan transaksi?</div>
                <p class="text-[13px] text-forest-900/55 mt-1">
                    {{ $sale->invoice_number }} tidak akan dihitung di laporan. Stok barang yang dihitung stoknya dikembalikan.
                    Riwayat tetap tersimpan.
                </p>
                <label class="block mt-4">
                    <span class="text-[13px] font-semibold text-forest-900/80">Alasan<x-ui.req /></span>
                    <input type="text" wire:model="voidReason" maxlength="200" placeholder="Mis. salah input menu"
                           class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white text-[15px] focus:border-rose-500 focus:ring-4 focus:ring-rose-100">
                    @error('voidReason') <span data-error="voidReason" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                @if($repaid > 0)
                    <p class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-3 py-2.5 text-[12.5px] text-amber-900">
                        {{ $sale->customer?->name ?? 'Pelanggan' }} sudah mencicil <b>{{ $rp($repaid) }}</b> untuk transaksi ini. Totalnya sudah dibayar {{ $rp($sale->paid_amount) }}, jadi kembalikan uang itu ke pelanggan.
                    </p>
                @endif
                @if($showVoid)
                    @php
                        $shiftSvc = app(\App\Services\ShiftService::class);
                        $refund = $shiftSvc->refundFor($sale);
                        $drawers = $refund['cash'] > 0 ? $shiftSvc->openShifts() : collect();
                    @endphp
                    @if($refund['cash'] > 0 && $refund['source']?->isOpen())
                        <p class="mt-3 rounded-xl bg-canvas px-3 py-2.5 text-[12.5px] text-forest-900/70">Rp {{ number_format($refund['cash'], 0, ',', '.') }} dikurangi dari laci {{ $refund['source']->user?->name }}, karena transaksinya masih di shift yang berjalan.</p>
                    @elseif($drawers->isNotEmpty())
                        <label class="block mt-3">
                            <span class="text-[13px] font-semibold text-forest-900/80">Rp {{ number_format($refund['cash'], 0, ',', '.') }} dikembalikan dari</span>
                            <x-ui.select wire:model="refundDrawer" wrapper="mt-1" aria-label="Uang dikembalikan dari"
                                         :options="$drawers->mapWithKeys(fn ($d) => [$d->id => $d->drawerLabel()])->all() + ['' => 'Tidak ada uang keluar dari laci']" />
                        </label>
                    @endif
                @endif
                <div class="mt-4 flex gap-2">
                    <button type="button" wire:click="$set('showVoid', false)" class="tap flex-1 h-12 rounded-lg bg-canvas hover:bg-forest-900/[0.06] transition font-semibold text-[14px]">Kembali</button>
                    <button type="button" wire:click="void" wire:loading.attr="disabled" wire:target="void"
                            class="tap flex-1 h-12 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-semibold text-[14px] disabled:opacity-60 transition">Ya, batalkan</button>
                </div>
            </div>
        </div>
    @endif
</div>

<?php

use App\Models\Sale;
use App\Services\OrderService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Papan Pesanan')]
class extends Component
{
    public function advance(int $id): void
    {
        try {
            app(OrderService::class)->advance(Sale::findOrFail($id));
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    /** Kartu diseret ke kolom lain (wire:sort). Urutan dalam kolom tetap menurut jam pesan. */
    public function move(int $id, int $position, string $status): void
    {
        $sale = Sale::find($id);
        if (! $sale || $sale->fulfillment_status === $status) {
            return;
        }

        try {
            app(OrderService::class)->moveTo($sale, $status);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function with(): array
    {
        // Hanya hari ini: pesanan kemarin yang lupa ditandai selesai tidak menumpuk di papan
        $orders = Sale::inKitchen()->whereDate('created_at', today())
            ->with(['items.modifiers', 'diningTable:id,name'])
            ->orderBy('created_at')
            ->get();

        return [
            'columns' => collect(['waiting', 'preparing', 'ready'])->mapWithKeys(fn ($s) => [
                $s => $orders->where('fulfillment_status', $s)->values(),
            ]),
            'servedToday' => Sale::whereDate('created_at', today())->where('fulfillment_status', 'served')->count(),
        ];
    }
};
?>

@php
    $head = [
        'waiting'   => ['Menunggu', 'bg-amber-400', 'Mulai masak'],
        'preparing' => ['Dimasak', 'bg-sky-400', 'Siap'],
        'ready'     => ['Siap diantar', 'bg-emerald-500', 'Sudah diantar'],
    ];
@endphp

{{-- Refresh tiap 5 detik, kecuali saat kartu sedang diseret (body.sorting dari wire:sort) --}}
<div class="space-y-5"
     x-data="{ timer: null, init() { this.timer = setInterval(() => document.body.classList.contains('sorting') || $wire.$refresh(), 5000) }, destroy() { clearInterval(this.timer) } }">
    <div class="flex items-end justify-between gap-2">
        <div>
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Papan Pesanan</h1>
            <p class="text-[13px] text-forest-900/50">Seret kartu ke kolom lain untuk ganti status · {{ $servedToday }} pesanan selesai hari ini</p>
        </div>
    </div>

    <div class="grid md:grid-cols-3 gap-4 items-start">
        @foreach($columns as $status => $orders)
            <section wire:key="col-{{ $status }}" class="rounded-[24px] bg-white/60 lg:bg-canvas p-3">
                <div class="px-1 pb-2 flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full {{ $head[$status][1] }}"></span>
                    <h2 class="font-bold text-[15px]">{{ $head[$status][0] }}</h2>
                    <span class="ml-auto min-w-6 h-6 px-2 rounded-full bg-white text-[12px] font-bold flex items-center justify-center">{{ $orders->count() }}</span>
                </div>

                <div class="relative">
                    @if($orders->isEmpty())
                        <div class="absolute inset-0 rounded-[20px] border border-dashed border-forest-900/15 flex items-center justify-center text-[13px] text-forest-900/45 pointer-events-none">Kosong</div>
                    @endif
                    <div class="space-y-3 min-h-[96px]" wire:sort="move" wire:sort:group="orders" wire:sort:group-id="{{ $status }}"
                         wire:sort:config="{ delay: 150, delayOnTouchOnly: true }">
                        @foreach($orders as $o)
                            <article wire:key="order-{{ $o->id }}" wire:sort:item="{{ $o->id }}"
                                     class="rounded-[20px] bg-white border border-forest-900/5 shadow-sm p-3.5 cursor-grab active:cursor-grabbing select-none">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="font-bold text-[16px] leading-tight truncate">
                                            {{ $o->diningTable?->name ?? ($o->customer_label ?: \App\Models\Sale::ORDER_TYPES[$o->order_type] ?? 'Pesanan') }}
                                        </div>
                                        <div class="text-[12px] text-forest-900/50 truncate">
                                            {{ $o->created_at->format('H:i') }} · #{{ \Illuminate\Support\Str::afterLast($o->invoice_number, '-') }}
                                            @if($o->diningTable && $o->customer_label) · {{ $o->customer_label }} @endif
                                            @if($o->channel) · {{ $o->orderLabel() }} @elseif($o->order_type === 'takeaway') · Bungkus @endif
                                        </div>
                                    </div>
                                    <div class="flex flex-col items-end gap-1 shrink-0">
                                        @if($o->channel)
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold uppercase">{{ $o->orderLabel() }}</span>
                                        @endif
                                        @if($o->isSelfOrder())
                                            <span class="px-2 py-0.5 rounded-full bg-violet-100 text-violet-800 text-[10px] font-bold">DARI MEJA</span>
                                        @endif
                                        @if($o->isOpen())
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">BELUM BAYAR</span>
                                        @endif
                                    </div>
                                </div>

                                <ul class="mt-2.5 space-y-1.5">
                                    @foreach(\App\Support\ReceiptText::groups($o) as $no => $items)
                                        @if($no)
                                            <li class="pt-1 text-[11px] font-bold uppercase tracking-wide text-amber-600">Mangkuk {{ $no }}</li>
                                        @endif
                                        @foreach($items as $i)
                                            <li class="text-[14px] leading-snug">
                                                <span class="font-bold">{{ $i->quantity }}×</span> {{ $i->product_name }}
                                                @if($i->modifiers->isNotEmpty())<span class="block pl-5 text-[12px] text-forest-900/55">{{ $i->modifiers->pluck('name')->join(', ') }}</span>@endif
                                                @if($i->note)<span class="block pl-5 text-[12px] italic font-semibold text-amber-700">“{{ $i->note }}”</span>@endif
                                            </li>
                                        @endforeach
                                    @endforeach
                                </ul>

                                @if($o->delivery_at)
                                    <p class="mt-2.5 flex items-center gap-1.5 text-[12px] font-semibold text-forest-900/70"><x-icon name="truck" class="w-4 h-4" /> Kirim {{ $o->delivery_at->translatedFormat('j M, H:i') }}</p>
                                @endif
                                @if($o->order_note)
                                    <p class="mt-2 rounded-xl bg-amber-50 px-3 py-2 text-[12px] font-semibold text-amber-800 whitespace-pre-line break-words">{{ $o->order_note }}</p>
                                @endif

                                <button type="button" wire:sort:ignore wire:click="advance({{ $o->id }})" wire:loading.attr="disabled"
                                        class="mt-3 w-full h-11 rounded-full text-[14px] font-semibold transition disabled:opacity-40
                                               {{ $status === 'ready' ? 'bg-forest-900 text-white' : 'bg-zest text-forest-900' }}">
                                    {{ $head[$status][2] }}
                                </button>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>
        @endforeach
    </div>
</div>

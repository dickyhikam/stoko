<?php

use App\Models\DiningTable;
use App\Models\Sale;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * "Pesanan saya" di halaman pesan dari meja. Komponen terpisah supaya polling
 * status tidak ikut mengirim ulang seluruh data menu.
 */
new class extends Component
{
    #[Locked]
    public string $token = '';

    #[On('self-order-placed')]
    public function refresh(): void
    {
        // cukup render ulang
    }

    public function with(): array
    {
        // Komponen induk sudah memvalidasi meja; di sini cukup set ulang konteks untuk request polling
        $table = DiningTable::with('tenant')->where('qr_token', $this->token)->first();
        if (! $table?->tenant) {
            return ['orders' => collect(), 'qrisUrl' => null];
        }
        TenantContext::set($table->tenant);

        $orders = Sale::with('items.modifiers')
            ->whereIn('id', session('self_orders', []))
            ->where('dining_table_id', $table->id)
            ->whereDate('created_at', today())
            ->latest()
            ->get();

        return [
            'orders'  => $orders,
            'qrisUrl' => $table->tenant->qris_image_path ? Storage::disk('public')->url($table->tenant->qris_image_path) : null,
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $unpaid = $orders->filter->isOpen();
    $active = $orders->contains(fn ($o) => $o->isOpen() || in_array($o->fulfillment_status, ['waiting', 'preparing', 'ready'], true));
    $steps = ['waiting' => 'Diterima', 'preparing' => 'Dimasak', 'ready' => 'Siap diantar', 'served' => 'Selesai'];
@endphp

<section id="pesanan-saya" class="mt-8 scroll-mt-4" @if($active) wire:poll.8s @endif>
    @if($orders->isNotEmpty())
        <h2 class="text-[18px] font-bold">Pesanan saya</h2>

        @if($unpaid->isNotEmpty())
            <div class="mt-3 rounded-[22px] bg-amber-50 border border-amber-200 p-4">
                <div class="flex items-baseline justify-between">
                    <span class="font-semibold text-[14px]">Belum dibayar</span>
                    <span class="text-[22px] font-extrabold tracking-tight">{{ $rp($unpaid->sum('total_amount')) }}</span>
                </div>
                <p class="mt-1 text-[13px] text-amber-900">Bayar di kasir, atau scan QRIS di bawah lalu tunjukkan bukti bayar ke kasir. Status berubah jadi <b>Lunas</b> setelah kasir mengecek.</p>
                @if($qrisUrl)
                    <img src="{{ $qrisUrl }}" alt="QRIS" class="mt-3 mx-auto w-full max-w-[240px] aspect-square object-contain rounded-2xl border border-amber-200 bg-white">
                @endif
            </div>
        @endif

        <div class="mt-3 space-y-3">
            @foreach($orders as $o)
                @php $current = array_search($o->fulfillment_status, array_keys($steps), true); @endphp
                <article wire:key="my-{{ $o->id }}" class="rounded-[22px] bg-white border border-forest-900/5 p-4">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[13px] text-forest-900/55">{{ $o->created_at->format('H:i') }} · #{{ \Illuminate\Support\Str::afterLast($o->invoice_number, '-') }}</span>
                        @if($o->isVoid())
                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[11px] font-bold">Dibatalkan</span>
                        @elseif($o->isOpen())
                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">Belum bayar</span>
                        @else
                            <span class="px-2 py-0.5 rounded-full bg-zest-soft text-forest-800 text-[11px] font-bold">Lunas</span>
                        @endif
                    </div>
                    <ul class="mt-2 text-[14px] space-y-0.5">
                        @foreach($o->items as $i)
                            <li class="flex justify-between gap-2">
                                <span class="min-w-0">{{ $i->quantity }}× {{ $i->product_name }}@if($i->modifiers->isNotEmpty())<span class="text-forest-900/50"> · {{ $i->modifiers->pluck('name')->join(', ') }}</span>@endif</span>
                                <span class="shrink-0">{{ $rp($i->subtotal) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    @unless($o->isVoid())
                        <div class="mt-3 grid grid-cols-4 gap-1">
                            @foreach(array_values($steps) as $n => $label)
                                <div>
                                    <div class="h-1.5 rounded-full {{ $current !== false && $n <= $current ? 'bg-forest-900' : 'bg-forest-900/10' }}"></div>
                                    <div class="mt-1 text-[10px] {{ $current === $n ? 'font-bold text-forest-900' : 'text-forest-900/45' }}">{{ $label }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endunless
                </article>
            @endforeach
        </div>
    @endif
</section>

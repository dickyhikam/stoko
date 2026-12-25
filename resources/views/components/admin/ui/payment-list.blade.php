@props(['payments', 'showTenant' => false])

<ul {{ $attributes->merge(['class' => 'space-y-2']) }}>
    @forelse($payments as $p)
        @php
            [$label, $class] = match (true) {
                $p->isRefunded()           => [in_array($p->gateway_status, \App\Models\Payment::PARTLY_REFUNDED, true) ? 'Dikembalikan sebagian' : 'Dikembalikan', 'bg-rose-50 text-rose-600'],
                $p->status === 'paid'      => ['Lunas', 'bg-emerald-50 text-emerald-700'],
                $p->isExpired()            => ['Kedaluwarsa', 'bg-canvas text-forest-900/50'],
                $p->status === 'pending'   => ['Menunggu', 'bg-amber-50 text-amber-700'],
                $p->status === 'cancelled' => ['Diganti', 'bg-canvas text-forest-900/50'],
                default                    => ['Gagal', 'bg-rose-50 text-rose-600'],
            };
        @endphp
        <li class="flex items-center justify-between gap-3 rounded-2xl bg-canvas/70 px-4 py-3">
            <div class="min-w-0">
                <div class="text-[13px] font-semibold truncate">
                    {{ \App\Support\PlanLimits::plan($p->plan)['name'] ?? $p->plan }}@if($showTenant && $p->tenant) · {{ $p->tenant->name }}@endif
                </div>
                <div class="text-[11px] text-forest-900/50 truncate">{{ $p->order_id }} · {{ $p->created_at->translatedFormat('j M Y') }}@if($p->voucher) · <span class="font-semibold text-forest-800">{{ $p->voucher->code }}</span>@endif</div>
            </div>
            <div class="text-right shrink-0">
                <div class="text-[13px] font-bold">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                <span class="inline-flex text-[10px] font-semibold px-2 py-0.5 rounded-lg {{ $class }}">{{ $label }}</span>
            </div>
        </li>
    @empty
        <li class="rounded-2xl border border-dashed border-forest-900/15 px-4 py-6 text-center text-[13px] text-forest-900/50">Belum ada pembayaran.</li>
    @endforelse
</ul>

<?php

use App\Models\Payment;
use App\Support\PlanLimits;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Riwayat Pembayaran')]
class extends Component
{
    public function with(): array
    {
        return [
            // Yang gagal dibuatkan halaman bayar tidak ditampilkan: pemilik belum pernah bisa membayarnya
            'payments' => Payment::with('voucher:id,code')->opened()->latest()->limit(50)->get(),
        ];
    }
};
?>

@php
    $methods = ['qris' => 'QRIS', 'gopay' => 'GoPay', 'shopeepay' => 'ShopeePay', 'bank_transfer' => 'Transfer bank', 'echannel' => 'Mandiri Bill', 'credit_card' => 'Kartu kredit', 'cstore' => 'Minimarket', 'voucher' => 'Voucher'];
@endphp

<div class="space-y-4">
    <div class="flex items-center gap-3">
        <a href="{{ route('more') }}" wire:navigate class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Riwayat Pembayaran</h1>
            <p class="text-[13px] text-forest-900/50">Tagihan paket langganan. Tagihan yang belum dibayar berlaku {{ \App\Models\Payment::EXPIRES_HOURS }} jam.</p>
        </div>
    </div>

    <div class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden divide-y divide-forest-900/5">
        @forelse($payments as $p)
            @php
                $state = match (true) {
                    $p->isRefunded()           => [in_array($p->gateway_status, \App\Models\Payment::PARTLY_REFUNDED, true) ? 'Dikembalikan sebagian' : 'Dikembalikan', 'bg-canvas text-forest-900/70', 'refresh', 'bg-canvas text-forest-900/50'],
                    $p->status === 'paid'      => ['Lunas', 'bg-zest-soft text-forest-800', 'check', 'bg-zest text-forest-900'],
                    $p->isAwaitingPayment()    => ['Menunggu bayar', 'bg-amber-100 text-amber-800', 'hourglass', 'bg-amber-100 text-amber-700'],
                    $p->isExpired()            => ['Kedaluwarsa', 'bg-canvas text-forest-900/55', 'clock', 'bg-canvas text-forest-900/40'],
                    $p->status === 'cancelled' => ['Diganti', 'bg-canvas text-forest-900/55', 'refresh', 'bg-canvas text-forest-900/40'],
                    default                    => ['Gagal', 'bg-rose-50 text-rose-700', 'x', 'bg-rose-50 text-rose-600'],
                };
                [$label, $pill, $icon, $dot] = $state;
                $plan = PlanLimits::plan($p->plan)['name'] ?? ucfirst($p->plan);
            @endphp
            <div wire:key="pay-{{ $p->id }}" class="p-4 sm:px-5">
                <div class="flex items-start gap-3.5">
                    <span class="w-10 h-10 shrink-0 rounded-2xl {{ $dot }} flex items-center justify-center"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-[15px] font-semibold leading-tight">Paket {{ $plan }} · {{ $p->days }} hari</div>
                                <div class="mt-0.5 text-[12px] text-forest-900/50 break-words">{{ $p->created_at->translatedFormat('j M Y, H:i') }} · {{ $p->order_id }}</div>
                            </div>
                            <div class="shrink-0 text-right">
                                <div class="text-[15px] font-bold tabular-nums">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                                <span class="mt-1 inline-flex h-6 px-2.5 rounded-lg text-[11px] font-bold items-center {{ $pill }}">{{ $label }}</span>
                            </div>
                        </div>

                        @if($p->status === 'paid' || $p->voucher)
                            <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11.5px]">
                                @if($p->status === 'paid' && $p->paid_at)
                                    <span class="text-forest-900/55">Dibayar {{ $p->paid_at->translatedFormat('j M Y, H:i') }}{{ $p->payment_type ? ' · '.($methods[$p->payment_type] ?? ucwords(str_replace('_', ' ', $p->payment_type))) : '' }}</span>
                                @endif
                                @if($p->voucher)
                                    <span class="inline-flex items-center gap-1 font-semibold text-forest-800 bg-zest-soft rounded-lg px-2 py-0.5">
                                        <x-icon name="ticket" class="w-3 h-3" /> {{ $p->voucher->code }} · {{ $p->discount ? '−Rp '.number_format($p->discount, 0, ',', '.') : 'Gratis '.$p->days.' hari' }}
                                    </span>
                                @endif
                            </div>
                        @endif

                        @if($p->isAwaitingPayment())
                            @php $left = (int) now()->diffInMinutes($p->expiresAt()); @endphp
                            <div class="mt-3 rounded-2xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
                                <div class="text-[12.5px] text-amber-900">
                                    Bayar sebelum <b>{{ $p->expiresAt()->translatedFormat('j M, H:i') }}</b>
                                    <span class="text-amber-800/70">· sisa {{ $left >= 60 ? intdiv($left, 60).' jam' : max(1, $left).' menit' }}</span>
                                </div>
                                @if($p->gateway === 'demo' || $p->redirect_url)
                                    <a href="{{ route('billing.checkout', ['plan' => $p->plan, 'order' => $p->order_id]) }}"
                                       class="tap h-9 px-4 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[12.5px] font-semibold flex items-center transition">Lanjut bayar</a>
                                @endif
                            </div>
                        @elseif($p->isExpired())
                            <div class="mt-2 text-[11.5px] text-forest-900/50">{{ $p->expiresAt()->isFuture() ? 'Kode bayarnya sudah lewat batas waktu.' : 'Tidak dibayar sampai '.$p->expiresAt()->translatedFormat('j M, H:i').'.' }} Tidak ada tagihan yang tertinggal.</div>
                        @elseif($p->status === 'cancelled')
                            <div class="mt-2 text-[11.5px] text-forest-900/50">Diganti tagihan baru (mis. voucher dipasang atau paket diganti).</div>
                        @endif
                    </div>
                </div>
            </div>
        @empty
            <div class="px-4 py-12 text-center">
                <div class="text-[15px] font-semibold">Belum ada pembayaran</div>
                <div class="mt-1 text-[13px] text-forest-900/50">Tagihan paket langganan akan muncul di sini.</div>
            </div>
        @endforelse
    </div>
</div>

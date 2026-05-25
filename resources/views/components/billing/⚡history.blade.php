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
            'payments' => Payment::latest()->limit(50)->get(),
        ];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Riwayat Pembayaran</h1>
    </div>

    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @forelse($payments as $p)
            <div class="px-4 py-3 flex items-center justify-between">
                <div class="min-w-0">
                    <div class="font-medium">{{ PlanLimits::plan($p->plan)['name'] ?? ucfirst($p->plan) }}</div>
                    <div class="text-xs text-muted">{{ $p->order_id }} · {{ $p->created_at->translatedFormat('d M Y H:i') }}</div>
                </div>
                <div class="text-right">
                    <div class="font-semibold">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                    <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                        @class([
                            'bg-primary/10 text-primary' => $p->status === 'paid',
                            'bg-warning/10 text-warning' => $p->status === 'pending',
                            'bg-danger/10 text-danger'   => $p->status === 'failed',
                        ])">
                        @switch($p->status)
                            @case('paid') Lunas @break
                            @case('pending') Menunggu @break
                            @case('failed') Gagal @break
                        @endswitch
                    </span>
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada pembayaran.</div>
        @endforelse
    </div>
</div>

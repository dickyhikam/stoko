<?php

use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.guest')]
#[Title('Paket Sudah Habis')]
class extends Component
{
    public function with(): array
    {
        return [
            'tenant' => TenantContext::current(),
            'plans'  => collect(PlanLimits::plans())->except('trial')->all(),
        ];
    }
};
?>

<div class="min-h-screen flex items-start sm:items-center justify-center bg-bg px-5 py-10">
    <div class="w-full max-w-md">
        <div class="flex items-center justify-between mb-5">
            <div class="flex items-center gap-2">
                <div class="w-9 h-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center font-bold">S</div>
                <div class="font-semibold">Stoko</div>
            </div>
            <a href="{{ route('logout') }}"
               onclick="event.preventDefault(); document.getElementById('lo').submit();"
               class="text-sm text-muted">Keluar</a>
            <form id="lo" action="{{ route('logout') }}" method="post" class="hidden">@csrf</form>
        </div>

        <div class="rounded-lg bg-warning/10 border border-warning/30 p-5">
            <div class="w-10 h-10 rounded-md bg-warning text-white flex items-center justify-center mb-3">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><path d="M12 9v4 M12 17h.01 M10.3 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <h1 class="text-[20px] font-semibold leading-tight">Paket {{ $tenant?->name ?? 'Toko' }} sudah habis</h1>
            <p class="text-muted text-sm mt-1">Untuk lanjut pakai aplikasi, silakan pilih paket di bawah ini.</p>
        </div>

        <div class="mt-4 space-y-2">
            @foreach($plans as $key => $p)
                <a href="{{ route('billing.checkout', ['plan' => $key]) }}"
                   class="tap w-full flex items-center justify-between rounded-lg border-2 border-line bg-surface p-4 hover:border-primary">
                    <div>
                        <div class="font-semibold">{{ $p['name'] }}</div>
                        <div class="text-muted text-[13px] mt-0.5">{{ $p['desc'] }}</div>
                    </div>
                    <div class="text-right">
                        <div class="font-semibold text-primary text-sm">{{ $p['price_label'] }}</div>
                        <div class="text-[11px] text-primary mt-1">Pilih</div>
                    </div>
                </a>
            @endforeach
        </div>

        <p class="mt-5 text-center text-xs text-muted">Butuh bantuan? Hubungi tim Stoko.</p>
    </div>
</div>

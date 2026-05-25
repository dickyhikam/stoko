<?php

use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Paket Langganan')]
class extends Component
{
    public function changeToTrial(): void
    {
        // Hanya untuk demo / kembali ke trial — di produksi mungkin dihilangkan
        $t = TenantContext::current();
        if ($t->subscription_plan !== 'trial') {
            $this->dispatch('toast', message: 'Trial hanya tersedia untuk toko baru', type: 'warning');
            return;
        }
    }

    public function with(): array
    {
        $tenant = TenantContext::current();
        return [
            'tenant' => $tenant,
            'plans'  => PlanLimits::plans(),
            'limits' => [
                'kasir'    => PlanLimits::limit($tenant, 'kasir'),
                'admin'    => PlanLimits::limit($tenant, 'admin'),
                'products' => PlanLimits::limit($tenant, 'products'),
            ],
            'activePlan' => $tenant->subscription_plan,
            'trialDaysLeft' => $tenant->trialDaysLeft(),
            'subEnd' => $tenant->subscription_ends_at,
        ];
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Paket Langganan</h1>
    </div>

    {{-- Paket aktif --}}
    <div class="rounded-lg bg-primary text-white p-5 shadow-soft">
        <div class="text-[12px] opacity-80">Paket Aktif</div>
        <div class="text-[22px] font-semibold mt-0.5">{{ $plans[$activePlan]['name'] ?? '—' }}</div>
        <div class="text-[12px] opacity-80 mt-1">{{ $plans[$activePlan]['desc'] ?? '' }}</div>
        @if($trialDaysLeft !== null)
            <div class="mt-3 text-[12px] bg-white/10 rounded px-3 py-2">
                Sisa trial: <strong>{{ $trialDaysLeft }} hari</strong>
            </div>
        @elseif($subEnd)
            <div class="mt-3 text-[12px] bg-white/10 rounded px-3 py-2">
                Aktif sampai <strong>{{ $subEnd->translatedFormat('d M Y') }}</strong>
            </div>
        @endif
    </div>

    {{-- Batasan paket --}}
    <div class="rounded-lg bg-surface border border-line p-4">
        <div class="font-semibold mb-3">Batasan Paket Anda</div>
        <div class="grid grid-cols-3 gap-2 text-center">
            @foreach(['kasir' => 'Kasir', 'admin' => 'Admin', 'products' => 'Barang'] as $key => $label)
                <div class="rounded-md bg-surface-soft p-3">
                    <div class="text-[11px] text-muted">{{ $label }}</div>
                    <div class="text-base font-semibold mt-1">
                        {{ $limits[$key] === null ? '∞' : $limits[$key] }}
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Daftar paket --}}
    <div class="space-y-2">
        @foreach($plans as $key => $p)
            @php $active = $activePlan === $key; @endphp
            <div class="rounded-lg border-2 p-4 {{ $active ? 'border-primary bg-primary/5' : 'border-line bg-surface' }}">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold">{{ $p['name'] }}</div>
                        <div class="text-muted text-[13px] mt-0.5">{{ $p['desc'] }}</div>
                        <div class="text-[11px] text-muted mt-2 flex gap-2 flex-wrap">
                            <span>{{ $p['limits']['kasir'] === null ? '∞' : $p['limits']['kasir'] }} kasir</span>
                            <span>·</span>
                            <span>{{ $p['limits']['admin'] === null ? '∞' : $p['limits']['admin'] }} admin</span>
                            <span>·</span>
                            <span>{{ $p['limits']['products'] === null ? '∞' : $p['limits']['products'] }} barang</span>
                        </div>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="font-semibold text-primary text-sm">{{ $p['price_label'] }}</div>
                        @if($active)
                            <div class="text-xs text-primary mt-1">Aktif</div>
                        @endif
                    </div>
                </div>
                @if(! $active && $key !== 'trial')
                    <a href="{{ route('billing.checkout', ['plan' => $key]) }}"
                       class="tap mt-3 block w-full h-10 leading-10 text-center rounded-md bg-primary hover:bg-primary-hover text-white font-medium text-sm">
                        Pilih Paket Ini
                    </a>
                @endif
            </div>
        @endforeach
    </div>
</div>

<?php

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PlanLimits;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.admin')]
#[Title('Dashboard Admin')]
class extends Component
{
    public function with(): array
    {
        // Hitung tanpa global scope karena cross-tenant
        $tenants = Tenant::query()->get();

        $byPlan = $tenants->groupBy('subscription_plan')->map->count();
        $active  = $tenants->filter(fn($t) => $t->subscription_status !== 'expired')->count();
        $expired = $tenants->where('subscription_status', 'expired')->count();
        $trial   = $tenants->where('subscription_plan', 'trial')->count();

        // MRR = jumlah toko aktif berbayar × harga bulanan
        $mrr = 0;
        foreach ($tenants as $t) {
            if ($t->subscription_status === 'expired') continue;
            if ($t->subscription_plan === 'trial') continue;
            $price = PlanLimits::plan($t->subscription_plan)['price'] ?? 0;
            $mrr += (int) $price;
        }

        // Pembayaran lunas 30 hari terakhir
        $paid30d = Payment::query()
            ->where('status', 'paid')
            ->where('paid_at', '>=', now()->subDays(30))
            ->sum('amount');

        // Toko baru 7 hari terakhir
        $newWeek = $tenants->where('created_at', '>=', now()->subDays(7))->count();

        // Recent tenants
        $recent = $tenants->sortByDesc('created_at')->take(5);

        return compact('tenants', 'byPlan', 'active', 'expired', 'trial', 'mrr', 'paid30d', 'newWeek', 'recent');
    }
};
?>

<div class="space-y-6">
    <div>
        <h1 class="text-[24px] font-semibold">Dashboard</h1>
        <p class="text-muted text-sm">Ringkasan kondisi platform.</p>
    </div>

    {{-- KPI grid --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Total Toko</div>
            <div class="text-[24px] font-semibold mt-1">{{ $tenants->count() }}</div>
            <div class="text-[11px] text-muted mt-1">{{ $newWeek }} baru minggu ini</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Toko Aktif</div>
            <div class="text-[24px] font-semibold mt-1 text-primary">{{ $active }}</div>
            <div class="text-[11px] text-muted mt-1">{{ $expired }} expired</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">MRR Estimasi</div>
            <div class="text-[24px] font-semibold mt-1 text-primary">Rp {{ number_format($mrr, 0, ',', '.') }}</div>
            <div class="text-[11px] text-muted mt-1">per bulan</div>
        </div>
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="text-xs text-muted">Pembayaran 30 hari</div>
            <div class="text-[24px] font-semibold mt-1">Rp {{ number_format($paid30d, 0, ',', '.') }}</div>
            <div class="text-[11px] text-muted mt-1">total lunas</div>
        </div>
    </div>

    <div class="grid md:grid-cols-2 gap-3">
        {{-- Distribusi paket --}}
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="font-semibold mb-3">Distribusi Paket</div>
            <ul class="space-y-2">
                @foreach(PlanLimits::plans() as $key => $p)
                    @php $count = $byPlan[$key] ?? 0; $total = max(1, $tenants->count()); @endphp
                    <li>
                        <div class="flex justify-between text-sm mb-1">
                            <span>{{ $p['name'] }}</span>
                            <span class="text-muted">{{ $count }}</span>
                        </div>
                        <div class="h-1.5 rounded-full bg-surface-soft overflow-hidden">
                            <div class="h-full bg-primary transition-all duration-300 ease-out-soft" style="width: {{ ($count / $total) * 100 }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Toko baru --}}
        <div class="rounded-lg bg-surface border border-line p-4">
            <div class="font-semibold mb-3">Toko Terbaru</div>
            <ul class="divide-y divide-line -mx-4">
                @forelse($recent as $t)
                    <li class="px-4 py-2.5 flex items-center justify-between">
                        <div class="min-w-0">
                            <a href="{{ route('admin.tenant.detail', $t->id) }}" class="font-medium hover:text-primary truncate">{{ $t->name }}</a>
                            <div class="text-xs text-muted">{{ $t->created_at->translatedFormat('d M Y') }}</div>
                        </div>
                        <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                            @class([
                                'bg-primary/10 text-primary' => $t->subscription_status !== 'expired',
                                'bg-danger/10 text-danger'    => $t->subscription_status === 'expired',
                            ])">
                            {{ $t->subscription_plan }}
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-3 text-sm text-muted text-center">Belum ada toko.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>

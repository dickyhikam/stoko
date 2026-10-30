<?php

use App\Models\Payment;
use App\Models\Tenant;
use App\Models\Testimonial;
use App\Support\BusinessType;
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
        $tenants = Tenant::query()->with('owner:id,name,email')->get();

        $byPlan = $tenants->groupBy('subscription_plan')->map->count();
        $active  = $tenants->filter(fn($t) => $t->isActive())->count();
        $expired = $tenants->filter(fn($t) => ! $t->isActive())->count();
        $trial   = $tenants->where('subscription_plan', 'trial')->count();
        $free    = $tenants->filter(fn($t) => $t->isFree() && $t->isActive())->count();

        // MRR = jumlah toko aktif berbayar × harga bulanan
        $mrr = 0;
        foreach ($tenants as $t) {
            if (! $t->isActive()) continue;
            if (in_array($t->subscription_plan, ['trial', PlanLimits::FREE], true)) continue;
            // Pakai harga yang berlaku untuk toko ini (promo / terkunci / normal)
            $mrr += PlanLimits::plan($t->subscription_plan) ? PlanLimits::price($t->subscription_plan, $t) : 0;
        }
        $paying = $tenants->filter(fn ($t) => ! in_array($t->subscription_plan, ['trial', PlanLimits::FREE], true) && $t->isActive())->count();

        // Pembayaran lunas 30 hari terakhir vs 30 hari sebelumnya
        $paid30d = (int) Payment::query()->where('status', 'paid')->where('paid_at', '>=', now()->subDays(30))->sum('amount');
        $paidPrev = (int) Payment::query()->where('status', 'paid')
            ->whereBetween('paid_at', [now()->subDays(60), now()->subDays(30)])->sum('amount');
        $paidDelta = $paidPrev > 0 ? round(($paid30d - $paidPrev) / $paidPrev * 100, 1) : null;

        // Toko baru 7 hari terakhir (dan pertumbuhan terhadap jumlah sebelum minggu ini)
        $newWeek = $tenants->where('created_at', '>=', now()->subDays(7))->count();
        $before = $tenants->count() - $newWeek;
        $growth = $before > 0 ? round($newWeek / $before * 100, 1) : null;

        // Pendaftaran per hari (7 hari) & pendapatan per hari (14 hari) untuk grafik
        $signups = collect(range(6, 0))->map(fn ($d) => [
            'label' => now()->subDays($d)->translatedFormat('D'),
            'value' => $tenants->filter(fn ($t) => $t->created_at?->isSameDay(now()->subDays($d)))->count(),
        ]);
        $paidByDay = Payment::query()->where('status', 'paid')->where('paid_at', '>=', now()->subDays(13)->startOfDay())
            ->get(['amount', 'paid_at'])->groupBy(fn ($p) => $p->paid_at->toDateString())->map->sum('amount');
        $revenue = collect(range(13, 0))->map(fn ($d) => [
            'label' => now()->subDays($d)->format('j/n'),
            'value' => (int) ($paidByDay[now()->subDays($d)->toDateString()] ?? 0),
        ]);

        // Jenis usaha
        $byType = $tenants->groupBy(fn ($t) => BusinessType::of($t))->map->count();

        $recent = $tenants->sortByDesc('created_at')->take(6);
        $lastPayments = Payment::query()->with('tenant:id,name')->where('status', 'paid')->latest('paid_at')->limit(4)->get();

        $todo = [
            'testimonials' => Testimonial::where('status', 'pending')->whereNotNull('submitted_at')->count(),
            'trialEnding'  => $tenants->filter(fn ($t) => $t->isOnTrial() && $t->trial_ends_at && $t->trial_ends_at->between(now(), now()->addDays(3)))->count(),
            'pending'      => Payment::where('status', 'pending')->count(),
        ];

        return compact('tenants', 'byPlan', 'active', 'expired', 'trial', 'free', 'mrr', 'paying', 'paid30d', 'paidDelta',
            'newWeek', 'growth', 'signups', 'revenue', 'byType', 'recent', 'lastPayments', 'todo');
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $kpis = [
        ['dashboard', 'Total Toko', number_format($tenants->count(), 0, ',', '.'), $growth, '+'.$newWeek.' baru minggu ini', route('admin.tenants')],
        ['store', 'Toko Aktif', number_format($active, 0, ',', '.'), null, $expired.' expired · '.$trial.' trial', route('admin.tenants')],
        ['card', 'MRR Estimasi', $rp($mrr), null, $paying.' toko berbayar', null],
        ['wallet', 'Pembayaran 30 hari', $rp($paid30d), $paidDelta, 'vs 30 hari sebelumnya', null],
    ];
    $typeTotal = max(1, $byType->sum());
    $planTotal = max(1, $tenants->count());
    $planBars = [
        ['Berbayar aktif', $paying, 'bg-forest-900'],
        ['Trial', $trial, 'bg-zest'],
        ['Gratis', $free, 'bg-sky-300'],
        ['Expired', $expired, 'bg-rose-300'],
    ];
    $statusBadge = fn ($t) => match (true) {
        $t->isSuspended() => ['Disuspend', 'bg-rose-100 text-rose-700'],
        $t->subscription_status === 'expired' => ['Expired', 'bg-rose-50 text-rose-600'],
        $t->isOnTrial() => ['Trial', 'bg-zest-soft text-forest-800'],
        $t->isFree() => ['Gratis', 'bg-sky-50 text-sky-700'],
        default => ['Aktif', 'bg-emerald-50 text-emerald-700'],
    };
@endphp

<div class="space-y-5">
    {{-- Judul --}}
    <div class="flex items-center gap-3">
        <span class="w-11 h-11 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="dashboard" class="w-5 h-5" /></span>
        <div>
            <h1 class="text-[26px] font-bold tracking-[-0.02em] leading-tight">Dashboard</h1>
            <p class="text-[13px] text-forest-900/50">Ringkasan kondisi platform Tosellba.</p>
        </div>
    </div>

    {{-- KPI --}}
    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach($kpis as [$icon, $label, $value, $delta, $sub, $href])
            <div class="relative rounded-[24px] bg-white border border-forest-900/5 p-5">
                <div class="flex items-center gap-2.5 pr-10">
                    <span class="w-9 h-9 shrink-0 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                    <span class="text-[13px] font-semibold text-forest-900/70">{{ $label }}</span>
                </div>
                @if($href)
                    <a href="{{ $href }}" wire:navigate class="absolute top-4 right-4 w-9 h-9 rounded-full bg-zest text-forest-900 flex items-center justify-center hover:rotate-45 transition-transform" aria-label="Buka {{ $label }}">
                        <x-icon name="arrow-up-right" class="w-4 h-4" stroke="2.4" />
                    </a>
                @endif
                <div class="mt-5 flex items-end justify-between gap-2">
                    <div class="text-[24px] sm:text-[30px] font-extrabold tracking-tight leading-none truncate">{{ $value }}</div>
                    @if($delta !== null)
                        <span class="shrink-0 inline-flex items-center gap-1 h-7 px-2.5 rounded-full text-[11px] font-bold {{ $delta >= 0 ? 'bg-forest-900 text-zest' : 'bg-rose-500 text-white' }}">
                            <x-icon :name="$delta >= 0 ? 'trend-up' : 'trend-down'" class="w-3.5 h-3.5" stroke="2.4" />{{ abs($delta) }}%
                        </span>
                    @endif
                </div>
                <div class="mt-2 text-[12px] text-forest-900/50">{{ $sub }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_340px] gap-3">
        {{-- Toko terbaru --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5 min-w-0">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="store" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold">Toko Terbaru</span>
                </div>
                <a href="{{ route('admin.tenants') }}" wire:navigate class="text-[13px] font-semibold text-forest-900/50 hover:text-forest-900">Lihat semua</a>
            </div>
            <div class="mt-4 -mx-5 overflow-x-auto">
                <table class="w-full text-[13px] min-w-[620px]">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                            <th class="px-5 py-2 font-semibold">Toko</th><th class="py-2 font-semibold">Owner</th><th class="py-2 font-semibold">Jenis</th>
                            <th class="py-2 font-semibold">Paket</th><th class="py-2 font-semibold">Status</th><th class="px-5 py-2 font-semibold text-right">Daftar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recent as $t)
                            @php [$sl, $sc] = $statusBadge($t); $isFnb = BusinessType::of($t) === 'fnb'; @endphp
                            <tr class="border-t border-forest-900/5 hover:bg-canvas/60">
                                <td class="px-5 py-3"><a href="{{ route('admin.tenant.detail', $t->id) }}" wire:navigate class="font-semibold hover:underline">{{ $t->name }}</a></td>
                                <td class="py-3 text-forest-900/60 truncate max-w-[160px]">{{ $t->owner?->name }}</td>
                                <td class="py-3"><span class="text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $isFnb ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">{{ $isFnb ? 'Warung' : 'Toko' }}</span></td>
                                <td class="py-3 text-forest-900/70">{{ PlanLimits::plan($t->subscription_plan)['name'] ?? $t->subscription_plan }}</td>
                                <td class="py-3"><span class="inline-flex items-center gap-1.5 text-[11px] font-semibold px-2 py-0.5 rounded-full {{ $sc }}"><span class="w-1.5 h-1.5 rounded-full bg-current"></span>{{ $sl }}</span></td>
                                <td class="px-5 py-3 text-right text-forest-900/50 whitespace-nowrap">{{ $t->created_at?->translatedFormat('j M Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-6 text-center text-forest-900/50">Belum ada toko.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Pembayaran terakhir --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="wallet" class="w-[18px] h-[18px]" /></span>
                <span class="font-semibold">Pembayaran Terakhir</span>
            </div>
            <div class="mt-4 space-y-2">
                @forelse($lastPayments as $p)
                    <div class="flex items-center gap-3 rounded-2xl bg-canvas p-3">
                        <span class="w-10 h-10 shrink-0 rounded-xl bg-zest text-forest-900 flex items-center justify-center font-bold text-sm">{{ mb_strtoupper(mb_substr($p->tenant?->name ?? '?', 0, 1)) }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="text-[13px] font-semibold truncate">{{ $p->tenant?->name ?? '—' }}</div>
                            <div class="text-[11px] text-forest-900/50">{{ PlanLimits::plan($p->plan)['name'] ?? $p->plan }} · {{ $p->paid_at?->translatedFormat('j M') }}</div>
                        </div>
                        <div class="text-[13px] font-bold">{{ $rp($p->amount) }}</div>
                    </div>
                @empty
                    <div class="rounded-2xl bg-canvas p-4 text-center text-[13px] text-forest-900/50">Belum ada pembayaran.</div>
                @endforelse
            </div>
        </div>
    </div>

    <div class="grid md:grid-cols-2 xl:grid-cols-[1fr_1fr_1fr_340px] gap-3">
        {{-- Distribusi paket --}}
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="users" class="w-[18px] h-[18px]" /></span>
                <span class="font-semibold">Distribusi Paket</span>
            </div>
            <div class="mt-5 text-[30px] font-extrabold tracking-tight leading-none">{{ $paying }}<span class="text-[14px] font-semibold text-forest-900/45"> / {{ $tenants->count() }} berbayar</span></div>
            <div class="mt-4 flex h-3 rounded-full overflow-hidden bg-canvas">
                @foreach($planBars as [$l, $n, $c])
                    @if($n)<div class="{{ $c }}" style="width: {{ $n / $planTotal * 100 }}%" title="{{ $l }}: {{ $n }}"></div>@endif
                @endforeach
            </div>
            <div class="mt-3 space-y-1.5 text-[12px]">
                @foreach($planBars as [$l, $n, $c])
                    <div class="flex items-center justify-between"><span class="flex items-center gap-2 text-forest-900/60"><span class="w-2.5 h-2.5 rounded-full {{ $c }}"></span>{{ $l }}</span><span class="font-semibold">{{ $n }}</span></div>
                @endforeach
            </div>
        </div>

        {{-- Pendaftaran 7 hari --}}
        @php $sMax = max(1, $signups->max('value')); @endphp
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="trend-up" class="w-[18px] h-[18px]" /></span>
                <span class="font-semibold">Pendaftaran</span>
                <span class="ml-auto text-[11px] text-forest-900/45">7 hari</span>
            </div>
            <div class="mt-5 h-32 flex items-end gap-2">
                @foreach($signups as $s)
                    @php $isMax = $s['value'] === $sMax && $s['value'] > 0; @endphp
                    <div class="flex-1 flex flex-col items-center gap-1.5 h-full justify-end" title="{{ $s['value'] }} toko">
                        <span class="text-[10px] font-bold {{ $isMax ? 'text-forest-900' : 'text-transparent' }}">{{ $s['value'] }}</span>
                        <div class="relative w-full max-w-[22px] rounded-full {{ $isMax ? 'bg-forest-900' : 'bg-zest-soft' }}" style="height: {{ max(8, $s['value'] / $sMax * 100) }}%">
                            <span class="absolute -top-1 left-1/2 -translate-x-1/2 w-2.5 h-2.5 rounded-full ring-2 ring-white {{ $isMax ? 'bg-zest' : 'bg-forest-900/25' }}"></span>
                        </div>
                        <span class="text-[10px] text-forest-900/45">{{ $s['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Pendapatan 14 hari (garis) --}}
        @php
            $rMax = max(1, $revenue->max('value'));
            $pts = $revenue->values()->map(fn ($r, $i) => [round($i / max(1, $revenue->count() - 1) * 300, 1), round(90 - $r['value'] / $rMax * 76, 1)]);
            $path = $pts->map(fn ($p, $i) => ($i ? 'L' : 'M').$p[0].' '.$p[1])->implode(' ');
            $peakIdx = $revenue->values()->search(fn ($r) => $r['value'] === $rMax);
            $peak = $pts[$peakIdx === false ? $pts->count() - 1 : $peakIdx];
            $totalRev = $revenue->sum('value');
        @endphp
        <div class="rounded-[24px] bg-white border border-forest-900/5 p-5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="chart" class="w-[18px] h-[18px]" /></span>
                <span class="font-semibold">Pendapatan</span>
                <span class="ml-auto text-[11px] text-forest-900/45">14 hari</span>
            </div>
            <div class="mt-3 text-[13px] font-bold">{{ $rp($totalRev) }}</div>
            <svg viewBox="0 -6 300 104" class="mt-2 w-full h-28 overflow-visible" preserveAspectRatio="none" role="img" aria-label="Grafik pendapatan 14 hari">
                <defs><linearGradient id="revFill" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="#cdf065" stop-opacity=".45"/><stop offset="1" stop-color="#cdf065" stop-opacity="0"/></linearGradient></defs>
                @foreach([14, 52, 90] as $gy)<line x1="0" x2="300" y1="{{ $gy }}" y2="{{ $gy }}" stroke="#0c2629" stroke-opacity=".06" stroke-dasharray="3 4"/>@endforeach
                <path d="{{ $path }} L300 96 L0 96 Z" fill="url(#revFill)"/>
                <path d="{{ $path }}" fill="none" stroke="#0c2629" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"/>
                @if($totalRev > 0)<circle cx="{{ $peak[0] }}" cy="{{ $peak[1] }}" r="5" fill="#cdf065" stroke="#0c2629" stroke-width="2.5" vector-effect="non-scaling-stroke"/>@endif
            </svg>
            <div class="mt-1 flex justify-between text-[10px] text-forest-900/45"><span>{{ $revenue->first()['label'] }}</span><span>{{ $revenue->last()['label'] }}</span></div>
        </div>

        {{-- Perlu tindakan + jenis usaha --}}
        <div class="rounded-[24px] bg-forest-900 text-white p-5 relative overflow-hidden">
            <div class="absolute -top-16 -right-16 w-48 h-48 rounded-full bg-zest/15 blur-3xl"></div>
            <div class="relative">
                <div class="text-[11px] text-white/50">Perlu tindakan</div>
                <div class="mt-1 text-[22px] font-bold leading-tight">{{ array_sum($todo) ? array_sum($todo).' hal menunggu' : 'Semua beres' }}</div>
                <div class="mt-4 space-y-2 text-[13px]">
                    <a href="{{ route('admin.testimonials') }}" wire:navigate class="flex items-center justify-between rounded-xl bg-white/5 hover:bg-white/10 px-3 py-2.5 transition">
                        <span>Testimoni perlu ditinjau</span><span class="font-bold {{ $todo['testimonials'] ? 'text-zest' : 'text-white/40' }}">{{ $todo['testimonials'] }}</span></a>
                    <a href="{{ route('admin.tenants') }}" wire:navigate class="flex items-center justify-between rounded-xl bg-white/5 hover:bg-white/10 px-3 py-2.5 transition">
                        <span>Trial habis ≤ 3 hari</span><span class="font-bold {{ $todo['trialEnding'] ? 'text-zest' : 'text-white/40' }}">{{ $todo['trialEnding'] }}</span></a>
                    <div class="flex items-center justify-between rounded-xl bg-white/5 px-3 py-2.5">
                        <span>Pembayaran pending</span><span class="font-bold {{ $todo['pending'] ? 'text-zest' : 'text-white/40' }}">{{ $todo['pending'] }}</span></div>
                </div>
                <div class="mt-5 text-[11px] text-white/50">Jenis usaha</div>
                <div class="mt-2 flex h-2.5 rounded-full overflow-hidden bg-white/10">
                    <div class="bg-sky-300" style="width: {{ ($byType['retail'] ?? 0) / $typeTotal * 100 }}%"></div>
                    <div class="bg-amber-300" style="width: {{ ($byType['fnb'] ?? 0) / $typeTotal * 100 }}%"></div>
                </div>
                <div class="mt-2 flex justify-between text-[12px] text-white/70">
                    <span><span class="inline-block w-2 h-2 rounded-full bg-sky-300 mr-1"></span>Toko {{ $byType['retail'] ?? 0 }}</span>
                    <span><span class="inline-block w-2 h-2 rounded-full bg-amber-300 mr-1"></span>Warung {{ $byType['fnb'] ?? 0 }}</span>
                </div>
            </div>
        </div>
    </div>
</div>

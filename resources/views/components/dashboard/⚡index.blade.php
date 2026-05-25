<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Beranda')]
class extends Component
{
    public function with(): array
    {
        $tenantId = TenantContext::id();
        $today = now()->startOfDay();

        // Hari ini
        $todaySales = Sale::whereDate('created_at', $today)->get();
        $totalToday = (int) $todaySales->sum('total_amount');
        $countToday = $todaySales->count();
        $avgTx = $countToday > 0 ? (int) round($totalToday / $countToday) : 0;

        $profitToday = (int) SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', $tenantId)
            ->whereDate('sales.created_at', $today)
            ->selectRaw('SUM((sale_items.selling_price - sale_items.purchase_price) * sale_items.quantity) as profit')
            ->value('profit') ?? 0;

        // Kemarin (untuk delta)
        $totalYesterday = (int) Sale::whereDate('created_at', now()->subDay())->sum('total_amount');
        $delta = null;
        if ($totalYesterday > 0) {
            $delta = (int) round((($totalToday - $totalYesterday) / $totalYesterday) * 100);
        } elseif ($totalToday > 0) {
            $delta = 100; // muncul dari nol
        }

        // Sparkline 7 hari (termasuk hari ini)
        $byDay = Sale::where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as d, SUM(total_amount) as total')
            ->groupBy('d')
            ->pluck('total', 'd');

        $sparkData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $sparkData[] = (int) ($byDay[$date] ?? 0);
        }

        // Stok
        $lowStock = Product::active()->lowStock()->orderBy('stock')->limit(5)->get();
        $outStock = Product::active()->outOfStock()->limit(5)->get();
        $expiring = Product::active()->expiringSoon(30)->orderBy('expiry_date')->limit(5)->get();

        $totalProducts = Product::active()->count();
        $needsAttention = $lowStock->count() + $outStock->count();

        // Top 7 hari
        $top = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', $tenantId)
            ->whereDate('sales.created_at', '>=', now()->subDays(7))
            ->selectRaw('sale_items.product_name, SUM(sale_items.quantity) as qty')
            ->groupBy('sale_items.product_name')
            ->orderByDesc('qty')
            ->limit(5)
            ->get();

        $topMax = (int) ($top->max('qty') ?: 1);

        // Transaksi terakhir
        $recent = Sale::with('user')->latest()->limit(5)->get();

        // Greeting time-aware
        $hour = now()->hour;
        if ($hour < 11) {
            $greeting = 'Selamat pagi';
            $greetingEmoji = '☀️';
        } elseif ($hour < 15) {
            $greeting = 'Selamat siang';
            $greetingEmoji = '🌤️';
        } elseif ($hour < 18) {
            $greeting = 'Selamat sore';
            $greetingEmoji = '🌅';
        } else {
            $greeting = 'Selamat malam';
            $greetingEmoji = '🌙';
        }

        return compact(
            'totalToday', 'countToday', 'profitToday', 'avgTx', 'delta',
            'sparkData', 'lowStock', 'outStock', 'expiring', 'top', 'topMax',
            'totalProducts', 'needsAttention', 'recent',
            'greeting', 'greetingEmoji'
        );
    }
};
?>

<div class="space-y-5 pb-4">

    {{-- ===== STYLES KHUSUS DASHBOARD ===== --}}
    <style>
        .dash-reveal { opacity: 0; transform: translateY(10px); transition: opacity .55s cubic-bezier(.22,1,.36,1), transform .55s cubic-bezier(.22,1,.36,1); }
        .dash-reveal.is-visible { opacity: 1; transform: translateY(0); }
        .dash-reveal-1 { transition-delay: .04s; }
        .dash-reveal-2 { transition-delay: .10s; }
        .dash-reveal-3 { transition-delay: .16s; }
        .dash-reveal-4 { transition-delay: .22s; }
        .dash-reveal-5 { transition-delay: .28s; }
        .dash-reveal-6 { transition-delay: .34s; }

        /* Hero card dengan grain halus + spotlight */
        .hero-card {
            background:
                radial-gradient(at 80% 0%, rgba(255,255,255,0.18) 0px, transparent 50%),
                linear-gradient(135deg, #16a34a 0%, #15803d 100%);
        }

        /* Bar progres animasi masuk */
        .bar-fill {
            transform: scaleX(0);
            transform-origin: left;
            animation: barIn .8s cubic-bezier(.22,1,.36,1) forwards;
        }
        @keyframes barIn { to { transform: scaleX(1); } }

        @media (prefers-reduced-motion: reduce) {
            .dash-reveal { opacity: 1; transform: none; transition: none; }
            .bar-fill { animation: none; transform: scaleX(1); }
        }
    </style>

    {{-- ===== Greeting + Tanggal ===== --}}
    <div class="dash-reveal flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[22px] font-semibold leading-tight">
                {{ $greeting }}, {{ explode(' ', auth()->user()->name)[0] }} <span class="inline-block">{{ $greetingEmoji }}</span>
            </h1>
            <p class="text-muted text-sm mt-0.5">{{ now()->translatedFormat('l, d F Y') }}</p>
        </div>
        <div class="shrink-0 text-right">
            <div class="text-[10px] text-muted">Barang aktif</div>
            <div class="font-semibold text-sm">{{ $totalProducts }}</div>
        </div>
    </div>

    {{-- ===== HERO CARD: Penjualan Hari Ini ===== --}}
    <div class="dash-reveal dash-reveal-1 relative rounded-2xl hero-card text-white p-5 shadow-lg shadow-primary/20 overflow-hidden"
         x-data="{ total: 0, profit: 0 }"
         x-init="
            let animate = (prop, to, dur) => {
                let start = performance.now(), from = 0;
                let step = (now) => {
                    let t = Math.min(1, (now - start)/dur);
                    let eased = 1 - Math.pow(1 - t, 3);
                    this[prop] = Math.round(from + (to - from) * eased);
                    if (t < 1) requestAnimationFrame(step);
                };
                requestAnimationFrame(step);
            };
            animate('total', {{ $totalToday }}, 1100);
            animate('profit', {{ max(0, (int) $profitToday) }}, 1300);
         ">

        {{-- Dekorasi halus --}}
        <div class="absolute -top-10 -right-10 w-40 h-40 rounded-full bg-white/10 blur-2xl"></div>

        <div class="relative flex items-start justify-between">
            <div>
                <div class="text-[12px] opacity-85 font-medium">Penjualan Hari Ini</div>
                <div class="text-[32px] font-semibold mt-1 leading-none tracking-tight"
                     x-text="'Rp ' + total.toLocaleString('id-ID')"></div>
            </div>

            @if($delta !== null)
                @php
                    $deltaPositive = $delta >= 0;
                @endphp
                <div class="flex items-center gap-1 text-[11px] font-medium px-2 py-1 rounded-full
                            {{ $deltaPositive ? 'bg-white/20 text-white' : 'bg-warning/30 text-white' }}">
                    @if($deltaPositive)
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 14l6-6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @else
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 10l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    @endif
                    {{ abs($delta) }}%
                </div>
            @endif
        </div>

        {{-- Sparkline 7 hari --}}
        @php
            $max = max($sparkData) ?: 1;
            $w = 140; $h = 36;
            $step = count($sparkData) > 1 ? ($w / (count($sparkData) - 1)) : 0;
            $points = [];
            foreach ($sparkData as $i => $v) {
                $x = round($i * $step, 1);
                $y = round($h - ($v / $max) * $h, 1);
                $points[] = "$x,$y";
            }
            $linePath = 'M' . implode(' L', $points);
            $areaPath = $linePath . " L$w,$h L0,$h Z";
        @endphp

        <div class="relative mt-4 flex items-end justify-between gap-4">
            <div class="text-[11px] opacity-85">
                vs kemarin
                <div class="text-white font-medium text-xs mt-0.5">7 hari terakhir</div>
            </div>
            <svg viewBox="0 0 {{ $w }} {{ $h }}" class="w-[140px] h-9" preserveAspectRatio="none">
                <defs>
                    <linearGradient id="sparkGrad" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="white" stop-opacity="0.35"/>
                        <stop offset="100%" stop-color="white" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <path d="{{ $areaPath }}" fill="url(#sparkGrad)"/>
                <path d="{{ $linePath }}" fill="none" stroke="white" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                @if(! empty($points))
                    @php $last = end($points); [$lx, $ly] = explode(',', $last); @endphp
                    <circle cx="{{ $lx }}" cy="{{ $ly }}" r="2.5" fill="white"/>
                @endif
            </svg>
        </div>

        {{-- Mini metrics row --}}
        <div class="relative mt-4 pt-4 border-t border-white/20 grid grid-cols-3 gap-2 text-[11px]">
            <div>
                <div class="opacity-80">Transaksi</div>
                <div class="font-semibold text-sm">{{ $countToday }}</div>
            </div>
            <div>
                <div class="opacity-80">Rata-rata</div>
                <div class="font-semibold text-sm">Rp {{ number_format($avgTx, 0, ',', '.') }}</div>
            </div>
            <div>
                <div class="opacity-80">Untung</div>
                <div class="font-semibold text-sm" x-text="'Rp ' + profit.toLocaleString('id-ID')"></div>
            </div>
        </div>
    </div>

    {{-- ===== Quick Actions ===== --}}
    <div class="dash-reveal dash-reveal-2 grid grid-cols-2 gap-2">
        <a href="{{ route('pos') }}" wire:navigate
           class="tap group rounded-xl bg-primary text-white p-4 flex items-center gap-3 shadow-md shadow-primary/15 hover:shadow-primary/25 transition">
            <div class="w-11 h-11 rounded-lg bg-white/15 flex items-center justify-center group-hover:scale-110 transition-transform">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><path d="M3 4h2l2.4 11.2a2 2 0 0 0 2 1.6h7.6a2 2 0 0 0 1.95-1.55L21 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/></svg>
            </div>
            <div class="min-w-0 flex-1">
                <div class="font-semibold text-[15px]">Mulai Jual</div>
                <div class="text-xs opacity-90">Transaksi baru</div>
            </div>
            <svg class="w-4 h-4 opacity-70 group-hover:translate-x-1 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <a href="{{ route('products') }}" wire:navigate
           class="tap group rounded-xl bg-surface border border-line p-4 flex items-center gap-3 hover:border-info/30 hover:shadow-sm transition">
            <div class="w-11 h-11 rounded-lg bg-info/10 text-info flex items-center justify-center group-hover:scale-110 transition-transform">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><path d="M3 7.5 12 3l9 4.5v9L12 21l-9-4.5z M3 7.5 12 12l9-4.5 M12 12v9" stroke-linejoin="round" stroke-linecap="round"/></svg>
            </div>
            <div class="min-w-0 flex-1">
                <div class="font-semibold text-[15px]">Kelola Barang</div>
                <div class="text-xs text-muted">{{ $totalProducts }} aktif</div>
            </div>
        </a>
    </div>

    {{-- ===== Perlu Perhatian ===== --}}
    <div class="dash-reveal dash-reveal-3 rounded-xl bg-surface border border-line overflow-hidden">
        <div class="px-4 py-3 border-b border-line flex items-center justify-between">
            <div class="flex items-center gap-2">
                <div class="font-semibold">Perlu Perhatian</div>
                @if($needsAttention > 0)
                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-warning/15 text-warning font-bold">{{ $needsAttention }}</span>
                @endif
            </div>
            @if($needsAttention > 0)
                <a href="{{ route('products') }}" wire:navigate class="text-primary text-sm font-medium hover:underline">Lihat</a>
            @endif
        </div>

        @if($outStock->isEmpty() && $lowStock->isEmpty())
            <div class="px-4 py-8 text-center">
                <div class="text-3xl mb-1">✨</div>
                <div class="text-sm font-medium">Aman terkendali</div>
                <div class="text-xs text-muted mt-0.5">Semua stok dalam batas wajar</div>
            </div>
        @else
            <div class="divide-y divide-line">
                @foreach($outStock as $p)
                    <div class="px-4 py-3 flex items-center gap-3">
                        <div class="w-2 h-2 rounded-full bg-danger flex-shrink-0"></div>
                        <div class="min-w-0 flex-1">
                            <div class="font-medium text-[14px] truncate">{{ $p->name }}</div>
                            <div class="text-xs text-danger font-medium">Habis · perlu restok</div>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded-full bg-danger/10 text-danger font-bold tracking-wide">HABIS</span>
                    </div>
                @endforeach

                @foreach($lowStock as $p)
                    @php
                        $pctFull = $p->min_stock > 0 ? min(100, round(($p->stock / $p->min_stock) * 100)) : 50;
                    @endphp
                    <div class="px-4 py-3">
                        <div class="flex items-center gap-3">
                            <div class="w-2 h-2 rounded-full bg-warning flex-shrink-0"></div>
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-[14px] truncate">{{ $p->name }}</div>
                                <div class="text-xs text-warning font-medium">Sisa {{ $p->stock }} {{ $p->unit }} dari min {{ $p->min_stock }}</div>
                            </div>
                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-warning/10 text-warning font-bold tracking-wide">MENIPIS</span>
                        </div>
                        <div class="mt-2 h-1.5 bg-surface-soft rounded-full overflow-hidden">
                            <div class="bar-fill h-full bg-warning rounded-full" style="width: {{ $pctFull }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ===== Barang Laris (7 hari) ===== --}}
    @if($top->isNotEmpty())
        <div class="dash-reveal dash-reveal-4 rounded-xl bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center justify-between">
                <div class="font-semibold">Barang Laris</div>
                <span class="text-xs text-muted">7 hari</span>
            </div>
            <div class="px-4 py-3 space-y-3">
                @foreach($top as $i => $row)
                    @php
                        $pct = $topMax > 0 ? round(($row->qty / $topMax) * 100) : 0;
                        $medal = ['🥇', '🥈', '🥉'][$i] ?? null;
                    @endphp
                    <div>
                        <div class="flex items-center justify-between text-sm mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                @if($medal)
                                    <span class="text-base leading-none shrink-0">{{ $medal }}</span>
                                @else
                                    <span class="w-5 h-5 rounded-full bg-surface-soft text-muted flex items-center justify-center text-[10px] font-bold shrink-0">{{ $i + 1 }}</span>
                                @endif
                                <span class="font-medium truncate">{{ $row->product_name }}</span>
                            </div>
                            <span class="text-muted text-sm font-medium shrink-0">{{ (int) $row->qty }} pcs</span>
                        </div>
                        <div class="h-1.5 bg-surface-soft rounded-full overflow-hidden">
                            <div class="bar-fill h-full bg-primary rounded-full" style="width: {{ $pct }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ===== Hampir Expired ===== --}}
    @if($expiring->isNotEmpty())
        <div class="dash-reveal dash-reveal-5 rounded-xl bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center gap-2">
                <span class="text-base">⏰</span>
                <div class="font-semibold">Hampir Expired</div>
            </div>
            <div class="divide-y divide-line">
                @foreach($expiring as $p)
                    @php
                        $daysLeft = (int) max(0, now()->startOfDay()->diffInDays($p->expiry_date->startOfDay(), false));
                        $urgent = $daysLeft <= 7;
                    @endphp
                    <div class="px-4 py-3 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-medium text-[14px] truncate">{{ $p->name }}</div>
                            <div class="text-xs {{ $urgent ? 'text-danger' : 'text-warning' }}">
                                {{ $p->expiry_date->translatedFormat('d M Y') }} · {{ $daysLeft }} hari lagi
                            </div>
                        </div>
                        <span class="text-[10px] px-2 py-0.5 rounded-full font-bold tracking-wide
                            {{ $urgent ? 'bg-danger/10 text-danger' : 'bg-warning/10 text-warning' }}">
                            {{ $urgent ? 'URGENT' : 'PERHATIAN' }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ===== Transaksi Terakhir ===== --}}
    @if($recent->isNotEmpty())
        <div class="dash-reveal dash-reveal-6 rounded-xl bg-surface border border-line overflow-hidden">
            <div class="px-4 py-3 border-b border-line flex items-center justify-between">
                <div class="font-semibold">Transaksi Terakhir</div>
                <a href="{{ route('reports') }}" wire:navigate class="text-primary text-sm font-medium hover:underline">Semua</a>
            </div>
            <div class="divide-y divide-line">
                @foreach($recent as $s)
                    <a href="{{ route('sales.detail', $s->id) }}" wire:navigate
                       class="tap flex items-center gap-3 px-4 py-3 hover:bg-surface-soft transition-colors">
                        <div class="w-9 h-9 rounded-lg bg-primary/10 text-primary flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="font-medium text-[14px] truncate">{{ $s->invoice_number }}</div>
                            <div class="text-xs text-muted">
                                {{ $s->created_at->diffForHumans() }} · {{ $s->user?->name ?? '—' }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-semibold text-sm text-primary">Rp {{ number_format($s->total_amount, 0, ',', '.') }}</div>
                            @if($s->debt_amount > 0)
                                <div class="text-[10px] text-warning font-medium">Hutang</div>
                            @else
                                <div class="text-[10px] text-muted">{{ $s->payment_method }}</div>
                            @endif
                        </div>
                        <svg class="w-4 h-4 text-muted shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ===== Empty state global jika belum ada transaksi sama sekali ===== --}}
    @if($recent->isEmpty() && $top->isEmpty() && $totalToday === 0)
        <div class="dash-reveal dash-reveal-6 rounded-xl bg-info/5 border border-info/20 p-6 text-center">
            <div class="text-4xl mb-2">🏪</div>
            <div class="font-semibold text-[15px]">Toko belum ramai hari ini</div>
            <div class="text-xs text-muted mt-1 max-w-xs mx-auto">Mulai catat transaksi pertama Anda dan dashboard ini akan terisi otomatis.</div>
            <a href="{{ route('pos') }}" wire:navigate
               class="tap mt-4 inline-flex h-10 px-4 rounded-md bg-primary text-white text-sm font-semibold items-center gap-1.5">
                Mulai Jualan
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        </div>
    @endif

    {{-- ===== Reveal-on-scroll observer ===== --}}
    <script>
        (function () {
            const els = document.querySelectorAll('.dash-reveal');
            if (!('IntersectionObserver' in window)) {
                els.forEach(el => el.classList.add('is-visible'));
                return;
            }
            const io = new IntersectionObserver((entries) => {
                entries.forEach(e => {
                    if (e.isIntersecting) {
                        e.target.classList.add('is-visible');
                        io.unobserve(e.target);
                    }
                });
            }, { threshold: 0.08, rootMargin: '0px 0px -30px 0px' });
            els.forEach(el => io.observe(el));
        })();
    </script>
</div>

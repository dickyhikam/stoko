<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Beranda')]
class extends Component
{
    public function with(): array
    {
        $tenantId = TenantContext::id();
        $today = now()->startOfDay();
        $canSeeProfit = TenantContext::hasRole(['owner', 'admin']);
        $canManageOperations = TenantContext::hasRole(['owner', 'admin']);

        // Hari ini
        // Transaksi void tidak dihitung di angka mana pun
        $todaySales = Sale::completed()->whereDate('created_at', $today)->get();
        $totalToday = (int) $todaySales->sum('total_amount');
        $countToday = $todaySales->count();
        $avgTx = $countToday > 0 ? (int) round($totalToday / $countToday) : 0;

        $profitToday = 0;
        if ($canSeeProfit) {
            $profitToday = (int) SaleItem::query()
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.tenant_id', $tenantId)
                ->where('sales.status', Sale::STATUS_COMPLETED)
                ->whereDate('sales.created_at', $today)
                ->selectRaw('SUM((sale_items.selling_price - sale_items.purchase_price) * sale_items.quantity) as profit')
                ->value('profit') ?? 0;
        }

        // Kemarin (untuk delta)
        $totalYesterday = (int) Sale::completed()->whereDate('created_at', now()->subDay())->sum('total_amount');
        $delta = null;
        if ($totalYesterday > 0) {
            $delta = (int) round((($totalToday - $totalYesterday) / $totalYesterday) * 100);
        } elseif ($totalToday > 0) {
            $delta = 100; // muncul dari nol
        }

        // Sparkline 7 hari (termasuk hari ini)
        $byDay = Sale::completed()->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as d, SUM(total_amount) as total')
            ->groupBy('d')
            ->pluck('total', 'd');

        $sparkData = [];
        $dayLabels = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $sparkData[] = (int) ($byDay[$day->toDateString()] ?? 0);
            $dayLabels[] = $i === 0 ? 'Hari ini' : $day->translatedFormat('D');
        }

        // Per jam hari ini (dari data yang sudah dimuat; tanpa fungsi SQL khusus DB)
        $byHour = $todaySales->groupBy(fn ($s) => (int) $s->created_at->format('G'))->map->sum('total_amount');
        $fromHour = min(6, $byHour->keys()->min() ?? 6);
        $toHour = max(22, $byHour->keys()->max() ?? 22, (int) now()->format('G'));
        $hourly = collect(range($fromHour, $toHour))->map(fn ($h) => ['h' => $h, 'total' => (int) ($byHour[$h] ?? 0)]);
        $hourMax = max(1, $hourly->max('total'));
        $peakHour = $byHour->isNotEmpty() ? $byHour->sortDesc()->keys()->first() : null;

        // Metode bayar hari ini (urutan tetap: warna mengikuti metode, bukan peringkat)
        // Ojol (GoFood/GrabFood/ShopeeFood) digabung jadi satu: uangnya masuk lewat aplikasi
        $ojol = array_keys(\App\Models\SalesChannel::CODES);
        $methods = collect(['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'kartu' => 'Kartu', 'hutang' => 'Hutang', 'ojol' => 'Ojol'])
            ->map(function ($label, $key) use ($todaySales, $ojol) {
                $rows = $key === 'ojol' ? $todaySales->whereIn('payment_method', $ojol) : $todaySales->where('payment_method', $key);
                return ['key' => $key, 'label' => $label, 'total' => (int) $rows->sum('total_amount'), 'count' => $rows->count()];
            })
            // Metode yang jarang dipakai hanya muncul kalau ada transaksinya hari ini
            ->filter(fn ($m) => ! in_array($m['key'], ['ojol', 'transfer', 'kartu'], true) || $m['count'] > 0)
            ->values();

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
            ->where('sales.status', Sale::STATUS_COMPLETED)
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
            'sparkData', 'dayLabels', 'hourly', 'hourMax', 'peakHour', 'methods', 'lowStock', 'outStock', 'expiring', 'top', 'topMax',
            'totalProducts', 'needsAttention', 'recent',
            'greeting', 'greetingEmoji', 'canSeeProfit', 'canManageOperations'
        );
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $sellRoute = \App\Support\BusinessType::allows('fnb_cashier') ? 'fnb.cashier' : 'pos';
    $productTerm = \App\Support\BusinessType::term('product');

    // Grafik 7 hari (satu seri): koordinat dihitung di server, digambar ulang dengan animasi di browser
    $cw = 640; $ch = 150; $pad = 8;
    $smax = max(1, max($sparkData));
    $sx = fn ($i) => round($pad + $i * (($cw - 2 * $pad) / max(1, count($sparkData) - 1)), 1);
    $sy = fn ($v) => round($ch - 8 - ($v / $smax) * ($ch - 28), 1);
    $pts = collect($sparkData)->map(fn ($v, $i) => [$sx($i), $sy($v)]);
    $line = 'M'.$pts->map(fn ($p) => $p[0].','.$p[1])->implode(' L');
    $area = $line.' L'.$sx(count($sparkData) - 1).','.$ch.' L'.$sx(0).','.$ch.' Z';
    $week = array_sum($sparkData);
    $methodColor = ['tunai' => '#1baf7a', 'qris' => '#2a78d6', 'transfer' => '#7c5cdb', 'kartu' => '#5b6b7f', 'hutang' => '#eda100', 'ojol' => '#d0457a'];
    $methodTotal = max(1, $methods->sum('total'));
    $firstName = explode(' ', auth()->user()->name)[0];
@endphp

<div class="beranda space-y-4 lg:space-y-5 max-w-6xl mx-auto pb-4">
    <style>
        @keyframes b-rise { from { opacity: 0; transform: translateY(14px) scale(.985); } to { opacity: 1; transform: none; } }
        @keyframes b-draw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
        @keyframes b-fade { from { opacity: 0; } to { opacity: 1; } }
        @keyframes b-grow { from { transform: scaleY(0); } to { transform: scaleY(1); } }
        @keyframes b-bar { from { transform: scaleX(0); } to { transform: scaleX(1); } }
        @keyframes b-float { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-6px); } }
        @keyframes b-shine { from { transform: translateX(-120%) skewX(-18deg); } to { transform: translateX(260%) skewX(-18deg); } }
        .beranda .rise { opacity: 0; animation: b-rise .7s cubic-bezier(.22,1,.36,1) forwards; animation-delay: calc(var(--d, 0) * 70ms); }
        .beranda .draw { stroke-dasharray: 1; stroke-dashoffset: 1; animation: b-draw 1.4s .35s cubic-bezier(.65,0,.35,1) forwards; }
        .beranda .fade-late { opacity: 0; animation: b-fade .9s .9s ease forwards; }
        .beranda .grow { transform-origin: bottom; transform: scaleY(0); animation: b-grow .7s cubic-bezier(.22,1,.36,1) forwards; animation-delay: calc(.3s + var(--i, 0) * 35ms); }
        .beranda .bar { transform-origin: left; transform: scaleX(0); animation: b-bar .9s cubic-bezier(.22,1,.36,1) forwards; animation-delay: calc(.35s + var(--i, 0) * 80ms); }
        .beranda .float { animation: b-float 6s ease-in-out infinite; }
        .beranda .shine::after { content: ''; position: absolute; inset: 0; width: 40%; background: linear-gradient(90deg, transparent, rgba(255,255,255,.35), transparent); animation: b-shine 2.8s 1.2s ease-in-out infinite; }
        .beranda .lift { transition: transform .25s cubic-bezier(.22,1,.36,1), box-shadow .25s ease; }
        .beranda .lift:hover { transform: translateY(-3px); box-shadow: 0 18px 40px -18px rgba(12,38,41,.35); }
        @media (prefers-reduced-motion: reduce) {
            .beranda .rise, .beranda .fade-late { opacity: 1; animation: none; }
            .beranda .draw { stroke-dashoffset: 0; animation: none; }
            .beranda .grow, .beranda .bar { transform: none; animation: none; }
            .beranda .float, .beranda .shine::after { animation: none; }
        }
    </style>

    {{-- ===== Sapaan + aksi cepat ===== --}}
    <div class="rise flex flex-wrap items-end justify-between gap-3" style="--d:0">
        <div class="min-w-0">
            <div class="inline-flex items-center gap-2 h-7 px-2.5 rounded-full bg-white border border-forest-900/5 text-[12px] font-semibold text-forest-900/70"
                 x-data="{ t: '' }" x-init="const f = () => t = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); f(); setInterval(f, 15000)">
                <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-500"></span></span>
                {{ now()->translatedFormat('l, j F Y') }} · <span x-text="t"></span>
            </div>
            <h1 class="mt-2 text-[24px] sm:text-[30px] font-extrabold tracking-[-0.03em] leading-tight">
                {{ $greeting }}, {{ $firstName }} <span class="inline-block float">{{ $greetingEmoji }}</span>
            </h1>
            <p class="text-[13px] text-forest-900/50">Ini ringkasan {{ strtolower(\App\Support\BusinessType::term('store')) }} Anda hari ini.</p>
        </div>
        <div class="flex gap-2">
            @if($canManageOperations)
                <a href="{{ route('products') }}" wire:navigate class="tap lift h-11 px-4 rounded-2xl bg-white border border-forest-900/5 text-[13px] font-semibold inline-flex items-center gap-2">
                    <x-icon name="package" class="w-4 h-4" /> Kelola Barang
                </a>
            @endif
            <a href="{{ route($sellRoute) }}" wire:navigate class="tap lift relative overflow-hidden shine h-11 pl-4 pr-1.5 rounded-2xl bg-zest text-forest-900 text-[13px] font-bold inline-flex items-center gap-2.5">
                <x-icon name="cart" class="w-4 h-4" stroke="2.2" /> Mulai Jual
                <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="arrow-up-right" class="w-4 h-4" stroke="2.4" /></span>
            </a>
        </div>
    </div>

    {{-- Langkah awal untuk pemilik usaha baru --}}
    <livewire:guide.checklist :key="'guide-checklist'" />

    <div class="grid lg:grid-cols-12 gap-4 lg:gap-5">
        {{-- ===== Kartu utama: penjualan hari ini + grafik 7 hari ===== --}}
        <section class="rise lg:col-span-8 relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-5 sm:p-6 shadow-xl shadow-forest-900/20" style="--d:1" data-tour="home-today"
                 x-data="{
                    total: 0, profit: 0, count: 0, avg: 0, hover: null,
                    pts: @js($pts->values()), vals: @js($sparkData), days: @js($dayLabels),
                    run(prop, to, dur) { const s = performance.now(); const step = (n) => { const t = Math.min(1, (n - s) / dur); this[prop] = Math.round(to * (1 - Math.pow(1 - t, 3))); if (t < 1) requestAnimationFrame(step) }; requestAnimationFrame(step) },
                 }"
                 x-init="run('total', {{ $totalToday }}, 1200); run('count', {{ $countToday }}, 900); run('avg', {{ $avgTx }}, 1100); @if($canSeeProfit) run('profit', {{ max(0, (int) $profitToday) }}, 1400); @endif">
            <div class="pointer-events-none absolute -top-24 -right-16 w-80 h-80 rounded-full bg-zest/20 blur-3xl"></div>
            <div class="pointer-events-none absolute inset-0 opacity-[.07]" style="background-image: linear-gradient(rgba(255,255,255,.6) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.6) 1px, transparent 1px); background-size: 40px 40px; mask-image: radial-gradient(ellipse at 70% 0%, #000, transparent 70%);"></div>

            <div class="relative flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 text-[13px] font-semibold text-white/60">
                        <span class="w-7 h-7 rounded-lg bg-white/10 text-zest flex items-center justify-center"><x-icon name="wallet" class="w-4 h-4" /></span>
                        Penjualan hari ini
                    </div>
                    <div class="mt-3 text-[36px] sm:text-[46px] font-extrabold tracking-[-0.03em] leading-none tabular-nums" x-text="'Rp ' + total.toLocaleString('id-ID')">{{ $rp($totalToday) }}</div>
                    <div class="mt-2 text-[12px] text-white/50">7 hari terakhir {{ $rp($week) }}</div>
                </div>
                @if($delta !== null)
                    <span class="inline-flex items-center gap-1 h-8 px-3 rounded-full text-[12px] font-bold {{ $delta >= 0 ? 'bg-zest text-forest-900' : 'bg-rose-500 text-white' }}">
                        <x-icon :name="$delta >= 0 ? 'trend-up' : 'trend-down'" class="w-4 h-4" stroke="2.4" /> {{ $delta >= 0 ? '+' : '−' }}{{ abs($delta) }}% vs kemarin
                    </span>
                @endif
            </div>

            {{-- Grafik area 7 hari, dengan crosshair + tooltip saat disorot --}}
            <div class="mt-5" @mouseleave="hover = null">
              <div class="relative h-[150px]">
                <svg viewBox="0 0 {{ $cw }} {{ $ch }}" class="absolute inset-0 w-full h-full overflow-visible" preserveAspectRatio="none" role="img" aria-label="Grafik penjualan 7 hari terakhir">
                    <defs>
                        <linearGradient id="b-area" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#cdf065" stop-opacity=".35"/>
                            <stop offset="100%" stop-color="#cdf065" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    @foreach([0.25, 0.5, 0.75] as $g)
                        <line x1="0" x2="{{ $cw }}" y1="{{ round($ch * $g, 1) }}" y2="{{ round($ch * $g, 1) }}" stroke="rgba(255,255,255,.08)" stroke-dasharray="3 5" />
                    @endforeach
                    <path d="{{ $area }}" fill="url(#b-area)" class="fade-late" />
                    <path d="{{ $line }}" fill="none" stroke="#cdf065" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" pathLength="1" class="draw" />
                    {{-- Crosshair (x-if tidak bisa di dalam SVG; cukup digeser & disembunyikan) --}}
                    <line :x1="hover !== null ? pts[hover][0] : -20" :x2="hover !== null ? pts[hover][0] : -20" y1="0" y2="{{ $ch }}"
                          :stroke-opacity="hover !== null ? 1 : 0" stroke="rgba(255,255,255,.35)" stroke-dasharray="3 4" vector-effect="non-scaling-stroke" />
                </svg>
                {{-- Titik & area sorot (HTML supaya bulat walau SVG diregangkan) --}}
                @foreach($pts as $i => [$px, $py])
                    <div class="absolute top-0 bottom-0 cursor-crosshair" style="left: {{ ($px / $cw * 100) - (50 / count($sparkData)) }}%; width: {{ 100 / count($sparkData) }}%" @mouseenter="hover = {{ $i }}" @touchstart.passive="hover = {{ $i }}"></div>
                    <span class="pointer-events-none absolute -translate-x-1/2 -translate-y-1/2 rounded-full transition-all duration-200 fade-late"
                          :class="hover === {{ $i }} ? 'w-3.5 h-3.5 bg-white ring-2 ring-forest-900' : '{{ $loop->last ? 'w-3 h-3 bg-zest ring-2 ring-forest-900' : 'w-0 h-0 opacity-0' }}'"
                          style="left: {{ $px / $cw * 100 }}%; top: {{ $py / $ch * 100 }}%"></span>
                @endforeach
                <div x-show="hover !== null" x-cloak x-transition.opacity.duration.150ms
                     class="pointer-events-none absolute -top-2 z-10 -translate-x-1/2 -translate-y-full rounded-xl bg-white text-forest-900 px-3 py-2 shadow-xl whitespace-nowrap"
                     :style="hover !== null && `left: ${Math.min(90, Math.max(10, pts[hover][0] / {{ $cw }} * 100))}%`">
                    <div class="text-[11px] font-semibold text-forest-900/50" x-text="days[hover]"></div>
                    <div class="text-[14px] font-extrabold tabular-nums" x-text="'Rp ' + (vals[hover] ?? 0).toLocaleString('id-ID')"></div>
                </div>
              </div>
                <div class="mt-3 flex justify-between text-[11px] font-medium text-white/45">
                    @foreach($dayLabels as $i => $d)
                        <span class="{{ $loop->last ? 'text-zest font-semibold' : '' }}" :class="hover === {{ $i }} && 'text-white'">{{ $d }}</span>
                    @endforeach
                </div>
            </div>

            <div class="relative mt-5 pt-4 border-t border-white/10 grid {{ $canSeeProfit ? 'grid-cols-3' : 'grid-cols-2' }} gap-3">
                <div>
                    <div class="text-[11px] text-white/50">Transaksi</div>
                    <div class="mt-0.5 text-[18px] font-bold tabular-nums" x-text="count.toLocaleString('id-ID')">{{ $countToday }}</div>
                </div>
                <div>
                    <div class="text-[11px] text-white/50">Rata-rata / transaksi</div>
                    <div class="mt-0.5 text-[18px] font-bold tabular-nums" x-text="'Rp ' + avg.toLocaleString('id-ID')">{{ $rp($avgTx) }}</div>
                </div>
                @if($canSeeProfit)
                    <div>
                        <div class="text-[11px] text-white/50">Untung (perkiraan)</div>
                        <div class="mt-0.5 text-[18px] font-bold tabular-nums text-zest" x-text="'Rp ' + profit.toLocaleString('id-ID')">{{ $rp($profitToday) }}</div>
                    </div>
                @endif
            </div>
        </section>

        {{-- ===== Kolom kanan: per jam + metode bayar ===== --}}
        <div class="lg:col-span-4 grid sm:grid-cols-2 lg:grid-cols-1 gap-4 lg:gap-5">
            <section class="rise lift rounded-[24px] bg-white border border-forest-900/5 p-5" style="--d:2" x-data="{ hv: null }">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="clock" class="w-[18px] h-[18px]" /></span>
                        <span class="font-semibold text-[14px]">Ramai per jam</span>
                    </div>
                    @if($peakHour !== null)
                        <span class="text-[11px] font-semibold px-2 py-1 rounded-full bg-zest-soft text-forest-800">Puncak {{ sprintf('%02d.00', $peakHour) }}</span>
                    @endif
                </div>
                <div class="relative mt-4 h-28 flex items-end gap-[3px]" @mouseleave="hv = null">
                    @if($countToday === 0)
                        <div class="absolute inset-0 z-10 flex items-center justify-center text-[12px] text-forest-900/45">Belum ada transaksi hari ini</div>
                    @endif
                    @foreach($hourly as $i => $row)
                        @php $hpct = $row['total'] > 0 ? max(6, (int) round($row['total'] / $hourMax * 100)) : 3; $isNow = $row['h'] === (int) now()->format('G'); @endphp
                        <div class="relative flex-1 h-full flex items-end cursor-default" @mouseenter="hv = {{ $i }}">
                            <div class="grow w-full rounded-t-[4px] {{ $row['total'] > 0 ? ($isNow ? 'bg-zest' : 'bg-forest-900') : 'bg-forest-900/10' }}"
                                 :class="hv === {{ $i }} && 'opacity-80'" style="height: {{ $hpct }}%; --i: {{ $i }}"></div>
                            <div x-show="hv === {{ $i }}" x-cloak class="pointer-events-none absolute bottom-full left-1/2 -translate-x-1/2 mb-1.5 z-10 rounded-lg bg-forest-900 text-white px-2 py-1 text-[11px] whitespace-nowrap shadow-lg">
                                <b>{{ sprintf('%02d.00', $row['h']) }}</b> · {{ $rp($row['total']) }}
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1.5 flex justify-between text-[10px] text-forest-900/40 font-medium">
                    <span>{{ sprintf('%02d.00', $hourly->first()['h']) }}</span><span>{{ sprintf('%02d.00', $hourly->last()['h']) }}</span>
                </div>
            </section>

            <section class="rise lift rounded-[24px] bg-white border border-forest-900/5 p-5" style="--d:3">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="card" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">Metode bayar hari ini</span>
                </div>
                {{-- Bar bertumpuk dengan celah 2px; warna mengikuti metode, label & angka selalu tampil --}}
                <div class="mt-4 h-3 flex gap-[2px] rounded-full overflow-hidden bg-canvas" role="img" aria-label="Pembagian metode bayar hari ini">
                    @foreach($methods as $i => $m)
                        @if($m['total'] > 0)
                            <div class="bar h-full first:rounded-l-full last:rounded-r-full" style="width: {{ $m['total'] / $methodTotal * 100 }}%; background: {{ $methodColor[$m['key']] }}; --i: {{ $i }}" title="{{ $m['label'] }} {{ $rp($m['total']) }}"></div>
                        @endif
                    @endforeach
                </div>
                @if($countToday === 0)
                    <p class="mt-2 text-[12px] text-forest-900/45">Terisi otomatis setelah transaksi pertama hari ini.</p>
                @endif
                <ul class="mt-4 space-y-2.5">
                    @foreach($methods as $m)
                        <li class="flex items-center gap-2.5 text-[13px]">
                            <span class="w-2.5 h-2.5 rounded-full shrink-0" style="background: {{ $methodColor[$m['key']] }}"></span>
                            <span class="flex-1 text-forest-900/70">{{ $m['label'] }} <span class="text-forest-900/40">· {{ $m['count'] }}x</span></span>
                            <span class="font-semibold tabular-nums">{{ $rp($m['total']) }}</span>
                            <span class="w-10 text-right text-[11px] text-forest-900/45 tabular-nums">{{ (int) round($m['total'] / $methodTotal * 100) }}%</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>

        {{-- ===== Perlu perhatian ===== --}}
        <section class="rise lift lg:col-span-6 rounded-[24px] bg-white border border-forest-900/5 overflow-hidden" style="--d:4">
            <div class="px-5 pt-5 pb-3 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl {{ $needsAttention ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center"><x-icon :name="$needsAttention ? 'alert' : 'check'" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">Perlu perhatian</span>
                    @if($needsAttention)<span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">{{ $needsAttention }}</span>@endif
                </div>
                @if($needsAttention && $canManageOperations)
                    <a href="{{ route('products') }}" wire:navigate class="text-[12px] font-semibold text-forest-900/50 hover:text-forest-900">Lihat semua</a>
                @endif
            </div>
            @if($outStock->isEmpty() && $lowStock->isEmpty())
                <div class="px-5 pb-6 pt-2 text-center">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center float"><x-icon name="sparkles" class="w-6 h-6" /></div>
                    <div class="mt-3 text-[14px] font-semibold">Stok aman terkendali</div>
                    <div class="text-[12px] text-forest-900/50">Semua {{ strtolower($productTerm) }} di atas batas minimum.</div>
                </div>
            @else
                <ul class="px-3 pb-3 space-y-1">
                    @foreach($outStock as $p)
                        <li class="flex items-center gap-3 rounded-2xl px-2.5 py-2.5 hover:bg-canvas transition">
                            <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 font-bold flex items-center justify-center text-[13px]">{{ mb_strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                            <div class="flex-1 min-w-0">
                                <div class="text-[13px] font-semibold truncate">{{ $p->name }}</div>
                                <div class="text-[11px] text-rose-600 font-medium">Habis · perlu restok</div>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-50 text-rose-600">HABIS</span>
                        </li>
                    @endforeach
                    @foreach($lowStock as $i => $p)
                        @php $pctFull = $p->min_stock > 0 ? min(100, (int) round(($p->stock / $p->min_stock) * 100)) : 50; @endphp
                        <li class="rounded-2xl px-2.5 py-2.5 hover:bg-canvas transition">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-xl bg-amber-50 text-amber-700 font-bold flex items-center justify-center text-[13px]">{{ mb_strtoupper(mb_substr($p->name, 0, 1)) }}</span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[13px] font-semibold truncate">{{ $p->name }}</div>
                                    <div class="text-[11px] text-amber-700 font-medium">Sisa {{ $p->stock }} {{ $p->unit }} dari min. {{ $p->min_stock }}</div>
                                </div>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-700">MENIPIS</span>
                            </div>
                            <div class="mt-2 ml-12 h-1.5 rounded-full bg-canvas overflow-hidden">
                                <div class="bar h-full rounded-full bg-amber-400" style="width: {{ $pctFull }}%; --i: {{ $i }}"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- ===== Paling laris ===== --}}
        <section class="rise lift lg:col-span-6 rounded-[24px] bg-white border border-forest-900/5 p-5" style="--d:5">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-zest-soft text-forest-900 flex items-center justify-center"><x-icon name="flame" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">{{ $productTerm }} paling laris</span>
                </div>
                <span class="text-[11px] font-semibold text-forest-900/45">7 hari</span>
            </div>
            @if($top->isEmpty())
                <div class="mt-6 text-center text-[13px] text-forest-900/50">Belum ada penjualan minggu ini.</div>
            @else
                <ol class="mt-4 space-y-3.5">
                    @foreach($top as $i => $row)
                        @php $pct = (int) round(($row->qty / $topMax) * 100); @endphp
                        <li>
                            <div class="flex items-center gap-3 text-[13px]">
                                <span class="w-7 h-7 shrink-0 rounded-lg flex items-center justify-center text-[12px] font-extrabold {{ $i === 0 ? 'bg-forest-900 text-zest' : 'bg-canvas text-forest-900/60' }}">{{ $i + 1 }}</span>
                                <span class="flex-1 font-semibold truncate">{{ $row->product_name }}</span>
                                <span class="font-semibold tabular-nums">{{ (int) $row->qty }}<span class="text-forest-900/40 font-normal"> terjual</span></span>
                            </div>
                            <div class="mt-1.5 ml-10 h-1.5 rounded-full bg-canvas overflow-hidden">
                                <div class="bar h-full rounded-full {{ $i === 0 ? 'bg-forest-900' : 'bg-forest-900/40' }}" style="width: {{ $pct }}%; --i: {{ $i }}"></div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        {{-- ===== Transaksi terakhir ===== --}}
        <section class="rise lift {{ $expiring->isNotEmpty() ? 'lg:col-span-7' : 'lg:col-span-12' }} rounded-[24px] bg-white border border-forest-900/5 overflow-hidden" style="--d:6">
            <div class="px-5 pt-5 pb-3 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="receipt" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">Transaksi terakhir</span>
                </div>
                @if($canManageOperations && $recent->isNotEmpty())
                    <a href="{{ route('reports') }}" wire:navigate class="text-[12px] font-semibold text-forest-900/50 hover:text-forest-900">Semua</a>
                @endif
            </div>
            @if($recent->isEmpty())
                <div class="px-5 pb-6 pt-1 text-center">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-900 flex items-center justify-center float"><x-icon name="cart" class="w-6 h-6" /></div>
                    <div class="mt-3 text-[14px] font-semibold">Belum ada transaksi</div>
                    <div class="text-[12px] text-forest-900/50">Catat penjualan pertama dan Beranda akan terisi otomatis.</div>
                    <a href="{{ route($sellRoute) }}" wire:navigate class="tap mt-4 inline-flex h-10 px-4 rounded-xl bg-forest-900 text-white text-[13px] font-semibold items-center gap-1.5">Mulai Jualan <x-icon name="arrow-up-right" class="w-4 h-4" /></a>
                </div>
            @else
                <ul class="px-3 pb-3">
                    @foreach($recent as $s)
                        @php [$mLabel, $mColor] = [\App\Models\Sale::paymentLabel($s->payment_method), $methodColor[$s->payment_method] ?? (isset(\App\Models\SalesChannel::CODES[$s->payment_method]) ? $methodColor['ojol'] : '#94a3b8')]; @endphp
                        <li>
                            <a href="{{ route('sales.detail', $s->id) }}" wire:navigate class="group flex items-center gap-3 rounded-2xl px-2.5 py-2.5 hover:bg-canvas transition">
                                <span class="w-9 h-9 rounded-xl {{ $s->status === 'void' ? 'bg-rose-50 text-rose-600' : 'bg-forest-900 text-zest' }} flex items-center justify-center"><x-icon :name="$s->status === 'void' ? 'x' : 'check'" class="w-4 h-4" stroke="2.4" /></span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[13px] font-semibold truncate">{{ $s->invoice_number }} @if($s->status === 'void')<span class="text-[10px] text-rose-600">dibatalkan</span>@endif</div>
                                    <div class="text-[11px] text-forest-900/50 truncate">{{ $s->created_at->diffForHumans() }} · {{ $s->user?->name ?? '—' }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-[13px] font-bold tabular-nums {{ $s->status === 'void' ? 'line-through text-forest-900/40' : '' }}">{{ $rp($s->total_amount) }}</div>
                                    <div class="text-[11px] text-forest-900/50 inline-flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full" style="background: {{ $mColor }}"></span>{{ $mLabel }}</div>
                                </div>
                                <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/25 group-hover:translate-x-0.5 transition" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        {{-- ===== Hampir kedaluwarsa ===== --}}
        @if($expiring->isNotEmpty())
            <section class="rise lift lg:col-span-5 rounded-[24px] bg-white border border-forest-900/5 overflow-hidden" style="--d:7">
                <div class="px-5 pt-5 pb-3 flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center"><x-icon name="hourglass" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">Hampir kedaluwarsa</span>
                </div>
                <ul class="px-3 pb-3 space-y-1">
                    @foreach($expiring as $p)
                        @php $daysLeft = (int) max(0, now()->startOfDay()->diffInDays($p->expiry_date->startOfDay(), false)); $urgent = $daysLeft <= 7; @endphp
                        <li class="flex items-center gap-3 rounded-2xl px-2.5 py-2.5 hover:bg-canvas transition">
                            <div class="w-11 shrink-0 text-center rounded-xl {{ $urgent ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-700' }} py-1">
                                <div class="text-[15px] font-extrabold leading-none">{{ $daysLeft }}</div>
                                <div class="text-[9px] font-semibold">hari</div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-[13px] font-semibold truncate">{{ $p->name }}</div>
                                <div class="text-[11px] text-forest-900/50">Kedaluwarsa {{ $p->expiry_date->translatedFormat('j M Y') }}</div>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $urgent ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-700' }}">{{ $urgent ? 'SEGERA' : 'PERHATIAN' }}</span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    {{-- Paket Gratis: satu slot iklan di bawah ringkasan --}}
    <livewire:ads.slot placement="dashboard" :key="'ad-dashboard'" />

    {{-- Pengingat penilaian untuk pemilik (jadwal diatur di panel admin › Testimoni) --}}
    <livewire:review.prompt :key="'review-prompt'" />

    {{-- Tur sambutan, sekali per pengguna --}}
    @include('partials.guide.home-tour')
</div>

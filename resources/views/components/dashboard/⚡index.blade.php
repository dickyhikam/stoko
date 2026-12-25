<?php

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\SalesReport;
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
        $todaySales = Sale::completed()->paidBetween($today, now()->endOfDay())->get();
        $totalToday = (int) $todaySales->sum('total_amount');
        $countToday = $todaySales->count();
        $avgTx = $countToday > 0 ? (int) round($totalToday / $countToday) : 0;

        $profitToday = 0;
        $costGap = ['priced' => 0, 'missing' => 0];
        if ($canSeeProfit) {
            $profitToday = SalesReport::profit([$tenantId], now()->startOfDay(), now()->endOfDay())[$tenantId] ?? 0;
            // Sama dengan Laporan: tanpa harga modal, untung = omzet dan menyesatkan
            $costGap = SalesReport::costGaps([$tenantId], now()->startOfDay(), now()->endOfDay())[$tenantId] ?? $costGap;
        }

        // Kemarin sampai jam yang sama (untuk delta): pagi hari tidak dibandingkan dengan kemarin seharian penuh. Sama dengan Laporan.
        $totalYesterday = (int) Sale::completed()->paidBetween(now()->subDay()->startOfDay(), now()->subDay())->sum('total_amount');
        $delta = null;
        if ($totalYesterday > 0) {
            $delta = (int) round((($totalToday - $totalYesterday) / $totalYesterday) * 100);
        }

        // Sparkline 7 hari (termasuk hari ini)
        $byDay = Sale::completed()->where('paid_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(paid_at) as d, SUM(total_amount) as total')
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
        $byHour = $todaySales->groupBy(fn ($s) => (int) $s->paid_at->format('G'))->map->sum('total_amount');
        $fromHour = min(6, $byHour->keys()->min() ?? 6);
        $toHour = max(22, $byHour->keys()->max() ?? 22, (int) now()->format('G'));
        $hourly = collect(range($fromHour, $toHour))->map(fn ($h) => ['h' => $h, 'total' => (int) ($byHour[$h] ?? 0)]);
        $hourMax = max(1, $hourly->max('total'));
        $peakHour = $byHour->isNotEmpty() ? $byHour->sortDesc()->keys()->first() : null;

        // Metode bayar hari ini (urutan tetap: warna mengikuti metode, bukan peringkat)
        // Ojol (GoFood/GrabFood/ShopeeFood) digabung jadi satu: uangnya masuk lewat aplikasi
        $ojol = array_keys(\App\Models\SalesChannel::CODES);
        $byPayment = SalesReport::byPayment(now()->startOfDay(), now()->endOfDay());
        $methods = collect(['tunai' => 'Tunai', 'qris' => 'QRIS', 'transfer' => 'Transfer', 'kartu' => 'Kartu', 'hutang' => 'Hutang', 'ojol' => 'Ojol'])
            ->map(function ($label, $key) use ($byPayment, $ojol) {
                $rows = $byPayment->only($key === 'ojol' ? $ojol : [$key]);
                return ['key' => $key, 'label' => $label, 'total' => (int) $rows->sum('total'), 'count' => (int) $rows->sum('count')];
            })
            // Metode yang jarang dipakai hanya muncul kalau ada transaksinya hari ini
            ->filter(fn ($m) => ! in_array($m['key'], ['ojol', 'transfer', 'kartu'], true) || $m['count'] > 0)
            ->values();

        // Stok
        $lowStock = Product::active()->lowStock()->orderBy('stock')->limit(5)->get();
        $outStock = Product::active()->outOfStock()->limit(5)->get();
        $expiring = Product::active()->expiringSoon(30)->orderBy('expiry_date')->limit(5)->get();

        $totalProducts = Product::active()->count();
        // Lencananya jumlah sebenarnya; daftar di bawahnya hanya lima teratas tiap jenis
        $needsAttention = Product::active()->lowStock()->count() + Product::active()->outOfStock()->count();

        // Terlaris 7 hari, termasuk hari ini (sama dengan grafiknya)
        $top = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', $tenantId)
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->where('sales.paid_at', '>=', now()->subDays(6)->startOfDay())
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
            'totalToday', 'countToday', 'profitToday', 'costGap', 'avgTx', 'delta',
            'sparkData', 'dayLabels', 'hourly', 'hourMax', 'peakHour', 'methods', 'lowStock', 'outStock', 'expiring', 'top', 'topMax',
            'totalProducts', 'needsAttention', 'recent',
            'greeting', 'greetingEmoji', 'canSeeProfit', 'canManageOperations'
        );
    }
};
?>

@php
    $rp = fn ($n) => ($n < 0 ? '−' : '').'Rp '.number_format(abs((int) $n), 0, ',', '.');
    $sellRoute = \App\Support\BusinessType::allows('fnb_cashier') ? 'fnb.cashier' : 'pos';
    $productTerm = \App\Support\BusinessType::term('product');

    // Grafik 7 hari (satu seri): batang per hari. Angka hanya di hari tertinggi & hari ini, sisanya saat disentuh.
    $smax = max(1, max($sparkData));
    $peakDay = max($sparkData) > 0 ? array_search(max($sparkData), $sparkData, true) : null;
    $short = fn ($n) => $n >= 1_000_000 ? str_replace('.', ',', (string) round($n / 1_000_000, 1)).' jt' : ($n >= 1000 ? round($n / 1000).' rb' : (string) $n);
    $week = array_sum($sparkData);
    $methodColor = ['tunai' => '#1baf7a', 'qris' => '#2a78d6', 'transfer' => '#7c5cdb', 'kartu' => '#5b6b7f', 'hutang' => '#eda100', 'ojol' => '#d0457a'];
    $methodTotal = max(1, $methods->sum('total'));
    $firstName = explode(' ', auth()->user()->name)[0];
@endphp

<div class="beranda space-y-4 lg:space-y-5 max-w-6xl mx-auto pb-4">

    {{-- ===== Sapaan + aksi cepat ===== --}}
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <div class="text-[12px] font-medium text-forest-900/55 tabular-nums"
                 x-data="{ t: '' }" x-init="const f = () => t = new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }); f(); setInterval(f, 15000)">
                {{ now()->translatedFormat('l, j F Y') }} · <span x-text="t"></span>
            </div>
            <h1 class="mt-1 text-[22px] sm:text-[26px] font-bold tracking-[-0.02em] leading-tight">
                {{ $greeting }}, {{ $firstName }}
            </h1>
            <p class="text-[13px] text-forest-900/50">Ini ringkasan {{ strtolower(\App\Support\BusinessType::term('store')) }} Anda hari ini.</p>
        </div>
        <div class="flex gap-2">
            @if($canManageOperations)
                <a href="{{ route('products') }}" wire:navigate class="tap h-10 px-3.5 rounded-lg bg-white border border-forest-900/15 hover:border-forest-900/30 text-[13px] font-semibold inline-flex items-center gap-2">
                    <x-icon name="package" class="w-4 h-4" /> Kelola {{ \App\Support\BusinessType::term('product') }}
                </a>
            @endif
            <a href="{{ route($sellRoute) }}" wire:navigate class="tap h-10 px-4 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[13px] font-semibold inline-flex items-center gap-2">
                <x-icon name="cart" class="w-4 h-4" stroke="2" /> Mulai Jual
            </a>
        </div>
    </div>

    {{-- Langkah awal untuk pemilik usaha baru --}}
    <livewire:guide.checklist :key="'guide-checklist'" />

    <div class="grid lg:grid-cols-12 gap-4 lg:gap-5">
        {{-- ===== Kartu utama: penjualan hari ini + grafik 7 hari ===== --}}
        <section class="lg:col-span-8 relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6" data-tour="home-today"
                 x-data="{
                    hover: null,

                 }" >

            <div class="relative flex flex-wrap items-start justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2 text-[13px] font-semibold text-white/75">
                        Penjualan hari ini
                    </div>
                    <div class="mt-3 text-[34px] sm:text-[42px] font-bold tracking-[-0.025em] leading-none tabular-nums">{{ $rp($totalToday) }}</div>
                    <div class="mt-2 text-[13px] text-white/65">7 hari terakhir {{ $rp($week) }}</div>
                </div>
                @if($delta !== null)
                    <span class="inline-flex items-center gap-1 h-8 px-3 rounded-lg text-[12px] font-bold {{ $delta >= 0 ? 'bg-zest text-forest-900' : 'bg-rose-500 text-white' }}" title="Dibanding kemarin sampai jam yang sama">
                        <x-icon :name="$delta >= 0 ? 'trend-up' : 'trend-down'" class="w-4 h-4" stroke="2.4" /> {{ $delta >= 0 ? '+' : '−' }}{{ abs($delta) }}% vs kemarin
                    </span>
                @endif
            </div>

            {{-- Grafik batang 7 hari: hari ini lime, hari sebelumnya lebih redup. Sentuh / sorot batang untuk angkanya --}}
            <div class="relative mt-5" @mouseleave="hover = null" @click.outside="hover = null">
                <div class="relative h-[176px] flex items-end gap-2 sm:gap-3 border-b border-white/20" role="img"
                     aria-label="Grafik penjualan 7 hari terakhir: {{ collect($dayLabels)->map(fn ($d, $i) => $d.' '.$rp($sparkData[$i]))->implode(', ') }}">
                    @foreach($sparkData as $i => $v)
                        @php $isToday = $loop->last; $labeled = $v > 0 && ($isToday || $i === $peakDay); @endphp
                        <div class="relative flex-1 h-full flex flex-col items-center justify-end" @mouseenter="hover = {{ $i }}" @click="hover = {{ $i }}">
                            <span class="mb-1.5 text-[12px] sm:text-[13px] font-bold tabular-nums whitespace-nowrap {{ $isToday ? 'text-white' : 'text-white/80' }} {{ $labeled ? '' : 'hidden' }}">{{ $short($v) }}</span>
                            <div class="day-bar w-full max-w-[52px] rounded-t transition-colors duration-200 {{ $isToday ? 'bg-zest' : 'bg-[#7fa9a4]' }}"
                                 @unless($isToday) :class="hover === {{ $i }} && '!bg-[#b4d3cf]'" @endunless
                                 style="height: {{ $v > 0 ? max(3, round($v / $smax * 82, 1)) : 1 }}%; --i: {{ $i }}"></div>
                            <div x-show="hover === {{ $i }}" x-cloak x-transition.opacity.duration.150ms
                                 class="pointer-events-none absolute bottom-3 z-10 rounded-xl bg-white text-forest-900 px-3 py-2 shadow-xl whitespace-nowrap {{ $loop->first ? 'left-0' : ($loop->last ? 'right-0' : 'left-1/2 -translate-x-1/2') }}">
                                <div class="text-[11px] font-semibold text-forest-900/60">{{ $isToday ? 'Hari ini, sejauh ini' : $dayLabels[$i] }}</div>
                                <div class="text-[14px] font-extrabold tabular-nums">{{ $rp($v) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2.5 flex gap-2 sm:gap-3 text-[12px] font-medium text-white/70">
                    @foreach($dayLabels as $i => $d)
                        <span class="flex-1 text-center whitespace-nowrap {{ $loop->last ? 'text-white font-bold' : '' }}">{{ $d }}</span>
                    @endforeach
                </div>
            </div>

            <div class="relative mt-5 pt-4 border-t border-white/10 grid {{ $canSeeProfit ? 'grid-cols-[auto_1fr_1fr] sm:grid-cols-3' : 'grid-cols-2' }} gap-4">
                <div>
                    <div class="text-[12px] text-white/65">Transaksi</div>
                    <div class="mt-0.5 text-[16px] sm:text-[18px] font-bold tabular-nums">{{ $countToday }}</div>
                </div>
                <div>
                    <div class="text-[12px] text-white/65">Rata-rata / transaksi</div>
                    <div class="mt-0.5 text-[16px] sm:text-[18px] font-bold tabular-nums whitespace-nowrap">{{ $rp($avgTx) }}</div>
                </div>
                @if($canSeeProfit)
                    <div>
                        <div class="text-[12px] text-white/65">Untung (perkiraan)</div>
                        @if($countToday > 0 && $costGap['priced'] === 0)
                            <div class="mt-1 text-[12px] font-medium text-white/70 leading-snug">Isi harga modal di {{ mb_strtolower(\App\Support\BusinessType::term('product')) }}</div>
                        @else
                            <div class="mt-0.5 text-[16px] sm:text-[18px] font-bold tabular-nums whitespace-nowrap {{ $profitToday < 0 ? 'text-rose-300' : 'text-zest' }}">{{ $rp($profitToday) }}</div>
                            @if($costGap['missing'] > 0)<div class="text-[11px] text-white/45">{{ $costGap['missing'] }} {{ mb_strtolower(\App\Support\BusinessType::term('product')) }} belum ada harga modal</div>@endif
                        @endif
                    </div>
                @endif
            </div>
        </section>

        {{-- ===== Kolom kanan: per jam + metode bayar ===== --}}
        <div class="lg:col-span-4 grid sm:grid-cols-2 lg:grid-cols-1 gap-4 lg:gap-5">
            <section class="rounded-2xl bg-white border border-forest-900/5 p-5" x-data="{ hv: null }">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="clock" class="w-[18px] h-[18px]" /></span>
                        <span class="font-semibold text-[14px]">Ramai per jam</span>
                    </div>
                    @if($peakHour !== null)
                        <span class="text-[11px] font-semibold px-2 py-1 rounded-lg bg-zest-soft text-forest-800">Puncak {{ sprintf('%02d.00', $peakHour) }}</span>
                    @endif
                </div>
                <div class="relative mt-4 h-28 flex items-end gap-[3px]" @mouseleave="hv = null">
                    @if($countToday === 0)
                        <div class="absolute inset-0 z-10 flex items-center justify-center text-[12px] text-forest-900/45">Belum ada transaksi hari ini</div>
                    @endif
                    @foreach($hourly as $i => $row)
                        @php $hpct = $row['total'] > 0 ? max(6, (int) round($row['total'] / $hourMax * 100)) : 3; $isNow = $row['h'] === (int) now()->format('G'); @endphp
                        <div class="relative flex-1 h-full flex items-end cursor-default" @mouseenter="hv = {{ $i }}">
                            <div class="w-full rounded-t-2xl {{ $row['total'] > 0 ? ($isNow ? 'bg-zest' : 'bg-forest-900') : 'bg-forest-900/10' }}"
                                 :class="hv === {{ $i }} && 'opacity-80'" style="height: {{ $hpct }}%; --i: {{ $i }}"></div>
                            <div x-show="hv === {{ $i }}" x-cloak class="pointer-events-none absolute bottom-full left-1/2 -translate-x-1/2 mb-1.5 z-10 rounded-lg bg-forest-900 text-white px-2 py-1 text-[11px] whitespace-nowrap">
                                <b>{{ sprintf('%02d.00', $row['h']) }}</b> · {{ $rp($row['total']) }}
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1.5 flex justify-between text-[10px] text-forest-900/40 font-medium">
                    <span>{{ sprintf('%02d.00', $hourly->first()['h']) }}</span><span>{{ sprintf('%02d.00', $hourly->last()['h']) }}</span>
                </div>
            </section>

            <section class="rounded-2xl bg-white border border-forest-900/5 p-5">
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
        <section class="lg:col-span-6 rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <div class="px-5 pt-5 pb-3 flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl {{ $needsAttention ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600' }} flex items-center justify-center"><x-icon :name="$needsAttention ? 'alert' : 'check'" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">Perlu perhatian</span>
                    @if($needsAttention)<span class="text-[11px] font-bold px-2 py-0.5 rounded-lg bg-amber-100 text-amber-800">{{ $needsAttention }}</span>@endif
                </div>
                @if($needsAttention && $canManageOperations)
                    <a href="{{ route('products') }}" wire:navigate class="text-[12px] font-semibold text-forest-900/50 hover:text-forest-900">Lihat semua</a>
                @endif
            </div>
            @if($outStock->isEmpty() && $lowStock->isEmpty())
                <div class="px-5 pb-6 pt-2 text-center">
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center "><x-icon name="check" class="w-6 h-6" /></div>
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
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-rose-50 text-rose-600">HABIS</span>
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
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-amber-50 text-amber-700">MENIPIS</span>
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
        <section class="lg:col-span-6 rounded-2xl bg-white border border-forest-900/5 p-5">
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
        <section class="{{ $expiring->isNotEmpty() ? 'lg:col-span-7' : 'lg:col-span-12' }} rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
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
                    <div class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-900 flex items-center justify-center "><x-icon name="cart" class="w-6 h-6" /></div>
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
                                <span class="w-9 h-9 rounded-xl {{ $s->isVoid() ? 'bg-rose-50 text-rose-600' : ($s->isOpen() ? 'bg-amber-50 text-amber-700' : 'bg-forest-900 text-zest') }} flex items-center justify-center"><x-icon :name="$s->isVoid() ? 'x' : ($s->isOpen() ? 'clock' : 'check')" class="w-4 h-4" stroke="2.4" /></span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[13px] font-semibold truncate">{{ $s->invoice_number }} @if($s->isVoid())<span class="text-[10px] text-rose-600">dibatalkan</span>@elseif($s->isOpen())<span class="text-[10px] text-amber-700">belum dibayar</span>@endif</div>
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
            <section class="lg:col-span-5 rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
                <div class="px-5 pt-5 pb-3 flex items-center gap-2.5">
                    <span class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center"><x-icon name="hourglass" class="w-[18px] h-[18px]" /></span>
                    <span class="font-semibold text-[14px]">{{ $expiring->first()->expiry_date->isBefore(today()) ? 'Sudah & hampir kedaluwarsa' : 'Hampir kedaluwarsa' }}</span>
                </div>
                <ul class="px-3 pb-3 space-y-1">
                    @foreach($expiring as $p)
                        @php $daysLeft = (int) max(0, now()->startOfDay()->diffInDays($p->expiry_date->startOfDay(), false)); $urgent = $daysLeft <= 7; $past = $p->expiry_date->isBefore(today()); @endphp
                        <li class="flex items-center gap-3 rounded-2xl px-2.5 py-2.5 hover:bg-canvas transition">
                            <div class="w-11 shrink-0 text-center rounded-xl {{ $urgent ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-700' }} py-1">
                                <div class="text-[15px] font-extrabold leading-none">{{ $past ? '!' : $daysLeft }}</div>
                                <div class="text-[9px] font-semibold">{{ $past ? 'lewat' : 'hari' }}</div>
                            </div>
                            <div class="flex-1 min-w-0">
                                <div class="text-[13px] font-semibold truncate">{{ $p->name }}</div>
                                <div class="text-[11px] text-forest-900/50">Kedaluwarsa {{ $p->expiry_date->translatedFormat('j M Y') }}</div>
                            </div>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg {{ $urgent ? 'bg-rose-50 text-rose-600' : 'bg-amber-50 text-amber-700' }}">{{ $past ? 'SUDAH LEWAT' : ($urgent ? 'SEGERA' : 'PERHATIAN') }}</span>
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

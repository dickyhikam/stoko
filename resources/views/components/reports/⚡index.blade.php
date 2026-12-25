<?php

use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\SalesReport;
use App\Support\TenantContext;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Penjualan & Laba')]
class extends Component
{
    public string $range = 'today'; // today | week | month | last_month

    /** Cari nomor transaksi di daftar. */
    public string $search = '';
    public int $listLimit = self::LIST_STEP;

    /** Daftar transaksi ditampilkan bertahap; ringkasan tetap dihitung dari semua transaksi periode ini. */
    private const LIST_STEP = 50;

    public function updated(string $name): void
    {
        if ($name === 'range' && ! in_array($this->range, ['today', 'week', 'month', 'last_month'], true)) {
            $this->range = 'today';
        }
        if (in_array($name, ['range', 'search'], true)) {
            $this->listLimit = self::LIST_STEP;
        }
    }

    public function loadMore(): void
    {
        $this->listLimit += self::LIST_STEP;
    }

    public function with(): array
    {
        [$start, $end] = SalesReport::range($this->range);
        $periodStart = $start->copy();   // awal sumbu grafik, sebelum dipotong batas riwayat
        // Paket dengan batas riwayat: transaksi lebih lama tidak dihitung (datanya tetap tersimpan)
        $historyFrom = \App\Support\PlanLimits::historyFrom(TenantContext::current());
        $clipped = $historyFrom && $start->lt($historyFrom);
        if ($clipped) {
            $start = $historyFrom->copy();
        }

        // Riwayat tetap menampilkan transaksi void (dengan alasannya), tapi total hanya dari yang selesai
        $sales = Sale::with('diningTable:id,name')->listedBetween($start, $end)->orderByRaw('COALESCE(paid_at, created_at) DESC')->orderByDesc('id')->get();
        $completed = $sales->where('status', Sale::STATUS_COMPLETED);

        $total = (int) $completed->sum('total_amount');
        $count = $completed->count();

        $itemsQuery = fn () => SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.tenant_id', TenantContext::id())
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.paid_at', [$start, $end]);

        $profit = SalesReport::profit([TenantContext::id()], $start, $end)[TenantContext::id()] ?? 0;
        $itemsSold = (int) $itemsQuery()->sum('sale_items.quantity');
        // Tanpa harga modal (menu F&B biasanya 0) estimasi untung = total, jadi menyesatkan
        $hasCost = $itemsQuery()->where('sale_items.purchase_price', '>', 0)->exists();
        $missingCost = SalesReport::costGaps([TenantContext::id()], $start, $end)[TenantContext::id()]['missing'] ?? 0;

        // Dibanding periode sebelumnya sampai titik waktu yang sama (hari ini jam segini vs kemarin jam segini)
        $shift = fn (Carbon $d) => match ($this->range) {
            'week'  => $d->copy()->subWeek(),
            'month', 'last_month' => $d->copy()->subMonthNoOverflow(),
            default => $d->copy()->subDay(),
        };
        // Periode yang sudah lewat dibandingkan penuh; yang sedang berjalan sampai titik waktu yang sama
        $prevEnd = $end->isPast() ? $shift($start)->endOfMonth() : $shift(now());
        $delta = null;
        if (! ($historyFrom && $shift($start)->lt($historyFrom))) {
            $prevTotal = (int) Sale::completed()->paidBetween($shift($start), $prevEnd)->sum('total_amount');
            $delta = $prevTotal > 0 ? (int) round(($total - $prevTotal) / $prevTotal * 100) : null;
        }

        // Grafik: per jam untuk hari ini, per hari untuk minggu/bulan
        if ($this->range === 'today') {
            $byHour = $completed->groupBy(fn ($s) => (int) $s->paid_at->format('G'))->map->sum('total_amount');
            $nowHour = (int) now()->format('G');
            $hours = range(min(8, $byHour->keys()->min() ?? 8), max(21, $byHour->keys()->max() ?? 21));
            $chart = collect($hours)->map(fn ($h) => [
                'label'  => sprintf('%02d', $h),
                'tip'    => sprintf('%02d.00–%02d.59', $h, $h),
                'value'  => (int) ($byHour[$h] ?? 0),
                'tick'   => $h % 3 === 0,
                'future' => $h > $nowHour,
            ]);
        } else {
            $byDay = $completed->groupBy(fn ($s) => $s->paid_at->toDateString())->map->sum('total_amount');
            $chart = collect(CarbonPeriod::create($periodStart, $end->copy()->startOfDay()))->map(fn ($d) => [
                'label'  => $this->range === 'week' ? $d->translatedFormat('D') : $d->format('j'),
                'tip'    => $d->translatedFormat('l, j M'),
                'value'  => (int) ($byDay[$d->toDateString()] ?? 0),
                'tick'   => $this->range === 'week' || $d->day === 1 || $d->day % 5 === 0,
                'future' => $d->isFuture() && ! $d->isToday(),
            ])->values();
        }

        // Rincian: metode bayar, jenis pesanan (F&B), dan menu/barang terlaris
        $byPayment = SalesReport::byPayment($start, $end);
        $byOrderType = $completed->filter->orderLabel()->groupBy->orderLabel()   // pesanan ojol per aplikasi, sama dengan Excel & cetak
            ->map(fn ($g) => ['count' => $g->count(), 'total' => (int) $g->sum('total_amount')])
            ->sortByDesc('total');
        $topItems = $itemsQuery()
            ->selectRaw('sale_items.product_name, SUM(sale_items.quantity) as qty, SUM(sale_items.subtotal) as amount')
            ->groupBy('sale_items.product_name')
            ->orderByDesc('qty')
            ->limit(8)
            ->get();
        $voidCount = $sales->where('status', Sale::STATUS_VOID)->count();
        $openCount = $sales->where('status', Sale::STATUS_OPEN)->count();
        $q = mb_strtolower(trim($this->search));
        $found = $q === '' ? $sales : $sales->filter(fn ($s) => str_contains(mb_strtolower($s->invoice_number.' '.$s->customer_label), $q))->values();
        $list = $found->take($this->listLimit);

        return compact('sales', 'list', 'total', 'count', 'profit', 'itemsSold', 'delta', 'chart', 'byPayment', 'byOrderType',
            'topItems', 'voidCount', 'openCount', 'hasCost', 'missingCost', 'found', 'clipped', 'historyFrom', 'start', 'end');
    }
};
?>

@php
    $rp = fn ($n) => ($n < 0 ? '−' : '').'Rp '.number_format(abs((int) $n), 0, ',', '.');
    $ranges = ['today' => 'Hari ini', 'week' => 'Minggu ini', 'month' => 'Bulan ini', 'last_month' => 'Bulan lalu'];
    $vs = ['today' => 'kemarin', 'week' => 'minggu lalu', 'month' => 'bulan lalu', 'last_month' => 'bulan sebelumnya'][$range];
    $period = match ($range) {
        'week'  => $start->translatedFormat('j M').' – '.$end->translatedFormat('j M Y'),
        'month', 'last_month' => $end->translatedFormat('F Y'),
        default => $start->translatedFormat('l, j F Y'),
    };
    $avg = $count ? (int) round($total / $count) : 0;   // dibulatkan biasa, sama dengan Beranda dan Excel
    $margin = $total > 0 ? (int) round($profit / $total * 100) : 0;
    $chartMax = max(1, $chart->max('value'));
    $peakIdx = $chart->max('value') > 0 ? $chart->search(fn ($b) => $b['value'] === $chart->max('value')) : null;
    $lastIdx = $chart->count() - 1;
    $productTerm = \App\Support\BusinessType::term('product');
    $payTotal = max(1, $byPayment->sum('total'));
    $typeTotal = max(1, $byOrderType->sum('total'));
    $topMax = max(1, (int) $topItems->max('qty'));
@endphp

<div class="space-y-4">
    {{-- Judul + pilihan periode --}}
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Penjualan & laba</h1>
            <p class="text-[13px] text-forest-900/50">{{ $ranges[$range] }} · {{ $period }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            @if(\App\Support\BusinessType::allows('stock_movements'))
                <a href="{{ route('reports.stock') }}" wire:navigate class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[13px] font-semibold flex items-center gap-2 transition">
                    <x-icon name="history" class="w-4 h-4 text-forest-900/60" /> Riwayat stok
                </a>
            @endif
            <a href="{{ route('reports.activity') }}" wire:navigate class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[13px] font-semibold flex items-center gap-2 transition">
                <x-icon name="history" class="w-4 h-4 text-forest-900/60" /> Catatan perubahan
            </a>
            {{-- Unduh Excel / cetak PDF untuk pembukuan (ReportExportController) --}}
            <div x-data="{ open: false, period: @js($range), from: @js(now()->startOfMonth()->toDateString()), to: @js(now()->toDateString()),
                           get tooLong() { return this.period === 'custom' && Math.abs(new Date(this.to) - new Date(this.from)) / 864e5 + 1 > @js(\App\Support\SalesReport::MAX_DAYS) },
                           get query() { return new URLSearchParams(this.period === 'custom' ? { period: this.period, from: this.from, to: this.to } : { period: this.period }).toString() } }"
                 @keydown.escape.window="open = false">
                <button type="button" @click="open = true" class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[13px] font-semibold flex items-center gap-2 transition">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-forest-900/60"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Unduh
                </button>
                <template x-teleport="body">
                    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 sm:px-4">
                        <div @click.outside="open = false" class="w-full sm:max-w-sm bg-white text-forest-900 font-display rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                            <div class="text-[18px] font-bold">Unduh laporan</div>
                            <p class="text-[13px] text-forest-900/55">Untuk pembukuan: semua transaksi, rincian {{ mb_strtolower(\App\Support\BusinessType::term('product')) }}, dan ringkasannya.</p>
                            <div class="mt-4 grid grid-cols-2 gap-2">
                                @foreach(\App\Support\SalesReport::PERIODS as $k => $l)
                                    <button type="button" @click="period = '{{ $k }}'"
                                            class="tap h-10 rounded-xl text-[13px] font-semibold border transition {{ $k === 'custom' ? 'col-span-2' : '' }}"
                                            :class="period === '{{ $k }}' ? 'bg-forest-900 border-forest-900 text-white' : 'border-forest-900/10 hover:border-forest-900/25'">{{ $l }}</button>
                                @endforeach
                            </div>
                            <div x-show="period === 'custom'" x-cloak class="mt-3 grid grid-cols-2 gap-2">
                                <label class="text-[12px] font-semibold text-forest-900/60">Dari
                                    <input type="date" x-model="from" class="mt-1 w-full h-10 rounded-xl border-forest-900/10 text-[14px] focus:border-forest-700 focus:ring-zest/50">
                                </label>
                                <label class="text-[12px] font-semibold text-forest-900/60">Sampai
                                    <input type="date" x-model="to" class="mt-1 w-full h-10 rounded-xl border-forest-900/10 text-[14px] focus:border-forest-700 focus:ring-zest/50">
                                </label>
                            </div>
                            <p x-show="tooLong" x-cloak data-range-note class="mt-2 rounded-xl bg-amber-50 text-amber-900 px-3 py-2 text-[12px] leading-snug">Sekali unduh paling lama {{ \App\Support\SalesReport::MAX_DAYS }} hari. Yang diunduh {{ \App\Support\SalesReport::MAX_DAYS }} hari terakhir dari rentang ini; untuk sisanya, unduh sekali lagi.</p>
                            <div class="mt-5 grid grid-cols-2 gap-2">
                                <a :href="@js(route('reports.print')) + '?' + query" target="_blank" class="tap h-12 rounded-lg border border-forest-900/15 text-[14px] font-semibold flex items-center justify-center">Cetak / PDF</a>
                                <a :href="@js(route('reports.excel')) + '?' + query" @click="open = false" class="tap h-12 rounded-lg bg-forest-900 text-white text-[14px] font-semibold flex items-center justify-center">Excel</a>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
            <div class="order-first sm:order-none w-full sm:w-auto flex gap-1 p-1 rounded-lg bg-white border border-forest-900/5" role="radiogroup" aria-label="Periode">
                @foreach($ranges as $k => $l)
                    <button type="button" wire:click="$set('range', '{{ $k }}')" role="radio" aria-checked="{{ $range === $k ? 'true' : 'false' }}"
                            class="tap flex-1 sm:flex-none h-8 px-2 sm:px-3.5 rounded-lg text-[12px] sm:text-[13px] font-semibold whitespace-nowrap transition-colors {{ $range === $k ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $l }}</button>
                @endforeach
            </div>
        </div>
    </div>

    @if($clipped)
        {{-- Paket hanya bisa diganti pemilik: untuk admin ini keterangan saja, bukan tautan --}}
        @php
            $band = \App\Support\PlanLimits::label(TenantContext::current()->subscription_plan).' menampilkan laporan mulai '.$historyFrom->translatedFormat('j M').'. Data lebih lama tetap milik Anda: unduh lengkap lewat tombol Excel, atau lihat di layar ini dengan '.\App\Support\PlanLimits::label().'.';
            $bandClass = 'flex items-center gap-3 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-[13px] px-4 py-2.5';
        @endphp
        @if(TenantContext::role() === 'owner')
            <a href="{{ route('more.plan', ['fitur' => 'history_days']) }}" wire:navigate data-history-band class="{{ $bandClass }}">
                <x-icon name="lock" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ $band }}</span>
            </a>
        @else
            <div data-history-band class="{{ $bandClass }}">
                <x-icon name="lock" class="w-4 h-4 shrink-0" />
                <span class="flex-1">{{ $band }} Paket diganti oleh pemilik.</span>
            </div>
        @endif
    @endif

    {{-- ===== Kartu utama: total + grafik + angka kunci ===== --}}
    <section class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6 shadow-xl">

        <div class="relative flex flex-wrap items-start justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-[13px] font-semibold text-white/60">
                    <span class="w-7 h-7 rounded-lg bg-white/10 text-zest flex items-center justify-center"><x-icon name="wallet" class="w-4 h-4" /></span>
                    Total penjualan
                </div>
                <div class="mt-3 text-[34px] sm:text-[44px] font-extrabold tracking-[-0.03em] leading-none tabular-nums">{{ $rp($total) }}</div>
            </div>
            @if($delta !== null)
                <span class="inline-flex items-center gap-1 h-8 px-3 rounded-lg text-[12px] font-bold {{ $delta >= 0 ? 'bg-zest text-forest-900' : 'bg-rose-500 text-white' }}"
                      title="Dibanding {{ $vs }} sampai waktu yang sama">
                    <x-icon :name="$delta >= 0 ? 'trend-up' : 'trend-down'" class="w-4 h-4" stroke="2.4" /> {{ $delta >= 0 ? '+' : '−' }}{{ abs($delta) }}% vs {{ $vs }}
                </span>
            @endif
        </div>

        {{-- Grafik batang satu seri: puncak ditandai zest, sorot untuk angka tiap batang --}}
        <div class="relative mt-6" x-data="{ hv: null }" @mouseleave="hv = null">
            <div class="flex items-center justify-between text-[12px] font-medium text-white/70 mb-2">
                <span>{{ $range === 'today' ? 'Per jam' : 'Per hari' }}</span>
                @if($peakIdx !== null)
                    <span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-sm bg-zest"></span> Tertinggi {{ $chart[$peakIdx]['tip'] }} · {{ $rp($chart[$peakIdx]['value']) }}</span>
                @endif
            </div>
            <div class="relative h-[150px]" role="img" aria-label="Grafik penjualan {{ mb_strtolower($ranges[$range]) }}">
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                    @foreach(range(1, 4) as $g)<div class="border-t border-dashed border-white/[.08]"></div>@endforeach
                </div>
                <div class="relative h-full flex items-end gap-[2px]">
                    @foreach($chart as $i => $b)
                        @php $h = $b['value'] > 0 ? max(3, (int) round($b['value'] / $chartMax * 100)) : 0; @endphp
                        <div class="relative flex-1 h-full flex items-end cursor-default" @mouseenter="hv = {{ $i }}" @touchstart.passive="hv = {{ $i }}">
                            @if($h > 0)
                                <div class="w-full rounded-t-2xl transition-opacity duration-150 {{ $i === $peakIdx ? 'bg-zest' : 'bg-[#7fa9a4]' }}"
                                     :class="hv !== null && hv !== {{ $i }} && 'opacity-40'" style="height: {{ $h }}%"></div>
                            @else
                                <div class="w-full h-[2px] rounded-full {{ $b['future'] ? 'bg-white/[.06]' : 'bg-white/15' }}"></div>
                            @endif
                            <div x-show="hv === {{ $i }}" x-cloak
                                 class="pointer-events-none absolute z-10 mb-2 rounded-xl bg-white text-forest-900 px-3 py-2 shadow-xl whitespace-nowrap {{ $i < 2 ? 'left-0' : ($i > $lastIdx - 2 ? 'right-0' : 'left-1/2 -translate-x-1/2') }}"
                                 style="bottom: {{ max($h, 2) }}%">
                                <div class="text-[11px] font-semibold text-forest-900/50">{{ $b['tip'] }}</div>
                                <div class="text-[14px] font-extrabold tabular-nums">{{ $b['future'] ? 'Belum berjalan' : $rp($b['value']) }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="mt-2 flex gap-[2px] text-[11px] font-medium text-white/65">
                @foreach($chart as $i => $b)
                    <span class="flex-1 text-center truncate" :class="hv === {{ $i }} && 'text-white'">{{ $b['tick'] ? $b['label'] : '' }}</span>
                @endforeach
            </div>
        </div>

        <div class="relative mt-5 pt-4 border-t border-white/10 grid grid-cols-2 sm:grid-cols-4 gap-x-3 gap-y-4">
            <div>
                <div class="text-[11px] text-white/50">Transaksi</div>
                <div class="mt-0.5 text-[18px] font-bold tabular-nums">{{ number_format($count, 0, ',', '.') }}</div>
            </div>
            <div>
                <div class="text-[11px] text-white/50">Rata-rata / transaksi</div>
                <div class="mt-0.5 text-[18px] font-bold tabular-nums">{{ $rp($avg) }}</div>
            </div>
            <div>
                <div class="text-[11px] text-white/50">Untung (perkiraan)</div>
                @if($hasCost || $count === 0)
                    <div class="mt-0.5 text-[18px] font-bold tabular-nums {{ $profit < 0 ? 'text-rose-300' : 'text-zest' }}">{{ $rp($profit) }}</div>
                    @if($count > 0)<div class="text-[11px] text-white/45">Margin {{ $margin < 0 ? '−' : '' }}{{ abs($margin) }}%</div>@endif
                    @if($missingCost > 0)<div class="text-[11px] text-white/45">{{ $missingCost }} {{ mb_strtolower($productTerm) }} belum ada harga modal</div>@endif
                @else
                    <div class="mt-1 text-[12px] font-medium text-white/70 leading-snug">Isi harga modal di {{ mb_strtolower($productTerm) }}</div>
                @endif
            </div>
            <div>
                <div class="text-[11px] text-white/50">{{ $productTerm }} terjual</div>
                <div class="mt-0.5 text-[18px] font-bold tabular-nums">{{ number_format($itemsSold, 0, ',', '.') }}</div>
            </div>
        </div>
    </section>

    @if(TenantContext::role() === 'owner')
        <a href="{{ route('reports.analysis') }}" wire:navigate class="enter-rise [--d:40ms] group flex items-center gap-3.5 rounded-2xl bg-zest-soft border border-zest/60 hover:border-zest p-4 transition">
            <span class="w-11 h-11 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="chart" class="w-5 h-5" /></span>
            <span class="flex-1 min-w-0">
                <span class="flex items-center gap-1.5 text-[15px] font-bold">Analisa usaha @unless(\App\Support\PlanLimits::can(TenantContext::current(), 'business_analysis'))<x-icon name="lock" class="w-3.5 h-3.5 text-forest-900/50" />@endunless</span>
                <span class="block text-[13px] text-forest-900/70">Laba bersih setelah biaya, kapan balik modal, dan saran untuk {{ mb_strtolower(\App\Support\BusinessType::term('store')) }} Anda.</span>
            </span>
            <x-icon name="chevron-right" class="w-5 h-5 shrink-0 text-forest-900/40 group-hover:translate-x-0.5 transition-transform" />
        </a>
    @endif

    {{-- ===== Rincian ===== --}}
    @if($count > 0)
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <div class="lg:col-span-5 space-y-4">
                <section class="enter-rise [--d:60ms] rounded-2xl bg-white border border-forest-900/5 p-5">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="card" class="w-[18px] h-[18px]" /></span>
                        <h2 class="font-semibold text-[14px]">Metode bayar</h2>
                    </div>
                    <ul class="mt-4 space-y-3.5">
                        @foreach($byPayment as $method => $row)
                            @php $pct = (int) round($row['total'] / $payTotal * 100); @endphp
                            <li>
                                <div class="flex items-baseline gap-2 text-[13px]">
                                    <span class="flex-1 min-w-0 truncate font-medium">{{ Sale::paymentLabel($method) }} <span class="text-forest-900/40 font-normal">· {{ $row['count'] }}×</span></span>
                                    <span class="font-semibold tabular-nums">{{ $rp($row['total']) }}</span>
                                    <span class="w-9 text-right text-[11px] text-forest-900/45 tabular-nums">{{ $pct }}%</span>
                                </div>
                                <div class="mt-1.5 h-2 rounded-full bg-canvas overflow-hidden"><div class="h-full rounded-full bg-forest-900" style="width: {{ max(2, $pct) }}%"></div></div>
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if($byOrderType->isNotEmpty())
                    <section class="enter-rise [--d:120ms] rounded-2xl bg-white border border-forest-900/5 p-5">
                        <div class="flex items-center gap-2.5">
                            <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="utensils" class="w-[18px] h-[18px]" /></span>
                            <h2 class="font-semibold text-[14px]">Jenis pesanan</h2>
                        </div>
                        <ul class="mt-4 space-y-3.5">
                            @foreach($byOrderType as $label => $row)
                                @php $pct = (int) round($row['total'] / $typeTotal * 100); @endphp
                                <li>
                                    <div class="flex items-baseline gap-2 text-[13px]">
                                        <span class="flex-1 min-w-0 truncate font-medium">{{ $label }} <span class="text-forest-900/40 font-normal">· {{ $row['count'] }}×</span></span>
                                        <span class="font-semibold tabular-nums">{{ $rp($row['total']) }}</span>
                                        <span class="w-9 text-right text-[11px] text-forest-900/45 tabular-nums">{{ $pct }}%</span>
                                    </div>
                                    <div class="mt-1.5 h-2 rounded-full bg-canvas overflow-hidden"><div class="h-full rounded-full bg-forest-900" style="width: {{ max(2, $pct) }}%"></div></div>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <section class="enter-rise [--d:90ms] lg:col-span-7 rounded-2xl bg-white border border-forest-900/5 p-5">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="flame" class="w-[18px] h-[18px]" /></span>
                        <h2 class="font-semibold text-[14px]">{{ $productTerm }} terlaris</h2>
                    </div>
                    <span class="text-[11px] font-medium text-forest-900/45">menurut jumlah terjual</span>
                </div>
                <ol class="mt-4 space-y-3">
                    @foreach($topItems as $i => $t)
                        <li class="flex items-center gap-3">
                            <span class="w-7 h-7 shrink-0 rounded-lg text-[12px] font-bold flex items-center justify-center {{ $i === 0 ? 'bg-zest text-forest-900' : 'bg-canvas text-forest-900/60' }}">{{ $i + 1 }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-baseline gap-2 text-[13px]">
                                    <span class="flex-1 min-w-0 truncate font-medium">{{ $t->product_name }}</span>
                                    <span class="shrink-0 text-forest-900/50 tabular-nums">{{ (int) $t->qty }}×</span>
                                    <span class="shrink-0 w-[92px] text-right font-semibold tabular-nums">{{ $rp($t->amount) }}</span>
                                </div>
                                <div class="mt-1.5 h-1.5 rounded-full bg-canvas overflow-hidden"><div class="h-full rounded-full bg-forest-900" style="width: {{ max(2, (int) round($t->qty / $topMax * 100)) }}%"></div></div>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>
    @endif

    <livewire:ads.slot placement="reports" :key="'ad-reports'" />

    {{-- ===== Daftar transaksi ===== --}}
    <section class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="px-5 py-4 flex flex-wrap items-center justify-between gap-2 border-b border-forest-900/5">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon name="receipt" class="w-[18px] h-[18px]" /></span>
                <h2 class="font-semibold text-[14px]">Transaksi</h2>
                {{-- Sama dengan kartu "Transaksi" di atas: hanya yang selesai. Sisanya dijelaskan di sebelahnya. --}}
                <span data-trx-count class="h-6 px-2 rounded-lg bg-canvas text-[11px] font-bold flex items-center">{{ number_format($count, 0, ',', '.') }}</span>
            </div>
            @if($voidCount + $openCount > 0)
                <span data-trx-extra class="text-[12px] text-forest-900/50">{{ implode(' · ', array_filter([$openCount > 0 ? $openCount.' belum dibayar' : null, $voidCount > 0 ? $voidCount.' dibatalkan' : null])) }} (tidak dihitung)</span>
            @endif
            @if($sales->count() > 10)
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nomor transaksi…" aria-label="Cari nomor transaksi"
                       class="w-full h-10 px-4 rounded-lg border border-forest-900/10 bg-canvas text-[13px] focus:border-forest-700 focus:ring-zest/50">
            @endif
        </div>
        @if(\App\Support\BusinessType::allows('fnb_cashier'))
            <p class="px-5 py-2.5 border-b border-forest-900/5 text-[12px] text-forest-900/55">{{ SalesReport::RULE }}</p>
        @endif
        <div class="divide-y divide-forest-900/5">
            @forelse($list as $s)
                @php
                    $tag = $s->isVoid() ? ['Dibatalkan', 'bg-rose-50 text-rose-700'] : ($s->isOpen() ? ['Belum bayar', 'bg-amber-100 text-amber-800'] : null);
                    $where = $s->diningTable?->name ?? (Sale::ORDER_TYPES[$s->order_type] ?? null);
                @endphp
                <a href="{{ route('sales.detail', $s->id) }}" wire:navigate class="group flex items-center gap-3 sm:gap-3.5 px-4 sm:px-5 py-3 hover:bg-canvas/60 transition-colors">
                    <span class="w-12 shrink-0 text-center">
                        <span class="block text-[14px] font-bold tabular-nums leading-tight">{{ $s->reportedAt()->format('H:i') }}</span>
                        @if($range !== 'today')<span class="block text-[10.5px] text-forest-900/45">{{ $s->reportedAt()->translatedFormat('j M') }}</span>@endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span class="truncate text-[13px] sm:text-[14px] font-semibold {{ $s->isVoid() ? 'line-through text-forest-900/40' : '' }}">{{ $s->invoice_number }}</span>
                            @if($tag)<span class="hidden shrink-0 h-5 px-2 rounded-md text-[10px] font-bold sm:flex items-center {{ $tag[1] }}">{{ $tag[0] }}</span>@endif
                        </div>
                        <div class="text-[12px] text-forest-900/50 sm:truncate">
                            {{ collect([$s->isOpen() ? null : Sale::paymentLabel($s->payment_method), $where, $s->customer_label, $s->paidAnotherDay() ? 'dipesan '.$s->created_at->translatedFormat('j M') : null])->filter()->join(' · ') }}
                        </div>
                    </div>
                    <span class="shrink-0 text-right">
                        <span class="block text-[14px] font-bold tabular-nums {{ $s->isVoid() ? 'line-through text-forest-900/35' : ($s->isOpen() ? 'text-forest-900/50' : '') }}">{{ $rp($s->total_amount) }}</span>
                        {{-- Di HP tandanya di bawah harga, supaya nomor transaksinya tidak terpotong --}}
                        @if($tag)<span class="mt-1 inline-flex h-5 px-2 rounded-md text-[10px] font-bold items-center sm:hidden {{ $tag[1] }}">{{ $tag[0] }}</span>@endif
                    </span>
                    <x-icon name="chevron-right" class="hidden sm:block w-4 h-4 shrink-0 text-forest-900/25 group-hover:text-forest-900/60 transition-colors" />
                </a>
            @empty
                <div class="px-5 py-12 text-center">
                    <div class="mx-auto w-12 h-12 rounded-2xl bg-canvas flex items-center justify-center text-forest-900/40"><x-icon name="receipt" class="w-6 h-6" /></div>
                    <div class="mt-3 text-[15px] font-semibold">{{ $search !== '' ? 'Tidak ketemu' : 'Belum ada transaksi' }}</div>
                    <div class="mt-1 text-[13px] text-forest-900/50">{{ $search !== '' ? 'Tidak ada nomor transaksi yang cocok di periode ini.' : 'Transaksi '.mb_strtolower($ranges[$range]).' akan muncul di sini.' }}</div>
                </div>
            @endforelse
        </div>
        @if($found->count() > $list->count())
            <div class="px-5 py-3 border-t border-forest-900/5 flex flex-wrap items-center justify-center gap-3 text-[12px] text-forest-900/50">
                <span>Menampilkan {{ $list->count() }} dari {{ $found->count() }} transaksi.</span>
                <button type="button" wire:click="loadMore" wire:loading.attr="disabled" class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold">Muat lagi</button>
            </div>
        @endif
    </section>
</div>

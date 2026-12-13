<?php

use App\Support\BusinessAdvice;
use App\Support\BusinessAnalysis;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Analisa usaha')]
class extends Component
{
    /** Bulan yang dilihat ("2026-12"); kosong = bulan terakhir yang ada penjualannya. */
    #[Url(as: 'bulan')]
    public string $month = '';

    /** Biaya disimpan di pop-up: cukup dihitung ulang. */
    #[On('costs-saved')]
    public function refresh(): void {}

    public function with(): array
    {
        // Halamannya dijaga middleware, tapi pembaruan Livewire tidak melewatinya
        abort_unless(TenantContext::role() === 'owner' && PlanLimits::can(TenantContext::current(), 'business_analysis'), 403);

        return ['a' => BusinessAnalysis::month($this->month ?: null)];
    }
};
?>

@php
    $rp = fn ($n) => BusinessAdvice::rp($n);
    $fnb = BusinessType::isFnb();
    $thing = mb_strtolower(BusinessType::term('product'));
    $store = mb_strtolower(BusinessType::term('store'));
    $short = fn (int|float $n) => ($n < 0 ? '-' : '').(abs($n) >= 999_500
        ? (abs($n) >= 9_950_000 ? number_format(abs($n) / 1_000_000, 0, ',', '.') : str_replace(',0', '', number_format(abs($n) / 1_000_000, 1, ',', ''))).' jt'
        : number_format(round(abs($n) / 1000), 0, ',', '.').' rb');
    $card = 'rounded-[24px] bg-white border border-forest-900/5 p-5';
    $badge = 'w-9 h-9 shrink-0 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70';
    $tones = [
        'good' => 'bg-emerald-50 text-emerald-700',
        'warn' => 'bg-amber-50 text-amber-700',
        'bad'  => 'bg-rose-50 text-rose-700',
        'info' => 'bg-canvas text-forest-900/70',
    ];
    $openCosts = fn () => "\$dispatch('open-costs', { month: '".($a['key'] ?? now()->format('Y-m'))."' })";
@endphp

<div class="mx-auto max-w-6xl space-y-4">
    {{-- Judul, pindah bulan, dan tombol biaya --}}
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Analisa usaha</h1>
            <p class="text-[13px] text-forest-900/60">Untung atau ruginya {{ $store }} Anda, dan apa yang bisa diperbaiki.</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2 w-full sm:w-auto">
            @if($a)
                <div class="flex-1 sm:flex-none flex items-center justify-between rounded-full bg-white border border-forest-900/10 h-11 px-1">
                    <button type="button" @if($a['prevMonth']) wire:click="$set('month', '{{ $a['prevMonth'] }}')" @else disabled @endif
                            class="tap w-8 sm:w-9 h-9 shrink-0 rounded-full flex items-center justify-center hover:bg-canvas disabled:opacity-25 disabled:hover:bg-transparent" aria-label="Bulan sebelumnya">
                        <x-icon name="chevron-right" class="w-4 h-4 rotate-180" />
                    </button>
                    <span class="sm:px-1 sm:min-w-[130px] text-center text-[13.5px] sm:text-[14px] font-semibold whitespace-nowrap">{{ $a['month']->translatedFormat('F Y') }}</span>
                    <button type="button" @if($a['nextMonth']) wire:click="$set('month', '{{ $a['nextMonth'] }}')" @else disabled @endif
                            class="tap w-8 sm:w-9 h-9 shrink-0 rounded-full flex items-center justify-center hover:bg-canvas disabled:opacity-25 disabled:hover:bg-transparent" aria-label="Bulan berikutnya">
                        <x-icon name="chevron-right" class="w-4 h-4" />
                    </button>
                </div>
            @endif
            <button type="button" x-on:click="{{ $openCosts() }}" class="tap h-11 px-3 sm:px-4 shrink-0 rounded-full bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center gap-1.5 sm:gap-2 transition">
                <x-icon name="settings" class="hidden sm:block w-4 h-4 text-forest-900/60" /> Biaya & modal
            </button>
        </div>
    </div>

    @if(! $a)
        <section class="enter-rise {{ $card }} py-14 text-center">
            <div class="mx-auto w-14 h-14 rounded-2xl bg-canvas flex items-center justify-center text-forest-900/50"><x-icon name="chart" class="w-7 h-7" /></div>
            <h2 class="mt-4 text-[18px] font-bold">Belum ada penjualan</h2>
            <p class="mx-auto mt-1 max-w-sm text-[14px] text-forest-900/65">Analisa muncul setelah transaksi pertama. Sambil menunggu, biaya bulanan dan modal awalnya bisa diisi dulu.</p>
            <button type="button" x-on:click="{{ $openCosts() }}" class="tap mt-5 h-11 px-5 rounded-full bg-forest-900 text-white text-[14px] font-semibold">Isi biaya & modal</button>
        </section>
    @else
        @php
            $v = $a['verdict'];
            $sure = in_array($v, ['up', 'down', 'profit', 'loss', 'early'], true);
            [$chip, $chipIcon, $chipStyle] = match ($v) {
                'up'       => ['Arahnya untung', 'trend-up', 'bg-zest text-forest-900'],
                'profit'   => ['Untung', 'trend-up', 'bg-zest text-forest-900'],
                'down'     => ['Arahnya rugi', 'trend-down', 'bg-rose-500 text-white'],
                'loss'     => ['Rugi', 'trend-down', 'bg-rose-500 text-white'],
                'early'    => [$a['running'] ? 'Masih awal' : 'Data sedikit', 'hourglass', 'bg-white/15 text-white'],
                'unfilled' => ['Biaya belum diisi', 'wallet', 'bg-amber-300 text-forest-900'],
                default    => ['Modal belum lengkap', 'alert', 'bg-amber-300 text-forest-900'],
            };
            $c = $a['coverage'];
            $goods = $fnb ? 'bahan' : 'barang';
            $until = $a['running'] ? 'sampai '.($a['to']->isToday() ? 'hari ini, ' : '').$a['to']->translatedFormat('j F') : $a['month']->translatedFormat('F Y');
            $stats = array_filter([
                ['Rata-rata sehari', $rp($a['perDay'])],
                $sure && $a['need'] ? ['Minimal supaya tidak rugi', $rp($a['need']).' sehari'] : null,
                $sure && $a['forecast'] !== null ? ['Perkiraan akhir bulan', ($a['forecast'] < 0 ? 'Rugi ' : 'Untung ').$rp(abs($a['forecast']))] : null,
            ]);
        @endphp

        <div wire:loading.class="opacity-50" wire:target="month" class="transition-opacity space-y-4">
            {{-- HP: satu kolom dengan urutan sendiri (order-*); layar lebar: dua kolom --}}
            <div class="flex flex-col gap-4 xl:grid xl:grid-cols-12 xl:items-start">
                <div class="contents xl:block xl:col-span-5 xl:space-y-4">

                    {{-- ===== Laba bersih ===== --}}
                    <section class="order-1 enter-rise relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-5 sm:p-6 shadow-xl shadow-forest-900/20" data-hero>
                        <div class="pointer-events-none absolute -top-24 -right-16 w-72 h-72 rounded-full bg-zest/20 blur-3xl"></div>
                        <div class="relative">
                            <span class="inline-flex items-center gap-1.5 h-8 px-3 rounded-full text-[13px] font-bold {{ $chipStyle }}"><x-icon :name="$chipIcon" class="w-4 h-4" stroke="2.2" /> {{ $chip }}</span>
                            <div class="mt-4 text-[13.5px] text-white/70">{{ $v === 'unsure' ? 'Omzet' : ($v === 'unfilled' ? 'Sisa setelah modal '.$goods.($a['shrink'] > 0 ? ($fnb ? ' dan susut' : ' dan barang hilang') : '') : 'Laba bersih') }} {{ $until }}</div>
                            <div class="mt-1 text-[30px] xs:text-[34px] sm:text-[40px] whitespace-nowrap font-extrabold tracking-[-0.03em] leading-none tabular-nums {{ $v !== 'unsure' && $a['net'] < 0 ? 'text-rose-300' : '' }}">
                                {{ $rp($v === 'unsure' ? $a['sales'] : $a['net']) }}
                            </div>

                            @if($v === 'unfilled')
                                <p class="mt-3 text-[14px] leading-relaxed text-white/80">Belum dipotong sewa, gaji, dan listrik. Isi sekali saja, nanti kelihatan untung atau ruginya.</p>
                                <button type="button" x-on:click="{{ $openCosts() }}" class="tap mt-4 h-11 px-5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-[14px] font-bold">Isi biaya bulanan</button>
                            @elseif($v === 'unsure')
                                <p class="mt-3 text-[14px] leading-relaxed text-white/80">{{ max(1, (int) round($a['unknown'] * 100)) }}% penjualannya belum punya harga modal, jadi labanya belum bisa dipastikan.</p>
                                @php $fix = $a['results'][0]['action']; @endphp
                                <a href="{{ $fix['url'] }}" wire:navigate class="tap mt-4 inline-flex items-center h-11 px-5 rounded-full bg-zest hover:bg-zest-hover text-forest-900 text-[14px] font-bold">{{ $fix['label'] }}</a>
                            @else
                                <p class="mt-2 text-[13px] text-white/65">{{ $a['running'] ? 'Biaya baru dihitung '.$a['days'].' hari, bukan sebulan penuh. ' : '' }}{{ collect($a['costs'])->contains('kind', 'salary') ? '' : 'Belum dipotong upah Anda sendiri.' }}</p>
                            @endif

                            @if($a['items']['typos'])
                                <p class="mt-3 flex gap-2 rounded-2xl bg-white/10 px-3 py-2.5 text-[13px] leading-snug"><x-icon name="alert" class="w-4 h-4 mt-px shrink-0 text-amber-300" /> Angka ini bisa keliru, ada harga modal yang perlu dicek.</p>
                            @endif

                            @if($c)
                                <div class="mt-5">
                                    <div class="flex items-baseline justify-between gap-3 text-[13px]">
                                        <span class="text-white/70">Biaya {{ $a['partial'] ? $a['planDays'].' hari' : 'sebulan' }} {{ $rp($a['fullCost']) }}</span>
                                        <b class="tabular-nums">{{ $c['done'] ? 'Tertutup' : $c['percent'].'%' }}</b>
                                    </div>
                                    <div class="mt-2 h-2.5 rounded-full bg-white/15 overflow-hidden" role="img" aria-label="Biaya sebulan tertutup {{ $c['percent'] }} persen">
                                        <div class="h-full rounded-full bg-zest" style="width: {{ $c['percent'] > 0 ? max(2, $c['percent']) : 0 }}%"></div>
                                    </div>
                                    <p class="mt-2 text-[13px] text-white/70">
                                        @if($c['done']) Tertutup sejak tanggal {{ $c['date']->day }}. {{ $a['running'] ? 'Sekarang tinggal untungnya.' : '' }}
                                        @else Kurang {{ $rp($c['left']) }}{{ $a['running'] && $c['date'] ? ' lagi, kira-kira tertutup tanggal '.$c['date']->day : '' }}. @endif
                                    </p>
                                </div>
                            @endif

                            <dl class="mt-5 pt-4 border-t border-white/10 space-y-2">
                                @foreach($stats as [$label, $value])
                                    <div class="flex items-baseline justify-between gap-3 text-[13.5px]"><dt class="text-white/65">{{ $label }}</dt><dd class="font-bold tabular-nums text-right">{{ $value }}</dd></div>
                                @endforeach
                            </dl>
                        </div>
                    </section>

                    {{-- ===== Hitungannya ===== --}}
                    @php
                        $per = fn ($n) => $a['sales'] > 0 ? $n / $a['sales'] * 10_000 : 0;
                        $parts = array_values(array_filter([
                            ['Modal '.$goods, $a['hpp'], '#2a78d6'],
                            ['Potongan ojol', $a['fee'], '#d0457a'],
                            ['Biaya', $a['cost'], '#eda100'],
                            ['Laba bersih', max(0, $a['net']), '#1baf7a'],
                        ], fn ($p) => $p[1] > 0));
                        $spent = $a['hpp'] + $a['fee'] + $a['cost'];
                        $bar = max($a['sales'], $spent, 1);
                        $colors = array_column($parts, 2, 0);
                    @endphp
                    <section class="order-2 enter-rise [--d:60ms] {{ $card }}" data-sums>
                        <h2 class="text-[16px] font-bold">Hitungannya</h2>
                        @if($sure && $a['sales'] > 0)
                            <p class="mt-1 text-[13.5px] text-forest-900/65">
                                @if($a['net'] >= 0) Dari setiap Rp&nbsp;10.000 penjualan, <b class="text-forest-900">{{ $rp($per($a['net'])) }}</b> jadi laba bersih.
                                @else Dari setiap Rp&nbsp;10.000 penjualan, yang keluar {{ $rp($per($spent)) }}. Jadi tekor <b class="text-forest-900">{{ $rp($per($spent) - 10_000) }}</b>. @endif
                            </p>
                            <div class="relative mt-3" aria-hidden="true">
                                <div class="flex gap-[2px] h-4">
                                    @foreach($parts as [$name, $value, $color])
                                        <span class="h-full first:rounded-l-[4px] last:rounded-r-[4px]" style="width: {{ $value / $bar * 100 }}%; background: {{ $color }}" title="{{ $name }}: {{ $rp($value) }}"></span>
                                    @endforeach
                                </div>
                                @if($a['net'] < 0)
                                    <span class="absolute -top-1 -bottom-1 w-[2px] bg-forest-900" style="left: {{ $a['sales'] / $bar * 100 }}%"></span>
                                    <span class="mt-1.5 block text-[12px] font-semibold text-right" style="width: {{ max(30, $a['sales'] / $bar * 100) }}%">Batas penjualan</span>
                                @endif
                            </div>
                        @endif

                        @php
                            $dot = fn (string $k) => isset($colors[$k]) && $sure ? '<span class="w-2.5 h-2.5 shrink-0 rounded-[3px]" style="background:'.$colors[$k].'"></span>' : '';
                            $share = fn ($n) => $a['sales'] > 0 ? round($n / $a['sales'] * 100).'%' : '';
                            $row = 'flex items-center gap-2.5 py-2.5 text-[14px]';
                        @endphp
                        <div class="mt-2 divide-y divide-forest-900/[.07]">
                            <div class="{{ $row }}">
                                <span class="flex-1 min-w-0">Omzet <span class="block text-[12.5px] text-forest-900/55">{{ number_format($a['trx'], 0, ',', '.') }} transaksi, rata-rata {{ $rp($a['basket']) }}</span></span>
                                <b class="tabular-nums">{{ $rp($a['sales']) }}</b>
                            </div>
                            <div class="{{ $row }}">
                                {!! $dot('Modal '.$goods) !!}<span class="flex-1 min-w-0">Modal {{ $goods }} <span class="text-forest-900/50">(HPP)</span></span>
                                <span class="text-[12.5px] text-forest-900/55 tabular-nums">{{ $share($a['hpp']) }}</span>
                                <span class="min-w-[104px] text-right font-semibold tabular-nums">{{ $a['hpp'] > 0 ? '-' : '' }}{{ $rp($a['hpp']) }}</span>
                            </div>
                            @if($a['fee'] > 0)
                                <div class="{{ $row }}">
                                    {!! $dot('Potongan ojol') !!}<span class="flex-1 min-w-0">Potongan ojol</span>
                                    <span class="text-[12.5px] text-forest-900/55 tabular-nums">{{ $share($a['fee']) }}</span>
                                    <span class="min-w-[104px] text-right font-semibold tabular-nums">-{{ $rp($a['fee']) }}</span>
                                </div>
                            @endif
                            @if($a['costs'])
                                <details class="group">
                                    <summary class="{{ $row }} cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                                        {!! $dot('Biaya') !!}<span class="flex-1 min-w-0 flex items-center gap-1">Biaya <x-icon name="chevron-down" class="w-4 h-4 text-forest-900/45 transition-transform group-open:rotate-180" /></span>
                                        <span class="text-[12.5px] text-forest-900/55 tabular-nums">{{ $share($a['cost']) }}</span>
                                        <span class="min-w-[104px] text-right font-semibold tabular-nums">-{{ $rp($a['cost']) }}</span>
                                    </summary>
                                    <ul class="pb-3 pl-5 space-y-2 text-[13.5px]">
                                        @foreach($a['costs'] as $item)
                                            <li class="flex items-baseline gap-3">
                                                <span class="flex-1 min-w-0">{{ $item['name'] }}
                                                    @if($item['amount'] !== $item['monthly'])<span class="block text-[12.5px] text-forest-900/55">sebulan {{ $rp($item['monthly']) }}</span>
                                                    @elseif($item['period'] === 'once')<span class="block text-[12.5px] text-forest-900/55">sekali saja</span>@endif
                                                </span>
                                                <span class="tabular-nums text-forest-900/80">{{ $rp($item['amount']) }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            <div class="{{ $row }} !py-3 text-[15px] font-bold">
                                {!! $dot('Laba bersih') !!}<span class="flex-1 min-w-0">{{ $a['filled'] ? ($a['net'] < 0 ? 'Rugi' : 'Laba bersih') : 'Sisa sebelum sewa, gaji, dan listrik' }}</span>
                                <span class="tabular-nums {{ $a['net'] < 0 ? 'text-rose-600' : '' }}">{{ $rp($a['net']) }}</span>
                            </div>
                        </div>

                        @php
                            $notes = array_filter([
                                $a['unknown'] > .005 ? max(1, (int) round($a['unknown'] * 100)).'% penjualan belum punya harga modal, jadi laba sebenarnya lebih kecil.' : null,
                                $a['extras'] > $a['sales'] * .03 ? 'Termasuk '.$rp($a['extras']).' dari pilihan tambahan (topping, ukuran) yang modalnya belum dihitung.' : null,
                                $a['partial'] && $a['filled'] ? 'Biaya dihitung mulai '.$a['from']->translatedFormat('j F').($a['clipped'] ? ', batas riwayat Paket Gratis.' : ', hari pertama jualan.') : null,
                            ]);
                        @endphp
                        @if($notes)
                            <ul class="mt-1 space-y-1 text-[13px] leading-snug text-forest-900/65">@foreach($notes as $n)<li>{{ $n }}</li>@endforeach</ul>
                        @endif
                    </section>

                    {{-- ===== Balik modal ===== --}}
                    @php $p = $a['payback']; @endphp
                    <section class="order-5 enter-rise [--d:100ms] {{ $card }}" data-payback>
                        <div class="flex items-center gap-2.5"><span class="{{ $badge }}"><x-icon name="history" class="w-[18px] h-[18px]" /></span><h2 class="text-[16px] font-bold">Balik modal</h2></div>
                        @if(! $p)
                            <p class="mt-3 text-[14px] text-forest-900/70">Ingin tahu kapan modal kembali? Isi uang yang dipakai untuk membuka usaha, misalnya {{ $fnb ? 'gerobak, kompor, dan renovasi' : 'rak, etalase, dan stok pertama' }}.</p>
                            <button type="button" x-on:click="{{ $openCosts() }}" class="tap mt-3 h-10 px-4 rounded-full border border-forest-900/15 hover:border-forest-900/35 text-[13.5px] font-semibold">Isi modal awal</button>
                        @elseif($p['state'] === 'clipped')
                            <p class="mt-3 text-[14px] text-forest-900/70">Paket ini hanya menampilkan penjualan mulai {{ $p['from']->translatedFormat('j F') }}, jadi laba sebelum itu tidak ikut terhitung. Balik modal ada di Paket Lengkap.</p>
                        @elseif(in_array($p['state'], ['unfilled', 'unsure'], true))
                            <p class="mt-3 text-[14px] text-forest-900/70">{{ $p['state'] === 'unfilled' ? 'Isi biaya bulanan dulu, karena balik modal dihitung dari laba bersih.' : 'Lengkapi dulu harga modal '.$thing.'nya, karena balik modal dihitung dari laba bersih.' }}</p>
                        @else
                            <div class="mt-3 text-[20px] font-bold leading-tight">
                                {{ match ($p['state']) {
                                    'done'  => 'Sudah kembali',
                                    'never' => 'Belum bisa diperkirakan',
                                    'soon'  => 'Muncul setelah sebulan jualan',
                                    default => $p['months'] > 60 ? 'Lebih dari 5 tahun lagi' : '± '.max(1, $p['months']).' bulan lagi',
                                } }}
                            </div>
                            <div class="mt-3 h-2.5 rounded-full bg-canvas overflow-hidden" role="img" aria-label="Modal kembali {{ $p['percent'] }} persen"><div class="h-full rounded-full bg-forest-900" style="width: {{ $p['percent'] > 0 ? max(2, $p['percent']) : 0 }}%"></div></div>
                            <p class="mt-2 text-[13.5px] text-forest-900/70">
                                {{ $rp(max(0, $p['back'])) }} dari {{ $rp($p['capital']) }}. Dihitung dari laba bersih sejak {{ $p['from']->translatedFormat('j F Y') }}.
                                {{ match ($p['state']) { 'never' => 'Beberapa bulan terakhir belum ada laba untuk menutupnya.', 'soon' => 'Minggu-minggu pertama biasanya belum menggambarkan hari biasa.', default => '' } }}
                            </p>
                        @endif
                    </section>

                    {{-- ===== Laba bukan uang di tangan ===== --}}
                    @if($cash = $a['cash'])
                        <section class="order-6 enter-rise [--d:120ms] {{ $card }}" data-cash>
                            <div class="flex items-center gap-2.5"><span class="{{ $badge }}"><x-icon name="wallet" class="w-[18px] h-[18px]" /></span><h2 class="text-[16px] font-bold">Uangnya ke mana?</h2></div>
                            @php
                                $flow = array_filter([
                                    [$a['net'] < 0 ? 'Rugi' : 'Laba bersih', $a['net'], false],
                                    $cash['stock'] !== 0 ? [$cash['stock'] > 0 ? 'Jadi stok, belanja lebih banyak dari yang terjual' : 'Stok berkurang, jadi uang', -$cash['stock'], true] : null,
                                    $cash['debt'] !== 0 ? [$cash['debt'] > 0 ? 'Masih dihutang pelanggan' : 'Hutang lama yang dibayar', -$cash['debt'], true] : null,
                                ]);
                            @endphp
                            <dl class="mt-2 divide-y divide-forest-900/[.07] text-[14px]">
                                @foreach($flow as [$label, $value, $signed])
                                    <div class="flex items-baseline gap-3 py-2.5"><dt class="flex-1 min-w-0">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ $signed && $value > 0 ? '+' : '' }}{{ $rp($value) }}</dd></div>
                                @endforeach
                                <div class="flex items-baseline gap-3 py-2.5 font-bold"><dt class="flex-1 min-w-0">{{ $cash['left'] < 0 ? 'Uang kira-kira berkurang' : 'Uang kira-kira bertambah' }}</dt><dd class="tabular-nums">{{ $rp(abs($cash['left'])) }}</dd></div>
                            </dl>
                            <p class="mt-1 text-[13px] leading-snug text-forest-900/65">Kalau uang di tangan jauh lebih sedikit, biasanya terpakai untuk rumah, cicilan, atau belanja yang belum dicatat.</p>
                        </section>
                    @endif

                    @if($stock = $a['items']['stock'])
                        <section class="order-7 enter-rise [--d:140ms] {{ $card }} flex items-center gap-3.5">
                            <span class="{{ $badge }}"><x-icon name="package" class="w-[18px] h-[18px]" /></span>
                            <div class="min-w-0">
                                <div class="text-[13.5px] text-forest-900/65">Uang yang jadi stok sekarang</div>
                                <div class="text-[18px] font-bold tabular-nums">{{ $rp($stock['value']) }}</div>
                                @if($stock['days'])<div class="text-[13px] text-forest-900/65">Cukup untuk sekitar {{ $stock['days'] }} hari jualan.</div>@endif
                            </div>
                        </section>
                    @endif
                </div>

                <div class="contents xl:block xl:col-span-7 xl:space-y-4">
                    {{-- ===== Hasilnya ===== --}}
                    <section class="order-3 enter-rise [--d:60ms] {{ $card }}" data-results>
                        <h2 class="text-[16px] font-bold">Hasilnya</h2>
                        <ul class="mt-3 space-y-3.5">
                            @foreach($a['results'] as $r)
                                <li class="flex gap-3">
                                    <span class="w-9 h-9 shrink-0 rounded-xl flex items-center justify-center {{ $tones[$r['tone']] }}"><x-icon :name="$r['icon']" class="w-[18px] h-[18px]" /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[14.5px] font-semibold leading-snug">{{ $r['title'] }}</div>
                                        <p class="mt-0.5 text-[13.5px] leading-snug text-forest-900/70">{{ $r['text'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    </section>

                    {{-- ===== Saran ===== --}}
                    <section class="order-4 enter-rise [--d:100ms] {{ $card }}" data-todos x-data="{ all: false }">
                        <h2 class="text-[16px] font-bold">Saran</h2>
                        @if(! $a['todos'])
                            <p class="mt-2 text-[14px] text-forest-900/70">{{ match (true) {
                                $v === 'unfilled' => 'Isi biaya bulanan dulu, supaya sarannya tepat.',
                                ! $a['ready'], $v === 'early' => $a['running'] ? 'Saran muncul setelah beberapa hari jualan lagi.' : 'Datanya terlalu sedikit untuk memberi saran.',
                                in_array($v, ['down', 'loss'], true) => 'Ruginya dari biaya sekali saja. Jualannya sendiri sudah berjalan baik.',
                                default => 'Belum ada yang perlu dibereskan. Pertahankan.',
                            } }}</p>
                        @endif
                        <ul class="mt-3 space-y-2.5">
                            @foreach($a['todos'] as $i => $t)
                                <li class="rounded-2xl border border-forest-900/10 p-4 flex gap-3" @if($i > 2) x-show="all" x-cloak @endif>
                                    <span class="w-9 h-9 shrink-0 rounded-xl flex items-center justify-center {{ $tones[$t['tone']] }}"><x-icon :name="$t['icon']" class="w-[18px] h-[18px]" /></span>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[14.5px] font-semibold leading-snug">{{ $t['title'] }}</div>
                                        <p class="mt-1 text-[13.5px] leading-snug text-forest-900/70">{{ $t['text'] }}</p>
                                        @if(isset($t['action']['url']))
                                            <a href="{{ $t['action']['url'] }}" wire:navigate class="mt-2 inline-flex items-center gap-1 min-h-[32px] text-[13.5px] font-semibold underline decoration-forest-900/25 underline-offset-4 hover:decoration-forest-900">{{ $t['action']['label'] }}</a>
                                        @elseif($t['action'])
                                            <button type="button" x-on:click="{{ $openCosts() }}" class="mt-2 inline-flex items-center gap-1 min-h-[32px] text-[13.5px] font-semibold underline decoration-forest-900/25 underline-offset-4 hover:decoration-forest-900">{{ $t['action']['label'] }}</button>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                        @if(count($a['todos']) > 3)
                            <button type="button" x-show="! all" @click="all = true" class="tap mt-3 w-full h-11 rounded-full border border-forest-900/15 hover:border-forest-900/35 text-[14px] font-semibold">Lihat {{ count($a['todos']) - 3 }} saran lainnya</button>
                        @endif
                    </section>

                    {{-- ===== Laba per bulan ===== --}}
                    @php $history = collect($a['history']); @endphp
                    @if($history->count() > 1 && $history->every(fn ($h) => $h['filled'] && $h['verdict'] !== 'unsure'))
                        @php
                            $up = max(0, $history->max('net'));
                            $down = max(0, -$history->min('net'));
                            $span = max(1, $up + $down);
                        @endphp
                        <section class="order-8 enter-rise [--d:120ms] {{ $card }}" data-history>
                            <h2 class="text-[16px] font-bold">Laba bersih per bulan</h2>
                            <div class="mt-4 flex gap-2 sm:gap-4">
                                @foreach($history as $h)
                                    @php $size = abs($h['net']) / $span * 120; @endphp
                                    <div class="flex-1 min-w-0 text-center" title="{{ $h['month']->translatedFormat('F Y') }}: {{ $rp($h['net']) }}">
                                        {{-- Atas garis nol untuk laba, bawah untuk rugi; tingginya dibagi sesuai yang terbesar --}}
                                        <div class="flex flex-col items-center justify-end" style="height: {{ $up / $span * 120 + 22 }}px">
                                            @if($h['net'] >= 0)
                                                <span class="text-[12.5px] font-bold tabular-nums whitespace-nowrap">{{ $short($h['net']) }}</span>
                                                <span class="mt-1 w-full max-w-[44px] rounded-t-[4px] {{ $h['running'] ? 'bg-forest-900/45' : 'bg-forest-900' }}" style="height: {{ max(2, $size) }}px"></span>
                                            @endif
                                        </div>
                                        <div class="h-px bg-forest-900/20"></div>
                                        @if($down > 0)
                                            <div class="flex flex-col items-center" style="height: {{ $down / $span * 120 + 22 }}px">
                                                @if($h['net'] < 0)
                                                    <span class="mb-1 w-full max-w-[44px] rounded-b-[4px] {{ $h['running'] ? 'bg-rose-400' : 'bg-rose-600' }}" style="height: {{ max(2, $size) }}px"></span>
                                                    <span class="text-[12.5px] font-bold tabular-nums whitespace-nowrap text-rose-700">{{ $short($h['net']) }}</span>
                                                @endif
                                            </div>
                                        @endif
                                        <div class="mt-1.5 text-[12.5px] {{ $h['key'] === $a['key'] ? 'font-bold' : 'text-forest-900/65' }}">{{ $h['month']->translatedFormat('M') }}</div>
                                    </div>
                                @endforeach
                            </div>
                            @if($history->contains('running', true) || $history->contains('partial', true))
                                <p class="mt-2 text-[13px] text-forest-900/60">{{ implode(' ', array_filter([
                                    $history->contains('running', true) ? 'Warna muda: bulan ini, masih berjalan.' : null,
                                    $history->contains('partial', true) ? $history->firstWhere('partial', true)['month']->translatedFormat('F').' dihitung mulai tanggal '.$history->firstWhere('partial', true)['from']->day.'.' : null,
                                ])) }}</p>
                            @endif
                        </section>
                    @endif
                </div>
            </div>

            {{-- ===== Jam & hari ramai ===== --}}
            <section class="enter-rise [--d:140ms] {{ $card }}" data-hours>
                <h2 class="text-[16px] font-bold">Jam ramai</h2>
                @if(! $a['hours'])
                    <p class="mt-2 text-[14px] text-forest-900/70">Muncul setelah ada 100 transaksi dari paling sedikit 5 hari jualan, supaya tidak salah menilai.</p>
                @else
                    @php
                        $hours = $a['hours']['hours'];
                        $top = $hours->max() ?: 1;
                        $isPeak = fn ($h) => collect($a['hours']['peaks'])->contains(fn ($r) => $h >= $r[0] && $h < $r[1]);
                        $n = 0;
                    @endphp
                    <p class="mt-1 text-[13.5px] text-forest-900/65">Rata-rata pembeli per jam, {{ $a['window']['from']->translatedFormat('j M') }} sampai {{ $a['window']['to']->translatedFormat('j M') }}.</p>
                    <div class="{{ $a['hours']['days']->isNotEmpty() ? 'lg:grid lg:grid-cols-2 lg:gap-10 lg:items-end' : '' }}">
                        <div class="mt-9" x-data="{ hv: null }" @mouseleave="hv = null">
                            <div class="flex items-end gap-[2px] h-[110px]" role="img" aria-label="Paling ramai jam {{ collect($a['hours']['peaks'])->map(fn ($r) => $r[0].' sampai '.$r[1])->implode(' dan ') }}">
                                @foreach($hours as $h => $value)
                                    @php $height = $value > 0 ? max(3, $value / $top * 100) : 0; @endphp
                                    <div class="relative flex-1 h-full flex items-end" @mouseenter="hv = {{ $h }}" @touchstart.passive="hv = {{ $h }}">
                                        <div class="w-full rounded-t-[4px] {{ $height ? ($isPeak($h) ? 'bg-forest-900' : 'bg-forest-900/25') : 'bg-forest-900/10' }}" style="height: {{ $height ?: 2 }}%"></div>
                                        <div x-show="hv === {{ $h }}" x-cloak class="pointer-events-none absolute z-10 mb-1.5 rounded-xl bg-forest-900 text-white px-2.5 py-1.5 text-[12.5px] whitespace-nowrap shadow-lg {{ $n < 2 ? 'left-0' : ($n > $hours->count() - 3 ? 'right-0' : 'left-1/2 -translate-x-1/2') }}" style="bottom: {{ $height }}%">
                                            Jam {{ $h }}-{{ $h + 1 }}: <b>{{ number_format($value, 1, ',', '.') }}</b> pembeli
                                        </div>
                                    </div>
                                    @php $n++; @endphp
                                @endforeach
                            </div>
                            <div class="mt-1.5 flex gap-[2px] text-[12px] text-forest-900/60">
                                @foreach($hours as $h => $value)<span class="flex-1 text-center">{{ $loop->index % 2 === 0 ? $h : '' }}</span>@endforeach
                            </div>
                        </div>
                        @if($a['hours']['days']->isNotEmpty())
                            @php $dayMax = $a['hours']['days']->max() ?: 1; @endphp
                            <div>
                            <h3 class="mt-5 text-[14px] font-semibold">Omzet rata-rata per hari</h3>
                            <ul class="mt-2 space-y-1.5 text-[13px]">
                                @foreach($a['hours']['days'] as $d => $value)
                                    <li class="flex items-center gap-3">
                                        <span class="w-12 shrink-0 text-forest-900/70">{{ now()->startOfWeek()->addDays($d - 1)->translatedFormat('l') }}</span>
                                        <span class="flex-1 h-2 rounded-full bg-canvas overflow-hidden"><span class="block h-full rounded-full {{ $d === $a['hours']['best'] ? 'bg-forest-900' : 'bg-forest-900/35' }}" style="width: {{ $value ? max(2, $value / $dayMax * 100) : 0 }}%"></span></span>
                                        <span class="w-[92px] shrink-0 text-right font-semibold tabular-nums">{{ $value === null ? 'Tutup' : $rp($value) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            </div>
                        @endif
                    </div>
                @endif
            </section>

            {{-- ===== Daftar menu/barang per kelompok ===== --}}
            @php
                $labels = [
                    'star'    => ['Laris & untung', 'Andalan Anda. Jangan sampai habis.'],
                    'draw'    => ['Penarik pembeli', 'Untungnya tipis, tapi bikin orang datang. Wajar untuk rokok, beras, gula, dan minyak. Jangan sampai kosong.'],
                    'thin'    => ['Laris, untung tipis', $fnb ? 'Naikkan harganya bertahap, atau kurangi sedikit takarannya.' : 'Untungnya jauh di bawah barang sejenis. Cek harga jual atau suppliernya.'],
                    'promo'   => ['Untung besar, kurang laris', $fnb ? 'Tawarkan ke pembeli, atau taruh di urutan atas menu.' : 'Taruh di tempat yang gampang terlihat.'],
                    'slow'    => ['Kurang laris', 'Paling sedikit dibeli dibanding '.$thing.' lain. '.($fnb ? 'Tidak perlu menyiapkan banyak.' : 'Jangan menyetok banyak.')],
                    'idle'    => ['Tidak terjual', 'Tidak ada yang membeli sama sekali di rentang ini.'],
                    'loss'    => ['Di bawah modal', 'Setiap terjual justru rugi. Betulkan harganya dulu.'],
                    'unknown' => ['Belum ada modal', 'Untungnya belum bisa dihitung karena harga modalnya kosong.'],
                ];
                $groups = collect($labels)->intersectByKeys($a['items']['groups']);
            @endphp
            @if($a['ready'] && $groups->isNotEmpty())
                <section class="enter-rise [--d:160ms] {{ $card }}" data-groups x-data="{ tab: '{{ $groups->keys()->first() }}', more: false }" wire:key="groups-{{ $a['key'] }}">
                    <h2 class="text-[16px] font-bold">{{ BusinessType::term('product') }} Anda</h2>
                    <p class="mt-0.5 text-[13.5px] text-forest-900/65">Dari penjualan {{ $a['window']['from']->translatedFormat('j M') }} sampai {{ $a['window']['to']->translatedFormat('j M') }}, dengan harga dan modal sekarang.</p>
                    <div class="mt-3 flex flex-wrap gap-2" role="tablist" aria-label="Kelompok {{ $thing }}">
                        @foreach($groups as $k => [$label, $hint])
                            <button type="button" role="tab" @click="tab = '{{ $k }}'; more = false" :aria-selected="tab === '{{ $k }}'"
                                    class="tap h-9 px-3.5 rounded-full border text-[13px] font-semibold transition-colors"
                                    :class="tab === '{{ $k }}' ? 'bg-forest-900 border-forest-900 text-white' : 'border-forest-900/15 text-forest-900/75 hover:border-forest-900/35'">{{ $label }} <span class="ml-1.5 opacity-60 tabular-nums">{{ $a['items']['groups'][$k]->count() }}</span></button>
                        @endforeach
                    </div>
                    @foreach($groups as $k => [$label, $hint])
                        @php $rows = $a['items']['groups'][$k]; @endphp
                        <div x-show="tab === '{{ $k }}'" role="tabpanel" @unless($loop->first) x-cloak @endunless>
                            <p class="mt-3 text-[13.5px] text-forest-900/70">{{ $hint }}</p>
                            <ul class="mt-2 divide-y divide-forest-900/[.07]">
                                @foreach($rows as $i => $r)
                                    <li @if($i > 7) x-show="more" x-cloak @endif>
                                        <a href="{{ route('products.edit', $r['id']) }}" wire:navigate class="group flex items-center gap-3 py-2.5">
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-[14px] font-medium group-hover:underline underline-offset-4">{{ $r['name'] }}</span>
                                                <span class="block text-[12.5px] text-forest-900/60">Dijual {{ $rp($r['price']) }}{{ $r['cost'] > 0 ? ', modal '.$rp($r['cost']) : '' }}{{ $r['active'] ? '' : ' (nonaktif)' }}</span>
                                            </span>
                                            <span class="shrink-0 text-right">
                                                <span class="block text-[14px] font-semibold tabular-nums">{{ $r['qty'] > 0 ? number_format($r['qty'], 0, ',', '.').' terjual' : ($r['stockValue'] > 0 ? 'Stok '.$r['stock'] : '-') }}</span>
                                                @if($r['cost'] > 0)<span class="block text-[12.5px] tabular-nums {{ $r['unit'] < 0 ? 'text-rose-600' : 'text-forest-900/60' }}">{{ $r['unit'] < 0 ? 'rugi '.$rp(-$r['unit']) : 'untung '.round($r['margin'] * 100).'%' }}</span>@endif
                                            </span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                            @if($rows->count() > 8)
                                <button type="button" x-show="! more" @click="more = true" class="tap mt-2 h-10 px-4 rounded-full border border-forest-900/15 hover:border-forest-900/35 text-[13.5px] font-semibold">Lihat semua ({{ $rows->count() }})</button>
                            @endif
                        </div>
                    @endforeach
                </section>
            @endif

            {{-- ===== Cara menghitung ===== --}}
            <details class="{{ $card }} group">
                <summary class="flex items-center justify-between gap-3 cursor-pointer list-none [&::-webkit-details-marker]:hidden text-[15px] font-bold">Cara menghitungnya <x-icon name="chevron-down" class="w-5 h-5 text-forest-900/45 transition-transform group-open:rotate-180" /></summary>
                <ul class="mt-3 max-w-3xl space-y-2 text-[13.5px] leading-relaxed text-forest-900/75 list-disc pl-5">
                    <li><b>Omzet</b> dari transaksi yang sudah selesai. Yang dibatalkan dan tagihan yang belum dibayar tidak ikut.</li>
                    <li><b>Modal {{ $goods }}</b> memakai harga modal saat terjual{{ $fnb ? ', termasuk kemasan bungkus' : '' }}. Kalau waktu itu belum diisi atau salah ketik, dipakai harga modal sekarang.</li>
                    @if($fnb)<li><b>Potongan ojol</b> dari persen yang Anda isi di Biaya & modal, dikalikan penjualan lewat aplikasi itu.</li>@endif
                    <li><b>Biaya</b> tahunan, bulanan, dan mingguan dibagi rata per hari. Bulan berjalan baru dihitung sampai hari terakhir yang ada penjualannya.</li>
                    <li><b>Perkiraan akhir bulan</b> dari rata-rata hari yang sudah selesai. Hari ini belum ikut dirata-rata, karena masih berjalan. Kalau sudah lebih ramai dari biasanya, kelebihannya ikut dihitung.</li>
                    <li><b>Balik modal</b> dari laba bersih yang terkumpul. Bulan tanpa penjualan tercatat tidak ikut dihitung.</li>
                    <li>Angkanya hanya untuk {{ TenantContext::current()->name }}. {{ BusinessType::term('store') }} lain dilihat dari {{ mb_strtolower(BusinessType::term('store')) }}nya masing-masing.</li>
                </ul>
            </details>
        </div>
    @endif

    <livewire:reports.analysis-costs />
</div>

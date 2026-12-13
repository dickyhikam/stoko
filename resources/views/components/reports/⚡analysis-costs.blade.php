<?php

use App\Models\BusinessCost;
use App\Models\Sale;
use App\Models\SalesChannel;
use App\Models\Tenant;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Pop-up "Biaya & modal" di Analisa usaha. Terpisah dari halamannya supaya mengisi form tidak menghitung ulang semua angka. */
new class extends Component
{
    public bool $open = false;

    /** Biaya yang disimpan berlaku mulai bulan ini ("2026-12"). */
    #[Locked]
    public string $month = '';

    /** Toko yang formnya dibuka: kalau pemilik pindah toko di tab lain, isiannya tidak boleh masuk ke toko yang baru. */
    #[Locked]
    public int $tenantId = 0;

    /** Baris "other" namanya diisi sendiri; jenis lainnya dari BusinessCost::presets(). @var list<array{kind:string, name:string, amount:string, period:string}> */
    public array $rows = [];
    public string $capital = '';
    /** Potongan aplikasi ojol yang dipakai. @var array<string, int|string> */
    public array $commission = [];

    private function guard(): void
    {
        abort_unless(TenantContext::role() === 'owner' && PlanLimits::can(TenantContext::current(), 'business_analysis'), 403);
    }

    private function int(mixed $v): int
    {
        return (int) preg_replace('/\D/', '', (string) $v);
    }

    /** 15000 → "15.000"; nol dikosongkan. */
    private function dots(int $n): string
    {
        return $n > 0 ? number_format($n, 0, ',', '.') : '';
    }

    #[On('open-costs')]
    public function show(string $month): void
    {
        $this->guard();
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) && $month <= now()->format('Y-m'), 404);
        $this->resetValidation();
        $this->month = $month;
        $this->tenantId = TenantContext::id();

        $items = collect(BusinessCost::pick(BusinessCost::all()->keyBy('month'), $month));
        $presets = BusinessCost::presets();
        $this->rows = [];
        foreach ($presets as $kind => $name) {
            $item = $items->firstWhere('kind', $kind);
            $this->rows[] = ['kind' => $kind, 'name' => $name, 'amount' => $this->dots((int) ($item['amount'] ?? 0)), 'period' => $item['period'] ?? 'month'];
        }
        foreach ($items->whereNotIn('kind', array_keys($presets)) as $item) {
            $this->rows[] = ['kind' => 'other', 'name' => $item['name'], 'amount' => $this->dots((int) $item['amount']), 'period' => $item['period']];
        }
        $this->capital = $this->dots((int) TenantContext::current()->startup_capital);
        $this->commission = $this->channels()->map(fn ($c) => $c->commission_percent)->all();
        $this->open = true;
    }

    /** Kanal ojol yang aktif atau pernah dipakai. */
    private function channels()
    {
        if (! BusinessType::allows('channel_prices')) {
            return collect();
        }
        $used = Sale::completed()->whereNotNull('channel')->distinct()->pluck('channel')->all();

        return SalesChannel::forTenant()->filter(fn ($c) => $c->is_active || in_array($c->code, $used, true));
    }

    public function addRow(): void
    {
        $this->rows[] = ['kind' => 'other', 'name' => '', 'amount' => '', 'period' => 'month'];
    }

    /** Titik ribuan dirapikan lagi sebelum form digambar ulang: yang dikirim browser bisa baru setengah jadi ("30.0000"). */
    private function tidy(): void
    {
        foreach ($this->rows as $i => $r) {
            $this->rows[$i]['amount'] = $this->dots($this->int($r['amount'] ?? ''));
        }
        $this->capital = $this->dots($this->int($this->capital));
    }

    public function removeRow(int $i): void
    {
        $this->tidy();
        if (($this->rows[$i]['kind'] ?? null) === 'other') {
            unset($this->rows[$i]);
            $this->rows = array_values($this->rows);
            $this->resetValidation();
        }
    }

    public function save(): void
    {
        $this->guard();
        if ($this->tenantId !== TenantContext::id()) {
            $this->open = false;
            $this->dispatch('toast', message: 'Belum disimpan. Anda sudah pindah ke '.TenantContext::current()->name.', buka lagi formnya.', type: 'warning');

            return;
        }
        $this->tidy();
        // Baris tambahan yang dibiarkan kosong tidak dianggap salah isi
        $this->rows = array_values(array_filter($this->rows, fn ($r) => $r['kind'] !== 'other' || trim($r['name']) !== '' || $this->int($r['amount']) > 0));

        $max = fn (int $limit) => fn ($a, $v, $fail) => $this->int($v) <= $limit ?: $fail('Angkanya terlalu besar.');
        $this->validate([
            'rows'          => ['array', 'max:30'],
            'rows.*.name'   => ['required', 'string', 'max:40'],
            'rows.*.amount' => ['nullable', 'string', $max(10_000_000_000)],
            'rows.*.period' => ['required', Rule::in(array_keys(BusinessCost::PERIODS))],
            'capital'       => ['nullable', 'string', $max(1_000_000_000_000)],
            'commission.*'  => ['required', 'integer', 'min:0', 'max:60'],
        ], [], ['rows.*.name' => 'Nama biaya', 'commission.*' => 'Potongan']);

        $presets = BusinessCost::presets();
        $items = collect($this->rows)->map(fn ($r) => [
            'kind'   => isset($presets[$r['kind']]) ? $r['kind'] : 'other',
            'name'   => $presets[$r['kind']] ?? trim($r['name']),
            'amount' => $this->int($r['amount']),
            'period' => $r['period'],
        ])->where('amount', '>', 0)->values()->all();

        // Hanya modal awal yang diisi: biayanya tetap "belum diisi", bukan Rp 0. Kalau disimpan kosong, labanya terlihat jauh lebih besar
        if ($items !== [] || BusinessCost::exists()) {
            BusinessCost::updateOrCreate(['month' => $this->month], ['items' => $items]);
        }
        TenantContext::current()->forceFill(['startup_capital' => $this->int($this->capital) ?: null])->save();
        foreach ($this->channels() as $code => $channel) {
            if (isset($this->commission[$code])) {
                $channel->update(['commission_percent' => (int) $this->commission[$code]]);
            }
        }

        $this->open = false;
        $this->dispatch('toast', message: 'Biaya & modal disimpan');
        $this->dispatch('costs-saved');
    }

    public function with(): array
    {
        if (! $this->open) {
            return [];
        }
        $month = Carbon::parse($this->month.'-01');

        return [
            'monthName' => $month->translatedFormat('F Y'),
            // Bulan sebelumnya sudah punya daftar sendiri? Kalau belum, daftar ini juga dipakai untuk bulan-bulan sebelumnya
            'hasOlder'  => BusinessCost::where('month', '<', $this->month)->exists(),
            'next'      => ($next = BusinessCost::where('month', '>', $this->month)->min('month')) ? Carbon::parse($next.'-01') : null,
            'firstSale' => ($first = Sale::completed()->min('created_at')) ? Carbon::parse($first) : null,
            'branched'  => TenantContext::current()->parent_id !== null || Tenant::where('parent_id', TenantContext::id())->exists(),
            'channels'  => $this->channels(),
            // Jumlah kali per bulan untuk total di bawah form, sama dengan hitungan BusinessCost::monthly()
            'factors'   => collect(BusinessCost::PERIODS)->map(fn ($l, $p) => BusinessCost::monthly(['amount' => 1, 'period' => $p], $month->daysInMonth, 26)),
        ];
    }
};
?>

@php
    $input = 'w-full h-11 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-[15px] font-semibold';
    // Titik ribuan muncul sambil mengetik; server membuang semua yang bukan angka
    $dots = 'x-on:input="$el.value = $el.value.replace(/\\D/g, \'\').replace(/\\B(?=(\\d{3})+$)/g, \'.\')"';
@endphp

<div>
    @if($open)
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('open', false)">
            <div @click.outside="$wire.set('open', false)" role="dialog" aria-modal="true" aria-label="Biaya dan modal"
                 class="w-full sm:max-w-lg bg-white text-forest-900 rounded-t-[28px] sm:rounded-[28px] shadow-2xl max-h-[92vh] flex flex-col">
                <div class="px-5 py-3 border-b border-line flex items-center justify-between gap-3">
                    <div class="font-semibold">Biaya & modal</div>
                    <button type="button" wire:click="$set('open', false)" class="tap w-9 h-9 shrink-0 rounded-full bg-surface-soft flex items-center justify-center" aria-label="Tutup"><x-icon name="x" class="w-4 h-4" /></button>
                </div>

                <form novalidate wire:submit="save" class="flex-1 min-h-0 flex flex-col">
                    <div class="flex-1 overflow-y-auto overscroll-contain px-5 py-4 space-y-6">
                        <section>
                            <h3 class="text-[15px] font-semibold">Biaya rutin</h3>
                            <p class="mt-0.5 text-[13px] text-forest-900/65">Kosongkan yang tidak ada.@if($branched) Isi untuk {{ TenantContext::current()->name }} saja, {{ mb_strtolower(BusinessType::term('store')) }} lain diisi di tempatnya masing-masing.@endif</p>
                            <p class="mt-2.5 flex gap-2 rounded-xl bg-amber-50 px-3 py-2.5 text-[13px] leading-snug text-amber-900"><x-icon name="alert" class="w-4 h-4 mt-px shrink-0" /> {{ BusinessType::isFnb() ? 'Belanja bahan dan potongan ojol jangan ditulis di sini. Keduanya sudah dihitung otomatis.' : 'Kulakan barang jangan ditulis di sini. Sudah dihitung dari harga modal barang yang terjual.' }}</p>
                            <ul class="mt-3 space-y-3">
                                @foreach($rows as $i => $r)
                                    <li wire:key="cost-{{ $i }}">
                                        @if($r['kind'] === 'other')
                                            <div class="flex items-center gap-2">
                                                <input type="text" wire:model="rows.{{ $i }}.name" placeholder="Nama biaya, mis. iuran pasar" aria-label="Nama biaya" maxlength="40" class="{{ $input }} !h-10 !font-medium !text-[14px]">
                                                <button type="button" wire:click="removeRow({{ $i }})" class="tap w-9 h-9 shrink-0 rounded-full text-forest-900/45 hover:text-rose-600 flex items-center justify-center" aria-label="Hapus biaya"><x-icon name="x" class="w-4 h-4" /></button>
                                            </div>
                                            {{-- Belanja dagangan yang ikut ditulis akan terpotong dua kali: diingatkan, tidak dilarang --}}
                                            <p x-show="/belanja|bahan|kulak|stok|gofood|grab|shopee|komisi/i.test($wire.rows[{{ $i }}]?.name ?? '')" x-cloak class="mt-1 text-[12.5px] text-amber-800">Kalau ini belanja {{ BusinessType::isFnb() ? 'bahan atau potongan ojol' : 'barang dagangan' }}, hapus saja supaya tidak terhitung dua kali.</p>
                                            @error("rows.$i.name") <span data-error="{{ "rows.$i.name" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                        @else
                                            <div class="text-[13px] font-semibold text-forest-900/80">{{ $r['name'] }}</div>
                                            @if($r['kind'] === 'salary')<p class="text-[12.5px] leading-snug text-forest-900/60">Anda sendiri juga kerja di sini? Masukkan juga jatah bulanan Anda, supaya laba bersihnya jujur.</p>@endif
                                        @endif
                                        <div class="mt-1.5 flex flex-wrap gap-2">
                                            <span class="relative flex-1 min-w-[150px]">
                                                <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-[13px] text-forest-900/50 pointer-events-none">Rp</span>
                                                <input type="text" inputmode="numeric" wire:model="rows.{{ $i }}.amount" {!! $dots !!} placeholder="0" aria-label="Jumlah {{ $r['name'] ?: 'biaya lain' }}" class="{{ $input }} pl-10">
                                            </span>
                                            <x-ui.select wire:model="rows.{{ $i }}.period" wrapper="w-[138px] shrink-0" class="h-11 px-3 text-[13.5px]" ariaLabel="Dibayar" :options="BusinessCost::PERIODS" />
                                        </div>
                                        @error("rows.$i.amount") <span data-error="{{ "rows.$i.amount" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                    </li>
                                @endforeach
                            </ul>
                            <button type="button" wire:click="addRow" class="tap mt-3 h-10 px-4 rounded-xl border border-dashed border-forest-900/25 hover:border-forest-900/45 text-[13.5px] font-semibold">+ Biaya lain</button>
                        </section>

                        @if($channels->isNotEmpty())
                            <section>
                                <h3 class="text-[15px] font-semibold">Potongan aplikasi ojol</h3>
                                <p class="mt-0.5 text-[13px] text-forest-900/65">Lihat di aplikasi mitra Anda. Biasanya sekitar 20%. Persennya dipakai untuk semua bulan, termasuk yang sudah lewat.</p>
                                <div class="mt-3 grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    @foreach($channels as $code => $c)
                                        <label class="block" wire:key="commission-{{ $code }}">
                                            <span class="text-[13px] font-semibold text-forest-900/80">{{ $c->name }}<x-ui.req /></span>
                                            <span class="relative block mt-1.5">
                                                <input type="text" inputmode="numeric" wire:model="commission.{{ $code }}" class="{{ $input }} pr-9">
                                                <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] text-forest-900/50 pointer-events-none">%</span>
                                            </span>
                                            @error("commission.$code") <span data-error="{{ "commission.$code" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                        </label>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        <section>
                            <label class="block">
                                <span class="text-[15px] font-semibold">Modal awal <span class="font-normal text-forest-900/50">(opsional)</span></span>
                                <span class="block mt-0.5 text-[13px] text-forest-900/65">Uang untuk membuka usaha: {{ BusinessType::isFnb() ? 'gerobak, kompor, renovasi' : 'rak, etalase, renovasi' }}. Bukan uang belanja harian, dan bukan sewa yang sudah ditulis di atas. Kalau dari pinjaman, di biaya cukup tulis bunganya, bukan cicilan pokoknya.</span>
                                @if($firstSale)<span class="block mt-1.5 text-[13px] text-forest-900/65">Usahanya sudah jalan sebelum memakai Tosellba? Isi sisa yang belum kembali per {{ $firstSale->translatedFormat('j F Y') }}. Laba sesudah tanggal itu dihitung otomatis.</span>@endif
                                <span class="relative block mt-3">
                                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-[13px] text-forest-900/50 pointer-events-none">Rp</span>
                                    <input type="text" inputmode="numeric" wire:model="capital" {!! $dots !!} placeholder="0" class="{{ $input }} pl-10">
                                </span>
                            </label>
                            @error('capital') <span data-error="capital" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                        </section>
                    </div>

                    <div class="px-5 py-4 border-t border-line pb-[max(1rem,env(safe-area-inset-bottom))]"
                         x-data="{
                            times: @js($factors),
                            get total() { return ($wire.rows || []).reduce((sum, r) => sum + (parseInt(String(r.amount).replace(/\D/g, ''), 10) || 0) * (this.times[r.period] || 0), 0) },
                         }">
                        <div class="flex items-baseline justify-between gap-3 text-[14px]">
                            <span class="text-forest-900/65">Kira-kira sebulan</span>
                            <b class="text-[18px] tabular-nums" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(total))"></b>
                        </div>
                        <p class="mt-1 text-[12.5px] text-forest-900/60">
                            @if($next && ! $hasOlder && $firstSale?->format('Y-m') < $month) Biaya ini dipakai untuk semua bulan sampai {{ $next->copy()->subMonth()->translatedFormat('F Y') }}. Bulan sesudahnya punya angka sendiri.
                            @elseif($next) Biaya ini dipakai {{ $next->copy()->subMonth()->format('Y-m') === $month ? 'untuk '.$monthName.' saja' : 'mulai '.$monthName.' sampai '.$next->copy()->subMonth()->translatedFormat('F Y') }}. Bulan sesudahnya punya angka sendiri.
                            @elseif($hasOlder) Biaya ini berlaku mulai {{ $monthName }}. Bulan sebelumnya tetap memakai biaya lama.
                            @else Biaya ini dipakai untuk semua bulan sampai Anda mengubahnya. @endif
                        </p>
                        <button type="submit" class="tap mt-3 w-full h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white text-[15px] font-semibold transition">
                            <span wire:loading.remove wire:target="save">Simpan</span><span wire:loading wire:target="save">Menyimpan…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>

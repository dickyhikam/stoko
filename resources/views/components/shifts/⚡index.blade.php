<?php

use App\Models\CashierShift;
use App\Services\ShiftService;
use App\Support\TenantContext;
use App\Support\UserMessage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Shift Kasir')]
class extends Component
{
    public string $openingCash = '';
    public string $countedCash = '';
    public string $note = '';

    // Owner/admin menutup shift karyawan yang lupa ditutup
    public ?int $otherId = null;
    public string $otherCash = '';
    public string $otherNote = '';

    /** Shift di riwayat yang rinciannya dibuka. */
    public ?int $detailId = null;
    public int $listLimit = self::LIST_STEP;
    private const LIST_STEP = 30;

    private function money(string $v): int
    {
        return (int) preg_replace('/\D/', '', $v);
    }

    public function open(ShiftService $service): void
    {
        try {
            $service->open(auth()->user(), $this->money($this->openingCash));
        } catch (\RuntimeException $e) {
            $this->addError('openingCash', UserMessage::from($e));
            return;
        }
        $this->reset('openingCash');
        $this->dispatch('toast', message: 'Shift dibuka');
    }

    public function close(ShiftService $service): void
    {
        $this->validate(['countedCash' => ['required']], [], ['countedCash' => 'Uang di laci']);
        $shift = $service->current(auth()->user());
        abort_unless($shift, 404);

        try {
            $shift = $service->close($shift, $this->money($this->countedCash), $this->note);
        } catch (\RuntimeException $e) {
            $this->addError('countedCash', UserMessage::from($e));
            return;
        }
        $this->reset(['countedCash', 'note']);
        $diff = $shift->difference();
        $message = $this->closedMessage($shift);

        // Kasir otomatis keluar setelah tutup shift, supaya perangkat di meja tidak dipakai orang lain.
        // Redirect penuh (bukan navigate) agar halaman lama tidak bisa dibuka lagi lewat tombol Kembali.
        if (TenantContext::role() === 'kasir') {
            auth()->logout();
            session()->invalidate();
            session()->regenerateToken();
            session()->flash('status', $message.'. Silakan masuk lagi untuk shift berikutnya.');

            $this->redirectRoute('login');
            return;
        }

        $this->dispatch('toast', message: $message, type: $diff < 0 ? 'warning' : 'success');
    }

    private function closedMessage(CashierShift $shift): string
    {
        $diff = $shift->difference();

        return 'Shift ditutup · '.match (true) {
            $diff === 0 => 'uang pas',
            $diff > 0   => 'lebih Rp '.number_format($diff, 0, ',', '.'),
            default     => 'kurang Rp '.number_format(-$diff, 0, ',', '.'),
        };
    }

    public function askCloseOther(int $id): void
    {
        abort_unless(TenantContext::hasRole(['owner', 'admin']), 403);
        $this->reset(['otherCash', 'otherNote']);
        $this->resetErrorBag();
        $this->otherId = CashierShift::open()->find($id)?->id;
        if (! $this->otherId) {
            $this->dispatch('toast', message: 'Shift itu sudah ditutup', type: 'warning');
        }
    }

    public function closeOther(ShiftService $service): void
    {
        abort_unless(TenantContext::hasRole(['owner', 'admin']), 403);
        $this->validate(['otherCash' => ['required']], [], ['otherCash' => 'Uang di laci']);

        try {
            $shift = $service->close(CashierShift::findOrFail($this->otherId), $this->money($this->otherCash), $this->otherNote, auth()->user());
        } catch (\RuntimeException $e) {
            $this->addError('otherCash', UserMessage::from($e));
            return;
        }
        $this->reset(['otherId', 'otherCash', 'otherNote']);
        $this->dispatch('toast', message: $this->closedMessage($shift), type: $shift->difference() < 0 ? 'warning' : 'success');
    }

    public function toggleDetail(int $id): void
    {
        $this->detailId = $this->detailId === $id ? null : $id;
    }

    public function loadMore(): void
    {
        $this->listLimit += self::LIST_STEP;
    }

    public function with(ShiftService $service): array
    {
        $current = $service->current(auth()->user());
        $manage = TenantContext::hasRole(['owner', 'admin']);

        // Owner/admin melihat semua shift; kasir hanya miliknya sendiri
        $history = CashierShift::with('user:id,name')
            ->whereNotNull('closed_at')
            ->when(! $manage, fn ($q) => $q->where('user_id', auth()->id()))
            ->latest('opened_at')->latest('id')->limit($this->listLimit + 1)->get();
        $detail = $this->detailId ? $history->firstWhere('id', $this->detailId) : null;
        $other = $manage && $this->otherId ? CashierShift::with('user:id,name')->open()->find($this->otherId) : null;

        return [
            'more'    => $history->count() > $this->listLimit,
            'detail'  => $detail ? $service->summary($detail) : null,
            'other'   => $other,
            'otherSummary' => $other ? $service->summary($other) : null,
            'current' => $current,
            'elsewhere' => $current ? null : $service->openElsewhere(auth()->user()),
            'summary' => $current ? $service->summary($current) : null,
            'history' => $history->take($this->listLimit),
            'others'  => $manage ? CashierShift::with('user:id,name')->open()->where('user_id', '!=', auth()->id())->get() : collect(),
            'manage'  => $manage,
        ];
    }
};
?>

@php
    $rp = fn ($n) => ($n < 0 ? '−' : '').'Rp '.number_format(abs((int) $n), 0, ',', '.');
    $initial = fn ($name) => mb_strtoupper(mb_substr((string) $name, 0, 1));
    $isKasir = \App\Support\TenantContext::role() === 'kasir';
    /** Rincian uang satu shift: [label, jumlah, ikon]; yang nol dan tidak wajib disembunyikan. */
    $moneyRows = fn (int $opening, array $s) => array_values(array_filter([
        ['Uang awal', $opening, 'wallet', true],
        ['Tunai masuk', $s['cash'], 'cart', true],
        ['Pelunasan hutang', $s['repaid'], 'notebook', $s['repaid'] > 0],
        ['Uang kembali (batal)', -$s['refund'], 'refresh', $s['refund'] > 0],
        ['QRIS', $s['qris'], 'qr', true],
        ['Transfer', $s['transfer'], 'card', $s['transfer'] > 0],
        ['Kartu', $s['kartu'], 'card', $s['kartu'] > 0],
        ['Ojol', $s['ojol'], 'truck', $s['ojol'] > 0],
        ['Hutang', $s['debt'], 'notebook', $s['debt'] > 0],
    ], fn ($r) => $r[3]));
@endphp

<div class="space-y-4 lg:space-y-5">
    {{-- Header --}}
    <div class="enter-fade flex items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Shift Kasir</h1>
            <p class="text-[13px] text-forest-900/50">Catat uang awal di laci, lalu cocokkan saat tutup. Selisih langsung kelihatan.</p>
        </div>
        @if($current)
            <span class="shrink-0 h-8 px-3 rounded-lg bg-zest-soft text-forest-800 text-[12px] font-bold flex items-center gap-1.5">
                <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-500"></span></span>
                Shift buka
            </span>
        @endif
    </div>

    @if(! $current && $elsewhere)
        <div class="enter-fade flex items-start gap-3 rounded-2xl bg-amber-50 border border-amber-200 p-4">
            <span class="w-9 h-9 shrink-0 rounded-full bg-amber-400 text-forest-900 flex items-center justify-center"><x-icon name="alert" class="w-4 h-4" stroke="2" /></span>
            <div class="text-[13px]">
                <div class="font-semibold text-amber-900">Shift kamu di {{ $elsewhere->tenant?->name }} masih buka</div>
                <div class="mt-0.5 text-amber-800/80">Dibuka {{ $elsewhere->opened_at->translatedFormat('l, j M · H:i') }}. Pindah ke toko itu lewat menu Akun, tutup shift-nya, baru buka shift di sini.</div>
            </div>
        </div>
    @endif

    @if(! $current)
        {{-- ===== Buka shift ===== --}}
        <section class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_80%_0%,#000,transparent_70%)]"></div>

            <div class="relative flex items-center gap-3">
                <span class="w-12 h-12 shrink-0 rounded-2xl bg-white/[0.08] border border-white/10 text-zest flex items-center justify-center"><x-icon name="clock" class="w-6 h-6" stroke="2" /></span>
                <div>
                    <div class="text-[18px] font-bold">Halo, {{ explode(' ', auth()->user()->name)[0] }}</div>
                    <div class="text-[13px] text-white/55">{{ now()->translatedFormat('l, j F') }} · hitung uang di laci dulu, lalu mulai shift.</div>
                </div>
            </div>

            <form novalidate wire:submit="open" class="relative mt-5 space-y-3">
                <label class="block">
                    <span class="text-[13px] font-semibold text-white/70">Uang awal di laci (modal kembalian)</span>
                    <div class="mt-1.5">
                        <x-ui.rupiah-input wireModel="openingCash" :max="\App\Services\SaleService::MAX_AMOUNT" placeholder="0" autofocus
                                           class="!h-14 !rounded-2xl !border-white/10 !bg-white !text-[20px] focus:!ring-zest/40" />
                    </div>
                    @error('openingCash') <span data-error="openingCash" class="text-rose-300 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <div class="flex flex-wrap gap-2">
                    @foreach([100000, 200000, 300000, 500000] as $q)
                        <button type="button" wire:click="$set('openingCash', '{{ $q }}')"
                                class="tap h-9 px-3.5 rounded-lg text-[12px] font-semibold transition {{ (int) $openingCash === $q ? 'bg-zest text-forest-900' : 'bg-white/[0.08] border border-white/10 text-white/80 hover:bg-white/[0.14]' }}">{{ $q / 1000 }}rb</button>
                    @endforeach
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="open"
                        class="tap relative w-full h-[52px] rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-60">
                    Mulai shift
                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                </button>
            </form>
        </section>
    @else
        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
            {{-- ===== Shift berjalan ===== --}}
            <section class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6"
                     x-data="{
                        start: {{ $current->opened_at->getTimestampMs() }}, now: Date.now(), timer: null,
                        get elapsed() { const m = Math.max(0, Math.floor((this.now - this.start) / 60000)); const h = Math.floor(m / 60); return (h ? h + ' jam ' : '') + (m % 60) + ' menit'; },
                     }"
                     x-init="timer = setInterval(() => now = Date.now(), 30000)" x-on:remove="clearInterval(timer)">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_80%_0%,#000,transparent_70%)]"></div>

                <div class="relative flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[12px] text-white/55">Shift berjalan sejak</div>
                        <div class="text-[17px] font-bold">{{ $current->opened_at->translatedFormat('l, j M · H:i') }}</div>
                    </div>
                    <span class="shrink-0 h-8 px-3 rounded-lg bg-white/[0.08] border border-white/10 text-[12px] font-semibold text-white/80 flex items-center gap-1.5">
                        <x-icon name="hourglass" class="w-3.5 h-3.5 text-zest" /> <span x-text="elapsed"></span>
                    </span>
                </div>

                <div class="relative mt-6">
                    <div class="text-[12px] font-medium text-white/55">Seharusnya di laci</div>
                    <div class="mt-1 text-[36px] sm:text-[42px] font-extrabold tracking-[-0.03em] leading-none">
                        <span class="text-[16px] font-bold text-zest align-top mr-1">Rp</span>{{ number_format($summary['expected'], 0, ',', '.') }}
                    </div>
                    <div class="mt-2 text-[12px] text-white/50">Uang awal + tunai masuk{{ $summary['repaid'] ? ' + pelunasan' : '' }}{{ $summary['refund'] ? ' − uang kembali' : '' }} · {{ $summary['count'] }} transaksi dibayar di shift ini</div>
                </div>

                <div class="relative mt-5 grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach($moneyRows((int) $current->opening_cash, $summary) as [$label, $value, $icon])
                        <div class="enter-rise rounded-2xl bg-white/[0.07] border border-white/10 p-3" style="--d: {{ 60 + $loop->index * 40 }}ms">
                            <div class="flex items-center gap-1.5 text-[11px] text-white/55"><x-icon :name="$icon" class="w-3.5 h-3.5" /> {{ $label }}</div>
                            <div class="mt-0.5 text-[15px] font-bold">{{ $rp($value) }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- ===== Tutup shift: selisih terlihat sebelum ditutup ===== --}}
            <form novalidate wire:submit="close" class="enter-rise [--d:80ms] rounded-2xl bg-white border border-forest-900/5 p-5 space-y-3"
                  x-data="{
                      expected: {{ (int) $summary['expected'] }}, confirming: false,
                      get counted() { return parseInt(String($wire.countedCash ?? '').replace(/\D/g, '')) || 0 },
                      get filled() { return String($wire.countedCash ?? '').replace(/\D/g, '') !== '' },
                      get diff() { return this.counted - this.expected },
                      rp(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.abs(n)) },
                  }"
                  {{-- Transaksi offline baru terkirim: hitung ulang uang yang seharusnya ada --}}
                  x-init="$watch('$store.offline.pending.length', (n, before) => n < before && $wire.$refresh())">
                <span hidden wire:key="expected-{{ (int) $summary['expected'] }}" x-init="expected = {{ (int) $summary['expected'] }}"></span>
                <div>
                    <h2 class="text-[16px] font-bold">Tutup shift</h2>
                    <p class="text-[12px] text-forest-900/50">Hitung uang fisik di laci, lalu masukkan jumlahnya.</p>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/70">Uang di laci sekarang<x-ui.req /></span>
                    <div class="mt-1.5">
                        <x-ui.rupiah-input wireModel="countedCash" :max="\App\Services\SaleService::MAX_AMOUNT" placeholder="0" class="!h-14 !rounded-2xl !text-[20px]" />
                    </div>
                    @error('countedCash') <span data-error="countedCash" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>

                {{-- Selisih langsung --}}
                <div x-show="filled" x-cloak x-transition.opacity.duration.200ms
                     class="rounded-2xl px-4 py-3 flex items-center justify-between text-[13px] transition-colors"
                     :class="diff === 0 ? 'bg-zest-soft text-forest-800' : (diff > 0 ? 'bg-sky-50 text-sky-800' : 'bg-rose-50 text-rose-700')">
                    <span class="font-semibold" x-text="diff === 0 ? 'Uang pas' : (diff > 0 ? 'Lebih' : 'Kurang')"></span>
                    <span class="text-[16px] font-extrabold" x-text="diff === 0 ? '✓' : (diff > 0 ? '+' : '−') + rp(diff)"></span>
                </div>

                <input aria-label="Catatan shift" type="text" wire:model="note" maxlength="200" placeholder="Catatan (opsional), mis. ambil 50rb untuk beli gas"
                       class="w-full h-11 rounded-xl border-forest-900/10 text-sm placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">

                <button type="button" @click="confirming = true; $store.offline.flush(true)"
                        class="tap w-full h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] transition">Tutup shift</button>

                {{-- Konfirmasi tutup: pop-up dengan ringkasan laci --}}
                <div x-show="confirming" x-cloak x-transition.opacity.duration.200ms @keydown.escape.window="confirming = false"
                     class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
                    <div x-show="confirming"
                         x-transition:enter="transition ease-out-soft duration-[260ms]"
                         x-transition:enter-start="translate-y-6 opacity-0"
                         x-transition:enter-end="translate-y-0 opacity-100"
                         @click.outside="if (! $event.target.closest('[data-offline-list]')) confirming = false"
                         role="dialog" aria-modal="true" aria-labelledby="close-shift-title"
                         class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                        <span class="w-11 h-11 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="clock" class="w-5 h-5" stroke="2" /></span>
                        <h3 id="close-shift-title" class="mt-3 text-[18px] font-bold">Tutup shift sekarang?</h3>
                        <p class="mt-0.5 text-[13px] text-forest-900/55">{{ $isKasir ? 'Setelah ditutup, akun kasir akan keluar otomatis.' : 'Shift berikutnya dibuka dengan hitungan laci baru.' }}</p>

                        <dl class="mt-4 rounded-2xl bg-canvas p-3.5 space-y-2 text-[13px]">
                            <div class="flex justify-between"><dt class="text-forest-900/55">Seharusnya di laci</dt><dd class="font-semibold" x-text="(expected < 0 ? '−' : '') + rp(expected)"></dd></div>
                            <div class="flex justify-between"><dt class="text-forest-900/55">Uang dihitung</dt><dd class="font-semibold" x-text="filled ? rp(counted) : 'Belum diisi'"></dd></div>
                            <div x-show="filled" class="pt-2 border-t border-dashed border-forest-900/15 flex justify-between font-bold"
                                 :class="diff === 0 ? 'text-forest-800' : (diff > 0 ? 'text-sky-700' : 'text-rose-600')">
                                <dt x-text="diff === 0 ? 'Uang pas' : (diff > 0 ? 'Lebih' : 'Kurang')"></dt>
                                <dd x-text="diff === 0 ? '✓' : (diff > 0 ? '+' : '−') + rp(diff)"></dd>
                            </div>
                        </dl>

                        {{-- Penjualan yang masih tersimpan di HP ini belum masuk hitungan di atas --}}
                        <div x-show="$store.offline.pending.length" x-cloak role="alert" class="mt-3 rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-3 text-[13px] text-amber-900">
                            <div class="font-semibold" x-text="'Masih ada ' + $store.offline.pending.length + ' transaksi belum terkirim'"></div>
                            <p class="mt-0.5">Penjualannya belum masuk hitungan shift ini.{{ $isKasir ? ' Kalau shift ditutup sekarang, baru terkirim setelah akun ini masuk lagi di HP ini.' : '' }}</p>
                            <div class="mt-2 flex gap-4 font-semibold">
                                <button type="button" @click="$store.offline.flush(true)" :disabled="$store.offline.syncing || ! $store.offline.online" class="underline underline-offset-4 disabled:opacity-50"
                                        x-text="$store.offline.syncing ? 'Mengirim…' : ($store.offline.online ? 'Kirim sekarang' : 'Menunggu internet')"></button>
                                <button type="button" @click.stop="$store.offline.listOpen = true" class="underline underline-offset-4">Lihat daftarnya</button>
                            </div>
                        </div>

                        <div class="mt-4 flex gap-2">
                            <button type="button" @click="confirming = false" class="tap flex-1 h-12 rounded-lg bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition">Batal</button>
                            <button type="submit" @click="confirming = false" wire:loading.attr="disabled" wire:target="close"
                                    class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Ya, tutup shift</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @if($others->isNotEmpty())
        <section class="enter-rise [--d:120ms] rounded-2xl bg-white border border-forest-900/5 p-5">
            <h2 class="text-[15px] font-bold">Shift lain yang masih buka</h2>
            <p class="text-[12px] text-forest-900/50">Kasir lupa menutup? Hitung uang di lacinya, lalu tutupkan dari sini.</p>
            <ul class="mt-3 grid sm:grid-cols-2 gap-2">
                @foreach($others as $o)
                    <li class="rounded-2xl bg-canvas px-3 py-2.5 flex items-center gap-3">
                        <span class="w-9 h-9 shrink-0 rounded-full bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">{{ $initial($o->user?->name) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[14px] font-semibold truncate">{{ $o->user?->name }}</span>
                            <span class="block text-[12px] text-forest-900/50">sejak {{ $o->opened_at->translatedFormat('j M · H:i') }}</span>
                        </span>
                        <button type="button" wire:click="askCloseOther({{ $o->id }})" class="tap shrink-0 h-9 px-3 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[13px] font-semibold transition">Tutup shift</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ===== Riwayat ===== --}}
    <section class="enter-rise [--d:160ms] rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
        <div class="px-5 pt-4 pb-3 flex items-center justify-between">
            <h2 class="text-[16px] font-bold">Riwayat shift</h2>
            @if($history->isNotEmpty())<span class="text-[12px] text-forest-900/45">{{ $history->count() }} terakhir</span>@endif
        </div>
        <ul class="px-3 pb-3 space-y-1">
            @forelse($history as $h)
                @php $d = $h->difference(); @endphp
                <li wire:key="sh-{{ $h->id }}" class="rounded-2xl {{ $detailId === $h->id ? 'bg-canvas' : '' }}">
                    <button type="button" wire:click="toggleDetail({{ $h->id }})" aria-expanded="{{ $detailId === $h->id ? 'true' : 'false' }}"
                            class="w-full text-left rounded-2xl px-2 py-2.5 flex items-center gap-3 hover:bg-canvas transition-colors">
                        <span class="w-12 h-12 shrink-0 rounded-xl bg-canvas flex flex-col items-center justify-center leading-none">
                            <span class="text-[16px] font-extrabold">{{ $h->opened_at->format('d') }}</span>
                            <span class="mt-0.5 text-[10px] font-semibold uppercase text-forest-900/50">{{ $h->opened_at->translatedFormat('M') }}</span>
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[14px] font-semibold truncate">{{ $manage ? ($h->user?->name ?? '—') : $h->opened_at->translatedFormat('l') }} <span class="font-normal text-forest-900/45">· {{ $h->opened_at->format('H:i') }}–{{ $h->closed_at->isSameDay($h->opened_at) ? $h->closed_at->format('H:i') : $h->closed_at->translatedFormat('j M H:i') }}</span></span>
                            <span class="block text-[12px] text-forest-900/50 truncate">Seharusnya {{ $rp($h->expected_cash) }} · dihitung {{ $rp($h->closing_cash) }}</span>
                            @if($h->late_cash)<span class="block text-[12px] text-sky-700">Termasuk {{ $rp($h->late_cash) }} transaksi offline yang baru terkirim setelah tutup</span>@endif
                            @if($h->note)<span class="block text-[12px] text-amber-700 {{ $detailId === $h->id ? '' : 'truncate' }}">Catatan: {{ $h->note }}</span>@endif
                        </span>
                        <span class="shrink-0 h-7 px-2.5 rounded-lg text-[12px] font-bold flex items-center {{ $d === 0 ? 'bg-zest-soft text-forest-800' : ($d > 0 ? 'bg-sky-100 text-sky-800' : 'bg-rose-100 text-rose-700') }}">
                            {{ $d === 0 ? 'Pas' : ($d > 0 ? '+' : '−').number_format(abs($d), 0, ',', '.') }}
                        </span>
                    </button>
                    @if($detailId === $h->id && $detail)
                        <dl class="enter-fade px-3 pb-3 pt-1 grid sm:grid-cols-2 gap-x-6 gap-y-1.5 text-[13px]">
                            @foreach($moneyRows((int) $h->opening_cash, $detail) as [$label, $value])
                                <div class="flex justify-between gap-3"><dt class="text-forest-900/55">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ $rp($value) }}</dd></div>
                            @endforeach
                            <div class="flex justify-between gap-3"><dt class="text-forest-900/55">Transaksi dibayar</dt><dd class="font-semibold tabular-nums">{{ $detail['count'] }}</dd></div>
                        </dl>
                    @endif
                </li>
            @empty
                <li class="px-3 py-8 text-center">
                    <span class="mx-auto w-12 h-12 rounded-2xl bg-canvas text-forest-900/40 flex items-center justify-center"><x-icon name="history" class="w-5 h-5" /></span>
                    <div class="mt-2 text-[14px] font-semibold">Belum ada shift yang ditutup.</div>
                    <div class="text-[12px] text-forest-900/45">Riwayat muncul setelah shift pertama ditutup.</div>
                </li>
            @endforelse
        </ul>
        @if($more)
            <div class="px-5 pb-4">
                <button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore"
                        class="tap w-full h-11 rounded-lg bg-canvas hover:bg-forest-900/[0.06] text-[13px] font-semibold transition disabled:opacity-60">Tampilkan shift yang lebih lama</button>
            </div>
        @endif
    </section>

    {{-- ===== Tutup shift karyawan yang lupa ditutup (owner/admin) ===== --}}
    @if($other)
        <div wire:key="close-other-{{ $other->id }}" x-data @keydown.escape.window="$wire.$set('otherId', null)"
             class="enter-fade fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
            <form novalidate wire:submit="closeOther" @click.outside="$wire.$set('otherId', null)" role="dialog" aria-modal="true" aria-labelledby="close-other-title"
                  class="w-full sm:max-w-sm max-h-[90vh] overflow-y-auto bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                <h3 id="close-other-title" class="text-[18px] font-bold">Tutup shift {{ $other->user?->name }}</h3>
                <p class="mt-0.5 text-[13px] text-forest-900/55">Dibuka {{ $other->opened_at->translatedFormat('l, j M · H:i') }} · {{ $otherSummary['count'] }} transaksi dibayar.</p>

                <dl class="mt-4 rounded-2xl bg-canvas p-3.5 space-y-2 text-[13px]">
                    @foreach($moneyRows((int) $other->opening_cash, $otherSummary) as [$label, $value])
                        <div class="flex justify-between gap-3"><dt class="text-forest-900/55">{{ $label }}</dt><dd class="font-semibold tabular-nums">{{ $rp($value) }}</dd></div>
                    @endforeach
                    <div class="pt-2 border-t border-dashed border-forest-900/15 flex justify-between gap-3 font-bold"><dt>Seharusnya di laci</dt><dd class="tabular-nums">{{ $rp($otherSummary['expected']) }}</dd></div>
                </dl>

                <label class="block mt-4">
                    <span class="text-[13px] font-semibold text-forest-900/70">Uang di laci sekarang<x-ui.req /></span>
                    <div class="mt-1.5"><x-ui.rupiah-input wireModel="otherCash" :max="\App\Services\SaleService::MAX_AMOUNT" placeholder="0" class="!h-12" /></div>
                    @error('otherCash') <span data-error="otherCash" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <label class="block mt-3">
                    <span class="text-[13px] font-semibold text-forest-900/70">Catatan <span class="font-normal text-forest-900/45">(opsional)</span></span>
                    <input type="text" wire:model="otherNote" maxlength="140" placeholder="Mis. pulang lupa tutup shift"
                           class="mt-1.5 w-full h-11 rounded-xl border-forest-900/10 text-sm placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                </label>
                <p class="mt-2 text-[12px] text-forest-900/50">Nama Anda ikut tercatat sebagai yang menutup.</p>

                <div class="mt-4 flex gap-2">
                    <button type="button" wire:click="$set('otherId', null)" class="tap flex-1 h-12 rounded-lg bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="closeOther"
                            class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Tutup shift</button>
                </div>
            </form>
        </div>
    @endif

    @include('partials.offline.pending')
</div>

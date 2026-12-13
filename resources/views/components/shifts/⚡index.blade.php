<?php

use App\Models\CashierShift;
use App\Services\ShiftService;
use App\Support\TenantContext;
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

    private function money(string $v): int
    {
        return (int) preg_replace('/\D/', '', $v);
    }

    public function open(ShiftService $service): void
    {
        try {
            $service->open(auth()->user(), $this->money($this->openingCash));
        } catch (\RuntimeException $e) {
            $this->addError('openingCash', $e->getMessage());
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
            $this->addError('countedCash', $e->getMessage());
            return;
        }
        $this->reset(['countedCash', 'note']);
        $diff = $shift->difference();
        $message = 'Shift ditutup'.($diff === 0 ? ' · uang pas' : ($diff > 0 ? ' · lebih Rp '.number_format($diff, 0, ',', '.') : ' · kurang Rp '.number_format(-$diff, 0, ',', '.')));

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

    public function with(ShiftService $service): array
    {
        $current = $service->current(auth()->user());
        $manage = TenantContext::hasRole(['owner', 'admin']);

        // Owner/admin melihat semua shift; kasir hanya miliknya sendiri
        $history = CashierShift::with('user:id,name')
            ->whereNotNull('closed_at')
            ->when(! $manage, fn ($q) => $q->where('user_id', auth()->id()))
            ->latest('opened_at')->limit(30)->get();

        return [
            'current' => $current,
            'elsewhere' => $current ? null : $service->openElsewhere(auth()->user()),
            'summary' => $current ? $service->summary($current) : null,
            'history' => $history,
            'others'  => $manage ? CashierShift::with('user:id,name')->open()->where('user_id', '!=', auth()->id())->get() : collect(),
            'manage'  => $manage,
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $initial = fn ($name) => mb_strtoupper(mb_substr((string) $name, 0, 1));
    $isKasir = \App\Support\TenantContext::role() === 'kasir';
@endphp

<div class="space-y-4 lg:space-y-5">
    {{-- Header --}}
    <div class="enter-fade flex items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Shift Kasir</h1>
            <p class="text-[13px] text-forest-900/50">Catat uang awal di laci, lalu cocokkan saat tutup. Selisih langsung kelihatan.</p>
        </div>
        @if($current)
            <span class="shrink-0 h-8 px-3 rounded-full bg-zest-soft text-forest-800 text-[12px] font-bold flex items-center gap-1.5">
                <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-500"></span></span>
                Shift buka
            </span>
        @endif
    </div>

    @if(! $current && $elsewhere)
        <div class="enter-fade flex items-start gap-3 rounded-[20px] bg-amber-50 border border-amber-200 p-4">
            <span class="w-9 h-9 shrink-0 rounded-full bg-amber-400 text-forest-900 flex items-center justify-center"><x-icon name="alert" class="w-4 h-4" stroke="2" /></span>
            <div class="text-[13px]">
                <div class="font-semibold text-amber-900">Shift kamu di {{ $elsewhere->tenant?->name }} masih buka</div>
                <div class="mt-0.5 text-amber-800/80">Dibuka {{ $elsewhere->opened_at->translatedFormat('l, j M · H:i') }}. Pindah ke toko itu lewat menu Akun, tutup shift-nya, baru buka shift di sini.</div>
            </div>
        </div>
    @endif

    @if(! $current)
        {{-- ===== Buka shift ===== --}}
        <section class="enter-rise relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-5 sm:p-6">
            <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_80%_0%,#000,transparent_70%)]"></div>
            <div aria-hidden="true" class="pointer-events-none absolute -top-24 -right-16 w-64 h-64 rounded-full bg-zest/15 blur-3xl"></div>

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
                        <x-ui.rupiah-input wireModel="openingCash" placeholder="0" autofocus
                                           class="!h-14 !rounded-2xl !border-white/10 !bg-white !text-[20px] focus:!ring-zest/40" />
                    </div>
                    @error('openingCash') <span data-error="openingCash" class="text-rose-300 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <div class="flex flex-wrap gap-2">
                    @foreach([100000, 200000, 300000, 500000] as $q)
                        <button type="button" wire:click="$set('openingCash', '{{ $q }}')"
                                class="tap h-9 px-3.5 rounded-full text-[12px] font-semibold transition {{ (int) $openingCash === $q ? 'bg-zest text-forest-900' : 'bg-white/[0.08] border border-white/10 text-white/80 hover:bg-white/[0.14]' }}">{{ $q / 1000 }}rb</button>
                    @endforeach
                </div>
                <button type="submit" wire:loading.attr="disabled" wire:target="open"
                        class="tap relative w-full h-[52px] rounded-full bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-60">
                    Mulai shift
                    <span class="absolute right-1.5 top-1/2 -translate-y-1/2 w-10 h-10 rounded-full bg-forest-900 text-zest flex items-center justify-center">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                </button>
            </form>
        </section>
    @else
        @php
            $breakdown = array_filter([
                ['Uang awal', $current->opening_cash, 'wallet', true],
                ['Tunai masuk', $summary['cash'], 'cart', true],
                ['QRIS', $summary['qris'], 'qr', true],
                ['Transfer', $summary['transfer'], 'card', $summary['transfer'] > 0],
                ['Kartu', $summary['kartu'], 'card', $summary['kartu'] > 0],
                ['Ojol', $summary['ojol'], 'truck', $summary['ojol'] > 0],
                ['Hutang', $summary['debt'], 'notebook', $summary['debt'] > 0],
            ], fn ($r) => $r[3]);
        @endphp

        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
            {{-- ===== Shift berjalan ===== --}}
            <section class="enter-rise relative overflow-hidden rounded-[28px] bg-forest-900 text-white p-5 sm:p-6"
                     x-data="{
                        start: {{ $current->opened_at->getTimestampMs() }}, now: Date.now(), timer: null,
                        get elapsed() { const m = Math.max(0, Math.floor((this.now - this.start) / 60000)); const h = Math.floor(m / 60); return (h ? h + ' jam ' : '') + (m % 60) + ' menit'; },
                     }"
                     x-init="timer = setInterval(() => now = Date.now(), 30000)" x-on:remove="clearInterval(timer)">
                <div aria-hidden="true" class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(rgba(255,255,255,.05)_1px,transparent_1px),linear-gradient(90deg,rgba(255,255,255,.05)_1px,transparent_1px)] [background-size:32px_32px] [mask-image:radial-gradient(ellipse_at_80%_0%,#000,transparent_70%)]"></div>
                <div aria-hidden="true" class="pointer-events-none absolute -top-24 -right-16 w-64 h-64 rounded-full bg-zest/15 blur-3xl"></div>

                <div class="relative flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[12px] text-white/55">Shift berjalan sejak</div>
                        <div class="text-[17px] font-bold">{{ $current->opened_at->translatedFormat('l, j M · H:i') }}</div>
                    </div>
                    <span class="shrink-0 h-8 px-3 rounded-full bg-white/[0.08] border border-white/10 text-[12px] font-semibold text-white/80 flex items-center gap-1.5">
                        <x-icon name="hourglass" class="w-3.5 h-3.5 text-zest" /> <span x-text="elapsed"></span>
                    </span>
                </div>

                <div class="relative mt-6">
                    <div class="text-[12px] font-medium text-white/55">Seharusnya di laci</div>
                    <div class="mt-1 text-[36px] sm:text-[42px] font-extrabold tracking-[-0.03em] leading-none">
                        <span class="text-[16px] font-bold text-zest align-top mr-1">Rp</span>{{ number_format($summary['expected'], 0, ',', '.') }}
                    </div>
                    <div class="mt-2 text-[12px] text-white/50">Uang awal + tunai masuk · {{ $summary['count'] }} transaksi dibayar di shift ini</div>
                </div>

                <div class="relative mt-5 grid grid-cols-2 sm:grid-cols-3 gap-2">
                    @foreach($breakdown as $i => [$label, $value, $icon])
                        <div class="enter-rise rounded-2xl bg-white/[0.07] border border-white/10 p-3" style="--d: {{ 60 + $loop->index * 40 }}ms">
                            <div class="flex items-center gap-1.5 text-[11px] text-white/55"><x-icon :name="$icon" class="w-3.5 h-3.5" /> {{ $label }}</div>
                            <div class="mt-0.5 text-[15px] font-bold">{{ $rp($value) }}</div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- ===== Tutup shift: selisih terlihat sebelum ditutup ===== --}}
            <form novalidate wire:submit="close" class="enter-rise [--d:80ms] rounded-[28px] bg-white border border-forest-900/5 p-5 space-y-3"
                  x-data="{
                      expected: {{ (int) $summary['expected'] }}, confirming: false,
                      get counted() { return parseInt(String($wire.countedCash ?? '').replace(/\D/g, '')) || 0 },
                      get filled() { return String($wire.countedCash ?? '').replace(/\D/g, '') !== '' },
                      get diff() { return this.counted - this.expected },
                      rp(n) { return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.abs(n)) },
                  }">
                <div>
                    <h2 class="text-[16px] font-bold">Tutup shift</h2>
                    <p class="text-[12px] text-forest-900/50">Hitung uang fisik di laci, lalu masukkan jumlahnya.</p>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/70">Uang di laci sekarang<x-ui.req /></span>
                    <div class="mt-1.5">
                        <x-ui.rupiah-input wireModel="countedCash" placeholder="0" class="!h-14 !rounded-2xl !text-[20px]" />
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

                <input type="text" wire:model="note" maxlength="200" placeholder="Catatan (opsional), mis. ambil 50rb untuk beli gas"
                       class="w-full h-11 rounded-xl border-forest-900/10 text-sm placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">

                <button type="button" @click="confirming = true"
                        class="tap w-full h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] transition">Tutup shift</button>

                {{-- Konfirmasi tutup: pop-up dengan ringkasan laci --}}
                <div x-show="confirming" x-cloak x-transition.opacity.duration.200ms @keydown.escape.window="confirming = false"
                     class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm">
                    <div x-show="confirming"
                         x-transition:enter="transition ease-out-soft duration-[260ms]"
                         x-transition:enter-start="translate-y-6 opacity-0"
                         x-transition:enter-end="translate-y-0 opacity-100"
                         @click.outside="confirming = false"
                         role="dialog" aria-modal="true" aria-labelledby="close-shift-title"
                         class="w-full sm:max-w-sm bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl shadow-forest-950/20 ring-1 ring-forest-900/5 p-5">
                        <span class="w-11 h-11 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="clock" class="w-5 h-5" stroke="2" /></span>
                        <h3 id="close-shift-title" class="mt-3 text-[18px] font-bold">Tutup shift sekarang?</h3>
                        <p class="mt-0.5 text-[13px] text-forest-900/55">{{ $isKasir ? 'Setelah ditutup, akun kasir akan keluar otomatis.' : 'Shift berikutnya dibuka dengan hitungan laci baru.' }}</p>

                        <dl class="mt-4 rounded-2xl bg-canvas p-3.5 space-y-2 text-[13px]">
                            <div class="flex justify-between"><dt class="text-forest-900/55">Seharusnya di laci</dt><dd class="font-semibold" x-text="rp(expected)"></dd></div>
                            <div class="flex justify-between"><dt class="text-forest-900/55">Uang dihitung</dt><dd class="font-semibold" x-text="filled ? rp(counted) : 'Belum diisi'"></dd></div>
                            <div x-show="filled" class="pt-2 border-t border-dashed border-forest-900/15 flex justify-between font-bold"
                                 :class="diff === 0 ? 'text-forest-800' : (diff > 0 ? 'text-sky-700' : 'text-rose-600')">
                                <dt x-text="diff === 0 ? 'Uang pas' : (diff > 0 ? 'Lebih' : 'Kurang')"></dt>
                                <dd x-text="diff === 0 ? '✓' : (diff > 0 ? '+' : '−') + rp(diff)"></dd>
                            </div>
                        </dl>

                        <div class="mt-4 flex gap-2">
                            <button type="button" @click="confirming = false" class="tap flex-1 h-12 rounded-full bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] transition">Batal</button>
                            <button type="submit" @click="confirming = false" wire:loading.attr="disabled" wire:target="close"
                                    class="tap flex-1 h-12 rounded-full bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition disabled:opacity-60">Ya, tutup shift</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    @endif

    @if($others->isNotEmpty())
        <section class="enter-rise [--d:120ms] rounded-[24px] bg-white border border-forest-900/5 p-5">
            <h2 class="text-[15px] font-bold">Shift lain yang masih buka</h2>
            <ul class="mt-3 grid sm:grid-cols-2 gap-2">
                @foreach($others as $o)
                    <li class="rounded-2xl bg-canvas px-3 py-2.5 flex items-center gap-3">
                        <span class="w-9 h-9 shrink-0 rounded-full bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">{{ $initial($o->user?->name) }}</span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-[14px] font-semibold truncate">{{ $o->user?->name }}</span>
                            <span class="block text-[12px] text-forest-900/50">sejak {{ $o->opened_at->translatedFormat('d M · H:i') }}</span>
                        </span>
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- ===== Riwayat ===== --}}
    <section class="enter-rise [--d:160ms] rounded-[24px] bg-white border border-forest-900/5 overflow-hidden">
        <div class="px-5 pt-4 pb-3 flex items-center justify-between">
            <h2 class="text-[16px] font-bold">Riwayat shift</h2>
            <span class="text-[12px] text-forest-900/45">{{ $history->count() }} terakhir</span>
        </div>
        <ul class="px-3 pb-3 space-y-1">
            @forelse($history as $h)
                @php $d = $h->difference(); @endphp
                <li wire:key="sh-{{ $h->id }}" class="rounded-2xl px-2 py-2.5 flex items-center gap-3 hover:bg-canvas transition-colors">
                    <span class="w-12 h-12 shrink-0 rounded-2xl bg-canvas flex flex-col items-center justify-center leading-none">
                        <span class="text-[16px] font-extrabold">{{ $h->opened_at->format('d') }}</span>
                        <span class="mt-0.5 text-[10px] font-semibold uppercase text-forest-900/50">{{ $h->opened_at->translatedFormat('M') }}</span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[14px] font-semibold truncate">{{ $manage ? ($h->user?->name ?? '—') : $h->opened_at->translatedFormat('l') }} <span class="font-normal text-forest-900/45">· {{ $h->opened_at->format('H:i') }}–{{ $h->closed_at->format('H:i') }}</span></div>
                        <div class="text-[12px] text-forest-900/50 truncate">Seharusnya {{ $rp($h->expected_cash) }} · dihitung {{ $rp($h->closing_cash) }}</div>
                        @if($h->note)<div class="text-[12px] italic text-amber-700 truncate">“{{ $h->note }}”</div>@endif
                    </div>
                    <span class="shrink-0 h-7 px-2.5 rounded-full text-[12px] font-bold flex items-center {{ $d === 0 ? 'bg-zest-soft text-forest-800' : ($d > 0 ? 'bg-sky-100 text-sky-800' : 'bg-rose-100 text-rose-700') }}">
                        {{ $d === 0 ? 'Pas' : ($d > 0 ? '+' : '−').number_format(abs($d), 0, ',', '.') }}
                    </span>
                </li>
            @empty
                <li class="px-3 py-8 text-center">
                    <span class="mx-auto w-12 h-12 rounded-2xl bg-canvas text-forest-900/40 flex items-center justify-center"><x-icon name="history" class="w-5 h-5" /></span>
                    <div class="mt-2 text-[14px] font-semibold">Belum ada shift yang ditutup.</div>
                    <div class="text-[12px] text-forest-900/45">Riwayat muncul setelah shift pertama ditutup.</div>
                </li>
            @endforelse
        </ul>
    </section>
</div>

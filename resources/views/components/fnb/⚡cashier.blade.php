<?php

use App\Models\Sale;
use App\Models\DiningTable;
use App\Support\BusinessType;
use App\Support\FnbMenu;
use App\Support\PaymentMethods;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app', ['wide' => true])]
#[Title('Kasir')]
class extends Component
{
    // Simpan transaksi: POST /kasir/sync (CashierSyncController), bukan lewat Livewire,
    // supaya cart bisa disimpan di HP saat offline lalu dikirim ulang dengan ID yang sama.

    // Selain simpan transaksi, server hanya dipanggil untuk cari & tambah pelanggan.
    use \App\Support\Concerns\FindsCustomers;

    public function with(): array
    {
        $menu = FnbMenu::forCart(withChannels: true);
        $loyalty = \App\Models\LoyaltyProgram::active();
        $tables = BusinessType::allows('tables') ? DiningTable::active()->ordered()->get(['id', 'name']) : collect();

        return [
            'menu' => $menu,
            'tables' => $tables,
            // Dibuka dari halaman Meja (?meja=ID): meja itu langsung terpilih
            'presetTable' => $tables->firstWhere('id', (int) request()->query('meja'))?->id,
            'orderTypes' => Sale::ORDER_TYPES,
            'loyalty'    => $loyalty ? ['point_value' => $loyalty->point_value, 'min_redeem' => $loyalty->min_redeem] : null,
            // Yang dinyalakan di Metode bayar, selain tunai
            'otherMethods' => array_diff_key(PaymentMethods::enabled(TenantContext::current()), ['tunai' => 1]),
            'canDebt'      => PlanLimits::can(TenantContext::current(), 'customer_debt'),
        ];
    }
};
?>

<div class="font-display text-forest-900" x-data="fnbCart(@js($menu), { methodLabels: @js(PaymentMethods::LABELS + ['hutang' => 'Hutang']), loyalty: @js($loyalty), tableId: @js($presetTable) })" @keydown.escape.window="sheet = null; cashOpen = false; confirmMethod = null; debtOpen = false; cartOpen = false">

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_350px] xl:grid-cols-[minmax(0,1fr)_380px] lg:gap-5 lg:items-start">

        {{-- ================= KIRI: menu ================= --}}
        <section class="min-w-0" :class="lines.length && 'pb-24 lg:pb-0'">
            {{-- Judul & cari berdampingan kalau kolom katalog cukup lebar (lihat .sell-head di app.css) --}}
            <div class="sell-head"><div class="sell-head-row">
                <div class="min-w-0">
                    <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Kasir</h1>
                    <div class="mt-0.5 flex flex-wrap items-center gap-x-2.5 gap-y-1">
                        <p class="text-[13px] text-forest-900/50 whitespace-nowrap">{{ now()->translatedFormat('l, j F Y') }}</p>
                        @include('partials.shift-status')
                        @include('partials.offline.status')
                    </div>
                </div>
                <div class="sell-tools flex items-center gap-2">
                    <div class="relative flex-1 min-w-0" data-tour="sell-search">
                        <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                        <input aria-label="Cari menu" type="search" x-model="search" placeholder="Cari menu…" autocomplete="off"
                               class="auth-input !h-12 pl-12 !text-[16px]">
                    </div>
                    @include('partials.cashier-mode-button')
                </div>
            </div></div>

            <div data-tour="sell-items">@include('partials.fnb.menu', ['emptyHtml' => 'Tidak ada menu. <a href="'.route('products').'" class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Kelola menu</a>'])</div>
        </section>

        {{-- Backdrop cart (HP) --}}
        <div x-show="cartOpen" x-cloak x-transition.opacity @click="cartOpen = false" class="lg:hidden fixed inset-0 z-[35] bg-forest-950/50"></div>

        {{-- ================= KANAN: cart ================= --}}
        <aside data-tour="sell-cart" class="fixed inset-x-0 bottom-0 z-40 max-h-[90vh] flex flex-col rounded-t-2xl bg-white shadow-2xl
                      translate-y-full transition-transform duration-300 ease-out
                      lg:sticky lg:top-[var(--pos-top,4.5rem)] lg:z-auto lg:max-h-[var(--pos-max,calc(100vh-10rem))] lg:rounded-2xl lg:border lg:border-forest-900/5 lg:shadow-xl lg:!translate-y-0"
               :class="cartOpen && '!translate-y-0'">
            <button type="button" @click="cartOpen = false" class="lg:hidden pt-3 pb-1 flex justify-center" aria-label="Tutup">
                <span class="w-10 h-1.5 rounded-full bg-forest-900/15"></span>
            </button>

            <div class="px-5 pt-2 lg:pt-5 pb-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <h2 class="text-[18px] font-bold">Pesanan</h2>
                    <span x-show="itemCount" x-text="itemCount" class="min-w-6 h-6 px-2 rounded-lg bg-zest text-forest-900 text-[12px] font-bold flex items-center justify-center"></span>
                </div>
                <button type="button" x-show="lines.length" @click="if (confirm('Kosongkan pesanan?')) clear()" class="text-[13px] font-semibold text-rose-600">Kosongkan</button>
            </div>

            {{-- Jenis pesanan + label --}}
            <div class="px-5 pb-3 space-y-2">
                <div class="grid {{ $menu['channels'] ? 'grid-cols-3' : 'grid-cols-2' }} gap-1 p-1 rounded-lg bg-canvas">
                    @foreach($orderTypes as $key => $label)
                        <button type="button" @click="orderType = '{{ $key }}'; setChannel(null)"
                                class="h-9 rounded-lg text-[13px] font-semibold transition"
                                :class="orderType === '{{ $key }}' && !channel ? 'bg-white shadow text-forest-900' : 'text-forest-900/50'">{{ $label }}</button>
                    @endforeach
                    @if($menu['channels'])
                        {{-- Ojol: harga menu otomatis ikut pengaturan Harga ojol --}}
                        <button type="button" @click="orderType = 'takeaway'; if (!channel) setChannel(menu.channels[0].code)"
                                class="h-9 rounded-lg text-[13px] font-semibold transition"
                                :class="channel ? 'bg-white shadow text-forest-900' : 'text-forest-900/50'">Ojol</button>
                    @endif
                </div>
                @if(count($menu['channels']) > 1)
                    <div x-show="channel" x-cloak class="flex gap-1.5">
                        @foreach($menu['channels'] as $ch)
                            <button type="button" @click="setChannel('{{ $ch['code'] }}')"
                                    class="flex-1 h-9 rounded-lg text-[12px] font-bold border transition"
                                    :class="channel === '{{ $ch['code'] }}' ? 'bg-forest-900 text-white border-forest-900' : 'bg-white border-forest-900/15 text-forest-900/60'">{{ $ch['name'] }}</button>
                        @endforeach
                    </div>
                @endif
                <div class="flex gap-2">
                    @if($tables->isNotEmpty())
                        <div x-show="!channel" class="w-[42%] shrink-0">
                            <x-ui.select x-model="tableId" aria-label="Meja" class="h-10 px-3 text-[14px]"
                                         :options="[0 => 'Tanpa meja'] + $tables->pluck('name', 'id')->all()" />
                        </div>
                    @endif
                    <input aria-label="Nama pembeli atau kode pesanan" type="text" x-model="customerLabel" maxlength="60" :placeholder="channel ? 'Nama / kode pesanan ojol (opsional)' : @js($tables->isNotEmpty() ? 'Nama (opsional)' : 'Nama / no. meja (opsional)')"
                           class="flex-1 min-w-0 h-10 rounded-xl border-forest-900/10 bg-white text-[14px] focus:border-forest-700 focus:ring-zest/50">
                </div>
            </div>

            {{-- Pelanggan: poin member dan / atau hutang --}}
            @if($loyalty || $canDebt)
                <div class="px-5 pb-3" x-show="!channel">
                    <template x-if="member">
                        <div class="rounded-2xl border border-forest-900/10 px-3 py-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="text-[13px] font-semibold truncate" x-text="member.name"></div>
                                    <div class="text-[11px] text-forest-900/50" x-text="[@js((bool) $loyalty) ? member.points + ' poin' : null, @js($canDebt) && member.debt > 0 ? 'hutang ' + rupiah(member.debt) : null].filter(Boolean).join(' · ') || member.phone || 'Pelanggan'"></div>
                                </div>
                                <button type="button" @click="member = null; usePoints = false" class="text-[12px] font-semibold text-forest-900/50 hover:text-rose-600">Lepas</button>
                            </div>
                            @if($loyalty)
                                <label class="mt-1.5 flex items-center gap-2 text-[12px]" :class="member.points < loyalty.min_redeem && 'opacity-50'">
                                    <input type="checkbox" x-model="usePoints" :disabled="member.points < loyalty.min_redeem" class="w-4 h-4 rounded border-forest-900/20 text-forest-900 focus:ring-zest">
                                    <span x-text="redeemHint"></span>
                                </label>
                            @endif
                        </div>
                    </template>
                    {{-- Selama jendela hutang terbuka, pencariannya dipakai di sana --}}
                    <template x-if="!member && !debtOpen">
                        <div>
                            <button type="button" x-show="!memberOpen" @click="openPicker()"
                                    class="w-full h-9 rounded-xl border border-dashed border-forest-900/20 text-[12px] font-semibold text-forest-900/55 hover:text-forest-900">{{ $loyalty ? '+ Pelanggan (poin'.($canDebt ? ' / hutang' : '').')' : '+ Pelanggan' }}</button>
                            <div x-show="memberOpen">
                                @include('partials.fnb.customer-search', ['showPoints' => (bool) $loyalty])
                            </div>
                        </div>
                    </template>
                </div>
            @endif

            {{-- Jadwal kirim & catatan: opsional, tampil di invoice (catatan juga di papan pesanan) --}}
            <div class="px-5 pb-3">
                <button type="button" x-show="!infoOpen" @click="infoOpen = true"
                        class="w-full h-9 rounded-xl border border-dashed border-forest-900/20 text-[12px] font-semibold text-forest-900/55 hover:text-forest-900">+ Jadwal kirim / catatan pesanan</button>
                <div x-show="infoOpen" x-cloak class="rounded-2xl border border-forest-900/10 px-3 py-2.5 space-y-2.5">
                    <label x-show="!channel" class="flex items-center justify-between gap-3 cursor-pointer">
                        <span class="flex items-center gap-2 text-[13px] font-semibold"><x-icon name="truck" class="w-[18px] h-[18px] text-forest-900/45" /> Pesanan dikirim</span>
                        <span class="relative shrink-0">
                                    <input type="checkbox" :checked="isDelivery" @change="deliver = $event.target.checked; if (deliver) orderType = 'takeaway'" class="peer sr-only">
                                    <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                                    <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                </span>
                    </label>
                    <div x-show="isDelivery" class="grid grid-cols-[minmax(0,1fr)_7rem] gap-2">
                        <x-ui.date x-model="deliveryDate" placeholder="Tanggal kirim" ariaLabel="Tanggal kirim" :min="now()->toDateString()" class="!h-10 !px-3 !text-[13px]" />
                        <input type="time" x-model="deliveryTime" aria-label="Jam kirim" class="w-full h-10 px-2.5 rounded-xl border-forest-900/10 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50">
                    </div>
                    <textarea x-model="orderNote" rows="1" maxlength="300" aria-label="Catatan pesanan" placeholder="Catatan pesanan, mis. kirim ke lobi"
                              class="block w-full rounded-xl border-forest-900/10 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50"></textarea>
                </div>
            </div>

            {{-- Item --}}
            <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain px-5 pb-3">
                <div x-show="!lines.length" class="rounded-2xl border border-dashed border-forest-900/15 px-5 py-8 text-center">
                    <div class="text-[14px] font-semibold">Belum ada pesanan</div>
                    <div class="mt-0.5 text-[12px] text-forest-900/45">Tap menu untuk menambahkan.</div>
                </div>

                <template x-for="g in groupedLines" :key="g.no">
                    <div>
                        <div x-show="g.no > 0" class="mt-2 mb-1 text-[11px] font-bold uppercase tracking-wide text-amber-600" x-text="'Mangkuk ' + g.no"></div>
                        <ul class="divide-y divide-forest-900/5">
                            <template x-for="l in g.lines" :key="l.key">
                                <li class="enter-rise py-2.5" x-data="{ editNote: false }">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-semibold text-[14px] leading-snug" x-text="l.name"></div>
                                            <div x-show="l.modLabels.length" class="text-[12px] text-forest-900/50" x-text="'+ ' + l.modLabels.join(', ')"></div>
                                            <div x-show="l.note && !editNote" class="text-[12px] italic text-amber-700" x-text="'“' + l.note + '”'"></div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <div class="text-[14px] font-bold" x-text="rupiah(l.unit * l.qty)"></div>
                                        </div>
                                    </div>
                                    <div class="mt-1.5 flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="dec(l)" class="w-8 h-8 rounded-lg bg-canvas flex items-center justify-center" aria-label="Kurangi">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12h14" stroke-linecap="round"/></svg>
                                            </button>
                                            <span class="w-7 text-center text-[14px] font-bold" x-text="l.qty"></span>
                                            <button type="button" @click="inc(l)" class="w-8 h-8 rounded-lg bg-forest-900 text-zest flex items-center justify-center" aria-label="Tambah">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                            </button>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="editNote = !editNote; $nextTick(() => $refs.note?.focus())" class="h-8 px-2.5 rounded-lg text-[12px] font-semibold text-forest-900/55 hover:bg-canvas">Catatan</button>
                                            <button type="button" @click="remove(l)" class="w-8 h-8 rounded-lg text-forest-900/35 hover:text-rose-600 flex items-center justify-center" aria-label="Hapus">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                    <input aria-label="Catatan untuk menu ini" x-show="editNote" x-ref="note" type="text" x-model="l.note" maxlength="150" @keydown.enter="editNote = false" @blur="editNote = false"
                                           placeholder="Mis. tanpa sayur, pedas dipisah"
                                           class="mt-2 w-full h-9 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>

            {{-- Total + bayar --}}
            <div class="px-5 pt-3 border-t border-forest-900/5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                <div x-show="pointsDiscount" x-cloak class="flex justify-between text-[13px] mb-1">
                    <span class="text-forest-900/55" x-text="'Tukar ' + redeemPoints + ' poin'"></span>
                    <span class="font-semibold text-forest-700" x-text="'−' + rupiah(pointsDiscount)"></span>
                </div>
                <div class="flex items-baseline justify-between">
                    <span class="font-bold text-[14px]">Total</span>
                    <span class="font-extrabold text-[24px] tracking-tight" x-text="rupiah(total)"></span>
                </div>
                <p x-show="error" x-text="error" class="mt-2 text-[13px] text-rose-600"></p>
                {{-- Ojol: dibayar lewat aplikasi, kasir cukup simpan --}}
                <button type="button" x-show="channel" x-cloak @click="pay(channel, total)" :disabled="!lines.length || saving"
                        class="mt-3 w-full h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:opacity-40 transition hover:bg-forest-800">
                    <span x-show="!saving" x-text="'Simpan pesanan ' + (activeChannel?.name ?? '')"></span>
                    <span x-show="saving">Menyimpan…</span>
                </button>
                <div x-show="!channel" class="mt-3 grid grid-cols-[1fr_auto_auto] gap-2">
                    <button type="button" @click="pay('tunai', total)" :disabled="!lines.length || saving"
                            class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:opacity-40 transition hover:bg-forest-800">
                        <span x-show="!saving">Uang pas</span>
                        <span x-show="saving">Menyimpan…</span>
                    </button>
                    @if(isset($otherMethods['qris']))
                        <button type="button" @click="confirmMethod = 'qris'" :disabled="!lines.length || saving"
                                class="h-[52px] px-4 rounded-lg bg-zest text-forest-900 font-bold text-[14px] disabled:opacity-40">QRIS</button>
                    @endif
                    <button type="button" @click="cashOpen = true; cashInput = ''" :disabled="!lines.length || saving"
                            class="h-[52px] px-4 rounded-lg border border-forest-900/15 font-semibold text-[14px] disabled:opacity-40">Tunai…</button>
                </div>
                {{-- Cara bayar lain yang dinyalakan, dan hutang pelanggan --}}
                @if(isset($otherMethods['transfer']) || isset($otherMethods['kartu']) || $canDebt)
                    <div x-show="!channel" class="mt-2 flex gap-2">
                        @foreach(\Illuminate\Support\Arr::only($otherMethods, ['transfer', 'kartu']) as $key => $label)
                            <button type="button" @click="confirmMethod = '{{ $key }}'" :disabled="!lines.length || saving"
                                    class="flex-1 h-11 rounded-lg border border-forest-900/15 font-semibold text-[13px] disabled:opacity-40">{{ $label }}</button>
                        @endforeach
                        @if($canDebt)
                            <button type="button" @click="debtOpen = true; debtInput = ''; error = ''" :disabled="!lines.length || saving"
                                    class="flex-1 h-11 rounded-lg border border-forest-900/15 font-semibold text-[13px] disabled:opacity-40">Hutang</button>
                        @endif
                    </div>
                @endif
                {{-- Makan dulu bayar belakangan: tagihan dibayar dari menu Meja & tagihan --}}
                <button type="button" x-show="!channel" @click="payLater()" :disabled="!lines.length || saving"
                        class="mt-2 w-full h-10 rounded-lg text-[13px] font-semibold text-forest-900/60 hover:text-forest-900 hover:bg-canvas disabled:opacity-40 transition">
                    Simpan, bayar nanti
                </button>
            </div>
        </aside>
    </div>

    {{-- Bar bawah (HP): buka cart + bayar cepat --}}
    <div x-show="lines.length" x-cloak class="lg:hidden fixed bottom-[4.75rem] inset-x-0 z-20 px-4 pb-safe">
        <div class="max-w-md mx-auto h-14 rounded-2xl bg-forest-900 text-white pl-2 pr-1.5 flex items-center gap-2 shadow-2xl">
            <button type="button" @click="cartOpen = true" class="flex-1 min-w-0 flex items-center gap-3 text-left">
                <span class="w-10 h-10 shrink-0 rounded-lg bg-zest text-forest-900 flex items-center justify-center text-[14px] font-extrabold" x-text="itemCount"></span>
                <span class="leading-tight min-w-0">
                    <span class="block text-[11px] text-white/55">Lihat pesanan</span>
                    <span class="block text-[16px] font-bold truncate" x-text="rupiah(total)"></span>
                </span>
            </button>
            @if(isset($otherMethods['qris']))
                <button type="button" x-show="!channel" @click="confirmMethod = 'qris'" :disabled="saving" class="h-11 px-3 rounded-lg bg-white/10 text-[13px] font-semibold">QRIS</button>
            @endif
            <button type="button" x-show="!channel" @click="pay('tunai', total)" :disabled="saving" class="h-11 px-4 rounded-lg bg-zest text-forest-900 text-[13px] font-bold">Uang pas</button>
            <button type="button" x-show="channel" x-cloak @click="pay(channel, total)" :disabled="saving" class="h-11 px-4 rounded-lg bg-zest text-forest-900 text-[13px] font-bold" x-text="'Simpan ' + (activeChannel?.name ?? '')"></button>
        </div>
    </div>

    @include('partials.fnb.sheet')

    {{-- ===== Tunai nominal lain ===== --}}
    <div x-show="cashOpen" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
        <div @click.outside="cashOpen = false" class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5">
            <div class="flex items-baseline justify-between">
                <div class="text-[18px] font-bold">Bayar tunai</div>
                <div class="text-[14px] text-forest-900/55">Total <b class="text-forest-900" x-text="rupiah(total)"></b></div>
            </div>
            <div class="mt-4 grid grid-flow-col auto-cols-fr gap-2">
                <template x-for="q in quickCash(total)" :key="q">
                    <button type="button" @click="cashInput = String(q)"
                            class="h-11 rounded-xl bg-canvas text-[13px] font-semibold" x-text="cashLabel(q)"></button>
                </template>
            </div>
            <input aria-label="Uang diterima" type="text" inputmode="numeric" x-model="cashInput" placeholder="Uang diterima"
                   @input="cashInput = $event.target.value.replace(/\D/g, '')"
                   class="mt-3 w-full h-12 rounded-2xl border-forest-900/10 text-[18px] font-semibold focus:border-forest-700 focus:ring-zest/50">
            <div class="mt-3 flex items-center justify-between rounded-xl px-3.5 py-2.5 text-[14px]"
                 :class="cashValue >= total ? 'bg-zest-soft' : 'bg-rose-50 text-rose-700'">
                <span x-text="cashValue >= total ? 'Kembalian' : 'Kurang'"></span>
                <span class="font-bold" x-text="rupiah(Math.abs(cashValue - total))"></span>
            </div>
            <button type="button" @click="pay('tunai', cashValue)" :disabled="cashValue < total || saving"
                    class="mt-4 w-full h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">
                <span x-show="!saving">Simpan transaksi</span><span x-show="saving">Menyimpan…</span>
            </button>
        </div>
    </div>

    {{-- ===== Non-tunai: tunjukkan tujuan bayar, konfirmasi setelah uang masuk ===== --}}
    @foreach($otherMethods as $key => $label)
        <div x-show="confirmMethod === '{{ $key }}'" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
            <div @click.outside="if (confirmMethod === '{{ $key }}') confirmMethod = null" class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 text-center">
                <div class="text-[13px] text-forest-900/55">Bayar dengan {{ $label }}</div>
                <div class="text-[30px] font-extrabold tracking-tight mb-3" x-text="rupiah(total)"></div>
                @include('partials.fnb.pay-target', ['method' => $key])
                <p x-show="error" x-text="error" class="mt-2 text-[13px] text-rose-600"></p>
                <div class="mt-4 grid grid-cols-[auto_1fr] gap-2">
                    <button type="button" @click="confirmMethod = null" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Batal</button>
                    <button type="button" @click="pay('{{ $key }}', total)" :disabled="saving"
                            class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">
                        <span x-show="!saving">Sudah dibayar</span><span x-show="saving">Menyimpan…</span>
                    </button>
                </div>
            </div>
        </div>
    @endforeach

    {{-- ===== Hutang: pilih pelanggan, uang muka boleh kosong ===== --}}
    @if($canDebt)
        <template x-if="debtOpen">
            <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @click.self="debtOpen = false">
                <div class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5" role="dialog" aria-label="Catat hutang">
                    <div class="flex items-baseline justify-between">
                        <div class="text-[18px] font-bold">Catat hutang</div>
                        <div class="text-[14px] text-forest-900/55">Total <b class="text-forest-900" x-text="rupiah(total)"></b></div>
                    </div>
                    <div class="mt-4">
                        <div class="text-[12px] font-semibold text-forest-900/60 mb-1">Pelanggan</div>
                        <template x-if="member">
                            <div class="h-11 rounded-xl bg-canvas px-3 flex items-center justify-between gap-2 text-[14px]">
                                <b class="truncate" x-text="member.name"></b>
                                <button type="button" @click="member = null; usePoints = false; $nextTick(() => $refs.memberInput?.focus())" class="shrink-0 text-[12px] font-semibold underline">Ganti</button>
                            </div>
                        </template>
                        <template x-if="!member">
                            <div>@include('partials.fnb.customer-search', ['showPoints' => (bool) $loyalty])</div>
                        </template>
                    </div>
                    <label class="mt-3 block">
                        <span class="text-[12px] font-semibold text-forest-900/60">Dibayar tunai sekarang (boleh kosong)</span>
                        <input type="text" inputmode="numeric" x-model="debtInput" placeholder="0" @input="debtInput = $event.target.value.replace(/\D/g, '')"
                               class="mt-1 w-full h-12 rounded-2xl border-forest-900/10 text-[18px] font-semibold focus:border-forest-700 focus:ring-zest/50">
                    </label>
                    <div class="mt-3 flex items-center justify-between rounded-xl px-3.5 py-2.5 text-[14px] bg-amber-50 text-amber-800">
                        <span x-text="debtPaid >= total ? 'Uangnya cukup, pakai Tunai…' : 'Jadi hutang'"></span>
                        <span x-show="debtPaid < total" class="font-bold" x-text="rupiah(total - debtPaid)"></span>
                    </div>
                    <p x-show="error" x-text="error" class="mt-2 text-[13px] text-rose-600"></p>
                    <div class="mt-4 grid grid-cols-[auto_1fr] gap-2">
                        <button type="button" @click="debtOpen = false" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Batal</button>
                        <button type="button" @click="payDebt()" :disabled="!member || debtPaid >= total || saving"
                                class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">
                            <span x-show="!saving">Simpan hutang</span><span x-show="saving">Menyimpan…</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    @endif

    {{-- ===== Berhasil ===== --}}
    <div x-show="success" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-forest-950/50 px-4">
        <template x-if="success">
            <div class="w-full max-w-sm bg-white rounded-2xl shadow-2xl p-6 text-center">
                <span class="mx-auto w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <div class="mt-4 text-[20px] font-bold" x-text="success.offline ? 'Tersimpan di HP' : (success.open ? 'Pesanan Disimpan' : 'Transaksi Berhasil')"></div>
                <div class="text-[12px] text-forest-900/45 mt-1" x-text="success.invoice + ' · ' + (success.open ? 'Belum bayar' : (success.channel ?? (methodLabels[success.method] ?? 'Tunai')))"></div>
                <div x-show="success.points" class="mt-2 inline-flex px-2.5 py-1 rounded-lg bg-zest-soft text-forest-800 text-[12px] font-bold" x-text="'+' + success.points + ' poin member'"></div>
                <template x-if="success.offline">
                    <div class="mt-4 rounded-2xl bg-amber-50 p-3 text-[13px] text-amber-900"
                         x-text="(success.needLogin ? 'Sesi habis. Transaksi tersimpan di HP ini dan terkirim setelah kamu masuk lagi.' : 'Internet sedang putus. Transaksi tersimpan di HP ini dan dikirim otomatis saat internet kembali.') + ' Struk bisa dicetak dari riwayat setelah terkirim.'"></div>
                </template>
                <template x-if="success.open">
                    <div class="mt-5 rounded-2xl bg-amber-50 p-3 text-[13px] text-amber-900">
                        Total <b x-text="rupiah(success.total)"></b>. Terima pembayarannya nanti di menu <b>Meja & tagihan</b>.
                    </div>
                </template>
                <div x-show="!success.open" class="mt-5 grid grid-cols-2 gap-2 text-left">
                    <div class="rounded-2xl bg-canvas p-3">
                        <div class="text-[10px] text-forest-900/45">Total</div>
                        <div class="text-[15px] font-bold" x-text="rupiah(success.total)"></div>
                    </div>
                    <div class="rounded-2xl bg-zest-soft p-3">
                        <div class="text-[10px] text-forest-800" x-text="success.debt ? 'Jadi hutang' : 'Kembali'"></div>
                        <div class="text-[15px] font-bold" x-text="rupiah(success.debt || success.change)"></div>
                    </div>
                </div>
                <div x-show="!success.open && !success.offline" class="mt-5 grid grid-cols-2 gap-2">
                    <a :href="success.wa" target="_blank" rel="noopener" class="h-11 rounded-lg border border-forest-900/15 font-semibold text-[14px] flex items-center justify-center gap-1.5">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-4 h-4"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" stroke-linejoin="round"/></svg>
                        Kirim WA
                    </a>
                    <template x-if="success.receipt">
                        <a :href="success.receipt" :data-escpos="success.escpos" target="_blank" class="h-11 rounded-lg border border-forest-900/15 font-semibold text-[14px] flex items-center justify-center gap-1.5">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="w-4 h-4"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Cetak
                        </a>
                    </template>
                    <template x-if="!success.receipt">
                        <a :href="success.detail" class="h-11 rounded-lg border border-forest-900/15 font-semibold text-[14px] flex items-center justify-center">Detail</a>
                    </template>
                </div>
                <button type="button" @click="success = null" class="mt-2 w-full h-12 rounded-lg bg-forest-900 text-white font-semibold">Pesanan Baru</button>
            </div>
        </template>
    </div>

    @include('partials.offline.pending')

    {{-- Panduan pertama kali membuka layar kasir --}}
    @include('partials.guide.sell-tour', ['tourId' => 'fnb_cashier'])
</div>

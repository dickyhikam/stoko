<?php

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Sale;
use App\Services\ReservationService;
use App\Services\SaleService;
use App\Support\FloorPlan;
use App\Support\PaymentMethods;
use App\Support\PlanLimits;
use App\Support\SelfOrder;
use App\Support\TenantContext;
use App\Support\UserMessage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Session;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Meja & Tagihan')]
class extends Component
{
    use \App\Support\Concerns\FindsCustomers;
    use \App\Support\Concerns\SeatsGuests;

    /** Tagihan yang sedang dibuka: "t:{id meja}" atau "s:{id transaksi}" (tanpa meja). */
    public ?string $bill = null;
    /** Meja yang sedang dilihat detailnya (bukan tagihan). */
    public ?int $tableId = null;
    public string $area = '';
    #[Session]
    public string $view = 'denah';   // denah | daftar

    /** Ketuk meja di denah: yang punya tagihan langsung buka tagihan, lainnya buka detail meja. */
    public function selectTable(int $id): void
    {
        if (Sale::open()->where('dining_table_id', $id)->exists()) {
            $this->open('t:'.$id);
            return;
        }
        $this->tableId = $id;
    }

    protected function seated(): void
    {
        $this->tableId = null;
    }

    /** Tamu sudah pulang tapi pesanannya tidak pernah ditandai selesai di Papan Pesanan: selesaikan, meja kosong lagi. */
    public function clearTable(int $id): void
    {
        $table = DiningTable::findOrFail($id);
        // Yang belum dibayar tidak ikut: tagihannya tetap harus dilunasi atau dibatalkan
        Sale::inKitchen()->where('dining_table_id', $table->id)->where('status', Sale::STATUS_COMPLETED)->update(['fulfillment_status' => 'served']);
        $this->tableId = null;
        $this->dispatch('toast', message: $table->name.' kosong lagi');
    }

    public function finish(int $reservationId, ReservationService $service): void
    {
        $this->reservationAction(fn () => $service->setStatus(Reservation::findOrFail($reservationId), 'done'), 'Meja kosong lagi');
    }

    private function reservationAction(callable $do, string $ok): void
    {
        abort_unless(PlanLimits::can(TenantContext::current(), 'reservations'), 403);
        try {
            $do();
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }
        $this->tableId = null;
        $this->dispatch('toast', message: $ok);
    }

    public function open(string $key): void
    {
        $this->resetErrorBag();
        $this->bill = $key;
    }

    /**
     * Bayar tagihan. $ids = transaksi yang tampil di layar kasir, supaya pesanan
     * yang baru masuk sesaat sebelum tombol ditekan tidak ikut terbayar diam-diam.
     * $debtCustomerId = pelanggan yang menanggung kekurangannya sebagai hutang.
     */
    public function pay(array $ids, string $method, int $paid, ?int $debtCustomerId = null): void
    {
        try {
            $sales = app(SaleService::class)->settle($ids, $method, $paid, auth()->user(), $debtCustomerId);
        } catch (\RuntimeException $e) {
            $this->addError('pay', UserMessage::from($e));
            return;
        }

        $change = (int) $sales->sum('change_amount');
        $debt = (int) $sales->sum('debt_amount');
        $this->bill = null;
        $this->dispatch('toast', message: $debt > 0 ? 'Tersimpan · hutang Rp '.number_format($debt, 0, ',', '.') : 'Lunas'.($change > 0 ? ' · kembali Rp '.number_format($change, 0, ',', '.') : ''));
    }

    /** Batalkan pesanan yang belum dibayar (mis. pembeli tidak jadi, atau pesanan iseng dari QR). */
    public function cancel(int $saleId, string $reason): void
    {
        $sale = Sale::open()->findOrFail($saleId);
        try {
            app(SaleService::class)->void($sale, $reason, auth()->user());
        } catch (\RuntimeException $e) {
            $this->addError('pay', UserMessage::from($e));
            return;
        }
        $this->dispatch('toast', message: 'Pesanan dibatalkan');
    }

    /** Sakelar pesan dari meja: siapa pun yang menutup warung bisa menekannya, tanpa menonaktifkan meja satu per satu. */
    public function toggleSelfOrder(): void
    {
        abort_unless(SelfOrder::enabled(), 403);
        SelfOrder::setOpen($open = ! SelfOrder::isOpen());
        $this->dispatch('toast', message: $open ? 'Pesan dari meja dibuka' : 'Pesan dari meja ditutup. QR di meja tidak bisa dipakai pesan sampai dibuka lagi.');
    }

    public function with(): array
    {
        $open = Sale::open()->with(['items.modifiers', 'diningTable:id,name'])->orderBy('created_at')->get();
        $busyTables = FloorPlan::busyTableIds();

        $tables = DiningTable::active()->ordered()->get()->map(function ($t) use ($open, $busyTables) {
            $sales = $open->where('dining_table_id', $t->id)->values();
            return [
                'key'    => 't:'.$t->id,
                'name'   => $t->name,
                'sales'  => $sales,
                'total'  => (int) $sales->sum('total_amount'),
                'status' => $sales->isNotEmpty() ? 'unpaid' : ($busyTables->contains($t->id) ? 'busy' : 'free'),
            ];
        });

        // Tagihan tanpa meja (dicatat dengan nama) — satu kartu per transaksi.
        // Tagihan di meja yang sudah nonaktif ikut di sini, supaya tidak ada tagihan yang hilang dari layar
        $activeKeys = $tables->pluck('key');
        $loose = $open->reject(fn ($s) => $s->dining_table_id && $activeKeys->contains('t:'.$s->dining_table_id))->map(fn ($s) => [
            'key'   => 's:'.$s->id,
            'name'  => $s->customer_label ?: ($s->diningTable ? $s->diningTable->name.' (nonaktif)' : $s->invoice_number),
            'sales' => collect([$s]),
            'total' => (int) $s->total_amount,
        ])->values();

        $current = null;
        if ($this->bill) {
            $current = $tables->firstWhere('key', $this->bill) ?? $loose->firstWhere('key', $this->bill);
            if (! $current || $current['sales']->isEmpty()) {
                // Sudah lunas atau dibatalkan: lupakan, supaya jendelanya tidak terbuka sendiri saat meja itu memesan lagi
                $current = $this->bill = null;
            }
        }

        $tenant = TenantContext::current();

        // Denah: meja per area, posisi & status saat ini
        $all = DiningTable::active()->ordered()->get();
        $areas = $all->pluck('area')->unique()->values();
        $area = $areas->contains($this->area) ? $this->area : ($areas->first() ?? '');
        $inArea = $all->where('area', $area)->values();
        $withReservations = PlanLimits::can($tenant, 'reservations');

        return [
            'areas'      => $areas,
            'activeArea' => $area,
            'floor'      => $inArea,
            'layout'     => FloorPlan::layout($inArea),
            'canvasH'    => FloorPlan::height($inArea),
            'states'     => FloorPlan::statuses($all),
            'detail'     => $this->tableId ? $all->firstWhere('id', $this->tableId) : null,
            'withReservations' => $withReservations,
            'seating'    => $this->seating(),
            'todayReservations' => $withReservations
                ? Reservation::with('table:id,name,area')->whereDate('reserved_at', today())->whereIn('status', ['booked', 'seated'])->orderBy('reserved_at')->get()
                : collect(),
            'tables'  => $tables,
            'loose'   => $loose,
            'current' => $current,
            'canManage' => TenantContext::hasRole(['owner', 'admin']),
            'otherMethods' => array_diff_key(PaymentMethods::enabled($tenant), ['tunai' => 1]),
            'canDebt' => PlanLimits::can($tenant, 'customer_debt'),
            'selfOrder' => SelfOrder::enabled($tenant) ? SelfOrder::isOpen($tenant) : null,   // null = tidak dipakai
        ];
    }
};
?>

@php $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp

<div class="space-y-4" wire:poll.15s>
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Meja & Tagihan</h1>
            <p class="text-[13px] text-forest-900/50">Denah meja, tagihan yang belum dibayar, dan reservasi hari ini.</p>
        </div>
        <div class="flex items-center gap-2">
            @if($withReservations)
                <a href="{{ route('fnb.reservations') }}" wire:navigate class="tap h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center gap-2 transition">
                    <x-icon name="calendar" class="w-4 h-4 text-forest-900/60" /> Reservasi
                </a>
            @endif
            @if($canManage)
                <a href="{{ route('fnb.tables.manage') }}" wire:navigate class="tap h-11 px-4 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2 transition">
                    <x-icon name="layers" class="w-4 h-4 text-zest" /> Atur denah
                </a>
            @endif
        </div>
    </div>

    @if($selfOrder !== null)
        <div class="rounded-2xl border px-4 py-3 flex items-center gap-3 {{ $selfOrder ? 'bg-white border-forest-900/5' : 'bg-amber-50 border-amber-200' }}">
            <x-icon name="qr" class="w-5 h-5 shrink-0 {{ $selfOrder ? 'text-forest-900/55' : 'text-amber-700' }}" />
            <div class="min-w-0 flex-1">
                <div class="text-[14px] font-semibold">Pesan dari meja {{ $selfOrder ? 'dibuka' : 'ditutup' }}</div>
                <p class="text-[12.5px] {{ $selfOrder ? 'text-forest-900/55' : 'text-amber-900' }}">{{ $selfOrder ? 'Pembeli bisa pesan sendiri dengan scan QR di meja.' : 'QR di meja tidak bisa dipakai pesan. Buka lagi saat warung mulai jualan.' }}</p>
            </div>
            <button type="button" wire:click="toggleSelfOrder" wire:loading.attr="disabled" wire:target="toggleSelfOrder"
                    class="tap shrink-0 h-10 px-4 rounded-lg text-[13px] font-semibold transition {{ $selfOrder ? 'bg-canvas hover:bg-forest-900/[0.06]' : 'bg-forest-900 text-white hover:bg-forest-800' }}">{{ $selfOrder ? 'Tutup' : 'Buka' }}</button>
        </div>
    @endif

    @if($tables->isEmpty())
        <div class="rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-10 text-center">
            <div class="font-semibold">Belum ada meja</div>
            <p class="mt-1 text-sm text-forest-900/55">Meja opsional. Tambahkan kalau ingin pakai denah, reservasi, atau pesan lewat QR di meja.</p>
            @if($canManage)
                <a href="{{ route('fnb.tables.manage') }}" wire:navigate class="mt-4 inline-flex h-10 px-4 rounded-xl bg-forest-900 text-white text-sm font-semibold items-center">Tambah meja</a>
            @endif
        </div>
    @else
        <div class="lg:grid {{ $withReservations ? 'lg:grid-cols-[minmax(0,1fr)_300px]' : '' }} lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
            <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-4 sm:p-5 min-w-0">
                {{-- Area + keterangan + tampilan --}}
                <div class="flex flex-wrap items-center justify-between gap-3">
                    @if($areas->count() > 1)
                        <div class="flex gap-1 p-1 rounded-lg bg-canvas overflow-x-auto [scrollbar-width:none]">
                            @foreach($areas as $a)
                                <button type="button" wire:click="$set('area', @js($a))"
                                        class="tap shrink-0 h-9 px-4 rounded-lg text-[13px] font-semibold transition-colors {{ $activeArea === $a ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $a }}</button>
                            @endforeach
                        </div>
                    @else
                        <div class="text-[15px] font-bold">{{ $activeArea }}</div>
                    @endif
                    <div class="flex items-center gap-3">
                        <div class="hidden sm:flex items-center gap-3 text-[12px] text-forest-900/60">
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full border border-forest-900/25 bg-white"></span>Kosong</span>
                            @if($withReservations)<span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-sky-400"></span>Dipesan</span>@endif
                            <span class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>Terisi</span>
                        </div>
                        <div class="flex gap-0.5 p-1 rounded-lg bg-canvas" role="radiogroup" aria-label="Tampilan">
                            @foreach(['denah' => 'Denah', 'daftar' => 'Daftar'] as $k => $l)
                                <button type="button" wire:click="$set('view', '{{ $k }}')" role="radio" aria-checked="{{ $view === $k ? 'true' : 'false' }}"
                                        class="h-8 px-3 rounded-lg text-[12px] font-semibold transition {{ $view === $k ? 'bg-white text-forest-900 shadow-sm' : 'text-forest-900/55' }}">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                </div>

                @if($view === 'denah')
                    {{-- Denah: kanvas ikut lebar layar; di HP bisa digeser ke samping --}}
                    <div class="mt-4 -mx-1 px-1 overflow-x-auto [scrollbar-width:thin]">
                        <div class="relative min-w-[520px] w-full rounded-2xl bg-canvas [container-type:inline-size] [background-image:radial-gradient(rgba(12,38,41,.09)_1px,transparent_1px)] [background-size:2.5cqw_2.5cqw]" style="aspect-ratio: 1000 / {{ $canvasH }}">
                            @forelse($floor as $t)
                                @php $st = $states[$t->id]; @endphp
                                @include('partials.fnb.floor-table', [
                                    't' => $t, 'box' => $layout[$t->id], 'canvasH' => $canvasH, 'status' => $st['status'], 'guests' => $st['guests'], 'detail' => $st['detail'],
                                    'attrs' => new \Illuminate\View\ComponentAttributeBag(['wire:key' => 'fl-'.$t->id, 'wire:click' => 'selectTable('.$t->id.')', 'role' => 'button', 'tabindex' => '0', 'aria-label' => $t->name.', '.$st['detail'], 'class' => 'cursor-pointer']),
                                ])
                            @empty
                                <div class="absolute inset-0 flex items-center justify-center text-[14px] text-forest-900/45">Belum ada meja di area ini.</div>
                            @endforelse
                        </div>
                    </div>
                @else
                    <div class="mt-4 grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-2.5">
                        @foreach(\App\Models\DiningTable::active()->ordered()->get() as $t)
                            @php
                                $st = $states[$t->id];
                                $tone = ['occupied' => 'bg-amber-50 border-amber-300', 'reserved' => 'bg-sky-50 border-sky-300', 'free' => 'bg-white border-forest-900/10'][$st['status']];
                            @endphp
                            <button type="button" wire:key="ls-{{ $t->id }}" wire:click="selectTable({{ $t->id }})"
                                    class="tap text-left rounded-2xl border p-3.5 transition {{ $tone }}">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-[15px] truncate">{{ $t->name }}</span>
                                    <span class="text-[11px] font-semibold text-forest-900/50 shrink-0">{{ $t->seats }} kursi</span>
                                </div>
                                <div class="mt-1 text-[12px] text-forest-900/45 truncate">{{ $t->area }}</div>
                                <div class="mt-2 text-[13px] font-semibold truncate {{ $st['status'] === 'free' ? 'text-forest-900/40' : '' }}">{{ $st['detail'] }}</div>
                            </button>
                        @endforeach
                    </div>
                @endif
            </section>

            @if($withReservations)
                {{-- Reservasi hari ini --}}
                <aside class="enter-rise [--d:80ms] rounded-2xl bg-white border border-forest-900/5 p-4 lg:sticky lg:top-[var(--pos-top,4.5rem)]">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-[15px] font-bold">Reservasi hari ini</h2>
                        <a href="{{ route('fnb.reservations', ['baru' => 1]) }}" wire:navigate class="tap h-8 px-3 rounded-lg bg-forest-900 text-white text-[12px] font-semibold flex items-center">+ Tambah</a>
                    </div>
                    <ul class="mt-3 space-y-2">
                        @forelse($todayReservations as $r)
                            <li wire:key="tr-{{ $r->id }}" class="rounded-2xl bg-canvas p-3 flex items-start gap-3">
                                <span class="w-12 shrink-0 rounded-xl py-1.5 text-center {{ $r->status === 'seated' ? 'bg-amber-100 text-amber-800' : 'bg-sky-100 text-sky-800' }}">
                                    <span class="block text-[13px] font-extrabold leading-none">{{ $r->status === 'seated' ? 'Duduk' : $r->reserved_at->format('H:i') }}</span>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[13px] font-semibold truncate">{{ $r->guest_name }}</span>
                                    <span class="block text-[12px] text-forest-900/50 truncate">{{ $r->party_size }} orang · {{ $r->table?->name ?? 'meja belum dipilih' }}</span>
                                </span>
                                @if($r->status === 'booked')
                                    <button type="button" wire:click="seat({{ $r->id }})" class="tap shrink-0 h-8 px-2.5 rounded-lg bg-white border border-forest-900/10 text-[11px] font-semibold">Datang</button>
                                @else
                                    <button type="button" wire:click="finish({{ $r->id }})" class="tap shrink-0 h-8 px-2.5 rounded-lg bg-white border border-forest-900/10 text-[11px] font-semibold">Selesai</button>
                                @endif
                            </li>
                        @empty
                            <li class="rounded-2xl bg-canvas px-4 py-6 text-center text-[13px] text-forest-900/45">Belum ada reservasi hari ini.</li>
                        @endforelse
                    </ul>
                </aside>
            @endif
        </div>
    @endif

    @include('partials.fnb.seat-picker')

    {{-- Detail meja (tanpa tagihan) --}}
    @if($detail)
        @php $st = $states[$detail->id] ?? ['status' => 'free', 'detail' => 'Kosong', 'busy' => false, 'reservation' => null]; $res = $st['reservation']; @endphp
        <div class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('tableId', null)">
            <div @click.outside="$wire.set('tableId', null)" role="dialog" aria-modal="true"
                 class="enter-rise w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[18px] font-bold">{{ $detail->name }}</div>
                        <div class="text-[13px] text-forest-900/50">{{ $detail->area }} · {{ $detail->seats }} kursi · {{ \App\Models\DiningTable::SHAPES[$detail->shape] ?? '' }}</div>
                    </div>
                    <span class="shrink-0 h-7 px-2.5 rounded-lg text-[12px] font-bold flex items-center {{ ['occupied' => 'bg-amber-100 text-amber-800', 'reserved' => 'bg-sky-100 text-sky-800', 'free' => 'bg-canvas text-forest-900/60'][$st['status']] }}">
                        {{ ['occupied' => 'Terisi', 'reserved' => 'Dipesan', 'free' => 'Kosong'][$st['status']] }}
                    </span>
                </div>

                @if($res)
                    <div class="mt-4 rounded-2xl bg-canvas p-3.5 text-[13px] space-y-1">
                        <div class="font-semibold">{{ $res->guest_name }} · {{ $res->party_size }} orang</div>
                        <div class="text-forest-900/55">{{ $res->reserved_at->translatedFormat('l, j M · H:i') }}{{ $res->phone ? ' · '.$res->phone : '' }}</div>
                        @if($res->note)<div class="italic text-forest-900/55">“{{ $res->note }}”</div>@endif
                    </div>
                @elseif($st['status'] === 'occupied')
                    <p class="mt-4 text-[13px] text-forest-900/55">{{ $st['detail'] }}.</p>
                @endif

                <div class="mt-4 flex flex-col gap-2">
                    @if($res && $res->status === 'booked')
                        <button type="button" wire:click="seat({{ $res->id }})" class="tap h-12 rounded-lg bg-forest-900 text-white font-semibold text-[14px]">Tamu datang · dudukkan</button>
                    @elseif($res && $res->status === 'seated')
                        <button type="button" wire:click="finish({{ $res->id }})" class="tap h-12 rounded-lg bg-forest-900 text-white font-semibold text-[14px]">Tamu selesai · meja kosong</button>
                    @elseif($st['busy'] ?? false)
                        <button type="button" wire:click="clearTable({{ $detail->id }})" class="tap h-12 rounded-lg bg-forest-900 text-white font-semibold text-[14px]">Tamu selesai · meja kosong</button>
                    @endif
                    <a href="{{ route('fnb.cashier', ['meja' => $detail->id]) }}" wire:navigate class="tap h-12 rounded-lg bg-canvas hover:bg-forest-900/[0.06] font-semibold text-[14px] flex items-center justify-center transition">Catat pesanan untuk {{ $detail->name }}</a>
                    @if($withReservations && $st['status'] === 'free')
                        <a href="{{ route('fnb.reservations', ['baru' => 1, 'meja' => $detail->id]) }}" wire:navigate class="tap h-11 rounded-lg border border-forest-900/10 font-semibold text-[13px] flex items-center justify-center">Reservasi meja ini</a>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @if($loose->isNotEmpty())
        <section>
            <h2 class="text-[15px] font-bold mb-2">Tagihan tanpa meja</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-4 gap-3">
                @foreach($loose as $b)
                    <button type="button" wire:key="{{ $b['key'] }}" wire:click="open('{{ $b['key'] }}')"
                            class="text-left rounded-2xl border bg-amber-50 border-amber-300 p-4 active:scale-[.98] transition">
                        <div class="font-bold text-[15px] truncate">{{ $b['name'] }}</div>
                        <div class="mt-2 text-[18px] font-extrabold tracking-tight">{{ $rp($b['total']) }}</div>
                        <div class="text-[12px] text-amber-800">belum bayar</div>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    {{-- ===== Tagihan ===== --}}
    @if($current)
        @php $ids = $current['sales']->pluck('id')->all(); $total = $current['total']; @endphp
        <div wire:key="bill-{{ $current['key'] }}-{{ implode('-', $ids) }}"
             x-data="{ mode: null, cash: '', get cashValue() { return parseInt(this.cash.replace(/\D/g, ''), 10) || 0 } }"
             class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
            <div @click.outside="$wire.set('bill', null)" class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90vh] flex flex-col">
                <div class="px-5 pt-5 pb-3 flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[18px] font-bold leading-tight">{{ $current['name'] }}</div>
                        <div class="text-[13px] text-forest-900/50">{{ count($ids) }} pesanan belum dibayar</div>
                    </div>
                    <button type="button" wire:click="$set('bill', null)" class="w-9 h-9 rounded-lg bg-canvas flex items-center justify-center shrink-0" aria-label="Tutup">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                    </button>
                </div>

                <div class="flex-1 min-h-0 overflow-y-auto px-5 pb-3 space-y-3">
                    @foreach($current['sales'] as $s)
                        <div wire:key="bill-sale-{{ $s->id }}" class="rounded-2xl border border-forest-900/10 p-3" x-data="{ cancelling: false, reason: '' }">
                            <div class="flex items-center justify-between gap-2 text-[12px] text-forest-900/50">
                                <span>
                                    {{ $s->created_at->format('H:i') }} · {{ $s->isSelfOrder() ? 'Pesan dari meja' : 'Kasir' }}
                                    @if($s->customer_label && $s->dining_table_id) · {{ $s->customer_label }} @endif
                                </span>
                                <button type="button" @click="cancelling = ! cancelling" class="font-semibold text-rose-600">Batalkan</button>
                            </div>
                            <ul class="mt-1.5 space-y-1 text-[14px]">
                                @foreach($s->items as $i)
                                    <li class="flex justify-between gap-2">
                                        <span class="min-w-0">
                                            {{ $i->quantity }}× {{ $i->product_name }}
                                            @if($i->modifiers->isNotEmpty())<span class="block text-[12px] text-forest-900/50">+ {{ $i->modifiers->pluck('name')->join(', ') }}</span>@endif
                                            @if($i->note)<span class="block text-[12px] italic text-amber-700">“{{ $i->note }}”</span>@endif
                                        </span>
                                        <span class="shrink-0 font-semibold">{{ $rp($i->subtotal) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                            <div x-show="cancelling" x-cloak class="mt-2 flex gap-2">
                                <input aria-label="Alasan pembatalan" type="text" x-model="reason" maxlength="200" placeholder="Alasan, mis. pembeli tidak jadi"
                                       class="flex-1 min-w-0 h-9 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
                                <button type="button" :disabled="reason.trim().length < 3" @click="$wire.cancel({{ $s->id }}, reason)"
                                        class="h-9 px-3 rounded-xl bg-rose-600 text-white text-[13px] font-semibold disabled:opacity-40">Batalkan</button>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="px-5 pt-3 border-t border-forest-900/5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                    <div class="flex items-baseline justify-between">
                        <span class="font-bold text-[14px]">Total</span>
                        <span class="font-extrabold text-[24px] tracking-tight">{{ $rp($total) }}</span>
                    </div>
                    @error('pay') <p data-error="pay" class="mt-2 text-[13px] text-rose-600">{{ $message }}</p> @enderror

                    <div x-show="mode === null" class="mt-3 grid grid-cols-[1fr_auto_auto] gap-2">
                        <button type="button" wire:click="pay(@js($ids), 'tunai', {{ $total }})" wire:loading.attr="disabled"
                                class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:opacity-40">Uang pas</button>
                        @if(isset($otherMethods['qris']))
                            <button type="button" @click="mode = 'qris'" class="h-[52px] px-4 rounded-lg bg-zest text-forest-900 font-bold text-[14px]">QRIS</button>
                        @endif
                        <button type="button" @click="mode = 'cash'; cash = ''" class="h-[52px] px-4 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Tunai…</button>
                    </div>
                    @if(isset($otherMethods['transfer']) || isset($otherMethods['kartu']) || $canDebt)
                        <div x-show="mode === null" class="mt-2 flex gap-2">
                            @foreach(\Illuminate\Support\Arr::only($otherMethods, ['transfer', 'kartu']) as $key => $label)
                                <button type="button" @click="mode = '{{ $key }}'" class="flex-1 h-11 rounded-lg border border-forest-900/15 font-semibold text-[13px]">{{ $label }}</button>
                            @endforeach
                            @if($canDebt)
                                <button type="button" @click="mode = 'debt'; cash = ''" class="flex-1 h-11 rounded-lg border border-forest-900/15 font-semibold text-[13px]">Hutang</button>
                            @endif
                        </div>
                    @endif

                    <div x-show="mode === 'cash'" x-cloak class="mt-3">
                        <div class="grid grid-flow-col auto-cols-fr gap-2">
                            @foreach(\App\Support\QuickCash::above((int) $total) as $q)
                                <button type="button" @click="cash = '{{ $q }}'" class="h-10 rounded-xl bg-canvas text-[13px] font-semibold">{{ \App\Support\QuickCash::label($q) }}</button>
                            @endforeach
                        </div>
                        <input aria-label="Uang diterima" type="text" inputmode="numeric" x-model="cash" @input="cash = $event.target.value.replace(/\D/g, '')" placeholder="Uang diterima"
                               class="mt-2 w-full h-12 rounded-2xl border-forest-900/10 text-[18px] font-semibold focus:border-forest-700 focus:ring-zest/50">
                        <div class="mt-2 flex items-center justify-between rounded-xl px-3.5 py-2 text-[14px]" :class="cashValue >= {{ $total }} ? 'bg-zest-soft' : 'bg-rose-50 text-rose-700'">
                            <span x-text="cashValue >= {{ $total }} ? 'Kembalian' : 'Kurang'"></span>
                            <span class="font-bold" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(Math.abs(cashValue - {{ $total }}))"></span>
                        </div>
                        <div class="mt-3 grid grid-cols-[auto_1fr] gap-2">
                            <button type="button" @click="mode = null" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Kembali</button>
                            <button type="button" :disabled="cashValue < {{ $total }}" @click="$wire.pay(@js($ids), 'tunai', cashValue)" wire:loading.attr="disabled"
                                    class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">Simpan pembayaran</button>
                        </div>
                    </div>

                    @foreach($otherMethods as $key => $label)
                        <div x-show="mode === '{{ $key }}'" x-cloak class="mt-3 text-center" wire:key="pay-{{ $key }}">
                            @include('partials.fnb.pay-target', ['method' => $key])
                            <div class="mt-3 grid grid-cols-[auto_1fr] gap-2">
                                <button type="button" @click="mode = null" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Kembali</button>
                                <button type="button" wire:click="pay(@js($ids), '{{ $key }}', {{ $total }})" wire:loading.attr="disabled"
                                        class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">Sudah dibayar</button>
                            </div>
                        </div>
                    @endforeach

                    @if($canDebt)
                        <div x-show="mode === 'debt'" x-cloak class="mt-3" x-data="customerPicker" wire:key="pay-debt">
                            <template x-if="member">
                                <div class="h-11 rounded-xl bg-canvas px-3 flex items-center justify-between gap-2 text-[14px]">
                                    <b class="truncate" x-text="member.name"></b>
                                    <button type="button" @click="member = null; openPicker()" class="shrink-0 text-[12px] font-semibold underline">Ganti</button>
                                </div>
                            </template>
                            <template x-if="!member">
                                <div>@include('partials.fnb.customer-search', ['showPoints' => false])</div>
                            </template>
                            <input type="text" inputmode="numeric" x-model="cash" @input="cash = $event.target.value.replace(/\D/g, '')" placeholder="Dibayar tunai sekarang (boleh kosong)" aria-label="Dibayar tunai sekarang"
                                   class="mt-2 w-full h-12 rounded-2xl border-forest-900/10 text-[16px] font-semibold focus:border-forest-700 focus:ring-zest/50">
                            <div class="mt-2 flex items-center justify-between rounded-xl px-3.5 py-2 text-[14px] bg-amber-50 text-amber-800">
                                <span x-text="cashValue >= {{ $total }} ? 'Uangnya cukup, pakai Tunai…' : 'Jadi hutang'"></span>
                                <span x-show="cashValue < {{ $total }}" class="font-bold" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format({{ $total }} - cashValue)"></span>
                            </div>
                            <div class="mt-3 grid grid-cols-[auto_1fr] gap-2">
                                <button type="button" @click="mode = null" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Kembali</button>
                                <button type="button" :disabled="!member || cashValue >= {{ $total }}" @click="$wire.pay(@js($ids), 'tunai', cashValue, member.id)" wire:loading.attr="disabled"
                                        class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">Simpan hutang</button>
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>

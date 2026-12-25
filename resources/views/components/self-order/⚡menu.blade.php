<?php

use App\Models\DiningTable;
use App\Models\Sale;
use App\Services\OrderService;
use App\Services\SaleService;
use App\Support\BusinessType;
use App\Support\FnbMenu;
use App\Support\PlanLimits;
use App\Support\SelfOrder;
use App\Support\TenantContext;
use App\Support\UserMessage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Halaman pembeli setelah scan QR meja (tanpa login). Warung ditentukan dari token
 * meja, bukan dari sesi — jadi TenantContext di-set ulang di setiap request.
 */
new
#[Layout('components.layouts.guest')]
#[Title('Pesan dari meja')]
class extends Component
{
    #[Locked]
    public string $token = '';

    private ?DiningTable $table = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->resolve();
    }

    public function hydrate(): void
    {
        $this->resolve();
    }

    private function resolve(): void
    {
        TenantContext::clear();
        $table = DiningTable::with('tenant')->where('qr_token', $this->token)->first();
        $tenant = $table?->tenant;

        // QR lama / meja nonaktif / warung tidak aktif / paket tanpa fitur ini: halaman tetap tampil, tapi tanpa menu
        if (! $table || ! $table->is_active || ! $tenant || ! BusinessType::isFnb($tenant)
            || ! BusinessType::allows('tables', $tenant) || ! $tenant->isActive()
            || ! PlanLimits::can($tenant, 'self_order')) {
            $this->table = null;
            return;
        }

        TenantContext::set($tenant);
        $this->table = $table;
    }

    #[Renderless]
    public function placeOrder(array $items, ?string $name = null, ?string $uuid = null): array
    {
        if (! $this->table) {
            return ['ok' => false, 'message' => 'Meja ini sedang tidak menerima pesanan'];
        }

        // Kiriman ulang (jawaban pertama tidak sampai ke HP): pesanannya sudah ada, jangan disimpan atau dihitung lagi
        $uuid = Str::isUuid($uuid) ? $uuid : null;
        $sent = $uuid ? Sale::where('client_uuid', $uuid)->first() : null;
        if ($sent) {
            if ((int) $sent->dining_table_id !== $this->table->id || ! $sent->isSelfOrder()) {
                return ['ok' => false, 'renew' => true, 'message' => 'Pesanan gagal dikirim. Coba lagi.'];
            }
            $this->remember($sent);

            return app(SaleService::class)->sameItems($sent, $items) ? ['ok' => true] : ['ok' => false, 'renew' => true, 'sent' => true,
                'message' => 'Pesanan sebelumnya sudah masuk (lihat "Pesanan saya"). Sisakan menu tambahannya saja, lalu kirim lagi.'];
        }

        // Halaman publik: batasi per meja + perangkat supaya tidak bisa dibanjiri pesanan iseng
        $key = 'self-order:'.$this->table->id.':'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return ['ok' => false, 'message' => 'Terlalu banyak pesanan. Tunggu beberapa menit atau panggil pelayan.'];
        }

        try {
            $sale = app(OrderService::class)->placeSelfOrder($this->table, $items, $name, $uuid);
        } catch (\RuntimeException $e) {
            // Galat database ikut dihitung: tidak boleh bisa dipancing berulang-ulang dari halaman publik
            if ($e instanceof QueryException) {
                RateLimiter::hit($key, 600);
            }
            return ['ok' => false, 'message' => UserMessage::from($e, 'Pesanan gagal dikirim. Coba lagi atau panggil pelayan.')];
        }
        RateLimiter::hit($key, 600);

        $this->remember($sale);

        return ['ok' => true];
    }

    /** Pembeli hanya bisa melihat pesanannya sendiri (yang tercatat di sesi browser ini). */
    private function remember(Sale $sale): void
    {
        session(['self_orders' => array_slice(array_values(array_unique([...session('self_orders', []), $sale->id])), -20)]);
        $this->dispatch('self-order-placed');
    }

    public function with(): array
    {
        return [
            'table'  => $this->table,
            'tenant' => TenantContext::current(),
            // Sedang ditutup kasir: tanpa menu, tapi pesanan yang sudah masuk tetap bisa dilihat
            'menu'   => $this->table && SelfOrder::isOpen() ? FnbMenu::forCart() : null,
            'hasOrders' => $this->table && OrderService::guestOrders($this->table)->exists(),
        ];
    }
};
?>

@push('head')
    @include('partials.font')
@endpush

<div class="min-h-screen bg-canvas font-display text-forest-900">
    @if(! $table)
        <div class="min-h-screen flex items-center justify-center px-6 text-center">
            <div class="max-w-sm">
                <div class="mx-auto w-14 h-14 rounded-full bg-forest-900 text-zest flex items-center justify-center text-2xl font-extrabold">!</div>
                <h1 class="mt-4 text-[20px] font-bold">Pemesanan tidak tersedia</h1>
                <p class="mt-1 text-[14px] text-forest-900/60">QR ini sudah tidak aktif atau warung sedang tidak menerima pesanan lewat meja. Silakan pesan langsung ke kasir.</p>
            </div>
        </div>
    @elseif(! $menu)
        <div class="max-w-2xl mx-auto px-4 pt-5 pb-10">
            <div class="text-[13px] font-semibold text-forest-900/55 truncate">{{ $tenant->name }}</div>
            <h1 class="text-[26px] font-extrabold tracking-[-0.02em] leading-tight">{{ $table->name }}</h1>
            <div class="mt-4 rounded-2xl bg-white border border-forest-900/5 px-5 py-8 text-center">
                <h2 class="text-[17px] font-bold">Pesan dari meja sedang ditutup</h2>
                <p class="mt-1 text-[14px] text-forest-900/60">Silakan pesan langsung ke kasir.</p>
            </div>
            <livewire:self-order.status :token="$token" />
        </div>
    @else
        <div x-data="selfOrderCart(@js($menu), { key: @js('tosellba.pesan.'.$token), hasOrders: @js($hasOrders) })" @keydown.escape.window="sheet = null; cartOpen = false"
             class="max-w-2xl mx-auto px-4 pt-5" :class="lines.length ? 'pb-28' : 'pb-10'">

            <header class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[13px] font-semibold text-forest-900/55 truncate">{{ $tenant->name }}</div>
                    <h1 class="text-[26px] font-extrabold tracking-[-0.02em] leading-tight">{{ $table->name }}</h1>
                </div>
                <a href="#pesanan-saya" x-show="hasOrders" @unless($hasOrders) x-cloak @endunless class="shrink-0 h-10 px-4 rounded-lg bg-white border border-forest-900/10 text-[13px] font-semibold flex items-center">Pesanan saya</a>
            </header>

            <div class="relative mt-4">
                <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                <input aria-label="Cari menu" type="search" x-model="search" placeholder="Cari menu…" autocomplete="off" class="auth-input !h-12 pl-12 !text-[16px]">
            </div>

            @include('partials.fnb.menu', ['emptyHtml' => 'Menu belum tersedia.'])

            <livewire:self-order.status :token="$token" />

            {{-- Bar bawah: buka keranjang --}}
            <div x-show="lines.length" x-cloak class="fixed bottom-4 inset-x-0 z-20 px-4">
                <button type="button" @click="cartOpen = true"
                        class="max-w-md mx-auto w-full h-14 rounded-lg bg-forest-900 text-white pl-2 pr-5 flex items-center gap-3 shadow-2xl">
                    <span class="w-10 h-10 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center text-[14px] font-extrabold" x-text="itemCount"></span>
                    <span class="flex-1 text-left text-[15px] font-semibold">Lihat pesanan</span>
                    <span class="text-[16px] font-bold" x-text="rupiah(total)"></span>
                </button>
            </div>

            {{-- Keranjang --}}
            <div x-show="cartOpen" x-cloak x-transition.opacity class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50">
                <div @click.outside="cartOpen = false" class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[90vh] flex flex-col">
                    <div class="px-5 pt-5 pb-3 flex items-center justify-between">
                        <h2 class="text-[18px] font-bold">Pesanan · {{ $table->name }}</h2>
                        <button type="button" @click="cartOpen = false" class="w-9 h-9 rounded-lg bg-canvas flex items-center justify-center" aria-label="Tutup">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                        </button>
                    </div>

                    <div class="flex-1 min-h-0 overflow-y-auto px-5 pb-3">
                        <template x-for="g in groupedLines" :key="g.no">
                            <div>
                                <div x-show="g.no > 0" class="mt-2 mb-1 text-[11px] font-bold uppercase tracking-wide text-amber-600" x-text="'Mangkuk ' + g.no"></div>
                                <ul class="divide-y divide-forest-900/5">
                                    <template x-for="l in g.lines" :key="l.key">
                                        <li class="py-2.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <div class="min-w-0">
                                                    <div class="font-semibold text-[14px] leading-snug" x-text="l.name"></div>
                                                    <div x-show="l.modLabels.length" class="text-[12px] text-forest-900/50" x-text="'+ ' + l.modLabels.join(', ')"></div>
                                                </div>
                                                <div class="text-[14px] font-bold shrink-0" x-text="rupiah(l.unit * l.qty)"></div>
                                            </div>
                                            <div class="mt-1.5 flex items-center gap-2">
                                                <button type="button" @click="dec(l)" class="w-8 h-8 rounded-lg bg-canvas flex items-center justify-center" aria-label="Kurangi">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12h14" stroke-linecap="round"/></svg>
                                                </button>
                                                <span class="w-6 text-center text-[14px] font-bold" x-text="l.qty"></span>
                                                <button type="button" @click="inc(l)" class="w-8 h-8 rounded-lg bg-forest-900 text-zest flex items-center justify-center" aria-label="Tambah">
                                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                                </button>
                                                <input aria-label="Catatan untuk menu ini" type="text" x-model="l.note" maxlength="150" placeholder="Catatan, mis. tanpa sayur"
                                                       class="flex-1 min-w-0 h-8 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
                                            </div>
                                        </li>
                                    </template>
                                </ul>
                            </div>
                        </template>
                    </div>

                    <div class="px-5 pt-3 border-t border-forest-900/5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                        <input aria-label="Nama kamu" type="text" x-model="customerName" maxlength="60" placeholder="Nama kamu (opsional, supaya mudah dipanggil)"
                               class="w-full h-11 rounded-xl border-forest-900/10 text-[14px] focus:border-forest-700 focus:ring-zest/50">
                        <div class="mt-3 flex items-baseline justify-between">
                            <span class="font-bold text-[14px]">Total</span>
                            <span class="font-extrabold text-[24px] tracking-tight" x-text="rupiah(total)"></span>
                        </div>
                        <p x-show="error" x-text="error" class="mt-2 text-[13px] text-rose-600"></p>
                        <button type="button" @click="submit()" :disabled="!lines.length || saving"
                                class="mt-3 w-full h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:opacity-40">
                            <span x-show="!saving">Kirim pesanan</span><span x-show="saving">Mengirim…</span>
                        </button>
                        <p class="mt-2 text-center text-[12px] text-forest-900/50">Bayar di kasir {{ \App\Support\PaymentMethods::guestQrisUrl(\App\Support\TenantContext::current()) ? 'atau lewat QRIS ' : '' }}setelah pesan.</p>
                    </div>
                </div>
            </div>

            @include('partials.fnb.sheet')
        </div>
    @endif
</div>

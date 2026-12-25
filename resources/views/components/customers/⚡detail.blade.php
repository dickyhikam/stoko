<?php

use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\LoyaltyProgram;
use App\Services\LoyaltyService;
use App\Services\ShiftService;
use App\Models\Sale;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Detail Pelanggan')]
class extends Component
{
    public Customer $customer;

    public bool $showPayment = false;
    public int $payAmount = 0;
    public string $payNote = '';

    /** Hutang saat jendela pembayaran dibuka: kalau berubah, angka yang dilihat orangnya sudah tidak berlaku. */
    #[Locked]
    public ?int $payDebt = null;

    /** Laci (ID shift) yang menerima uangnya; kosong = tidak masuk laci, mis. transfer. */
    public string $payDrawer = '';

    // Form ubah pelanggan
    public bool $showForm = false;
    public string $name = '';
    public string $phone = '';
    public string $note = '';

    public string $pointDelta = '';
    public string $pointNote = '';

    /** Koreksi poin manual (owner/admin), mis. hadiah atau salah catat. */
    public function adjustPoints(LoyaltyService $loyalty): void
    {
        abort_unless(TenantContext::hasRole(['owner', 'admin']), 403);
        $this->validate([
            'pointDelta' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'pointNote'  => ['required', 'string', 'min:3', 'max:150'],
        ], [], ['pointDelta' => 'Jumlah poin', 'pointNote' => 'Alasan']);

        $asked = (int) $this->pointDelta;
        $done = $loyalty->adjust($this->customer, $asked, $this->pointNote);
        $this->customer->refresh();
        if ($done === 0) {
            $this->addError('pointDelta', 'Poinnya sudah 0, tidak ada yang bisa dikurangi.');
            return;
        }
        $this->reset(['pointDelta', 'pointNote']);
        $this->dispatch('toast', message: $done === $asked ? 'Poin diperbarui' : 'Poinnya hanya '.number_format(-$done, 0, ',', '.').', jadi sekarang 0');
    }

    public function mount(int $id): void
    {
        $this->customer = Customer::findOrFail($id);
    }

    public function openEdit(): void
    {
        $this->resetErrorBag();
        $this->fill(['name' => $this->customer->name, 'phone' => (string) $this->customer->phone, 'note' => (string) $this->customer->note, 'showForm' => true]);
    }

    public function save(): void
    {
        $this->customer->update($this->validate(Customer::rules($this->customer), [], Customer::FIELDS));
        $this->showForm = false;
        $this->dispatch('toast', message: 'Pelanggan diperbarui');
    }

    /** Hanya yang belum punya transaksi: pembayaran hutangnya ikut terhitung di shift dan laporan, jadi tidak boleh hilang. */
    public function delete(): void
    {
        $deleted = DB::transaction(function () {
            $c = Customer::lockForUpdate()->findOrFail($this->customer->id);

            return $c->hasHistory() ? false : (bool) $c->delete();
        });
        if (! $deleted) {
            $this->dispatch('toast', message: 'Pelanggan ini sudah punya transaksi, jadi tidak bisa dihapus', type: 'warning');
            return;
        }
        session()->flash('toast', ['message' => 'Pelanggan dihapus', 'type' => 'success']);
        $this->redirectRoute('customers', navigate: true);
    }

    public function openPayment(ShiftService $shifts): void
    {
        $this->reset(['payAmount', 'payNote', 'payDrawer']);
        $this->resetErrorBag();
        $this->payDrawer = (string) $shifts->suggestedDrawer(auth()->user())?->id;
        $this->payAmount = $this->payDebt = (int) $this->customer->debt_balance;
        $this->showPayment = true;
    }

    public function recordPayment(ShiftService $shifts, LoyaltyService $loyalty): void
    {
        $this->validate([
            'payAmount' => ['required', 'integer', 'min:1'],
            'payNote'   => ['nullable', 'string', 'max:200'],
        ], [], ['payAmount' => 'Jumlah pembayaran', 'payNote' => 'Catatan']);

        if ($this->customer->debt_balance <= 0) {
            $this->showPayment = false;
            $this->dispatch('toast', message: 'Pelanggan tidak punya hutang', type: 'warning');
            return;
        }
        $drawer = $this->payDrawer !== '' ? $shifts->openShifts()->firstWhere('id', (int) $this->payDrawer) : null;
        if ($this->payDrawer !== '' && ! $drawer) {
            $this->addError('payDrawer', 'Shift ini sudah ditutup. Pilih laci lain.');
            return;
        }

        $now = DB::transaction(function () use ($drawer, $loyalty) {
            // Dua perangkat bisa mencatat hutang yang sama pada saat yang sama: yang kedua menunggu di sini, lalu membaca sisanya
            $debt = (int) Customer::lockForUpdate()->findOrFail($this->customer->id)->debt_balance;
            if ($debt <= 0 || $debt !== ($this->payDebt ?? $debt)) {
                return $debt;
            }
            // Alokasikan pembayaran ke sales yang belum lunas (FIFO)
            $remaining = min($this->payAmount, $debt);
            // Hanya hutang dari transaksi selesai (bukan tagihan terbuka / void)
            $sales = $this->customer->sales()->completed()->where('is_paid_off', false)->orderBy('created_at')->lockForUpdate()->get();

            foreach ($sales as $sale) {
                if ($remaining <= 0) break;

                $apply = min($remaining, (int) $sale->debt_amount);

                CustomerPayment::create([
                    'customer_id' => $this->customer->id,
                    'sale_id'     => $sale->id,
                    'user_id'     => auth()->id(),
                    'cashier_shift_id' => $drawer?->id,
                    'amount'      => $apply,
                    'note'        => trim($this->payNote) ?: null,
                ]);

                $newDebt = (int) $sale->debt_amount - $apply;
                $sale->forceFill([
                    'debt_amount'  => $newDebt,
                    'paid_amount'  => $sale->paid_amount + $apply,
                    'is_paid_off'  => $newDebt <= 0,
                ])->save();
                $loyalty->earn($sale);   // poin baru diberikan begitu notanya lunas

                $remaining -= $apply;
            }

            $this->customer->recalculateDebtBalance();

            return null;
        });

        $this->customer->refresh();
        if ($now !== null) {
            $this->payAmount = $this->payDebt = $now;
            $this->addError('payAmount', $now > 0
                ? 'Hutangnya baru saja berubah jadi Rp '.number_format($now, 0, ',', '.').', mungkin sudah dicatat dari perangkat lain. Cek riwayatnya sebelum menyimpan.'
                : 'Hutangnya baru saja dilunasi dari perangkat lain.');
            return;
        }
        $this->showPayment = false;
        $this->dispatch('toast', message: 'Pembayaran tercatat');
    }

    public function with(): array
    {
        $unpaid = $this->customer->sales()->completed()
            ->where('is_paid_off', false)
            ->orderBy('created_at')
            ->get();

        $payments = CustomerPayment::where('customer_id', $this->customer->id)
            ->with(['sale', 'cashierShift.user:id,name'])
            ->latest()
            ->limit(20)
            ->get();

        $loyalty = LoyaltyProgram::active();
        $pointLogs = $loyalty || $this->customer->points ? $this->customer->pointLogs()->with('sale:id,invoice_number')->limit(20)->get() : collect();
        $canManage = TenantContext::hasRole(['owner', 'admin']);

        $drawers = app(ShiftService::class)->openShifts();

        $canDelete = ! $this->customer->hasHistory();
        $canUseDebt = \App\Support\PlanLimits::can(TenantContext::current(), 'customer_debt');

        return compact('canDelete', 'canUseDebt', 'drawers', 'unpaid', 'payments', 'loyalty', 'pointLogs', 'canManage');
    }
};
?>

<div class="space-y-3">
    {{-- Header --}}
    <div class="flex items-center gap-2">
        <a aria-label="Kembali" href="{{ route('customers') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0 flex-1">
            <h1 class="text-[20px] font-semibold leading-tight truncate">{{ $customer->name }}</h1>
            <div class="text-xs text-muted truncate">{{ $customer->phone ?: 'Tanpa nomor HP' }}</div>
        </div>
        @if($canDelete)
            <button type="button" wire:click="delete" wire:confirm="Hapus {{ $customer->name }} dari daftar pelanggan?"
                    class="tap shrink-0 h-10 px-3 rounded-xl text-sm font-semibold text-rose-600 hover:bg-rose-50 transition">Hapus</button>
        @endif
        <button type="button" wire:click="openEdit"
                class="tap shrink-0 h-10 px-4 rounded-xl bg-white border border-forest-900/10 hover:border-forest-900/25 transition text-sm font-semibold">Ubah</button>
    </div>

    {{-- Saldo hutang (disembunyikan di paket tanpa hutang, kecuali masih ada sisanya) --}}
    @if($canUseDebt || $customer->debt_balance > 0)
    <div class="rounded-lg {{ $customer->debt_balance > 0 ? 'bg-warning text-white' : 'bg-primary text-white' }} p-5">
        <div class="text-[11px] opacity-90">{{ $customer->debt_balance > 0 ? 'Hutang Belum Lunas' : 'Saldo Hutang' }}</div>
        <div class="text-[28px] font-semibold mt-0.5 leading-none">Rp {{ number_format($customer->debt_balance, 0, ',', '.') }}</div>
        @if($customer->debt_balance > 0)
            <button wire:click="openPayment"
                    class="tap mt-4 w-full h-11 rounded-md bg-white text-warning font-semibold">
                Catat Pembayaran
            </button>
        @else
            <div class="mt-3 text-sm opacity-90">Pelanggan lunas ✅</div>
        @endif
    </div>
    @endif

    {{-- Poin member --}}
    @if($loyalty || $customer->points)
        <div class="rounded-2xl bg-white border border-forest-900/5 p-4">
            <div class="flex items-baseline justify-between">
                <div class="text-sm font-semibold">Poin member</div>
                <div class="text-right">
                    <div class="text-[22px] font-extrabold tracking-tight">{{ number_format($customer->points, 0, ',', '.') }} <span class="text-sm font-semibold text-muted">poin</span></div>
                    @if($loyalty)<div class="text-[11px] text-muted">≈ Rp {{ number_format($customer->points * $loyalty->point_value, 0, ',', '.') }} potongan</div>@endif
                </div>
            </div>
            @if($pointLogs->isNotEmpty())
                <ul class="mt-3 divide-y divide-forest-900/5 text-sm">
                    @foreach($pointLogs as $log)
                        <li class="py-2 flex justify-between gap-2">
                            <span class="min-w-0 truncate">{{ \App\Models\CustomerPointLog::TYPES[$log->type] ?? $log->type }} <span class="text-xs text-muted">· {{ $log->note }} · {{ $log->created_at->translatedFormat('d M') }}</span></span>
                            <span class="shrink-0 font-bold {{ $log->points < 0 ? 'text-rose-600' : 'text-forest-700' }}">{{ $log->points > 0 ? '+' : '' }}{{ $log->points }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if($canManage)
                <form novalidate wire:submit="adjustPoints" class="mt-3 pt-3 border-t border-line flex flex-wrap gap-2">
                    <input aria-label="Tambah atau kurangi poin" type="number" wire:model="pointDelta" placeholder="+/− poin" class="w-24 h-10 rounded-xl border-forest-900/10 text-sm focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    <input aria-label="Alasan perubahan poin" type="text" wire:model="pointNote" maxlength="150" placeholder="Alasan, mis. hadiah ulang tahun" class="flex-1 min-w-[140px] h-10 rounded-xl border-forest-900/10 text-sm focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    <button type="submit" class="tap h-10 px-4 rounded-xl border border-forest-900/15 text-sm font-semibold">Koreksi</button>
                    @error('pointDelta') <div data-error="pointDelta" class="w-full text-rose-600 text-xs">{{ $message }}</div> @enderror
                    @error('pointNote') <div data-error="pointNote" class="w-full text-rose-600 text-xs">{{ $message }}</div> @enderror
                </form>
            @endif
        </div>
    @endif

    @if($customer->note)
        <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-3 text-sm text-muted">
            {{ $customer->note }}
        </div>
    @endif

    {{-- Transaksi belum lunas --}}
    @if($unpaid->isNotEmpty())
        <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Belum Lunas ({{ $unpaid->count() }})</div>
            <ul class="divide-y divide-forest-900/5">
                @foreach($unpaid as $s)
                    <li class="px-4 py-3">
                        <div class="flex items-center justify-between">
                            <a href="{{ route('sales.detail', $s->id) }}" wire:navigate class="min-w-0 flex-1">
                                <div class="font-medium truncate">{{ $s->invoice_number }}</div>
                                <div class="text-xs text-muted">{{ $s->created_at->translatedFormat('d M Y') }} · Total Rp {{ number_format($s->total_amount, 0, ',', '.') }}</div>
                            </a>
                            <div class="text-right shrink-0">
                                <div class="text-[11px] text-muted">Sisa</div>
                                <div class="font-semibold text-warning text-sm">Rp {{ number_format($s->debt_amount, 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Riwayat pembayaran --}}
    @if($payments->isNotEmpty())
        <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
            <div class="px-4 py-3 border-b border-line font-semibold">Riwayat Pembayaran</div>
            <ul class="divide-y divide-forest-900/5">
                @foreach($payments as $p)
                    <li class="px-4 py-3 flex items-center justify-between">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $p->created_at->translatedFormat('d M Y H:i') }}</div>
                            <div class="text-xs text-muted">{{ $p->sale?->invoice_number ?? 'Pembayaran umum' }}{{ $p->cashierShift ? ' · Laci '.$p->cashierShift->user?->name : '' }}{{ $p->note ? ' · '.$p->note : '' }}</div>
                        </div>
                        <div class="font-semibold text-primary">Rp {{ number_format($p->amount, 0, ',', '.') }}</div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Payment modal --}}
    <div x-data x-show="$wire.showPayment" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50">
        <div x-show="$wire.showPayment"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showPayment = false"
             class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 text-[17px] font-bold tracking-[-0.01em]">Catat Pembayaran</div>
            <form novalidate wire:submit="recordPayment" class="px-5 py-4 space-y-3">
                <div class="rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition p-3 flex justify-between text-sm">
                    <span class="text-muted">Sisa hutang</span>
                    <span class="font-semibold text-warning">Rp {{ number_format($customer->debt_balance, 0, ',', '.') }}</span>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Jumlah bayar<x-ui.req /></span>
                    <div class="mt-1">
                        <x-ui.rupiah-input wireModel="payAmount" :max="$customer->debt_balance" placeholder="0" />
                    </div>
                    @error('payAmount') <span data-error="payAmount" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <button type="button" wire:click="$set('payAmount', {{ $customer->debt_balance }})"
                        class="tap w-full h-10 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-sm font-medium">
                    Bayar Semua (Rp {{ number_format($customer->debt_balance, 0, ',', '.') }})
                </button>
                @if($drawers->isNotEmpty())
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Uangnya masuk ke</span>
                        <x-ui.select wire:model="payDrawer" wrapper="mt-1" aria-label="Uangnya masuk ke"
                                     :options="$drawers->mapWithKeys(fn ($d) => [$d->id => $d->drawerLabel()])->all() + ['' => 'Tidak masuk laci (mis. transfer)']" />
                        @error('payDrawer') <span data-error="payDrawer" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                    </label>
                @endif
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="text-muted text-xs font-normal">(opsional)</span></span>
                    <input type="text" wire:model.blur="payNote" maxlength="200" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                </label>
                @error('payNote') <span data-error="payNote" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showPayment', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    @include('partials.customers.form', ['title' => 'Ubah Pelanggan'])
</div>

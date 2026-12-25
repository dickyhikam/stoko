<?php

use App\Models\StockMovement;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new
#[Layout('components.layouts.app')]
#[Title('Riwayat Stok')]
class extends Component
{
    use WithPagination;

    public string $type = 'all';        // all | in | out | adjust
    public string $range = 'week';      // today | week | month | last_month | all | custom
    public ?string $from = null;        // Y-m-d, untuk custom
    public ?string $to = null;
    public string $search = '';         // nama atau barcode barang

    public function updating(string $name): void
    {
        if (in_array($name, ['type', 'range', 'search', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function updatedRange(string $value): void
    {
        if ($value === 'custom') {
            $this->from ??= now()->subDays(30)->toDateString();
            $this->to ??= today()->toDateString();
        }
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} */
    private function period(): array
    {
        $day = fn (?string $d) => $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? Carbon::parse($d) : null;

        return match ($this->range) {
            'today'      => [today(), null],
            'week'       => [now()->startOfWeek(), null],
            'month'      => [now()->startOfMonth(), null],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'custom'     => [$day($this->from), $day($this->to)?->endOfDay()],
            default      => [null, null],
        };
    }

    public function with(): array
    {
        [$from, $to] = $this->period();
        $find = trim($this->search);

        return ['movements' => StockMovement::with(['product:id,name', 'user:id,name'])
            ->when($this->type !== 'all', fn ($q) => $q->where('type', $this->type))
            ->when($find !== '', fn ($q) => $q->whereHas('product', fn ($p) => $p->where(fn ($w) => $w->where('name', 'like', '%'.$find.'%')->orWhere('barcode', $find))))
            ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('created_at', '<=', $to))
            ->latest()->latest('id')->paginate(25)];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a aria-label="Kembali" href="{{ route('reports') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Riwayat Stok</h1>
    </div>

    {{-- Filters --}}
    <div class="grid grid-cols-3 gap-2">
        @foreach([['today','Hari Ini'],['week','Minggu Ini'],['month','Bulan Ini'],['last_month','Bulan Lalu'],['all','Semua'],['custom','Pilih Tanggal']] as [$k, $l])
            <button wire:click="$set('range', '{{ $k }}')"
                    class="tap h-9 rounded-md text-sm font-medium {{ $range === $k ? 'bg-primary text-white' : 'bg-surface border border-line' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>
    @if($range === 'custom')
        <div class="grid grid-cols-2 gap-2">
            <x-ui.date wire:model.live="from" ariaLabel="Dari tanggal" placeholder="Dari tanggal" :max="today()->toDateString()" class="!h-11 !px-3 !text-[13px]" />
            <x-ui.date wire:model.live="to" ariaLabel="Sampai tanggal" placeholder="Sampai tanggal" :max="today()->toDateString()" class="!h-11 !px-3 !text-[13px]" />
        </div>
    @endif

    <div class="flex gap-2 overflow-x-auto -mx-4 px-4 pb-1">
        @foreach([['all','Semua'],['in','Masuk'],['out','Keluar'],['adjust','Penyesuaian']] as [$k, $l])
            <button wire:click="$set('type', '{{ $k }}')"
                    class="tap shrink-0 h-8 px-3 rounded-lg text-sm font-medium
                           {{ $type === $k ? 'bg-primary text-white' : 'bg-surface border border-line text-ink' }}">
                {{ $l }}
            </button>
        @endforeach
    </div>

    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari barang atau scan barcode…" aria-label="Cari barang"
           class="w-full h-11 px-4 rounded-xl border-forest-900/10 bg-white text-[14px] placeholder:text-forest-900/35 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">

    {{-- List --}}
    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($movements as $m)
            <div class="px-4 py-3 flex items-center justify-between gap-3">
                <div class="min-w-0 flex-1">
                    <div class="font-medium truncate">{{ $m->product?->name ?? '—' }}</div>
                    <div class="text-xs text-muted truncate">
                        {{ $m->created_at?->translatedFormat($m->created_at->isCurrentYear() ? 'd M H:i' : 'd M Y H:i') }}{{ $m->user ? ' · '.$m->user->name : '' }}{{ $m->note ? ' · '.$m->note : '' }}
                    </div>
                </div>
                <div class="text-right shrink-0">
                    @php
                        $isIn = $m->type === 'in';
                        $isOut = $m->type === 'out';
                        $isAdj = $m->type === 'adjust';
                        $label = $isIn ? 'Masuk' : ($isOut ? 'Keluar' : 'Penyesuaian');
                        $color = $isIn ? 'primary' : ($isOut ? 'danger' : 'warning');
                        // "Set" lama hanya menyimpan stok barunya, selisihnya tidak diketahui
                        $sign  = $m->isOldSet() ? 'Jadi ' : ($isIn || ($isAdj && $m->quantity >= 0) ? '+' : '−');
                        $after = $isAdj && $m->stock_after !== null ? ' · jadi '.number_format($m->stock_after, 0, ',', '.') : '';
                    @endphp
                    <div class="font-semibold text-{{ $color }} text-sm">{{ $sign }}{{ number_format(abs((int) $m->quantity), 0, ',', '.') }}</div>
                    <div class="text-[10px] text-{{ $color }}">{{ $label }}{{ $after }}</div>
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center text-muted text-sm">Belum ada pergerakan stok pada periode ini.</div>
        @endforelse
    </div>

    @if($movements->hasPages())
        <div>{{ $movements->links() }}</div>
    @endif
</div>

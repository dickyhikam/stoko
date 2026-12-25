<?php

use App\Models\ActivityLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Catatan perubahan: siapa mengubah harga/menu, menyesuaikan stok, atau membatalkan transaksi.
 * Owner & admin, semua paket. Isinya ditulis otomatis oleh App\Observers\ActivityObserver.
 */
new
#[Layout('components.layouts.app')]
#[Title('Catatan Perubahan')]
class extends Component
{
    use WithPagination;

    public string $kind = 'all';     // all | price | stock | void
    public string $range = 'week';   // today | week | month | all

    public function updating(string $name): void
    {
        if (in_array($name, ['kind', 'range'], true)) {
            $this->resetPage();
        }
    }

    public function with(): array
    {
        $q = ActivityLog::with('user:id,name')->latest('created_at')->latest('id');

        if (isset(ActivityLog::KINDS[$this->kind])) {
            $q->whereIn('action', ActivityLog::KINDS[$this->kind]);
        }
        match ($this->range) {
            'today' => $q->whereDate('created_at', today()),
            'week'  => $q->where('created_at', '>=', now()->startOfWeek()),
            'month' => $q->where('created_at', '>=', now()->startOfMonth()),
            default => null,
        };

        return ['logs' => $q->paginate(30)];
    }

    /** Kalimat singkat untuk satu catatan. @return array{0: string, 1: string, 2: string} [judul, rincian, warna] */
    public function describe(ActivityLog $log): array
    {
        $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
        $c = $log->changes ?? [];

        switch ($log->action) {
            case 'product.updated':
                $parts = [];
                if (isset($c['selling_price'])) {
                    $parts[] = 'Harga '.$rp($c['selling_price'][0]).' → '.$rp($c['selling_price'][1]);
                }
                if (isset($c['purchase_price'])) {
                    $parts[] = 'Harga beli '.$rp($c['purchase_price'][0]).' → '.$rp($c['purchase_price'][1]);
                }
                if (isset($c['name'])) {
                    $parts[] = 'Nama "'.$c['name'][0].'" → "'.$c['name'][1].'"';
                }
                if (isset($c['is_active'])) {
                    $parts[] = $c['is_active'][1] ? 'Diaktifkan lagi' : 'Dinonaktifkan';
                }

                return [$log->subject_label, implode(' · ', $parts), 'amber'];

            case 'product.deleted':
                return [$log->subject_label, 'Dihapus (harga terakhir '.$rp($c['selling_price'] ?? 0).')', 'rose'];

            case 'sale.voided':
                return ['Transaksi '.$log->subject_label.' dibatalkan', $rp($c['total_amount'] ?? 0).($log->note ? ' · Alasan: '.$log->note : ''), 'rose'];

            case 'stock.changed':
                $qty = (int) ($c['quantity'] ?? 0);
                $unit = $c['unit'] ?? '';
                $type = $c['type'] ?? 'adjust';
                if ($log->subject_type === 'product') {
                    // Stok toko: in/out = jumlah positif, adjust = selisih bertanda. Catatan "Set" lama hanya menyimpan stok barunya
                    $oldSet = ! isset($c['stock_after']) && ! preg_match('/^Opname SO-/', (string) $log->note);
                    $signed = ($qty >= 0 ? '+' : '−').abs($qty).' '.$unit;
                    $text = match ($type) {
                        'in'    => '+'.$qty.' '.$unit.' masuk',
                        'out'   => '−'.$qty.' '.$unit.' keluar',
                        default => $oldSet ? 'Stok disetel jadi '.$qty.' '.$unit
                            : $signed.(isset($c['stock_after']) ? ', stok jadi '.$c['stock_after'].' '.$unit : ' penyesuaian'),
                    };
                } else {
                    // Bahan warung: jumlah sudah bertanda (+ masuk, − keluar)
                    $text = ($qty >= 0 ? '+' : '−').abs($qty).' '.$unit.' '.(\App\Models\IngredientMovement::TYPES[$type] ?? $type);
                }

                return [$log->subject_label, $text.($log->note ? ' · '.$log->note : ''), 'forest'];
        }

        return [$log->subject_label, $log->action, 'forest'];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center gap-2">
        <a href="{{ route('reports') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali ke laporan">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Catatan Perubahan</h1>
            <p class="text-[13px] text-forest-900/50">Siapa mengubah harga, stok, atau membatalkan transaksi</p>
        </div>
    </div>

    <div class="grid grid-cols-4 gap-2">
        @foreach([['today', 'Hari ini'], ['week', 'Minggu ini'], ['month', 'Bulan ini'], ['all', 'Semua']] as [$k, $l])
            <button type="button" wire:click="$set('range', '{{ $k }}')"
                    class="tap h-9 rounded-lg text-[13px] font-semibold {{ $range === $k ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/10 text-forest-900/70' }}">{{ $l }}</button>
        @endforeach
    </div>

    <div class="flex gap-2 overflow-x-auto -mx-4 px-4 pb-1">
        @foreach([['all', 'Semua'], ['price', 'Harga & menu'], ['stock', 'Stok'], ['void', 'Pembatalan']] as [$k, $l])
            <button type="button" wire:click="$set('kind', '{{ $k }}')"
                    class="tap shrink-0 h-8 px-3.5 rounded-lg text-[13px] font-semibold {{ $kind === $k ? 'bg-zest text-forest-900' : 'bg-white border border-forest-900/10 text-forest-900/70' }}">{{ $l }}</button>
        @endforeach
    </div>

    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($logs as $log)
            @php [$title, $detail, $tone] = $this->describe($log); @endphp
            <div class="px-4 py-3 flex items-start gap-3">
                <span @class([
                    'mt-1 w-2.5 h-2.5 shrink-0 rounded-full',
                    'bg-amber-500' => $tone === 'amber',
                    'bg-rose-500' => $tone === 'rose',
                    'bg-forest-700' => $tone === 'forest',
                ])></span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold text-[14px] truncate">{{ $title }}</div>
                    <div class="text-[13px] text-forest-900/70 break-words">{{ $detail }}</div>
                    <div class="mt-0.5 text-[12px] text-forest-900/45">
                        {{ $log->user?->name ?? 'Sistem' }} · {{ $log->created_at?->translatedFormat('j M Y, H:i') }}
                    </div>
                </div>
            </div>
        @empty
            <div class="px-4 py-10 text-center text-[14px] text-forest-900/50">Belum ada perubahan pada periode ini.</div>
        @endforelse
    </div>

    @if($logs->hasPages())
        <div>{{ $logs->links() }}</div>
    @endif
</div>

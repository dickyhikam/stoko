<?php

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Laporan Semua Cabang')]
class extends Component
{
    #[Url]
    public string $period = 'today'; // today | 7d | 30d | month

    public function with(): array
    {
        $current = TenantContext::current();
        $period = in_array($this->period, ['today', '7d', '30d', 'month'], true) ? $this->period : 'today';
        [$from, $label] = match ($period) {
            '7d'    => [now()->subDays(6)->startOfDay(), '7 hari terakhir'],
            '30d'   => [now()->subDays(29)->startOfDay(), '30 hari terakhir'],
            'month' => [now()->startOfMonth(), now()->translatedFormat('F Y')],
            default => [now()->startOfDay(), 'Hari ini'],
        };

        // Hanya pusat + cabang di grup usaha ini yang dimiliki owner yang login
        $tenants = Tenant::where('owner_user_id', auth()->id())
            ->where(fn ($q) => $q->where('id', $current->rootId())->orWhere('parent_id', $current->rootId()))
            ->orderByRaw('parent_id is not null')->orderBy('id')->get();
        $ids = $tenants->pluck('id');

        $sales = Sale::withoutGlobalScopes()->completed()->whereIn('tenant_id', $ids)->where('created_at', '>=', $from)
            ->selectRaw('tenant_id, count(*) as trx, sum(total_amount) as total')->groupBy('tenant_id')->get()->keyBy('tenant_id');
        // Rumus laba sama dengan beranda: (harga jual - harga beli) × jumlah
        $profit = SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.tenant_id', $ids)->where('sales.status', Sale::STATUS_COMPLETED)->where('sales.created_at', '>=', $from)
            // Dijumlahkan dulu, baru dikurangi: kolomnya unsigned, jadi (jual - beli) per baris error di MySQL kalau ada yang dijual di bawah modal
            ->selectRaw('sales.tenant_id, SUM(sale_items.selling_price * sale_items.quantity) - SUM(sale_items.purchase_price * sale_items.quantity) as profit')
            ->groupBy('sales.tenant_id')->pluck('profit', 'sales.tenant_id');

        $rows = $tenants->map(fn ($t) => [
            'tenant' => $t,
            'trx'    => (int) ($sales[$t->id]->trx ?? 0),
            'total'  => (int) ($sales[$t->id]->total ?? 0),
            'profit' => (int) ($profit[$t->id] ?? 0),
        ]);

        return [
            'rows'   => $rows,
            'sum'    => ['trx' => $rows->sum('trx'), 'total' => $rows->sum('total'), 'profit' => $rows->sum('profit')],
            'max'    => max(1, $rows->max('total')),
            'label'  => $label,
            'period' => $period,
        ];
    }
};
?>

@php $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp

<div class="space-y-5">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Semua Cabang</h1>
            <p class="text-[13px] text-forest-900/50">Ringkasan penjualan pusat & cabang · {{ $label }}</p>
        </div>
        <div class="flex gap-1 p-1 rounded-full bg-white border border-forest-900/5">
            @foreach(['today' => 'Hari ini', '7d' => '7 hari', '30d' => '30 hari', 'month' => 'Bulan ini'] as $k => $l)
                <button type="button" wire:click="$set('period', '{{ $k }}')"
                        class="tap h-9 px-3.5 rounded-full text-[13px] font-semibold transition {{ $period === $k ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $l }}</button>
            @endforeach
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        @foreach([['chart', 'Omzet semua cabang', $rp($sum['total']), true], ['receipt', 'Transaksi', number_format($sum['trx'], 0, ',', '.'), false], ['trend-up', 'Perkiraan laba', $rp($sum['profit']), false]] as [$icon, $l, $v, $dark])
            <div class="rounded-[24px] p-5 {{ $dark ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/5' }}">
                <span class="w-9 h-9 rounded-xl flex items-center justify-center {{ $dark ? 'bg-zest text-forest-900' : 'bg-canvas text-forest-900/70' }}"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                <div class="mt-4 text-[26px] font-extrabold tracking-tight leading-none truncate">{{ $v }}</div>
                <div class="mt-1.5 text-[13px] {{ $dark ? 'text-white/60' : 'text-forest-900/50' }}">{{ $l }}</div>
            </div>
        @endforeach
    </div>

    <div class="rounded-[24px] bg-white border border-forest-900/5 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[620px]">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                        <th class="px-5 py-3 font-semibold">Toko</th>
                        <th class="py-3 font-semibold w-[38%]">Omzet</th>
                        <th class="py-3 font-semibold text-right">Transaksi</th>
                        <th class="px-5 py-3 font-semibold text-right">Laba</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $r)
                        @php $t = $r['tenant']; @endphp
                        <tr class="border-t border-forest-900/5" wire:key="b-{{ $t->id }}">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <span class="w-9 h-9 rounded-xl {{ $t->isBranch() ? 'bg-canvas text-forest-900' : 'bg-forest-900 text-zest' }} font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <div class="font-semibold truncate">{{ $t->name }}</div>
                                        <div class="text-[11px] text-forest-900/45">{{ $t->isBranch() ? 'Cabang' : 'Pusat' }}{{ TenantContext::id() === $t->id ? ' · dibuka sekarang' : '' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 pr-4">
                                <div class="font-semibold">{{ $rp($r['total']) }}</div>
                                <div class="mt-1 h-1.5 rounded-full bg-canvas overflow-hidden">
                                    <div class="h-full rounded-full bg-forest-900" style="width: {{ (int) round($r['total'] / $max * 100) }}%"></div>
                                </div>
                            </td>
                            <td class="py-3 text-right font-medium">{{ number_format($r['trx'], 0, ',', '.') }}</td>
                            <td class="px-5 py-3 text-right font-medium">{{ $rp($r['profit']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="border-t-2 border-forest-900/10 bg-canvas/60 font-bold">
                        <td class="px-5 py-3">Total {{ $rows->count() }} toko</td>
                        <td class="py-3">{{ $rp($sum['total']) }}</td>
                        <td class="py-3 text-right">{{ number_format($sum['trx'], 0, ',', '.') }}</td>
                        <td class="px-5 py-3 text-right">{{ $rp($sum['profit']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <p class="text-[12px] text-forest-900/45">Laba = harga jual − harga beli × jumlah, sama dengan perhitungan di Beranda. Transaksi yang dibatalkan tidak dihitung.</p>
</div>

<?php

use App\Models\Product;
use App\Models\TenantUser;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Paket Langganan')]
class extends Component
{
    /** Fitur yang baru saja dicoba tapi terkunci (dari menu bergembok / halaman lain). */
    #[Url(as: 'fitur')]
    public string $feature = '';

    public function with(): array
    {
        $tenant = TenantContext::current();
        $paid = PlanLimits::paidPlans();
        $labels = config('plans.features', []) + ['history_days' => 'Riwayat laporan lengkap'];

        return [
            'tenant'        => $tenant,
            'plans'         => PlanLimits::plans(),
            'paid'          => $paid,
            'upgradeTo'     => array_key_first($paid),
            'activePlan'    => $tenant->subscription_plan,
            'trialDaysLeft' => $tenant->trialDaysLeft(),
            'subEnd'        => $tenant->subscription_ends_at,
            'featureLabels' => config('plans.features', []),
            'highlight'     => $labels[$this->feature] ?? null,
            'usage'         => [
                ...$this->staffUsage($tenant),
                ['package', BusinessType::term('product'), Product::active()->count(), PlanLimits::limit($tenant, 'products')],
                ['history', 'Riwayat laporan', null, PlanLimits::limit($tenant, 'history_days')],
            ],
            'staffText'     => $this->staffText(...),
        ];
    }

    /**
     * Jatah kasir dan admin terpisah: kursi admin yang kosong tidak bisa dipakai kasir. Jadi ditampilkan sendiri-sendiri,
     * kecuali keduanya tanpa batas atau keduanya nol.
     */
    protected function staffUsage($tenant): array
    {
        $used = TenantUser::where('tenant_id', $tenant->id)->whereIn('role', ['kasir', 'admin'])
            ->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');
        [$kasir, $admin] = [PlanLimits::limit($tenant, 'kasir'), PlanLimits::limit($tenant, 'admin')];

        return $kasir === $admin && ! $kasir
            ? [['users', 'Kasir & admin', (int) $used->sum(), $kasir]]
            : [['users', 'Kasir', (int) ($used['kasir'] ?? 0), $kasir], ['users', 'Admin', (int) ($used['admin'] ?? 0), $admin]];
    }

    /** "2 kasir, 1 admin" */
    protected function staffText(array $limits): string
    {
        [$kasir, $admin] = [$limits['kasir'] ?? null, $limits['admin'] ?? null];
        if ($kasir === $admin && ! $kasir) {
            return $kasir === null ? 'Tanpa batas' : 'Hanya pemilik';
        }

        return implode(', ', array_map(fn ($n, $role) => $n === null ? $role.' tanpa batas' : $n.' '.$role, [$kasir, $admin], ['kasir', 'admin']));
    }
};
?>

@php
    $current = $plans[$activePlan] ?? null;
    $isFree = $tenant->isFree();
    $compare = array_filter([PlanLimits::FREE => $plans[PlanLimits::FREE] ?? null] + $paid);
    $limitText = fn ($v, $unit) => $v === null ? 'Tanpa batas' : number_format($v, 0, ',', '.').' '.$unit;
@endphp

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center lg:hidden" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Paket Langganan</h1>
    </div>

    @if($highlight)
        <div class="flex items-start gap-3 rounded-2xl bg-zest-soft border border-zest px-4 py-3.5">
            <span class="w-9 h-9 shrink-0 rounded-xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="lock" class="w-4 h-4" /></span>
            <div class="text-[13px]">
                <div class="font-semibold">{{ $highlight }} ada di {{ PlanLimits::label($upgradeTo) }}</div>
                <div class="text-forest-900/60">Datanya tetap aman. Naikkan paket untuk langsung membukanya.</div>
            </div>
        </div>
    @endif

    {{-- Paket aktif + pemakaian --}}
    <div class="relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 sm:p-6">
        <div class="relative flex items-start justify-between gap-3">
            <div>
                <div class="text-[12px] font-semibold text-zest">Paket aktif</div>
                <div class="mt-1 text-[28px] font-extrabold tracking-tight leading-none">{{ $current['name'] ?? '—' }}</div>
                <div class="mt-1.5 text-[13px] text-white/60">{{ $current['desc'] ?? '' }}</div>
            </div>
            <span class="shrink-0 h-8 px-3 rounded-lg bg-white/10 text-[12px] font-semibold inline-flex items-center gap-1.5">
                @if($trialDaysLeft !== null)
                    <x-icon name="hourglass" class="w-3.5 h-3.5" /> Sisa trial {{ $trialDaysLeft }} hari
                @elseif($isFree)
                    <x-icon name="check" class="w-3.5 h-3.5" /> Selamanya
                @elseif($subEnd)
                    <x-icon name="calendar" class="w-3.5 h-3.5" /> Sampai {{ $subEnd->translatedFormat('j M Y') }}
                @else
                    <x-icon name="check" class="w-3.5 h-3.5" /> Tanpa batas waktu
                @endif
            </span>
        </div>

        <div class="relative mt-5 grid gap-2 {{ count($usage) > 3 ? 'grid-cols-2 lg:grid-cols-4' : 'sm:grid-cols-3' }}">
            @foreach($usage as [$icon, $label, $used, $limit])
                @php $pct = $used !== null && $limit ? min(100, (int) round($used / $limit * 100)) : null; $over = $used !== null && $limit !== null && $used > $limit; @endphp
                <div class="rounded-2xl bg-white/[.06] border border-white/10 p-3.5">
                    <div class="flex items-center gap-2 text-[12px] text-white/60"><x-icon :name="$icon" class="w-4 h-4" /> {{ $label }}</div>
                    <div class="mt-1.5 text-[17px] font-bold">
                        @if($icon === 'history')
                            {{ $limit === null ? 'Semua' : $limit.' hari terakhir' }}
                        @else
                            {{ number_format($used, 0, ',', '.') }} <span class="text-[13px] font-medium text-white/50">/ {{ $limit === null ? '∞' : $limit }}</span>
                        @endif
                    </div>
                    @if($pct !== null)
                        <div class="mt-2 h-1.5 rounded-full bg-white/10 overflow-hidden"><div class="h-full rounded-full {{ $pct >= 90 ? 'bg-amber-300' : 'bg-zest' }}" style="width: {{ max(4, $pct) }}%"></div></div>
                    @endif
                    @if($icon === 'users' && ($over || $limit === 0))
                        <div class="mt-1 text-[11px] {{ $over ? 'text-amber-300' : 'text-white/45' }}">{{ $over ? ($used - $limit).' karyawan belum bisa masuk' : 'Hanya pemilik' }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- Perbandingan Gratis vs berbayar --}}
    <div class="grid md:grid-cols-2 gap-3">
        @foreach($compare as $key => $p)
            @php $isPaid = array_key_exists($key, $paid); $active = $activePlan === $key; @endphp
            <div class="relative rounded-2xl p-5 border flex flex-col {{ $isPaid ? 'bg-white border-forest-900 ring-2 ring-forest-900' : 'bg-white border-forest-900/10' }}">
                @if($isPaid && ! $active)
                    <span class="absolute -top-2.5 left-5 px-2.5 py-0.5 rounded-lg bg-zest text-forest-900 text-[10px] font-bold tracking-wide uppercase">Disarankan</span>
                @endif
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[18px] font-extrabold">Paket {{ $p['name'] }}</div>
                        <div class="text-[12.5px] text-forest-900/55 mt-0.5">{{ $p['desc'] }}</div>
                    </div>
                    @if($active)<span class="shrink-0 h-6 px-2 rounded-lg bg-forest-900 text-zest text-[11px] font-bold inline-flex items-center">Aktif</span>@endif
                </div>

                <div class="mt-4">
                    @if($isPaid)
                        <x-plan-price :plan="$key" :tenant="$tenant" size="sm" />
                    @else
                        <div class="flex items-baseline gap-1"><span class="text-[22px] font-extrabold tracking-tight">Rp 0</span><span class="text-sm text-forest-900/50">/selamanya</span></div>
                    @endif
                </div>

                <ul class="mt-4 pt-4 border-t border-forest-900/5 space-y-2 text-[13px] flex-1">
                    @foreach([
                        ['Kasir & admin', $staffText($p['limits'] ?? []), ($p['limits']['kasir'] ?? null) !== 0],
                        [BusinessType::term('product'), $limitText($p['limits']['products'] ?? null, 'maks.'), true],
                        ['Riwayat laporan', ($p['limits']['history_days'] ?? null) === null ? 'Semua' : $p['limits']['history_days'].' hari', ($p['limits']['history_days'] ?? null) === null],
                    ] as [$label, $value, $ok])
                        <li class="flex items-center justify-between gap-3">
                            <span class="text-forest-900/60">{{ $label }}</span>
                            <span class="font-semibold {{ $ok ? '' : 'text-forest-900/50' }}">{{ $value }}</span>
                        </li>
                    @endforeach
                    @foreach($featureLabels as $fk => $fl)
                        @php $on = (bool) ($p['features'][$fk] ?? false); $hot = $feature === $fk; @endphp
                        <li class="flex items-center gap-2 {{ $on ? '' : 'text-forest-900/40' }} {{ $hot ? 'rounded-lg bg-zest-soft -mx-2 px-2 py-1 font-semibold text-forest-900' : '' }}">
                            @if($on)
                                <span class="w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="check" class="w-3 h-3" stroke="3" /></span>
                            @else
                                <span class="w-5 h-5 shrink-0 rounded-full bg-canvas text-forest-900/35 flex items-center justify-center"><x-icon name="lock" class="w-3 h-3" stroke="2.4" /></span>
                            @endif
                            {{ $fl }}
                        </li>
                    @endforeach
                </ul>

                @if($isPaid && ! $active)
                    <a href="{{ route('billing.checkout', ['plan' => $key]) }}"
                       class="tap group relative mt-5 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] flex items-center justify-center transition">
                        {{ $activePlan === 'trial' ? 'Berlangganan' : ($isFree ? 'Buka semua fitur' : 'Pilih paket ini') }}
                        <span class="absolute right-1.5 w-9 h-9 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                            <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </a>
                    @if($trialDaysLeft)
                        <p class="mt-2 text-center text-[12px] text-forest-900/50">Sisa trial {{ $trialDaysLeft }} hari tidak hilang. Dibayar hari ini, paket aktif sampai {{ $tenant->paidUntil()->translatedFormat('j F Y') }}.</p>
                    @endif
                @elseif($isPaid && $active)
                    <a href="{{ route('billing.checkout', ['plan' => $key]) }}"
                       class="tap group relative mt-5 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] flex items-center justify-center transition">
                        Perpanjang paket
                        <span class="absolute right-1.5 w-9 h-9 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                            <svg class="w-4 h-4 -rotate-45 group-hover:rotate-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </span>
                    </a>
                    <p class="mt-2 text-center text-[12px] text-forest-900/50">Sisa hari tidak hilang, perpanjangan ditambahkan setelah tanggal berakhir.</p>
                @elseif(! $isPaid && $activePlan === 'trial')
                    <p class="mt-5 text-[12px] text-forest-900/50">Otomatis dipakai setelah trial berakhir{{ $tenant->qualifiesForFree() ? '' : ' — kecuali cabang & usaha tambahan, yang tetap butuh paket berbayar' }}.</p>
                @endif
            </div>
        @endforeach
    </div>

    @if($paid)
        <livewire:billing.voucher />
    @endif

    <p class="text-center text-[12px] text-forest-900/45">
        Data tidak pernah dihapus saat paket turun. Semua terbuka lagi begitu paket aktif.
        <a href="{{ route('billing.history') }}" wire:navigate class="font-semibold text-forest-900/70 underline decoration-zest decoration-2 underline-offset-4">Riwayat pembayaran</a>
    </p>
</div>

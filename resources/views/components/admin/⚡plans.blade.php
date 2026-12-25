<?php

use App\Models\Product;
use App\Models\Tenant;
use App\Models\TenantUser;
use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\Site;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.admin')]
#[Title('Paket & Akses')]
class extends Component
{
    public bool $editing = false;

    /** @var array{trial_days:int|string|null, plans: array<string, array>, promo: array} */
    public array $form = [];

    public function mount(): void
    {
        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $this->form = ['trial_days' => PlanLimits::trialDays(), 'plans' => []];
        foreach (PlanLimits::plans() as $key => $plan) {
            $this->form['plans'][$key] = [
                'name'     => $plan['name'] ?? $key,
                'desc'     => $plan['desc'] ?? '',
                'limits'   => collect(PlanLimits::LIMITS)->mapWithKeys(fn ($l, $lk) => [$lk => [
                    'unlimited' => ($plan['limits'][$lk] ?? null) === null,
                    'value'     => $plan['limits'][$lk] ?? null,
                ]])->all(),
                'features' => collect(config('plans.features', []))->mapWithKeys(fn ($l, $fk) => [$fk => (bool) ($plan['features'][$fk] ?? false)])->all(),
            ];
        }

        $this->form['promo'] = $this->currentPromo();
        $this->form['promo']['price'] = $this->form['promo']['price'] ?: null;
    }

    /** Harga Paket Lengkap yang berlaku: simpanan admin, kalau kosong dari config/plans.php. */
    protected function currentPromo(): array
    {
        $o = Site::get('promo');
        $c = config('plans.plans.lengkap');

        return [
            'normal' => (int) ($o['normal'] ?? $c['price']),
            'price'  => (int) ($o['price'] ?? ($c['promo']['price'] ?? 0)),
            'until'  => $o['until'] ?? ($c['promo']['until'] ?? null),
            'label'  => $o['label'] ?? ($c['promo']['label'] ?? 'Harga perkenalan'),
        ];
    }

    public function edit(): void
    {
        $this->fillForm();
        $this->resetErrorBag();
        $this->editing = true;
    }

    public function cancel(): void
    {
        $this->fillForm();
        $this->resetErrorBag();
        $this->editing = false;
    }

    public function save(): void
    {
        // Aturan dibangun dari config, bukan dari input: kunci asing di $form diabaikan
        $rules = ['form.trial_days' => ['required', 'integer', 'min:1', 'max:90']];
        $names = ['form.trial_days' => 'Lama trial'];
        foreach (config('plans.plans', []) as $key => $plan) {
            $base = "form.plans.$key";
            $rules["$base.name"] = ['required', 'string', 'max:40'];
            $rules["$base.desc"] = ['nullable', 'string', 'max:160'];
            $names["$base.name"] = 'Nama paket';
            $names["$base.desc"] = 'Deskripsi';
            foreach (array_keys(PlanLimits::LIMITS) as $lk) {
                $rules["$base.limits.$lk.unlimited"] = ['boolean'];
                $rules["$base.limits.$lk.value"] = ['nullable', 'integer', 'min:0', 'max:100000'];
                $names["$base.limits.$lk.value"] = PlanLimits::LIMITS[$lk];
            }
            foreach (array_keys(config('plans.features', [])) as $fk) {
                $rules["$base.features.$fk"] = ['boolean'];
            }
        }
        $rules += [
            'form.promo.normal' => ['required', 'integer', 'min:1000', 'max:10000000'],
            'form.promo.price'  => ['nullable', 'integer', 'min:1000', 'lt:form.promo.normal'],
            'form.promo.until'  => ['nullable', 'required_with:form.promo.price', 'date'],
            'form.promo.label'  => ['nullable', 'string', 'max:40'],
        ];
        $names += ['form.promo.normal' => 'Harga normal', 'form.promo.price' => 'Harga promo', 'form.promo.until' => 'Berlaku sampai', 'form.promo.label' => 'Label promo'];
        $data = $this->validate($rules, ['form.promo.price.lt' => 'Harga promo harus lebih murah dari harga normal.'], $names)['form'];

        $clean = [];
        foreach (config('plans.plans', []) as $key => $plan) {
            $in = $data['plans'][$key];
            $limits = [];
            foreach (array_keys(PlanLimits::LIMITS) as $lk) {
                $unlimited = (bool) ($in['limits'][$lk]['unlimited'] ?? false);
                $value = $in['limits'][$lk]['value'] ?? null;
                if (! $unlimited && ($value === null || $value === '')) {
                    $this->addError("form.plans.$key.limits.$lk.value", 'Isi angka batas atau centang "Tanpa batas".');
                    return;
                }
                $limits[$lk] = $unlimited ? null : (int) $value;
            }
            $clean[$key] = [
                'name'     => trim($in['name']),
                // Kosong = pakai deskripsi bawaan (PlanLimits::plans mengabaikan yang kosong)
                'desc'     => trim((string) ($in['desc'] ?? '')) ?: ($plan['desc'] ?? ''),
                'limits'   => $limits,
                'features' => collect(config('plans.features', []))->keys()->mapWithKeys(fn ($fk) => [$fk => (bool) ($in['features'][$fk] ?? false)])->all(),
            ];
        }

        // Hanya yang berbeda dari config/plans.php yang disimpan: sisanya tetap ikut kalau bawaannya diubah di kode
        $diff = [];
        foreach (PlanLimits::overrides($clean) as $key => $changed) {
            foreach ($changed as $field => $default) {
                $diff[$key][$field] = is_array($default) ? array_intersect_key($clean[$key][$field], $default) : $clean[$key][$field];
            }
        }
        $days = (int) $data['trial_days'];
        Site::put('plans', ['trial_days' => $days === (int) config('plans.trial_days', 30) ? null : $days, 'plans' => $diff], 'plans.update');

        $promo = [
            'normal' => (int) $data['promo']['normal'],
            // 0 = promo dimatikan (menimpa promo bawaan di config)
            'price'  => filled($data['promo']['price'] ?? null) ? (int) $data['promo']['price'] : 0,
            'until'  => $data['promo']['until'] ?: null,
            'label'  => trim((string) ($data['promo']['label'] ?? '')) ?: null,
        ];
        // Bandingkan dengan harga yang berlaku supaya simpan tanpa ubah harga tidak tercatat
        $current = $this->currentPromo();
        if ($promo['normal'] !== $current['normal'] || $promo['price'] !== $current['price']
            || $promo['until'] != $current['until'] || $promo['label'] != ($current['label'] ?: null)) {
            $c = config('plans.plans.lengkap');
            $base = ['normal' => (int) $c['price'], 'price' => (int) ($c['promo']['price'] ?? 0), 'until' => $c['promo']['until'] ?? null, 'label' => $c['promo']['label'] ?? null];
            Site::put('promo', collect($promo)->map(fn ($v, $k) => $v === $base[$k] ? null : $v)->all(), 'plans.price');
        }

        $this->editing = false;
        $this->fillForm();
        $over = $this->overLimit()->count();
        $this->dispatch('toast',
            message: $over ? "Paket disimpan. $over toko melebihi batas baru — lihat daftarnya." : 'Paket disimpan. Langsung berlaku untuk semua toko.',
            type: $over ? 'warning' : 'success');
    }

    /**
     * Toko yang pemakaiannya melebihi batas paketnya (mis. setelah batas diturunkan).
     * Datanya tetap aman; mereka hanya tidak bisa menambah akun/barang baru.
     *
     * @return \Illuminate\Support\Collection<int, array{tenant: Tenant, over: array<string, array{0:int, 1:int}>}>
     */
    protected function overLimit(): \Illuminate\Support\Collection
    {
        $limited = collect(PlanLimits::plans())
            ->filter(fn ($p) => collect($p['limits'] ?? [])->contains(fn ($v) => $v !== null))->keys();
        if ($limited->isEmpty()) {
            return collect();
        }

        $tenants = Tenant::query()
            ->where(fn ($q) => $q->whereIn('subscription_plan', $limited)
                ->when($limited->contains('trial'), fn ($q) => $q->orWhereNull('subscription_plan')))
            ->get(['id', 'name', 'subscription_plan']);
        $ids = $tenants->pluck('id');

        $roles = TenantUser::whereIn('tenant_id', $ids)->whereIn('role', ['kasir', 'admin'])
            ->selectRaw('tenant_id, role, count(*) as total')->groupBy('tenant_id', 'role')->get()
            ->groupBy('tenant_id');
        $products = Product::withoutGlobalScopes()->whereIn('tenant_id', $ids)
            ->selectRaw('tenant_id, count(*) as total')->groupBy('tenant_id')->pluck('total', 'tenant_id');

        return $tenants->map(function (Tenant $t) use ($roles, $products) {
            $used = [
                'kasir'    => (int) ($roles[$t->id] ?? collect())->firstWhere('role', 'kasir')?->total,
                'admin'    => (int) ($roles[$t->id] ?? collect())->firstWhere('role', 'admin')?->total,
                'products' => (int) ($products[$t->id] ?? 0),
            ];
            $over = [];
            foreach ($used as $k => $n) {
                $limit = PlanLimits::limit($t, $k);
                if ($limit !== null && $n > $limit) {
                    $over[$k] = [$n, $limit];
                }
            }
            return ['tenant' => $t, 'over' => $over];
        })->filter(fn ($r) => $r['over'])->values();
    }

    public function resetDefaults(): void
    {
        Site::put('plans', ['trial_days' => null, 'plans' => []], 'plans.reset');
        Site::put('promo', ['normal' => null, 'price' => null, 'until' => null, 'label' => null], 'plans.reset');
        $this->cancel();
        $this->dispatch('toast', message: 'Paket dikembalikan ke bawaan.');
    }

    public function with(): array
    {
        return [
            'plans'      => PlanLimits::plans(),
            'features'   => config('plans.features', []),
            'tenantsPer' => Tenant::query()->selectRaw('subscription_plan, count(*) as total')->groupBy('subscription_plan')->pluck('total', 'subscription_plan'),
            'types'      => BusinessType::all(),
            'overrides'  => PlanLimits::overrides(),
            'customized' => (bool) (Site::get('plans')['plans'] ?? []) || Site::get('plans')['trial_days'] !== null || collect(Site::get('promo'))->filter(fn ($v) => $v !== null)->isNotEmpty(),
            'overLimit'  => $this->overLimit(),
        ];
    }
};
?>

@php
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $limitLabels = PlanLimits::LIMITS;
    $moduleLabels = [
        'suppliers'       => 'Supplier',
        'purchases'       => 'Pembelian (restok)',
        'opname'          => 'Stok opname',
        'stock_movements' => 'Riwayat stok',
        'menu_options'    => 'Pilihan menu (level, topping)',
        'fnb_cashier'     => 'Kasir khusus warung',
        'tables'          => 'Meja, denah, reservasi & pesan dari QR',
        'order_board'     => 'Papan pesanan dapur',
        'channel_prices'  => 'Harga ojol (GoFood, GrabFood, ShopeeFood)',
        'recipes'         => 'Bahan baku, resep & HPP (belanja, gudang, hitung sisa)',
    ];
    // Sesuai middleware role di routes/web.php — ubah keduanya bersamaan
    $roleAccess = [
        ['Jual / kasir, beranda, detail & struk transaksi', true, true, true],
        ['Lihat laba di beranda & detail transaksi',        true, true, false],
        ['Barang, import, pelanggan, laporan',              true, true, false],
        ['Supplier, pembelian, opname, riwayat stok',        true, true, false],
        ['Warung: papan pesanan, meja & terima tagihan',     true, true, true],
        ['Warung: reservasi meja',                           true, true, true],
        ['Warung: atur denah & cetak QR, harga ojol, bahan & resep', true, true, false],
        ['Warung: belanja bahan, gudang & hitung sisa',      true, true, false],
        ['Mode kasir (layar jualan saja)',                   true, true, true],
        ['Metode bayar kasir (QRIS, transfer, kartu)',       true, true, false],
        ['Shift kasir (buka/tutup laci)',                    true, true, true],
        ['Atur poin member',                                 true, true, false],
        ['Pengaturan toko & tampilan struk',                true, false, false],
        ['Kelola kasir & admin toko',                       true, false, false],
        ['Paket, pembayaran, tambah outlet',                true, false, false],
    ];
    $yes = '<span class="inline-flex w-6 h-6 shrink-0 rounded-full bg-zest text-forest-900 items-center justify-center"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>';
    $no = '<span class="inline-flex w-6 h-6 shrink-0 rounded-full bg-canvas text-forest-900/30 items-center justify-center"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg></span>';
@endphp

<div class="space-y-5">
    <x-admin.ui.page-header icon="layers" title="Paket & Akses"
        subtitle="Apa yang didapat tiap paket, jenis usaha, dan peran pengguna toko.">
        @if($editing)
            <button type="button" wire:click="cancel" class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/5 text-[13px] font-semibold">Batal</button>
            <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
                    class="tap h-10 px-4 rounded-lg bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">Simpan perubahan</button>
        @else
            @if($customized)
                <button type="button" wire:key="reset" wire:click="resetDefaults" wire:confirm="Kembalikan nama, batas, fitur, lama trial & harga ke bawaan config?"
                        class="tap h-10 px-4 rounded-lg bg-white border border-forest-900/5 text-[13px] font-semibold text-forest-900/60">Kembalikan bawaan</button>
            @endif
            <button type="button" wire:key="edit" wire:click="edit" class="tap h-10 pl-4 pr-1.5 rounded-lg bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-2">
                Ubah paket <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="notebook" class="w-3.5 h-3.5" stroke="2.2" /></span>
            </button>
        @endif
    </x-admin.ui.page-header>

    @if($editing)
        @include('partials.admin.plans-form')
    @else

    @if($overrides)
        <p class="rounded-2xl bg-white border border-forest-900/5 px-5 py-3.5 text-[13px] text-forest-900/60">Nilai dengan keterangan <span class="font-semibold text-forest-900">bawaan</span> diubah dari panel ini. Yang lain mengikuti <code>config/plans.php</code>.</p>
    @endif

    {{-- Paket --}}
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
        @foreach($plans as $key => $plan)
            @php $own = $overrides[$key] ?? []; $faint = array_key_exists($key, PlanLimits::paidPlans()) ? 'text-white/45' : 'text-forest-900/45'; $price = PlanLimits::pricing($key); $isPaid = array_key_exists($key, PlanLimits::paidPlans()); $isFree = $key === PlanLimits::FREE; @endphp
            <div class="rounded-2xl p-5 border {{ $isPaid ? 'bg-forest-900 text-white border-forest-900' : 'bg-white border-forest-900/5' }}">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[13px] font-semibold {{ $isPaid ? 'text-zest' : 'text-forest-900/50' }}">{{ $isPaid ? 'Paket berbayar' : ($isFree ? 'Setelah trial habis' : 'Paket awal') }}</div>
                        <div class="mt-1 text-[24px] font-extrabold tracking-tight">{{ $plan['name'] }}</div>
                        @isset($own['name'])<div class="text-[12px] {{ $faint }}">bawaan: {{ $own['name'] }}</div>@endisset
                        <p class="mt-1 text-[13px] {{ $isPaid ? 'text-white/60' : 'text-forest-900/50' }}">{{ $plan['desc'] ?? '' }}</p>
                    </div>
                    <span class="shrink-0 h-7 px-2.5 rounded-lg text-[12px] font-bold inline-flex items-center {{ $isPaid ? 'bg-white/10 text-white' : 'bg-canvas text-forest-900/70' }}">
                        {{ $tenantsPer[$key] ?? 0 }} toko
                    </span>
                </div>

                <div class="mt-4 flex flex-wrap items-baseline gap-x-2">
                    <span class="text-[28px] font-extrabold tracking-tight whitespace-nowrap">{{ $isPaid ? $rp($price['price']) : 'Rp 0' }}</span>
                    <span class="text-[13px] {{ $isPaid ? 'text-white/60' : 'text-forest-900/50' }}">
                        {{ $key === 'trial' ? PlanLimits::trialDays().' hari' : ($isFree ? 'selamanya · ada iklan' : '/ bulan per outlet') }}
                    </span>
                    @if($price['discounted'])
                        <span class="text-[13px] line-through whitespace-nowrap {{ $isPaid ? 'text-white/40' : 'text-forest-900/40' }}">{{ $rp($price['normal']) }}</span>
                    @endif
                </div>
                @if($price['discounted'] && $price['until'])
                    <div class="mt-1 text-[12px] text-zest">{{ $price['label'] ?? 'Promo' }} s.d. {{ $price['until']->translatedFormat('j M Y') }}</div>
                @endif

                <div class="mt-5 space-y-2">
                    @foreach($limitLabels as $lk => $ll)
                        @php $v = $plan['limits'][$lk] ?? null; @endphp
                        <div class="flex items-center justify-between text-[13px]">
                            <span class="{{ $isPaid ? 'text-white/70' : 'text-forest-900/60' }}">{{ $ll }}</span>
                            <span class="font-semibold text-right">
                                @if(array_key_exists($lk, $own['limits'] ?? []))<span class="font-normal text-[12px] {{ $faint }}">bawaan {{ $own['limits'][$lk] ?? 'tanpa batas' }} ·</span>@endif
                                {{ $v === null ? 'Tanpa batas' : 'Maks. '.$v }}
                            </span>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4 pt-4 border-t {{ $isPaid ? 'border-white/10' : 'border-forest-900/5' }} grid grid-cols-2 gap-2">
                    @foreach($features as $fk => $fl)
                        @php $on = (bool) ($plan['features'][$fk] ?? false); @endphp
                        <div class="flex items-center gap-2 text-[13px] {{ $on ? '' : ($isPaid ? 'text-white/35' : 'text-forest-900/35') }}">
                            {!! $on ? $yes : $no !!} <span>{{ $fl }}@if(array_key_exists($fk, $own['features'] ?? [])) <span class="text-[12px] {{ $faint }}">(bawaan {{ $own['features'][$fk] ? 'nyala' : 'mati' }})</span>@endif</span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach
    </div>
    @endif

    @if($overLimit->isNotEmpty())
        <div class="rounded-2xl bg-white border border-amber-200 p-5">
            <x-admin.ui.card-title icon="alert" title="Toko melebihi batas paket">
                <span class="text-[12px] text-forest-900/45">{{ $overLimit->count() }} toko</span>
            </x-admin.ui.card-title>
            <p class="mt-1 text-[12px] text-forest-900/50">Data mereka tetap aman. Mereka hanya tidak bisa menambah akun/barang baru sampai di bawah batas atau naik paket.</p>
            <div class="mt-4 space-y-2">
                @foreach($overLimit as $row)
                    <a href="{{ route('admin.tenant.detail', $row['tenant']->id) }}" wire:navigate
                       class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-amber-50/70 hover:bg-amber-50 px-4 py-3 transition">
                        <span class="font-semibold text-[13px]">{{ $row['tenant']->name }}
                            <span class="font-normal text-forest-900/50">· {{ $plans[$row['tenant']->subscription_plan ?: 'trial']['name'] ?? '' }}</span></span>
                        <span class="flex flex-wrap gap-1.5">
                            @foreach($row['over'] as $k => [$used, $limit])
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded-lg bg-white text-amber-800">{{ $limitLabels[$k] }} {{ $used }}/{{ $limit }}</span>
                            @endforeach
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <div class="grid xl:grid-cols-2 gap-3">
        {{-- Modul per jenis usaha --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="store" title="Modul per jenis usaha" />
            <p class="mt-1 text-[12px] text-forest-900/45">Berlaku di semua paket, tergantung jenis usaha yang dipilih saat daftar.</p>
            <div class="mt-4 -mx-5 overflow-x-auto">
                <table class="w-full text-[13px] min-w-[420px]">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                            <th class="px-5 py-2 font-semibold">Modul</th>
                            @foreach($types as $t)<th class="py-2 pr-5 font-semibold text-center">{{ $t['terms']['store'] ?? $t['label'] }}</th>@endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($moduleLabels as $mk => $ml)
                            <tr class="border-t border-forest-900/5">
                                <td class="px-5 py-2.5">{{ $ml }}</td>
                                @foreach($types as $t)<td class="py-2.5 pr-5 text-center">{!! ($t['modules'][$mk] ?? false) ? $yes : $no !!}</td>@endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Akses per peran --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5 min-w-0">
            <x-admin.ui.card-title icon="users" title="Akses per peran di toko" />
            <p class="mt-1 text-[12px] text-forest-900/45">Owner menambah admin toko & kasir dari menu Lainnya › Kasir & Admin.</p>
            <div class="mt-4 -mx-5 overflow-x-auto">
                <table class="w-full text-[13px] min-w-[480px]">
                    <thead>
                        <tr class="text-left text-[11px] uppercase tracking-wide text-forest-900/40">
                            <th class="px-5 py-2 font-semibold">Halaman</th>
                            <th class="py-2 font-semibold text-center"><x-admin.ui.role-badge role="owner" /></th>
                            <th class="py-2 font-semibold text-center"><x-admin.ui.role-badge role="admin" /></th>
                            <th class="py-2 pr-5 font-semibold text-center"><x-admin.ui.role-badge role="kasir" /></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($roleAccess as [$label, $owner, $admin, $kasir])
                            <tr class="border-t border-forest-900/5">
                                <td class="px-5 py-2.5">{{ $label }}</td>
                                <td class="py-2.5 text-center">{!! $owner ? $yes : $no !!}</td>
                                <td class="py-2.5 text-center">{!! $admin ? $yes : $no !!}</td>
                                <td class="py-2.5 pr-5 text-center">{!! $kasir ? $yes : $no !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

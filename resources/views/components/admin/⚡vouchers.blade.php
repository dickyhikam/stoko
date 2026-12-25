<?php

use App\Models\AdminActivityLog;
use App\Models\Payment;
use App\Models\Voucher;
use App\Support\Limits;
use App\Support\PlanLimits;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new
#[Layout('components.layouts.admin')]
#[Title('Voucher')]
class extends Component
{
    /** all | live (aktif & terjadwal) | done (nonaktif, berakhir, kuota habis) */
    #[Url(as: 'status')]
    public string $filter = 'all';

    #[Url(as: 'q')]
    public string $search = '';

    public bool $showForm = false;
    public ?int $editingId = null;
    public array $form = [];

    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $v = $id ? Voucher::findOrFail($id) : null;
        $this->editingId = $v?->id;
        $this->form = [
            'code'      => $v?->code ?? Voucher::generateCode(),
            'type'      => $v?->type ?? 'percent',
            'value'     => $v?->value ?? 50,
            'plan'      => $v?->plan ?? '',
            'max_uses'  => $v?->max_uses,
            'email'     => (string) $v?->email,
            'new_only'  => $v?->new_only ?? false,
            'starts_at' => $v?->starts_at?->format('Y-m-d'),
            'ends_at'   => $v?->ends_at?->format('Y-m-d'),
            'is_active' => $v?->is_active ?? true,
            'note'      => (string) $v?->note,
        ];
        $this->showForm = true;
    }

    /** Voucher yang sudah dipakai: kode & jenis dikunci supaya riwayat pembayaran tetap masuk akal. */
    protected function usedCount(?int $id): int
    {
        return $id ? Voucher::findOrFail($id)->redemptions()->count() : 0;
    }

    public function shuffle(): void
    {
        abort_if($this->usedCount($this->editingId) > 0, 422, 'Kode voucher yang sudah dipakai tidak bisa diganti.');
        $this->form['code'] = Voucher::generateCode();
        $this->resetValidation('form.code');
    }

    public function updatedFormType(): void
    {
        // Nilai bawaan yang masuk akal saat jenis diganti
        $this->form['value'] = ['percent' => 50, 'amount' => 10000, 'free_days' => 30][$this->form['type']] ?? 1;
        $this->resetValidation('form.value');
    }

    public function save(): void
    {
        $editing = $this->editingId ? Voucher::findOrFail($this->editingId) : null;
        $used = $editing ? $editing->redemptions()->count() : 0;
        if ($used) {
            $this->form['code'] = $editing->code;
            $this->form['type'] = $editing->type;
        }
        $this->form['code'] = Voucher::normalize($this->form['code'] ?? '');

        [$range, $rangeMessage] = match ($this->form['type'] ?? '') {
            'percent' => ['between:1,100', 'Potongan persen 1–100.'],
            'amount'  => ['between:1000,10000000', 'Potongan Rp 1.000 – Rp 10.000.000.'],
            default   => ['between:1,366', 'Gratis 1–366 hari.'],
        };

        $data = $this->validate([
            'form.code'      => ['required', 'regex:/^[A-Z0-9-]{4,20}$/', Rule::unique('vouchers', 'code')->ignore($editing?->id)],
            'form.type'      => ['required', Rule::in(array_keys(Voucher::TYPES))],
            'form.value'     => ['required', 'integer', $range],
            'form.plan'      => ['nullable', Rule::in(array_keys(PlanLimits::paidPlans()))],
            'form.max_uses'  => ['nullable', 'integer', 'min:'.max(1, $used), 'max:100000'],
            'form.email'     => ['nullable', 'email', 'max:120'],
            'form.new_only'  => ['boolean'],
            'form.starts_at' => ['nullable', 'date', ...Limits::DATE],
            'form.ends_at'   => ['nullable', 'date', ...Limits::DATE, 'after_or_equal:form.starts_at'],
            'form.is_active' => ['boolean'],
            'form.note'      => ['nullable', 'string', 'max:160'],
        ], [
            'form.code.regex'      => 'Kode 4–20 karakter: huruf, angka, atau tanda hubung.',
            'form.code.unique'     => 'Kode ini sudah dipakai voucher lain.',
            'form.value.between'   => $rangeMessage,
            'form.starts_at.after' => Limits::DATE_MESSAGE, 'form.starts_at.before' => Limits::DATE_MESSAGE, 'form.ends_at.after' => Limits::DATE_MESSAGE, 'form.ends_at.before' => Limits::DATE_MESSAGE,
            'form.max_uses.min'    => $used ? "Kuota tidak boleh kurang dari pemakaian ($used)." : 'Kuota minimal 1.',
        ], [
            'form.code' => 'Kode', 'form.value' => 'Nilai', 'form.max_uses' => 'Kuota', 'form.email' => 'Email',
            'form.starts_at' => 'Tanggal mulai', 'form.ends_at' => 'Tanggal selesai', 'form.note' => 'Catatan',
        ])['form'];

        $data['plan'] = $data['plan'] ?: null;
        $data['email'] = mb_strtolower(trim((string) $data['email'])) ?: null;
        $data['note'] = trim((string) $data['note']) ?: null;
        $data['max_uses'] = filled($data['max_uses']) ? (int) $data['max_uses'] : null;
        $data['starts_at'] = $data['starts_at'] ? Carbon::parse($data['starts_at'])->startOfDay() : null;
        $data['ends_at'] = $data['ends_at'] ? Carbon::parse($data['ends_at'])->endOfDay() : null;

        $voucher = $editing ?? new Voucher;
        $before = $editing?->only(['code', 'type', 'value', 'plan', 'max_uses', 'email', 'new_only', 'is_active']);
        $voucher->fill($data)->save();

        AdminActivityLog::record($before ? 'voucher.update' : 'voucher.create', $voucher->code.' · '.$voucher->summary(),
            $before ? ['sebelum' => $before, 'sesudah' => $voucher->only(array_keys($before))] : null);
        $this->editingId = $voucher->id;
        $this->dispatch('toast', message: $before ? 'Voucher disimpan' : 'Voucher dibuat · salin kodenya untuk dibagikan');
        if ($before) {
            $this->showForm = false;
        }
    }

    public function toggle(int $id): void
    {
        $v = Voucher::findOrFail($id);
        $v->update(['is_active' => ! $v->is_active]);
        AdminActivityLog::record($v->is_active ? 'voucher.show' : 'voucher.hide', $v->code.' · '.$v->summary());
    }

    public function delete(int $id): void
    {
        $v = Voucher::findOrFail($id);
        abort_if($v->redemptions()->exists(), 422, 'Voucher yang sudah dipakai tidak bisa dihapus. Nonaktifkan saja.');

        AdminActivityLog::record('voucher.delete', $v->code.' · '.$v->summary());
        $v->delete();
        $this->showForm = false;
        $this->editingId = null;
        $this->dispatch('toast', message: 'Voucher dihapus');
    }

    public function with(): array
    {
        $paidPlans = PlanLimits::paidPlans();
        $all = Voucher::withCount('redemptions')->withSum('redemptions', 'discount')->latest()->get()
            ->each(fn ($v) => $v->setAttribute('st', $v->state($v->redemptions_count)));

        $term = mb_strtolower(trim($this->search));
        $vouchers = $all
            ->filter(fn ($v) => match ($this->filter) {
                'live'  => in_array($v->st, ['live', 'scheduled'], true),
                'done'  => in_array($v->st, ['off', 'ended', 'used_up'], true),
                default => true,
            })
            ->filter(fn ($v) => $term === '' || str_contains(mb_strtolower($v->code.' '.$v->note.' '.$v->email), $term))
            ->values();

        $paid = Payment::withoutGlobalScopes()->where('status', 'paid')->whereNotNull('voucher_id');
        $editing = $this->editingId ? $all->firstWhere('id', $this->editingId) : null;

        return [
            'vouchers'  => $vouchers,
            'counts'    => [
                'all'  => $all->count(),
                'live' => $all->whereIn('st', ['live', 'scheduled'])->count(),
                'done' => $all->whereIn('st', ['off', 'ended', 'used_up'])->count(),
            ],
            'stats'     => [
                'live'     => $all->where('st', 'live')->count(),
                'uses'     => (int) $all->sum('redemptions_count'),
                'owners'   => (clone $paid)->join('tenants', 'tenants.id', '=', 'payments.tenant_id')->distinct()->count('tenants.owner_user_id'),
                'discount' => (int) (clone $paid)->sum('discount'),
                'days'     => (int) (clone $paid)->whereIn('voucher_id', Voucher::where('type', 'free_days')->select('id'))->sum('days'),
            ],
            'paidPlans' => $paidPlans,
            'editing'   => $editing,
            'history'   => $editing ? Payment::withoutGlobalScopes()->with('tenant:id,name,owner_user_id', 'tenant.owner:id,email')
                ->where('voucher_id', $editing->id)->where('status', 'paid')->latest('paid_at')->limit(8)->get() : collect(),
        ];
    }
};
?>

@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.');
    $input = 'mt-1.5 block w-full h-11 rounded-2xl border-forest-900/10 bg-white text-[14px] focus:border-forest-700 focus:ring-4 focus:ring-zest/40';
    // Angka besar di "sobekan" tiket
    $stub = fn ($type, $value) => match ($type) {
        'percent' => [$value.'%', 'potongan'],
        'amount'  => [rtrim(rtrim(number_format($value / 1000, 1, ',', '.'), '0'), ',').'rb', 'potongan'],
        default   => [$value, 'hari gratis'],
    };
    $states = [
        'live'      => ['Aktif', 'bg-zest-soft text-forest-800'],
        'scheduled' => ['Terjadwal', 'bg-sky-50 text-sky-700'],
        'used_up'   => ['Kuota habis', 'bg-amber-50 text-amber-700'],
        'ended'     => ['Berakhir', 'bg-canvas text-forest-900/50'],
        'off'       => ['Nonaktif', 'bg-canvas text-forest-900/50'],
    ];
    $defaultPlan = array_key_first($paidPlans);
    $planName = fn ($key) => $paidPlans[$key ?: $defaultPlan]['name'] ?? 'Lengkap';
    $link = fn ($v) => \App\Support\Site::url('billing.checkout', ['plan' => $v->plan ?: $defaultPlan, 'voucher' => $v->code]);
    $message = fn ($v) => "Kode voucher Tosellba: *{$v->code}*\n{$v->summary()} Paket {$planName($v->plan)}"
        .($v->ends_at ? ', berlaku s.d. '.$v->ends_at->translatedFormat('j F Y') : '').".\n"
        ."Pakai di menu Lainnya > Paket Langganan > Punya kode voucher, atau buka:\n".$link($v);

    // Pratinjau form
    $fType = $form['type'] ?? 'percent';
    $fValue = max(0, (int) ($form['value'] ?? 0));
    $fPlan = ($form['plan'] ?? '') ?: $defaultPlan;
    $fPrice = $fPlan ? PlanLimits::price($fPlan) : 0;
    $fQuote = (new Voucher(['type' => $fType, 'value' => $fValue]))->quote($fPrice);
    $usedNow = (int) ($editing?->redemptions_count ?? 0);
@endphp

<div class="space-y-5" x-data="{
        copy(text, label) {
            const done = () => $store.toast.push(label + ' disalin', 'success');
            const fallback = () => { const a = document.createElement('textarea'); a.value = text; document.body.append(a); a.select(); document.execCommand('copy'); a.remove(); done(); };
            navigator.clipboard?.writeText ? navigator.clipboard.writeText(text).then(done, fallback) : fallback();
        }
     }">
    <x-admin.ui.page-header icon="ticket" title="Voucher" subtitle="Kode potongan harga atau gratis langganan untuk pemilik usaha. Satu kode hanya sekali per akun pemilik.">
        <button type="button" wire:click="open" class="tap h-10 pl-4 pr-1.5 rounded-lg bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-2">
            Voucher baru <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.4" /></span>
        </button>
    </x-admin.ui.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach([
            ['ticket', 'Voucher aktif', $stats['live'].' / '.$counts['all'], 'bisa dipakai sekarang'],
            ['users', 'Dipakai', $num($stats['uses']).'×', $stats['owners'] ? 'oleh '.$num($stats['owners']).' pemilik' : 'belum ada pemakaian'],
            ['percent', 'Potongan diberikan', $rp($stats['discount']), 'dari pembayaran lunas'],
            ['gift', 'Hari gratis', $num($stats['days']).' hari', 'dari voucher gratis langganan'],
        ] as [$icon, $label, $value, $hint])
            <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <span class="w-9 h-9 rounded-xl bg-canvas text-forest-900/70 flex items-center justify-center"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                <div class="mt-4 text-[24px] font-extrabold tracking-tight leading-none">{{ $value }}</div>
                <div class="mt-1 text-[13px] font-semibold">{{ $label }}</div>
                <div class="text-[12px] text-forest-900/45">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center gap-2">
        <div class="flex gap-1.5">
            @foreach(['all' => 'Semua', 'live' => 'Berjalan', 'done' => 'Selesai'] as $key => $label)
                <button type="button" wire:click="$set('filter', '{{ $key }}')"
                        class="h-9 px-3.5 rounded-lg text-[13px] font-semibold inline-flex items-center gap-1.5 transition {{ $filter === $key ? 'bg-forest-900 text-white' : 'bg-white border border-forest-900/5 text-forest-900/60 hover:text-forest-900' }}">
                    {{ $label }} <span class="text-[11px] {{ $filter === $key ? 'text-zest' : 'text-forest-900/35' }}">{{ $counts[$key] }}</span>
                </button>
            @endforeach
        </div>
        <div class="relative sm:ml-auto sm:w-72">
            <x-icon name="search" class="w-4 h-4 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input aria-label="Cari voucher" type="search" wire:model.live.debounce.300ms="search" placeholder="Cari kode, catatan, email…"
                   class="w-full h-10 pl-10 pr-4 rounded-full border-0 bg-white text-[13px] focus:ring-2 focus:ring-zest">
        </div>
    </div>

    {{-- Daftar voucher --}}
    <div class="grid lg:grid-cols-2 gap-3">
        @forelse($vouchers as $v)
            @php [$big, $small] = $stub($v->type, $v->value); [$stLabel, $stClass] = $states[$v->st]; $dim = in_array($v->st, ['off', 'ended', 'used_up'], true); @endphp
            <div wire:key="v-{{ $v->id }}" class="group relative flex rounded-2xl bg-white border border-forest-900/5 overflow-hidden transition hover:border-forest-900/15">
                {{-- Sobekan tiket --}}
                <button type="button" wire:click="open({{ $v->id }})"
                        class="relative w-[92px] shrink-0 flex flex-col items-center justify-center text-center {{ $dim ? 'bg-forest-900/70' : 'bg-forest-900' }} text-white px-2">
                    <span class="text-[24px] font-extrabold tracking-tight leading-none {{ $dim ? 'text-white/70' : 'text-zest' }}">{{ $big }}</span>
                    <span class="mt-1 text-[10.5px] font-semibold text-white/55 leading-tight">{{ $small }}</span>
                    <span class="absolute -right-2 -top-2 w-4 h-4 rounded-full bg-canvas"></span>
                    <span class="absolute -right-2 -bottom-2 w-4 h-4 rounded-full bg-canvas"></span>
                </button>
                <div class="min-w-0 flex-1 border-l-2 border-dashed border-forest-900/10 p-4">
                    <div class="flex items-start gap-2">
                        <button type="button" wire:click="open({{ $v->id }})" class="min-w-0 flex-1 text-left">
                            <span class="block font-mono font-bold text-[15px] tracking-wide truncate {{ $dim ? 'text-forest-900/55' : '' }}">{{ $v->code }}</span>
                            <span class="block text-[12.5px] text-forest-900/55 truncate">{{ $v->summary() }} · Paket {{ $planName($v->plan) }}{{ $v->note ? ' · '.$v->note : '' }}</span>
                        </button>
                        <button type="button" @click="copy(@js($v->code), 'Kode')" title="Salin kode" aria-label="Salin kode {{ $v->code }}"
                                class="w-8 h-8 shrink-0 rounded-full bg-canvas text-forest-900/55 hover:text-forest-900 flex items-center justify-center"><x-icon name="copy" class="w-3.5 h-3.5" /></button>
                        <button type="button" wire:click="toggle({{ $v->id }})" title="{{ $v->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                class="tap shrink-0 h-8 px-3 rounded-lg text-[12px] font-semibold {{ $stClass }}">{{ $stLabel }}</button>
                    </div>

                    <div class="mt-2.5 flex flex-wrap gap-1">
                        @if($v->email)<span class="px-2 py-0.5 rounded-lg bg-canvas text-[11px] text-forest-900/60 truncate max-w-[200px]">Khusus {{ $v->email }}</span>@endif
                        @if($v->new_only)<span class="px-2 py-0.5 rounded-lg bg-canvas text-[11px] text-forest-900/60">Belum pernah berlangganan</span>@endif
                        @if($v->starts_at?->isFuture())<span class="px-2 py-0.5 rounded-lg bg-sky-50 text-[11px] text-sky-700">Mulai {{ $v->starts_at->translatedFormat('j M') }}</span>@endif
                        @if($v->ends_at)<span class="px-2 py-0.5 rounded-lg text-[11px] {{ $v->ends_at->isPast() ? 'bg-rose-50 text-rose-600' : 'bg-canvas text-forest-900/60' }}">s.d. {{ $v->ends_at->translatedFormat('j M Y') }}</span>@endif
                    </div>

                    <div class="mt-3 flex items-center gap-3">
                        @php $pct = $v->max_uses ? min(100, (int) round($v->redemptions_count / $v->max_uses * 100)) : null; @endphp
                        <div class="flex-1 h-1.5 rounded-full bg-canvas overflow-hidden">
                            <div class="h-full rounded-full {{ $pct !== null && $pct >= 90 ? 'bg-amber-400' : 'bg-forest-700' }}" style="width: {{ $pct === null ? ($v->redemptions_count ? 100 : 0) : max($v->redemptions_count ? 4 : 0, $pct) }}%; {{ $pct === null ? 'opacity:.25' : '' }}"></div>
                        </div>
                        <span class="shrink-0 text-[12px] font-semibold tabular-nums">{{ $num($v->redemptions_count) }}<span class="font-normal text-forest-900/45"> / {{ $v->max_uses ? $num($v->max_uses) : '∞' }} dipakai</span></span>
                    </div>
                </div>
            </div>
        @empty
            <div class="lg:col-span-2 rounded-2xl bg-white border border-forest-900/5 p-10 text-center">
                <span class="mx-auto w-12 h-12 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="ticket" class="w-6 h-6" /></span>
                <div class="mt-3 font-semibold">{{ $counts['all'] ? 'Tidak ada voucher yang cocok' : 'Belum ada voucher' }}</div>
                <p class="mt-1 text-[13px] text-forest-900/50 max-w-sm mx-auto">
                    {{ $counts['all'] ? 'Coba kata kunci atau filter lain.' : 'Buat kode potongan untuk promo, hadiah pelanggan setia, atau ganti rugi saat layanan terganggu.' }}
                </p>
            </div>
        @endforelse
    </div>

    {{-- Form --}}
    <div x-show="$wire.showForm" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 p-0 sm:p-4">
        <form novalidate wire:submit="save" @click.outside="$wire.showForm = false"
              class="w-full sm:max-w-3xl max-h-[92vh] overflow-y-auto bg-canvas rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 sm:p-6">
            <div class="flex items-center justify-between">
                <div class="text-[18px] font-bold">{{ $editingId ? 'Ubah voucher' : 'Voucher baru' }}</div>
                <button type="button" wire:click="$set('showForm', false)" class="w-9 h-9 rounded-lg bg-white flex items-center justify-center" aria-label="Tutup"><x-icon name="x" class="w-4 h-4" /></button>
            </div>

            <div class="mt-4 grid md:grid-cols-[minmax(0,1fr)_280px] gap-5">
                <div class="space-y-3.5">
                    <div>
                        <label for="v-code" class="text-[13px] font-semibold">Kode<x-ui.req /></label>
                        <div class="mt-1.5 flex gap-2">
                            <input id="v-code" type="text" wire:model.live.debounce.400ms="form.code" maxlength="20" autocomplete="off" spellcheck="false" @disabled($usedNow)
                                   class="min-w-0 flex-1 h-11 rounded-2xl border-forest-900/10 bg-white px-4 font-mono font-bold uppercase tracking-wider text-[15px] focus:border-forest-700 focus:ring-4 focus:ring-zest/40 disabled:bg-canvas disabled:text-forest-900/60">
                            @unless($usedNow)
                                <button type="button" wire:click="shuffle" class="tap shrink-0 h-11 px-4 rounded-2xl bg-white border border-forest-900/10 text-[13px] font-semibold inline-flex items-center gap-1.5">
                                    <x-icon name="refresh" class="w-4 h-4" /> Acak
                                </button>
                            @endunless
                        </div>
                        @error('form.code')<span data-error="form.code" class="text-rose-600 text-xs">{{ $message }}</span>@enderror
                    </div>

                    <div>
                        <span class="text-[13px] font-semibold">Jenis<x-ui.req /></span>
                        <div class="mt-1.5 grid grid-cols-3 gap-2">
                            @foreach(['percent' => ['percent', 'Potongan %'], 'amount' => ['wallet', 'Potongan Rp'], 'free_days' => ['gift', 'Gratis hari']] as $key => [$icon, $label])
                                <label class="{{ $usedNow ? 'cursor-not-allowed' : 'cursor-pointer' }}">
                                    <input type="radio" wire:model.live="form.type" value="{{ $key }}" class="peer sr-only" @disabled($usedNow)>
                                    <span class="h-full flex flex-col items-center gap-1.5 rounded-2xl border bg-white border-forest-900/10 px-2 py-3 text-center text-[12.5px] font-semibold text-forest-900/60 transition
                                                 peer-checked:bg-forest-900 peer-checked:border-forest-900 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50 peer-disabled:opacity-70">
                                        <x-icon :name="$icon" class="w-5 h-5" /> {{ $label }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @if($usedNow)<p class="mt-1.5 text-[12px] text-forest-900/50">Sudah dipakai {{ $usedNow }}×, kode & jenis dikunci.</p>@endif
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block"><span class="text-[13px] font-semibold">{{ ['percent' => 'Potongan (%)', 'amount' => 'Potongan (Rp)', 'free_days' => 'Lama gratis (hari)'][$fType] ?? 'Nilai' }}<x-ui.req /></span>
                            <input type="number" min="1" wire:model.live.debounce.300ms="form.value" class="{{ $input }}">
                            @error('form.value')<span data-error="form.value" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="text-[13px] font-semibold">Kuota pemakaian <span class="font-normal text-forest-900/40">(opsional)</span></span>
                            <input type="number" min="1" wire:model.live.debounce.300ms="form.max_uses" placeholder="Tanpa batas" class="{{ $input }}">
                            @error('form.max_uses')<span data-error="form.max_uses" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                    </div>

                    @if(count($paidPlans) > 1)
                        <label class="block"><span class="text-[13px] font-semibold">Paket</span>
                            <x-ui.select wire:model.live="form.plan" :options="['' => 'Semua paket berbayar'] + collect($paidPlans)->map(fn ($p) => 'Paket '.$p['name'])->all()" wrapper="mt-1" /></label>
                    @endif

                    <label class="block"><span class="text-[13px] font-semibold">Khusus email pemilik <span class="font-normal text-forest-900/40">(opsional)</span></span>
                        <input type="email" wire:model.live.debounce.400ms="form.email" maxlength="120" placeholder="Kosongkan agar bisa dipakai siapa saja" class="{{ $input }}">
                        @error('form.email')<span data-error="form.email" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block"><span class="text-[13px] font-semibold">Mulai</span>
                            <x-ui.date wire:model.live="form.starts_at" placeholder="Langsung berlaku" :clearable="true" wrapper="mt-1" />
                            @error('form.starts_at')<span data-error="form.starts_at" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="text-[13px] font-semibold">Berakhir</span>
                            <x-ui.date wire:model.live="form.ends_at" placeholder="Tanpa batas" :clearable="true" wrapper="mt-1" />
                            @error('form.ends_at')<span data-error="form.ends_at" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                    </div>

                    <label class="block"><span class="text-[13px] font-semibold">Catatan internal <span class="font-normal text-forest-900/40">(tidak terlihat pemilik)</span></span>
                        <input type="text" wire:model="form.note" maxlength="160" placeholder="Promo Ramadan, ganti rugi gangguan 2 Nov, …" class="{{ $input }}">
                        @error('form.note')<span data-error="form.note" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>

                    <div class="flex flex-col gap-2 pt-1">
                        <label class="flex items-center gap-2 text-[13px] font-medium"><input type="checkbox" wire:model.live="form.new_only" class="rounded border-forest-900/20 text-forest-900 focus:ring-zest"> Hanya untuk pemilik yang belum pernah berlangganan</label>
                        <label class="flex items-center gap-2 text-[13px] font-medium"><input type="checkbox" wire:model.live="form.is_active" class="rounded border-forest-900/20 text-forest-900 focus:ring-zest"> Aktif</label>
                    </div>
                </div>

                {{-- Pratinjau tiket + syarat --}}
                <div class="space-y-3">
                    <span class="text-[13px] font-semibold">Pratinjau</span>
                    @php [$pBig, $pSmall] = $stub($fType, $fValue); @endphp
                    <div class="relative mt-1.5 rounded-2xl bg-forest-900 text-white p-4 overflow-hidden">
                        <div class="relative flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-white/45">
                            <span>Voucher Tosellba</span>
                            <span class="normal-case tracking-normal text-[11px] font-semibold text-white/60">Paket {{ $planName($form['plan'] ?? null) }}</span>
                        </div>
                        <div class="relative mt-2 flex items-baseline gap-2">
                            <span class="text-[34px] font-extrabold tracking-tight text-zest leading-none">{{ $pBig }}</span>
                            <span class="text-[12px] text-white/60">{{ $pSmall }}</span>
                        </div>
                        <div class="relative my-3.5 border-t-2 border-dashed border-white/15">
                            <span class="absolute -left-6 -top-2 w-4 h-4 rounded-full bg-canvas"></span>
                            <span class="absolute -right-6 -top-2 w-4 h-4 rounded-full bg-canvas"></span>
                        </div>
                        <div class="relative flex items-center justify-between gap-2">
                            <span class="font-mono font-bold tracking-wider text-[15px] truncate">{{ ($form['code'] ?? '') ?: 'KODE' }}</span>
                            @if($editing)
                                <button type="button" @click="copy(@js($editing->code), 'Kode')" class="shrink-0 h-7 px-2.5 rounded-lg bg-white/10 hover:bg-white/15 text-[11px] font-semibold inline-flex items-center gap-1"><x-icon name="copy" class="w-3 h-3" /> Salin</button>
                            @endif
                        </div>
                    </div>

                    <div class="rounded-2xl bg-white border border-forest-900/5 p-3.5 text-[12.5px]">
                        @if($fType === 'free_days')
                            <div class="font-semibold">Paket {{ $planName($form['plan'] ?? null) }} aktif {{ $fValue }} hari tanpa bayar</div>
                        @else
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-forest-900/55">Harga sekarang</span><span class="line-through text-forest-900/45">{{ $rp($fPrice) }}</span>
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-2">
                                <span class="text-forest-900/55">Bayar dengan voucher</span><span class="font-bold">{{ $rp($fQuote['amount']) }}</span>
                            </div>
                            @if($fQuote['amount'] === 0 && $fPrice > 0)<div class="mt-1 text-[11.5px] text-forest-700">Tagihan Rp 0: paket langsung aktif 30 hari tanpa bayar.</div>@endif
                        @endif
                        <ul class="mt-2.5 pt-2.5 border-t border-forest-900/5 space-y-1 text-forest-900/60">
                            <li>· Sekali per akun pemilik (semua outletnya)</li>
                            <li>· {{ filled($form['max_uses'] ?? null) ? 'Kuota '.$num($form['max_uses']).' pemakaian' : 'Tanpa batas kuota' }}</li>
                            @if($form['email'] ?? '')<li class="truncate">· Hanya untuk {{ $form['email'] }}</li>@endif
                            @if($form['new_only'] ?? false)<li>· Hanya yang belum pernah berlangganan</li>@endif
                            @if($form['ends_at'] ?? null)<li>· Berlaku s.d. {{ Carbon::parse($form['ends_at'])->translatedFormat('j M Y') }}</li>@endif
                        </ul>
                    </div>

                    @if($editing)
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" @click="copy(@js($link($editing)), 'Link')" class="tap h-10 rounded-2xl bg-white border border-forest-900/10 text-[12.5px] font-semibold inline-flex items-center justify-center gap-1.5"><x-icon name="link" class="w-4 h-4" /> Salin link</button>
                            <button type="button" @click="copy(@js($message($editing)), 'Pesan')" class="tap h-10 rounded-2xl bg-white border border-forest-900/10 text-[12.5px] font-semibold inline-flex items-center justify-center gap-1.5"><x-icon name="message" class="w-4 h-4" /> Salin pesan</button>
                        </div>

                        <div class="rounded-2xl bg-white border border-forest-900/5 p-3.5">
                            <div class="text-[12px] font-semibold text-forest-900/55">Dipakai oleh</div>
                            <ul class="mt-2 space-y-2">
                                @forelse($history as $p)
                                    <li class="flex items-center justify-between gap-2 text-[12.5px]">
                                        <a href="{{ route('admin.tenant.detail', $p->tenant_id) }}" wire:navigate class="min-w-0">
                                            <span class="block font-semibold truncate hover:underline">{{ $p->tenant?->name ?? 'Toko #'.$p->tenant_id }}</span>
                                            <span class="block text-[11px] text-forest-900/45 truncate">{{ $p->tenant?->owner?->email }} · {{ $p->paid_at?->translatedFormat('j M Y') }}</span>
                                        </a>
                                        <span class="shrink-0 font-semibold">{{ $p->discount ? '−'.$rp($p->discount) : $p->days.' hari' }}</span>
                                    </li>
                                @empty
                                    <li class="text-[12.5px] text-forest-900/45">Belum dipakai.</li>
                                @endforelse
                            </ul>
                        </div>
                    @endif
                </div>
            </div>

            <div class="mt-6 flex gap-2">
                @if($editingId && ! $usedNow)
                    <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="Hapus voucher {{ $form['code'] ?? '' }}?" class="tap h-11 px-4 rounded-lg border border-rose-200 text-rose-600 text-[13px] font-semibold">Hapus</button>
                @endif
                <button type="button" wire:click="$set('showForm', false)" class="tap ml-auto h-11 px-5 rounded-lg bg-white text-[13px] font-semibold">{{ $editingId ? 'Tutup' : 'Batal' }}</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="save" class="tap h-11 px-6 rounded-lg bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">{{ $editingId ? 'Simpan' : 'Buat voucher' }}</button>
            </div>
        </form>
    </div>
</div>

{{-- Form ubah paket (admin.plans). Variabel: $plans, $features, $tenantsPer, $form, $errors --}}
@php
    $input = 'w-full h-10 px-3.5 rounded-xl border border-forest-900/10 bg-white text-[13px] focus:border-forest-700 focus:ring-zest/50';
@endphp

<div class="rounded-2xl bg-amber-50 border border-amber-200/70 px-5 py-4 text-[13px] text-amber-900 flex gap-3">
    <x-icon name="alert" class="w-5 h-5 shrink-0 mt-0.5" />
    <div>
        Perubahan langsung berlaku untuk <b>semua toko</b> di paket tersebut. Menurunkan batas tidak menghapus data yang sudah ada —
        toko yang melebihi batas hanya tidak bisa menambah akun/barang baru. Mematikan fitur langsung menutup fitur itu.
    </div>
</div>

<div class="rounded-2xl bg-white border border-forest-900/5 p-5 flex flex-wrap items-center justify-between gap-3">
    <div>
        <div class="font-semibold">Lama trial toko baru<x-ui.req /></div>
        <div class="text-[12px] text-forest-900/50">Berlaku untuk toko yang mendaftar setelah disimpan.</div>
    </div>
    <div>
        <div class="flex items-center gap-2">
            <input aria-label="Lama masa coba (hari)" type="number" min="1" max="90" wire:model="form.trial_days" class="{{ $input }} w-24 text-right">
            <span class="text-[13px] text-forest-900/60">hari</span>
        </div>
        @error('form.trial_days')<div data-error="form.trial_days" class="mt-1 text-[12px] text-rose-600">{{ $message }}</div>@enderror
    </div>
</div>

<div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
    @foreach($plans as $key => $plan)
        <div class="rounded-2xl bg-white border border-forest-900/5 p-5 space-y-4" wire:key="plan-form-{{ $key }}">
            <div class="flex items-center justify-between">
                <span class="text-[12px] font-semibold uppercase tracking-wide text-forest-900/40">{{ $key === 'trial' ? 'Paket awal' : ($key === \App\Support\PlanLimits::FREE ? 'Setelah trial' : 'Paket berbayar') }} · {{ $key }}</span>
                <span class="text-[12px] text-forest-900/50">{{ $tenantsPer[$key] ?? 0 }} toko</span>
            </div>

            <label class="block">
                <span class="text-[12px] font-semibold text-forest-900/70">Nama paket<x-ui.req /></span>
                <input type="text" maxlength="40" wire:model="form.plans.{{ $key }}.name" class="{{ $input }} mt-1">
                @error("form.plans.$key.name")<span data-error="{{ "form.plans.$key.name" }}" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="text-[12px] font-semibold text-forest-900/70">Deskripsi singkat</span>
                <input type="text" maxlength="160" wire:model="form.plans.{{ $key }}.desc" class="{{ $input }} mt-1">
                @error("form.plans.$key.desc")<span data-error="{{ "form.plans.$key.desc" }}" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror
            </label>

            @if($key === 'lengkap')
                <div>
                    <div class="text-[12px] font-semibold text-forest-900/70">Harga per outlet / bulan</div>
                    <div class="mt-2 grid grid-cols-2 gap-2">
                        @foreach([
                            ['normal', 'Harga normal', 'number', '50000'],
                            ['price', 'Harga promo', 'number', 'kosong = tanpa promo'],
                            ['until', 'Promo sampai', 'date', ''],
                            ['label', 'Label promo', 'text', 'Harga perkenalan'],
                        ] as [$pk, $pl, $type, $ph])
                            <label class="block">
                                <span class="text-[11px] text-forest-900/50">{{ $pl }}@if($pk === 'normal')<x-ui.req />@endif</span>
                                <input type="{{ $type }}" @if($type === 'number') min="0" @endif @if($pk === 'label') maxlength="40" @endif
                                       wire:model="form.promo.{{ $pk }}" placeholder="{{ $ph }}" class="{{ $input }} mt-0.5">
                                @error("form.promo.$pk")<span data-error="{{ "form.promo.$pk" }}" class="mt-1 block text-[12px] text-rose-600">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                    <p class="mt-1.5 text-[11px] text-forest-900/45">Berlaku untuk checkout berikutnya; tagihan yang sudah dibuat tidak berubah. Harga coret wajib punya tanggal berakhir.</p>
                </div>
            @endif

            <div>
                <div class="text-[12px] font-semibold text-forest-900/70">Batas</div>
                <div class="mt-2 space-y-2">
                    @foreach(\App\Support\PlanLimits::LIMITS as $lk => $ll)
                        <div x-data="{ unlimited: $wire.entangle('form.plans.{{ $key }}.limits.{{ $lk }}.unlimited') }" class="rounded-xl bg-canvas/70 px-3 py-2.5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-[13px]">{{ $ll }}</span>
                                <div class="flex items-center gap-3">
                                    <input aria-label="Batas {{ $ll }}" type="number" min="0" max="100000" x-show="! unlimited" x-cloak
                                           wire:model="form.plans.{{ $key }}.limits.{{ $lk }}.value"
                                           class="w-24 h-9 px-3 rounded-lg border border-forest-900/10 bg-white text-[13px] text-right focus:border-forest-700 focus:ring-zest/50">
                                    <label class="flex items-center gap-1.5 text-[12px] text-forest-900/70 cursor-pointer select-none">
                                        <input type="checkbox" x-model="unlimited" class="w-4 h-4 rounded border-forest-900/20 text-forest-900 focus:ring-zest">
                                        Tanpa batas
                                    </label>
                                </div>
                            </div>
                            @error("form.plans.$key.limits.$lk.value")<div data-error="{{ "form.plans.$key.limits.$lk.value" }}" class="mt-1 text-[12px] text-rose-600">{{ $message }}</div>@enderror
                        </div>
                    @endforeach
                </div>
            </div>

            <div>
                <div class="text-[12px] font-semibold text-forest-900/70">Fitur</div>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    @foreach($features as $fk => $fl)
                        <label class="flex items-center gap-2 rounded-xl bg-canvas/70 px-3 py-2.5 text-[13px] cursor-pointer select-none">
                            <input type="checkbox" wire:model="form.plans.{{ $key }}.features.{{ $fk }}" class="w-4 h-4 rounded border-forest-900/20 text-forest-900 focus:ring-zest">
                            {{ $fl }}
                        </label>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
</div>

<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    /** rail (ikon toko di rail kiri desktop) | sidebar (daftar di drawer HP) | panel (panel Akun mode kasir) | header (dropdown) */
    public string $variant = 'header';

    public function switchTo(int $tenantId): void
    {
        /** @var User $user */
        $user = Auth::user();

        // Pastikan user benar-benar punya akses ke tenant target
        $target = $user->tenants()->where('tenants.id', $tenantId)->first();
        if (! $target) {
            $this->dispatch('toast', message: 'Akses toko ditolak', type: 'warning');
            return;
        }

        if (TenantContext::id() === $tenantId) {
            return;
        }

        $user->forceFill(['current_tenant_id' => $tenantId])->save();

        // Kasir langsung ke halaman jual toko tujuan
        $this->redirectRoute($target->pivot?->role === 'kasir' ? \App\Support\CashierMode::sellRoute($target) : 'dashboard', navigate: true);
    }

    public function with(): array
    {
        /** @var User|null $user */
        $user = Auth::user();
        $current = TenantContext::current();

        $tenants = collect();
        if ($user) {
            $tenants = $user->tenants()->get();
        }

        return [
            'tenants' => $tenants,
            'current' => $current,
        ];
    }
};
?>

<div>
    @if($variant === 'rail')
        {{-- Dikelompokkan per usaha: ikon pusat, cabangnya lebih kecil di bawahnya --}}
        <div class="flex flex-col items-center gap-3">
            @foreach($tenants->sortBy(fn ($t) => [$t->rootId(), $t->parent_id ? 1 : 0, $t->id])->groupBy(fn ($t) => $t->rootId()) as $group)
                <ul class="relative flex flex-col items-center gap-1.5">
                    @if($group->count() > 1)<span class="absolute top-6 bottom-4 left-1/2 w-px bg-forest-900/10"></span>@endif
                    @foreach($group as $t)
                        @php
                            $active = $current && $current->id === $t->id;
                            $branch = $t->isBranch();
                            $role = ['owner' => 'Owner', 'admin' => 'Admin Toko', 'kasir' => 'Kasir'][$t->pivot?->role] ?? '';
                            $fnb = \App\Support\BusinessType::isFnb($t);
                        @endphp
                        <li class="relative">
                            @if($active)<span class="absolute -left-[14px] top-2 bottom-2 w-1 rounded-full bg-forest-900"></span>@endif
                            <button wire:click="switchTo({{ $t->id }})" type="button" @disabled($active) aria-label="{{ $t->name }}"
                                    title="{{ $t->name }} · {{ $fnb ? 'Warung' : 'Toko' }} · {{ $branch ? 'Cabang' : 'Pusat' }} · {{ $role }} · {{ $active ? 'sedang dibuka' : 'klik untuk pindah' }}"
                                    class="relative {{ $branch ? 'w-8 h-8 rounded-lg text-[11px]' : 'w-10 h-10 rounded-xl text-[13px]' }} flex items-center justify-center font-extrabold transition
                                           {{ $active ? 'bg-forest-900 text-zest shadow-lg shadow-forest-900/20 cursor-default' : 'bg-white ring-1 ring-forest-900/10 text-forest-900/60 hover:bg-zest-soft hover:text-forest-900' }}">
                                {{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}
                                {{-- Jenis usaha: sendok-garpu = warung, toko = toko/retail --}}
                                <span class="absolute -bottom-1 -right-1 {{ $branch ? 'w-4 h-4' : 'w-[18px] h-[18px]' }} rounded-full ring-2 ring-white flex items-center justify-center
                                             {{ $fnb ? 'bg-amber-400 text-forest-900' : 'bg-zest text-forest-900' }}" aria-hidden="true">
                                    <x-icon :name="$fnb ? 'utensils' : 'store'" class="{{ $branch ? 'w-2.5 h-2.5' : 'w-[11px] h-[11px]' }}" stroke="2.4" />
                                </span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    @elseif($variant === 'panel')
        @if($tenants->count() > 1)
            <div class="mx-1 mb-1">
                <div class="px-2 pt-1 pb-1.5 text-[11px] font-semibold text-forest-900/45">Pindah toko</div>
                <ul class="space-y-0.5 max-h-56 overflow-y-auto">
                    @foreach($tenants as $t)
                        @php $active = $current && $current->id === $t->id; $fnb = \App\Support\BusinessType::isFnb($t); @endphp
                        <li>
                            <button wire:click="switchTo({{ $t->id }})" type="button" @disabled($active)
                                    class="w-full flex items-center gap-2.5 px-2 h-11 rounded-xl text-left transition {{ $active ? 'bg-canvas cursor-default' : 'hover:bg-canvas' }}">
                                <span class="relative w-8 h-8 shrink-0 rounded-lg flex items-center justify-center text-[12px] font-bold {{ $active ? 'bg-forest-900 text-zest' : 'bg-canvas text-forest-900/60' }}">
                                    {{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-[13px] font-semibold">{{ $t->name }}</span>
                                    <span class="block truncate text-[11px] text-forest-900/45">{{ $fnb ? 'Warung' : 'Toko' }}</span>
                                </span>
                                @if($active)
                                    <span class="text-[11px] font-semibold text-forest-700">Aktif</span>
                                @else
                                    <span wire:loading wire:target="switchTo({{ $t->id }})" class="text-[11px] text-forest-900/45">Pindah…</span>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    @elseif($variant === 'sidebar')
        <ul class="relative ml-3 pl-3 border-l border-white/10 space-y-1">
            @foreach($tenants as $t)
                @php $active = $current && $current->id === $t->id; $fnb = \App\Support\BusinessType::isFnb($t); @endphp
                <li class="relative">
                    <span class="absolute -left-3 top-1/2 w-3 border-t border-white/10"></span>
                    <button wire:click="switchTo({{ $t->id }})" type="button" @disabled($active)
                            class="group w-full flex items-center gap-3 pl-2 pr-3 h-12 rounded-2xl text-left transition
                                   {{ $active ? 'bg-white/10 text-white cursor-default' : 'text-white/60 hover:text-white hover:bg-white/5' }}">
                        <span class="w-8 h-8 shrink-0 rounded-xl flex items-center justify-center text-[12px] font-bold
                                     {{ $active ? 'bg-zest text-forest-900' : 'bg-white/10 text-white/70 group-hover:text-white' }}">{{ mb_strtoupper(mb_substr($t->name, 0, 1)) }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block truncate text-[13px] font-semibold">{{ $t->name }}</span>
                            <span class="block truncate text-[11px] {{ $active ? 'text-white/50' : 'text-white/35' }}">{{ $fnb ? 'Warung' : 'Toko' }} · {{ ['owner' => 'Owner', 'admin' => 'Admin Toko', 'kasir' => 'Kasir'][$t->pivot?->role] ?? '' }}</span>
                        </span>
                        @if($active)
                            <span class="text-[10px] font-semibold text-zest">Aktif</span>
                        @else
                            <x-icon name="chevron-right" class="w-4 h-4 opacity-0 group-hover:opacity-100 transition" />
                        @endif
                    </button>
                </li>
            @endforeach
        </ul>
    @elseif($tenants->count() > 1)
        <div x-data="{open:false}" @click.outside="open = false" class="relative">
            <button @click="open = !open" type="button"
                    class="flex items-center gap-1.5 px-2 py-1 rounded-md hover:bg-surface-soft transition-colors">
                <div class="text-left min-w-0">
                    <div class="text-[15px] font-semibold truncate">{{ $current?->name ?? 'Toko' }}</div>
                    <div class="text-[10px] text-muted -mt-0.5">Ketuk untuk ganti toko</div>
                </div>
                <svg :class="open ? 'rotate-180' : ''" class="w-4 h-4 text-muted transition" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>

            <div x-show="open" x-cloak
                 x-transition:enter="transition ease-out duration-[180ms]"
                 x-transition:enter-start="opacity-0 -translate-y-1"
                 x-transition:enter-end="opacity-100 translate-y-0"
                 class="absolute left-0 top-full mt-1 z-40 w-64 rounded-lg bg-surface border border-line shadow-soft overflow-hidden">
                <div class="px-3 py-2 border-b border-line text-[11px] text-muted font-medium">Toko Saya</div>
                <ul class="max-h-72 overflow-y-auto">
                    @foreach($tenants as $t)
                        @php $active = $current && $current->id === $t->id; @endphp
                        <li>
                            <button wire:click="switchTo({{ $t->id }})" type="button"
                                    class="tap w-full text-left px-3 py-2.5 flex items-center justify-between gap-2 hover:bg-surface-soft {{ $active ? 'bg-primary/5' : '' }}">
                                <div class="min-w-0">
                                    <div class="font-medium truncate text-sm">{{ $t->name }}</div>
                                    <div class="text-[11px] text-muted truncate">{{ ucfirst($t->pivot?->role ?? '') }}</div>
                                </div>
                                @if($active)
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" class="w-4 h-4 text-primary shrink-0"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                @endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    @else
        {{-- Hanya 1 toko: tampilan biasa --}}
        <div class="min-w-0">
            <div class="text-[15px] font-semibold truncate">{{ $current?->name ?? 'Toko Saya' }}</div>
            <div class="text-[11px] text-muted -mt-0.5">{{ ucfirst(TenantContext::role() ?? '') }}</div>
        </div>
    @endif
</div>

<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    /** rail (ikon toko di rail kiri desktop) | sidebar (daftar di drawer HP) | panel (panel Akun mode kasir) */
    public string $variant = 'sidebar';

    public function switchTo(int $tenantId): void
    {
        $route = Auth::user()->openTenant($tenantId);
        if (! $route) {
            $this->dispatch('toast', message: 'Akses toko ditolak', type: 'warning');
            return;
        }
        if (TenantContext::id() !== $tenantId) {
            $this->redirectRoute($route, navigate: true);
        }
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
                            $role = \App\Models\TenantUser::ROLE_LABELS[$t->pivot?->role] ?? '';
                            $fnb = \App\Support\BusinessType::isFnb($t);
                        @endphp
                        <li class="relative">
                            @if($active)<span class="absolute -left-[14px] top-2 bottom-2 w-1 rounded-full bg-forest-900"></span>@endif
                            <button wire:click="switchTo({{ $t->id }})" type="button" @disabled($active) aria-label="{{ $t->name }}"
                                    title="{{ $t->name }} · {{ $fnb ? 'Warung' : 'Toko' }} · {{ $branch ? 'Cabang' : 'Pusat' }} · {{ $role }} · {{ $active ? 'sedang dibuka' : 'klik untuk pindah' }}"
                                    class="relative {{ $branch ? 'w-8 h-8 rounded-lg text-[11px]' : 'w-10 h-10 rounded-xl text-[13px]' }} flex items-center justify-center font-extrabold transition
                                           {{ $active ? 'bg-forest-900 text-zest cursor-default' : 'bg-white ring-1 ring-forest-900/10 text-forest-900/60 hover:bg-zest-soft hover:text-forest-900' }}">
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
                            <span class="block truncate text-[11px] {{ $active ? 'text-white/50' : 'text-white/35' }}">{{ $fnb ? 'Warung' : 'Toko' }} · {{ \App\Models\TenantUser::ROLE_LABELS[$t->pivot?->role] ?? '' }}</span>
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
    @endif
</div>

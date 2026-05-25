<?php

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component
{
    public function switchTo(int $tenantId): void
    {
        /** @var User $user */
        $user = Auth::user();

        // Pastikan user benar-benar punya akses ke tenant target
        $hasAccess = $user->tenants()->where('tenants.id', $tenantId)->exists();
        if (! $hasAccess) {
            $this->dispatch('toast', message: 'Akses toko ditolak', type: 'warning');
            return;
        }

        $user->forceFill(['current_tenant_id' => $tenantId])->save();
        $this->redirectRoute('dashboard', navigate: true);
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
    @if($tenants->count() > 1)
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

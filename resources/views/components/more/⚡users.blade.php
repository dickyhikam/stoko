<?php

use App\Models\TenantUser;
use App\Models\User;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new
#[Layout('components.layouts.app')]
#[Title('Kasir & Admin')]
class extends Component
{
    public bool $showAdd = false;
    public string $name = '';
    public string $email = '';
    public string $password = '';
    public string $role = 'kasir';

    public function add(): void
    {
        $data = $this->validate([
            'name'     => ['required', 'string', 'min:2'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'min:6'],
            'role'     => ['required', 'in:admin,kasir'],
        ], [], [
            'name' => 'Nama',
            'email' => 'Email',
            'password' => 'Kata sandi',
            'role' => 'Peran',
        ]);

        // Plan limit check
        $tenant = TenantContext::current();
        $currentCount = TenantUser::where('tenant_id', $tenant->id)
            ->where('role', $data['role'])->count();

        if (PlanLimits::isLimitReached($tenant, $data['role'], $currentCount)) {
            $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, $data['role']), type: 'warning');
            return;
        }

        $user = User::firstOrCreate(
            ['email' => $data['email']],
            ['name' => $data['name'], 'password' => $data['password']],
        );

        TenantUser::firstOrCreate(
            ['tenant_id' => $tenant->id, 'user_id' => $user->id],
            ['role' => $data['role']],
        );

        $this->dispatch('toast', message: 'Pengguna ditambahkan');
        $this->reset(['showAdd', 'name', 'email', 'password']);
        $this->role = 'kasir';
    }

    public function remove(int $tenantUserId): void
    {
        $tu = TenantUser::where('tenant_id', TenantContext::id())->find($tenantUserId);
        if (! $tu) return;

        if ($tu->role === 'owner') {
            $this->dispatch('toast', message: 'Owner tidak bisa dihapus', type: 'warning');
            return;
        }
        $tu->delete();
        $this->dispatch('toast', message: 'Pengguna dihapus');
    }

    public function with(): array
    {
        return [
            'users' => TenantUser::where('tenant_id', TenantContext::id())
                ->with('user')
                ->orderByRaw("CASE role WHEN 'owner' THEN 1 WHEN 'admin' THEN 2 ELSE 3 END")
                ->get(),
        ];
    }
};
?>

<div class="space-y-3">
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2">
            <a href="{{ route('more') }}" class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[22px] font-semibold">Kasir & Admin</h1>
        </div>
        <button wire:click="$set('showAdd', true)" class="tap h-10 px-3 rounded-md bg-primary text-white text-sm font-medium">+ Tambah</button>
    </div>

    <div class="rounded-lg bg-surface border border-line overflow-hidden divide-y divide-line">
        @forelse($users as $tu)
            <div class="px-4 py-3 flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-surface-soft text-ink flex items-center justify-center font-bold">
                    {{ strtoupper(substr($tu->user->name, 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium truncate">{{ $tu->user->name }}</div>
                    <div class="text-xs text-muted truncate">{{ $tu->user->email }}</div>
                </div>
                <span class="text-[11px] px-2 py-0.5 rounded-full font-medium
                    {{ $tu->role === 'owner' ? 'bg-primary/10 text-primary' : ($tu->role === 'admin' ? 'bg-info/10 text-info' : 'bg-surface-soft text-muted') }}">
                    {{ ucfirst($tu->role) }}
                </span>
                @if($tu->role !== 'owner')
                    <button wire:click="remove({{ $tu->id }})" wire:confirm="Hapus pengguna ini?"
                            class="tap w-9 h-9 rounded-md bg-surface-soft text-danger flex items-center justify-center" title="Hapus">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 7h16M9 7V4h6v3m-7 0v13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                @endif
            </div>
        @empty
            <div class="px-4 py-6 text-center text-muted text-sm">Belum ada pengguna.</div>
        @endforelse
    </div>

    {{-- Add modal --}}
    <div x-data x-show="$wire.showAdd" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-black/40 px-0 sm:px-4">
        <div x-show="$wire.showAdd"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showAdd = false"
             class="w-full sm:max-w-md bg-surface rounded-t-xl sm:rounded-xl shadow-soft overflow-hidden">
            <div class="px-5 py-3 border-b border-line font-semibold">Tambah Pengguna</div>
            <form wire:submit="add" class="px-5 py-4 space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    @foreach([['kasir','Kasir'],['admin','Admin']] as [$k, $l])
                        <button type="button" wire:click="$set('role', '{{ $k }}')"
                                class="tap h-10 rounded-md text-sm font-medium {{ $role === $k ? 'bg-primary text-white' : 'bg-surface-soft text-ink' }}">
                            {{ $l }}
                        </button>
                    @endforeach
                </div>
                <label class="block"><span class="text-sm font-medium">Nama</span>
                    <input type="text" wire:model.blur="name" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                    @error('name') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-sm font-medium">Email</span>
                    <input type="email" wire:model.blur="email" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
                    @error('email') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-sm font-medium">Kata sandi</span>
                    <div class="mt-1">
                        <x-ui.password-input wireModel="password" autocomplete="new-password" placeholder="Minimal 6 karakter" />
                    </div>
                    @error('password') <span class="text-danger text-xs">{{ $message }}</span> @enderror
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showAdd', false)" class="tap flex-1 h-11 rounded-md bg-surface-soft font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-md bg-primary text-white font-semibold">Tambah</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php

use App\Models\TenantUser;
use App\Models\User;
use App\Services\BranchService;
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

    /** Kata sandi dicek ulang begitu diubah, supaya pesan "minimal 8 karakter" yang lama tidak tertinggal. */
    public function updatedPassword(): void
    {
        $this->password === ''
            ? $this->resetErrorBag('password')
            : $this->validateOnly('password', ['password' => ['required', 'min:8']], [], ['password' => 'Kata sandi']);
    }

    public function add(): void
    {
        $data = $this->validate([
            'name'     => ['required', 'string', 'min:2'],
            'email'    => ['required', 'email'],
            'password' => ['required', 'min:8'],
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

        // Jangan menempelkan akun orang lain yang kebetulan emailnya sudah terdaftar:
        // dulu firstOrCreate diam-diam memasukkan akun itu ke toko ini (kata sandi yang
        // diketik owner diabaikan). Akun kasir/admin harus dibuat baru dengan email sendiri.
        if (User::where('email', $data['email'])->exists()) {
            $this->addError('email', 'Email ini sudah dipakai akun lain. Gunakan email lain untuk kasir/admin.');
            return;
        }

        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => $data['role'],
        ]);

        $this->dispatch('toast', message: 'Pengguna ditambahkan');
        $this->reset(['showAdd', 'name', 'email', 'password']);
        $this->role = 'kasir';
    }

    /**
     * Tambahkan karyawan yang sudah ada di cabang lain (grup usaha yang sama) ke toko ini.
     * Daftar yang boleh dipilih dihitung ulang di server — id dari client tidak dipercaya.
     */
    public function addExisting(int $userId, string $role): void
    {
        abort_unless(in_array($role, ['admin', 'kasir'], true), 422);

        $tenant = TenantContext::current();
        $allowed = app(BranchService::class)->staffFromOtherBranches($tenant)->pluck('user_id');
        if (! $allowed->contains($userId)) {
            $this->dispatch('toast', message: 'Karyawan tidak ditemukan di cabang Anda', type: 'warning');
            return;
        }

        $count = TenantUser::where('tenant_id', $tenant->id)->where('role', $role)->count();
        if (PlanLimits::isLimitReached($tenant, $role, $count)) {
            $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, $role), type: 'warning');
            return;
        }

        TenantUser::create(['tenant_id' => $tenant->id, 'user_id' => $userId, 'role' => $role]);
        $this->dispatch('toast', message: 'Karyawan ditambahkan ke '.$tenant->name);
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
            'fromBranches' => app(BranchService::class)->staffFromOtherBranches(TenantContext::current()),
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
            <a href="{{ route('more') }}" class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[24px] font-bold tracking-[-0.02em]">Kasir & Admin</h1>
        </div>
        <button wire:click="$set('showAdd', true)" class="tap h-10 px-3 rounded-xl bg-forest-900 text-white shadow-lg shadow-forest-900/15 hover:bg-forest-800 transition text-sm font-medium">+ Tambah</button>
    </div>

    <div class="rounded-[22px] bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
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
                            class="tap w-9 h-9 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-danger flex items-center justify-center" title="Hapus">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M4 7h16M9 7V4h6v3m-7 0v13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                @endif
            </div>
        @empty
            <div class="px-4 py-6 text-center text-muted text-sm">Belum ada pengguna.</div>
        @endforelse
    </div>

    @if($fromBranches->isNotEmpty())
        <div class="rounded-[22px] bg-white border border-forest-900/5 p-4">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-zest-soft text-forest-900 flex items-center justify-center"><x-icon name="stores" class="w-[18px] h-[18px]" /></span>
                <div>
                    <div class="font-semibold text-[14px]">Karyawan di cabang lain</div>
                    <div class="text-[12px] text-forest-900/50">Tambahkan ke toko ini tanpa membuat akun baru. Login & kata sandinya tetap sama.</div>
                </div>
            </div>
            <ul class="mt-3 space-y-2">
                @foreach($fromBranches as $s)
                    <li class="flex flex-wrap items-center gap-3 rounded-2xl bg-canvas px-3 py-2.5" wire:key="fb-{{ $s->user_id }}">
                        <div class="w-9 h-9 rounded-full bg-white font-bold flex items-center justify-center">{{ mb_strtoupper(mb_substr($s->user->name, 0, 1)) }}</div>
                        <div class="flex-1 min-w-0">
                            <div class="text-[13px] font-semibold truncate">{{ $s->user->name }}</div>
                            <div class="text-[11px] text-forest-900/50 truncate">{{ $s->user->email }} · di {{ $s->tenant->name }}</div>
                        </div>
                        <div class="flex gap-1.5">
                            <button type="button" wire:click="addExisting({{ $s->user_id }}, 'kasir')" class="tap h-8 px-3 rounded-full bg-white border border-forest-900/10 text-[12px] font-semibold">+ Kasir</button>
                            <button type="button" wire:click="addExisting({{ $s->user_id }}, 'admin')" class="tap h-8 px-3 rounded-full bg-forest-900 text-white text-[12px] font-semibold">+ Admin</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Add modal --}}
    <div x-data x-show="$wire.showAdd" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50 backdrop-blur-sm px-0 sm:px-4">
        <div x-show="$wire.showAdd"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showAdd = false"
             class="w-full sm:max-w-md bg-white rounded-t-[28px] sm:rounded-[28px] shadow-2xl shadow-forest-950/20 ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 text-[17px] font-bold tracking-[-0.01em]">Tambah Pengguna</div>
            <form novalidate wire:submit="add" class="px-5 py-4 space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    @foreach([['kasir','Kasir'],['admin','Admin']] as [$k, $l])
                        <button type="button" wire:click="$set('role', '{{ $k }}')"
                                class="tap h-10 rounded-md text-sm font-medium {{ $role === $k ? 'bg-primary text-white' : 'bg-surface-soft text-ink' }}">
                            {{ $l }}
                        </button>
                    @endforeach
                </div>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                    <input type="text" wire:model.blur="name" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
                    <input type="email" wire:model.blur="email" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    @error('email') <span data-error="email" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Kata sandi<x-ui.req /></span>
                    <div class="mt-1">
                        <x-ui.password-input wireModel="password" wireModifier="live.blur" autocomplete="new-password" placeholder="Minimal 8 karakter" />
                    </div>
                    @error('password') <span data-error="password" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <div class="pt-2 flex gap-2">
                    <button type="button" wire:click="$set('showAdd', false)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white shadow-lg shadow-forest-900/15 hover:bg-forest-800 transition font-semibold">Tambah</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php

use App\Models\TenantUser;
use App\Models\User;
use App\Services\BranchService;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Livewire\Component;
use App\Models\Tenant;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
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

    /** Karyawan (id tenant_users) yang kata sandinya sedang diganti. */
    #[Locked]
    public ?int $passwordFor = null;
    public string $newPassword = '';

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
            'name'     => ['required', 'string', 'min:2', 'max:100'],
            'email'    => ['required', 'email', 'max:255'],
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

        // Jangan menempelkan akun orang lain yang kebetulan emailnya sudah terdaftar. Yang boleh dipasang lagi hanya
        // akun karyawan yang dulu dibuat pemilik ini dan sekarang tidak terdaftar di toko mana pun.
        $user = User::where('email', $data['email'])->first();
        if ($user && ! $this->isFormerStaff($user)) {
            $this->addError('email', 'Email ini sudah dipakai akun lain. Gunakan email lain untuk kasir/admin.');
            return;
        }

        if ($user) {
            $user->forceFill(['name' => $data['name'], 'password' => $data['password'], 'current_tenant_id' => $tenant->id])->save();
        } else {
            $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
            $user->forceFill(['added_by_user_id' => $tenant->owner_user_id])->save();
        }

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => $data['role'],
        ]);

        $this->dispatch('toast', message: 'Pengguna ditambahkan');
        $this->reset(['showAdd', 'name', 'email', 'password']);
        $this->role = 'kasir';
    }

    /** Akun karyawan buatan pemilik ini yang sudah dilepas dari semua toko. */
    private function isFormerStaff(User $user): bool
    {
        return $user->added_by_user_id === TenantContext::current()->owner_user_id
            && ! TenantUser::where('user_id', $user->id)->exists()
            && ! Tenant::where('owner_user_id', $user->id)->exists();
    }

    /**
     * Karyawan toko ini yang akunnya sepenuhnya milik pemilik ini: bukan pemilik toko mana pun,
     * dan tidak terdaftar di toko milik orang lain. Hanya akun seperti itu yang kata sandinya boleh diganti dari sini.
     */
    private function staff(int $tenantUserId): ?TenantUser
    {
        $tenant = TenantContext::current();
        $tu = TenantUser::where('tenant_id', $tenant->id)->where('role', '!=', 'owner')->with('user')->find($tenantUserId);
        if (! $tu || ! $tu->user || Tenant::where('owner_user_id', $tu->user_id)->exists()) {
            return null;
        }
        $elsewhere = TenantUser::where('user_id', $tu->user_id)
            ->whereHas('tenant', fn ($q) => $q->where('owner_user_id', '!=', $tenant->owner_user_id))->exists();

        return $elsewhere ? null : $tu;
    }

    public function setRole(int $tenantUserId, string $role): void
    {
        abort_unless(in_array($role, ['admin', 'kasir'], true), 422);
        $tenant = TenantContext::current();
        $tu = TenantUser::where('tenant_id', $tenant->id)->where('role', '!=', 'owner')->find($tenantUserId);
        if (! $tu || $tu->role === $role) {
            return;
        }
        if (PlanLimits::isLimitReached($tenant, $role, TenantUser::where('tenant_id', $tenant->id)->where('role', $role)->count())) {
            $this->dispatch('toast', message: PlanLimits::limitMessage($tenant, $role), type: 'warning');
            return;
        }
        $tu->update(['role' => $role]);
        $this->dispatch('toast', message: 'Peran diubah jadi '.TenantUser::ROLE_LABELS[$role]);
    }

    public function editPassword(int $tenantUserId): void
    {
        $this->resetErrorBag();
        $this->newPassword = '';
        $this->passwordFor = $this->staff($tenantUserId)?->id;
        if (! $this->passwordFor) {
            $this->dispatch('toast', message: 'Kata sandi akun ini hanya bisa diganti pemiliknya lewat "Lupa kata sandi"', type: 'warning');
        }
    }

    public function savePassword(): void
    {
        $this->validate(['newPassword' => ['required', 'min:8']], [], ['newPassword' => 'Kata sandi baru']);
        $tu = $this->passwordFor ? $this->staff($this->passwordFor) : null;
        if (! $tu) {
            $this->passwordFor = null;
            return;
        }
        // Hash berubah: perangkat yang masih masuk dengan sandi lama otomatis keluar (AuthenticateSingleSession)
        $tu->user->forceFill(['password' => $this->newPassword])->save();
        $this->reset(['passwordFor', 'newPassword']);
        $this->dispatch('toast', message: 'Kata sandi '.$tu->user->name.' diganti');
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
            $this->dispatch('toast', message: 'Karyawan tidak ditemukan di usaha Anda', type: 'warning');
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
            $this->dispatch('toast', message: 'Pemilik tidak bisa dihapus', type: 'warning');
            return;
        }
        $tu->delete();
        $this->dispatch('toast', message: 'Pengguna dihapus');
    }

    /**
     * Jatah tiap peran di paket ini, supaya terlihat sebelum form diisi.
     *
     * @return array<string, array{used:int, limit:?int, full:bool}>
     */
    private function seats(): array
    {
        $tenant = TenantContext::current();
        $used = TenantUser::where('tenant_id', $tenant->id)->selectRaw('role, COUNT(*) c')->groupBy('role')->pluck('c', 'role');

        return collect(['kasir', 'admin'])->mapWithKeys(fn ($role) => [$role => [
            'used'  => (int) ($used[$role] ?? 0),
            'limit' => PlanLimits::limit($tenant, $role),
            'full'  => PlanLimits::isLimitReached($tenant, $role, (int) ($used[$role] ?? 0)),
        ]])->all();
    }

    public function with(): array
    {
        return [
            'seats' => $this->seats(),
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
            <a aria-label="Kembali" href="{{ route('more') }}" class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <h1 class="text-[24px] font-bold tracking-[-0.02em]">Kasir & Admin</h1>
        </div>
        <button wire:click="$set('showAdd', true)" class="tap h-10 px-3 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition text-sm font-medium">+ Tambah</button>
    </div>

    <div class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden divide-y divide-forest-900/5">
        @forelse($users as $tu)
            <div class="px-4 py-3" wire:key="tu-{{ $tu->id }}">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-surface-soft text-ink flex items-center justify-center font-bold">
                    {{ mb_strtoupper(mb_substr($tu->user->name, 0, 1)) }}
                </div>
                <div class="flex-1 min-w-0">
                    <div class="font-medium truncate">{{ $tu->user->name }}</div>
                    <div class="text-xs text-muted truncate">{{ $tu->user->email }}</div>
                </div>
                <span class="text-[11px] px-2 py-0.5 rounded-lg font-medium
                    {{ $tu->role === 'owner' ? 'bg-primary/10 text-primary' : ($tu->role === 'admin' ? 'bg-info/10 text-info' : 'bg-surface-soft text-muted') }}">
                    {{ \App\Models\TenantUser::ROLE_LABELS[$tu->role] ?? ucfirst($tu->role) }}
                </span>
            </div>
            @if($tu->role !== 'owner')
                <div class="mt-2 pl-[52px] flex flex-wrap gap-1.5">
                    <button type="button" wire:click="editPassword({{ $tu->id }})" class="tap h-8 px-3 rounded-lg bg-canvas hover:bg-forest-900/[0.06] text-[12px] font-semibold transition">Ganti kata sandi</button>
                    <button type="button" wire:click="setRole({{ $tu->id }}, '{{ $tu->role === 'admin' ? 'kasir' : 'admin' }}')" wire:confirm="Ubah peran {{ $tu->user->name }} jadi {{ $tu->role === 'admin' ? 'Kasir' : 'Admin Toko' }}?"
                            class="tap h-8 px-3 rounded-lg bg-canvas hover:bg-forest-900/[0.06] text-[12px] font-semibold transition">Jadikan {{ $tu->role === 'admin' ? 'kasir' : 'admin toko' }}</button>
                    <button type="button" wire:click="remove({{ $tu->id }})" wire:confirm="Hapus {{ $tu->user->name }} dari {{ \App\Support\TenantContext::current()->name }}? Transaksinya tetap tersimpan."
                            class="tap h-8 px-3 rounded-lg bg-canvas hover:bg-rose-50 text-[12px] font-semibold text-rose-600 transition">Hapus</button>
                </div>
            @endif
            </div>
        @empty
            <div class="px-4 py-6 text-center text-muted text-sm">Belum ada pengguna.</div>
        @endforelse
    </div>

    @if($fromBranches->isNotEmpty())
        <div class="rounded-2xl bg-white border border-forest-900/5 p-4">
            <div class="flex items-center gap-2.5">
                <span class="w-9 h-9 rounded-xl bg-zest-soft text-forest-900 flex items-center justify-center"><x-icon name="stores" class="w-[18px] h-[18px]" /></span>
                <div>
                    <div class="font-semibold text-[14px]">Karyawan di cabang & usaha lain</div>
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
                            <button type="button" wire:click="addExisting({{ $s->user_id }}, 'kasir')" class="tap h-8 px-3 rounded-lg bg-white border border-forest-900/10 text-[12px] font-semibold">+ Kasir</button>
                            <button type="button" wire:click="addExisting({{ $s->user_id }}, 'admin')" class="tap h-8 px-3 rounded-lg bg-forest-900 text-white text-[12px] font-semibold">+ Admin</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Ganti kata sandi karyawan --}}
    @if($passwordFor && ($target = $users->firstWhere('id', $passwordFor)))
        <div class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50 px-0 sm:px-4" @keydown.escape.window="$wire.set('passwordFor', null)">
            <form novalidate wire:submit="savePassword" class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5 space-y-3">
                <div>
                    <div class="text-[17px] font-bold">Ganti kata sandi</div>
                    <div class="text-[13px] text-forest-900/55">{{ $target->user->name }} · {{ $target->user->email }}</div>
                </div>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Kata sandi baru<x-ui.req /></span>
                    <div class="mt-1"><x-ui.password-input wireModel="newPassword" autocomplete="new-password" placeholder="Minimal 8 karakter" /></div>
                    @error('newPassword') <span data-error="newPassword" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <p class="text-[12px] text-forest-900/50">HP yang masih masuk dengan kata sandi lama akan keluar sendiri.</p>
                <div class="pt-1 flex gap-2">
                    <button type="button" wire:click="$set('passwordFor', null)" class="tap flex-1 h-11 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition font-medium">Batal</button>
                    <button type="submit" class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-semibold">Simpan</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Add modal --}}
    <div x-data x-show="$wire.showAdd" x-cloak
         x-transition.opacity.duration.200ms
         class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50 px-0 sm:px-4">
        <div x-show="$wire.showAdd"
             x-transition:enter="transition ease-out duration-[240ms]"
             x-transition:enter-start="translate-y-6 opacity-0"
             x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="$wire.showAdd = false"
             class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 overflow-hidden">
            <div class="px-6 pt-5 pb-4 border-b border-forest-900/5 text-[17px] font-bold tracking-[-0.01em]">Tambah Pengguna</div>
            <form novalidate wire:submit="add" class="px-5 py-4 space-y-3">
                <div class="grid grid-cols-2 gap-2">
                    @foreach([['kasir','Kasir'],['admin','Admin Toko']] as [$k, $l])
                        <button type="button" wire:click="$set('role', '{{ $k }}')" aria-pressed="{{ $role === $k ? 'true' : 'false' }}"
                                class="tap h-12 rounded-lg text-sm font-medium leading-tight {{ $role === $k ? 'bg-primary text-white' : 'bg-surface-soft text-ink' }}">
                            {{-- Satu anak: .tap menyusun isinya berjajar --}}
                            <span class="block text-center">
                                <span class="block">{{ $l }}</span>
                                <span class="block text-[11px] font-normal {{ $role === $k ? 'text-white/70' : 'text-forest-900/50' }}">{{ $seats[$k]['limit'] === null ? 'tanpa batas' : $seats[$k]['used'].' dari '.$seats[$k]['limit'].' terpakai' }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
                @if($seats[$role]['full'] ?? false)
                    <p data-seat-full class="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-[13px] text-amber-900">
                        {{ \App\Support\PlanLimits::limitMessage(\App\Support\TenantContext::current(), $role) }}
                        <a href="{{ route('more.plan') }}" wire:navigate class="font-semibold underline">Lihat paket</a>
                    </p>
                @endif
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Nama<x-ui.req /></span>
                    <input type="text" wire:model.blur="name" maxlength="100" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
                    @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
                </label>
                <label class="block"><span class="text-[13px] font-semibold text-forest-900/80">Email<x-ui.req /></span>
                    <input type="email" wire:model.blur="email" maxlength="255" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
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
                    <button type="submit" @disabled($seats[$role]['full'] ?? false) class="tap flex-1 h-11 rounded-xl bg-forest-900 text-white hover:bg-forest-800 transition font-semibold disabled:opacity-40">Tambah</button>
                </div>
            </form>
        </div>
    </div>
</div>

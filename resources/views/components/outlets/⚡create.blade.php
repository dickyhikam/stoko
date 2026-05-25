<?php

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Tambah Outlet')]
class extends Component
{
    public string $name = '';
    public string $phone = '';
    public string $address = '';

    public function mount(): void
    {
        $tenant = TenantContext::current();
        abort_unless($tenant && PlanLimits::can($tenant, 'multi_outlet'), 403,
            'Fitur multi outlet hanya tersedia di paket Premium.');
        abort_unless(TenantContext::role() === 'owner', 403,
            'Hanya pemilik toko yang dapat menambah outlet.');
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'    => ['required', 'string', 'min:2'],
            'phone'   => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:200'],
        ], [], ['name' => 'Nama outlet']);

        /** @var User $user */
        $user = Auth::user();
        $current = TenantContext::current();

        $tenant = Tenant::create([
            'name'                => $data['name'],
            'slug'                => Str::slug($data['name']) . '-' . Str::lower(Str::random(4)),
            'owner_user_id'       => $user->id,
            'phone'               => $data['phone'] ?: null,
            'address'             => $data['address'] ?: null,
            // Outlet baru ikut paket dari outlet utama (tetap aktif jika utama aktif)
            'subscription_plan'   => $current->subscription_plan,
            'subscription_status' => $current->subscription_status,
            'subscription_ends_at'=> $current->subscription_ends_at,
        ]);

        TenantUser::create([
            'tenant_id' => $tenant->id,
            'user_id'   => $user->id,
            'role'      => 'owner',
        ]);

        $user->forceFill(['current_tenant_id' => $tenant->id])->save();

        $this->dispatch('toast', message: 'Outlet baru dibuat');
        $this->redirectRoute('dashboard', navigate: true);
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" wire:navigate class="tap w-9 h-9 rounded-full bg-surface-soft flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[22px] font-semibold">Tambah Outlet</h1>
    </div>

    <div class="rounded-lg bg-info/10 border border-info/20 p-4 text-sm text-info">
        Outlet baru akan mengikuti paket langganan toko Anda saat ini. Data barang, transaksi, dan pelanggan terpisah per outlet.
    </div>

    <form wire:submit="save" class="rounded-lg bg-surface border border-line p-4 space-y-3">
        <label class="block">
            <span class="text-sm font-medium">Nama outlet</span>
            <input type="text" wire:model.blur="name" placeholder="Toko Berkah Cabang 2"
                   class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
            @error('name') <span class="text-danger text-xs">{{ $message }}</span> @enderror
        </label>

        <label class="block">
            <span class="text-sm font-medium">Nomor HP <span class="text-muted text-xs font-normal">(opsional)</span></span>
            <input type="tel" wire:model.blur="phone" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        </label>

        <label class="block">
            <span class="text-sm font-medium">Alamat <span class="text-muted text-xs font-normal">(opsional)</span></span>
            <input type="text" wire:model.blur="address" class="mt-1 block w-full h-11 rounded-md border-line bg-surface focus:border-primary focus:ring-primary">
        </label>

        <button type="submit" class="tap w-full h-12 rounded-md bg-primary text-white font-semibold"
                wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Buat Outlet</span>
            <span wire:loading wire:target="save">Memproses…</span>
        </button>
    </form>
</div>

<?php

use App\Models\User;
use App\Services\BranchService;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Tambah Cabang')]
class extends Component
{
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public ?float $latitude = null;
    public ?float $longitude = null;

    public function mount(): void
    {
        $tenant = TenantContext::current();
        abort_unless($tenant && PlanLimits::can($tenant, 'multi_outlet'), 403,
            'Fitur multi outlet tidak tersedia di paket Anda.');
        abort_unless(TenantContext::role() === 'owner', 403,
            'Hanya pemilik toko yang dapat menambah outlet.');
    }

    public bool $copyCatalog = true;
    public bool $withStock = false;

    public function save(): void
    {
        $data = $this->validate([
            'name'        => ['required', 'string', 'min:2', 'max:80'],
            'phone'       => ['nullable', 'string', 'max:30'],
            'address'     => ['nullable', 'string', 'max:200'],
            'latitude'    => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'   => ['nullable', 'numeric', 'between:-180,180'],
            'copyCatalog' => ['boolean'],
            'withStock'   => ['boolean'],
        ], [], ['name' => 'Nama cabang']);

        // Cek ulang di aksi: mount() hanya jalan sekali
        $current = TenantContext::current();
        abort_unless($current && PlanLimits::can($current, 'multi_outlet') && TenantContext::role() === 'owner', 403);

        /** @var User $user */
        $user = Auth::user();
        $branch = app(BranchService::class)->create($user, $current, $data, $this->copyCatalog, $this->withStock);

        $user->forceFill(['current_tenant_id' => $branch->id])->save();

        $this->dispatch('toast', message: 'Cabang baru dibuat');
        $this->redirectRoute('dashboard', navigate: true);
    }

    public function with(): array
    {
        $current = TenantContext::current();
        $root = $current->isBranch() ? $current->parent : $current;

        return [
            'root'         => $root,
            'productCount' => \App\Models\Product::count(),
            'price'        => PlanLimits::pricing($current->subscription_plan ?: 'trial', $current),
        ];
    }
};
?>

<div class="space-y-5">
    <div class="flex items-center gap-3">
        <a href="{{ route('dashboard') }}" wire:navigate class="tap shrink-0 w-11 h-11 rounded-2xl bg-white border border-forest-900/5 flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Tambah Cabang</h1>
            <p class="text-[13px] text-forest-900/50">Cabang dari <b class="text-forest-900">{{ $root->name }}</b></p>
        </div>
    </div>

    <div class="grid md:grid-cols-3 gap-3 text-[13px]">
        @foreach([
            ['stores', 'Data terpisah', 'Transaksi, pelanggan, stok & laporan tiap cabang berdiri sendiri.'],
            ['users', 'Karyawan bisa dibagi', 'Kasir/admin dari cabang lain bisa ditambahkan tanpa akun baru.'],
            ['card', 'Langganan per cabang', $root->isOnTrial() ? 'Ikut masa trial pusat, lalu tiap cabang berlangganan sendiri.' : 'Ikut masa aktif pusat sampai tanggalnya, lalu Rp '.number_format($price['price'], 0, ',', '.').'/bulan per cabang.'],
        ] as [$icon, $t, $d])
            <div class="rounded-2xl bg-white border border-forest-900/5 p-4">
                <span class="w-9 h-9 rounded-xl bg-zest-soft text-forest-900 flex items-center justify-center"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                <div class="mt-3 font-semibold">{{ $t }}</div>
                <div class="mt-0.5 text-forest-900/55">{{ $d }}</div>
            </div>
        @endforeach
    </div>

    <form novalidate wire:submit="save" class="rounded-2xl bg-white border border-forest-900/5 p-5 space-y-4">
        <label class="block">
            <span class="text-[13px] font-semibold">Nama cabang<x-ui.req /></span>
            <input type="text" wire:model.blur="name" placeholder="{{ $root->name }} Cabang 2" maxlength="80"
                   class="mt-1.5 block w-full h-12 rounded-2xl border-forest-900/10 bg-white focus:border-forest-700 focus:ring-zest/50">
            @error('name') <span data-error="name" class="text-rose-600 text-xs">{{ $message }}</span> @enderror
        </label>
        <div class="grid sm:grid-cols-2 gap-3">
            <label class="block">
                <span class="text-[13px] font-semibold">Nomor HP <span class="text-forest-900/40 font-normal">(opsional)</span></span>
                <input type="tel" wire:model.blur="phone" maxlength="30" class="mt-1.5 block w-full h-12 rounded-2xl border-forest-900/10 bg-white focus:border-forest-700 focus:ring-zest/50">
            </label>
            <div class="sm:col-span-2"><x-ui.address-map /></div>
        </div>

        <div x-data="{ copy: $wire.entangle('copyCatalog') }" class="rounded-2xl bg-canvas p-4">
            <label class="flex items-start gap-3 cursor-pointer">
                <input type="checkbox" x-model="copy" class="mt-0.5 w-5 h-5 rounded-md border-forest-900/20 text-forest-900 focus:ring-zest">
                <span>
                    <span class="block text-[14px] font-semibold">Salin {{ strtolower(\App\Support\BusinessType::term('product')) }} dari {{ TenantContext::current()->name }}</span>
                    <span class="block text-[12px] text-forest-900/55">{{ $productCount }} {{ strtolower(\App\Support\BusinessType::term('product')) }} beserta kategori, harga, foto & pilihan menu. Bisa diubah sendiri di cabang setelahnya.</span>
                </span>
            </label>
            <label x-show="copy" x-cloak class="mt-3 ml-8 flex items-center gap-2.5 text-[13px] cursor-pointer">
                <input type="checkbox" wire:model="withStock" class="w-4 h-4 rounded border-forest-900/20 text-forest-900 focus:ring-zest">
                Ikut salin jumlah stok <span class="text-forest-900/45">(kosongkan = stok cabang mulai 0)</span>
            </label>
        </div>

        <button type="submit" class="tap w-full h-12 rounded-2xl bg-forest-900 text-white font-semibold"
                wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Buat Cabang</span>
            <span wire:loading wire:target="save">Memproses…</span>
        </button>
    </form>
</div>

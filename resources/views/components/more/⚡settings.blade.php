<?php

use App\Support\BusinessType;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use App\Support\TimeZone;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
class extends Component
{
    use WithFileUploads;

    public $logo = null;
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public ?float $latitude = null;
    public ?float $longitude = null;
    public string $receipt_footer = '';
    public string $timezone = '';

    public function mount(): void
    {
        $t = TenantContext::current();
        $this->name = $t->name;
        $this->phone = (string) $t->phone;
        $this->address = (string) $t->address;
        $this->latitude = $t->latitude !== null ? (float) $t->latitude : null;
        $this->longitude = $t->longitude !== null ? (float) $t->longitude : null;
        $this->receipt_footer = (string) $t->receipt_footer;
        $this->timezone = $t->timezone ?? TimeZone::home();
    }

    /** Logo langsung tersimpan begitu dipilih. Struk & invoice memakainya (App\Support\ReceiptSettings::logoPath). */
    public function updatedLogo(): void
    {
        $this->validate(['logo' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:1024']], [], ['logo' => 'Logo']);

        $t = TenantContext::current();
        $old = $t->logo_path;
        $t->update(['logo_path' => $this->logo->store('logos/'.$t->id, 'public')]);
        if ($old) Storage::disk('public')->delete($old);

        $this->logo = null;
        $this->dispatch('toast', message: 'Logo tersimpan');
    }

    /** Judul ikut jenis usaha: "Pengaturan Warung" / "Pengaturan Toko". */
    public function rendering($view): void
    {
        $view->title('Pengaturan '.BusinessType::term('store'));
    }

    public function removeLogo(): void
    {
        $t = TenantContext::current();
        if ($t->logo_path) {
            Storage::disk('public')->delete($t->logo_path);
            $t->update(['logo_path' => null]);
        }
        $this->dispatch('toast', message: 'Logo dihapus');
    }

    public function save(): void
    {
        $data = $this->validate([
            'name'           => ['required', 'string', 'min:2', 'max:80'],
            'phone'          => ['nullable', 'string', 'max:30'],
            'address'        => ['nullable', 'string', 'max:200'],
            'latitude'       => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'      => ['nullable', 'numeric', 'between:-180,180'],
            'receipt_footer' => ['nullable', 'string', 'max:300'],
            'timezone'       => ['required', \Illuminate\Validation\Rule::in([...array_keys(TimeZone::OPTIONS), TimeZone::home()])],
        ], [], [
            'timezone'       => 'Zona waktu',
            'name'           => 'Nama '.mb_strtolower(BusinessType::term('store')),
            'receipt_footer' => 'Pesan bawah struk',
        ]);

        // Empty string → null biar konsisten
        $data['receipt_footer'] = trim($data['receipt_footer'] ?? '') ?: null;

        $t = TenantContext::current();
        $t->update($data);
        TenantContext::set($t, TenantContext::role());   // zona waktunya langsung berlaku

        $this->dispatch('toast', message: 'Pengaturan tersimpan');
    }

    public function with(): array
    {
        return [
            'storeTerm' => BusinessType::term('store'),
            'logoUrl'   => ($path = TenantContext::current()->logo_path) ? Storage::disk('public')->url($path) : null,
            'onReceipt' => PlanLimits::can(TenantContext::current(), 'custom_receipt'),
        ];
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a aria-label="Kembali" href="{{ route('more') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Pengaturan {{ $storeTerm }}</h1>
    </div>

    <form novalidate wire:submit="save" class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] p-4 space-y-3">
        <div class="flex items-center gap-4 pb-1">
            <div class="w-20 h-20 shrink-0 rounded-2xl border border-dashed border-forest-900/15 bg-canvas overflow-hidden flex items-center justify-center">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="Logo {{ $name }}" class="w-full h-full object-contain bg-white">
                @else
                    <x-icon name="store" class="w-7 h-7 text-forest-900/30" />
                @endif
            </div>
            <div class="min-w-0 space-y-1.5">
                <div class="text-[13px] font-semibold text-forest-900/80">Logo {{ mb_strtolower($storeTerm) }}</div>
                <div class="flex items-center gap-2">
                    <label class="tap cursor-pointer h-9 px-4 rounded-lg bg-forest-900 text-white hover:bg-forest-800 transition text-[13px] font-semibold inline-flex items-center">
                        {{ $logoUrl ? 'Ganti logo' : 'Unggah logo' }}
                        <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                    </label>
                    @if($logoUrl)
                        <button type="button" wire:click="removeLogo" wire:confirm="Hapus logo? Struk dan invoice tidak lagi memakainya." class="h-9 px-3 rounded-lg text-[13px] font-semibold text-forest-900/55 hover:text-rose-600">Hapus</button>
                    @endif
                </div>
                <div wire:loading wire:target="logo" class="text-[12px] text-forest-900/50">Mengunggah…</div>
                @error('logo') <span data-error="logo" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                <div class="text-[11px] text-forest-900/50">{{ $onReceipt ? 'Tampil di struk & invoice.' : 'Logo di struk & invoice tersedia di '.PlanLimits::label().'.' }} PNG/JPG, maks. 1 MB.</div>
            </div>
        </div>

        <label class="block">
            <span class="text-[13px] font-semibold text-forest-900/80">Nama {{ mb_strtolower($storeTerm) }}<x-ui.req /></span>
            <input type="text" wire:model.blur="name" maxlength="80" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
            @error('name') <span data-error="name" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </label>

        <label class="block">
            <span class="text-[13px] font-semibold text-forest-900/80">Nomor HP</span>
            <input type="tel" wire:model.blur="phone" maxlength="30" class="mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50">
        </label>

        <x-ui.address-map :optional="false" />

        <div>
            <span class="text-[13px] font-semibold text-forest-900/80">Zona waktu<x-ui.req /></span>
            <x-ui.select wire:model="timezone" ariaLabel="Zona waktu" wrapper="mt-1" :options="TimeZone::OPTIONS" />
            <span class="text-[11px] text-muted block mt-1">Dipakai untuk jam di struk dan laporan, dan kapan hari berganti. Transaksi yang sudah tercatat ikut menyesuaikan.</span>
            @error('timezone') <span data-error="timezone" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </div>

        <label class="block">
            <span class="text-sm font-medium flex items-center justify-between">
                <span>Pesan bawah struk</span>
                <span class="text-[11px] text-muted font-normal" x-data x-text="`${$wire.receipt_footer?.length || 0}/300`"></span>
            </span>
            <textarea wire:model.live.debounce.300ms="receipt_footer"
                      rows="3"
                      maxlength="300"
                      placeholder="Contoh: Terima kasih sudah belanja. Barang yang sudah dibeli tidak dapat ditukar."
                      class="mt-1 block w-full rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm"></textarea>
            <span class="text-[11px] text-muted block mt-1">
                Muncul di bawah struk. Boleh berisi ucapan terima kasih, jam buka, atau kebijakan toko. Kosongkan jika tidak ingin tampil.
            </span>
            @error('receipt_footer') <span data-error="receipt_footer" class="text-rose-600 text-xs font-medium mt-1 inline-block">{{ $message }}</span> @enderror
        </label>

        <a href="{{ route('more.receipt') }}" wire:navigate
           class="flex items-center gap-3 rounded-xl border border-forest-900/10 hover:border-forest-900/25 px-3.5 py-3 transition">
            <span class="w-9 h-9 shrink-0 rounded-xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="receipt" class="w-[18px] h-[18px]" /></span>
            <span class="min-w-0 flex-1">
                <span class="block text-[14px] font-semibold">Tampilan struk & invoice</span>
                <span class="block text-[12px] text-muted">Logo, ukuran kertas, QR, dan info yang dicetak</span>
            </span>
            <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/40" />
        </a>

        {{-- Preview struk mini --}}
        @if(trim($receipt_footer) !== '')
            <div class="rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition p-3 border border-dashed border-line">
                <div class="text-[11px] text-muted font-medium mb-2">Preview struk</div>
                <div class="font-mono text-[11px] leading-relaxed text-center whitespace-pre-line border-t border-dashed border-line pt-2">{{ $receipt_footer }}</div>
            </div>
        @endif

        <button type="submit" class="tap w-full h-12 rounded-md bg-primary hover:bg-primary-hover text-white font-semibold"
                wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Simpan</span>
            <span wire:loading wire:target="save">Menyimpan…</span>
        </button>
    </form>

    {{-- QRIS sekarang diatur bersama metode bayar lain --}}
    <a href="{{ route('more.payments') }}" wire:navigate
       class="flex items-center gap-3 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 p-4 transition">
        <span class="w-10 h-10 shrink-0 rounded-xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="qr" class="w-5 h-5" /></span>
        <span class="min-w-0 flex-1">
            <span class="block font-semibold">QRIS & metode pembayaran</span>
            <span class="block text-xs text-muted">Gambar QRIS, rekening transfer, dan kartu</span>
        </span>
        <x-icon name="chevron-right" class="w-4 h-4 text-forest-900/40" />
    </a>
</div>

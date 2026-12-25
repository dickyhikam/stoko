<?php

use App\Support\BusinessType;
use App\Support\PaymentMethods;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
#[Title('Metode Pembayaran')]
class extends Component
{
    use WithFileUploads;

    public bool $qris = true;
    public bool $transfer = false;
    public bool $kartu = false;
    /** @var list<array{bank:string, number:string, name:string}> */
    public array $accounts = [];
    public $qrisPhoto = null;

    public function mount(): void
    {
        $s = PaymentMethods::settings(TenantContext::current());
        $this->qris = (bool) $s['qris'];
        $this->transfer = (bool) $s['transfer'];
        $this->kartu = (bool) $s['kartu'];
        $this->accounts = PaymentMethods::accounts(TenantContext::current()) ?: [['bank' => '', 'number' => '', 'name' => '']];
    }

    public function addAccount(): void
    {
        if (count($this->accounts) < PaymentMethods::MAX_ACCOUNTS) {
            $this->accounts[] = ['bank' => '', 'number' => '', 'name' => ''];
        }
    }

    public function removeAccount(int $i): void
    {
        unset($this->accounts[$i]);
        $this->accounts = array_values($this->accounts) ?: [['bank' => '', 'number' => '', 'name' => '']];
    }

    public function save(): void
    {
        // Baris rekening yang kosong semua diabaikan; yang terisi sebagian wajib lengkap
        $this->accounts = array_values(array_filter($this->accounts, fn ($a) => trim(implode('', array_map('strval', $a))) !== ''));

        $this->validate([
            'accounts'          => ['array', 'max:'.PaymentMethods::MAX_ACCOUNTS],
            'accounts.*.bank'   => ['required', 'string', 'max:30'],
            'accounts.*.number' => ['required', 'string', 'max:40'],
            'accounts.*.name'   => ['required', 'string', 'max:60'],
        ], [], [
            'accounts.*.bank'   => 'Bank / e-wallet',
            'accounts.*.number' => 'Nomor rekening',
            'accounts.*.name'   => 'Atas nama',
        ]);

        if ($this->transfer && $this->accounts === []) {
            $this->accounts = [['bank' => '', 'number' => '', 'name' => '']];
            $this->addError('accounts', 'Isi minimal satu rekening supaya pembeli tahu ke mana transfernya.');
            return;
        }

        TenantContext::current()->update(['payment_settings' => [
            'qris'     => $this->qris,
            'transfer' => $this->transfer,
            'kartu'    => $this->kartu,
            'accounts' => array_map(fn ($a) => [
                'bank'   => trim($a['bank']),
                'number' => trim($a['number']),
                'name'   => trim($a['name']),
            ], $this->accounts),
        ]]);

        if ($this->accounts === []) {
            $this->accounts = [['bank' => '', 'number' => '', 'name' => '']];
        }
        $this->dispatch('toast', message: 'Metode pembayaran tersimpan');
    }

    /** Langsung tersimpan begitu gambar dipilih — tidak perlu tekan Simpan. */
    public function updatedQrisPhoto(): void
    {
        $this->validate(['qrisPhoto' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048']], [], ['qrisPhoto' => 'Gambar QRIS']);

        $t = TenantContext::current();
        $old = $t->qris_image_path;
        $t->update(['qris_image_path' => $this->qrisPhoto->store('qris/'.$t->id, 'public')]);
        if ($old) Storage::disk('public')->delete($old);

        $this->qrisPhoto = null;
        $this->dispatch('toast', message: 'Gambar QRIS tersimpan');
    }

    public function removeQris(): void
    {
        $t = TenantContext::current();
        if ($t->qris_image_path) {
            Storage::disk('public')->delete($t->qris_image_path);
            $t->update(['qris_image_path' => null]);
        }
        $this->dispatch('toast', message: 'Gambar QRIS dihapus');
    }

    public function with(): array
    {
        return [
            'qrisUrl'   => PaymentMethods::qrisUrl(TenantContext::current()),
            'storeTerm' => mb_strtolower(BusinessType::term('store')),
        ];
    }
};
?>

@php
    $input = 'block w-full h-11 rounded-xl border-forest-900/10 bg-white text-[14px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $methods = [
        'qris'     => ['QRIS', 'Pembeli scan QRIS, kasir konfirmasi setelah uang masuk.', 'qr'],
        'transfer' => ['Transfer bank / e-wallet', 'Kasir menunjukkan nomor rekening, lalu cek uang masuk.', 'card'],
        'kartu'    => ['Kartu debit / kredit', 'Bayar lewat mesin EDC di '.$storeTerm.'.', 'wallet'],
    ];
@endphp

<div class="space-y-4 lg:space-y-5">
    {{-- Header --}}
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('more') }}" wire:navigate aria-label="Kembali"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[22px] sm:text-[24px] font-bold tracking-[-0.02em] leading-tight">Metode Pembayaran</h1>
            <p class="text-[13px] text-forest-900/50">Pilih cara bayar yang bisa dipakai kasir. Tunai selalu aktif.</p>
        </div>
    </div>

    <form novalidate wire:submit="save" class="space-y-4">
        {{-- Tunai --}}
        <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-5 flex items-center gap-3">
            <span class="w-11 h-11 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="wallet" class="w-5 h-5" /></span>
            <div class="min-w-0 flex-1">
                <div class="text-[15px] font-bold">Tunai</div>
                <div class="text-[12px] text-forest-900/50">Uang masuk laci, dihitung di Shift kasir.</div>
            </div>
            <span class="h-7 px-2.5 rounded-lg bg-canvas text-[11px] font-semibold text-forest-900/55 flex items-center">Selalu aktif</span>
        </section>

        @foreach($methods as $key => [$label, $hint, $icon])
            <section wire:key="method-{{ $key }}" class="enter-rise rounded-2xl bg-white border p-5 transition-colors {{ $this->{$key} ? 'border-forest-900/20' : 'border-forest-900/5' }}" style="--d: {{ $loop->iteration * 50 }}ms">
                <label class="flex items-center gap-3 cursor-pointer">
                    <span class="w-11 h-11 shrink-0 rounded-2xl flex items-center justify-center transition-colors {{ $this->{$key} ? 'bg-forest-900 text-zest' : 'bg-canvas text-forest-900/50' }}"><x-icon :name="$icon" class="w-5 h-5" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[15px] font-bold">{{ $label }}</span>
                        <span class="block text-[12px] text-forest-900/50">{{ $hint }}</span>
                    </span>
                    <span class="relative shrink-0">
                        <input type="checkbox" wire:model.live="{{ $key }}" class="peer sr-only">
                        <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                        <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform duration-200 peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                    </span>
                </label>

                {{-- QRIS: gambar dari bank/e-wallet --}}
                @if($key === 'qris' && $qris)
                    <div class="enter-fade mt-4 pt-4 border-t border-forest-900/5 flex items-start gap-4">
                        <div class="w-28 h-28 shrink-0 rounded-2xl border border-dashed border-forest-900/15 bg-canvas overflow-hidden flex items-center justify-center">
                            @if($qrisUrl)
                                <img src="{{ $qrisUrl }}" alt="QRIS" class="w-full h-full object-contain bg-white">
                            @else
                                <x-icon name="qr" class="w-8 h-8 text-forest-900/30" />
                            @endif
                        </div>
                        <div class="min-w-0 space-y-1.5">
                            <div class="text-[13px] font-semibold">Gambar QRIS</div>
                            <p class="text-[12px] text-forest-900/50">Muncul di layar kasir supaya pembeli bisa scan.</p>
                            <div class="flex items-center gap-2">
                                <label class="tap h-9 px-4 rounded-lg bg-forest-900 text-white hover:bg-forest-800 transition text-[13px] font-semibold inline-flex items-center cursor-pointer">
                                    {{ $qrisUrl ? 'Ganti gambar' : 'Unggah gambar' }}
                                    <input type="file" wire:model="qrisPhoto" accept="image/jpeg,image/png,image/webp" class="sr-only">
                                </label>
                                @if($qrisUrl)
                                    <button type="button" wire:click="removeQris" class="h-9 px-3 rounded-lg text-[13px] font-semibold text-forest-900/55 hover:text-rose-600">Hapus</button>
                                @endif
                            </div>
                            <div wire:loading wire:target="qrisPhoto" class="text-[12px] text-forest-900/50">Mengunggah…</div>
                            @error('qrisPhoto') <span data-error="qrisPhoto" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            <div class="text-[11px] text-forest-900/40">JPG, PNG, atau WebP, maks. 2 MB</div>
                        </div>
                    </div>
                @endif

                {{-- Transfer: daftar rekening --}}
                @if($key === 'transfer' && $transfer)
                    <div class="enter-fade mt-4 pt-4 border-t border-forest-900/5 space-y-3">
                        <div class="text-[13px] font-semibold">Rekening tujuan<x-ui.req /></div>
                        @foreach($accounts as $i => $acc)
                            <div wire:key="acc-{{ $i }}" class="rounded-2xl bg-canvas p-3 grid grid-cols-1 sm:grid-cols-[120px_minmax(0,1fr)_minmax(0,1fr)_auto] gap-2 items-start">
                                <div>
                                    <input type="text" wire:model.blur="accounts.{{ $i }}.bank" maxlength="30" placeholder="BCA / DANA" aria-label="Bank atau e-wallet" class="{{ $input }}">
                                    @error("accounts.$i.bank") <span data-error="{{ "accounts.$i.bank" }}" class="text-rose-600 text-[11px] font-medium mt-0.5 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <input type="text" inputmode="numeric" wire:model.blur="accounts.{{ $i }}.number" maxlength="40" placeholder="Nomor rekening / HP" aria-label="Nomor rekening" class="{{ $input }}">
                                    @error("accounts.$i.number") <span data-error="{{ "accounts.$i.number" }}" class="text-rose-600 text-[11px] font-medium mt-0.5 block">{{ $message }}</span> @enderror
                                </div>
                                <div>
                                    <input type="text" wire:model.blur="accounts.{{ $i }}.name" maxlength="60" placeholder="Atas nama" aria-label="Atas nama" class="{{ $input }}">
                                    @error("accounts.$i.name") <span data-error="{{ "accounts.$i.name" }}" class="text-rose-600 text-[11px] font-medium mt-0.5 block">{{ $message }}</span> @enderror
                                </div>
                                <button type="button" wire:click="removeAccount({{ $i }})" aria-label="Hapus rekening"
                                        class="h-11 w-11 justify-self-end rounded-xl text-forest-900/40 hover:text-rose-600 hover:bg-white flex items-center justify-center transition">
                                    <x-icon name="x" class="w-4 h-4" />
                                </button>
                            </div>
                        @endforeach
                        @error('accounts') <span data-error="accounts" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                        @if(count($accounts) < \App\Support\PaymentMethods::MAX_ACCOUNTS)
                            <button type="button" wire:click="addAccount" class="h-10 px-4 rounded-lg border border-dashed border-forest-900/20 hover:border-forest-900/40 text-[13px] font-semibold text-forest-900/70 transition">+ Tambah rekening</button>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach

        <button type="submit" wire:loading.attr="disabled" wire:target="save"
                class="tap w-full h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-60">
            <span wire:loading.remove wire:target="save">Simpan metode pembayaran</span>
            <span wire:loading wire:target="save">Menyimpan…</span>
        </button>
    </form>
</div>

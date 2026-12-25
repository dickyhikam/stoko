<?php

use App\Http\Controllers\ReceiptController;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Support\BusinessType;
use App\Support\ReceiptSettings;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.app')]
#[Title('Tampilan Struk & Invoice')]
class extends Component
{
    use WithFileUploads;

    /** Isi form; kuncinya sama dengan ReceiptSettings::DEFAULTS. */
    public array $receipt = [];
    public $logo = null;

    private const MAX_LINK = 255;
    private const LINK_MESSAGES = ['receipt.qr_url.max' => 'Tautan ini terlalu panjang (maksimal 255 huruf). Pakai tautan yang lebih pendek.'];

    public function mount(): void
    {
        $this->receipt = ReceiptSettings::stored(TenantContext::current());
    }

    /** Tautan yang terlalu panjang diberi tahu saat ditempel. Tidak dipotong otomatis: QR-nya akan membuka halaman yang salah. */
    public function updatedReceipt(mixed $value, ?string $key = null): void
    {
        if ($key === 'qr_url') {
            $this->validateOnly('receipt.qr_url', ['receipt.qr_url' => ['nullable', 'string', 'max:'.self::MAX_LINK]], self::LINK_MESSAGES);
        }
    }

    public function save(): void
    {
        $tenant = TenantContext::current();
        abort_unless(ReceiptSettings::allowed($tenant), 403);

        $this->validate([
            'receipt.show_logo'       => ['boolean'],
            'receipt.show_address'    => ['boolean'],
            'receipt.show_phone'      => ['boolean'],
            'receipt.show_cashier'    => ['boolean'],
            'receipt.show_customer'   => ['boolean'],
            'receipt.show_item_count' => ['boolean'],
            'receipt.header_note'     => ['nullable', 'string', 'max:60'],
            'receipt.paper'           => ['required', Rule::in(array_keys(ReceiptSettings::PAPERS))],
            'receipt.qr_url'          => ['nullable', 'url:http,https', 'max:'.self::MAX_LINK],
            'receipt.qr_label'        => ['nullable', 'string', 'max:40'],
        ], self::LINK_MESSAGES, [
            'receipt.header_note' => 'Teks atas',
            'receipt.paper'       => 'Ukuran kertas',
            'receipt.qr_url'      => 'Tautan QR',
            'receipt.qr_label'    => 'Keterangan QR',
        ]);

        $tenant->update(['receipt_settings' => $this->normalized()]);
        $this->dispatch('toast', message: 'Tampilan struk & invoice tersimpan');
    }

    /** Langsung tersimpan begitu gambar dipilih, seperti gambar QRIS. */
    public function updatedLogo(): void
    {
        $tenant = TenantContext::current();
        abort_unless(ReceiptSettings::allowed($tenant), 403);

        $this->validate(['logo' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:1024']], [], ['logo' => 'Logo']);

        $old = $tenant->receipt_logo_path;
        $tenant->update(['receipt_logo_path' => $this->logo->store('receipt-logos/'.$tenant->id, 'public')]);
        if ($old) Storage::disk('public')->delete($old);

        $this->logo = null;
        $this->dispatch('toast', message: 'Logo struk tersimpan');
    }

    public function removeLogo(): void
    {
        $tenant = TenantContext::current();
        if ($tenant->receipt_logo_path) {
            Storage::disk('public')->delete($tenant->receipt_logo_path);
            $tenant->update(['receipt_logo_path' => null]);
        }
        $this->dispatch('toast', message: $tenant->logo_path ? 'Struk memakai logo dari profil' : 'Logo struk dihapus');
    }

    /** Isi form dirapikan ke tipe yang benar (dipakai untuk simpan & pratinjau). */
    private function normalized(): array
    {
        $r = array_intersect_key($this->receipt, ReceiptSettings::DEFAULTS) + ReceiptSettings::DEFAULTS;

        foreach (ReceiptSettings::DEFAULTS as $key => $default) {
            $r[$key] = is_bool($default) ? (bool) $r[$key] : trim((string) $r[$key]);
        }
        if (! isset(ReceiptSettings::PAPERS[$r['paper']])) {
            $r['paper'] = ReceiptSettings::DEFAULTS['paper'];
        }

        return $r;
    }

    /** Transaksi contoh untuk pratinjau (tidak disimpan). */
    private function sampleSale(): Sale
    {
        $rows = BusinessType::isFnb(TenantContext::current())
            ? [['Mie Ayam Bakso', 1, 15000], ['Es Teh Manis', 2, 5000]]
            : [['Indomie Goreng', 2, 3500], ['Aqua 600 ml', 1, 4000], ['Gula Pasir 1 kg', 1, 18000]];

        $items = collect($rows)->map(fn ($r) => (new SaleItem)
            ->forceFill(['product_name' => $r[0], 'quantity' => $r[1], 'selling_price' => $r[2], 'subtotal' => $r[1] * $r[2]])
            ->setRelation('modifiers', collect()));
        $total = (int) $items->sum('subtotal');
        $paid = (int) ceil($total / 50000) * 50000;

        return (new Sale)->forceFill([
            'invoice_number' => 'INV-'.now()->format('Ymd').'-0001',
            'created_at'     => now(),
            'total_amount'   => $total,
            'paid_amount'    => $paid,
            'change_amount'  => $paid - $total,
            'payment_method' => 'tunai',
            'points_earned'  => 3,
        ])
            ->setRelation('items', $items)
            ->setRelation('user', auth()->user())
            ->setRelation('customer', (new Customer)->forceFill(['name' => 'Bu Rina']));
    }

    public function with(): array
    {
        $tenant = TenantContext::current();
        // Pratinjau memakai isi form yang belum disimpan, supaya perubahan langsung terlihat.
        // Paket tanpa fitur ini mencetak struk bawaan, jadi pratinjaunya juga struk bawaan.
        $allowed = ReceiptSettings::allowed($tenant);
        $preview = $allowed ? $this->normalized() : ReceiptSettings::DEFAULTS;
        $sale = $this->sampleSale();

        return [
            'allowed' => $allowed,
            'tenant'  => $tenant,
            'sale'    => $sale,
            'preview' => $preview,
            'bill'    => ReceiptController::bill($sale),
            'printLogo' => $allowed && $preview['show_logo'],
            'logoUrl' => ($path = ReceiptSettings::logoPath($tenant)) ? Storage::disk('public')->url($path) : null,
            'logoFromProfile' => ! $tenant->receipt_logo_path && $tenant->logo_path,
            'qrSvg'   => mb_strlen($preview['qr_url']) <= self::MAX_LINK && filter_var($preview['qr_url'], FILTER_VALIDATE_URL) ? ReceiptSettings::qrSvg($preview['qr_url']) : null,
        ];
    }
};
?>

@php
    $toggles = [
        'show_logo'       => ['Logo', 'Kalau mati, nama '.mb_strtolower(BusinessType::term('store')).' yang tampil'],
        'show_address'    => ['Alamat', 'Dari Pengaturan '.mb_strtolower(BusinessType::term('store'))],
        'show_phone'      => ['Nomor HP', 'Dari Pengaturan '.mb_strtolower(BusinessType::term('store'))],
        'show_cashier'    => ['Nama kasir', 'Yang melayani transaksi'],
        'show_customer'   => ['Pelanggan & poin', 'Kalau transaksi memakai pelanggan. Selama masih ada hutang, nama dan sisanya selalu dicetak'],
        'show_item_count' => ['Jumlah barang', 'Total semua barang yang dibeli. Hanya di struk kertas'],
    ];
    $input = 'mt-1 block w-full h-12 rounded-xl border-forest-900/10 bg-white text-[15px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 disabled:bg-canvas disabled:hover:border-forest-900/10';
@endphp

<div class="space-y-4 lg:space-y-5">
    <style>
        @include('receipts.partials.style', ['scope' => '.receipt-preview', 'paper' => $preview['paper']])
        @include('receipts.partials.invoice-style')
    </style>

    {{-- Header --}}
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('more.settings') }}" wire:navigate aria-label="Kembali"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[22px] sm:text-[24px] font-bold tracking-[-0.02em] leading-tight">Tampilan Struk & Invoice</h1>
            <p class="text-[13px] text-forest-900/50">Satu pengaturan untuk struk kertas dan invoice yang dikirim ke pelanggan.</p>
        </div>
    </div>

    @unless($allowed)
        <div class="enter-rise relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5 flex flex-col sm:flex-row sm:items-center gap-4">
            <span class="relative w-11 h-11 shrink-0 rounded-2xl bg-zest text-forest-900 flex items-center justify-center"><x-icon name="lock" class="w-5 h-5" stroke="2" /></span>
            <div class="relative min-w-0 flex-1">
                <div class="font-bold">Atur struk ada di paket berbayar</div>
                <p class="text-[13px] text-white/60">Pasang logo, pilih kertas 58/80 mm, tambah QR, dan atur info yang dicetak. Pesan bawah struk tetap bisa diisi di Pengaturan toko.</p>
            </div>
            <a href="{{ route('more.plan') }}" wire:navigate class="tap relative shrink-0 h-11 px-5 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 text-[14px] font-semibold flex items-center">Lihat paket</a>
        </div>
    @endunless

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        {{-- ===== Form ===== --}}
        <form novalidate wire:submit="save" class="enter-rise [--d:60ms] space-y-4">
            <fieldset @disabled(! $allowed) class="space-y-4 {{ $allowed ? '' : 'opacity-60' }}">
                {{-- Kertas --}}
                <section class="rounded-2xl bg-white border border-forest-900/5 p-5">
                    <h2 class="text-[16px] font-bold">Ukuran kertas<x-ui.req /></h2>
                    <p class="text-[12px] text-forest-900/50">Hanya untuk struk kertas. Samakan dengan printer thermal di {{ mb_strtolower(BusinessType::term('store')) }}.</p>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        @foreach(ReceiptSettings::PAPERS as $val => $label)
                            <label class="relative cursor-pointer">
                                <input type="radio" wire:model.live="receipt.paper" value="{{ $val }}" class="peer sr-only">
                                <span class="h-14 rounded-2xl border border-forest-900/10 flex items-center justify-center gap-2 text-[15px] font-semibold transition
                                             peer-checked:border-forest-900 peer-checked:bg-forest-900 peer-checked:text-white peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50">
                                    {{ $label }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                </section>

                {{-- Kepala struk --}}
                <section class="rounded-2xl bg-white border border-forest-900/5 p-5 space-y-4">
                    <h2 class="text-[16px] font-bold">Kepala struk & invoice</h2>

                    <div class="flex items-center gap-4">
                        <div class="w-20 h-20 shrink-0 rounded-2xl border border-dashed border-forest-900/15 bg-canvas overflow-hidden flex items-center justify-center">
                            @if($logoUrl)
                                <img src="{{ $logoUrl }}" alt="Logo struk" class="w-full h-full object-contain bg-white grayscale">
                            @else
                                <x-icon name="store" class="w-7 h-7 text-forest-900/30" />
                            @endif
                        </div>
                        <div class="min-w-0 space-y-1.5">
                            <div class="text-[14px] font-semibold">Logo</div>
                            <div class="flex items-center gap-2">
                                <label class="tap h-9 px-4 rounded-lg bg-forest-900 text-white hover:bg-forest-800 transition text-[13px] font-semibold inline-flex items-center {{ $allowed ? 'cursor-pointer' : 'pointer-events-none' }}">
                                    {{ $logoFromProfile ? 'Pakai logo lain' : ($logoUrl ? 'Ganti logo' : 'Unggah logo') }}
                                    <input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only">
                                </label>
                                @if($tenant->receipt_logo_path)
                                    <button type="button" wire:click="removeLogo" class="h-9 px-3 rounded-lg text-[13px] font-semibold text-forest-900/55 hover:text-forest-900">{{ $tenant->logo_path ? 'Pakai logo profil' : 'Hapus' }}</button>
                                @endif
                            </div>
                            <div wire:loading wire:target="logo" class="text-[12px] text-forest-900/50">Mengunggah…</div>
                            @error('logo') <span data-error="logo" class="text-rose-600 text-xs font-medium block">{{ $message }}</span> @enderror
                            @if($logoFromProfile)
                                <div class="text-[12px] font-medium text-forest-800">Diambil dari <a href="{{ route('more.settings') }}" wire:navigate class="underline decoration-zest decoration-2 underline-offset-2">profil {{ mb_strtolower(BusinessType::term('store')) }}</a>.</div>
                            @elseif(! $logoUrl)
                                <div class="text-[12px] text-forest-900/60">Atau isi sekali di <a href="{{ route('more.settings') }}" wire:navigate class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-2">profil {{ mb_strtolower(BusinessType::term('store')) }}</a>, struk & invoice ikut memakainya.</div>
                            @endif
                            <div class="text-[11px] text-forest-900/45">Di struk kertas tercetak hitam-putih, di invoice berwarna. Printer Bluetooth (RawBT) mencetak nama usaha tanpa logo. PNG latar putih/transparan, maks. 1 MB.</div>
                        </div>
                    </div>

                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80 flex items-center justify-between">
                            Teks di bawah nama {{ mb_strtolower(BusinessType::term('store')) }}
                            <span class="text-[11px] font-normal text-forest-900/40" x-data x-text="`${$wire.receipt.header_note?.length || 0}/60`"></span>
                        </span>
                        <input type="text" wire:model.live.debounce.300ms="receipt.header_note" maxlength="60" placeholder="Mis. Sedia sembako lengkap & murah" class="{{ $input }}">
                        @error('receipt.header_note') <span data-error="receipt.header_note" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                </section>

                {{-- Info yang dicetak --}}
                <section class="rounded-2xl bg-white border border-forest-900/5 p-5">
                    <h2 class="text-[16px] font-bold">Info yang ditampilkan</h2>
                    <p class="text-[12px] text-forest-900/50">Nomor & tanggal transaksi selalu tampil, untuk bukti kalau ada komplain.</p>
                    <ul class="mt-2 divide-y divide-forest-900/5">
                        @foreach($toggles as $key => [$label, $hint])
                            <li>
                                <label class="py-3 flex items-center justify-between gap-3 cursor-pointer">
                                    <span>
                                        <span class="block text-[14px] font-semibold">{{ $label }}</span>
                                        <span class="block text-[12px] text-forest-900/45">{{ $hint }}</span>
                                    </span>
                                    <span class="relative shrink-0">
                                        <input type="checkbox" wire:model.live="receipt.{{ $key }}" class="peer sr-only">
                                        <span class="block w-11 h-6 rounded-full bg-forest-900/15 peer-checked:bg-forest-900 transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-zest/50"></span>
                                        <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform duration-200 peer-checked:translate-x-5 peer-checked:bg-zest"></span>
                                    </span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </section>

                {{-- QR --}}
                <section class="rounded-2xl bg-white border border-forest-900/5 p-5 space-y-3">
                    <div>
                        <h2 class="text-[16px] font-bold">QR di bagian bawah</h2>
                        <p class="text-[12px] text-forest-900/50">Pembeli scan untuk buka Instagram, WhatsApp, atau ulasan Google Maps {{ mb_strtolower(BusinessType::term('store')) }}.</p>
                    </div>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Tautan</span>
                        <input type="url" wire:model.live.debounce.400ms="receipt.qr_url" placeholder="https://instagram.com/tokoku" class="{{ $input }}">
                        @error('receipt.qr_url') <span data-error="receipt.qr_url" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Keterangan <span class="font-normal text-forest-900/40">(opsional)</span></span>
                        <input type="text" wire:model.live.debounce.300ms="receipt.qr_label" maxlength="40" placeholder="Mis. Ikuti kami di Instagram" class="{{ $input }}">
                        @error('receipt.qr_label') <span data-error="receipt.qr_label" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                </section>

                <p class="px-1 text-[12px] text-forest-900/50">
                    Pesan penutup di bawah struk & invoice diatur di <a href="{{ route('more.settings') }}" wire:navigate class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Pengaturan {{ mb_strtolower(BusinessType::term('store')) }}</a>.
                </p>

                <button type="submit" wire:loading.attr="disabled" wire:target="save"
                        class="tap w-full h-[52px] rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] shadow-xl transition disabled:opacity-60">
                    <span wire:loading.remove wire:target="save">Simpan tampilan</span>
                    <span wire:loading wire:target="save">Menyimpan…</span>
                </button>
            </fieldset>
            {{-- Per HP (localStorage), bukan pengaturan toko: tiap HP kasir bisa punya printer sendiri --}}
            <section x-data="printerSetting" class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <h2 class="text-[16px] font-bold">Printer di HP ini</h2>
                <p class="text-[12px] text-forest-900/50">Hanya untuk HP yang sedang dipakai. Di HP kasir, pilih di bagian atas halaman cetak struk.</p>
                <template x-if="android">
                    <div>
                        <div class="mt-3 grid grid-cols-2 gap-2">
                            @foreach(['browser' => ['Dialog cetak', 'Printer USB/WiFi, atau simpan PDF'], 'rawbt' => ['Printer Bluetooth', 'Langsung cetak lewat RawBT, tanpa logo']] as $mode => [$label, $hint])
                                <button type="button" @click="set('{{ $mode }}')"
                                        class="tap rounded-2xl border px-3 py-3 text-left transition"
                                        :class="mode === '{{ $mode }}' ? 'border-forest-900 bg-forest-900 text-white' : 'border-forest-900/10 hover:border-forest-900/25'">
                                    <span class="block text-[14px] font-semibold">{{ $label }}</span>
                                    <span class="block text-[11px]" :class="mode === '{{ $mode }}' ? 'text-white/60' : 'text-forest-900/45'">{{ $hint }}</span>
                                </button>
                            @endforeach
                        </div>
                        <ol x-show="mode === 'rawbt'" x-cloak class="mt-3 rounded-2xl bg-canvas p-4 space-y-1.5 text-[13px] text-forest-900/70 list-decimal list-inside">
                            <li>Pasang <a href="https://play.google.com/store/apps/details?id=ru.a402d.rawbtprinter" target="_blank" rel="noopener" class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">RawBT</a> dari Play Store (gratis).</li>
                            <li>Nyalakan printer, sambungkan lewat Bluetooth HP, lalu pilih printernya di RawBT.</li>
                            <li>Tombol <b>Cetak</b> di kasir langsung mengirim struk ke printer.</li>
                        </ol>
                        <button type="button" x-show="mode === 'rawbt'" x-cloak @click="testPrint(@js(\App\Support\ReceiptEscPos::testBase64(\App\Support\TenantContext::current())))"
                                class="tap mt-3 w-full h-11 rounded-lg border border-forest-900/15 font-semibold text-[14px] flex items-center justify-center gap-2">
                            <x-icon name="receipt" class="w-4 h-4" /> Cetak tes
                        </button>
                    </div>
                </template>
                <p x-show="! android" x-cloak class="mt-3 text-[13px] text-forest-900/60">Di laptop/komputer struk dicetak lewat dialog cetak browser. Printer Bluetooth langsung tersedia di HP Android.</p>
                <details class="mt-3 rounded-2xl bg-canvas px-4 py-3 text-[13px] text-forest-900/70">
                    <summary class="cursor-pointer font-semibold text-forest-900">Struk keluar kosong, terpotong, atau tidak tercetak?</summary>
                    <ul class="mt-2 space-y-1.5 list-disc list-inside">
                        <li><b>Kertas keluar kosong:</b> gulungan kertas thermal terbalik. Balik gulungannya; sisi yang mengilap menghadap kepala cetak.</li>
                        <li><b>Baris angka di struk tes turun baris:</b> ukuran kertas salah. Ganti 58/80 mm di atas, lalu simpan.</li>
                        <li><b>Tidak tercetak sama sekali:</b> pastikan printer menyala dan sudah dipilih di RawBT. Matikan lalu nyalakan Bluetooth HP, lalu coba Cetak tes lagi.</li>
                        <li><b>Huruf aneh/acak:</b> di pengaturan RawBT, pilih jenis printer ESC/POS.</li>
                        <li>Masih bermasalah? <a href="{{ route('support', ['dari' => '/lainnya/struk']) }}" class="font-semibold text-forest-900 underline decoration-zest decoration-2 underline-offset-4">Laporkan ke tim Tosellba</a>, sebutkan merek printernya.</li>
                    </ul>
                </details>
            </section>
        </form>

        {{-- ===== Pratinjau ===== --}}
        <aside class="enter-rise [--d:120ms] lg:sticky lg:top-[var(--pos-top,4.5rem)]">
            <div x-data="{ view: 'struk' }" class="relative overflow-hidden rounded-2xl bg-forest-900 px-4 pt-5 pb-8">
                <div class="relative flex items-center justify-between text-white">
                    <span class="text-[13px] font-semibold">Pratinjau</span>
                    <div class="flex p-1 rounded-lg bg-white/10 text-[12.5px] font-semibold" role="group" aria-label="Pilih pratinjau">
                        @foreach(['struk' => 'Struk '.$preview['paper'].' mm', 'invoice' => 'Invoice'] as $view => $label)
                            <button type="button" @click="view = '{{ $view }}'" :aria-pressed="view === '{{ $view }}'"
                                    class="h-8 px-3.5 rounded-lg transition" :class="view === '{{ $view }}' ? 'bg-zest text-forest-900' : 'text-white/70 hover:text-white'">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                @unless($allowed)<p class="mt-3 text-[12px] text-white/60">Seperti ini struk dan invoice yang tercetak di paket Anda sekarang. Pengaturan di halaman ini baru dipakai di paket berbayar.</p>@endunless
                <div x-show="view === 'struk'" class="relative mt-4 flex justify-center">
                    <div class="receipt-preview max-w-full overflow-x-auto [scrollbar-width:none]">
                        <div class="receipt shadow-2xl" wire:loading.class="opacity-60" wire:target="receipt">
                            @include('receipts.partials.body', ['receipt' => $preview, 'logoUrl' => $printLogo ? $logoUrl : null])
                        </div>
                    </div>
                </div>
                <div x-show="view === 'invoice'" x-cloak class="relative mt-4">
                    <div class="overflow-x-auto [scrollbar-width:none]" wire:loading.class="opacity-60" wire:target="receipt">
                        @include('receipts.partials.invoice-body', ['receipt' => $preview, 'logo' => $printLogo ? $logoUrl : null])
                    </div>
                    <p class="mt-4 text-center text-[12px] text-white/55">Buka dari detail transaksi, tombol Invoice. Bisa dikirim sebagai gambar atau PDF.</p>
                </div>
            </div>
        </aside>
    </div>
</div>

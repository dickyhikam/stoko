<?php

use App\Models\Product;
use App\Models\SalesChannel;
use App\Support\Limits;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Harga Ojol')]
class extends Component
{
    /** Harga pas satu menu di aplikasi ojol. */
    private const MAX_PRICE = 10_000_000;

    /** @var array<string, array{is_active:bool, markup_percent:int|string, round_to:int|string}> */
    public array $form = [];

    public function mount(): void
    {
        foreach (SalesChannel::forTenant() as $code => $c) {
            $this->form[$code] = ['is_active' => $c->is_active, 'markup_percent' => $c->markup_percent, 'round_to' => $c->round_to];
        }
    }

    public function saveChannel(string $code): void
    {
        abort_unless(array_key_exists($code, SalesChannel::CODES), 404);

        $this->validate([
            "form.$code.markup_percent" => ['required', 'integer', 'min:0', 'max:100'],
            "form.$code.round_to"       => ['required', 'in:'.implode(',', SalesChannel::ROUNDING)],
        ], [], ["form.$code.markup_percent" => 'Kenaikan', "form.$code.round_to" => 'Pembulatan']);

        SalesChannel::forTenant()[$code]->update([
            'is_active'      => (bool) $this->form[$code]['is_active'],
            'markup_percent' => (int) $this->form[$code]['markup_percent'],
            'round_to'       => (int) $this->form[$code]['round_to'],
        ]);
        $this->dispatch('toast', message: 'Harga '.SalesChannel::label($code).' disimpan');
    }

    /** Harga pas satu menu di satu kanal. Kosong = kembali ikut kenaikan persen. */
    public function setPrice(int $productId, string $code, ?string $value): void
    {
        abort_unless(array_key_exists($code, SalesChannel::CODES), 404);
        $product = Product::findOrFail($productId); // tenant-scoped

        $field = "price.{$product->id}.{$code}";
        $this->resetErrorBag($field);
        $price = (int) preg_replace('/\D/', '', (string) $value);
        if ($price > self::MAX_PRICE) {
            $this->addError($field, 'Paling banyak Rp '.Limits::show(self::MAX_PRICE).'. Belum disimpan.');
            return;
        }

        $name = SalesChannel::label($code);
        if ($price <= 0) {
            $product->channelPrices()->where('channel', $code)->delete();
            $this->dispatch('toast', message: "Harga {$name} {$product->name} kembali ikut kenaikan persen");
            return;
        }
        $product->channelPrices()->updateOrCreate(['channel' => $code], ['price' => $price]);
        $this->dispatch('toast', message: "Harga {$name} {$product->name} disimpan: Rp ".Limits::show($price));
    }

    public function with(): array
    {
        $channels = SalesChannel::forTenant();

        return [
            'channels' => $channels,
            'active'   => $channels->filter->is_active,
            'products' => Product::active()->with(['category:id,name', 'channelPrices'])->orderBy('name')->get()
                ->groupBy(fn ($p) => $p->category?->name ?? 'Lainnya'),
        ];
    }
};
?>

@php $rp = fn ($n) => 'Rp '.number_format((int) $n, 0, ',', '.'); @endphp

<div class="space-y-5">
    <div class="flex items-center gap-2">
        <a href="{{ route('products') }}" wire:navigate class="tap w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <h1 class="text-[24px] font-bold tracking-[-0.02em]">Harga Ojol</h1>
    </div>

    <p class="text-[13px] text-forest-900/60">
        Saat kasir memilih <b>Ojol</b>, harga menu otomatis naik sesuai pengaturan di bawah. Pilihan (topping, level) ikut naik dengan persen yang sama.
        Komisi ojol biasanya sekitar 20%; supaya hasil bersih sama, naikkan sekitar <b>25%</b>.
    </p>

    {{-- ===== Pengaturan per kanal ===== --}}
    <div class="grid sm:grid-cols-3 gap-3">
        @foreach($channels as $code => $c)
            @php $f = $form[$code]; @endphp
            <form novalidate wire:key="ch-{{ $code }}" wire:submit="saveChannel('{{ $code }}')"
                  class="rounded-2xl bg-white border p-4 space-y-3 transition {{ $c->is_active ? 'border-forest-900/20' : 'border-forest-900/5' }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="font-bold text-[16px]">{{ $c->name }}</span>
                    <label class="flex items-center gap-2 text-[13px] cursor-pointer">
                        <input type="checkbox" wire:model="form.{{ $code }}.is_active" class="w-[18px] h-[18px] rounded-md border-forest-900/20 text-forest-900 focus:ring-zest focus:ring-offset-0">
                        Aktif
                    </label>
                </div>
                <label class="block">
                    <span class="text-[12px] font-semibold text-forest-900/70">Naik<x-ui.req /></span>
                    <div class="mt-1 relative">
                        <input type="number" min="0" max="100" wire:model.live.debounce.300ms="form.{{ $code }}.markup_percent"
                               class="w-full h-11 pr-9 rounded-xl border-forest-900/10 bg-white transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm">
                        <span class="absolute right-3.5 top-1/2 -translate-y-1/2 text-sm text-muted">%</span>
                    </div>
                    @error("form.$code.markup_percent") <span data-error="{{ "form.$code.markup_percent" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="text-[12px] font-semibold text-forest-900/70">Bulatkan harga per menu ke atas<x-ui.req /></span>
                    <x-ui.select wire:model.live="form.{{ $code }}.round_to" wrapper="mt-1" class="h-11 text-sm"
                                 :options="collect(\App\Models\SalesChannel::ROUNDING)->mapWithKeys(fn ($r) => [$r => 'Kelipatan '.number_format($r, 0, ',', '.')])->all()" />
                </label>
                {{-- Contoh mengikuti isian (belum disimpan). Dibulatkan per menu: total pesanan ojol = jumlah harga menu,
                     sama seperti yang tampil di aplikasi ojol, jadi totalnya otomatis ikut bulat. --}}
                @php $preview = (new \App\Models\SalesChannel)->forceFill(['markup_percent' => (int) $f['markup_percent'], 'round_to' => (int) $f['round_to']]); @endphp
                <div class="rounded-xl bg-canvas px-3 py-2 text-[12px] text-forest-900/60 space-y-0.5">
                    @foreach([12000, 15500] as $ex)
                        <div class="flex justify-between"><span>{{ $rp($ex) }}</span><span>→ <b class="text-forest-900">{{ $rp($preview->markup($ex)) }}</b></span></div>
                    @endforeach
                    <div class="pt-1 text-[11px] text-forest-900/45">Dibulatkan per menu, jadi total pesanan otomatis ikut bulat dan sama dengan di aplikasi ojol.</div>
                </div>
                <button type="submit" class="tap w-full h-10 rounded-xl bg-forest-900 text-white text-sm font-semibold hover:bg-forest-800 transition">Simpan</button>
            </form>
        @endforeach
    </div>

    {{-- ===== Harga per menu ===== --}}
    <section class="rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)] overflow-hidden">
        <div class="px-4 py-3 border-b border-line">
            <div class="font-semibold">Harga per menu</div>
            <p class="text-xs text-muted mt-0.5">Kosongkan = ikut kenaikan persen (angka abu-abu). Isi angka kalau harga di aplikasi ojol berbeda; tersimpan begitu Anda pindah ke kotak lain.</p>
        </div>

        @if($active->isEmpty())
            <div class="px-4 py-6 text-sm text-muted text-center">Aktifkan minimal satu kanal ojol di atas.</div>
        @else
            @foreach($products as $category => $items)
                <div class="px-4 pt-3 pb-1 text-[11px] font-bold uppercase tracking-wide text-forest-900/45">{{ $category }}</div>
                <ul class="divide-y divide-forest-900/5">
                    @foreach($items as $p)
                        @php $overrides = $p->channelPrices->pluck('price', 'channel'); @endphp
                        <li wire:key="cp-{{ $p->id }}" class="px-4 py-3 sm:flex sm:items-center sm:gap-4">
                            <div class="min-w-0 sm:flex-1">
                                <div class="font-medium truncate">{{ $p->name }}</div>
                                <div class="text-xs text-muted">Harga kasir {{ $rp($p->selling_price) }}</div>
                            </div>
                            <div class="mt-2 sm:mt-0 grid gap-2" style="grid-template-columns: repeat({{ $active->count() }}, minmax(0, 1fr))">
                                @foreach($active as $code => $c)
                                    <label class="block sm:w-32">
                                        <span class="text-[10px] font-semibold text-forest-900/50">{{ $c->name }}</span>
                                        <input type="text" inputmode="numeric" value="{{ isset($overrides[$code]) ? number_format($overrides[$code], 0, ',', '.') : '' }}"
                                               x-on:input="$el.value = $el.value.replace(/\D/g, '').replace(/\B(?=(\d{3})+$)/g, '.')"
                                               placeholder="{{ number_format($c->markup((int) $p->selling_price), 0, ',', '.') }}"
                                               wire:change="setPrice({{ $p->id }}, '{{ $code }}', $event.target.value)"
                                               class="w-full h-10 rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50 text-sm text-right {{ isset($overrides[$code]) ? 'font-semibold' : '' }}">
                                        @error("price.{$p->id}.{$code}") <span data-error="{{ "price.{$p->id}.{$code}" }}" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                                    </label>
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </section>
</div>

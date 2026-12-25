<?php

use App\Models\Ingredient;
use App\Services\StockControlService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Hitung Sisa Bahan')]
class extends Component
{
    /** @var array<int, ?int> [ingredient_id => hitungan fisik]; kosong = tidak ikut dihitung */
    public array $counted = [];
    public string $note = '';
    public bool $onlyUsed = true;   // tampilkan bahan yang dipakai hari ini dulu

    public function sameAsSystem(int $id): void
    {
        // Stok minus = terjual lebih banyak dari yang dicatat; isi sebenarnya paling sedikit 0
        $this->counted[$id] = max(0, (int) Ingredient::findOrFail($id)->stock);
        $this->resetErrorBag('counted.'.$id);
    }

    public function save(StockControlService $service): void
    {
        $this->validate(['counted.*' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'note' => ['nullable', 'string', 'max:200']],
            [], ['counted.*' => 'Hitungan']);

        try {
            $count = $service->recordCount($this->counted, $this->note);
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }

        $loss = $count->loss_value;
        session()->flash('toast', [
            'message' => 'Sisa tercatat · '.match (true) {
                $loss < 0 => 'susut Rp '.number_format(-$loss, 0, ',', '.'),
                $count->items->contains(fn ($i) => $i->difference() > 0) => 'ada bahan yang lebih dari catatan',
                $count->items->contains(fn ($i) => $i->difference() < 0) => 'ada bahan yang kurang, harganya belum diisi',
                default => 'semua cocok',
            },
            'type' => $loss < 0 ? 'warning' : 'success',
        ]);
        $this->redirectRoute('fnb.counts', navigate: true);
    }

    public function with(): array
    {
        $used = app(StockControlService::class)->usedToday();
        $ingredients = Ingredient::orderBy('name')->get();
        if ($this->onlyUsed && $used !== []) {
            $ingredients = $ingredients->filter(fn ($i) => isset($used[$i->id]) || ($this->counted[$i->id] ?? null) !== null)->values();
        }

        return [
            'ingredients' => $ingredients,
            'used'        => $used,
            'hasUsed'     => $used !== [],
            'storeroom'   => \App\Support\Storeroom::enabled(),
        ];
    }
};
?>

@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $rp = fn ($n) => 'Rp '.number_format(abs((int) $n), 0, ',', '.');
    $filled = collect($counted)->filter(fn ($v) => $v !== null && $v !== '');
    $dec = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    // Yang kurang dan yang lebih dipisah: beras lebih tidak menutupi ayam yang hilang
    $less = $more = 0;
    foreach ($ingredients as $ing) {
        if (isset($counted[$ing->id]) && $counted[$ing->id] !== '') {
            $value = (int) round(((int) $counted[$ing->id] - $ing->stock) * $ing->unitCost());
            $value < 0 ? $less -= $value : $more += $value;
        }
    }
@endphp

<form novalidate wire:submit="save" class="space-y-4">
    <div class="enter-fade flex items-center gap-3">
        <a href="{{ route('fnb.counts') }}" wire:navigate aria-label="Kembali"
           class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div class="min-w-0">
            <h1 class="text-[22px] sm:text-[26px] font-bold tracking-[-0.02em] leading-tight">Hitung Sisa Bahan</h1>
            <p class="text-[13px] text-forest-900/50">Timbang/hitung sisa di {{ $storeroom ? 'dapur' : 'warung' }}, lalu isi. Yang dikosongkan tidak ikut dihitung.</p>
        </div>
    </div>

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            <div class="px-5 pt-4 pb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-[15px] font-bold">{{ $onlyUsed && $hasUsed ? 'Bahan yang terpakai hari ini' : 'Semua bahan' }}</h2>
                @if($hasUsed)
                    <button type="button" wire:click="$toggle('onlyUsed')" class="text-[12px] font-semibold text-forest-900/55 hover:text-forest-900">{{ $onlyUsed ? 'Tampilkan semua bahan' : 'Hanya yang terpakai hari ini' }}</button>
                @endif
            </div>
            <div class="hidden sm:grid grid-cols-[minmax(0,1fr)_96px_150px_92px] gap-3 px-5 pb-2 text-[11px] font-semibold uppercase tracking-wide text-forest-900/45">
                <span>Bahan</span><span class="text-right">Seharusnya</span><span>Sisa dihitung</span><span class="text-right">Selisih</span>
            </div>
            <ul class="divide-y divide-forest-900/5">
                @forelse($ingredients as $ing)
                    @php
                        $c = $counted[$ing->id] ?? null;
                        $has = $c !== null && $c !== '';
                        $diff = $has ? (int) $c - $ing->stock : null;
                    @endphp
                    <li wire:key="cnt-{{ $ing->id }}" class="px-5 py-3 grid grid-cols-2 sm:grid-cols-[minmax(0,1fr)_96px_150px_92px] gap-x-3 gap-y-2 items-center">
                        <div class="col-span-2 sm:col-span-1 min-w-0">
                            <div class="text-[14px] font-semibold leading-snug">{{ $ing->name }}</div>
                            <div class="hidden sm:block text-[12px] text-forest-900/60">Terpakai {{ $dec($used[$ing->id] ?? 0) }} {{ $ing->unit }}</div>
                            <div class="sm:hidden text-[12px] text-forest-900/45">Rp {{ rtrim(rtrim(number_format($ing->unitCost(), 1, ',', '.'), '0'), ',') }}/{{ $ing->unit }}</div>
                        </div>
                        <div class="sm:hidden text-[13px] text-forest-900/60"><span class="text-[11px] text-forest-900/45">Terpakai </span>{{ $dec($used[$ing->id] ?? 0) }} {{ $ing->unit }}</div>
                        <div class="text-[13px] sm:text-right font-semibold"><span class="sm:hidden text-[11px] font-normal text-forest-900/45">Seharusnya </span>{{ $num($ing->stock) }} {{ $ing->unit }}</div>
                        <div class="flex items-center gap-1.5">
                            <div class="flex-1 min-w-0"><x-ui.number-input aria-label="Jumlah fisik {{ $ing->name }}" wireModel="counted.{{ $ing->id }}" nullable :suffix="$ing->unit" placeholder="—" /></div>
                            <button type="button" wire:click="sameAsSystem({{ $ing->id }})" title="Sama dengan sistem" aria-label="Sama dengan sistem"
                                    class="tap w-10 h-10 shrink-0 rounded-xl bg-canvas hover:bg-zest-soft text-forest-900/60 flex items-center justify-center transition">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            </button>
                        </div>
                        @error('counted.'.$ing->id) <div data-error="counted.{{ $ing->id }}" class="col-span-2 sm:col-span-full sm:order-last text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
                        <div class="sm:text-right">
                            @if($has)
                                <span class="inline-flex h-7 px-2.5 rounded-lg text-[12px] font-bold items-center {{ $diff === 0 ? 'bg-zest-soft text-forest-800' : ($diff < 0 ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-700') }}">
                                    {{ $diff === 0 ? 'Cocok' : ($diff > 0 ? '+' : '−').$num(abs($diff)).' '.$ing->unit }}
                                </span>
                            @else
                                <span class="text-[12px] text-forest-900/30">belum diisi</span>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-5 py-10 text-center text-[14px] text-forest-900/50">Belum ada bahan.</li>
                @endforelse
            </ul>
        </section>

        <aside class="enter-rise [--d:80ms] lg:sticky lg:top-[var(--pos-top,4.5rem)] relative overflow-hidden rounded-2xl bg-forest-900 text-white p-5">
            <div class="relative">
                <div class="text-[12px] text-white/55">Susut / terbuang</div>
                <div class="mt-1 text-[32px] font-extrabold tracking-[-0.03em] leading-none {{ $less > 0 ? 'text-rose-300' : '' }}">
                    <span class="text-[15px] {{ $less > 0 ? 'text-rose-300' : 'text-zest' }} align-top mr-1">{{ $less > 0 ? '−Rp' : 'Rp' }}</span>{{ $num($less) }}
                </div>
                @if($more > 0)<div class="mt-2 text-[13px] font-semibold text-white/80">Lebih dari catatan {{ $rp($more) }}</div>@endif
                <div class="mt-2 text-[12px] text-white/50">{{ $filled->count() }} bahan dihitung</div>
                <input aria-label="Catatan hitung sisa" type="text" wire:model.blur="note" maxlength="200" placeholder="Catatan, mis. tutup malam · ayam basi 200 g"
                       class="mt-4 w-full h-11 rounded-xl border-white/10 bg-white/[0.08] text-white text-[13px] placeholder:text-white/35 focus:border-zest focus:ring-2 focus:ring-zest/40">
                <button type="submit" wire:loading.attr="disabled" wire:target="save" @disabled($filled->isEmpty())
                        class="tap mt-3 w-full h-12 rounded-lg bg-zest hover:bg-zest-hover text-forest-900 font-semibold text-[15px] transition disabled:opacity-50">Simpan hitungan</button>
                <p class="mt-2.5 text-[11px] text-white/45">Stok {{ $storeroom ? 'dapur ' : '' }}disamakan dengan hitungan. Yang kurang dicatat sebagai susut. Yang lebih biasanya belanja yang belum dicatat.</p>
            </div>
        </aside>
    </div>
</form>

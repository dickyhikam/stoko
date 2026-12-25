<?php

use App\Models\Product;
use App\Models\StockOpname;
use App\Services\StockDocumentService;
use App\Support\Limits;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Mulai Opname')]
class extends Component
{
    public string $note = '';

    /**
     * @var array<int, array{product_id:int,name:string,expected:int,actual:int,counted:bool}>
     * counted false = jumlah fisik belum diisi: actual disamakan dengan expected, jadi selisihnya nol.
     * Terkunci: diubah hanya lewat addProduct/addAll/setActual/removeItem, yang membatasi angkanya.
     */
    #[Locked]
    public array $items = [];

    /** Draft yang sedang diubah; null = dokumen baru. */
    #[Locked]
    public ?int $editingId = null;

    public function mount(?int $id = null): void
    {
        if (! $id) {
            return;
        }
        $doc = StockOpname::with('items')->findOrFail($id);
        abort_unless($doc->status === 'draft', 404);
        $this->editingId = $doc->id;
        $this->note = (string) $doc->note;
        // Stok sistem saat dihitung dipertahankan: yang diterapkan nanti selisihnya
        $this->items = $doc->items->map(fn ($it) => [
            'product_id' => $it->product_id, 'name' => $it->product_name, 'expected' => (int) $it->expected_stock, 'actual' => (int) $it->actual_stock, 'counted' => (bool) $it->counted,
        ])->values()->all();
    }

    /**
     * Kotak "Cari / scan" dijawab sebagai data, bukan dengan mengirim ulang halaman:
     * daftar opname bisa ratusan baris, dan pencarian dipakai untuk tiap barang yang dihitung.
     *
     * @return array<int, array{id:int,name:string,stock:int,unit:string,active:bool}>
     */
    #[Renderless]
    public function find(string $q): array
    {
        return $this->results($q)->map(fn (Product $p) => [
            'id' => $p->id, 'name' => $p->name, 'stock' => (int) $p->stock, 'unit' => (string) $p->unit, 'active' => (bool) $p->is_active,
        ])->all();
    }

    /** Enter setelah scan: barcode yang persis cocok, atau satu-satunya hasil. Null = harus dipilih sendiri dari daftar. */
    #[Renderless]
    public function pick(string $q): ?int
    {
        $q = trim($q);
        if ($q === '') {
            return null;
        }
        $hit = Product::where('barcode', $q)->first();
        if (! $hit) {
            $found = $this->results($q);
            $hit = $found->count() === 1 ? $found->first() : null;
        }

        return $hit?->id;
    }

    /** Barang nonaktif ikut dicari (paling bawah): stoknya tetap bisa datang atau dihitung. */
    private function results(string $q)
    {
        $q = trim($q);

        return $q === '' ? collect() : Product::where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('barcode', $q))
            ->orderByDesc('is_active')->orderBy('name')->limit(8)->get();
    }

    /** Barang yang sudah ada di daftar tidak ditambah lagi: layar dibawa ke barisnya, tanpa mengirim ulang daftar. */
    public function addProduct(int $id): void
    {
        $p = Product::find($id);
        if (! $p) return;

        if (in_array($p->id, array_column($this->items, 'product_id'), true)) {
            $this->skipRender();
        } else {
            $this->items[] = $this->row($p);
        }
        $this->dispatch('opname-jump', id: $p->id);
    }

    /** Hanya barang yang stoknya dihitung; yang "Hitung stok"-nya mati tetap bisa dicari satu per satu. */
    public function addAll(): void
    {
        $existingIds = array_column($this->items, 'product_id');
        $added = 0;
        foreach (Product::active()->where('track_stock', true)->orderBy('name')->get() as $p) {
            if (in_array($p->id, $existingIds, true)) continue;
            $this->items[] = $this->row($p);
            $added++;
        }
        $this->dispatch('toast', message: $added > 0 ? $added.' barang dimuat. Isi jumlah fisiknya satu per satu.' : 'Semua barang aktif sudah ada di daftar', type: $added > 0 ? 'success' : 'warning');
    }

    /** Baris baru belum dihitung: kotaknya kosong sampai diisi, supaya yang terlewat kelihatan. */
    private function row(Product $p): array
    {
        return ['product_id' => $p->id, 'name' => $p->name, 'expected' => (int) $p->stock, 'actual' => (int) $p->stock, 'counted' => false];
    }

    /**
     * Tanpa kirim ulang halaman: selisih dan ringkasannya dihitung di browser (lihat `mark()`).
     * Kotak dikosongkan = belum dihitung lagi.
     */
    #[Renderless]
    public function setActual(int $idx, int|string $value): void
    {
        if (! isset($this->items[$idx])) return;
        $digits = preg_replace('/\D/', '', (string) $value);   // "1.200" = seribu dua ratus
        $this->items[$idx]['counted'] = $digits !== '';
        $this->items[$idx]['actual'] = $digits === '' ? $this->items[$idx]['expected'] : min(Limits::STOCK, (int) $digits);
    }

    public function removeItem(int $idx): void
    {
        if (! isset($this->items[$idx])) return;
        array_splice($this->items, $idx, 1);
        $this->items = array_values($this->items);
    }

    public function save(StockDocumentService $docs, string $action = 'post'): void
    {
        if (empty($this->items)) {
            $this->dispatch('toast', message: 'Belum ada item', type: 'warning');
            return;
        }
        if ($action === 'post' && ! in_array(true, array_column($this->items, 'counted'), true)) {
            $this->dispatch('toast', message: 'Belum ada barang yang dihitung. Isi jumlah fisiknya dulu.', type: 'warning');
            return;
        }
        $this->validate(['note' => ['nullable', 'string', 'max:200']]);

        $opname = DB::transaction(function () use ($docs) {
            if ($this->editingId) {
                $opname = StockOpname::whereKey($this->editingId)->lockForUpdate()->first();
                if ($opname?->status !== 'draft') {
                    return null;
                }
                $opname->update(['note' => $this->note ?: null]);
                $opname->items()->delete();
            } else {
                $opname = StockOpname::create(['reference_number' => $docs->nextNumber(StockOpname::class, 'SO'), 'user_id' => Auth::id(), 'note' => $this->note ?: null, 'status' => 'draft']);
            }
            foreach ($this->items as $it) {
                $opname->items()->create([
                    'product_id'     => $it['product_id'],
                    'product_name'   => $it['name'],
                    'expected_stock' => $it['expected'],
                    'actual_stock'   => $it['actual'],
                    'difference'     => (int) $it['actual'] - (int) $it['expected'],
                    'counted'        => (bool) $it['counted'],
                ]);
            }

            return $opname;
        });
        if (! $opname) {
            $this->dispatch('toast', message: 'Opname ini sudah tidak berstatus draft', type: 'warning');
            return;
        }
        if ($action === 'post') {
            $docs->postOpname($opname);
        }

        $this->dispatch('toast', message: $action === 'post' ? 'Opname disimpan & stok disesuaikan' : 'Opname disimpan sebagai draft');
        $this->redirectRoute('opname.show', ['id' => $opname->id], navigate: true);
    }

};
?>

@php
    $field = 'rounded-xl border-forest-900/10 bg-white placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $card = 'rounded-2xl bg-white border border-forest-900/5 shadow-[0_1px_2px_rgba(12,38,41,0.04)]';
    $state = fn ($i) => ! $i['counted'] ? 'todo' : ($i['actual'] > $i['expected'] ? 'plus' : ($i['actual'] < $i['expected'] ? 'minus' : 'same'));
    $n = array_merge(['plus' => 0, 'minus' => 0, 'same' => 0, 'todo' => 0], array_count_values(array_map($state, $items)));
    $askPost = 'Posting opname ini? Stok sistem langsung disesuaikan.';
@endphp

{{-- Jumlah fisik disimpan tanpa mengirim ulang halaman, jadi selisih per baris dan ringkasannya dihitung di sini. --}}
<div class="space-y-5 pb-36 lg:pb-0"
     x-data="{
        n: @js($n),
        q: '',
        hits: null,   // null = belum mencari
        async lookup() {
            const q = this.q.trim();
            if (q === '') { this.hits = null; return }
            const found = await $wire.find(q);
            if (q === this.q.trim()) this.hits = found;   // jawaban untuk ketikan lama dibuang
        },
        async enter() {
            const q = this.q.trim();
            if (q === '') return;
            const id = await $wire.pick(q);
            id === null ? $store.toast.push('Pilih barangnya dari daftar', 'warning') : this.choose(id);
        },
        listed(id) { return !! $wire.$el.querySelector('[data-op-row=\'' + id + '\']') },
        choose(id) {
            const there = this.listed(id);
            this.q = ''; this.hits = null;
            there ? this.jump(id) : $wire.addProduct(id);
        },
        mark(row) {
            const d = row.querySelector('input').value.replace(/\D/g, '');
            const diff = Number(d) - Number(row.dataset.expected);
            row.dataset.state = d === '' ? 'todo' : (diff > 0 ? 'plus' : (diff < 0 ? 'minus' : 'same'));
            row.querySelector('[data-op-diff]').textContent = d === '' ? 'Belum' : (diff > 0 ? '+' : (diff < 0 ? '-' : '')) + new Intl.NumberFormat('id-ID').format(Math.abs(diff));
            this.tally();
        },
        tally() {
            const n = { plus: 0, minus: 0, same: 0, todo: 0 };
            $wire.$el.querySelectorAll('[data-op-row]').forEach(r => n[r.dataset.state]++);
            this.n = n;
        },
        jump(id) {
            this.$nextTick(() => {
                const row = $wire.$el.querySelector('[data-op-row=\'' + id + '\']');
                if (! row) return;
                row.scrollIntoView({ block: 'center' });
                row.classList.add('ring-2', 'ring-forest-900');
                setTimeout(() => row.classList.remove('ring-2', 'ring-forest-900'), 1800);
                const box = row.querySelector('input');
                box.focus({ preventScroll: true });
                box.select();
                this.tally();
            });
        },
        askPost() {
            return this.n.todo > 0 ? this.n.todo + ' barang belum dihitung, stoknya tidak diubah. Posting opname ini?' : @js($askPost);
        },
     }"
     x-on:opname-jump.window="jump($event.detail.id)">
    <div class="flex items-center gap-3">
        <a href="{{ route('opname') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">{{ $editingId ? 'Ubah Draft Opname' : 'Mulai Opname' }}</h1>
            <p class="text-[13px] text-forest-900/50">Isi <b class="text-forest-900">jumlah fisik</b> tiap barang. Saat diposting, stok barang yang sudah diisi disesuaikan; yang masih kosong tidak diubah.</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_320px] gap-5 items-start">
        <section class="{{ $card }} p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">1</span>
                    <div>
                        <div class="font-semibold text-[15px]">Hitung barang</div>
                        <div class="text-[12px] text-forest-900/50">Cari atau scan satu per satu, atau muat semua barang aktif.</div>
                    </div>
                </div>
                <button wire:click="addAll" type="button" wire:confirm="Muat semua barang aktif ke opname?"
                        class="tap h-9 px-3.5 rounded-xl bg-canvas hover:bg-forest-900/[0.06] transition text-[12px] font-semibold inline-flex items-center gap-1.5">
                    <x-icon name="layers" class="w-4 h-4" /> Muat semua
                </button>
            </div>

            <div class="relative mt-4">
                <x-icon name="search" class="w-[18px] h-[18px] text-forest-900/40 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="text" x-ref="opSearch" x-model="q" x-on:input.debounce.250ms="lookup()" x-on:keydown.enter.prevent="enter()" placeholder="Cari / scan barang…" aria-label="Cari atau scan barang" autocomplete="off" class="w-full h-12 pl-11 pr-4 {{ $field }}">
            </div>

            {{-- Hasil cari digambar di browser dari jawaban find(): daftar opname di bawah tidak ikut dikirim ulang --}}
            <div x-show="hits !== null && q.trim() !== ''" x-cloak class="mt-2 rounded-2xl border border-forest-900/10 bg-white shadow-xl divide-y divide-forest-900/5 overflow-hidden">
                <template x-for="h in (hits ?? [])" :key="h.id">
                    <button x-on:click="choose(h.id)" type="button" class="tap w-full text-left px-4 py-3 flex items-center justify-between gap-3 hover:bg-zest-soft/50 transition">
                        <span class="min-w-0">
                            <span class="block text-[14px] font-semibold truncate"><span x-text="h.name"></span><span x-show="! h.active" class="ml-1.5 text-[11px] font-medium text-forest-900/50">Nonaktif</span></span>
                            <span class="block text-[12px] text-forest-900/50" x-text="'Stok sistem ' + h.stock + ' ' + h.unit"></span>
                        </span>
                        <span x-show="listed(h.id)" class="shrink-0 h-8 px-3 rounded-lg bg-canvas text-forest-900 text-[12px] font-semibold flex items-center">Ke barisnya</span>
                        <span x-show="! listed(h.id)" class="shrink-0 h-8 px-3 rounded-lg bg-forest-900 text-white text-[12px] font-semibold flex items-center gap-1"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.6" /> Tambah</span>
                    </button>
                </template>
                <div x-show="hits !== null && hits.length === 0" class="px-4 py-6 text-center text-forest-900/50 text-sm">Tidak ada barang cocok.</div>
            </div>

            <div class="mt-5 flex items-center justify-between">
                <span class="shrink-0 text-[13px] font-semibold text-forest-900/70">Daftar opname</span>
                <span class="flex items-center gap-1.5 whitespace-nowrap">
                    <span x-show="n.todo > 0" @if($n['todo'] === 0) style="display:none" @endif data-op-todo class="text-[12px] font-semibold px-2 py-0.5 rounded-lg bg-amber-50 text-amber-800"><span x-text="n.todo">{{ $n['todo'] }}</span> belum<span class="max-[399px]:sr-only"> dihitung</span></span>
                    <span class="text-[12px] font-semibold px-2 py-0.5 rounded-lg bg-canvas text-forest-900/60">{{ count($items) }} barang</span>
                </span>
            </div>
            @if(count($items) === 0)
                <div class="mt-2 rounded-2xl border border-dashed border-forest-900/15 p-8 text-center">
                    <div class="mx-auto w-12 h-12 rounded-2xl bg-canvas text-forest-900/50 flex items-center justify-center"><x-icon name="clipboard" class="w-5 h-5" /></div>
                    <div class="mt-2 text-[13px] font-semibold">Belum ada barang</div>
                    <div class="text-[12px] text-forest-900/50">Cari barang atau tekan "Muat semua".</div>
                </div>
            @else
                <ul class="mt-2 space-y-2">
                    @foreach($items as $idx => $it)
                        @php $diff = $it['actual'] - $it['expected']; @endphp
                        <li wire:key="op-{{ $it['product_id'] }}" data-op-row="{{ $it['product_id'] }}" data-expected="{{ $it['expected'] }}" data-state="{{ $state($it) }}"
                            x-on:input="mark($el)" class="group rounded-2xl bg-canvas/60 border border-forest-900/5 p-3 transition-shadow">
                            {{-- HP: nama di baris pertama, jumlah & selisih di baris kedua --}}
                            <div class="grid grid-cols-[32px_minmax(0,1fr)_32px] sm:flex items-center gap-x-3 gap-y-2">
                                <span class="w-8 h-8 shrink-0 rounded-lg bg-white font-bold text-[12px] flex items-center justify-center">{{ mb_strtoupper(mb_substr($it['name'], 0, 1)) }}</span>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[14px] font-semibold truncate">{{ $it['name'] }}</div>
                                    <div class="text-[12px] text-forest-900/50">Sistem: {{ number_format($it['expected'], 0, ',', '.') }}</div>
                                </div>
                                <div class="order-last sm:order-none col-start-2 col-span-2 flex items-center gap-3 sm:shrink-0">
                                    <label class="flex-1 min-w-0 sm:flex-none sm:w-32">
                                        <span class="sr-only">Jumlah fisik {{ $it['name'] }}</span>
                                        <x-ui.int-input :value="$it['counted'] ? $it['actual'] : ''" :blank="true" aria-label="Jumlah fisik" placeholder="isi"
                                               wire:change="setActual({{ $idx }}, $event.target.value)" x-on:keydown.enter.prevent="$refs.opSearch.focus()"
                                               class="block w-full h-10 text-center text-[15px] font-bold placeholder:font-medium {{ $field }}" />
                                    </label>
                                    <span data-op-diff class="min-w-14 px-1.5 shrink-0 text-center text-[13px] font-bold tabular-nums rounded-lg py-1 bg-white text-forest-900/40
                                        group-data-[state=plus]:bg-emerald-50 group-data-[state=plus]:text-emerald-700
                                        group-data-[state=minus]:bg-rose-50 group-data-[state=minus]:text-rose-600
                                        group-data-[state=todo]:bg-amber-50 group-data-[state=todo]:text-amber-800 group-data-[state=todo]:text-[12px]">{{ ! $it['counted'] ? 'Belum' : ($diff > 0 ? '+' : '').number_format($diff, 0, ',', '.') }}</span>
                                </div>
                                <button wire:click="removeItem({{ $idx }})" type="button" class="tap w-8 h-8 shrink-0 rounded-lg text-forest-900/40 hover:text-rose-600 hover:bg-rose-50 flex items-center justify-center transition" aria-label="Hapus"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <aside class="space-y-4 lg:sticky lg:top-[136px]">
            <section class="{{ $card }} p-5">
                <div class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-xl bg-forest-900 text-zest text-[13px] font-bold flex items-center justify-center">2</span>
                    <div class="font-semibold text-[15px]">Catatan</div>
                </div>
                <textarea aria-label="Catatan opname" wire:model.blur="note" rows="2" maxlength="200" placeholder="mis. opname akhir bulan, gudang belakang" class="mt-3 block w-full resize-none {{ $field }}"></textarea>
                @error('note') <span data-error="note" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
            </section>

            <section class="hidden lg:block rounded-2xl bg-forest-900 text-white p-5 relative overflow-hidden">
                <div class="relative text-[12px] text-white/60">Ringkasan selisih</div>
                <div class="relative mt-3 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold text-zest" x-text="n.plus">{{ $n['plus'] }}</div><div class="text-[10px] text-white/50">Lebih</div></div>
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold text-rose-300" x-text="n.minus">{{ $n['minus'] }}</div><div class="text-[10px] text-white/50">Kurang</div></div>
                    <div class="rounded-xl bg-white/5 py-2"><div class="text-[18px] font-extrabold" x-text="n.same">{{ $n['same'] }}</div><div class="text-[10px] text-white/50">Sama</div></div>
                </div>
                <p x-show="n.todo > 0" @if($n['todo'] === 0) style="display:none" @endif class="relative mt-3 text-[12px] leading-snug text-white/70"><b class="text-white" x-text="n.todo">{{ $n['todo'] }}</b> barang belum dihitung. Stoknya tidak diubah saat diposting.</p>
                <div class="relative mt-4 grid gap-2">
                    <button x-on:click="confirm(askPost()) && $wire.save('post')" type="button" @disabled(count($items) === 0) wire:loading.attr="disabled" wire:target="save"
                            class="tap h-11 rounded-xl bg-zest text-forest-900 font-bold text-[14px] disabled:opacity-40">Posting (sesuaikan stok)</button>
                    <button wire:click="save('draft')" type="button" @disabled(count($items) === 0)
                            class="tap h-11 rounded-xl bg-white/10 hover:bg-white/15 font-semibold text-[13px] disabled:opacity-40">Simpan draft</button>
                </div>
            </section>
        </aside>
    </div>

    @if(count($items) > 0)
        <div class="lg:hidden fixed bottom-[88px] inset-x-0 z-20 px-3">
            <div class="max-w-md mx-auto rounded-2xl bg-forest-900 text-white shadow-2xl p-3 flex items-center gap-3">
                <div class="flex-1 min-w-0 pl-1 text-[12px]">
                    <div class="text-white/55 truncate">{{ count($items) }} barang<span x-show="n.todo > 0" @if($n['todo'] === 0) style="display:none" @endif> · <span x-text="n.todo">{{ $n['todo'] }}</span> belum</span></div>
                    <div class="font-semibold"><span class="text-zest">+<span x-text="n.plus">{{ $n['plus'] }}</span></span> · <span class="text-rose-300">−<span x-text="n.minus">{{ $n['minus'] }}</span></span></div>
                </div>
                <button wire:click="save('draft')" type="button" class="tap h-11 px-3 rounded-xl bg-white/10 text-[12px] font-semibold">Draft</button>
                <button x-on:click="confirm(askPost()) && $wire.save('post')" type="button" wire:loading.attr="disabled" wire:target="save" class="tap h-11 px-4 rounded-xl bg-zest text-forest-900 text-[13px] font-bold">
                    <span wire:loading.remove wire:target="save">Posting</span><span wire:loading wire:target="save">…</span>
                </button>
            </div>
        </div>
    @endif
</div>

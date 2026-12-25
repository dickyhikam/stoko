<?php

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Sale;
use App\Support\FloorPlan;
use App\Support\PlanLimits;
use App\Support\TenantContext;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Atur Meja')]
class extends Component
{
    public string $newName = '';
    public int $bulkCount = 5;
    public string $area = '';
    public string $newArea = '';
    /** Area yang baru dibuat di halaman ini: tetap jadi pilihan walau belum ada mejanya. @var list<string> */
    #[Locked]
    public array $addedAreas = [];

    // Meja yang dipilih di denah
    public ?int $selectedId = null;
    public string $tName = '';
    public string $tArea = '';
    public int $tSeats = 4;
    public string $tShape = 'square';

    private function nameRules(?int $ignoreId = null): array
    {
        // Nama unik per warung (scope tenant ditulis manual karena Rule::unique tidak lewat global scope)
        return ['required', 'string', 'min:1', 'max:30',
            Rule::unique('fnb_dining_tables', 'name')->where('tenant_id', TenantContext::id())->ignore($ignoreId)];
    }

    private function currentArea(): string
    {
        return $this->area !== '' ? mb_substr($this->area, 0, 40) : (DiningTable::ordered()->value('area') ?? 'Utama');
    }

    public function add(): void
    {
        $this->newName = trim($this->newName);
        $this->validate(['newName' => $this->nameRules()], [], ['newName' => 'Nama meja']);
        $t = DiningTable::create(['name' => $this->newName, 'area' => $this->currentArea()]);
        $this->newName = '';
        $this->select($t->id);
        $this->dispatch('toast', message: 'Meja ditambahkan');
    }

    /** Nomor terbesar dari meja bernama "Meja N" (0 kalau belum ada). */
    private function lastNumber($names): int
    {
        return $names->map(fn ($n) => preg_match('/^Meja (\d{1,6})$/i', $n, $m) ? (int) $m[1] : 0)->max() ?? 0;
    }

    /** Tambah "Meja N" berurutan, lanjut dari nomor terbesar yang sudah ada. */
    public function addBulk(): void
    {
        $this->validate(['bulkCount' => ['required', 'integer', 'min:1', 'max:50']], [], ['bulkCount' => 'Jumlah meja']);

        $names = DiningTable::pluck('name');
        $last = $this->lastNumber($names);
        // Di database "meja 13" dan "Meja 13" nama yang sama
        $taken = $names->map(fn ($n) => mb_strtolower(trim($n)))->flip();
        for ($made = 0, $no = $last + 1; $made < $this->bulkCount; $no++) {
            if (! $taken->has('meja '.$no)) {
                DiningTable::create(['name' => 'Meja '.$no, 'area' => $this->currentArea()]);
                $made++;
            }
        }
        $this->dispatch('toast', message: $this->bulkCount.' meja ditambahkan');
    }

    public function addArea(): void
    {
        $this->newArea = trim($this->newArea);
        $this->validate(['newArea' => ['required', 'string', 'max:40']], [], ['newArea' => 'Nama area']);
        // Area ada lewat mejanya: buka kanvas kosong, lalu isi dengan meja baru atau pindahkan meja lama ke sini
        $this->area = $this->newArea;
        $this->addedAreas = array_values(array_unique([...$this->addedAreas, $this->newArea]));
        $this->newArea = '';
        $this->selectedId = null;
        $this->dispatch('area-added');
    }

    public function select(int $id): void
    {
        $t = DiningTable::findOrFail($id);
        $this->resetValidation();
        $this->selectedId = $t->id;
        $this->tName = $t->name;
        $this->tArea = $t->area;
        $this->tSeats = $t->seats;
        $this->tShape = $t->shape;
    }

    public function saveTable(): void
    {
        $t = DiningTable::findOrFail($this->selectedId);
        $this->tName = trim($this->tName);
        $this->tArea = trim($this->tArea);
        $this->validate([
            'tName'  => $this->nameRules($t->id),
            'tArea'  => ['required', 'string', 'max:40'],
            'tSeats' => ['required', 'integer', 'min:1', 'max:30'],
            'tShape' => ['required', Rule::in(array_keys(DiningTable::SHAPES))],
        ], [], ['tName' => 'Nama meja', 'tArea' => 'Area', 'tSeats' => 'Jumlah kursi']);

        $moved = $t->area !== $this->tArea;
        $t->update(['name' => $this->tName, 'area' => $this->tArea, 'seats' => $this->tSeats, 'shape' => $this->tShape]
            + ($moved ? ['pos_x' => null, 'pos_y' => null] : []));
        if ($moved) {
            $this->area = $this->tArea;
        } elseif ($t->pos_x !== null) {
            $this->place($t->id, $t->pos_x, $t->pos_y);   // meja membesar: tetap di dalam kanvas
        }
        $this->dispatch('toast', message: 'Meja disimpan');
    }

    /** Posisi baru setelah meja digeser (satuan kanvas, sudah dijepit ke dalam kanvas). */
    public function place(int $id, int $x, int $y): void
    {
        $t = DiningTable::findOrFail($id);

        // Meja lain yang masih disusun otomatis dibekukan di tempatnya, supaya tidak ikut bergeser
        $area = DiningTable::where('area', $t->area)->ordered()->get();
        foreach (FloorPlan::layout($area) as $otherId => $box) {
            $other = $area->firstWhere('id', $otherId);
            if ($otherId !== $t->id && $other->pos_x === null) {
                $other->update(['pos_x' => $box['x'], 'pos_y' => $box['y']]);
            }
        }

        [$w, $h] = FloorPlan::size($t);
        $t->update([
            'pos_x' => max(0, min($x, DiningTable::CANVAS_W - $w)),
            'pos_y' => max(0, min($y, FloorPlan::height($area) - $h)),
        ]);
    }

    /** Susun ulang otomatis semua meja di area ini. */
    public function autoArrange(): void
    {
        DiningTable::where('area', $this->currentArea())->update(['pos_x' => null, 'pos_y' => null]);
    }

    public function toggle(int $id): void
    {
        $t = DiningTable::findOrFail($id);
        if ($t->is_active && Sale::open()->where('dining_table_id', $t->id)->exists()) {
            $this->dispatch('toast', message: 'Masih ada tagihan belum dibayar di meja ini', type: 'error');
            return;
        }
        $booked = $t->is_active ? $this->upcoming($t)->count() : 0;
        $t->update(['is_active' => ! $t->is_active]);
        if ($booked) {
            $this->dispatch('toast', message: "Meja dinonaktifkan. {$booked} reservasi di meja ini perlu dipindah ke meja lain.", type: 'warning');
        }
    }

    /** Reservasi yang masih akan datang di meja ini (kosong kalau paketnya tidak memuat reservasi). */
    private function upcoming(DiningTable $t): \Illuminate\Support\Collection
    {
        return PlanLimits::can(TenantContext::current(), 'reservations') ? Reservation::upcoming()->where('dining_table_id', $t->id)->get() : collect();
    }

    public function regenerate(int $id): void
    {
        DiningTable::findOrFail($id)->regenerateToken();
        $this->dispatch('toast', message: 'QR baru dibuat. Cetak ulang QR meja ini.');
    }

    public function delete(int $id): void
    {
        $t = DiningTable::findOrFail($id);
        if (Sale::open()->where('dining_table_id', $t->id)->exists()) {
            $this->dispatch('toast', message: 'Masih ada tagihan belum dibayar di meja ini', type: 'error');
            return;
        }
        $booked = $this->upcoming($t)->count();
        // Riwayat transaksi dan reservasinya tetap ada; kolom meja-nya jadi kosong
        $t->delete();
        if ($this->selectedId === $id) {
            $this->selectedId = null;
        }
        $this->dispatch('toast', message: $booked ? "Meja dihapus. {$booked} reservasi perlu dipilihkan meja lagi." : 'Meja dihapus', type: $booked ? 'warning' : 'success');
    }

    public function with(): array
    {
        $tables = DiningTable::ordered()->get();
        $area = $this->currentArea();
        // Termasuk area baru yang belum punya meja, supaya meja lama bisa dipindah ke sana
        $areas = $tables->pluck('area')->merge($this->addedAreas)->push($area)->unique()->values();
        $inArea = $tables->where('area', $area)->values();
        $selected = $this->selectedId ? $tables->firstWhere('id', $this->selectedId) : null;

        return [
            'tables'    => $tables,
            'areas'     => $areas,
            'activeArea' => $area,
            'floor'     => $inArea,
            'layout'    => FloorPlan::layout($inArea),
            'canvasH'   => FloorPlan::height($inArea),
            'selected'  => $selected,
            'booked'    => $selected ? $this->upcoming($selected) : collect(),
            'nextNo'    => $this->lastNumber($tables->pluck('name')) + 1,
            // Meja & bayar nanti untuk semua paket; QR pesan dari meja khusus paket berbayar
            'selfOrder' => PlanLimits::can(TenantContext::current(), 'self_order'),
            'isOwner'   => TenantContext::hasRole('owner'),
        ];
    }
};
?>

@php
    $input = 'block w-full h-11 rounded-xl border-forest-900/10 bg-white text-[14px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
@endphp

<div class="space-y-4">
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
            <a href="{{ route('fnb.tables') }}" wire:navigate class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0" aria-label="Kembali">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight truncate">Atur Meja & Denah</h1>
                <p class="text-[13px] text-forest-900/50">Susun meja sesuai letaknya di warung, supaya kasir tinggal ketuk meja.</p>
            </div>
        </div>
        @if($selfOrder && $tables->where('is_active', true)->isNotEmpty())
            <a href="{{ route('fnb.tables.qr') }}" target="_blank" class="tap shrink-0 h-11 px-4 rounded-lg bg-white border border-forest-900/10 hover:border-forest-900/25 text-[14px] font-semibold flex items-center gap-2 transition">
                <x-icon name="qr" class="w-4 h-4 text-forest-900/60" /> Cetak semua QR
            </a>
        @endif
    </div>

    {{-- Cara pakai singkat --}}
    <ol class="enter-fade flex flex-wrap gap-2 text-[12px] font-semibold text-forest-900/70">
        @foreach(['Tambah meja', 'Seret ke letaknya', 'Ketuk meja untuk ubah detail'] as $i => $step)
            <li class="h-8 pl-1 pr-3 rounded-full bg-white border border-forest-900/5 flex items-center gap-2">
                <span class="w-6 h-6 rounded-full bg-zest text-forest-900 text-[11px] font-bold flex items-center justify-center">{{ $i + 1 }}</span>{{ $step }}
            </li>
        @endforeach
    </ol>

    @unless($selfOrder)
        <div class="rounded-2xl bg-forest-900 text-white p-4 flex items-center gap-3">
            <span class="w-10 h-10 shrink-0 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="lock" class="w-4 h-4" /></span>
            <div class="flex-1 min-w-0">
                <div class="font-semibold text-[14px]">Pesan dari meja (QR) ada di paket berbayar</div>
                <div class="text-[12px] text-white/60">Meja, denah & "bayar nanti" di kasir tetap bisa dipakai. QR meja aktif setelah naik paket.</div>
            </div>
            @if($isOwner)
                <a href="{{ route('more.plan', ['fitur' => 'self_order']) }}" wire:navigate class="tap shrink-0 h-9 px-4 rounded-lg bg-zest text-forest-900 text-[13px] font-bold flex items-center">Lihat paket</a>
            @endif
        </div>
    @endunless

    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_300px] lg:gap-5 lg:items-start space-y-4 lg:space-y-0">
        {{-- ===== Kanvas ===== --}}
        <section class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-4 sm:p-5 min-w-0">
            {{-- Area: tab per area + tombol buat area baru (form muncul saat diklik) --}}
            <div x-data="{ adding: @js($errors->has('newArea')) }" @area-added.window="adding = false">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1 p-1 rounded-lg bg-canvas overflow-x-auto [scrollbar-width:none] max-w-full">
                        @foreach($areas as $a)
                            <button type="button" wire:click="$set('area', @js($a))"
                                    class="tap shrink-0 h-9 px-4 rounded-lg text-[13px] font-semibold transition-colors {{ $activeArea === $a ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $a }}</button>
                        @endforeach
                        <button type="button" x-show="! adding" @click="adding = true; $nextTick(() => $refs.area.focus())"
                                class="tap shrink-0 h-9 px-3.5 rounded-lg text-[13px] font-semibold text-forest-900/55 hover:text-forest-900 flex items-center gap-1">
                            <x-icon name="plus" class="w-3.5 h-3.5" stroke="2.4" /> Area
                        </button>
                    </div>
                    @if($floor->isNotEmpty())
                        <button type="button" wire:click="autoArrange"
                                wire:confirm="Susun ulang semua meja di area {{ $activeArea }}? Posisi yang sudah digeser akan hilang."
                                class="tap h-9 px-3.5 rounded-lg bg-canvas hover:bg-zest-soft text-[12px] font-semibold flex items-center gap-1.5 transition">
                            <x-icon name="refresh" class="w-3.5 h-3.5" /> Susun otomatis
                        </button>
                    @endif
                </div>

                <form novalidate x-show="adding" x-cloak wire:submit="addArea" class="mt-2 rounded-2xl bg-canvas p-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <input aria-label="Nama area baru" x-ref="area" type="text" wire:model="newArea" maxlength="40" placeholder="Nama area, mis. Teras / Lantai 2"
                               class="flex-1 min-w-[160px] h-9 rounded-lg border-forest-900/10 text-[13px] px-3.5 focus:border-forest-900 focus:ring-2 focus:ring-zest/50">
                        <button type="submit" class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[12px] font-semibold">Buat area</button>
                        <button type="button" @click="adding = false" class="tap h-9 px-3 rounded-lg text-[12px] font-semibold text-forest-900/55 hover:text-forest-900">Batal</button>
                    </div>
                    <p class="mt-1.5 px-2 text-[11.5px] text-forest-900/50">Area baru tersimpan setelah ada mejanya: meja baru, atau meja lama yang dipindah ke sana.</p>
                    @error('newArea') <div data-error="newArea" class="mt-1 px-2 text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
                </form>
            </div>

            {{-- Geser: posisi langsung diubah di layar, disimpan saat dilepas. Ketuk tanpa geser = pilih meja. --}}
            <div class="mt-4 -mx-1 px-1 overflow-x-auto [scrollbar-width:thin]"
                 x-data="{
                    drag: null,
                    down(e, id) {
                        const el = e.currentTarget, canvas = el.parentElement.getBoundingClientRect();
                        el.setPointerCapture(e.pointerId);
                        this.drag = { id, el, canvas, sx: e.clientX, sy: e.clientY, x: parseFloat(el.style.left), y: parseFloat(el.style.top), moved: false };
                    },
                    move(e) {
                        const d = this.drag; if (! d) return;
                        const dx = (e.clientX - d.sx) / d.canvas.width * 100, dy = (e.clientY - d.sy) / d.canvas.height * 100;
                        if (Math.abs(e.clientX - d.sx) + Math.abs(e.clientY - d.sy) > 4) d.moved = true;
                        d.el.style.left = (d.x + dx) + '%'; d.el.style.top = (d.y + dy) + '%';
                    },
                    up() {
                        const d = this.drag; this.drag = null; if (! d) return;
                        if (! d.moved) { $wire.select(d.id); return; }
                        // % → satuan kanvas (lebar 1000, tinggi mengikuti jumlah meja), dibulatkan ke kelipatan 10
                        const x = Math.round(parseFloat(d.el.style.left) * 10 / 10) * 10, y = Math.round(parseFloat(d.el.style.top) * {{ $canvasH / 100 }} / 10) * 10;
                        $wire.place(d.id, x, y);
                    },
                 }">
                {{-- Area kosong: selebar layar, supaya petunjuk dan tombolnya tidak terpotong di HP --}}
                <div class="relative {{ $floor->isEmpty() ? 'min-h-[300px] lg:min-h-[420px]' : 'min-w-[520px]' }} w-full rounded-2xl bg-canvas [container-type:inline-size] [background-image:radial-gradient(rgba(12,38,41,.12)_1px,transparent_1px)] [background-size:2.5cqw_2.5cqw] select-none" @if($floor->isNotEmpty()) style="aspect-ratio: 1000 / {{ $canvasH }}" @endif>
                    @forelse($floor as $t)
                        @include('partials.fnb.floor-table', [
                            't' => $t, 'box' => $layout[$t->id], 'canvasH' => $canvasH, 'status' => 'edit', 'selected' => $selectedId === $t->id,
                            'attrs' => new \Illuminate\View\ComponentAttributeBag([
                                'wire:key' => 'ed-'.$t->id, 'role' => 'button', 'aria-label' => 'Geser atau pilih '.$t->name,
                                'x-on:pointerdown' => 'down($event, '.$t->id.')', 'x-on:pointermove' => 'move($event)', 'x-on:pointerup' => 'up()',
                                'class' => 'cursor-grab active:cursor-grabbing touch-none',
                            ]),
                        ])
                    @empty
                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center px-6">
                            <div class="text-[15px] font-semibold">Area {{ $activeArea }} masih kosong</div>
                            <div class="mt-1 text-[13px] text-forest-900/50">Mulai dengan meja bernomor. Nama, kursi, dan letaknya bisa diubah nanti.@if($tables->isNotEmpty()) Mau memindah meja yang sudah ada? Buka areanya, ketuk mejanya, lalu ganti Area.@endif</div>
                            <button type="button" wire:click="addBulk" class="tap mt-4 h-11 px-5 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2 transition">
                                <x-icon name="plus" class="w-4 h-4" stroke="2.4" /> Tambah {{ $bulkCount }} meja
                            </button>
                        </div>
                    @endforelse
                </div>
            </div>

            @if($floor->isNotEmpty())
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[12px] text-forest-900/50">
                    <span><b class="font-semibold text-forest-900/70">Seret</b> meja untuk memindah</span>
                    <span><b class="font-semibold text-forest-900/70">Ketuk</b> meja untuk ubah nama, kursi, bentuk</span>
                    <span class="flex items-center gap-1.5"><span class="w-3.5 h-3.5 rounded border-2 border-dashed border-forest-900/30"></span> Garis putus = nonaktif</span>
                    <span class="lg:hidden">Geser denah ke samping untuk melihat semuanya</span>
                </div>
            @endif
        </section>

        {{-- ===== Panel ===== --}}
        <aside class="enter-rise [--d:80ms] space-y-4 lg:sticky lg:top-[var(--pos-top,4.5rem)]">
            @if($selected)
                {{-- HP: panel ada di bawah denah, jadi gulir ke sini begitu meja diketuk --}}
                <form novalidate wire:submit="saveTable" wire:key="sel-{{ $selected->id }}" x-init="window.innerWidth < 1024 && $el.scrollIntoView({ behavior: 'smooth', block: 'start' })"
                      class="rounded-2xl bg-white border-2 border-forest-900 p-4 space-y-3 scroll-mt-20">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold uppercase tracking-wide text-forest-900/45">Ubah meja</div>
                            <h2 class="text-[16px] font-bold truncate">{{ $selected->name }}</h2>
                        </div>
                        <button type="button" wire:click="$set('selectedId', null)" aria-label="Tutup" class="tap w-8 h-8 shrink-0 rounded-lg bg-canvas flex items-center justify-center">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                        </button>
                    </div>
                    <label class="block">
                        <span class="text-[12px] font-semibold text-forest-900/70">Nama meja<x-ui.req /></span>
                        <input type="text" wire:model="tName" maxlength="30" class="{{ $input }} mt-1">
                        @error('tName') <span data-error="tName" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="block">
                            <span class="text-[12px] font-semibold text-forest-900/70">Area<x-ui.req /></span>
                            {{-- Kunci ikut daftarnya: pilihan dibuat ulang kalau ada area baru --}}
                            <div wire:key="area-{{ md5($areas->implode('|')) }}"><x-ui.select wire:model="tArea" :options="$areas->mapWithKeys(fn ($a) => [$a => $a])->all()" wrapper="mt-1" class="h-11 text-[14px]" /></div>
                        </label>
                        <label class="block">
                            <span class="text-[12px] font-semibold text-forest-900/70">Kursi<x-ui.req /></span>
                            <div class="mt-1"><x-ui.number-input wireModel="tSeats" :min="1" :max="30" suffix="kursi" class="!h-11" /></div>
                            @error('tSeats') <span data-error="tSeats" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                        </label>
                    </div>
                    <div>
                        <span class="text-[12px] font-semibold text-forest-900/70">Bentuk<x-ui.req /></span>
                        <div class="mt-1 grid grid-cols-3 gap-1 p-1 rounded-2xl bg-canvas">
                            @foreach(\App\Models\DiningTable::SHAPES as $k => $l)
                                <button type="button" wire:click="$set('tShape', '{{ $k }}')"
                                        class="h-9 rounded-xl text-[12px] font-semibold flex items-center justify-center gap-1.5 transition {{ $tShape === $k ? 'bg-white text-forest-900 shadow-sm' : 'text-forest-900/55' }}">
                                    <span class="w-3.5 h-3 border-2 border-current {{ $k === 'round' ? 'rounded-full w-3 h-3' : ($k === 'rect' ? 'w-5 rounded-sm' : 'rounded-sm') }}"></span>{{ $l }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                    <button type="submit" class="tap w-full h-11 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[14px] transition">Simpan perubahan</button>

                    {{-- Langsung berlaku tanpa tombol Simpan --}}
                    <div class="pt-3 border-t border-forest-900/5 space-y-3" x-data="{ ask: null }">
                        <button type="button" @if($selected->is_active && $booked->isNotEmpty()) @click="ask = 'off'" @else wire:click="toggle({{ $selected->id }})" @endif role="switch" aria-checked="{{ $selected->is_active ? 'true' : 'false' }}"
                                class="w-full flex items-center gap-3 text-left">
                            <span class="flex-1 min-w-0">
                                <span class="block text-[13px] font-semibold">Meja dipakai</span>
                                <span class="block text-[11.5px] text-forest-900/50">
                                    {{ $selected->is_active
                                        ? 'Muncul di kasir'.($selfOrder ? ' dan QR-nya bisa dipakai pesan.' : '.')
                                        : 'Disembunyikan dari kasir'.($selfOrder ? ', QR-nya tidak bisa dipakai.' : '.') }}
                                </span>
                            </span>
                            <span class="relative w-11 h-6 shrink-0 rounded-full transition-colors {{ $selected->is_active ? 'bg-forest-900' : 'bg-forest-900/15' }}">
                                <span class="absolute top-0.5 w-5 h-5 rounded-full bg-white shadow transition-all {{ $selected->is_active ? 'left-[22px]' : 'left-0.5' }}"></span>
                            </span>
                        </button>

                        @if($selfOrder)
                            <div>
                                <div class="text-[12px] font-semibold text-forest-900/70">QR pesan dari meja</div>
                                <div class="mt-1.5 grid grid-cols-2 gap-1.5 text-[12px] font-semibold">
                                    @if($selected->is_active)
                                        <a href="{{ route('fnb.tables.qr', ['id' => $selected->id]) }}" target="_blank" class="tap h-9 rounded-lg bg-canvas hover:bg-zest-soft flex items-center justify-center gap-1.5 transition"><x-icon name="qr" class="w-3.5 h-3.5" /> Cetak QR</a>
                                    @endif
                                    <button type="button" @click="ask = 'qr'" class="tap h-9 rounded-lg bg-canvas hover:bg-zest-soft flex items-center justify-center gap-1.5 transition {{ $selected->is_active ? '' : 'col-span-2' }}"><x-icon name="refresh" class="w-3.5 h-3.5" /> Ganti QR</button>
                                </div>
                            </div>
                        @endif

                        <button type="button" @click="ask = 'del'" class="text-[12px] font-semibold text-rose-600 hover:underline">Hapus meja ini</button>

                        <div x-show="ask" x-cloak class="rounded-2xl bg-canvas p-3 text-[12px]">
                            <p x-show="ask === 'qr'">QR lama yang sudah tertempel di meja tidak bisa dipakai lagi, jadi perlu dicetak ulang.</p>
                            <p x-show="ask === 'del'">Hapus {{ $selected->name }}? Riwayat transaksinya tetap tersimpan.</p>
                            @if($booked->isNotEmpty())
                                <p x-show="ask === 'off'">Nonaktifkan {{ $selected->name }}?</p>
                                <p x-show="ask !== 'qr'" class="mt-1 font-semibold text-amber-800">Meja ini dipesan {{ $booked->take(2)->map(fn ($r) => $r->guest_name.' ('.($r->reserved_at->isToday() ? 'hari ini' : $r->reserved_at->translatedFormat('j M')).' jam '.$r->reserved_at->format('H:i').')')->implode(' dan ') }}{{ $booked->count() > 2 ? ', dan '.($booked->count() - 2).' reservasi lain' : '' }}. Reservasinya tetap ada, tapi mejanya harus dipilih lagi.</p>
                            @endif
                            <div class="mt-2 flex gap-1.5">
                                <button type="button" @click="ask = null" class="tap flex-1 h-8 rounded-lg bg-white font-semibold">Batal</button>
                                <button type="button" @click="$wire[{ qr: 'regenerate', off: 'toggle', del: 'delete' }[ask]]({{ $selected->id }}); ask = null"
                                        class="tap flex-1 h-8 rounded-lg text-white font-semibold" :class="ask === 'del' ? 'bg-rose-600' : 'bg-forest-900'"
                                        x-text="{ qr: 'Ya, ganti QR', off: 'Ya, nonaktifkan', del: 'Ya, hapus' }[ask]"></button>
                            </div>
                        </div>
                    </div>
                </form>
            @endif

            <section class="rounded-2xl bg-white border border-forest-900/5 p-4">
                <h2 class="text-[15px] font-bold">Tambah meja</h2>
                <p class="text-[12px] text-forest-900/50">Masuk ke area <b class="font-semibold text-forest-900/70">{{ $activeArea }}</b>.</p>

                <form novalidate wire:submit="addBulk" x-data="{ n: $wire.entangle('bulkCount') }" class="mt-3 rounded-2xl bg-canvas p-3">
                    <div class="text-[12px] font-semibold text-forest-900/70">Banyak sekaligus, bernomor urut</div>
                    <div class="mt-2 flex items-center gap-2">
                        <div class="h-10 shrink-0 rounded-full bg-white border border-forest-900/10 flex items-center">
                            <button type="button" @click="n = Math.max(1, (+n || 1) - 1)" aria-label="Kurangi" class="tap w-9 h-10 text-[18px] font-semibold text-forest-900/60">−</button>
                            <span class="w-6 text-center text-[14px] font-bold" x-text="n">{{ $bulkCount }}</span>
                            <button type="button" @click="n = Math.min(50, (+n || 0) + 1)" aria-label="Tambah" class="tap w-9 h-10 text-[18px] font-semibold text-forest-900/60">+</button>
                        </div>
                        <button type="submit" class="tap flex-1 h-10 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[13px] font-semibold transition" x-text="'Tambah ' + n + ' meja'">Tambah {{ $bulkCount }} meja</button>
                    </div>
                    <div class="mt-1.5 text-[11.5px] text-forest-900/50" x-text="n > 1 ? 'Jadi Meja {{ $nextNo }} sampai Meja ' + ({{ $nextNo }} + (+n) - 1) : 'Jadi Meja {{ $nextNo }}'"></div>
                    @error('bulkCount') <div data-error="bulkCount" class="mt-1 text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
                </form>

                <div class="my-3 flex items-center gap-2 text-[11px] font-semibold text-forest-900/40">
                    <span class="flex-1 h-px bg-forest-900/10"></span>atau satu meja dengan nama sendiri<span class="flex-1 h-px bg-forest-900/10"></span>
                </div>

                <form novalidate wire:submit="add" class="flex gap-2">
                    <input aria-label="Nama meja baru" type="text" wire:model="newName" maxlength="30" placeholder="mis. Lesehan A / VIP 1" class="{{ $input }} flex-1 min-w-0">
                    <button type="submit" class="tap h-11 px-4 rounded-xl border border-forest-900/15 hover:border-forest-900/30 text-[13px] font-semibold transition">Tambah</button>
                </form>
                @error('newName') <div data-error="newName" class="mt-1 text-rose-600 text-xs font-medium">{{ $message }}</div> @enderror
            </section>

            <p class="px-1 text-[12px] text-forest-900/45">Meja itu opsional. Tanpa meja, kasir tetap bisa mencatat nama pembeli. Dengan meja, pembeli bisa scan QR di meja untuk pesan sendiri.</p>
        </aside>
    </div>
</div>

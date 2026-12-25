<?php

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Services\ReservationService;
use App\Support\TenantContext;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new
#[Layout('components.layouts.app')]
#[Title('Reservasi')]
class extends Component
{
    use \App\Support\Concerns\SeatsGuests;

    public string $date = '';
    public string $filter = 'active';   // active | all | closed

    // Form tambah/ubah
    public bool $showForm = false;
    public ?int $editId = null;
    public string $guestName = '';
    public string $phone = '';
    public int $partySize = 2;
    public string $formDate = '';
    public string $formTime = '19:00';
    public ?int $tableId = null;
    public string $note = '';

    public function mount(): void
    {
        $this->date = now()->toDateString();
        if (request('baru')) {
            $this->create((int) request('meja') ?: null);
        }
    }

    public function shiftDate(int $days): void
    {
        $this->date = \Carbon\Carbon::parse($this->date)->addDays($days)->toDateString();
    }

    public function create(?int $tableId = null): void
    {
        $this->resetErrorBag();
        $this->reset(['editId', 'guestName', 'phone', 'note']);
        $this->partySize = 2;
        // Jam bulat berikutnya, tapi selalu yang ada di daftar: lewat jam terakhir berarti besok, sebelum jam pertama ikut jam pertama
        $times = array_keys($this->times());
        $next = now()->addHour()->startOfHour();
        $tooLate = ! $next->isSameDay(now()) || $next->format('H:i') > end($times);
        $first = $tooLate ? now()->addDay()->toDateString() : now()->toDateString();
        $this->formDate = max($this->date, $first);
        $this->formTime = $tooLate ? $times[0] : max($times[0], $next->format('H:i'));
        $this->tableId = $tableId;
        $this->showForm = true;
    }

    /** Pilihan jam: tiap 30 menit, 07:00 sampai 23:30. @return array<string, string> */
    private function times(): array
    {
        $times = [];
        for ($m = 7 * 60; $m <= 23 * 60 + 30; $m += 30) {
            $t = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            $times[$t] = $t;
        }

        return $times;
    }

    public function edit(int $id): void
    {
        $r = Reservation::findOrFail($id);
        $this->resetErrorBag();
        $this->editId = $r->id;
        $this->guestName = $r->guest_name;
        $this->phone = (string) $r->phone;
        $this->partySize = $r->party_size;
        $this->formDate = $r->reserved_at->toDateString();
        $this->formTime = $r->reserved_at->format('H:i');
        $this->tableId = $r->dining_table_id;
        $this->note = (string) $r->note;
        $this->showForm = true;
    }

    public function save(ReservationService $service): void
    {
        $this->validate([
            'guestName' => ['required', 'string', 'min:2', 'max:80'],
            'phone'     => ['nullable', 'string', 'max:20', 'regex:/^[\d\s+\-]+$/'],
            'partySize' => ['required', 'integer', 'min:1', 'max:200'],
            'formDate'  => ['required', 'date'],
            'formTime'  => ['required', 'date_format:H:i'],
            'note'      => ['nullable', 'string', 'max:200'],
        ], ['phone.regex' => 'Nomor HP hanya boleh angka.'], [
            'guestName' => 'Nama tamu', 'phone' => 'Nomor HP', 'partySize' => 'Jumlah orang', 'formDate' => 'Tanggal', 'formTime' => 'Jam',
        ]);

        $at = \Carbon\Carbon::parse($this->formDate.' '.$this->formTime);
        if (! $this->editId && $at->lt(now()->subMinutes(15))) {
            $this->addError('formTime', 'Jam reservasi sudah lewat.');
            return;
        }

        try {
            $r = $service->save([
                'guest_name' => $this->guestName, 'phone' => $this->phone, 'party_size' => $this->partySize,
                'reserved_at' => $at->toDateTimeString(), 'dining_table_id' => $this->tableId, 'note' => $this->note,
            ], $this->editId ? Reservation::findOrFail($this->editId) : null);
        } catch (\RuntimeException $e) {
            $this->addError('tableId', $e->getMessage());
            return;
        }

        $this->showForm = false;
        $this->date = $r->reserved_at->toDateString();
        $this->dispatch('toast', message: $this->editId ? 'Reservasi diperbarui' : 'Reservasi dicatat');
    }

    public function setStatus(int $id, string $status, ReservationService $service): void
    {
        $undo = '. Salah tekan? Kembalikan dari tab "Selesai / batal".';
        $label = ['done' => 'Reservasi selesai', 'cancelled' => 'Reservasi dibatalkan'.$undo, 'no_show' => 'Ditandai tidak datang'.$undo][$status] ?? 'Diperbarui';
        $this->act(fn () => $service->setStatus(Reservation::findOrFail($id), $status), $label);
    }

    /** Salah ketuk "Batalkan" atau "Tidak datang". */
    public function restore(int $id, ReservationService $service): void
    {
        $r = Reservation::findOrFail($id);
        $this->act(fn () => $service->restore($r), fn (bool $kept) => $kept ? 'Reservasi dikembalikan' : 'Reservasi dikembalikan. Mejanya sudah tidak bisa dipakai di jam itu, pilih meja lagi.');
    }

    private function act(callable $do, string|\Closure $ok): void
    {
        try {
            $result = $do();
        } catch (\RuntimeException $e) {
            $this->dispatch('toast', message: $e->getMessage(), type: 'warning');
            return;
        }
        $this->dispatch('toast', message: value($ok, $result));
    }

    public function with(): array
    {
        $service = app(ReservationService::class);
        $day = Reservation::with('table:id,name,area,seats,is_active')->whereDate('reserved_at', $this->date)->orderBy('reserved_at');
        $list = (clone $day)->when($this->filter === 'active', fn ($q) => $q->whereIn('status', ['booked', 'seated']))
            ->when($this->filter === 'closed', fn ($q) => $q->whereIn('status', ['done', 'cancelled', 'no_show']))->get();
        $tables = DiningTable::active()->ordered()->get(['id', 'name', 'area', 'seats']);

        // Reservasi lama dengan jam di luar daftar (mis. 06:15) tetap tampil jamnya saat diubah
        $times = $this->times() + ($this->editId ? [$this->formTime => $this->formTime] : []);
        ksort($times);

        return [
            'list'     => $list,
            'seating'  => $this->seating(),
            // reorder(): ORDER BY reserved_at ditolak MySQL (only_full_group_by) di query GROUP BY
            'counts'   => (clone $day)->reorder()->without('table')->selectRaw('status, COUNT(*) c, SUM(party_size) g')->groupBy('status')->get()->keyBy('status'),
            'tables'   => $tables,
            'times'    => $times,
            'tenant'   => TenantContext::current(),
            'service'  => $service,
        ];
    }
};
?>

@php
    $d = \Carbon\Carbon::parse($date);
    $field = 'mt-1.5 block w-full h-12 rounded-xl border-forest-900/10 bg-white text-[15px] placeholder:text-forest-900/35 transition hover:border-forest-900/25 focus:border-forest-900 focus:ring-4 focus:ring-zest/50';
    $statusTone = ['booked' => 'bg-sky-100 text-sky-800', 'seated' => 'bg-amber-100 text-amber-800', 'done' => 'bg-zest-soft text-forest-800', 'cancelled' => 'bg-canvas text-forest-900/50', 'no_show' => 'bg-rose-100 text-rose-700'];
    $activeGuests = (int) (($counts['booked']->g ?? 0) + ($counts['seated']->g ?? 0));
@endphp

<div class="space-y-4">
    <div class="enter-fade flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0 flex items-center gap-3">
            <a href="{{ route('fnb.tables') }}" wire:navigate aria-label="Kembali ke meja"
               class="tap w-11 h-11 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
            <div class="min-w-0">
                <h1 class="text-[24px] sm:text-[28px] font-bold tracking-[-0.02em] leading-tight">Reservasi</h1>
                <p class="text-[13px] text-forest-900/50">Catat tamu yang pesan meja, lalu tandai saat datang.</p>
            </div>
        </div>
        <button type="button" wire:click="create"
                class="tap h-11 pl-4 pr-1.5 rounded-lg bg-forest-900 hover:bg-forest-800 text-white text-[14px] font-semibold flex items-center gap-2.5 transition">
            Tambah reservasi
            <span class="w-8 h-8 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-4 h-4" stroke="2.6" /></span>
        </button>
    </div>

    {{-- Tanggal --}}
    <div class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-3 flex flex-wrap items-center gap-2">
        <button type="button" wire:click="shiftDate(-1)" aria-label="Hari sebelumnya" class="tap w-11 h-11 rounded-2xl bg-canvas hover:bg-forest-900/[0.06] flex items-center justify-center transition">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m15 6-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
        <div class="w-56"><x-ui.date ariaLabel="Tanggal reservasi" wire:model.live="date" class="h-11" /></div>
        <button type="button" wire:click="shiftDate(1)" aria-label="Hari berikutnya" class="tap w-11 h-11 rounded-2xl bg-canvas hover:bg-forest-900/[0.06] flex items-center justify-center transition">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="m9 6 6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </button>
        @unless($d->isToday())
            <button type="button" wire:click="$set('date', '{{ now()->toDateString() }}')" class="tap h-11 px-4 rounded-2xl text-[13px] font-semibold text-forest-900/60 hover:bg-canvas">Hari ini</button>
        @endunless
        <div class="ml-auto flex items-center gap-2 text-[12px] text-forest-900/55">
            <span class="h-8 px-3 rounded-lg bg-sky-50 text-sky-800 font-semibold flex items-center">{{ (int) ($counts['booked']->c ?? 0) }} akan datang</span>
            <span class="h-8 px-3 rounded-lg bg-canvas font-semibold flex items-center">{{ $activeGuests }} tamu</span>
        </div>
    </div>

    <div class="inline-flex gap-1 p-1 rounded-lg bg-white border border-forest-900/5">
        @foreach(['active' => 'Aktif', 'closed' => 'Selesai / batal', 'all' => 'Semua'] as $k => $l)
            <button type="button" wire:click="$set('filter', '{{ $k }}')"
                    class="tap h-9 px-4 rounded-lg text-[13px] font-semibold transition-colors {{ $filter === $k ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900' }}">{{ $l }}</button>
        @endforeach
    </div>

    {{-- Daftar --}}
    <div class="space-y-2.5" wire:loading.class="opacity-60" wire:target="date,filter,shiftDate">
        @forelse($list as $r)
            @php $wa = $service->whatsappUrl($r, $tenant); @endphp
            <section wire:key="rv-{{ $r->id }}" class="enter-rise rounded-2xl bg-white border border-forest-900/5 p-4 flex flex-wrap sm:flex-nowrap items-center gap-3" style="--d: {{ min($loop->index, 6) * 40 }}ms">
                <span class="w-16 shrink-0 rounded-2xl py-2 text-center {{ $r->status === 'booked' ? 'bg-sky-50 text-sky-800' : 'bg-canvas text-forest-900/70' }}">
                    <span class="block text-[17px] font-extrabold leading-none">{{ $r->reserved_at->format('H:i') }}</span>
                </span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5 min-w-0">
                        <span class="text-[15px] font-semibold truncate">{{ $r->guest_name }}</span>
                        <span class="shrink-0 h-5 px-1.5 rounded-lg text-[10px] font-bold flex items-center {{ $statusTone[$r->status] }}">{{ \App\Models\Reservation::STATUSES[$r->status] }}</span>
                    </div>
                    <div class="mt-0.5 text-[12px] text-forest-900/55 flex flex-wrap gap-x-2">
                        <span>{{ $r->party_size }} orang</span>
                        <span>· {{ $r->table ? $r->table->name.' ('.$r->table->area.')' : 'meja belum dipilih' }}</span>
                        @if($r->status === 'booked' && $r->table && ! $r->table->is_active)<span class="text-amber-700 font-semibold">· meja ini tidak dipakai lagi</span>@endif
                        @if($r->phone)<span>· {{ $r->phone }}</span>@endif
                        @if($r->table && $r->party_size > $r->table->seats)<span class="text-amber-700 font-semibold">· melebihi {{ $r->table->seats }} kursi</span>@endif
                    </div>
                    @if($r->note)<div class="mt-0.5 text-[12px] italic text-forest-900/50 truncate">“{{ $r->note }}”</div>@endif
                </div>
                <div class="flex flex-wrap items-center gap-1.5 w-full sm:w-auto justify-end">
                    @if($wa && $r->status === 'booked')
                        <a href="{{ $wa }}" target="_blank" rel="noopener" title="Kirim konfirmasi WA" aria-label="Kirim konfirmasi WA"
                           class="tap w-9 h-9 rounded-lg bg-canvas hover:bg-zest-soft flex items-center justify-center transition">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" class="w-4 h-4"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z" stroke-linejoin="round"/></svg>
                        </a>
                    @endif
                    @if($r->status === 'booked')
                        <button type="button" wire:click="edit({{ $r->id }})" class="tap h-9 px-3 rounded-lg bg-canvas text-[12px] font-semibold">Ubah</button>
                        <div x-data="{ open: false }" class="relative">
                            <button type="button" @click="open = ! open" class="tap h-9 px-3 rounded-lg bg-canvas text-[12px] font-semibold">Lainnya</button>
                            <div x-show="open" x-cloak @click.outside="open = false" x-transition.opacity class="absolute right-0 mt-1 w-44 rounded-2xl bg-white border border-forest-900/5 shadow-xl p-1.5 z-20 text-[13px]">
                                <button type="button" wire:click="setStatus({{ $r->id }}, 'no_show')" @click="open = false" class="w-full text-left px-3 py-2 rounded-xl hover:bg-canvas">Tidak datang</button>
                                <button type="button" wire:click="setStatus({{ $r->id }}, 'cancelled')" @click="open = false" class="w-full text-left px-3 py-2 rounded-xl text-rose-600 hover:bg-rose-50">Batalkan</button>
                            </div>
                        </div>
                        <button type="button" wire:click="seat({{ $r->id }})" class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[12px] font-semibold">Tamu datang</button>
                    @elseif($r->status === 'seated')
                        <button type="button" wire:click="setStatus({{ $r->id }}, 'done')" class="tap h-9 px-4 rounded-lg bg-forest-900 text-white text-[12px] font-semibold">Selesai</button>
                    @elseif($r->canRestore())
                        <button type="button" wire:click="restore({{ $r->id }})" class="tap h-9 px-4 rounded-lg bg-canvas hover:bg-forest-900/[0.06] text-[12px] font-semibold transition">Kembalikan</button>
                    @endif
                </div>
            </section>
        @empty
            <div class="enter-rise rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-12 text-center">
                <span class="mx-auto w-14 h-14 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="calendar" class="w-6 h-6" /></span>
                <div class="mt-4 font-semibold">Tidak ada reservasi {{ $d->isToday() ? 'hari ini' : $d->translatedFormat('j F') }}</div>
                <button type="button" wire:click="create" class="tap mt-4 inline-flex h-11 px-5 rounded-lg bg-forest-900 text-white text-sm font-semibold items-center">+ Tambah reservasi</button>
            </div>
        @endforelse
    </div>

    @include('partials.fnb.seat-picker')

    {{-- Form --}}
    @if($showForm)
        <div class="fixed inset-0 z-40 flex items-end sm:items-center justify-center bg-forest-950/50" @keydown.escape.window="$wire.set('showForm', false)">
            <form novalidate wire:submit="save" role="dialog" aria-modal="true"
                  class="enter-rise w-full sm:max-w-lg max-h-[92vh] overflow-y-auto bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl ring-1 ring-forest-900/5 p-5 space-y-3.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-[18px] font-bold">{{ $editId ? 'Ubah reservasi' : 'Reservasi baru' }}</h3>
                    <button type="button" wire:click="$set('showForm', false)" aria-label="Tutup" class="tap w-9 h-9 rounded-lg bg-canvas flex items-center justify-center">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                    </button>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Nama tamu<x-ui.req /></span>
                        <input type="text" wire:model="guestName" maxlength="80" placeholder="Mis. Bu Rina" class="{{ $field }}">
                        @error('guestName') <span data-error="guestName" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">No. HP / WA <span class="font-normal text-forest-900/40">(opsional)</span></span>
                        <input type="tel" wire:model="phone" maxlength="20" placeholder="08xx" class="{{ $field }}">
                        @error('phone') <span data-error="phone" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-[1.4fr_1fr_1fr] gap-3">
                    <label class="block col-span-2 sm:col-span-1">
                        <span class="text-[13px] font-semibold text-forest-900/80">Tanggal<x-ui.req /></span>
                        <x-ui.date wire:model.live="formDate" :min="now()->toDateString()" wrapper="mt-1.5" />
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Jam<x-ui.req /></span>
                        <x-ui.select wire:model="formTime" :options="$times" wrapper="mt-1.5" />
                        @error('formTime') <span data-error="formTime" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                    <label class="block">
                        <span class="text-[13px] font-semibold text-forest-900/80">Orang<x-ui.req /></span>
                        <div class="mt-1.5"><x-ui.number-input wireModel="partySize" :min="1" :max="200" suffix="org" /></div>
                        @error('partySize') <span data-error="partySize" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                    </label>
                </div>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Meja</span>
                    <x-ui.select wire:model.live="tableId" placeholder="Tentukan saat tamu datang" wrapper="mt-1.5"
                                 :options="[null => 'Tentukan saat tamu datang'] + $tables->mapWithKeys(fn ($t) => [$t->id => $t->name.' · '.$t->area.' · '.$t->seats.' kursi'])->all()" />
                    @php $chosen = $tables->firstWhere('id', $tableId); @endphp
                    @if($chosen && $partySize > $chosen->seats)
                        <span class="text-amber-700 text-xs font-semibold mt-1 block">{{ $chosen->name }} hanya {{ $chosen->seats }} kursi untuk {{ $partySize }} orang.</span>
                    @endif
                    @error('tableId') <span data-error="tableId" class="text-rose-600 text-xs font-medium mt-1 block">{{ $message }}</span> @enderror
                </label>
                <label class="block">
                    <span class="text-[13px] font-semibold text-forest-900/80">Catatan <span class="font-normal text-forest-900/40">(opsional)</span></span>
                    <input type="text" wire:model="note" maxlength="200" placeholder="Mis. ulang tahun, minta kursi bayi" class="{{ $field }}">
                </label>
                <div class="flex gap-2 pt-1">
                    <button type="button" wire:click="$set('showForm', false)" class="tap h-12 px-6 rounded-lg bg-canvas font-semibold text-[14px]">Batal</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="save" class="tap flex-1 h-12 rounded-lg bg-forest-900 hover:bg-forest-800 text-white font-semibold text-[15px] transition disabled:opacity-60">{{ $editId ? 'Simpan perubahan' : 'Simpan reservasi' }}</button>
                </div>
            </form>
        </div>
    @endif
</div>

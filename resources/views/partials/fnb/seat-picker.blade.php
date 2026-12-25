{{-- Pilih meja untuk tamu reservasi yang datang. $seating dari App\Support\Concerns\SeatsGuests --}}
@if($seating)
    <div class="fixed inset-0 z-[60] flex items-end sm:items-center justify-center bg-forest-950/50" @click.self="$wire.set('seatId', null)" @keydown.escape.window="$wire.set('seatId', null)">
        <div role="dialog" aria-modal="true" aria-label="Pilih meja" class="enter-rise w-full sm:max-w-md max-h-[85vh] flex flex-col bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-[18px] font-bold truncate">Duduk di meja mana?</div>
                    <div class="text-[13px] text-forest-900/50 truncate">{{ $seating['guest']->guest_name }} · {{ $seating['guest']->party_size }} orang</div>
                </div>
                <button type="button" wire:click="$set('seatId', null)" class="tap w-9 h-9 shrink-0 rounded-lg bg-canvas flex items-center justify-center" aria-label="Tutup">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                </button>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 overflow-y-auto">
                @forelse($seating['tables'] as $o)
                    <button type="button" wire:key="seat-{{ $o['table']->id }}" wire:click="seat({{ $seating['guest']->id }}, {{ $o['table']->id }})" wire:loading.attr="disabled"
                            class="tap rounded-2xl border border-forest-900/10 hover:border-forest-900/30 px-3.5 py-3 text-left transition">
                        <span class="block text-[14px] font-semibold truncate">{{ $o['table']->name }}</span>
                        <span class="block text-[12px] text-forest-900/50 truncate">{{ $o['table']->area }} · {{ $o['table']->seats }} kursi</span>
                        @if($o['note'])<span class="block text-[12px] font-semibold text-amber-700 truncate">{{ $o['note'] }}</span>@endif
                    </button>
                @empty
                    <p class="col-span-2 rounded-2xl bg-canvas px-4 py-6 text-center text-[13px] text-forest-900/55">Semua meja sedang terisi.</p>
                @endforelse
            </div>
        </div>
    </div>
@endif

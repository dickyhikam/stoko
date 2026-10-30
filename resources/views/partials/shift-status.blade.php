{{-- Status shift di halaman jual: lama shift berjalan (live), atau ajakan buka shift di mode kasir --}}
@php
    $shiftNow = auth()->user() ? app(\App\Services\ShiftService::class)->current(auth()->user()) : null;
@endphp
@if($shiftNow)
    <a href="{{ route('shifts') }}" wire:navigate data-tour="sell-shift" title="Shift dibuka {{ $shiftNow->opened_at->format('H:i') }}"
       x-data="{
           start: {{ $shiftNow->opened_at->getTimestampMs() }}, now: Date.now(), timer: null,
           init() { this.timer = setInterval(() => this.now = Date.now(), 1000) },
           destroy() { clearInterval(this.timer) },
           get text() {
               const s = Math.max(0, Math.floor((this.now - this.start) / 1000));
               const pad = (n) => String(n).padStart(2, '0');
               return pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s / 60) % 60) + ':' + pad(s % 60);
           },
       }"
       class="tap inline-flex items-center gap-1.5 h-7 pl-2 pr-2.5 rounded-full bg-zest-soft text-forest-800 text-[12px] font-semibold hover:bg-zest/60 transition-colors">
        <span class="relative flex w-2 h-2"><span class="absolute inline-flex w-full h-full rounded-full bg-emerald-400 opacity-75 animate-ping"></span><span class="relative inline-flex w-2 h-2 rounded-full bg-emerald-500"></span></span>
        Shift
        <span class="tabular-nums font-bold" x-text="text">{{ gmdate('H:i:s', max(0, now()->getTimestamp() - $shiftNow->opened_at->getTimestamp())) }}</span>
    </a>
@elseif(\App\Support\CashierMode::active())
    <a href="{{ route('shifts') }}" wire:navigate data-tour="sell-shift"
       class="tap inline-flex items-center gap-1.5 h-7 px-2.5 rounded-full bg-amber-50 border border-amber-200 text-amber-800 text-[12px] font-semibold hover:bg-amber-100 transition-colors">
        <x-icon name="clock" class="w-3.5 h-3.5" stroke="2" /> Shift belum dibuka · Buka
    </a>
@endif

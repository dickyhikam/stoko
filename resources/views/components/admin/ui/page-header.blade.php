@props(['icon' => null, 'title', 'subtitle' => null, 'back' => null])

{{-- Judul halaman panel admin: ikon (atau tombol kembali), judul, sub-judul, aksi di kanan --}}
<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-3 min-w-0">
        @if($back)
            <a href="{{ $back }}" wire:navigate aria-label="Kembali"
               class="w-11 h-11 shrink-0 rounded-2xl bg-white border border-forest-900/5 flex items-center justify-center text-forest-900/60 hover:text-forest-900 transition">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </a>
        @else
            <span class="w-11 h-11 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon :name="$icon" class="w-5 h-5" /></span>
        @endif
        <div class="min-w-0">
            <h1 class="text-[26px] font-bold tracking-[-0.02em] leading-tight truncate">{{ $title }}</h1>
            @isset($meta)
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-[13px] text-forest-900/50">{{ $meta }}</div>
            @elseif($subtitle)
                <p class="text-[13px] text-forest-900/50">{{ $subtitle }}</p>
            @endisset
        </div>
    </div>
    @if($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>

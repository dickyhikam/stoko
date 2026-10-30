@props(['icon', 'title'])

<div class="flex items-center justify-between gap-3">
    <div class="flex items-center gap-2.5">
        <span class="w-9 h-9 shrink-0 rounded-xl bg-canvas flex items-center justify-center text-forest-900/70"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
        <span class="font-semibold">{{ $title }}</span>
    </div>
    {{ $slot }}
</div>

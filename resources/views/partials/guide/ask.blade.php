{{-- Masih bingung → Bantuan. Dipakai di daftar & isi panduan. --}}
<a href="{{ route('support', ['dari' => '/'.request()->path()]) }}" wire:navigate class="tap flex items-center gap-3 rounded-[22px] bg-white border border-forest-900/10 p-4 hover:border-forest-900/25 transition">
    <span class="w-11 h-11 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="help" class="w-5 h-5" /></span>
    <span class="flex-1 min-w-0">
        <span class="block font-semibold text-[15px]">Masih bingung?</span>
        <span class="block text-[13px] text-forest-900/60">Tanya tim Tosellba. Kami balas di aplikasi.</span>
    </span>
    <x-icon name="chevron-right" class="w-4 h-4 shrink-0 text-forest-900/30" stroke="2.2" />
</a>

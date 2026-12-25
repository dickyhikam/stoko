<?php

use App\Support\WhatsNew;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Lainnya › Yang baru: daftar pembaruan Tosellba (config/changelog.php). Dibuka = penanda hilang. */
new
#[Layout('components.layouts.app')]
#[Title('Yang Baru')]
class extends Component
{
    public function mount(): void
    {
        if (WhatsNew::hasUnseen(auth()->user())) {
            WhatsNew::markSeen(auth()->user());
        }
    }

    public function with(): array
    {
        return ['entries' => WhatsNew::entries()];
    }
};
?>

<div class="space-y-4">
    <div class="flex items-center gap-2">
        <a href="{{ route('more') }}" wire:navigate class="tap shrink-0 w-10 h-10 rounded-2xl bg-white border border-forest-900/5 hover:border-forest-900/15 transition flex items-center justify-center" aria-label="Kembali">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
        <div>
            <h1 class="text-[24px] font-bold tracking-[-0.02em] leading-tight">Yang Baru</h1>
            <p class="text-[13px] text-forest-900/55">Perubahan di Tosellba, supaya tidak ada yang tiba-tiba berubah.</p>
        </div>
    </div>

    @forelse($entries as $e)
        <article class="rounded-2xl bg-white border border-forest-900/5 p-4 sm:p-5">
            <div class="text-[12px] font-semibold text-forest-900/50">{{ \Illuminate\Support\Carbon::parse($e['date'])->translatedFormat('j F Y') }}</div>
            <h2 class="mt-0.5 text-[17px] font-bold">{{ $e['title'] }}</h2>
            <ul class="mt-2 space-y-1.5 text-[14px] text-forest-900/75">
                @foreach($e['items'] as $item)
                    <li class="flex gap-2"><span class="mt-2 w-1.5 h-1.5 shrink-0 rounded-full bg-zest"></span><span>{{ $item }}</span></li>
                @endforeach
            </ul>
        </article>
    @empty
        <div class="rounded-2xl bg-white border border-dashed border-forest-900/15 p-6 text-center text-[14px] text-forest-900/50">Belum ada pembaruan.</div>
    @endforelse
</div>

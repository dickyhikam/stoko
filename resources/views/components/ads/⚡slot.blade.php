<?php

use App\Models\Ad;
use App\Support\Ads;
use App\Support\TenantContext;
use Livewire\Component;

/**
 * Satu slot iklan. Komponen terpisah: iklan dipilih & dihitung tayang sekali saat halaman
 * dibuka, tidak berganti setiap kali halaman induk memperbarui dirinya.
 */
new class extends Component
{
    public string $placement = 'dashboard';
    public bool $show = false;
    public ?int $adId = null;
    public ?array $adsense = null;

    public function mount(string $placement): void
    {
        $this->placement = array_key_exists($placement, Ads::PLACEMENTS) ? $placement : 'dashboard';
        $tenant = TenantContext::current();
        $this->show = Ads::shouldShow($tenant);
        if (! $this->show) {
            return;
        }
        $this->adId = Ads::pick($this->placement, $tenant)?->id;
        $this->adsense = $this->adId ? null : Ads::adsense($this->placement);
    }

    public function with(): array
    {
        return [
            'ad'      => $this->adId ? Ad::find($this->adId) : null,
            'isOwner' => TenantContext::role() === 'owner',
        ];
    }
};
?>

<div>
    @if($show)
        <aside aria-label="Iklan" class="relative rounded-[22px] bg-white border border-forest-900/5 p-3 sm:p-4">
            <div class="flex items-center justify-between gap-2 mb-2.5">
                <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase tracking-wider text-forest-900/40">
                    <span class="px-1.5 py-0.5 rounded bg-canvas">Iklan</span>
                    @if($ad) {{ $ad->advertiser }} @elseif(! $adsense) Tosellba @endif
                </span>
                @if($isOwner)
                    <a href="{{ route('more.plan', ['fitur' => 'no_ads']) }}" wire:navigate class="text-[11px] font-semibold text-forest-900/45 hover:text-forest-900">Hapus iklan</a>
                @endif
            </div>

            @if($ad)
                <a href="{{ route('ads.click', $ad) }}" target="_blank" rel="sponsored noopener" class="group flex items-center gap-3.5">
                    @if($ad->image_url)
                        <img src="{{ $ad->image_url }}" alt="" loading="lazy" class="w-16 h-16 sm:w-20 sm:h-20 shrink-0 rounded-2xl object-cover bg-canvas">
                    @else
                        <span class="w-16 h-16 sm:w-20 sm:h-20 shrink-0 rounded-2xl bg-gradient-to-br from-zest-soft to-canvas text-forest-800 flex items-center justify-center text-[22px] font-extrabold">{{ mb_strtoupper(mb_substr($ad->advertiser, 0, 1)) }}</span>
                    @endif
                    <span class="min-w-0 flex-1">
                        <span class="block text-[14.5px] font-bold leading-snug">{{ $ad->title }}</span>
                        @if($ad->body)<span class="mt-0.5 block text-[12.5px] text-forest-900/55 line-clamp-2">{{ $ad->body }}</span>@endif
                    </span>
                    <span class="hidden sm:inline-flex shrink-0 h-9 px-4 rounded-full bg-forest-900 text-white text-[12px] font-semibold items-center group-hover:bg-forest-800 transition">{{ $ad->cta }}</span>
                </a>
            @elseif($adsense)
                {{-- Google AdSense: skrip dimuat sekali per halaman, tiap slot didaftarkan saat tampil --}}
                <div wire:ignore x-data x-init="
                    if (! document.querySelector('script[data-adsbygoogle]')) {
                        const s = document.createElement('script');
                        s.async = true; s.crossOrigin = 'anonymous'; s.dataset.adsbygoogle = '1';
                        s.src = 'https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsense['client'] }}';
                        document.head.appendChild(s);
                    }
                    try { (window.adsbygoogle = window.adsbygoogle || []).push({}) } catch (e) {}
                ">
                    <ins class="adsbygoogle" style="display:block" data-ad-client="{{ $adsense['client'] }}" data-ad-slot="{{ $adsense['slot'] }}"
                         data-ad-format="auto" data-full-width-responsive="true"></ins>
                </div>
            @else
                {{-- Belum ada pengiklan: promo paket sendiri --}}
                <a href="{{ $isOwner ? route('more.plan', ['fitur' => 'no_ads']) : '#' }}" @if($isOwner) wire:navigate @endif class="group flex items-center gap-3.5">
                    <span class="w-16 h-16 sm:w-20 sm:h-20 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="sparkles" class="w-7 h-7" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[14.5px] font-bold leading-snug">Tambah kasir, stok & laporan lengkap</span>
                        <span class="mt-0.5 block text-[12.5px] text-forest-900/55">Paket Lengkap: tanpa iklan, tanpa batas barang, karyawan bisa ikut jualan.</span>
                    </span>
                    @if($isOwner)<span class="hidden sm:inline-flex shrink-0 h-9 px-4 rounded-full bg-zest text-forest-900 text-[12px] font-semibold items-center">Lihat paket</span>@endif
                </a>
            @endif
        </aside>
    @endif
</div>

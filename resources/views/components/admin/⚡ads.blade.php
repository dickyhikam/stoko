<?php

use App\Models\Ad;
use App\Models\AdminActivityLog;
use App\Support\Ads;
use App\Support\Limits;
use App\Support\PlanLimits;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new
#[Layout('components.layouts.admin')]
#[Title('Iklan')]
class extends Component
{
    use WithFileUploads;

    public bool $showForm = false;
    public ?int $editingId = null;
    public array $form = [];
    public $image = null;
    public bool $removeImage = false;

    public function open(?int $id = null): void
    {
        $this->resetValidation();
        $ad = $id ? Ad::findOrFail($id) : null;
        $this->editingId = $ad?->id;
        $this->image = null;
        $this->removeImage = false;
        $this->form = [
            'advertiser' => (string) $ad?->advertiser,
            'title'      => (string) $ad?->title,
            'body'       => (string) $ad?->body,
            'cta'        => $ad?->cta ?? 'Lihat',
            'url'        => (string) $ad?->url,
            'placements' => $ad?->placements ?? array_keys(Ads::PLACEMENTS),
            'audience'   => $ad?->audience ?? 'all',
            'starts_at'  => $ad?->starts_at?->format('Y-m-d'),
            'ends_at'    => $ad?->ends_at?->format('Y-m-d'),
            'weight'     => $ad?->weight ?? 1,
            'is_active'  => $ad?->is_active ?? true,
        ];
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.advertiser'   => ['required', 'string', 'max:80'],
            'form.title'        => ['required', 'string', 'max:80'],
            'form.body'         => ['nullable', 'string', 'max:160'],
            'form.cta'          => ['required', 'string', 'max:30'],
            // Hanya http(s): link iklan dibuka pengguna toko, jangan sampai javascript: dsb.
            'form.url'          => ['required', 'url:http,https', 'max:500'],
            'form.placements'   => ['required', 'array', 'min:1'],
            'form.placements.*' => [Rule::in(array_keys(Ads::PLACEMENTS))],
            'form.audience'     => ['required', Rule::in(array_keys(Ads::AUDIENCES))],
            'form.starts_at'    => ['nullable', 'date', ...Limits::DATE],
            'form.ends_at'      => ['nullable', 'date', ...Limits::DATE, 'after_or_equal:form.starts_at'],
            'form.weight'       => ['required', 'integer', 'min:1', 'max:10'],
            'form.is_active'    => ['boolean'],
            'image'             => ['nullable', 'image', 'max:1024'],
        ], [
            'form.placements.required' => 'Pilih minimal satu tempat tayang.',
            'form.starts_at.after' => Limits::DATE_MESSAGE, 'form.starts_at.before' => Limits::DATE_MESSAGE, 'form.ends_at.after' => Limits::DATE_MESSAGE, 'form.ends_at.before' => Limits::DATE_MESSAGE,
        ], [
            'form.advertiser' => 'Pengiklan', 'form.title' => 'Judul', 'form.body' => 'Teks', 'form.cta' => 'Tombol',
            'form.url' => 'Link tujuan', 'form.starts_at' => 'Tanggal mulai', 'form.ends_at' => 'Tanggal selesai', 'form.weight' => 'Bobot', 'image' => 'Gambar',
        ])['form'];

        $data['body'] = trim((string) $data['body']) ?: null;
        $data['starts_at'] = $data['starts_at'] ? \Illuminate\Support\Carbon::parse($data['starts_at'])->startOfDay() : null;
        $data['ends_at'] = $data['ends_at'] ? \Illuminate\Support\Carbon::parse($data['ends_at'])->endOfDay() : null;
        $data['placements'] = array_values(array_intersect(array_keys(Ads::PLACEMENTS), $data['placements']));

        $ad = $this->editingId ? Ad::findOrFail($this->editingId) : new Ad;
        $before = $ad->exists ? $ad->only(['title', 'url', 'placements', 'audience', 'is_active']) : null;
        $oldImage = $ad->image_path;
        if ($this->image) {
            $data['image_path'] = $this->image->store('ads', 'public');
        } elseif ($this->removeImage) {
            $data['image_path'] = null;
        }
        $ad->fill($data)->save();
        if ($oldImage && $oldImage !== $ad->image_path) {
            Storage::disk('public')->delete($oldImage);
        }

        AdminActivityLog::record($before ? 'ad.update' : 'ad.create', $ad->advertiser.' · '.$ad->title,
            $before ? ['sebelum' => $before, 'sesudah' => $ad->only(array_keys($before))] : null);
        $this->showForm = false;
        $this->dispatch('toast', message: 'Iklan disimpan');
    }

    public function clearImage(): void
    {
        $this->image = null;
        $this->removeImage = true;
    }

    public function toggle(int $id): void
    {
        $ad = Ad::findOrFail($id);
        $ad->update(['is_active' => ! $ad->is_active]);
        AdminActivityLog::record($ad->is_active ? 'ad.show' : 'ad.hide', $ad->advertiser.' · '.$ad->title);
    }

    public function delete(int $id): void
    {
        $ad = Ad::findOrFail($id);
        AdminActivityLog::record('ad.delete', $ad->advertiser.' · '.$ad->title, $ad->only(['url', 'impressions', 'clicks']));
        if ($ad->image_path) {
            Storage::disk('public')->delete($ad->image_path);
        }
        $ad->delete();
        $this->showForm = false;
        $this->dispatch('toast', message: 'Iklan dihapus');
    }

    public function with(): array
    {
        $ads = Ad::orderByDesc('is_active')->latest()->get();

        return [
            'ads'         => $ads,
            'impressions' => (int) $ads->sum('impressions'),
            'clicks'      => (int) $ads->sum('clicks'),
            'liveCount'   => $ads->filter->isLive()->count(),
            'audience'    => Ads::audience()->count(),
            'adPlans'     => implode(' & ', Ads::plans()),
            'adsense'     => collect(array_keys(Ads::PLACEMENTS))->mapWithKeys(fn ($p) => [$p => Ads::adsense($p) !== null]),
            'client'      => config('services.adsense.client'),
        ];
    }
};
?>

@php
    $num = fn ($n) => number_format((int) $n, 0, ',', '.');
    $input = 'mt-1.5 block w-full h-11 rounded-2xl border-forest-900/10 bg-white text-[14px] focus:border-forest-700 focus:ring-4 focus:ring-zest/40';
    $previewImage = $image && method_exists($image, 'isPreviewable') && $image->isPreviewable() ? $image->temporaryUrl()
        : (! $removeImage && $editingId ? Ad::find($editingId)?->image_url : null);
@endphp

<div class="space-y-5">
    <x-admin.ui.page-header icon="zap" title="Iklan" :subtitle="$adPlans ? 'Tayang di toko '.$adPlans.': Beranda, Laporan, dan menu Lainnya. Tidak pernah di kasir atau struk.' : 'Tidak tayang di mana pun: semua paket punya fitur Tanpa iklan. Ubah di Paket & Akses.'">
        <button type="button" wire:click="open" class="tap h-10 pl-4 pr-1.5 rounded-lg bg-forest-900 text-white text-[13px] font-semibold inline-flex items-center gap-2">
            Iklan baru <span class="w-7 h-7 rounded-full bg-zest text-forest-900 flex items-center justify-center"><x-icon name="plus" class="w-3.5 h-3.5" stroke="2.4" /></span>
        </button>
    </x-admin.ui.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3">
        @foreach([
            ['store', 'Toko yang melihat iklan', $num($audience), $adPlans ?: 'semua paket bebas iklan'],
            ['zap', 'Iklan tayang', $liveCount.' / '.$ads->count(), 'aktif & dalam jadwal'],
            ['monitor', 'Total tayangan', $num($impressions), 'sejak iklan dibuat'],
            ['arrow-up-right', 'Klik', $num($clicks), $impressions ? 'CTR '.number_format($clicks / $impressions * 100, 2, ',', '.').'%' : 'belum ada tayangan'],
        ] as [$icon, $label, $value, $hint])
            <div class="rounded-2xl bg-white border border-forest-900/5 p-5">
                <span class="w-9 h-9 rounded-xl bg-canvas text-forest-900/70 flex items-center justify-center"><x-icon :name="$icon" class="w-[18px] h-[18px]" /></span>
                <div class="mt-4 text-[26px] font-extrabold tracking-tight leading-none">{{ $value }}</div>
                <div class="mt-1 text-[13px] font-semibold">{{ $label }}</div>
                <div class="text-[12px] text-forest-900/45">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid xl:grid-cols-[minmax(0,1fr)_320px] gap-3 items-start">
        {{-- Daftar iklan --}}
        <div class="rounded-2xl bg-white border border-forest-900/5 overflow-hidden">
            @forelse($ads as $ad)
                @php $live = $ad->isLive(); @endphp
                <div wire:key="ad-{{ $ad->id }}" class="flex items-center gap-4 px-5 py-4 border-b border-forest-900/5 last:border-0 {{ $ad->is_active ? '' : 'opacity-55' }}">
                    @if($ad->image_url)
                        <img src="{{ $ad->image_url }}" alt="" class="w-14 h-14 shrink-0 rounded-2xl object-cover bg-canvas">
                    @else
                        <span class="w-14 h-14 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center text-[18px] font-extrabold">{{ mb_strtoupper(mb_substr($ad->advertiser, 0, 1)) }}</span>
                    @endif
                    <button type="button" wire:click="open({{ $ad->id }})" class="min-w-0 flex-1 text-left">
                        <div class="text-[11px] font-semibold text-forest-900/45 truncate">{{ $ad->advertiser }} · {{ Ads::AUDIENCES[$ad->audience] ?? $ad->audience }}</div>
                        <div class="font-semibold text-[14px] truncate">{{ $ad->title }}</div>
                        <div class="mt-1 flex flex-wrap gap-1">
                            @foreach((array) $ad->placements as $pl)
                                <span class="px-2 py-0.5 rounded-lg bg-canvas text-[11px] text-forest-900/60">{{ \Illuminate\Support\Str::before(Ads::PLACEMENTS[$pl] ?? $pl, ' (') }}</span>
                            @endforeach
                            @if($ad->ends_at)<span class="px-2 py-0.5 rounded-lg text-[11px] {{ $ad->ends_at->isPast() ? 'bg-rose-50 text-rose-600' : 'bg-canvas text-forest-900/60' }}">s.d. {{ $ad->ends_at->translatedFormat('j M') }}</span>@endif
                        </div>
                    </button>
                    <div class="hidden sm:block text-right shrink-0 w-28">
                        <div class="text-[13px] font-semibold">{{ $num($ad->impressions) }} <span class="font-normal text-forest-900/45">tayang</span></div>
                        <div class="text-[12px] text-forest-900/50">{{ $num($ad->clicks) }} klik{{ $ad->ctr() !== null ? ' · '.number_format($ad->ctr(), 1, ',', '.').'%' : '' }}</div>
                    </div>
                    <button type="button" wire:click="toggle({{ $ad->id }})"
                            class="tap shrink-0 h-8 px-3 rounded-lg text-[12px] font-semibold {{ $live ? 'bg-zest-soft text-forest-800' : ($ad->is_active ? 'bg-amber-50 text-amber-700' : 'bg-canvas text-forest-900/50') }}">
                        {{ $live ? 'Tayang' : ($ad->is_active ? 'Di luar jadwal' : 'Berhenti') }}
                    </button>
                </div>
            @empty
                <div class="p-10 text-center">
                    <span class="mx-auto w-12 h-12 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center"><x-icon name="zap" class="w-6 h-6" /></span>
                    <div class="mt-3 font-semibold">Belum ada iklan</div>
                    <p class="mt-1 text-[13px] text-forest-900/50 max-w-sm mx-auto">Selama kosong, slot berisi {{ $client ? 'Google AdSense' : 'promo '.PlanLimits::label() }}. Tambahkan iklan dari supplier, distributor, atau mitra.</p>
                </div>
            @endforelse
        </div>

        {{-- Urutan isi slot & AdSense --}}
        <div class="rounded-2xl bg-forest-900 text-white p-5">
            <div class="font-semibold">Isi slot iklan</div>
            <ol class="mt-3 space-y-2.5 text-[13px]">
                <li class="flex gap-2.5"><span class="w-5 h-5 shrink-0 rounded-full bg-zest text-forest-900 text-[11px] font-bold flex items-center justify-center">1</span><span>Iklan di halaman ini (acak sesuai bobot & jenis usaha)</span></li>
                <li class="flex gap-2.5"><span class="w-5 h-5 shrink-0 rounded-full bg-white/15 text-[11px] font-bold flex items-center justify-center">2</span><span>Google AdSense — {{ $client ? 'terpasang ('.$client.')' : 'belum dipasang' }}</span></li>
                <li class="flex gap-2.5"><span class="w-5 h-5 shrink-0 rounded-full bg-white/15 text-[11px] font-bold flex items-center justify-center">3</span><span>Promo {{ PlanLimits::label() }}</span></li>
            </ol>
            <div class="mt-4 pt-4 border-t border-white/10 space-y-1.5 text-[12px]">
                @foreach(Ads::PLACEMENTS as $key => $label)
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-white/60">{{ $label }}</span>
                        <span class="font-semibold {{ $adsense[$key] ? 'text-zest' : 'text-white/35' }}">{{ $adsense[$key] ? 'AdSense siap' : 'Tanpa AdSense' }}</span>
                    </div>
                @endforeach
            </div>
            <p class="mt-4 text-[11.5px] text-white/45 leading-relaxed">AdSense diatur lewat <code class="text-white/70">ADSENSE_CLIENT</code> & <code class="text-white/70">ADSENSE_SLOT_*</code> di .env. Blokir iklan aplikasi kasir pesaing dari menu Blocking controls di AdSense.</p>
        </div>
    </div>

    {{-- Form --}}
    <div x-data x-show="$wire.showForm" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50 p-0 sm:p-4">
        <form novalidate wire:submit="save" @click.outside="$wire.showForm = false"
              class="w-full sm:max-w-3xl max-h-[92vh] overflow-y-auto bg-canvas rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 sm:p-6">
            <div class="flex items-center justify-between">
                <div class="text-[18px] font-bold">{{ $editingId ? 'Ubah iklan' : 'Iklan baru' }}</div>
                <button type="button" wire:click="$set('showForm', false)" class="w-9 h-9 rounded-lg bg-white flex items-center justify-center" aria-label="Tutup"><x-icon name="x" class="w-4 h-4" /></button>
            </div>

            <div class="mt-4 grid md:grid-cols-[minmax(0,1fr)_280px] gap-5">
                <div class="space-y-3.5">
                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block"><span class="text-[13px] font-semibold">Pengiklan<x-ui.req /></span>
                            <input type="text" wire:model.live.debounce.300ms="form.advertiser" maxlength="80" placeholder="Grosir Sinar Jaya" class="{{ $input }}">
                            @error('form.advertiser')<span data-error="form.advertiser" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="text-[13px] font-semibold">Tombol<x-ui.req /></span>
                            <input type="text" wire:model.live.debounce.300ms="form.cta" maxlength="30" placeholder="Pesan sekarang" class="{{ $input }}">
                            @error('form.cta')<span data-error="form.cta" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                    </div>
                    <label class="block"><span class="text-[13px] font-semibold">Judul<x-ui.req /></span>
                        <input type="text" wire:model.live.debounce.300ms="form.title" maxlength="80" placeholder="Minyak goreng 2 L lebih murah Rp 3.000" class="{{ $input }}">
                        @error('form.title')<span data-error="form.title" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                    <label class="block"><span class="text-[13px] font-semibold">Teks <span class="font-normal text-forest-900/40">(opsional, maks. 160)</span></span>
                        <textarea wire:model.live.debounce.300ms="form.body" maxlength="160" rows="2" class="mt-1.5 block w-full rounded-2xl border-forest-900/10 bg-white text-[14px] focus:border-forest-700 focus:ring-4 focus:ring-zest/40"></textarea></label>
                    <label class="block"><span class="text-[13px] font-semibold">Link tujuan<x-ui.req /></span>
                        <input type="url" wire:model="form.url" maxlength="500" placeholder="https://" class="{{ $input }}">
                        @error('form.url')<span data-error="form.url" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>

                    <div>
                        <span class="text-[13px] font-semibold">Tayang di<x-ui.req /></span>
                        <div class="mt-1.5 flex flex-wrap gap-2">
                            @foreach(Ads::PLACEMENTS as $key => $label)
                                <label class="cursor-pointer">
                                    <input type="checkbox" wire:model="form.placements" value="{{ $key }}" class="peer sr-only">
                                    <span class="inline-flex h-9 px-3.5 items-center rounded-lg border text-[12.5px] font-semibold transition bg-white border-forest-900/10 text-forest-900/60 peer-checked:bg-forest-900 peer-checked:border-forest-900 peer-checked:text-white">{{ \Illuminate\Support\Str::before($label, ' (') }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('form.placements')<span data-error="form.placements" class="text-rose-600 text-xs">{{ $message }}</span>@enderror
                    </div>

                    <div class="grid sm:grid-cols-2 gap-3">
                        <label class="block"><span class="text-[13px] font-semibold">Untuk<x-ui.req /></span>
                            <x-ui.select wire:model="form.audience" :options="Ads::AUDIENCES" wrapper="mt-1" /></label>
                        <label class="block"><span class="text-[13px] font-semibold">Bobot tayang<x-ui.req /> <span class="font-normal text-forest-900/40">(1–10)</span></span>
                            <input type="number" min="1" max="10" wire:model="form.weight" class="{{ $input }}">
                            @error('form.weight')<span data-error="form.weight" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="text-[13px] font-semibold">Mulai</span>
                            <x-ui.date wire:model="form.starts_at" placeholder="Langsung tayang" :clearable="true" wrapper="mt-1" />
                            @error('form.starts_at')<span data-error="form.starts_at" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="text-[13px] font-semibold">Selesai</span>
                            <x-ui.date wire:model="form.ends_at" placeholder="Tanpa batas" :clearable="true" wrapper="mt-1" />
                            @error('form.ends_at')<span data-error="form.ends_at" class="text-rose-600 text-xs">{{ $message }}</span>@enderror</label>
                    </div>
                    <label class="flex items-center gap-2 text-[13px] font-medium"><input type="checkbox" wire:model="form.is_active" class="rounded border-forest-900/20 text-forest-900 focus:ring-zest"> Tayangkan</label>
                </div>

                {{-- Pratinjau seperti di Beranda toko --}}
                <div>
                    <span class="text-[13px] font-semibold">Pratinjau</span>
                    <div class="mt-1.5 rounded-2xl bg-white border border-forest-900/5 p-3.5">
                        <div class="flex items-center justify-between mb-2.5 text-[10px] font-bold uppercase tracking-wider text-forest-900/40">
                            <span><span class="px-1.5 py-0.5 rounded bg-canvas">Iklan</span> {{ $form['advertiser'] ?? '' }}</span>
                            <span class="normal-case tracking-normal font-semibold text-[11px]">Hapus iklan</span>
                        </div>
                        <div class="flex items-center gap-3">
                            @if($previewImage)
                                <img src="{{ $previewImage }}" alt="" class="w-16 h-16 shrink-0 rounded-2xl object-cover">
                            @else
                                <span class="w-16 h-16 shrink-0 rounded-2xl bg-zest-soft text-forest-800 flex items-center justify-center text-[20px] font-extrabold">{{ mb_strtoupper(mb_substr($form['advertiser'] ?? '', 0, 1)) ?: '?' }}</span>
                            @endif
                            <span class="min-w-0">
                                <span class="block text-[14px] font-bold leading-snug break-words">{{ ($form['title'] ?? '') ?: 'Judul iklan' }}</span>
                                @if($form['body'] ?? '')<span class="mt-0.5 block text-[12px] text-forest-900/55 break-words">{{ $form['body'] }}</span>@endif
                            </span>
                        </div>
                        <span class="mt-3 flex h-9 rounded-full bg-forest-900 text-white text-[12px] font-semibold items-center justify-center">{{ ($form['cta'] ?? '') ?: 'Lihat' }}</span>
                    </div>

                    <label class="mt-3 flex items-center justify-center gap-2 h-11 rounded-2xl border border-dashed border-forest-900/20 bg-white text-[13px] font-semibold text-forest-900/60 cursor-pointer hover:border-forest-900/40">
                        <x-icon name="plus" class="w-4 h-4" /> {{ $previewImage ? 'Ganti gambar' : 'Gambar persegi (maks. 1 MB)' }}
                        <input type="file" wire:model="image" accept="image/*" class="sr-only">
                    </label>
                    @error('image')<span data-error="image" class="text-rose-600 text-xs">{{ $message }}</span>@enderror
                    @if($previewImage)
                        <button type="button" wire:click="clearImage" class="mt-1.5 text-[12px] font-semibold text-rose-600">Hapus gambar</button>
                    @endif
                </div>
            </div>

            <div class="mt-6 flex gap-2">
                @if($editingId)
                    <button type="button" wire:click="delete({{ $editingId }})" wire:confirm="Hapus iklan ini beserta statistiknya?" class="tap h-11 px-4 rounded-lg border border-rose-200 text-rose-600 text-[13px] font-semibold">Hapus</button>
                @endif
                <button type="button" wire:click="$set('showForm', false)" class="tap ml-auto h-11 px-5 rounded-lg bg-white text-[13px] font-semibold">Batal</button>
                <button type="submit" wire:loading.attr="disabled" class="tap h-11 px-6 rounded-lg bg-forest-900 text-white text-[13px] font-semibold disabled:opacity-60">Simpan</button>
            </div>
        </form>
    </div>
</div>

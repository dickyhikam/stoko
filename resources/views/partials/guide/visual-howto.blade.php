{{-- Cara pakai "Kenali barang dari kamera" (fitur visual_scan, toko). Dibuka lewat event `visual-howto`:
     detail { auto: true } = muncul sendiri sekali per pengguna (tur 'visual' di App\Support\Guide).
     $canTeach: owner/admin, yang bisa mengajari kamera di halaman Barang. $fromPos: dibuka dari layar jual. --}}
@php
    $canTeach = $canTeach ?? false;
    $fromPos = $fromPos ?? false;
    $steps = [
        [$canTeach ? 'Ajari kamera sekali' : 'Pemilik atau admin mengajari kamera',
            ($canTeach ? 'Di halaman Barang, ketuk ikon kamera di barang yang tidak punya barcode.' : 'Lewat ikon kamera di halaman Barang, cukup sekali per barang.')
            .' Taruh barang di tengah bingkai, tekan Mulai rekam, lalu putar barang pelan-pelan selama beberapa detik.'],
        ['Arahkan di layar jual', 'Ketuk tombol kamera di sebelah kolom cari, pilih tab Barang, taruh barang di bingkai, lalu tekan Kenali.'],
        ['Pilih tebakan yang benar', 'Muncul sampai 3 tebakan dengan persen kecocokan. Ketuk yang benar, barang masuk keranjang. Pilihan itu ikut diingat, jadi makin sering dipakai makin akurat.'],
    ];
@endphp
<div wire:ignore
     x-data="{
        open: false,
        seen: @js(\App\Support\Guide::hasSeen(auth()->user(), 'visual')),
        show(auto) {
            if (auto && this.seen) return
            this.open = true
        },
        close() {
            this.open = false
            this.markSeen()
        },
        markSeen() {
            this.$dispatch('visual-howto-closed')
            if (this.seen) return
            this.seen = true
            fetch(@js(route('guide.seen', 'visual')), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '', Accept: 'application/json' },
                keepalive: true,   // tetap terkirim walau langsung pindah ke halaman Barang
            }).catch(() => {})
        },
     }"
     @visual-howto.window="show($event.detail?.auto)" @visual-howto-dismiss.window="markSeen()" @keydown.escape.window="open && close()">
    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-[80] flex items-end sm:items-center justify-center bg-forest-950/60 sm:px-4"
             role="dialog" aria-modal="true" aria-labelledby="visual-howto-title">
            <div @click.outside="close()" class="w-full sm:max-w-md max-h-[90vh] overflow-y-auto overscroll-contain bg-white text-forest-900 font-display rounded-t-[28px] sm:rounded-[28px] shadow-2xl p-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]">
                <div class="flex items-center justify-between gap-3">
                    <span class="inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full bg-zest-soft text-[11px] font-bold text-forest-800">
                        <x-icon name="sparkles" class="w-3 h-3" /> Panduan
                    </span>
                    <button type="button" @click="close()" class="w-9 h-9 rounded-full hover:bg-canvas flex items-center justify-center text-forest-900/50" aria-label="Tutup">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                    </button>
                </div>

                <div class="mt-3 flex items-start gap-3">
                    <span class="w-11 h-11 shrink-0 rounded-2xl bg-forest-900 text-zest flex items-center justify-center"><x-icon name="camera" class="w-5 h-5" /></span>
                    <div class="min-w-0">
                        <h2 id="visual-howto-title" class="text-[19px] font-bold leading-snug">Kenali barang tanpa barcode</h2>
                        <p class="mt-0.5 text-[13px] text-forest-900/60 leading-snug">Untuk gorengan, rokok ketengan, kue titipan, atau barang curah.</p>
                    </div>
                </div>

                <ol class="mt-5 space-y-4">
                    @foreach($steps as [$title, $body])
                        <li class="flex gap-3">
                            <span class="w-7 h-7 shrink-0 rounded-full bg-zest text-forest-900 text-[13px] font-extrabold flex items-center justify-center">{{ $loop->iteration }}</span>
                            <div class="min-w-0">
                                <div class="text-[15px] font-bold leading-snug">{{ $title }}</div>
                                <p class="mt-0.5 text-[13px] text-forest-900/65 leading-relaxed">{{ $body }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>

                <div class="mt-5 rounded-2xl bg-canvas p-4">
                    <div class="text-[13px] font-bold">Supaya akurat</div>
                    <ul class="mt-1.5 space-y-1 text-[13px] text-forest-900/65">
                        @foreach(['Cahaya terang, jangan membelakangi lampu.', 'Latar polos dan satu barang saja di bingkai.', 'Kemasan yang mirip (beda rasa saja) lebih aman pakai barcode.'] as $tip)
                            <li class="flex gap-2"><span class="mt-[7px] w-1.5 h-1.5 shrink-0 rounded-full bg-forest-900/40"></span>{{ $tip }}</li>
                        @endforeach
                    </ul>
                </div>

                <p class="mt-3 flex gap-2 text-[12px] text-forest-900/50 leading-snug">
                    <x-icon name="lock" class="w-3.5 h-3.5 shrink-0 mt-px" />
                    Foto tidak diunggah. HP hanya mengirim ringkasan berupa angka ("sidik jari") ke server untuk dicocokkan.
                </p>

                <div class="mt-5 grid {{ $fromPos && $canTeach ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
                    @if($fromPos && $canTeach)
                        <a href="{{ route('products') }}" @click="markSeen()" class="tap h-12 rounded-full border border-forest-900/15 text-[14px] font-semibold flex items-center justify-center">Ajari di halaman Barang</a>
                    @endif
                    <button type="button" @click="close()" class="tap h-12 rounded-full bg-forest-900 text-white text-[14px] font-semibold">Mengerti</button>
                </div>
            </div>
        </div>
    </template>
</div>

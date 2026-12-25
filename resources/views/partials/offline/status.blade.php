{{-- Status offline & jumlah transaksi yang belum terkirim (Alpine.store('offline'), resources/js/offline-queue.js).
     Diketuk membuka partials/offline/pending. --}}
<span x-show="!$store.offline.online" x-cloak class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-lg bg-amber-100 text-amber-900 text-[12px] font-semibold">
    <span class="w-2 h-2 rounded-full bg-amber-500"></span> Offline
</span>
<button type="button" x-show="$store.offline.pending.length" x-cloak @click="$store.offline.listOpen = true"
        class="tap inline-flex items-center h-7 px-2.5 rounded-lg text-[12px] font-semibold transition-colors"
        :class="$store.offline.failed.length || $store.offline.needLogin ? 'bg-rose-50 text-rose-700 border border-rose-200' : 'bg-forest-900/[0.06] text-forest-900 hover:bg-forest-900/10'"
        x-text="$store.offline.pending.length + ' belum terkirim'"></button>
{{-- Koneksi lambat / server tidak menjawab padahal HP "online": kasir toko bisa pindah ke kasir darurat sendiri --}}
@if($emergency ?? false)
    <button type="button" x-show="$store.offline.online && $store.offline.slow && ! $store.offline.down" x-cloak @click="$store.offline.goDown()"
            class="tap inline-flex items-center gap-1.5 h-7 px-2.5 rounded-lg bg-amber-100 text-amber-900 text-[12px] font-semibold">
        <span class="w-2 h-2 rounded-full bg-amber-500"></span> Koneksi lambat · pakai kasir darurat
    </button>
@endif

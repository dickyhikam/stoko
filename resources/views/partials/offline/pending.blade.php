{{-- Transaksi yang belum terkirim (tersimpan di HP). Dibuka dari partials/offline/status. Berdiri sendiri: tidak butuh data kasir. --}}
<div data-offline-list x-show="$store.offline.listOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[75] flex items-end sm:items-center justify-center bg-forest-950/50">
    <div @click.outside="$store.offline.listOpen = false" class="w-full sm:max-w-md max-h-[85vh] flex flex-col bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5">
        <div class="flex items-center justify-between gap-2">
            <div class="text-[18px] font-bold">Belum terkirim</div>
            <button type="button" @click="$store.offline.listOpen = false" class="w-9 h-9 rounded-lg hover:bg-canvas flex items-center justify-center text-forest-900/50" aria-label="Tutup">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
            </button>
        </div>
        <p class="mt-1 text-[13px] text-forest-900/55">Tersimpan di HP ini dan dikirim otomatis saat internet ada. Jangan hapus data browser sebelum semuanya terkirim.</p>
        <p x-show="$store.offline.needLogin" class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-[13px] text-amber-900">
            Sesi habis atau paket tidak aktif. <a href="{{ route('login') }}" class="font-semibold underline">Masuk lagi</a> supaya transaksi terkirim.
        </p>
        <ul class="mt-3 flex-1 min-h-0 overflow-y-auto overscroll-contain divide-y divide-forest-900/5">
            <template x-for="e in $store.offline.pending" :key="e.uuid">
                <li class="py-2.5">
                    <div class="flex items-baseline justify-between gap-2 text-[14px]">
                        <span class="min-w-0 truncate">
                            <b class="tabular-nums" x-text="new Date(e.occurred_at).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })"></b>
                            <span class="text-forest-900/60" x-text="[e.display?.channel, e.display?.label, e.display?.items + ' item', e.later ? 'bayar nanti' : null, e.debt ? 'hutang' : null].filter(Boolean).join(' · ')"></span>
                        </span>
                        <b class="shrink-0" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(e.display?.total ?? 0)"></b>
                    </div>
                    <template x-if="e.failed">
                        <div class="mt-1 flex items-start justify-between gap-3">
                            <span class="text-[12px] text-rose-600" x-text="'Ditolak: ' + e.failed"></span>
                            <button type="button" @click="if (confirm('Hapus transaksi ini dari HP? Penjualannya tidak akan masuk laporan.')) $store.offline.discard(e)"
                                    class="shrink-0 text-[12px] font-semibold text-rose-600">Hapus</button>
                        </div>
                    </template>
                </li>
            </template>
        </ul>
        <p x-show="$store.offline.failed.length" class="mt-2 text-[12px] text-forest-900/50">Yang ditolak: perbaiki penyebabnya (mis. aktifkan lagi {{ mb_strtolower(\App\Support\BusinessType::term('product')) }}nya), lalu kirim lagi.</p>
        <button type="button" @click="$store.offline.flush(true)" :disabled="$store.offline.syncing || !$store.offline.online"
                class="mt-3 w-full h-12 rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40"
                x-text="$store.offline.syncing ? 'Mengirim…' : ($store.offline.online ? 'Kirim sekarang' : 'Menunggu internet')"></button>
    </div>
</div>

{{-- Kasir darurat toko saat internet putus (resources/js/offline-sell.js). Menutupi POS biasa selama offline.
     Butuh $qrisUrl & $payMethods dari sales/⚡pos. wire:ignore: keranjang di HP tidak ikut di-render ulang Livewire. --}}
<div wire:ignore @pos-offline-scan.window="scanned($event.detail)" x-data="offlineSell({ catalogUrl: @js(route('pos.catalog')), qrisEnabled: @js(isset($payMethods['qris'])), qrisUrl: @js($qrisUrl) })">
    <div x-show="open" x-cloak class="fixed inset-0 z-[60] bg-canvas text-forest-900 font-display flex flex-col">

        {{-- Kepala --}}
        <header class="shrink-0 bg-forest-900 text-white px-4 py-3 pt-[max(0.75rem,env(safe-area-inset-top))]">
            <div class="max-w-5xl mx-auto flex items-center gap-3">
                <span class="w-10 h-10 shrink-0 rounded-2xl flex items-center justify-center"
                      :class="$store.offline.usable ? 'bg-zest text-forest-900' : 'bg-amber-400 text-forest-900'">
                    <x-icon name="wifi-off" class="w-5 h-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="text-[16px] font-bold leading-tight">Kasir darurat</div>
                    <div class="text-[12px] text-white/60 truncate"
                         x-text="$store.offline.usable ? 'Internet sudah kembali. Selesaikan transaksi ini dulu.' : ($store.offline.online ? 'Server tidak terjangkau. Transaksi disimpan di HP, terkirim otomatis nanti.' : 'Internet putus. Transaksi disimpan di HP, terkirim otomatis nanti.')"></div>
                </div>
                <button type="button" x-show="$store.offline.pending.length" x-cloak @click="$store.offline.listOpen = true"
                        class="tap shrink-0 h-9 px-3 rounded-lg bg-white/10 text-[12px] font-semibold"
                        x-text="$store.offline.pending.length + ' belum terkirim'"></button>
                <button type="button" x-show="$store.offline.online && ! lines.length" x-cloak @click="back()"
                        class="tap shrink-0 h-9 px-3 rounded-lg bg-zest text-forest-900 text-[12px] font-bold">Kasir biasa</button>
            </div>
        </header>

        <div class="flex-1 min-h-0 overflow-y-auto overscroll-contain">
            {{-- HP: pesanan di atas daftar barang supaya selalu terlihat; layar lebar: berdampingan --}}
            <div class="max-w-5xl mx-auto p-4 pb-6 flex flex-col gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-5 lg:items-start">

                {{-- Cari / scan + daftar barang --}}
                <section class="min-w-0">
                    <div class="flex items-center gap-2">
                    <div class="relative flex-1 min-w-0">
                        <svg class="w-5 h-5 text-forest-900/35 absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5" stroke-linecap="round"/></svg>
                        <input aria-label="Cari atau scan barang" type="text" x-ref="q" x-model="query" @keydown.enter.prevent="enter()" placeholder="Cari nama atau scan barcode…"
                               autocomplete="off" class="auth-input !h-12 pl-12 !text-[16px]">
                    </div>
                    {{-- Hanya kalau browser punya pemindai sendiri: pemindai cadangan harus diunduh, dan di sini internetnya putus --}}
                    <button type="button" x-show="cameraReady" x-cloak @click="$dispatch('pos-camera')" aria-label="Scan pakai kamera" title="Scan pakai kamera"
                            class="tap shrink-0 h-12 w-12 rounded-lg bg-forest-900 text-zest flex items-center justify-center"><x-icon name="barcode" class="w-5 h-5" /></button>
                    </div>
                    <p x-show="error" x-text="error" role="alert" class="mt-2 text-[13px] text-rose-600"></p>
                    <p x-show="hint" x-text="hint" role="status" class="mt-2 text-[13px] text-forest-900/65"></p>

                    <div x-show="catalog === 'missing'" x-cloak class="mt-3 rounded-2xl bg-amber-50 border border-amber-200 p-4 text-[13px] text-amber-900">
                        Daftar barang belum tersimpan di HP ini. Buka halaman Jual sekali saat ada internet, supaya barang bisa dicari saat offline.
                    </div>

                    <ul class="mt-3 rounded-2xl bg-white border border-forest-900/5 divide-y divide-forest-900/5 overflow-hidden">
                        <template x-for="p in results" :key="p.id">
                            <li>
                                <button type="button" @click="add(p)" class="w-full px-4 py-3 flex items-center gap-3 text-left hover:bg-canvas active:bg-zest-soft">
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-[14px] font-semibold truncate" x-text="p.name"></span>
                                        <span class="block text-[12px] text-forest-900/45" x-text="(p.barcode ? p.barcode + ' · ' : '') + (p.track ? 'stok ' + p.stock : '')"></span>
                                    </span>
                                    <span class="shrink-0 text-[14px] font-bold" x-text="rupiah(p.price)"></span>
                                    <span x-show="qtyOf(p)" class="shrink-0 min-w-6 h-6 px-1.5 rounded-lg bg-forest-900 text-zest text-[12px] font-bold flex items-center justify-center" x-text="qtyOf(p)"></span>
                                </button>
                            </li>
                        </template>
                        <li x-show="catalog === 'ready' && ! results.length" class="px-4 py-6 text-center text-[13px] text-forest-900/50">Barang tidak ditemukan.</li>
                    </ul>
                    <p class="mt-2 px-1 text-[12px] text-forest-900/45">Harga dari salinan terakhir di HP. Saat terkirim, harga dihitung ulang server.</p>
                </section>

                {{-- Keranjang --}}
                <aside class="order-first lg:order-none rounded-2xl bg-white border border-forest-900/5 p-4 lg:sticky lg:top-4">
                    <div class="flex items-center justify-between">
                        <h2 class="text-[16px] font-bold">Pesanan <span x-show="itemCount" class="text-forest-900/45 font-semibold" x-text="'· ' + itemCount"></span></h2>
                        <button type="button" x-show="lines.length" @click="if (confirm('Kosongkan pesanan?')) clear()" class="text-[13px] font-semibold text-rose-600">Kosongkan</button>
                    </div>
                    <p x-show="! lines.length" class="mt-3 text-[13px] text-forest-900/45">Ketuk barang atau scan barcode.</p>
                    <ul class="mt-2 divide-y divide-forest-900/5">
                        <template x-for="l in lines" :key="l.product_id">
                            <li class="py-2.5 flex items-center gap-2">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[14px] font-semibold truncate" x-text="l.name"></span>
                                    <span class="block text-[12px] text-forest-900/45" x-text="rupiah(l.price) + ' × ' + l.qty"></span>
                                </span>
                                <button type="button" @click="dec(l)" class="w-8 h-8 rounded-lg bg-canvas flex items-center justify-center" aria-label="Kurangi">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12h14" stroke-linecap="round"/></svg>
                                </button>
                                <input type="text" inputmode="numeric" maxlength="4" :value="l.qty" :aria-label="'Jumlah ' + l.name" @focus="$el.select()"
                                       @keydown.enter.prevent="$el.blur()" @change="setQty(l, $el.value); $el.value = l.qty"
                                       class="w-12 h-8 px-0.5 rounded-lg border-forest-900/10 bg-white text-center text-[14px] font-bold focus:border-forest-700 focus:ring-2 focus:ring-zest/50">
                                <button type="button" @click="inc(l)" class="w-8 h-8 rounded-lg bg-forest-900 text-zest flex items-center justify-center" aria-label="Tambah">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                                </button>
                            </li>
                        </template>
                    </ul>
                </aside>
            </div>
        </div>

        {{-- Total + bayar --}}
        <div class="shrink-0 bg-white border-t border-forest-900/5 px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))]">
            <div class="max-w-5xl mx-auto">
                <div class="flex items-baseline justify-between">
                    <span class="font-bold text-[14px]">Total</span>
                    <span class="font-extrabold text-[24px] tracking-tight" x-text="rupiah(total)"></span>
                </div>
                <div class="mt-2 grid gap-2" :class="qrisEnabled ? 'grid-cols-[1fr_auto_auto]' : 'grid-cols-[1fr_auto]'">
                    <button type="button" @click="pay('tunai', total)" :disabled="! lines.length || saving" class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:opacity-40">Uang pas</button>
                    <button type="button" x-show="qrisEnabled" @click="qrisOpen = true" :disabled="! lines.length || saving" class="h-[52px] px-4 rounded-lg bg-zest text-forest-900 font-bold text-[14px] disabled:opacity-40">QRIS</button>
                    <button type="button" @click="cashOpen = true; cashInput = ''" :disabled="! lines.length || saving" class="h-[52px] px-4 rounded-lg border border-forest-900/15 font-semibold text-[14px] disabled:opacity-40">Tunai…</button>
                </div>
            </div>
        </div>

        {{-- Tunai nominal lain --}}
        <div x-show="cashOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[65] flex items-end sm:items-center justify-center bg-forest-950/50">
            <div @click.outside="cashOpen = false" class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5">
                <div class="flex items-baseline justify-between">
                    <div class="text-[18px] font-bold">Bayar tunai</div>
                    <div class="text-[14px] text-forest-900/55">Total <b class="text-forest-900" x-text="rupiah(total)"></b></div>
                </div>
                <div class="mt-4 grid grid-flow-col auto-cols-fr gap-2">
                    <template x-for="q in quickCash(total)" :key="q">
                        <button type="button" @click="cashInput = String(q)" class="h-11 rounded-xl bg-canvas text-[13px] font-semibold" x-text="cashLabel(q)"></button>
                    </template>
                </div>
                <input aria-label="Uang diterima" type="text" inputmode="numeric" x-model="cashInput" @input="cashInput = $event.target.value.replace(/\D/g, '')" placeholder="Uang diterima"
                       class="mt-3 w-full h-12 rounded-2xl border-forest-900/10 text-[18px] font-semibold focus:border-forest-700 focus:ring-zest/50">
                <div class="mt-3 flex items-center justify-between rounded-xl px-3.5 py-2.5 text-[14px]" :class="cashValue >= total ? 'bg-zest-soft' : 'bg-rose-50 text-rose-700'">
                    <span x-text="cashValue >= total ? 'Kembalian' : 'Kurang'"></span>
                    <span class="font-bold" x-text="rupiah(Math.abs(cashValue - total))"></span>
                </div>
                <button type="button" @click="pay('tunai', cashValue)" :disabled="cashValue < total || saving" class="mt-4 w-full h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">Simpan transaksi</button>
            </div>
        </div>

        {{-- QRIS statis: tunjukkan, kasir konfirmasi setelah notifikasi masuk --}}
        <div x-show="qrisOpen" x-cloak x-transition.opacity class="fixed inset-0 z-[65] flex items-end sm:items-center justify-center bg-forest-950/50">
            <div @click.outside="qrisOpen = false" class="w-full sm:max-w-sm bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl p-5 text-center">
                <div class="text-[13px] text-forest-900/55">Bayar dengan QRIS</div>
                <div class="text-[30px] font-extrabold tracking-tight" x-text="rupiah(total)"></div>
                <template x-if="qrisUrl"><img :src="qrisUrl" alt="QRIS" class="mt-3 mx-auto w-full max-w-[240px] aspect-square object-contain rounded-2xl border border-forest-900/10"></template>
                <p class="mt-3 text-[12px] text-forest-900/50">HP pembeli butuh internet untuk membayar. Pastikan notifikasi pembayaran sudah masuk.</p>
                <div class="mt-4 grid grid-cols-[auto_1fr] gap-2">
                    <button type="button" @click="qrisOpen = false" class="h-[52px] px-5 rounded-lg border border-forest-900/15 font-semibold text-[14px]">Batal</button>
                    <button type="button" @click="pay('qris', total)" :disabled="saving" class="h-[52px] rounded-lg bg-forest-900 text-white font-semibold disabled:opacity-40">Sudah dibayar</button>
                </div>
            </div>
        </div>

        {{-- Tersimpan --}}
        <div x-show="success" x-cloak x-transition.opacity class="fixed inset-0 z-[65] flex items-center justify-center bg-forest-950/50 px-4">
            <template x-if="success">
                <div class="w-full max-w-sm bg-white rounded-2xl shadow-2xl p-6 text-center">
                    <span class="mx-auto w-16 h-16 rounded-full bg-zest text-forest-900 flex items-center justify-center">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" class="w-7 h-7"><path d="M5 12l4 4L19 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </span>
                    <div class="mt-4 text-[20px] font-bold">Tersimpan di HP</div>
                    <div class="text-[12px] text-forest-900/45 mt-1" x-text="(success.method === 'qris' ? 'QRIS' : 'Tunai') + ' · terkirim otomatis saat internet kembali'"></div>
                    <div class="mt-5 grid grid-cols-2 gap-2 text-left">
                        <div class="rounded-2xl bg-canvas p-3"><div class="text-[10px] text-forest-900/45">Total</div><div class="text-[15px] font-bold" x-text="rupiah(success.total)"></div></div>
                        <div class="rounded-2xl bg-zest-soft p-3"><div class="text-[10px] text-forest-800">Kembali</div><div class="text-[15px] font-bold" x-text="rupiah(success.change)"></div></div>
                    </div>
                    <p class="mt-3 text-[12px] text-forest-900/50">Struk bisa dicetak dari riwayat setelah terkirim.</p>
                    <button type="button" @click="next()" class="mt-4 w-full h-12 rounded-lg bg-forest-900 text-white font-semibold">Transaksi berikutnya</button>
                </div>
            </template>
        </div>
    </div>
</div>

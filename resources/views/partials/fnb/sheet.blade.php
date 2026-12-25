{{-- Sheet pilihan menu (level, topping, catatan). State di fnbCart. --}}
    {{-- ===== Sheet pilihan (modifier) ===== --}}
    <div x-show="sheet" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-forest-950/50">
        <div x-show="sheet" x-transition:enter="transition ease-out duration-200" x-transition:enter-start="translate-y-6 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
             @click.outside="sheet = null"
             class="w-full sm:max-w-md bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl max-h-[88vh] flex flex-col">
            <template x-if="sheet">
                <div class="flex flex-col min-h-0">
                    <div class="px-5 pt-5 pb-3 flex items-start justify-between gap-3">
                        <div>
                            <div class="text-[18px] font-bold leading-tight" x-text="sheet.product.name"></div>
                            <div class="text-[13px] text-forest-900/50">
                                <span x-text="rupiah(priceOf(sheet.product))"></span>
                                <span x-show="sheet.groupNo" x-text="'· Mangkuk ' + sheet.groupNo"></span>
                            </div>
                        </div>
                        <button type="button" @click="sheet = null" class="w-9 h-9 rounded-lg bg-canvas flex items-center justify-center shrink-0" aria-label="Tutup">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 6l12 12M18 6 6 18" stroke-linecap="round"/></svg>
                        </button>
                    </div>

                    <div class="flex-1 min-h-0 overflow-y-auto px-5 pb-3 space-y-4">
                        <template x-for="g in sheet.product.groups" :key="g.id">
                            <div>
                                <div class="flex items-baseline justify-between">
                                    <span class="font-semibold text-[14px]" x-text="g.name"></span>
                                    <span class="text-[11px]" :class="sheet.picked[g.id].length < g.min ? 'text-rose-600 font-semibold' : 'text-forest-900/45'" x-text="g.rule"></span>
                                </div>
                                <div class="mt-2 flex flex-wrap gap-2">
                                    <template x-for="m in g.options" :key="m.id">
                                        <button type="button" @click="togglePick(g, m)"
                                                class="h-11 px-4 rounded-lg text-[14px] font-semibold border transition"
                                                :class="isPicked(g, m) ? 'bg-forest-900 text-white border-forest-900' : 'bg-white border-forest-900/15 hover:border-forest-900/35'">
                                            <span x-text="m.name"></span>
                                            <span x-show="m.price > 0" class="ml-1 text-[12px] opacity-70" x-text="'+' + rupiah(modPrice(m)).replace('Rp ', '')"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <input aria-label="Catatan untuk menu ini" type="text" x-model="sheet.note" maxlength="150" placeholder="Catatan (opsional), mis. tanpa sayur"
                               class="w-full h-11 rounded-xl border-forest-900/10 text-[14px] focus:border-forest-700 focus:ring-zest/50">
                    </div>

                    <div class="px-5 pt-3 pb-5 border-t border-forest-900/5 flex items-center gap-3">
                        <div class="flex items-center gap-1">
                            <button type="button" @click="sheet.qty = Math.max(1, sheet.qty - 1)" class="w-10 h-10 rounded-lg bg-canvas flex items-center justify-center" aria-label="Kurangi">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M5 12h14" stroke-linecap="round"/></svg>
                            </button>
                            <span class="w-7 text-center font-bold" x-text="sheet.qty"></span>
                            <button type="button" @click="sheet.qty++" class="w-10 h-10 rounded-lg bg-canvas flex items-center justify-center" aria-label="Tambah">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>
                            </button>
                        </div>
                        <button type="button" @click="confirmSheet()" :disabled="sheetMissing.length > 0"
                                class="flex-1 h-[52px] rounded-lg bg-forest-900 text-white font-semibold text-[15px] disabled:bg-forest-900/30 transition">
                            <span x-show="!sheetMissing.length" x-text="'Tambah · ' + rupiah(sheetUnit * sheet.qty)"></span>
                            <span x-show="sheetMissing.length" x-text="'Pilih ' + sheetMissing[0]"></span>
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>


{{-- Katalog menu F&B (tab kategori, grid biasa, prasmanan). Dipakai kasir & halaman pesan dari meja; state di fnbCart. --}}
            {{-- Kategori --}}
            <div class="mt-5 -mx-4 px-4 sm:mx-0 sm:px-0 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" x-show="menu.categories.length > 1 && search.trim() === ''">
                <div class="inline-flex sm:flex min-w-full gap-1 p-1 rounded-lg bg-white border border-forest-900/5">
                    <template x-for="c in menu.categories" :key="c.id">
                        <button type="button" @click="activeCat = c.id"
                                class="sm:flex-1 shrink-0 h-11 px-5 rounded-lg text-[14px] font-semibold whitespace-nowrap transition-colors flex items-center justify-center gap-1.5"
                                :class="activeCat === c.id ? 'bg-forest-900 text-white' : 'text-forest-900/55 hover:text-forest-900 hover:bg-canvas'">
                            <span x-text="c.name"></span>
                            <span x-show="c.mode === 'prasmanan'" class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                        </button>
                    </template>
                </div>
            </div>

            <p x-show="bowlHint" x-cloak x-text="bowlHint" class="mt-4 text-[12px] font-semibold text-amber-700"></p>

            {{-- ===== Mode biasa ===== --}}
            <div x-show="!isPrasmanan" class="mt-4 grid grid-cols-[repeat(auto-fill,minmax(124px,1fr))] gap-2.5">
                <template x-for="p in products" :key="p.id">
                    <button type="button" @click="tap(p)" :disabled="p.out"
                            class="relative text-left rounded-2xl bg-white border p-2 transition-all duration-150 active:scale-[.97] disabled:opacity-50"
                            :class="qtyOf(p) ? 'border-forest-900/80' : 'border-forest-900/5 hover:border-forest-900/15'">
                        <span class="block aspect-[16/10] rounded-2xl overflow-hidden">
                            <template x-if="p.image">
                                <img :src="p.image" alt="" loading="lazy" class="w-full h-full object-cover">
                            </template>
                            <template x-if="!p.image">
                                <span class="w-full h-full flex items-center justify-center text-[22px] font-extrabold" :class="tone(p.id)" x-text="initials(p.name)"></span>
                            </template>
                        </span>
                        <span class="block mt-2 px-1 font-semibold text-[13px] leading-snug line-clamp-2" x-text="p.name"></span>
                        {{-- Kartu sempit: "+ pilihan" turun ke bawah, harga tidak ikut terpotong jadi dua baris --}}
                        <span class="flex flex-wrap items-baseline justify-between gap-x-2 px-1 mt-1 pb-0.5">
                            <span class="font-extrabold text-[15px] whitespace-nowrap" x-text="rupiah(priceOf(p))"></span>
                            <span x-show="p.groups.length" class="text-[10px] font-semibold text-forest-900/45 whitespace-nowrap">+ pilihan</span>
                        </span>
                        <span x-show="qtyOf(p)" x-text="qtyOf(p)"
                              class="absolute top-1.5 right-1.5 min-w-7 h-7 px-2 rounded-lg bg-forest-900 text-zest text-[13px] font-extrabold flex items-center justify-center shadow"></span>
                        <span x-show="p.out" class="absolute top-3 left-3 px-2 py-0.5 rounded-lg bg-forest-900 text-white text-[10px] font-bold">HABIS</span>
                    </button>
                </template>
                <div x-show="!products.length" class="col-span-full rounded-2xl bg-white border border-dashed border-forest-900/15 px-6 py-10 text-center text-sm text-forest-900/50">
                    {!! $emptyHtml ?? 'Menu belum tersedia.' !!}
                </div>
            </div>

            {{-- ===== Mode prasmanan ===== --}}
            <div x-show="isPrasmanan" x-cloak class="mt-4 space-y-4">
                {{-- Mangkuk --}}
                <div class="flex items-center gap-2 overflow-x-auto [scrollbar-width:none]">
                    <template x-for="n in bowlCount" :key="n">
                        <button type="button" @click="bowl = n"
                                class="shrink-0 h-10 px-4 rounded-lg text-[13px] font-bold transition"
                                :class="bowl === n ? 'bg-amber-400 text-forest-900' : 'bg-white border border-forest-900/10 text-forest-900/60'"
                                x-text="'Mangkuk ' + n"></button>
                    </template>
                    <button type="button" @click="newBowl()" class="shrink-0 h-10 px-4 rounded-lg border border-dashed border-forest-900/25 text-[13px] font-semibold text-forest-900/60 hover:text-forest-900">+ Mangkuk</button>
                </div>

                {{-- Racikan dasar (punya pilihan level/kuah) --}}
                <div x-show="baseProducts.length" class="grid sm:grid-cols-2 gap-2">
                    <template x-for="p in baseProducts" :key="p.id">
                        <button type="button" @click="openSheet(p)"
                                class="flex items-center gap-3 rounded-2xl bg-forest-900 text-white p-3 text-left active:scale-[.98] transition">
                            <span class="w-12 h-12 shrink-0 rounded-xl bg-zest text-forest-900 flex items-center justify-center font-extrabold" x-text="initials(p.name)"></span>
                            <span class="min-w-0 flex-1">
                                <span class="block font-semibold text-[14px] truncate" x-text="p.name"></span>
                                <span class="block text-[12px] text-white/55"><span x-text="pickLabel(p)"></span> · <span x-text="rupiah(priceOf(p))"></span></span>
                            </span>
                            <span x-show="qtyOf(p)" class="text-[12px] font-bold text-zest">✓</span>
                        </button>
                    </template>
                </div>

                <p class="text-[12px] text-forest-900/45">Tap = tambah 1 · tahan = kurangi 1 · masuk ke <b x-text="'Mangkuk ' + bowl"></b></p>

                {{-- Topping --}}
                <div class="grid grid-cols-3 sm:grid-cols-4 xl:grid-cols-5 gap-2 select-none">
                    <template x-for="p in toppings" :key="p.id">
                        <button type="button"
                                x-data="{ timer: null, long: false }"
                                @pointerdown="long = false; timer = setTimeout(() => { long = true; decTopping(p) }, 450)"
                                @pointerup="clearTimeout(timer); if (!long) tap(p)"
                                @pointerleave="clearTimeout(timer)"
                                @contextmenu.prevent
                                @click="if ($event.detail === 0) tap(p)" {{-- keyboard (Enter/Spasi) tetap bisa --}}
                                :disabled="p.out"
                                class="relative rounded-2xl bg-white border p-2 text-center transition active:scale-[.95] disabled:opacity-40 touch-manipulation"
                                :class="qtyOf(p) ? 'border-amber-400 bg-amber-50' : 'border-forest-900/5'">
                            <span class="block mx-auto w-12 h-12 rounded-xl overflow-hidden">
                                <template x-if="p.image"><img :src="p.image" alt="" class="w-full h-full object-cover"></template>
                                <template x-if="!p.image"><span class="w-full h-full flex items-center justify-center font-extrabold" :class="tone(p.id)" x-text="initials(p.name)"></span></template>
                            </span>
                            <span class="block mt-1.5 text-[12px] font-semibold leading-tight line-clamp-2" x-text="p.name"></span>
                            <span class="block text-[11px] text-forest-900/50" x-text="rupiah(priceOf(p))"></span>
                            <span x-show="qtyOf(p)" x-text="qtyOf(p)"
                                  class="absolute -top-1.5 -right-1.5 min-w-7 h-7 px-1.5 rounded-lg bg-amber-400 text-forest-900 text-[13px] font-extrabold flex items-center justify-center shadow"></span>
                        </button>
                    </template>
                </div>
            </div>

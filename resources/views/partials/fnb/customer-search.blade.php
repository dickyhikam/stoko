{{-- Cari / tambah pelanggan. Data dari resources/js/customer-picker.js. $canDebt: hutangnya ikut ditampilkan. --}}
<div class="relative text-left">
    <template x-if="! newMember">
        <div>
            <input type="search" x-ref="memberInput" x-model="memberQuery" @input.debounce.300ms="searchMembers()" @keydown.escape.stop="memberOpen = false"
                   placeholder="Cari nama / no. HP pelanggan" aria-label="Cari pelanggan" class="w-full h-10 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
            <div x-show="memberResults.length || memberSearched" class="absolute z-20 mt-1 w-full rounded-xl bg-white border border-forest-900/10 shadow-xl max-h-56 overflow-y-auto">
                <template x-for="m in memberResults" :key="m.id">
                    <button type="button" @click="pickMember(m)" class="w-full px-3 py-2.5 text-left hover:bg-canvas flex justify-between gap-2 text-[13px]">
                        <span class="truncate"><b x-text="m.name"></b> <span class="text-forest-900/45" x-text="m.phone || ''"></span></span>
                        <span class="shrink-0 text-forest-900/55" x-text="m.debt > 0 && @js($canDebt) ? 'hutang Rp ' + new Intl.NumberFormat('id-ID').format(m.debt) : (@js($showPoints) ? m.points + ' poin' : '')"></span>
                    </button>
                </template>
                <button type="button" x-show="memberSearched" @click="startNewMember()" class="w-full px-3 py-2.5 text-left hover:bg-canvas text-[13px] font-semibold text-forest-700">+ Pelanggan baru</button>
            </div>
        </div>
    </template>
    <template x-if="newMember">
        <div class="space-y-2">
            <div class="grid grid-cols-2 gap-2">
                <input type="text" x-model="newMember.name" maxlength="100" placeholder="Nama" aria-label="Nama pelanggan baru" x-init="$el.focus()" @keydown.enter.prevent="saveNewMember()" class="w-full h-10 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
                <input type="tel" x-model="newMember.phone" maxlength="20" placeholder="No. HP (opsional)" aria-label="Nomor HP pelanggan baru" @keydown.enter.prevent="saveNewMember()" class="w-full h-10 rounded-xl border-forest-900/10 text-[13px] focus:border-forest-700 focus:ring-zest/50">
            </div>
            <div class="flex gap-2">
                <button type="button" @click="newMember = null; memberHint = ''" class="h-9 px-3 rounded-xl bg-canvas text-[12px] font-semibold">Batal</button>
                <button type="button" @click="saveNewMember()" class="flex-1 h-9 rounded-xl bg-forest-900 text-white text-[12px] font-semibold">Tambah pelanggan</button>
            </div>
        </div>
    </template>
    <p x-show="memberHint" x-text="memberHint" class="mt-1 text-[12px] text-amber-700"></p>
</div>

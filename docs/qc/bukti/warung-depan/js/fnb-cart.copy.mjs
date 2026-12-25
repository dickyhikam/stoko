// Cart kasir F&B — sepenuhnya di sisi client (docs/SPEC.md asumsi #6).
// Tap menu, topping, dan modifier TIDAK memanggil server. Server hanya dipanggil
// saat transaksi disimpan (POST /kasir/sync), dan di sana harga dihitung ulang.
// Kalau tidak terkirim (offline), transaksi disimpan di HP lewat offline-queue.js.

const offlineScope = () => null, newUuid = () => 'x', sendSales = async () => [], SendError = class extends Error {}

const rupiah = (n) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.max(0, Math.round(n || 0)))

// Monogram untuk menu tanpa foto — warnanya sama dengan POS retail (lihat sales/⚡pos)
const TONES = [
    'bg-zest-soft text-forest-800',
    'bg-amber-100 text-amber-800',
    'bg-sky-100 text-sky-800',
    'bg-rose-100 text-rose-800',
    'bg-violet-100 text-violet-800',
    'bg-emerald-100 text-emerald-800',
]
const tone = (id) => TONES[id % TONES.length]

// Harga ojol: naik persen lalu dibulatkan ke atas — rumus sama dengan SalesChannel::markup() di server
const markup = (price, ch) => {
    if (!ch || price <= 0) return price
    const raw = Math.ceil((price * (100 + ch.pct)) / 100)
    return Math.ceil(raw / ch.round) * ch.round
}
const initials = (name) => {
    const letters = name.trim().split(/\s+/).filter((w) => /^\p{L}/u.test(w)).slice(0, 2).map((w) => w[0]).join('')
    return (letters || name.trim().slice(0, 2)).toUpperCase()
}

export function fnbCart(menu, opts = {}) {
    return {
        menu,
        qrisUrl: opts.qrisUrl ?? null,
        loyalty: opts.loyalty ?? null,   // { point_value, min_redeem } kalau poin member aktif
        member: null,                    // { id, name, phone, points }
        usePoints: false,
        memberOpen: false,
        memberQuery: '',
        memberResults: [],
        memberHint: '',
        activeCat: menu.categories[0]?.id ?? null,
        search: '',
        lines: [],
        bowl: 1,          // mangkuk aktif (prasmanan)
        bowlCount: 1,
        orderType: 'dine_in',
        customerLabel: '',
        // Opsional: jadwal kirim & catatan pesanan (tampil di invoice). Kirim = selalu dibungkus.
        infoOpen: false,
        deliver: false,
        deliveryDate: null,
        deliveryTime: '09:00',
        orderNote: '',
        tableId: opts.tableId ?? 0,   // 0 = tanpa meja
        channel: null,    // kode kanal ojol (gofood/grabfood/shopeefood); null = harga biasa

        sheet: null,      // { product, picked: {groupId: [modifierId]}, qty, note, groupNo }
        cartOpen: false,  // panel cart di HP
        cashOpen: false,
        qrisOpen: false,  // tampilkan QRIS ke pembeli, kasir konfirmasi setelah dibayar
        cashInput: '',
        saving: false,
        error: '',
        success: null,

        rupiah,
        tone,
        initials,

        // ---------- katalog ----------
        get category() {
            return this.menu.categories.find((c) => c.id === this.activeCat) ?? null
        },
        get isPrasmanan() {
            return this.category?.mode === 'prasmanan' && this.search.trim() === ''
        },
        get products() {
            const q = this.search.trim().toLowerCase()
            if (q !== '') return this.menu.products.filter((p) => p.name.toLowerCase().includes(q))
            return this.menu.products.filter((p) => this.activeCat === null || p.category_id === this.activeCat)
        },
        // Di kategori prasmanan: menu dengan pilihan (level/kuah) = racikan dasar, sisanya topping
        get baseProducts() {
            return this.products.filter((p) => p.groups.length > 0)
        },
        get toppings() {
            return this.products.filter((p) => p.groups.length === 0)
        },

        // ---------- harga (biasa / ojol) ----------
        get activeChannel() {
            return (this.menu.channels ?? []).find((c) => c.code === this.channel) ?? null
        },
        priceOf(p) {
            const ch = this.activeChannel
            return ch ? (ch.prices[p.id] ?? markup(p.price, ch)) : p.price
        },
        modPrice(m) {
            return markup(m.price, this.activeChannel)
        },
        unitOf(p, modifiers) {
            const ids = Object.keys(modifiers).map(Number)
            return this.priceOf(p) + p.groups.flatMap((g) => g.options).filter((o) => ids.includes(o.id)).reduce((s, o) => s + this.modPrice(o), 0)
        },
        // Ganti ke/dari ojol: harga item yang sudah di cart ikut dihitung ulang
        setChannel(code) {
            this.channel = code
            if (code) this.tableId = 0
            this.lines.forEach((l) => {
                const p = this.menu.products.find((x) => x.id === l.product_id)
                if (p) l.unit = this.unitOf(p, l.modifiers)
            })
        },

        // ---------- tambah ke cart ----------
        tap(p) {
            if (p.groups.length > 0) return this.openSheet(p)
            this.addLine(p, {}, 1, '', this.isPrasmanan ? this.bowl : null)
        },

        openSheet(p) {
            const picked = {}
            p.groups.forEach((g) => (picked[g.id] = []))
            this.sheet = { product: p, picked, qty: 1, note: '', groupNo: this.isPrasmanan ? this.bowl : null }
        },

        togglePick(g, m) {
            const list = this.sheet.picked[g.id]
            const i = list.indexOf(m.id)
            if (i >= 0) return list.splice(i, 1)
            if (g.max === 1) return (this.sheet.picked[g.id] = [m.id])
            if (g.max !== null && list.length >= g.max) return
            list.push(m.id)
        },

        isPicked(g, m) {
            return this.sheet?.picked[g.id]?.includes(m.id)
        },

        get sheetMissing() {
            if (!this.sheet) return []
            return this.sheet.product.groups.filter((g) => this.sheet.picked[g.id].length < g.min).map((g) => g.name)
        },

        get sheetUnit() {
            if (!this.sheet) return 0
            return this.priceOf(this.sheet.product) + this.pickedModifiers(this.sheet.product, this.sheet.picked).reduce((s, m) => s + this.modPrice(m), 0)
        },

        pickedModifiers(p, picked) {
            return p.groups.flatMap((g) => g.options.filter((o) => picked[g.id]?.includes(o.id)))
        },

        confirmSheet() {
            if (this.sheetMissing.length) return
            const s = this.sheet
            const modifiers = {}
            this.pickedModifiers(s.product, s.picked).forEach((m) => (modifiers[m.id] = 1))
            this.addLine(s.product, modifiers, s.qty, s.note.trim(), s.groupNo)
            this.sheet = null
        },

        addLine(p, modifiers, qty, note, groupNo) {
            const modIds = Object.keys(modifiers).sort().join(',')
            const key = [p.id, modIds, note, groupNo ?? ''].join('|')
            const existing = this.lines.find((l) => l.key === key)
            if (existing) return (existing.qty += qty)

            const mods = this.pickedModifiers(p, Object.fromEntries(p.groups.map((g) => [g.id, Object.keys(modifiers).map(Number)])))
            this.lines.push({
                key,
                product_id: p.id,
                name: p.name,
                image: p.image,
                unit: this.unitOf(p, modifiers),
                qty,
                modifiers,
                modLabels: mods.map((m) => m.name),
                note,
                group_no: groupNo,
            })
        },

        qtyOf(p) {
            const groupNo = this.isPrasmanan ? this.bowl : null
            return this.lines
                .filter((l) => l.product_id === p.id && (!this.isPrasmanan || l.group_no === groupNo))
                .reduce((s, l) => s + l.qty, 0)
        },

        // Topping prasmanan: tekan lama = kurangi 1 dari mangkuk aktif
        decTopping(p) {
            const line = [...this.lines].reverse().find((l) => l.product_id === p.id && l.group_no === this.bowl)
            if (line) this.dec(line)
        },

        inc(line) { line.qty++ },
        dec(line) {
            line.qty--
            if (line.qty <= 0) this.remove(line)
        },
        remove(line) {
            this.lines = this.lines.filter((l) => l !== line)
        },

        newBowl() {
            this.bowlCount++
            this.bowl = this.bowlCount
        },

        // ---------- ringkasan ----------
        get groupedLines() {
            const groups = {}
            this.lines.forEach((l) => {
                const k = l.group_no ?? 0
                ;(groups[k] ??= []).push(l)
            })
            return Object.keys(groups).map(Number).sort((a, b) => a - b).map((k) => ({ no: k, lines: groups[k] }))
        },
        get itemCount() {
            return this.lines.reduce((s, l) => s + l.qty, 0)
        },
        get subtotal() {
            return this.lines.reduce((s, l) => s + l.unit * l.qty, 0)
        },
        // Tukar poin member → potongan; dihitung ulang di server (LoyaltyService::quote)
        get redeemPoints() {
            if (!this.usePoints || !this.member || !this.loyalty || this.channel) return 0
            if (this.member.points < this.loyalty.min_redeem) return 0
            return Math.min(this.member.points, Math.floor(this.subtotal / this.loyalty.point_value))
        },
        get pointsDiscount() {
            return this.redeemPoints * (this.loyalty?.point_value ?? 0)
        },
        get total() {
            return Math.max(0, this.subtotal - this.pointsDiscount)
        },
        get cashValue() {
            return parseInt(String(this.cashInput).replace(/\D/g, ''), 10) || 0
        },

        clear() {
            this.lines = []
            this.bowl = 1
            this.bowlCount = 1
            this.customerLabel = ''
            this.infoOpen = false
            this.deliver = false
            this.deliveryDate = null
            this.deliveryTime = '09:00'
            this.orderNote = ''
            this.tableId = 0
            this.cashInput = ''
            // Pesanan berikutnya kembali harga biasa, supaya pembeli langsung tidak kena harga ojol
            this.setChannel(null)
            this.member = null
            this.usePoints = false
        },

        // ---------- member (satu request cari; tap di cart tetap tanpa server) ----------
        async searchMembers() {
            const q = this.memberQuery.trim()
            this.memberHint = ''
            if (q.length < 2) return (this.memberResults = [])
            if (!navigator.onLine) {
                this.memberResults = []
                this.memberHint = 'Cari member butuh internet'
                return
            }
            this.memberResults = await this.$wire.searchMembers(q)
        },
        pickMember(m) {
            this.member = m
            this.memberOpen = false
            this.memberQuery = ''
            this.memberResults = []
        },

        // Pesanan ojol diantar kurir aplikasi, makan di sini tidak dikirim: jadwal kirim tidak berlaku
        get isDelivery() {
            return this.deliver && !this.channel && this.orderType === 'takeaway'
        },

        // Data item yang dikirim ke server (harga TIDAK ikut — dihitung ulang di server)
        payload() {
            return this.lines.map((l) => ({
                product_id: l.product_id,
                qty: l.qty,
                note: l.note || null,
                group_no: l.group_no,
                modifiers: l.modifiers,
            }))
        },

        // Makan dulu bayar belakangan: perlu meja atau nama supaya tagihannya bisa dicari lagi
        payLater() {
            if (!this.tableId && !this.customerLabel.trim()) {
                this.error = 'Pilih meja atau isi nama dulu'
                return
            }
            this.pay('tunai', 0, true)
        },

        // ---------- simpan (satu-satunya request ke server) ----------
        // Tidak terkirim (offline, sinyal lemah, sesi habis): disimpan di HP, dikirim otomatis nanti.
        // Ditolak server (stok habis, pilihan wajib kosong, ...): pesan ditampilkan, cart tetap.
        async pay(method, paid, later = false) {
            if (!this.lines.length || this.saving) return
            if (this.isDelivery && (!this.deliveryDate || !this.deliveryTime)) {
                this.error = 'Isi tanggal dan jam kirim dulu'
                this.cashOpen = false
                this.qrisOpen = false
                this.cartOpen = true
                return
            }
            const scope = offlineScope()
            if (!scope) {
                this.error = 'Muat ulang halaman lalu coba lagi'
                return
            }
            const entry = {
                uuid: newUuid(),
                tenant_id: scope.tenant,
                user_id: scope.user,
                items: this.payload(),
                method,
                paid,
                order_type: this.orderType,
                label: this.customerLabel.trim() || null,
                table_id: Number(this.tableId) || null,
                later,
                channel: this.channel,
                customer_id: this.member?.id ?? null,
                redeem_points: this.redeemPoints,
                order_note: this.orderNote.trim() || null,
                delivery_at: this.isDelivery ? `${this.deliveryDate} ${this.deliveryTime}` : null,
                occurred_at: Date.now(),
                // Untuk layar berhasil & daftar "belum terkirim" (tidak dipakai server)
                display: {
                    total: this.total,
                    items: this.itemCount,
                    label: this.customerLabel.trim() || null,
                    channel: this.activeChannel?.name ?? null,
                },
            }

            this.saving = true
            this.error = ''
            try {
                if (!navigator.onLine) throw new SendError('network')
                const [res] = await sendSales(scope.url, [entry], false)
                if (!res?.ok) {
                    this.error = res?.message || 'Transaksi gagal disimpan'
                    return
                }
                this.done(res.sale)
            } catch (e) {
                if (!(e instanceof SendError)) throw e
                await this.saveOffline(entry, e.kind)
            } finally {
                this.saving = false
            }
        },

        async saveOffline(entry, kind) {
            const store = this.$store.offline
            try {
                await store.queue(entry)
            } catch (e) {
                this.error = 'Koneksi bermasalah dan transaksi tidak bisa disimpan di HP. Coba lagi.'
                return
            }
            if (kind === 'auth') store.needLogin = true
            const d = entry.display
            this.done({
                offline: true,
                needLogin: kind === 'auth',
                invoice: 'Belum terkirim',
                total: d.total,
                change: entry.later || entry.channel ? 0 : Math.max(0, entry.paid - d.total),
                method: entry.method,
                open: entry.later,
                points: 0,
                channel: d.channel,
            })
        },

        done(sale) {
            this.success = sale
            this.cashOpen = false
            this.qrisOpen = false
            this.cartOpen = false
            this.clear()
        },
    }
}

// Halaman pesan dari meja (pembeli, tanpa login). Memakai katalog & cart yang sama
// dengan kasir; yang beda hanya cara kirimnya (tanpa bayar, masuk tagihan meja).
export function selfOrderCart(menu, opts = {}) {
    const cart = fnbCart(menu, opts)
    // defineProperties (bukan spread) supaya getter seperti `total` tetap getter
    return Object.defineProperties(cart, Object.getOwnPropertyDescriptors({
        customerName: '',
        confirmOpen: false,

        async submit() {
            if (!this.lines.length || this.saving) return
            this.saving = true
            this.error = ''
            try {
                const res = await this.$wire.placeOrder(this.payload(), this.customerName.trim() || null)
                if (!res?.ok) {
                    this.error = res?.message || 'Pesanan gagal dikirim'
                    return
                }
                this.clear()
                this.confirmOpen = false
                this.cartOpen = false
                document.getElementById('pesanan-saya')?.scrollIntoView({ behavior: 'smooth' })
            } catch (e) {
                this.error = 'Koneksi bermasalah. Coba lagi.'
            } finally {
                this.saving = false
            }
        },
    }))
}

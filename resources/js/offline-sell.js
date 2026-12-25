// Kasir darurat toko saat internet putus. POS toko biasa (sales/⚡pos) memanggil server di setiap tap,
// jadi saat offline layar ini menggantikannya: katalog dari salinan di HP (GET /jual/katalog, disimpan
// service worker), keranjang di HP, transaksi masuk antrian offline-queue.js dan terkirim saat online.
// Muncul sendiri saat offline atau saat server tidak terjangkau (store offline: `usable`), dan bisa dibuka
// kasir sendiri saat koneksi lambat; tertutup sendiri saat kasir biasa bisa dipakai lagi kalau keranjangnya kosong.

import { offlineScope, newUuid } from './offline-queue'
import { quickCash, cashLabel } from './quick-cash'
import { beep } from './barcode-scanner'

const MAX_QTY = 9999   // sama dengan batas di sales/⚡pos (jumlah yang diketik)

const rupiah = (n) => 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.max(0, Math.round(n || 0)))

export function offlineSell(opts = {}) {
    return {
        catalogUrl: opts.catalogUrl,
        qrisUrl: opts.qrisUrl ?? null,
        qrisEnabled: opts.qrisEnabled ?? false,
        products: [],
        catalog: 'loading',   // loading | ready | missing
        open: false,
        query: '',
        lines: [],            // { product_id, name, price, qty }
        tookServerCart: false,
        serverKey: null,      // ID & isi keranjang POS biasa saat dipindah: mungkin sudah tersimpan di server
        serverLines: '',
        cashOpen: false,
        cashInput: '',
        qrisOpen: false,
        success: null,
        error: '',
        hint: '',
        saving: false,        // ketukan kedua selagi menyimpan diabaikan, supaya tidak tercatat dua kali
        cameraReady: 'BarcodeDetector' in window && window.isSecureContext,
        rupiah,
        quickCash,
        cashLabel,

        init() {
            this.loadCatalog()
            this.$watch('query', () => { this.hint = '' })
            this.follow(Alpine.store('offline').usable)
            this.$watch('$store.offline.usable', (usable) => this.follow(usable))
        },

        // Offline → buka. Online lagi → tutup sendiri kalau tidak ada transaksi yang sedang diisi.
        follow(online) {
            if (!online && !this.open) {
                this.takeServerCart()
                this.open = true
                this.$nextTick(() => this.$refs.q?.focus())
            }
            if (online && this.open && !this.lines.length && !this.success) this.close()
            Alpine.store('offline').sellOpen = this.open
        },

        // Tombol "Kasir biasa": pastikan dulu servernya menjawab, supaya kasir tidak kembali ke layar yang macet
        async back() {
            const store = Alpine.store('offline')
            if (!store.usable && !(await store.reachable())) {
                this.error = 'Server belum terjangkau. Lanjutkan di kasir darurat dulu.'
                return
            }
            store.requestOk()
            this.close()
        },

        close() {
            this.open = false
            this.success = null
            Alpine.store('offline').sellOpen = false
            // Isi keranjang POS biasa sudah dipindah ke sini: jangan sampai terbayar dua kali
            if (this.tookServerCart) {
                this.tookServerCart = false
                this.serverKey = null
                this.$wire.clearCart()
            }
        },

        async loadCatalog() {
            try {
                const res = await fetch(this.catalogUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                if (!res.ok) throw new Error(res.status)
                this.products = (await res.json()).products
                this.catalog = 'ready'
            } catch (e) {
                this.catalog = 'missing'
            }
        },

        // Keranjang POS biasa yang belum dibayar ikut dibawa ke kasir darurat
        takeServerCart() {
            const cart = this.$wire?.cart ?? []
            if (!cart.length || this.lines.length) return
            this.lines = cart.map((r) => ({ product_id: r.product_id, name: r.name, price: r.price, qty: r.qty }))
            this.tookServerCart = true
            this.serverKey = this.$wire.cartKey || null
            this.serverLines = this.signature()
        },

        signature() {
            return JSON.stringify(this.lines.map((l) => [l.product_id, l.qty]))
        },

        // Keranjang pindahan yang tidak diubah memakai ID aslinya: kalau server ternyata sudah menyimpannya, tidak jadi dobel
        saleUuid() {
            const key = this.serverKey && this.signature() === this.serverLines ? this.serverKey : newUuid()
            this.serverKey = null
            return key
        },

        // ---------- katalog ----------
        get results() {
            const q = this.query.trim().toLowerCase()
            const list = q === ''
                ? this.products
                : this.products.filter((p) => p.name.toLowerCase().includes(q) || p.barcode === q)
            return list.slice(0, 40)
        },

        // Enter di kolom cari: barcode yang cocok persis (scanner fisik), atau satu-satunya hasil
        enter() {
            const q = this.query.trim()
            if (!q) return
            const hit = this.products.find((p) => p.barcode && p.barcode === q) ?? (this.results.length === 1 ? this.results[0] : null)
            if (!hit && this.results.length > 1) {
                this.error = ''
                this.hint = 'Ada beberapa barang yang cocok. Ketuk salah satu di daftar.'
                return
            }
            if (hit) {
                this.add(hit)
            } else {
                this.error = q + ' tidak ada di katalog HP ini'
            }
            this.query = ''
        },

        // Scanner fisik & kamera (barcode-scanner.js), di mana pun fokusnya
        scanned(code) {
            if (!this.open) return
            if (this.cashOpen || this.qrisOpen || this.saving) return beep(false)   // totalnya sedang dibayar: jangan berubah
            const hit = this.products.find((p) => p.barcode && p.barcode === code)
            if (hit) {
                this.add(hit)
            } else {
                this.error = 'Barcode ' + code + ' tidak ada di katalog HP ini'
            }
            beep(!!hit)
            this.$dispatch('pos-offline-scanned', { ok: !!hit, text: hit ? hit.name + ' · ' + this.qtyOf(hit) + 'x' : code + ' tidak ada di katalog HP ini' })
        },

        add(p) {
            this.error = ''
            this.success = null
            const line = this.lines.find((l) => l.product_id === p.id)
            if (line) line.qty++
            else this.lines.push({ product_id: p.id, name: p.name, price: p.price, qty: 1 })
            this.$refs.q?.focus()
        },
        qtyOf(p) {
            return this.lines.find((l) => l.product_id === p.id)?.qty ?? 0
        },
        inc(line) { line.qty++ },
        // Jumlah diketik langsung; 0 = keluarkan, kosong = biarkan seperti semula
        setQty(line, value) {
            const digits = String(value).replace(/\D/g, '')
            if (digits === '') return
            line.qty = Math.min(parseInt(digits, 10), MAX_QTY)
            if (line.qty === 0) this.lines = this.lines.filter((l) => l !== line)
        },
        dec(line) {
            line.qty--
            if (line.qty <= 0) this.lines = this.lines.filter((l) => l !== line)
        },
        clear() {
            this.lines = []
            this.cashInput = ''
        },

        get itemCount() {
            return this.lines.reduce((s, l) => s + l.qty, 0)
        },
        get total() {
            return this.lines.reduce((s, l) => s + l.price * l.qty, 0)
        },
        get cashValue() {
            return parseInt(String(this.cashInput).replace(/\D/g, ''), 10) || 0
        },

        // ---------- bayar: masuk antrian, dikirim saat online ----------
        async pay(method, paid) {
            if (!this.lines.length || this.saving) return
            this.saving = true
            try {
                await this.store(method, paid)
            } finally {
                this.saving = false
            }
        },

        async store(method, paid) {
            const scope = offlineScope()
            const total = this.total
            const entry = {
                uuid: this.saleUuid(),
                tenant_id: scope?.tenant,
                user_id: scope?.user,
                items: this.lines.map((l) => ({ product_id: l.product_id, qty: l.qty })),
                method,
                paid,
                later: false,
                occurred_at: Date.now(),
                display: { total, items: this.itemCount, label: null, channel: null },
            }
            try {
                await Alpine.store('offline').queue(entry)
            } catch (e) {
                this.error = 'Transaksi tidak bisa disimpan di HP ini. Coba lagi.'
                return
            }
            this.success = { total, change: method === 'tunai' ? Math.max(0, paid - total) : 0, method }
            this.cashOpen = false
            this.qrisOpen = false
            this.clear()
            Alpine.store('offline').flush()
        },

        next() {
            this.success = null
            if (Alpine.store('offline').usable) return this.close()
            this.$nextTick(() => this.$refs.q?.focus())
        },
    }
}

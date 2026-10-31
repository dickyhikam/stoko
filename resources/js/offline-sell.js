// Kasir darurat toko saat internet putus. POS toko biasa (sales/⚡pos) memanggil server di setiap tap,
// jadi saat offline layar ini menggantikannya: katalog dari salinan di HP (GET /jual/katalog, disimpan
// service worker), keranjang di HP, transaksi masuk antrian offline-queue.js dan terkirim saat online.
// Muncul sendiri saat offline; tertutup sendiri saat online lagi kalau keranjangnya kosong.

import { offlineScope, newUuid } from './offline-queue'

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
        cashOpen: false,
        cashInput: '',
        qrisOpen: false,
        success: null,
        error: '',
        rupiah,

        init() {
            this.loadCatalog()
            this.follow(Alpine.store('offline').online)
            this.$watch('$store.offline.online', (online) => this.follow(online))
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

        close() {
            this.open = false
            this.success = null
            Alpine.store('offline').sellOpen = false
            // Isi keranjang POS biasa sudah dipindah ke sini: jangan sampai terbayar dua kali
            if (this.tookServerCart) {
                this.tookServerCart = false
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
            if (hit) {
                this.add(hit)
            } else {
                this.error = q + ' tidak ada di katalog HP ini'
            }
            this.query = ''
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
            if (!this.lines.length) return
            const scope = offlineScope()
            const total = this.total
            const entry = {
                uuid: newUuid(),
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
            if (Alpine.store('offline').online) return this.close()
            this.$nextTick(() => this.$refs.q?.focus())
        },
    }
}

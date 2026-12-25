// Mode offline kasir warung. Transaksi yang tidak bisa dikirim (internet putus, sinyal lemah,
// sesi habis) disimpan di IndexedDB HP, lalu dikirim ke POST /kasir/sync saat bisa
// (CashierSyncController). Tiap transaksi membawa UUID, jadi kiriman ulang tidak dobel.
// Halaman kasir sendiri tetap terbuka offline lewat public/sw.js.

const DB_NAME = 'tosellba'
const STORE = 'pending_sales'
const PAGE_CACHE = 'tosellba-pages'   // sama dengan PAGES di public/sw.js
const BATCH = 20                      // batas `sales` per request di server
const TIMEOUT_MS = 12000
const RETRY_MS = 30000
const PROBE_MS = 10000
export const SLOW_MS = 8000            // permintaan Livewire selama ini tanpa jawaban = koneksi lambat

// <meta name="offline-sync"> (layouts/base): URL sync + usaha & akun yang sedang masuk.
// Hanya ada untuk akun warung yang sedang masuk.
export function offlineScope() {
    const el = document.querySelector('meta[name=offline-sync]')
    if (!el) return null
    return { url: el.content, tenant: Number(el.dataset.tenant), user: Number(el.dataset.user) }
}

export function newUuid() {
    if (crypto.randomUUID) return crypto.randomUUID()
    // Dibuka lewat http di jaringan lokal (bukan https): randomUUID tidak tersedia
    const b = crypto.getRandomValues(new Uint8Array(16))
    b[6] = (b[6] & 0x0f) | 0x40
    b[8] = (b[8] & 0x3f) | 0x80
    const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('')
    return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`
}

// ---------- IndexedDB ----------
let dbPromise = null
function db() {
    dbPromise ??= new Promise((resolve, reject) => {
        const req = indexedDB.open(DB_NAME, 1)
        req.onupgradeneeded = () => req.result.createObjectStore(STORE, { keyPath: 'uuid' })
        req.onsuccess = () => resolve(req.result)
        req.onerror = () => reject(req.error)
    })
    return dbPromise
}

// Selesai setelah transaksi IndexedDB benar-benar tersimpan (bukan sekadar request sukses)
async function run(mode, fn) {
    const tx = (await db()).transaction(STORE, mode)
    const req = fn(tx.objectStore(STORE))
    return new Promise((resolve, reject) => {
        tx.oncomplete = () => resolve(req.result)
        tx.onerror = tx.onabort = () => reject(tx.error)
    })
}
// Salin jadi objek biasa: data dari Alpine berupa Proxy, yang tidak bisa disimpan IndexedDB
const put = (entry) => run('readwrite', (s) => s.put(JSON.parse(JSON.stringify(entry))))
const remove = (uuid) => run('readwrite', (s) => s.delete(uuid))
const all = () => run('readonly', (s) => s.getAll())

// ---------- kirim ----------
export class SendError extends Error {
    // kind: 'network' (tidak sampai / server galat, coba lagi nanti) | 'auth' (perlu masuk lagi / paket habis)
    constructor(kind) {
        super(kind)
        this.kind = kind
    }
}

/** Kirim transaksi; hasil per transaksi dari server: { uuid, ok, sale?, message?, retry? }. */
export async function sendSales(url, sales, offline) {
    const ctrl = new AbortController()
    const timer = setTimeout(() => ctrl.abort(), TIMEOUT_MS)
    let res
    try {
        res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content ?? '',
            },
            body: JSON.stringify({ sales, offline, sent_at: Date.now() }),
            credentials: 'same-origin',
            redirect: 'manual',   // dialihkan (paket habis) = perlu tindakan, bukan sukses
            signal: ctrl.signal,
        })
    } catch (e) {
        throw new SendError('network')
    } finally {
        clearTimeout(timer)
    }
    if (res.status === 401 || res.status === 419 || res.type === 'opaqueredirect') throw new SendError('auth')
    const json = res.ok ? await res.json().catch(() => null) : null
    if (!Array.isArray(json?.results)) throw new SendError('network')
    return json.results
}

export function clearPageCache() {
    if ('caches' in window) caches.delete(PAGE_CACHE).catch(() => {})
}

// ---------- Alpine.store('offline') ----------
export function offlineStore() {
    return {
        online: navigator.onLine,
        pending: [],        // transaksi akun & usaha ini yang belum terkirim (termasuk yang ditolak)
        syncing: false,
        needLogin: false,   // terakhir dicoba: sesi habis / paket habis
        listOpen: false,
        sellOpen: false,    // kasir darurat toko sedang tampil (offline-sell.js): hasil scan diteruskan ke sana
        // HP "online" tapi server tidak terjangkau (Wi-Fi tanpa internet, kuota habis, sinyal sangat lemah)
        down: false,        // dua permintaan berturut-turut gagal, atau kasir memilih kasir darurat
        slow: false,        // satu permintaan gagal / terlalu lama: tawarkan kasir darurat
        fails: 0,
        probing: false,

        /** Kasir biasa bisa dipakai: HP online dan server menjawab. */
        get usable() {
            return this.online && !this.down
        },
        requestFailed() {
            this.slow = true
            if (++this.fails >= 2) this.goDown()
        },
        requestOk() {
            this.fails = 0
            this.slow = false
            this.down = false
        },
        goDown() {
            this.down = true
            if (!this.probing) this.probe()
        },
        /** Selama server tidak terjangkau, coba lagi tiap 10 detik; begitu menjawab, antrian langsung dikirim. */
        async probe() {
            this.probing = true
            while (this.down) {
                if (await this.reachable()) {
                    this.requestOk()
                    this.flush()
                    break
                }
                await new Promise((r) => setTimeout(r, PROBE_MS))
            }
            this.probing = false
        },
        async reachable() {
            if (!navigator.onLine) return false
            const ctrl = new AbortController()
            const timer = setTimeout(() => ctrl.abort(), 5000)
            try {
                return (await fetch('/up', { cache: 'no-store', signal: ctrl.signal })).ok
            } catch (e) {
                return false
            } finally {
                clearTimeout(timer)
            }
        },

        get waiting() {
            return this.pending.filter((e) => !e.failed)
        },
        get failed() {
            return this.pending.filter((e) => e.failed)
        },

        init() {
            // Keluar akun / bukan kasir warung: salinan halaman kasir di HP dihapus
            if (!offlineScope()) return clearPageCache()
            if ('serviceWorker' in navigator) navigator.serviceWorker.register('/sw.js').catch(() => {})

            window.addEventListener('online', () => {
                this.online = true
                this.flush()
            })
            window.addEventListener('offline', () => (this.online = false))
            setInterval(() => this.waiting.length && this.flush(), RETRY_MS)
            this.flush()
        },

        async refresh() {
            const scope = offlineScope()
            if (!scope) return
            try {
                this.pending = (await all())
                    .filter((e) => e.tenant_id === scope.tenant && e.user_id === scope.user)
                    .sort((a, b) => a.occurred_at - b.occurred_at)
            } catch (e) {
                // IndexedDB tidak tersedia (mode penyamaran tertentu): antrian kosong
            }
        },

        async queue(entry) {
            await put({ ...entry, failed: null })
            await this.refresh()
        },

        // Kirim antrian. `retryFailed`: ikut kirim ulang yang tadi ditolak server (tombol "Kirim lagi").
        async flush(retryFailed = false) {
            await this.refresh()
            const scope = offlineScope()
            if (!scope || this.syncing || !navigator.onLine) return
            let list = this.pending.filter((e) => retryFailed || !e.failed)
            if (!list.length) return

            this.syncing = true
            try {
                while (list.length) {
                    const batch = list.slice(0, BATCH)
                    list = list.slice(BATCH)
                    const results = await sendSales(scope.url, batch, true)
                    this.needLogin = false
                    this.requestOk()
                    for (const r of results) {
                        const entry = batch.find((e) => e.uuid === r.uuid)
                        if (!entry) continue
                        if (r.ok) await remove(entry.uuid)
                        else if (!r.retry) await put({ ...entry, failed: r.message || 'Ditolak server' })
                    }
                }
            } catch (e) {
                if (e.kind === 'auth') this.needLogin = true
            } finally {
                this.syncing = false
                await this.refresh()
            }
        },

        async discard(entry) {
            await remove(entry.uuid)
            await this.refresh()
        },
    }
}

// Keluar akun saat masih ada transaksi offline: transaksinya baru terkirim setelah akun ini masuk lagi di HP ini
export function guardLogout(store) {
    document.addEventListener('submit', (e) => {
        const form = e.target
        if (!(form instanceof HTMLFormElement) || new URL(form.action, location.href).pathname !== '/logout') return
        const n = store().pending.length
        if (n && !confirm(n + ' transaksi belum terkirim. Transaksi itu baru terkirim setelah akun ini masuk lagi di HP ini. Tetap keluar?')) {
            e.preventDefault()
        }
    }, true)
}

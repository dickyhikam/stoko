// Pesanan baru dari meja (scan QR): kasir yang sedang di halaman lain ikut tahu.
// Tiap beberapa detik menanyakan /pesanan/baru, lalu mengubah angka di menu ([data-live]), menampilkan
// pemberitahuan, dan berbunyi. Dipasang layout warung lewat partials/fnb/order-alert; server: App\Support\SelfOrder.

const EVERY_MS = 15000
const BOARD_MS = 5000                      // Papan Pesanan menyegarkan diri tiap 5 detik: bunyinya ikut
const MUTE_KEY = 'tosellba.bunyi-pesanan'  // 'mati' = tanpa bunyi, hanya di perangkat ini

const read = (store, key) => { try { return store.getItem(key) } catch (e) { return null } }
const write = (store, key, value) => { try { store.setItem(key, value) } catch (e) { /* mode privat */ } }

export const soundOn = () => read(localStorage, MUTE_KEY) !== 'mati'

// Browser baru mengizinkan bunyi setelah layar disentuh sekali
let audio = null
const unlock = () => {
    const Context = window.AudioContext || window.webkitAudioContext
    if (!Context) return
    audio ??= new Context()
    if (audio.state === 'suspended') audio.resume()
}
document.addEventListener('pointerdown', unlock, { capture: true, passive: true })

/** Dua nada pendek, tanpa berkas suara. */
export function ring() {
    if (!audio || audio.state !== 'running') return
    ;[[880, 0], [1175, 0.18]].forEach(([frequency, delay]) => {
        const at = audio.currentTime + delay
        const tone = audio.createOscillator()
        const volume = audio.createGain()
        tone.frequency.value = frequency
        volume.gain.setValueAtTime(0.0001, at)
        volume.gain.exponentialRampToValueAtTime(0.35, at + 0.02)
        volume.gain.exponentialRampToValueAtTime(0.0001, at + 0.4)
        tone.connect(volume).connect(audio.destination)
        tone.start(at)
        tone.stop(at + 0.42)
    })
}

export const orderAlert = ({ url, tenant, latest, board = false }) => ({
    timer: null,
    busy: false,

    init() {
        // Yang sudah diberitahukan diingat per tab: pesanan yang masuk tepat saat pindah halaman tidak terlewat
        if (read(sessionStorage, this.key) === null) write(sessionStorage, this.key, latest)
        this.timer = setInterval(() => this.check(), board ? BOARD_MS : EVERY_MS)
        this.wake = () => document.hidden || this.check()
        document.addEventListener('visibilitychange', this.wake)
        this.check()
    },
    destroy() {
        this.stop()
    },
    stop() {
        clearInterval(this.timer)
        document.removeEventListener('visibilitychange', this.wake)
    },
    get key() {
        return 'tosellba.pesanan-terakhir.' + tenant
    },

    async check() {
        if (this.busy || document.hidden || !navigator.onLine) return
        this.busy = true
        try {
            const since = parseInt(read(sessionStorage, this.key), 10) || 0
            const res = await fetch(url + '?sejak=' + since, { headers: { Accept: 'application/json' } })
            // Sesi habis, paket habis, atau pindah toko di tab lain: berhenti, halaman ini sudah tidak berlaku
            if (res.redirected || [401, 403, 404, 419].includes(res.status)) return this.stop()
            if (!res.ok) return
            const data = await res.json()
            if (data.tenant !== tenant) return this.stop()
            this.show(data)
            if (!data.fresh.length) return
            write(sessionStorage, this.key, data.latest)
            if (soundOn()) ring()
            // Di Papan Pesanan kartunya sudah muncul sendiri
            if (!board) Alpine.store('toast').push(this.message(data.fresh), 'info', 6000)
        } catch (e) {
            // Sinyal putus: dicoba lagi nanti
        } finally {
            this.busy = false
        }
    },

    message(places) {
        if (places.length === 1) return 'Pesanan baru dari ' + places[0]
        const names = [...new Set(places)]
        return places.length + ' pesanan baru dari ' + names.slice(0, 3).join(', ') + (names.length > 3 ? ', dan lainnya' : '')
    },

    show(data) {
        // Nol dikosongkan: elemennya bersembunyi sendiri (kelas empty:hidden)
        document.querySelectorAll('[data-live]').forEach((el) => { el.textContent = data[el.dataset.live] || '' })
    },
})

/** Tombol "Bunyi" di Papan Pesanan. */
export const orderSound = () => ({
    on: soundOn(),
    toggle() {
        this.on = !this.on
        write(localStorage, MUTE_KEY, this.on ? 'nyala' : 'mati')
        if (this.on) { unlock(); setTimeout(ring, 60) }   // contoh bunyinya langsung terdengar
    },
})

// Service worker Tosellba: halaman kasir (/kasir warung, /jual toko) tetap terbuka saat internet putus.
// - Halaman kasir & katalog kasir darurat: ambil dari jaringan, simpan salinannya; offline / sinyal lemah → salinan terakhir.
// - Aset (JS/CSS build, Livewire, foto menu, font): dari cache, diperbarui di belakang.
// Transaksi offline TIDAK diurus di sini, tapi di halaman (resources/js/offline-queue.js),
// karena butuh token CSRF dan sesi yang sedang aktif.

const PAGES = 'tosellba-pages'          // dihapus app.js saat keluar akun (lihat offline-queue.js)
const ASSETS = 'tosellba-assets-v2'
const OFFLINE_PAGES = ['/kasir', '/jual']
const OFFLINE_DATA = ['/jual/katalog']   // JSON untuk kasir darurat toko (resources/js/offline-sell.js)
const PAGE_TIMEOUT_MS = 6000
const MAX_ASSETS = 300

self.addEventListener('install', () => self.skipWaiting())

self.addEventListener('activate', (event) => {
    event.waitUntil((async () => {
        for (const key of await caches.keys()) {
            if (key !== PAGES && key !== ASSETS) await caches.delete(key)
        }
        await self.clients.claim()
    })())
})

self.addEventListener('fetch', (event) => {
    const req = event.request
    if (req.method !== 'GET') return
    const url = new URL(req.url)

    // Pindah halaman biasa, atau lewat wire:navigate (fetch berisi HTML penuh)
    if (req.mode === 'navigate' || req.headers.has('X-Livewire-Navigate')) {
        if (url.origin !== location.origin) return
        if (OFFLINE_PAGES.includes(url.pathname)) return event.respondWith(page(event, url))
        return event.respondWith(fetch(req).catch(() => offlineNotice()))
    }

    if (url.origin === location.origin && OFFLINE_DATA.includes(url.pathname)) return event.respondWith(page(event, url))

    const kind = assetKind(url)
    if (kind) event.respondWith(asset(event, kind))
})

async function page(event, url) {
    const key = url.origin + url.pathname   // ?meja=ID tidak dibedakan
    const cache = await caches.open(PAGES)
    const network = fetch(event.request).then(async (res) => {
        if (res.ok && !res.redirected) {
            await cache.put(key, res.clone())
        } else if (res.redirected || res.type === 'opaqueredirect' || res.status === 404) {
            // Diarahkan ke halaman masuk / paket habis / bukan warung lagi: salinan lama tidak berlaku
            await cache.delete(key)
        }
        return res
    })
    event.waitUntil(network.catch(() => {}))

    const cached = await cache.match(key, { ignoreVary: true })
    if (!cached) return network.catch(() => offlineNotice())

    // Sinyal lemah: jangan menunggu lama, tampilkan salinan terakhir (salinan diperbarui begitu jaringan menjawab)
    const slow = new Promise((resolve) => setTimeout(() => resolve(cached), PAGE_TIMEOUT_MS))
    return Promise.race([network.catch(() => cached), slow])
}

// 'fixed' = nama file berubah tiap versi (build Vite, font): cukup dari cache.
// 'fresh' = nama file bisa tetap walau isinya diganti (Livewire, foto menu): dari cache, diperbarui di belakang.
function assetKind(url) {
    if (url.origin !== location.origin) return null   // huruf sudah di /fonts/, tidak ada lagi aset dari server luar
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/fonts/')) return 'fixed'   // huruf: nama berkas memuat versinya
    if (/^\/livewire-[^/]+\/(livewire(\.min)?\.js|js\/|css\/)/.test(url.pathname)) return 'fresh'
    if (url.pathname.startsWith('/storage/') || url.pathname.startsWith('/favicon')) return 'fresh'
    return null
}

async function asset(event, kind) {
    const cache = await caches.open(ASSETS)
    const cached = await cache.match(event.request)
    if (cached && kind === 'fixed') return cached

    const network = fetch(event.request).then(async (res) => {
        if (res.ok || res.type === 'opaque') {
            await cache.put(event.request, res.clone())
            await trim(cache)
        }
        return res
    })
    if (!cached) return network
    event.waitUntil(network.catch(() => {}))
    return cached
}

// Batasi jumlah aset (build lama dari versi sebelumnya ikut terbuang, yang terlama dulu)
async function trim(cache) {
    const keys = await cache.keys()
    for (const k of keys.slice(0, Math.max(0, keys.length - MAX_ASSETS))) await cache.delete(k)
}

async function offlineNotice() {
    let cashier = null
    for (const path of OFFLINE_PAGES) {
        if (await caches.match(location.origin + path, { cacheName: PAGES, ignoreVary: true })) cashier ??= path
    }
    const html = `<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0c2629"><title>Tidak ada internet</title>
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f5f6f2;color:#0c2629;font-family:system-ui,-apple-system,sans-serif;text-align:center}
h1{margin:0;font-size:22px}p{margin:10px 0 0;font-size:15px;line-height:1.5;color:rgba(12,38,41,.6)}
a{display:inline-block;margin-top:22px;padding:14px 28px;border-radius:999px;background:#0c2629;color:#fff;font-weight:600;text-decoration:none}
</style></head>
<body><main>
<h1>Tidak ada internet</h1>
<p>Halaman ini butuh internet.${cashier ? '<br>Kasir tetap bisa dipakai. Transaksi dikirim otomatis saat internet kembali.' : ''}</p>
${cashier ? '<a href="' + cashier + '">Buka Kasir</a>' : ''}
</main></body></html>`
    return new Response(html, { status: 503, headers: { 'Content-Type': 'text/html; charset=utf-8' } })
}

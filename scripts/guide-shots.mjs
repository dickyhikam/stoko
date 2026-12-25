/*
 * Gambar untuk Lainnya › Panduan: memotret layar asli akun demo, lalu melingkari tombol yang dimaksud.
 * Jalankan ulang setiap tampilan layar berubah:
 *
 *   php artisan demo:create --fresh      (sekali, supaya tanggal transaksinya terbaru)
 *   npm run guide:shots                  (semua)  |  npm run guide:shots -- toko/jual warung/meja
 *
 * Hasil: public/images/guide/{toko,warung}/{nama}.webp. Nama dipakai di App\Support\GuideTopics.
 * Tidak ada transaksi, barang, atau pengguna yang disimpan: formulir diisi lalu ditinggalkan.
 *
 * GUIDE_URL         alamat aplikasi (bawaan http://stoko.test)
 * GUIDE_PASSWORD    kata sandi akun demo (bawaan "password")
 * GUIDE_NEW_WARUNG  email warung yang belum punya resep, untuk gambar "Isi dari contoh" (bawaan dari DatabaseSeeder)
 * CHROME_PATH       lokasi Google Chrome
 */
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { spawn } from 'node:child_process'

const URL_BASE = process.env.GUIDE_URL || 'http://stoko.test'
const PASSWORD = process.env.GUIDE_PASSWORD || 'password'
const CHROME = process.env.CHROME_PATH || '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'
const OUT = path.resolve('public/images/guide')
const W = 390, H = 844, CLIP = 312          // layar HP; potongan 390×312 = rasio 5:4 (GuideTopics::SHOT_W/H = 2×)
const only = process.argv.slice(2)
const sleep = (ms) => new Promise((r) => setTimeout(r, ms))

// ===== Browser =====
const port = 9300 + Math.floor(Math.random() * 500)
const profile = fs.mkdtempSync(path.join(os.tmpdir(), 'guide-shots-'))
// Tanpa pengelola kata sandi: dialog "kata sandi bocor" Chrome menutupi layar setelah masuk dengan kata sandi demo
fs.mkdirSync(path.join(profile, 'Default'))
fs.writeFileSync(path.join(profile, 'Default', 'Preferences'), JSON.stringify({
    credentials_enable_service: false, profile: { password_manager_enabled: false, password_manager_leak_detection: false },
}))
const chrome = spawn(CHROME, ['--headless=new', `--remote-debugging-port=${port}`, `--user-data-dir=${profile}`,
    '--no-first-run', '--hide-scrollbars', '--lang=id', '--accept-lang=id', 'about:blank'], { stdio: 'ignore', env: { ...process.env, LANGUAGE: 'id' } })
for (let i = 0; i < 60; i++) { try { await fetch(`http://127.0.0.1:${port}/json/version`); break } catch { await sleep(200) } }
const tab = await (await fetch(`http://127.0.0.1:${port}/json/new?about:blank`, { method: 'PUT' })).json()
const ws = new WebSocket(tab.webSocketDebuggerUrl)
await new Promise((r) => (ws.onopen = r))
let id = 0
const waiting = {}
ws.onmessage = (e) => { const m = JSON.parse(e.data); waiting[m.id]?.(m); if (m.method === 'Page.javascriptDialogOpening') cdp('Page.handleJavaScriptDialog', { accept: true }) }
const cdp = (method, params = {}) => new Promise((r) => { waiting[++id] = r; ws.send(JSON.stringify({ id, method, params })) })
const js = async (expression) => {
    const { result } = await cdp('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true })
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || 'JS error')
    return result.result.value
}
await cdp('Page.enable')
await cdp('Network.enable')
await cdp('Emulation.setDeviceMetricsOverride', { width: W, height: H, deviceScaleFactor: 2, mobile: true })
await cdp('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] })
// Cari elemen: teks/aria-label tombol yang sama persis (lalu yang diawali / memuat teks itu), "css:…",
// atau "text:…" = elemen terdalam yang memuat teks itu ("text:…^2" = dua tingkat di atasnya)
await cdp('Page.addScriptToEvaluateOnNewDocument', { source: `window.__find = (q) => {
    const seen = (e) => e.checkVisibility({ visibilityProperty: true, opacityProperty: true }) && e.getBoundingClientRect().width > 0
    if (q.startsWith('css:')) return [...document.querySelectorAll(q.slice(4))].find(seen)
    const text = (e) => e.textContent.trim().replace(/\\s+/g, ' ')
    if (q.startsWith('text:')) {
        const [t, up] = q.slice(5).split('^')
        let e = [...document.querySelectorAll('body *')].filter((e) => text(e).includes(t) && seen(e)).reduce((a, b) => !a || b.textContent.length <= a.textContent.length ? b : a, null)
        for (let i = 0; i < (up || 0); i++) e = e?.parentElement
        return e
    }
    const all = [...document.querySelectorAll('button,a,label,summary,[role=button],[role=option]')].filter(seen).reverse()   // dialog ada di akhir dokumen
    return all.find((e) => [e.getAttribute('aria-label'), e.title, text(e)].includes(q)) || all.find((e) => text(e).startsWith(q)) || all.find((e) => text(e).includes(q))
}` })

const go = async (url, ms = 1900) => { await cdp('Page.navigate', { url: URL_BASE + url }); await sleep(ms) }
const click = async (q, ms = 900) => {
    if (!await js(`(() => { const e = __find(${JSON.stringify(q)}); if (!e) return false; e.click(); return true })()`)) throw new Error('tidak ketemu: ' + q)
    await sleep(ms)
}
/** Isi kolom seperti diketik (memicu pemformat rupiah & Livewire). */
const type = async (q, text, ms = 700) => {
    if (!await js(`(() => { const e = __find(${JSON.stringify(q)}); if (!e) return false; e.focus(); e.select?.(); return true })()`)) throw new Error('tidak ketemu: ' + q)
    await cdp('Input.insertText', { text }); await sleep(ms)
}

let who = null
/** peran: "email" atau "email#Nama toko" (pindah toko dulu; pemilik demo punya toko & warung). */
const login = async (as) => {
    if (who === as) return
    const [email, store] = as.split('#')
    if (who?.split('#')[0] !== email) {
        await cdp('Network.clearBrowserCookies')
        await go('/masuk')
        await type('css:input[autocomplete=email]', email, 100)
        await type('css:input[autocomplete="current-password"]', PASSWORD, 700)
        await click('css:form button[type=submit]', 3200)
        if (await js(`location.pathname === '/masuk'`)) throw new Error(`tidak bisa masuk sebagai ${email}. Jalankan: php artisan demo:create`)
    }
    if (store) {
        await go('/beranda')
        await js(`[...document.querySelectorAll('[wire\\\\:click^="switchTo"]')].find((e) => [e.textContent, e.title, e.getAttribute('aria-label')].join(' ').replace(/\\s+/g, ' ').includes(${JSON.stringify(store)}) && !/Cabang/.test(e.textContent + e.title))?.click()`)
        await sleep(2600)
    }
    who = as
}

/**
 * Potret 390×312 di sekitar `target`, dengan lingkaran di target itu.
 * at: posisi target dalam potongan (0 = atas, 0.5 = tengah, 1 = bawah). nav: biarkan menu bawah HP terlihat.
 * ring: false = tanpa lingkaran, atau nama elemen lain yang dilingkari.
 */
const shoot = async (name, target, { at = 0.5, nav = false, pad = 5, ring = true } = {}) => {
    await js(`document.activeElement?.blur()`)
    const ringOn = ring === true ? target : ring
    const y = await js(`(async () => {
        document.getElementById('__ring')?.remove(); document.getElementById('__css')?.remove()
        const e = __find(${JSON.stringify(target)}); if (!e) return null
        const css = document.createElement('style'); css.id = '__css'
        css.textContent = '*{caret-color:transparent!important}' + (${nav} ? '' : 'nav.fixed{visibility:hidden!important}')
        document.head.append(css)
        const fixed = (() => { for (let p = e; p && p !== document.body; p = p.parentElement) if (getComputedStyle(p).position === 'fixed') return true; return false })()
        if (!fixed) window.scrollTo({ top: e.getBoundingClientRect().top + scrollY + e.offsetHeight / 2 - innerHeight / 2, behavior: 'instant' })
        else e.scrollIntoView({ block: 'nearest', behavior: 'instant' })
        await new Promise((r) => setTimeout(r, 400))
        const r = e.getBoundingClientRect()
        const t = ${ringOn ? `__find(${JSON.stringify(ringOn)})` : 'null'}
        if (t) {
            const b = t.getBoundingClientRect(), ring = document.createElement('div'); ring.id = '__ring'
            const left = Math.max(4, b.left - ${pad}), right = Math.min(${W} - 4, b.right + ${pad}), radius = Math.min(b.height / 2 + ${pad}, (parseFloat(getComputedStyle(t).borderRadius) || 8) + ${pad})
            ring.style.cssText = 'position:fixed;z-index:2147483647;pointer-events:none;border:3px solid #f97316;box-shadow:0 0 0 3px rgba(255,255,255,.9),0 0 0 8px rgba(249,115,22,.28);left:' + left + 'px;top:' + (b.top - ${pad}) + 'px;width:' + (right - left) + 'px;height:' + (b.height + ${pad * 2}) + 'px;border-radius:' + radius + 'px;box-sizing:border-box'
            document.documentElement.append(ring)
        }
        return Math.max(0, Math.min(innerHeight - ${CLIP}, r.top + r.height / 2 - ${CLIP} * ${at})) + scrollY
    })()`)
    if (y === null) throw new Error('tidak ketemu: ' + target)
    await sleep(250)
    const { result } = await cdp('Page.captureScreenshot', { format: 'webp', quality: 80, clip: { x: 0, y, width: W, height: CLIP, scale: 1 } })
    const file = path.join(OUT, name + '.webp')
    fs.mkdirSync(path.dirname(file), { recursive: true })
    fs.writeFileSync(file, Buffer.from(result.data, 'base64'))
}

// ===== Daftar gambar =====
const TOKO = 'owner@demo.test#Toko Demo', WARUNG = 'owner@demo.test#Warung Demo'
const KASIR = { toko: 'kasir@demo.test', warung: 'kasir.warung@demo.test' }
const NEW_WARUNG = process.env.GUIDE_NEW_WARUNG || 'made@toko.test'
const shots = []
/** Satu gambar; run(nama) menuju layarnya lalu memanggil shoot(). */
const shot = (as, name, run) => shots.push({ as, name, run: () => run(name) })
const href = (q) => js(`__find(${JSON.stringify(q)}).getAttribute('href').replace(location.origin, '')`)
const SALE = 'css:a[href*="/jual/"]'
const firstSale = async () => { await go('/laporan', 2300); await go(await href(SALE), 2200) }

// --- Sama untuk toko & warung, dipotret di masing-masing supaya isinya cocok ---
for (const [dir, as, item] of [['toko', TOKO, 'ABC Kopi Susu'], ['warung', WARUNG, '']]) {
    const s = (name, run) => shot(as, `${dir}/${name}`, run)
    const sell = dir === 'toko' ? '/jual' : '/kasir'

    for (const [name, url] of [['nav-beranda', '/beranda'], ['nav-jual', sell], ['nav-barang', '/barang'], ['nav-laporan', '/laporan'], ['nav-lainnya', '/lainnya']])
        s(name, async (n) => { await go(url, 2300); await shoot(n, `css:nav.fixed a[href$="${url}"]`, { at: 0.82, nav: true, pad: 3, ring: name === 'nav-jual' ? `css:nav.fixed a[href$="${url}"] > span` : true }) })

    // Struk & pembatalan
    for (const [name, target, at] of [['detail-cetak', 'Cetak', 0.6], ['detail-wa', 'Kirim struk via WhatsApp', 0.6], ['detail-gambar', 'Bagikan gambar struk', 0.6], ['detail-invoice', 'Invoice (gambar / PDF)', 0.6], ['batal-tombol', 'Batalkan Transaksi', 0.65]])
        s(name, async (n) => { await firstSale(); await shoot(n, target, { at }) })
    s('detail-kirim', async (n) => { await firstSale(); await click('css:[wire\\:click=startEditInfo]', 1400); await click('text:Pesanan dikirim', 500); await shoot(n, 'text:Pesanan dikirim^1', { at: 0.3 }) })
    s('batal-alasan', async (n) => { await firstSale(); await click('Batalkan Transaksi'); await type('css:input[wire\\:model="voidReason"]', dir === 'toko' ? 'Salah pilih barang' : 'Salah input menu', 300); await shoot(n, 'Ya, batalkan', { at: 0.8 }) })
    s('invoice-bagikan', async (n) => { await firstSale(); await go(await href('Invoice (gambar / PDF)'), 2500); await shoot(n, 'Bagikan Gambar', { at: 0.2 }) })

    // Metode bayar
    s('metode-nyala', async (n) => { await go('/lainnya/pembayaran'); await shoot(n, 'css:label:has(> span > input[type=checkbox])', { at: 0.5 }) })
    s('metode-qris', async (n) => { await go('/lainnya/pembayaran'); await shoot(n, 'css:label:has(input[type=file])', { at: 0.6 }) })
    s('metode-transfer', async (n) => { await go('/lainnya/pembayaran'); await shoot(n, 'css:input[aria-label="Nomor rekening"]', { at: 0.5 }) })

    // Shift: pemilik belum membuka, kasir sedang berjalan
    s('shift-mulai', async (n) => { await go('/shift'); await type('css:input[inputmode=numeric]', '200000'); await shoot(n, 'Mulai shift', { at: 0.8 }) })
    shot(KASIR[dir], `${dir}/shift-jalan`, async (n) => { await go('/shift'); await shoot(n, 'text:Seharusnya di laci^1', { at: 0.5, pad: 8 }) })
    shot(KASIR[dir], `${dir}/shift-tutup`, async (n) => {
        await go('/shift')
        await type('css:form input[inputmode=numeric]', await js(`__find('text:Seharusnya di laci^1').children[1].textContent.replace(/\\D/g, '')`), 900)
        await shoot(n, 'Tutup shift', { at: 0.85 })
    })

    // Barang / menu
    s('barang-tambah', async (n) => { await go('/barang'); await shoot(n, 'css:a[href$="/barang/baru"]', { at: 0.34 }) })
    s('barang-isi', async (n) => {
        await go('/barang/baru')
        await type('css:input[wire\\:model="name"], input[wire\\:model\\.blur="name"]', dir === 'toko' ? 'Kopi Sachet' : 'Es Kopi Susu')
        await shoot(n, 'css:input[wire\\:model="name"], input[wire\\:model\\.blur="name"]', { at: 0.4 })
    })
    s('barang-ubah', async (n) => { await go('/barang'); await shoot(n, dir === 'toko' ? 'css:a[title=Ubah]' : 'css:a[aria-label^="Ubah "]', { at: 0.5 }) })
    s('import-tombol', async (n) => { await go('/barang'); await shoot(n, 'css:a[href$="/barang/import"]', { at: 0.34 }) })
    s('import-contoh', async (n) => { await go('/barang/import'); await shoot(n, 'Unduh contoh file', { at: 0.6 }) })
    s('import-unggah', async (n) => { await go('/barang/import'); await shoot(n, 'css:label:has(input[type=file])', { at: 0.6 }) })

    // Laporan
    s('laporan-periode', async (n) => { await go('/laporan', 2300); await click('Minggu ini', 1500); await shoot(n, 'Minggu ini', { at: 0.35 }) })
    s('laporan-transaksi', async (n) => { await go('/laporan', 2300); await shoot(n, SALE, { at: 0.45 }) })
    s('laporan-unduh', async (n) => { await go('/laporan', 2300); await click('Unduh'); await shoot(n, 'Excel', { at: 0.85 }) })

    const costs = async () => { await go('/laporan/analisa', 2600); await click('Biaya & modal', 1500) }
    s('analisa-buka', async (n) => { await go('/laporan', 2300); await shoot(n, 'css:main a[href$="/laporan/analisa"]', { at: 0.5 }) })
    s('analisa-biaya', async (n) => { await go('/laporan/analisa', 2600); await shoot(n, 'Biaya & modal', { at: 0.4 }) })
    s('analisa-isi', async (n) => { await costs(); await shoot(n, 'css:form input[wire\\:model="rows.0.amount"]', { at: 0.55 }) })
    s('analisa-modal', async (n) => { await costs(); await shoot(n, 'css:form input[wire\\:model="capital"]', { at: 0.5 }) })
    s('analisa-hasil', async (n) => { await go('/laporan/analisa', 2600); await shoot(n, 'css:[data-results] li', { at: 0.3, pad: 8 }) })
    s('analisa-saran', async (n) => { await go('/laporan/analisa', 2600); await shoot(n, 'css:[data-todos] li', { at: 0.45 }) })

    // Tim & akun
    s('profil-logo', async (n) => { await go('/lainnya/pengaturan'); await shoot(n, 'css:label:has(input[type=file])', { at: 0.42 }) })
    s('profil-isi', async (n) => { await go('/lainnya/pengaturan'); await shoot(n, 'css:input[wire\\:model\\.blur="phone"], input[wire\\:model="phone"]', { at: 0.6 }) })
    s('struk-pratinjau', async (n) => { await go('/lainnya/struk', 2300); await shoot(n, 'text:Pratinjau^1', { at: 0.1, ring: false }) })
    s('pengguna-tambah', async (n) => { await go('/lainnya/pengguna'); await shoot(n, '+ Tambah', { at: 0.4 }) })
    s('pengguna-peran', async (n) => { await go('/lainnya/pengguna'); await click('+ Tambah', 1300); await shoot(n, 'css:form button[wire\\:click*="\'kasir\'"]', { at: 0.4, ring: 'css:form div:has(> button[wire\\:click*="\'kasir\'"])' }) })
    s('pengguna-isi', async (n) => {
        await go('/lainnya/pengguna'); await click('+ Tambah', 1300)
        await type('css:input[wire\\:model\\.blur="name"]', 'Sari Dewi'); await type('css:input[type=email][wire\\:model\\.blur="email"]', dir === 'toko' ? 'sari@tokodemo.com' : 'sari@warungdemo.com')
        await shoot(n, 'css:input[type=email][wire\\:model\\.blur="email"]', { at: 0.5 })
    })
    s('paket-aktif', async (n) => { await go('/lainnya/paket'); await shoot(n, 'css:h1', { at: 0.1, ring: false }) })
    s('paket-bayar', async (n) => { await go('/lainnya/paket'); await shoot(n, 'css:a[href*="/billing/checkout"]', { at: 0.7 }) })

    // Akun kasir: menu bawahnya berbeda
    for (const [name, url] of [['kasir-nav-jual', sell], ...(dir === 'warung' ? [['kasir-nav-meja', '/meja'], ['kasir-nav-pesanan', '/pesanan']] : []), ['kasir-nav-shift', '/shift']])
        shot(KASIR[dir], `${dir}/${name}`, async (n) => { await go(url, 2300); await shoot(n, `css:nav.fixed a[href$="${url}"]`, { at: 0.82, nav: true, pad: 3 }) })
    shot(KASIR[dir], `${dir}/kasir-nav-akun`, async (n) => { await go(sell, 2300); await click('css:nav.fixed button', 600); await shoot(n, 'css:nav.fixed button', { at: 0.88, nav: true, pad: 3 }) })
}

// --- Toko: jualan, hutang, stok, kamera ---
const cart = async () => { await go('/jual', 2600); for (const p of ['ABC Kopi Susu', 'Air Galon Isi Ulang', 'Ale-Ale Jeruk 200 ml']) await click('Tambah ' + p, 250); await sleep(1500) }
const toko = (name, run) => shot(TOKO, 'toko/' + name, run)
toko('jual-cari', async (n) => { await go('/jual', 2600); await shoot(n, 'css:input[placeholder^="Cari atau scan"]') })
toko('jual-kamera', async (n) => { await go('/jual', 2600); await shoot(n, 'Scan pakai kamera') })
toko('jual-tambah', async (n) => { await go('/jual', 2600); await click('Tambah ABC Kopi Susu', 1300); await shoot(n, 'css:[aria-label="Tambah Air Galon Isi Ulang"]', { at: 0.5 }) })
toko('jual-bayar', async (n) => { await cart(); await shoot(n, 'Total belanja', { at: 0.7, nav: true }) })
toko('jual-uang', async (n) => { await cart(); await click('Total belanja'); await click('50rb'); await shoot(n, 'css:aside input[aria-describedby="pos-paid-status"]', { at: 0.55 }) })
toko('jual-proses', async (n) => { await cart(); await click('Total belanja'); await click('50rb'); await shoot(n, 'Proses Transaksi', { at: 0.85 }) })
toko('jual-riwayat', async (n) => { await go('/jual', 2600); await click('Riwayat transaksi', 600); await shoot(n, 'Riwayat transaksi', { at: 0.12 }) })
toko('hutang-pelanggan', async (n) => { await cart(); await click('Total belanja'); await shoot(n, 'Pilih pelanggan', { at: 0.4 }) })
const debt = async () => { await cart(); await click('Total belanja'); await click('Pilih pelanggan', 1300); await click('Ibu Sumi', 1500); await click('css:aside label:has(input[wire\\:model\\.live=payAsDebt])', 1400) }
toko('hutang-uang', async (n) => { await debt(); await shoot(n, 'css:aside label:has(input[wire\\:model\\.live=payAsDebt])', { at: 0.5 }) })
toko('hutang-simpan', async (n) => { await debt(); await type('css:aside input[aria-describedby="pos-paid-status"]', '5000', 1500); await shoot(n, 'Simpan sebagai Hutang', { at: 0.85 }) })
toko('hutang-lunas', async (n) => { await go('/pelanggan'); await go(await js(`[...document.querySelectorAll('a[href*="/pelanggan/"]')].find((e) => /Rp [1-9]/.test(e.textContent)).getAttribute('href').replace(location.origin, '')`)); await shoot(n, 'Catat Pembayaran', { at: 0.6 }) })
toko('barang-stok', async (n) => { await go('/barang'); await shoot(n, 'css:[aria-label^="Atur stok"]') })
toko('stok-pembelian', async (n) => { await go('/pembelian'); await shoot(n, 'css:a[href$="/pembelian/baru"]', { at: 0.4 }) })
toko('stok-opname', async (n) => { await go('/opname'); await shoot(n, 'css:a[href$="/opname/baru"]', { at: 0.4 }) })
toko('stok-riwayat', async (n) => { await go('/laporan/riwayat-stok'); await shoot(n, 'css:h1', { at: 0.1, ring: false }) })
toko('kamera-ajari', async (n) => { await go('/barang'); await shoot(n, 'css:[aria-label="Ajari kamera"]') })

// --- Warung: kasir, bayar nanti, internet putus ---
const warung = (name, run, as = WARUNG) => shot(as, 'warung/' + name, run)
const kasir = () => go('/kasir', 2700)
/** Buka pilihan menu lalu pilih opsi kedua di tiap grup (Level 1, kuah, …). */
const options = async () => {
    await click('Seblak Original', 700)
    await js(`document.querySelectorAll('[x-show="sheet"] .flex-wrap').forEach((g) => g.querySelectorAll('button')[1]?.click())`)
    await sleep(400)
}
/** Pesanan contoh: 1 seblak (dengan pilihan) + 2 es teh. */
const order = async () => {
    await kasir(); await options(); await click('Tambah ·', 500)
    await click('Minuman', 400); await click('Es Teh Manis', 200); await click('Es Teh Manis', 500)
}
const cartOpen = async () => { await order(); await click('Lihat pesanan', 700) }
warung('kasir-cari', async (n) => { await kasir(); await shoot(n, 'css:main input[placeholder^="Cari menu"]') })
warung('kasir-pilih', async (n) => { await kasir(); await click('Minuman', 400); await click('Es Teh Manis', 400); await shoot(n, 'Jeruk', { at: 0.5 }) })
warung('kasir-opsi', async (n) => { await kasir(); await options(); await shoot(n, 'Tambah ·', { at: 0.85 }) })
warung('kasir-pesanan', async (n) => { await order(); await shoot(n, 'Lihat pesanan', { at: 0.7, nav: true }) })
warung('kasir-jenis', async (n) => { await cartOpen(); await shoot(n, 'text:Makan di sini^1', { at: 0.4 }) })
warung('kasir-bayar', async (n) => { await cartOpen(); await shoot(n, 'css:aside .grid:has(> button + button + button):has(> .bg-zest)', { at: 0.65 }) })
warung('nanti-meja', async (n) => { await cartOpen(); await click('css:aside [aria-haspopup=listbox]', 500); await click('Meja 5', 500); await shoot(n, 'css:aside [aria-haspopup=listbox]', { at: 0.45 }) })
warung('nanti-simpan', async (n) => { await cartOpen(); await shoot(n, 'Simpan, bayar nanti', { at: 0.82 }) })
warung('nanti-tagihan', async (n) => { await go('/meja', 2500); await shoot(n, 'Belum bayar', { at: 0.6 }) })
warung('nanti-bayar', async (n) => { await go('/meja', 2500); await click('Belum bayar', 1500); await shoot(n, 'css:.grid:has(> button[wire\\:click^=pay])', { at: 0.75 }) })
warung('hutang-tombol', async (n) => { await cartOpen(); await shoot(n, 'css:aside button[\\@click^="debtOpen"]', { at: 0.6 }) })
warung('hutang-simpan', async (n) => { await cartOpen(); await click('css:aside button[\\@click^="debtOpen"]'); await type('css:[role=dialog] input[type=search]', 'Harjo', 1500); await click('Pak Harjo', 400); await shoot(n, 'Simpan hutang', { at: 0.85 }) })
warung('hutang-lunas', async (n) => { await go('/pelanggan'); await go(await js(`[...document.querySelectorAll('a[href*="/pelanggan/"]')].find((e) => /Rp [1-9]/.test(e.textContent)).getAttribute('href').replace(location.origin, '')`)); await shoot(n, 'Catat Pembayaran', { at: 0.6 }) })
shot(KASIR.warung, 'warung/kasir-selesai', async (n) => {
    await order()
    // Jendela "berhasil" ditampilkan tanpa benar-benar menyimpan transaksi
    await js(`(() => { const s = Alpine.$data(document.querySelector('[x-show=success]')); s.success = { invoice: 'WD-00128', total: 24000, change: 26000, method: 'tunai', wa: '#', receipt: '#', escpos: '' } })()`)
    await sleep(600); await shoot(n, 'Cetak', { at: 0.6, ring: 'css:[x-show=success] .grid:has(> a)' })
})
const offline = (on) => cdp('Network.emulateNetworkConditions', { offline: on, latency: 0, downloadThroughput: -1, uploadThroughput: -1 })
const queue = `Alpine.store('offline').pending = [['12:04', 24000, 'Meja 5', 3], ['12:09', 15000, null, 1]].map(([t, total, label, items], i) => ({ uuid: 'contoh-' + i, occurred_at: new Date().toISOString().slice(0, 11) + t + ':00', display: { total, label, items } }))`
// Kasir darurat toko: terbuka sendiri saat internet putus (keranjangnya hanya ada di HP, tidak ada yang tersimpan)
const emergency = (n, run) => async () => { await go('/jual', 2600); try { await offline(true); await sleep(900); await run(n) } finally { await offline(false) } }
const pick = async () => { for (const p of ['ABC Kopi Susu', 'Air Galon Isi Ulang']) await click(p, 300) }
for (const [name, run] of [
    ['offline-darurat', async (n) => { await pick(); await shoot(n, 'text:Kasir darurat^1', { at: 0.12 }) }],
    ['offline-bayar', async (n) => { await pick(); await shoot(n, 'Uang pas', { at: 0.85 }) }],
    ['offline-antrean', async (n) => { await js(queue.replaceAll("'Meja 5'", 'null')); await sleep(500); await shoot(n, 'belum terkirim', { at: 0.2 }) }],
]) toko(name, (n) => emergency(n, run)())
warung('offline-tanda', async (n) => { await kasir(); try { await offline(true); await sleep(700); await shoot(n, 'text:Offline', { at: 0.4 }) } finally { await offline(false) } })
warung('offline-antrean', async (n) => { await kasir(); try { await offline(true); await js(queue); await sleep(700); await shoot(n, 'belum terkirim', { at: 0.4 }) } finally { await offline(false) } })

// --- Warung: menu, bahan, kemasan, meja, dapur ---
warung('opsi-grup', async (n) => { await go('/menu/pilihan'); await shoot(n, 'Grup baru', { at: 0.3 }) })
warung('opsi-isi', async (n) => { await go('/menu/pilihan'); await click('css:[wire\\:key^="grp-"]', 1400); await shoot(n, 'css:input[wire\\:model="options.0.name"]', { at: 0.4 }) })
warung('opsi-pasang', async (n) => { await go('/barang'); await go(await href('css:a[aria-label="Ubah Seblak Original"]')); await shoot(n, 'css:label:has(input[wire\\:model="modifierGroupIds"]:checked)', { at: 0.4 }) })
warung('ojol-naik', async (n) => { await go('/menu/ojol'); await shoot(n, 'css:main input[inputmode=numeric], main input[type=number]', { at: 0.55 }) })
warung('ojol-kasir', async (n) => { await cartOpen(); await click('Ojol', 600); await shoot(n, 'Ojol', { at: 0.35 }) })
shot(NEW_WARUNG, 'warung/resep-contoh', async (n) => { await go('/bahan?tab=resep', 2300); await shoot(n, 'Isi dari contoh', { at: 0.6 }) })
const recipe = async () => { await go('/bahan?tab=resep', 2300); await click('css:[wire\\:click^=openRecipe]', 1500) }
warung('resep-takaran', async (n) => { await recipe(); await shoot(n, 'css:[role=dialog] div:has(> input[aria-label=Jumlah])', { at: 0.6 }) })
warung('resep-modal', async (n) => { await go('/bahan?tab=resep', 2300); await shoot(n, 'css:[wire\\:click^=openRecipe]', { at: 0.45 }) })
/** Ketuk tombol (selektor) di baris bahan / kemasan tertentu. */
const row = async (name, button) => {
    await js(`[...document.querySelectorAll('main li, main div')].filter((e) => e.textContent.includes(${JSON.stringify(name)}) && e.querySelector(${JSON.stringify(button)})).pop().querySelector(${JSON.stringify(button)}).click()`)
    await sleep(1500)
}
const ingredient = async () => { await go('/bahan', 2200); await row('Es batu', '[wire\\:click^=openIngredient]') }
warung('bahan-tambah', async (n) => { await go('/bahan', 2200); await shoot(n, '+ Bahan', { at: 0.42 }) })
warung('bahan-kemasan', async (n) => { await ingredient(); await shoot(n, 'css:[role=dialog] label:has(input[wire\\:model\\.live\\.debounce\\.500ms=packPrice])', { at: 0.6 }) })
warung('bahan-takaran', async (n) => { await ingredient(); await shoot(n, 'css:[role=dialog] div:has(> [aria-label="Hapus takaran"])', { at: 0.6 }) })
warung('bahan-stok', async (n) => { await go('/bahan', 2200); await row('Es batu', '[wire\\:click*=restock]'); await type('css:[role=dialog] input[aria-label=Jumlah]', '2', 1300); await shoot(n, 'css:[role=dialog] div:has(> input[aria-label=Jumlah])', { at: 0.4 }) })
warung('bahan-hitung', async (n) => { await go('/bahan', 2200); await shoot(n, 'css:[wire\\:click*=adjust]', { at: 0.5 }) })
warung('kemasan-tambah', async (n) => { await go('/bahan?tab=kemasan', 2200); await shoot(n, '+ Kemasan', { at: 0.42 }) })
warung('kemasan-resep', async (n) => { await recipe(); await shoot(n, 'Saat dibungkus', { at: 0.5, ring: 'text:Saat dibungkus^1' }) })
warung('kemasan-pesanan', async (n) => { await go('/bahan?tab=kemasan', 2200); await shoot(n, 'text:Tiap pesanan bungkus^2', { at: 0.5 }) })
warung('belanja-catat', async (n) => { await go('/bahan/belanja'); await shoot(n, 'Catat belanja', { at: 0.4 }) })
warung('belanja-gudang', async (n) => { await go('/bahan/gudang'); await shoot(n, 'Nyalakan gudang & dapur', { at: 0.8 }) })
warung('belanja-sisa', async (n) => { await go('/bahan/hitung-sisa'); await shoot(n, 'Hitung sisa sekarang', { at: 0.46 }) })
warung('meja-atur', async (n) => { await go('/meja/atur', 2300); await shoot(n, 'Geser atau pilih Meja 2', { at: 0.5 }) })
warung('meja-ubah', async (n) => { await go('/meja/atur', 2300); await js(`Livewire.all().find((c) => c.el.querySelector('[aria-label^="Geser atau pilih"]')).$wire.select(+document.querySelector('[aria-label="Geser atau pilih Meja 2"]').getAttribute('wire:key').slice(3))`); await sleep(1600); await shoot(n, 'css:input[wire\\:model=tName]', { at: 0.35 }) })
warung('meja-qr', async (n) => { await go('/meja/atur', 2300); await shoot(n, 'Cetak semua QR', { at: 0.42 }) })
warung('pesanan-papan', async (n) => { await go('/pesanan', 2500); await shoot(n, 'css:article', { at: 0.45, ring: false }) })
warung('pesanan-tombol', async (n) => { await go('/pesanan', 2500); await shoot(n, 'Mulai masak', { at: 0.75 }) })

// ===== Jalankan =====
const selected = only.length ? shots.filter((s) => only.some((o) => s.name.startsWith(o))) : shots
let failed = 0
for (const s of selected.sort((a, b) => a.as.localeCompare(b.as))) {
    try { await login(s.as); await s.run(); console.log('✓', s.name) } catch (e) { failed++; console.error('✗', s.name, '—', e.message.split('\n')[0]) }
}
if (who === WARUNG) await login(TOKO).catch(() => {})   // akun demo kembali terbuka di Toko Demo
ws.close(); chrome.kill()
await sleep(400)
fs.rmSync(profile, { recursive: true, force: true })
console.log(`${selected.length - failed}/${selected.length} gambar dibuat di public/images/guide`)
process.exit(failed ? 1 : 0)

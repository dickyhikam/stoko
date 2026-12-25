// QC warung-depan: bukti perilaku keranjang kasir (resources/js/fnb-cart.js) tanpa browser.
// Jalankan: node docs/qc/bukti/warung-depan/js/cart-check.mjs
import { readFileSync, writeFileSync } from 'node:fs'
import { pathToFileURL } from 'node:url'

const src = readFileSync('/Users/dickyhikam/Documents/develop/laravel/stoko/resources/js/fnb-cart.js', 'utf8')
const stub = "const offlineScope = () => null, newUuid = () => 'x', sendSales = async () => [], SendError = class extends Error {}\n"
const patched = src.replace(/^import .*offline-queue'\s*$/m, stub)
if (patched === src) throw new Error('baris import tidak ditemukan')
const tmp = new URL('./fnb-cart.copy.mjs', import.meta.url)
writeFileSync(tmp, patched)
const { fnbCart, selfOrderCart } = await import(pathToFileURL(tmp.pathname).href)

const menu = {
    categories: [{ id: 1, name: 'Minuman', mode: 'grid' }],
    products: [
        { id: 5, name: 'Es Teh', price: 5000, category_id: 1, image: null, out: false, groups: [] },
        { id: 6, name: 'Mie Ayam', price: 12000, category_id: 1, image: null, out: false,
          groups: [{ id: 1, name: 'Level', min: 1, max: 1, rule: 'Wajib pilih 1', options: [{ id: 11, name: 'Level 1', price: 0 }, { id: 12, name: 'Level 5', price: 1000 }] }] },
    ],
    channels: [{ code: 'gofood', name: 'GoFood', pct: 20, round: 500, prices: {} }],
}

// ---------- K11: catatan diketik di keranjang, lalu menu yang sama diketuk lagi ----------
for (const [label, make] of [['kasir', fnbCart], ['pesan dari meja', selfOrderCart]]) {
    const cart = make(menu)
    const esTeh = menu.products[0]
    cart.tap(esTeh)                       // 1x Es Teh
    cart.lines[0].note = 'tanpa gula'     // kasir mengetik di kotak "Catatan" baris itu (x-model="l.note")
    cart.tap(esTeh)                       // pembeli minta 1 Es Teh lagi yang biasa
    console.log(`[K11 ${label}] jumlah baris = ${cart.lines.length}; baris 1 = ${cart.lines[0].qty}x ${cart.lines[0].name} "${cart.lines[0].note}"`)
    console.log(`[K11 ${label}] payload =`, JSON.stringify(cart.payload()))
}

// Pembanding: menu yang punya pilihan (catatan diisi di lembar pilihan) memang jadi baris terpisah
{
    const cart = fnbCart(menu)
    const mie = menu.products[1]
    cart.openSheet(mie); cart.togglePick(mie.groups[0], mie.groups[0].options[0]); cart.sheet.note = 'tanpa sayur'; cart.confirmSheet()
    cart.openSheet(mie); cart.togglePick(mie.groups[0], mie.groups[0].options[0]); cart.confirmSheet()
    console.log(`[K11 pembanding] menu berpilihan: jumlah baris = ${cart.lines.length}`)
}

// ---------- K13: member tetap terbawa setelah pindah ke Ojol ----------
{
    const cart = fnbCart(menu, { loyalty: { point_value: 100, min_redeem: 10 } })
    cart.pickMember({ id: 77, name: 'Bu Rina', phone: '0812', points: 50 })
    cart.setChannel('gofood')
    console.log(`[K13] setelah pilih "Ojol": channel=${cart.channel}, member masih = ${JSON.stringify(cart.member)}`)
}

// ---------- Rumus harga ojol: browser vs server (SalesChannel::markup) ----------
{
    const phpMarkup = (price, pct, round) => {       // salinan rumus bilangan bulat di app/Models/SalesChannel.php:68-77
        if (price <= 0) return 0
        const raw = Math.trunc((price * (100 + pct) + 99) / 100)
        const step = Math.max(1, round)
        return Math.trunc((raw + step - 1) / step) * step
    }
    let diff = 0, n = 0
    for (const round of [100, 500, 1000]) for (let pct = 0; pct <= 100; pct++) for (let price = 0; price <= 300000; price += 37) {
        const cart = fnbCart({ ...menu, channels: [{ code: 'gofood', name: 'GoFood', pct, round, prices: {} }] })
        cart.channel = 'gofood'
        const js = cart.modPrice({ price })
        n++
        if (js !== phpMarkup(price, pct, round)) { diff++; if (diff < 5) console.log('BEDA', { price, pct, round, js, php: phpMarkup(price, pct, round) }) }
    }
    console.log(`[rumus ojol] ${n} kombinasi dicek, berbeda = ${diff}`)
}

// ---------- K17: kategori Prasmanan + kotak cari → isian masuk ke luar mangkuk ----------
{
    const pm = {
        categories: [{ id: 9, name: 'Seblak', mode: 'prasmanan' }],
        products: [
            { id: 1, name: 'Seblak Kuah', price: 5000, category_id: 9, image: null, out: false, groups: [{ id: 1, name: 'Level', min: 1, max: 1, rule: '', options: [{ id: 11, name: 'Level 1', price: 0 }] }] },
            { id: 2, name: 'Bakso', price: 2000, category_id: 9, image: null, out: false, groups: [] },
            { id: 3, name: 'Sosis', price: 2000, category_id: 9, image: null, out: false, groups: [] },
        ],
        channels: [],
    }
    const cart = fnbCart(pm)
    cart.newBowl()                               // sedang mengisi "Mangkuk 2"
    cart.tap(pm.products[1])                     // Bakso diketuk dari daftar isian → masuk Mangkuk 2
    cart.search = 'sos'                          // kasir mencari "sosis" lewat "Cari menu…"
    cart.tap(pm.products[2])                     // diketuk dari hasil cari
    console.log(`[K17] mangkuk aktif = ${cart.bowl}; baris =`, JSON.stringify(cart.lines.map((l) => ({ name: l.name, group_no: l.group_no }))))
}

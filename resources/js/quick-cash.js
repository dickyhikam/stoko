// Tombol uang cepat di layar bayar: pecahan berikutnya di atas total (kelipatan 20rb, 50rb, 100rb).
// Isinya selalu sama dengan tulisan di tombolnya. Versi server: App\Support\QuickCash, aturannya harus sama.
const NOTES = [20000, 50000, 100000]

export const quickCash = (total) => [...new Set(NOTES.map((n) => (Math.floor(Math.max(0, total) / n) + 1) * n))].sort((a, b) => a - b)

export const cashLabel = (n) => new Intl.NumberFormat('id-ID').format(n / 1000) + 'rb'

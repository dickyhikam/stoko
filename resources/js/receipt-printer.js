// Cetak struk ke printer thermal Bluetooth lewat aplikasi RawBT (Android, gratis di Play Store).
// Struk ESC/POS dibuat server (App\Support\ReceiptEscPos) dan ditempel di link cetak sebagai
// data-escpos. Pilihan cara cetak disimpan per HP: tiap HP kasir bisa punya printer sendiri.
// Halaman struk (receipts/thermal) memakai kunci & format intent yang sama.

const KEY = 'tosellba.printer'

export const isAndroid = () => /Android/i.test(navigator.userAgent)

export function printerMode() {
    try {
        return localStorage.getItem(KEY) === 'rawbt' && isAndroid() ? 'rawbt' : 'browser'
    } catch (e) {
        return 'browser'
    }
}

export function rawbtUrl(base64) {
    return 'intent:base64,' + base64 + '#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;'
}

// Mode RawBT: link cetak langsung mengirim struk ke printer, tanpa membuka halaman struk
export function bindReceiptLinks() {
    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[data-escpos]')
        if (!a?.dataset.escpos || printerMode() !== 'rawbt') return
        e.preventDefault()
        location.href = rawbtUrl(a.dataset.escpos)
    })
}

// Struk sebagai gambar: menu bagikan bawaan HP (WhatsApp dll). Browser yang tidak bisa berbagi file
// (laptop, browser lama) membuka gambarnya di tab baru supaya bisa disimpan.
export async function shareReceiptImage(url, filename) {
    try {
        const res = await fetch(url, { credentials: 'same-origin' })
        if (!res.ok) throw new Error('HTTP ' + res.status)
        const file = new File([await res.blob()], filename, { type: 'image/png' })
        if (navigator.canShare?.({ files: [file] })) {
            await navigator.share({ files: [file], title: filename })
            return
        }
    } catch (e) {
        if (e?.name === 'AbortError') return   // pengguna menutup menu bagikan
    }
    window.open(url, '_blank', 'noopener')
}

// Pilihan "Printer di HP ini" (halaman Tampilan Struk)
export function printerSetting() {
    return {
        android: isAndroid(),
        mode: printerMode(),
        // Tombol "Cetak tes": struk uji (lebar kolom, huruf, perataan) langsung ke printer lewat RawBT
        testPrint(base64) {
            location.href = rawbtUrl(base64)
        },
        set(mode) {
            this.mode = mode
            try {
                localStorage.setItem(KEY, mode)
            } catch (e) {
                // penyimpanan browser dimatikan: tetap pakai dialog cetak
            }
        },
    }
}

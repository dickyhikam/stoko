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

// Pilihan "Printer di HP ini" (halaman Tampilan Struk)
export function printerSetting() {
    return {
        android: isAndroid(),
        mode: printerMode(),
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

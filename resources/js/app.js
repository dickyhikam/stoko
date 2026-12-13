import collapse from '@alpinejs/collapse';
import { fnbCart, selfOrderCart } from './fnb-cart';
import { addressMap } from './address-map';
import { posScanner } from './barcode-scanner';
import { visualTeacher } from './visual-recognizer';
import { guideTour } from './guide-tour';
import { offlineStore, guardLogout } from './offline-queue';
import { bindReceiptLinks, printerSetting, shareReceiptImage } from './receipt-printer';
window.shareReceiptImage = shareReceiptImage;
import { offlineSell } from './offline-sell';
import { trackFormErrors } from './form-errors';

// Catatan: jangan import alpinejs di sini.
// Livewire 4 sudah membundel Alpine + plugin `navigate`.
// Import manual akan membuat dua instance Alpine dan merusak Alpine.navigate.

document.addEventListener('alpine:init', () => {
    Alpine.plugin(collapse);
    Alpine.data('fnbCart', fnbCart);
    Alpine.data('selfOrderCart', selfOrderCart);
    Alpine.data('addressMap', addressMap);
    Alpine.data('posScanner', posScanner);
    Alpine.data('visualTeacher', visualTeacher);
    Alpine.data('guideTour', guideTour);
    Alpine.data('printerSetting', printerSetting);
    Alpine.data('offlineSell', offlineSell);

    Alpine.store('toast', {
        items: [],
        push(message, type = 'success', ms = 2400) {
            const id = Date.now() + Math.random();
            this.items.push({ id, message, type });
            setTimeout(() => this.dismiss(id), ms);
        },
        dismiss(id) {
            this.items = this.items.filter((i) => i.id !== id);
        },
    });

    Alpine.store('session', { expired: false });

    // Kasir warung offline: antrian transaksi + pengiriman ulang otomatis (lihat offline-queue.js)
    Alpine.store('offline', offlineStore());
    guardLogout(() => Alpine.store('offline'));
});

// Link "Cetak" dengan data-escpos: langsung ke printer Bluetooth kalau HP ini memilih RawBT
bindReceiptLinks();

// Jembatan Livewire dispatch('toast', ...) ke store di atas.
document.addEventListener('livewire:init', () => {
    trackFormErrors();

    Livewire.on('toast', ({ message, type }) => {
        Alpine.store('toast').push(message, type || 'success');
    });

    // Token CSRF kedaluwarsa (419): ganti confirm() bawaan browser dengan modal sendiri.
    // Sesi dikeluarkan (401, mis. akun kasir masuk di perangkat lain): langsung ke halaman masuk,
    // pesannya sudah disiapkan server di session flash.
    Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (response.status === 401) {
                preventDefault();
                window.location.href = document.querySelector('meta[name=login-url]')?.content || '/';
                return;
            }
            if (response.status !== 419) return;
            preventDefault();
            Alpine.store('session').expired = true;
        });
    });
});

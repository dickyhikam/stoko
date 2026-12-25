// Scan barcode di halaman Jual:
// 1. Scanner fisik (USB/Bluetooth) mengetik cepat lalu Enter — ditangkap di mana pun fokusnya,
//    karakter yang "nyasar" ke kolom lain dikembalikan seperti semula.
// 2. Kamera HP: BarcodeDetector bawaan browser (Chrome Android), cadangan ZXing (iPhone/Safari)
//    yang baru dimuat saat kamera dibuka.
// Setiap hasil dikirim ke $wire.scan(): barang yang sama menambah jumlah di keranjang.

const KEY_GAP_MS = 45;   // jeda antar-karakter scanner (manusia jauh lebih lambat)
const MIN_LENGTH = 4;
const CAMERA_REPEAT_MS = 1500; // kode sama dari kamera diabaikan selama ini (cegah hitung ganda)
import { embedFrame, getEmbedder } from './visual-recognizer';

const FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'code_93', 'itf', 'codabar', 'qr_code'];

let audio = null;
export function beep(ok) {
    try {
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        const tones = ok ? [[1320, 0.07]] : [[330, 0.09], [220, 0.12]];
        let t = audio.currentTime;
        for (const [freq, dur] of tones) {
            const osc = audio.createOscillator();
            const gain = audio.createGain();
            osc.type = 'square';
            osc.frequency.value = freq;
            gain.gain.setValueAtTime(0.06, t);
            gain.gain.exponentialRampToValueAtTime(0.0001, t + dur);
            osc.connect(gain).connect(audio.destination);
            osc.start(t);
            osc.stop(t + dur);
            t += dur + 0.03;
        }
    } catch (e) { /* audio tidak wajib */ }
    try { navigator.vibrate?.(ok ? 40 : [80, 50, 80]); } catch (e) {}
}

export function posScanner() {
    return {
        buf: '',
        last: 0,
        burst: true,
        snap: null,
        busy: 0,

        // kamera
        cam: false,
        camError: '',
        camLast: null,
        camCount: 0,
        stream: null,
        loop: null,
        zxing: null,
        lastCode: '',
        lastAt: 0,
        session: 0, // naik setiap kamera dibuka/ditutup: proses lama yang masih jalan berhenti sendiri

        // mode "Barang": kenali barang dari bentuknya (tanpa barcode)
        mode: 'barcode', // barcode | visual
        visualReady: false,
        visualLoading: false,
        recognizing: false,
        guesses: [],
        lastVector: null,

        init() {
            this.onKey = this.onKey.bind(this);
            window.addEventListener('keydown', this.onKey, true);
            // Hasil "Tambah barang cepat" juga diberi bunyi
            this.offScanned = Livewire.on('pos-scanned', (r) => this.feedback(Array.isArray(r) ? r[0] : r, false));
        },

        destroy() {
            window.removeEventListener('keydown', this.onKey, true);
            this.offScanned?.();
            this.closeCamera();
        },

        onKey(e) {
            if (this.cam || e.isComposing) return;
            const now = performance.now();

            if (e.key === 'Enter' || e.key === 'Tab') {
                const isScan = this.burst && this.buf.length >= MIN_LENGTH && now - this.last < 120;
                if (isScan) {
                    // Hentikan Enter sebelum sampai ke kolom (mis. wire:keydown.enter di kolom cari)
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    const code = this.buf;
                    this.restore();
                    this.reset();
                    this.submit(code);
                } else {
                    this.reset();
                }
                return;
            }

            if (e.key.length !== 1 || e.ctrlKey || e.metaKey || e.altKey) {
                if (e.key !== 'Shift') this.reset();
                return;
            }

            if (now - this.last > 300 || this.buf === '') {
                // Awal urutan baru: simpan isi kolom yang sedang fokus untuk dipulihkan
                this.reset();
                const el = e.target;
                this.snap = (el && (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA')) ? { el, value: el.value } : null;
            } else if (now - this.last > KEY_GAP_MS) {
                this.burst = false; // terlalu lambat untuk scanner = diketik manusia
            }
            this.buf += e.key;
            this.last = now;
        },

        reset() { this.buf = ''; this.burst = true; this.snap = null; },

        restore() {
            const s = this.snap;
            if (!s || !s.el.isConnected) return;
            // Tunggu karakter terakhir selesai tertulis, lalu kembalikan nilai asli kolom
            requestAnimationFrame(() => {
                s.el.value = s.value;
                s.el.dispatchEvent(new Event('input', { bubbles: true }));
            });
        },

        async submit(code) {
            // Kasir darurat (offline-sell.js) terbuka: server tidak terjangkau, barangnya dicari di katalog HP
            if (Alpine.store('offline')?.sellOpen) {
                window.dispatchEvent(new CustomEvent('pos-offline-scan', { detail: code }));
                return;
            }
            this.busy++;
            try {
                const r = await this.$wire.scan(code);
                this.feedback(r, true);
            } catch (e) {
                beep(false);
                Alpine.store('toast').push('Gagal memproses scan, coba lagi.', 'error');
            } finally {
                this.busy--;
            }
        },

        // Hasil scan yang diproses kasir darurat (bunyinya dari sana)
        offlineScanned({ ok, text }) {
            if (!this.cam) return;
            this.camLast = { ok, text };
            if (ok) this.camCount++;
        },

        feedback(r, withToast) {
            if (!r) return;
            const toast = (m, t = 'success') => withToast && Alpine.store('toast').push(m, t);
            if (r.status === 'added') {
                beep(true);
                toast(`${r.name} +1 · ${r.qty} di keranjang`);
                if (this.cam) { this.camLast = { ok: true, text: `${r.name} · ${r.qty}x` }; this.camCount++; }
            } else if (r.status === 'out_of_stock' || r.status === 'not_enough') {
                beep(false);
                toast(r.status === 'out_of_stock' ? `Stok ${r.name} habis` : `Stok ${r.name} tidak cukup (sudah ${r.qty} di keranjang)`, 'warning');
                if (this.cam) this.camLast = { ok: false, text: `Stok ${r.name} ${r.status === 'out_of_stock' ? 'habis' : 'tidak cukup'}` };
            } else if (r.status === 'unknown') {
                beep(false);
                if (r.canAdd) {
                    this.closeCamera(); // form tambah barang cepat terbuka
                } else {
                    toast(`Barcode ${r.code} belum terdaftar. Minta owner/admin menambahkannya.`, 'warning');
                    if (this.cam) this.camLast = { ok: false, text: `${r.code} belum terdaftar` };
                }
            }
        },

        async openCamera() {
            const session = ++this.session;
            const stale = () => session !== this.session;
            this.camError = '';
            this.camLast = null;
            this.camCount = 0;
            this.guesses = [];
            if (Alpine.store('offline')?.sellOpen) this.mode = 'barcode';   // mengenali barang butuh server
            this.cam = true;
            if (this.mode === 'visual') this.loadVisual();
            await this.$nextTick();

            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.camError = 'Kamera hanya bisa dipakai lewat HTTPS. Buka aplikasi dengan alamat https://.';
                return;
            }

            const video = this.$refs.video;
            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                    audio: false,
                });
                // Ditutup selagi menunggu izin/kamera: matikan kamera ini, jangan dipakai
                if (stale()) { stream.getTracks().forEach((t) => t.stop()); return; }
                this.stream = stream;
                video.srcObject = stream;
                await video.play();
                if (stale()) return;
            } catch (e) {
                if (stale()) return;
                this.camError = e.name === 'NotAllowedError'
                    ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini di pengaturan browser.'
                    : 'Kamera tidak bisa dibuka di perangkat ini.';
                this.stopStream();
                return;
            }

            // 1. Pemindai bawaan browser (cepat, tanpa library)
            if ('BarcodeDetector' in window) {
                try {
                    const supported = await window.BarcodeDetector.getSupportedFormats();
                    const formats = FORMATS.filter((f) => supported.includes(f));
                    if (formats.length) {
                        const detector = new window.BarcodeDetector({ formats });
                        const tick = async () => {
                            if (stale() || !this.cam) return;
                            try {
                                if (this.mode === 'barcode') {
                                    const codes = await detector.detect(video);
                                    if (codes[0]?.rawValue) this.onCameraCode(codes[0].rawValue);
                                }
                            } catch (e) { /* frame belum siap */ }
                            this.loop = setTimeout(tick, 120);
                        };
                        tick();
                        return;
                    }
                } catch (e) { /* lanjut ke ZXing */ }
            }

            // 2. Cadangan: ZXing (dimuat hanya sekarang)
            try {
                const { BrowserMultiFormatReader } = await import('@zxing/browser');
                if (stale()) return;
                const reader = new BrowserMultiFormatReader();
                const controls = await reader.decodeFromVideoElement(video, (result) => {
                    if (result && !stale() && this.mode === 'barcode') this.onCameraCode(result.getText());
                });
                if (stale()) { controls.stop(); return; }
                this.zxing = controls;
            } catch (e) {
                if (!stale()) this.camError = 'Pemindai barcode gagal dimuat. Periksa koneksi lalu coba lagi.';
            }
        },

        onCameraCode(code) {
            const now = Date.now();
            if (code === this.lastCode && now - this.lastAt < CAMERA_REPEAT_MS) return;
            this.lastCode = code;
            this.lastAt = now;
            this.submit(code);
        },

        // `load` = false: belum ada barang yang diajarkan, pengenal (±8 MB) tidak perlu diunduh
        setMode(mode, load = true) {
            this.mode = mode;
            this.guesses = [];
            this.camLast = null;
            if (mode === 'visual' && load) this.loadVisual();
        },

        async loadVisual() {
            if (this.visualReady || this.visualLoading) return;
            this.visualLoading = true;
            try {
                await getEmbedder();
                this.visualReady = true;
            } catch (e) {
                this.camError = 'Pengenal barang gagal dimuat. Periksa koneksi lalu coba lagi.';
            } finally {
                this.visualLoading = false;
            }
        },

        async recognize() {
            if (this.recognizing || !this.visualReady || !this.stream) return;
            const session = this.session;
            this.recognizing = true;
            this.guesses = [];
            this.camLast = null;
            try {
                const vector = await embedFrame(this.$refs.video);
                const r = await this.$wire.recognize(vector);
                if (session !== this.session) return;
                this.lastVector = vector;
                this.guesses = r.matches || [];
                if (!this.guesses.length) {
                    beep(false);
                    this.camLast = { ok: false, text: r.empty
                        ? 'Belum ada barang yang diajarkan. Buka menu Barang › Ajari kamera.'
                        : 'Belum dikenali. Dekatkan barang ke bingkai, atau ajari barang ini di menu Barang.' };
                }
            } catch (e) {
                if (session === this.session) this.camLast = { ok: false, text: /activeTexture|WebGL|webgl/.test(String(e?.message))
                    ? 'Perangkat/browser ini tidak bisa memproses gambar (WebGL). Pakai mode Barcode.'
                    : 'Gagal mengenali, coba lagi.' };
            } finally {
                this.recognizing = false;
            }
        },

        async pick(g) {
            const vector = this.lastVector;
            this.guesses = [];
            this.lastVector = null;
            try {
                const r = await this.$wire.pickVisual(g.product_id, vector);
                this.feedback(r, true);
            } catch (e) {
                beep(false);
            }
        },

        stopStream() {
            this.stream?.getTracks().forEach((t) => t.stop());
            this.stream = null;
        },

        closeCamera() {
            this.session++;
            clearTimeout(this.loop);
            this.loop = null;
            try { this.zxing?.stop(); } catch (e) {}
            this.zxing = null;
            this.stopStream();
            if (this.$refs.video) this.$refs.video.srcObject = null;
            this.cam = false;
        },
    };
}

// Pengenalan barang dari kamera tanpa AI cloud.
// HP menghitung "sidik jari visual" (embedding MobileNet v3 lewat MediaPipe) dari bagian
// tengah gambar kamera; server mencocokkan dengan sidik jari barang toko. Model & WASM
// di-host sendiri (public/models, public/vendor/mediapipe) dan dimuat hanya saat dibutuhkan.

const WASM_PATH = '/vendor/mediapipe/wasm';
const MODEL_PATH = '/models/mobilenet_v3_small.tflite';
const TEACH_SHOTS = 8;
const TEACH_GAP_MS = 450;

let embedderPromise = null;
export function getEmbedder() {
    embedderPromise ??= (async () => {
        const { FilesetResolver, ImageEmbedder } = await import('@mediapipe/tasks-vision');
        const fileset = await FilesetResolver.forVisionTasks(WASM_PATH);
        return ImageEmbedder.createFromOptions(fileset, {
            baseOptions: { modelAssetPath: MODEL_PATH },
            l2Normalize: true,
            quantize: false,
            runningMode: 'IMAGE',
        });
    })().catch((e) => { embedderPromise = null; throw e; });
    return embedderPromise;
}

let canvas = null;
/** Embedding dari kotak tengah video (area bingkai bidik), sebagai base64 float32. */
export async function embedFrame(video) {
    const embedder = await getEmbedder();
    const w = video.videoWidth, h = video.videoHeight;
    if (!w || !h) throw new Error('Kamera belum siap');
    const side = Math.round(Math.min(w, h) * 0.7);
    canvas ??= document.createElement('canvas');
    canvas.width = canvas.height = 256;
    canvas.getContext('2d').drawImage(video, (w - side) / 2, (h - side) / 2, side, side, 0, 0, 256, 256);
    const vec = embedder.embed(canvas).embeddings[0].floatEmbedding;
    return toBase64(Float32Array.from(vec));
}

function toBase64(f32) {
    const bytes = new Uint8Array(f32.buffer);
    let s = '';
    for (let i = 0; i < bytes.length; i += 0x8000) s += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    return btoa(s);
}

export async function openCameraStream(video) {
    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        throw Object.assign(new Error('Kamera hanya bisa dipakai lewat HTTPS. Buka aplikasi dengan alamat https://.'), { friendly: true });
    }
    try {
        const stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
            audio: false,
        });
        video.srcObject = stream;
        await video.play();
        return stream;
    } catch (e) {
        throw Object.assign(new Error(e.name === 'NotAllowedError'
            ? 'Izin kamera ditolak. Izinkan kamera untuk situs ini di pengaturan browser.'
            : 'Kamera tidak bisa dibuka di perangkat ini.'), { friendly: true });
    }
}

/** Menu Barang: "Ajari kamera" — ambil beberapa foto barang dari berbagai sisi. */
export function visualTeacher() {
    return {
        open: false,
        productId: null,
        productName: '',
        count: 0, // foto yang sudah tersimpan untuk barang ini
        phase: 'idle', // loading | ready | capturing | saving | done | error
        shots: 0,
        total: TEACH_SHOTS,
        error: '',
        stream: null,
        session: 0,

        async start({ id, name, count = 0 }) {
            const session = ++this.session;
            const stale = () => session !== this.session;
            Object.assign(this, { open: true, productId: id, productName: name, count, phase: 'loading', shots: 0, error: '' });
            await this.$nextTick();
            try {
                const [stream] = await Promise.all([openCameraStream(this.$refs.video), getEmbedder()]);
                if (stale()) { stream.getTracks().forEach((t) => t.stop()); return; }
                this.stream = stream;
                this.phase = 'ready';
            } catch (e) {
                if (stale()) return;
                this.phase = 'error';
                this.error = e.friendly ? e.message : 'Pengenal barang gagal dimuat. Periksa koneksi, atau pakai browser lain (butuh dukungan WebGL).';
            }
        },

        async capture() {
            if (this.phase !== 'ready') return;
            const session = this.session;
            this.phase = 'capturing';
            const vectors = [];
            try {
                for (let i = 0; i < this.total; i++) {
                    if (session !== this.session) return;
                    vectors.push(await embedFrame(this.$refs.video));
                    this.shots = i + 1;
                    await new Promise((r) => setTimeout(r, TEACH_GAP_MS));
                }
                this.phase = 'saving';
                const r = await this.$wire.saveVisuals(this.productId, vectors);
                if (session !== this.session) return;
                this.phase = 'done';
                Alpine.store('toast').push(`${this.productName} sekarang dikenali kamera (${r.total} foto)`);
                setTimeout(() => session === this.session && this.close(), 900);
            } catch (e) {
                console.error('Ajari kamera gagal', e);
                if (session !== this.session) return;
                this.phase = 'error';
                // WebGL tidak tersedia/terputus: pengenal tidak bisa memproses gambar di perangkat ini
                this.error = /activeTexture|WebGL|webgl/.test(String(e?.message)) || this.shots === 0
                    ? 'Perangkat/browser ini tidak bisa memproses gambar (WebGL). Coba Chrome terbaru atau HP lain.'
                    : 'Gagal menyimpan. Periksa koneksi lalu coba lagi.';
            }
        },

        close() {
            this.session++;
            this.stream?.getTracks().forEach((t) => t.stop());
            this.stream = null;
            if (this.$refs.video) this.$refs.video.srcObject = null;
            this.open = false;
            this.phase = 'idle';
        },

        destroy() { this.close(); },
    };
}

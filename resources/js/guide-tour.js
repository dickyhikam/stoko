// Tur singkat untuk pengguna baru: menyorot satu bagian layar per langkah.
// Target dicari lewat [data-tour~="kunci"] dan dipilih yang benar-benar terlihat
// (layar HP & desktop punya elemen berbeda). Tanpa target, kartu tampil di tengah.
export function guideTour(steps, seenUrl) {
    return {
        steps,
        open: false,
        i: 0,
        rect: null,
        place: 'center',
        _onChange: null,

        start() {
            if (!this.steps.length) return;
            this._onChange = () => this.measure();
            window.addEventListener('resize', this._onChange);
            window.addEventListener('scroll', this._onChange, true);
            // Biarkan halaman selesai tampil dulu supaya posisi sorotan tepat
            setTimeout(() => { this.open = true; this.go(0); }, 900);
        },

        destroy() {
            window.removeEventListener('resize', this._onChange);
            window.removeEventListener('scroll', this._onChange, true);
        },

        get step() { return this.steps[this.i] || {}; },
        get last() { return this.i === this.steps.length - 1; },

        target() {
            const key = this.step.target;
            if (!key) return null;
            for (const el of document.querySelectorAll(`[data-tour~="${key}"]`)) {
                const r = el.getBoundingClientRect();
                // Juga cek kiri-kanan: sidebar di HP tersembunyi di luar layar (geser ke kiri)
                if (r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < window.innerHeight
                    && r.right > 0 && r.left < window.innerWidth) return el;
            }
            return null;
        },

        go(n) {
            this.i = Math.max(0, Math.min(n, this.steps.length - 1));
            const el = this.target();
            if (el) {
                const r = el.getBoundingClientRect();
                if (r.top < 80 || r.top > window.innerHeight - 160) {
                    const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    el.scrollIntoView({ block: 'center', behavior: smooth ? 'smooth' : 'auto' });
                }
            }
            this.$nextTick(() => { this.measure(); setTimeout(() => this.measure(), 400); });
        },

        measure() {
            if (!this.open) return;
            const r = this.target()?.getBoundingClientRect();
            if (!r) { this.rect = null; this.place = 'center'; return; }

            const pad = 8, vh = window.innerHeight;
            const top = Math.max(8, r.top - pad);
            const bottom = Math.min(vh - 8, r.bottom + pad);
            this.rect = { top, left: r.left - pad, width: r.width + pad * 2, height: Math.max(0, bottom - top) };
            // Kartu di bawah sorotan kalau muat, di atas kalau tidak, atau menempel bawah layar untuk target besar
            this.place = vh - bottom > 220 ? 'below' : (top > 220 ? 'above' : 'dock');
        },

        get holeStyle() {
            const r = this.rect;
            const dim = 'box-shadow:0 0 0 9999px rgba(7,26,28,.62)';
            return r ? `${dim};top:${r.top}px;left:${r.left}px;width:${r.width}px;height:${r.height}px` : dim;
        },

        get cardStyle() {
            const w = Math.min(340, window.innerWidth - 32);
            if (!this.rect || this.place === 'center' || this.place === 'dock') {
                const pos = this.place === 'dock' ? 'bottom:16px' : 'top:50%;transform:translateY(-50%)';
                return `width:${w}px;left:${(window.innerWidth - w) / 2}px;${pos}`;
            }
            const left = Math.min(Math.max(16, this.rect.left + this.rect.width / 2 - w / 2), window.innerWidth - w - 16);
            return this.place === 'below'
                ? `width:${w}px;left:${left}px;top:${this.rect.top + this.rect.height + 12}px`
                : `width:${w}px;left:${left}px;bottom:${window.innerHeight - this.rect.top + 12}px`;
        },

        next() { this.last ? this.finish() : this.go(this.i + 1); },
        prev() { this.go(this.i - 1); },

        finish() {
            this.open = false;
            this.destroy();
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            fetch(seenUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } }).catch(() => {});
        },
    };
}

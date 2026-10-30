// Peta alamat gratis: Leaflet + OpenStreetMap. Cari & alamat-dari-titik lewat server
// (/alamat/cari, /alamat/titik) supaya sesuai aturan Nominatim (identitas + cache + throttle).
// Leaflet dimuat hanya saat peta pertama kali tampil, dengan SRI supaya file CDN tidak bisa ditukar.

const LEAFLET = {
    css: 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css',
    cssSri: 'sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=',
    js: 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js',
    jsSri: 'sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=',
};
const INDONESIA = { lat: -2.5, lng: 118, zoom: 5 };

let leafletPromise = null;
function loadLeaflet() {
    if (window.L) return Promise.resolve(window.L);
    if (leafletPromise) return leafletPromise;

    leafletPromise = new Promise((resolve, reject) => {
        const css = document.createElement('link');
        Object.assign(css, { rel: 'stylesheet', href: LEAFLET.css, integrity: LEAFLET.cssSri, crossOrigin: '' });
        document.head.appendChild(css);

        const js = document.createElement('script');
        Object.assign(js, { src: LEAFLET.js, integrity: LEAFLET.jsSri, crossOrigin: '' });
        js.onload = () => resolve(window.L);
        js.onerror = () => { leafletPromise = null; reject(new Error('Peta gagal dimuat')); };
        document.head.appendChild(js);
    });
    return leafletPromise;
}

const pinIcon = (L) => L.divIcon({
    className: '',
    iconSize: [34, 44],
    iconAnchor: [17, 42],
    html: `<svg width="34" height="44" viewBox="0 0 34 44" fill="none" xmlns="http://www.w3.org/2000/svg">
        <path d="M17 43s15-14.2 15-26A15 15 0 1 0 2 17c0 11.8 15 26 15 26Z" fill="#0c2629"/>
        <circle cx="17" cy="17" r="6.5" fill="#cdf065"/></svg>`,
});

export function addressMap({ model, lat, lng, searchUrl, reverseUrl }) {
    return {
        q: '',
        results: [],
        busy: false,
        error: '',
        hasPin: false,
        map: null,
        marker: null,

        async initMap() {
            try {
                const L = await loadLeaflet();
                const startLat = parseFloat(this.$wire.get(lat));
                const startLng = parseFloat(this.$wire.get(lng));
                const hasStart = !Number.isNaN(startLat) && !Number.isNaN(startLng);

                this.map = L.map(this.$refs.map, { zoomControl: true, attributionControl: true })
                    .setView(hasStart ? [startLat, startLng] : [INDONESIA.lat, INDONESIA.lng], hasStart ? 17 : INDONESIA.zoom);
                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
                }).addTo(this.map);

                if (hasStart) this.placePin(startLat, startLng, false);
                this.map.on('click', (e) => this.placePin(e.latlng.lat, e.latlng.lng, true));

                // Peta di dalam modal/tab baru tampil: hitung ulang ukurannya
                new ResizeObserver(() => this.map && this.map.invalidateSize()).observe(this.$refs.map);
            } catch (e) {
                this.error = 'Peta tidak bisa dimuat. Alamat tetap bisa diketik manual.';
            }
        },

        // Nilai dari server berubah (mis. modal dibuka untuk data lain): pindahkan pin
        sync(newLat, newLng) {
            if (!this.map) return;
            const la = parseFloat(newLat), ln = parseFloat(newLng);
            if (Number.isNaN(la) || Number.isNaN(ln)) {
                if (this.marker) { this.marker.remove(); this.marker = null; this.hasPin = false; }
                this.map.setView([INDONESIA.lat, INDONESIA.lng], INDONESIA.zoom);
                return;
            }
            const cur = this.marker?.getLatLng();
            if (!cur || Math.abs(cur.lat - la) > 1e-6 || Math.abs(cur.lng - ln) > 1e-6) {
                this.placePin(la, ln, false);
                this.map.setView([la, ln], 17);
            }
        },

        placePin(la, ln, fillAddress) {
            const L = window.L;
            if (!this.marker) {
                this.marker = L.marker([la, ln], { draggable: true, icon: pinIcon(L), keyboard: true, title: 'Geser untuk menyesuaikan' }).addTo(this.map);
                this.marker.on('dragend', () => {
                    const p = this.marker.getLatLng();
                    this.savePoint(p.lat, p.lng, true);
                });
            } else {
                this.marker.setLatLng([la, ln]);
            }
            this.hasPin = true;
            this.savePoint(la, ln, fillAddress);
        },

        savePoint(la, ln, fillAddress) {
            this.$wire.set(lat, Number(la.toFixed(7)), false);
            this.$wire.set(lng, Number(ln.toFixed(7)), false);
            if (fillAddress) this.reverse(la, ln);
        },

        async search() {
            if (this.q.trim().length < 3) { this.error = 'Ketik minimal 3 huruf.'; return; }
            this.busy = true; this.error = ''; this.results = [];
            try {
                const res = await fetch(`${searchUrl}?q=${encodeURIComponent(this.q.trim())}`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Gagal mencari');
                this.results = data.results;
                if (!this.results.length) this.error = 'Alamat tidak ditemukan. Coba kata lain atau klik langsung di peta.';
            } catch (e) {
                this.error = e.message === 'Failed to fetch' ? 'Tidak ada koneksi.' : e.message;
            } finally {
                this.busy = false;
            }
        },

        pick(r) {
            this.results = [];
            this.$wire.set(model, r.label, false);
            this.placePin(r.lat, r.lng, false);
            this.map.setView([r.lat, r.lng], 17);
        },

        async reverse(la, ln) {
            this.busy = true; this.error = '';
            try {
                const res = await fetch(`${reverseUrl}?lat=${la}&lng=${ln}`, { headers: { Accept: 'application/json' } });
                const data = await res.json();
                if (!res.ok) throw new Error(data.message || 'Gagal mengambil alamat');
                if (data.label) this.$wire.set(model, data.label, false);
            } catch (e) {
                this.error = e.message;
            } finally {
                this.busy = false;
            }
        },

        locate() {
            if (!navigator.geolocation) { this.error = 'Perangkat tidak mendukung lokasi.'; return; }
            this.busy = true; this.error = '';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.busy = false;
                    this.placePin(pos.coords.latitude, pos.coords.longitude, true);
                    this.map.setView([pos.coords.latitude, pos.coords.longitude], 18);
                },
                () => { this.busy = false; this.error = 'Izin lokasi ditolak. Cari alamat atau klik di peta.'; },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        },

        clearPin() {
            if (this.marker) { this.marker.remove(); this.marker = null; }
            this.hasPin = false;
            this.$wire.set(lat, null, false);
            this.$wire.set(lng, null, false);
        },
    };
}

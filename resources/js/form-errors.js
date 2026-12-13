// Pesan validasi di semua form Livewire.
// Balon bawaan browser dimatikan (atribut novalidate di tiap <form>); pengecekan dilakukan server dan pesannya
// tampil di elemen [data-error="nama.kolom"]. File ini mengurus tiga hal di sisi browser:
// 1. pesan hilang begitu isi kolom diubah, tanpa menunggu server;
// 2. setelah gagal simpan, layar digulir ke pesan pertama kalau belum terlihat;
// 3. pesan untuk kolom yang tidak punya tempat tampil muncul sebagai toast, jadi tombol simpan tidak pernah diam saja.

const read = (data, key) => key.split('.').reduce((v, k) => (v == null ? undefined : v[k]), data);

const componentOf = (el) => el.closest('[wire\\:id]')?.__livewire;

const changed = (component, key) =>
    JSON.stringify(read(component.canonical, key)) !== JSON.stringify(read(component.ephemeral, key));

function hideStaleErrors() {
    document.querySelectorAll('[data-error]').forEach((el) => {
        const component = componentOf(el);
        if (component) el.style.display = changed(component, el.dataset.error) ? 'none' : '';
    });
}

function showErrors(component, errors) {
    const boxes = [...component.el.querySelectorAll('[data-error]')]
        .filter((el) => componentOf(el) === component && el.getClientRects().length);
    const shown = new Set(boxes.map((el) => el.dataset.error));
    const unseen = Object.keys(errors).find((key) => ! shown.has(key));

    if (unseen) Alpine.store('toast').push([errors[unseen]].flat()[0], 'error', 5000);

    const first = boxes.find((el) => errors[el.dataset.error]);
    if (! first) return;
    const { top, bottom } = first.getBoundingClientRect();
    if (top < 80 || bottom > window.innerHeight - 80) {
        const still = matchMedia('(prefers-reduced-motion: reduce)').matches;
        first.scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' });
    }
}

export function trackFormErrors() {
    // setTimeout: tunggu wire:model / Alpine selesai menulis nilai barunya. Fase capture: sebagian input memakai @input.stop.
    ['input', 'change', 'click', 'focusout'].forEach((type) =>
        document.addEventListener(type, () => setTimeout(hideStaleErrors), true));

    Livewire.hook('commit', ({ component, commit, succeed }) => {
        // Hanya aksi pengguna (simpan, kirim), bukan sinkron isi kolom ($set, $refresh, …)
        const action = (commit.calls || []).map((c) => c.method).filter((m) => m && ! m.startsWith('$')).pop();
        if (! action) return;
        const before = JSON.stringify(component.snapshot.memo.errors || {});

        succeed(() => {
            const errors = component.snapshot.memo.errors || {};
            if (! Object.keys(errors).length) return;
            // Pesan lama yang masih tersimpan tidak diulang saat pengguna menekan tombol lain
            if (JSON.stringify(errors) === before && component.failedAction !== action) return;
            component.failedAction = action;
            showErrors(component, errors);
        });
    });
}

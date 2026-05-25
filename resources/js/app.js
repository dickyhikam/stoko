import collapse from '@alpinejs/collapse';

// Catatan: jangan import alpinejs di sini.
// Livewire 4 sudah membundel Alpine + plugin `navigate`.
// Import manual akan membuat dua instance Alpine dan merusak Alpine.navigate.

document.addEventListener('alpine:init', () => {
    Alpine.plugin(collapse);

    Alpine.store('toast', {
        items: [],
        push(message, type = 'success') {
            const id = Date.now() + Math.random();
            this.items.push({ id, message, type });
            setTimeout(() => this.dismiss(id), 2400);
        },
        dismiss(id) {
            this.items = this.items.filter((i) => i.id !== id);
        },
    });
});

// Jembatan Livewire dispatch('toast', ...) ke store di atas.
document.addEventListener('livewire:init', () => {
    Livewire.on('toast', ({ message, type }) => {
        Alpine.store('toast').push(message, type || 'success');
    });
});

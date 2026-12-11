import { request } from './master-data.js';
import { setupSearchableSelector } from './searchable-selector.js';

export function setupCustomerSelector(root, config = {}) {
    let exclude = '';
    const selector = setupSearchableSelector(root, {
        delay: config.delay,
        onSelection: config.onSelection,
        loading: 'Memuat pelanggan aktif…',
        more: 'Persempit pencarian untuk melihat pelanggan lainnya.',
        empty: (query) => query ? 'Pelanggan aktif tidak ditemukan.'
            : exclude ? 'Belum ada pelanggan aktif lain.' : 'Belum ada pelanggan aktif.',
        async load(q, signal) {
            const data = await request('/kendaraan/pemilik', 'POST', { q, exclude }, signal);
            return { items: data.owners, more: data.more };
        },
        describe(owner) {
            return {
                id: owner.id_pelanggan, name: owner.nama_pelanggan,
                description: config.showId ? `${owner.no_whatsapp} · ID ${owner.id_pelanggan}` : owner.no_whatsapp,
                selection: 'WhatsApp: ' + owner.no_whatsapp,
            };
        },
    });

    return {
        ...selector,
        reset(owner = '') {
            exclude = owner;
            selector.reset();
        },
    };
}

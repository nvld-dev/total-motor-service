import { showToast } from './app.js';
import { messageFor, request } from './master-data.js';
import { setupSearchableSelector } from './searchable-selector.js';

const maxPrice = 9999999999999n;
const maxStock = 2147483647n;
const format = (value) => BigInt(value).toLocaleString('id-ID');

export function setupInventoryReceiving(refresh) {
    const dialog = document.getElementById('inventory-receipt-dialog');
    const form = document.getElementById('inventory-receipt-form');
    const fields = form.querySelector('fieldset');
    const submit = dialog.querySelector('button[type="submit"]');
    const feedback = dialog.querySelector('[data-receipt-error]');
    const state = dialog.querySelector('[data-receipt-state]');
    const partPreview = form.querySelector('[data-receipt-part]');
    const payment = form.querySelector('[data-receipt-payment]');
    const openingNote = form.querySelector('[data-opening-note]');
    let part;
    let key;
    let loading;
    let saving = false;
    let retryPayload;

    const selector = setupSearchableSelector(form.querySelector('[data-inventory-selector]'), {
        loading: 'Memuat suku cadang aktif…',
        more: 'Persempit pencarian untuk melihat suku cadang lainnya.',
        empty: (query) => query ? 'Suku cadang aktif tidak ditemukan.' : 'Belum ada suku cadang aktif.',
        async load(q, signal) {
            const { parts, more } = await request('/persediaan/suku-cadang', 'POST', { q }, signal);
            return { items: parts, more };
        },
        describe(item) {
            return { id: item.id_sparepart, name: item.nama_sparepart, description: item.kode_sparepart };
        },
        onSelection(item) {
            part = item;
            partPreview.hidden = !part;
            if (part) {
                for (const item of partPreview.querySelectorAll('[data-part-field]')) {
                    const field = item.dataset.partField;
                    item.textContent = field === 'stok' ? format(part.stok) : part[field];
                }
            }
            updatePreview();
        },
    });

    function updatePreview() {
        const quantityText = form.elements.jumlah.value;
        const qty = /^\d{1,32}$/.test(quantityText) ? BigInt(quantityText) : 0n;
        const priceText = form.elements.harga_beli.value;
        const price = /^(\d{1,32})(?:[.,](\d{1,2}))?$/.exec(priceText);
        const rounded = price ? BigInt(price[1]) + (price[2]?.[0] >= '5' ? 1n : 0n) : null;
        const total = qty > 0n && rounded !== null ? qty * rounded : null;
        const stock = part && qty > 0n ? BigInt(part.stok) + qty : null;
        form.querySelector('[data-receipt-total]').textContent = total === null ? '—'
            : total > maxPrice ? 'Melebihi kapasitas' : 'Rp' + format(total);
        form.querySelector('[data-receipt-stock]').textContent = stock === null ? '—'
            : stock > maxStock ? 'Melebihi kapasitas' : format(stock) + ' ' + part.satuan;
    }

    function fieldError(input, error, message) {
        error.textContent = message;
        error.hidden = !message;
        if (message) {
            input.setAttribute('aria-invalid', 'true');
            input.setAttribute('aria-describedby', error.id);
        } else {
            input.removeAttribute('aria-invalid');
            input.removeAttribute('aria-describedby');
        }
    }

    function showFeedback(message = '', errors = {}) {
        feedback.hidden = !message;
        feedback.textContent = message;
        let first;
        for (const error of form.querySelectorAll('.field-error')) {
            const input = document.getElementById(error.id.replace(/-error$/, ''));
            const name = input === selector.input ? 'id_sparepart' : input.name;
            const text = errors[name] ?? '';
            fieldError(input, error, text);
            if (text) first ??= input;
        }
        first?.focus();
    }

    function clearFieldError(input) {
        const error = document.getElementById(input.id + '-error');
        if (!error || error.hidden) return;
        fieldError(input, error, '');
        if (!form.querySelector('.field-error:not([hidden])')) {
            feedback.hidden = true;
            feedback.textContent = '';
        }
    }

    function updateSource() {
        const source = form.elements.sumber_mutasi.value;
        payment.hidden = source !== 'pembelian';
        form.elements.metode_pembayaran.disabled = payment.hidden;
        if (payment.hidden) {
            form.elements.metode_pembayaran.value = '';
            clearFieldError(form.elements.metode_pembayaran);
        }
        openingNote.hidden = source !== 'stok_awal';
    }

    form.addEventListener('input', (event) => {
        clearFieldError(event.target);
        updatePreview();
    });
    form.elements.sumber_mutasi.addEventListener('change', updateSource);

    document.querySelector('[data-open-dialog="inventory-receipt-dialog"]').addEventListener('click', async () => {
        if (retryPayload || loading) return;
        form.reset();
        selector.reset();
        updateSource();
        updatePreview();
        showFeedback();
        fields.disabled = true;
        submit.disabled = true;
        key = null;
        state.textContent = 'Menyiapkan formulir…';
        state.hidden = false;
        const controller = new AbortController();
        loading = controller;
        try {
            const data = await request('/persediaan/formulir', 'POST', {}, controller.signal);
            if (loading !== controller) return;
            key = data.request_key;
            fields.disabled = false;
            submit.disabled = false;
            if (dialog.querySelector('[autofocus]') === document.activeElement) selector.input.focus();
        } catch (error) {
            if (loading === controller) showFeedback(messageFor(error));
        } finally {
            if (loading === controller) {
                loading = null;
                state.hidden = true;
            }
        }
    });

    dialog.addEventListener('close', () => {
        loading?.abort();
        loading = null;
        selector.stop();
    });
    dialog.addEventListener('cancel', (event) => {
        if (saving) event.preventDefault();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || !key) return;
        const payload = retryPayload ?? Object.fromEntries(new FormData(form));
        payload.harga_beli = payload.harga_beli.replace(',', '.');
        payload.request_key = key;
        showFeedback();
        selector.stop();
        saving = true;
        fields.disabled = true;
        submit.disabled = true;
        submit.setAttribute('aria-busy', 'true');
        submit.querySelector('[data-button-label]').hidden = true;
        submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = false; });
        dialog.toggleAttribute('data-overlay-static', true);
        let failure;
        try {
            const result = await request('/persediaan', 'POST', payload);
            retryPayload = null;
            dialog.close();
            showToast('success', result.message);
            void refresh();
        } catch (error) {
            failure = error;
            retryPayload = !error.status || error.status >= 500 ? payload : null;
        } finally {
            saving = false;
            fields.disabled = Boolean(retryPayload);
            submit.disabled = false;
            submit.removeAttribute('aria-busy');
            submit.querySelector('[data-button-label]').hidden = false;
            submit.querySelector('[data-button-label]').textContent = retryPayload ? 'Coba Simpan Lagi' : 'Simpan';
            submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = true; });
            dialog.removeAttribute('data-overlay-static');
            if (failure) {
                showFeedback(retryPayload ? 'Hasil penyimpanan belum diketahui. Gunakan Coba Simpan Lagi untuk memeriksa permintaan yang sama.'
                    : messageFor(failure), failure.fields);
            }
        }
    });
}

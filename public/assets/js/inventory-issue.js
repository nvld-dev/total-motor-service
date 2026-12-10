import { showToast } from './app.js';
import { messageFor, request } from './master-data.js';
import { setupSearchableSelector } from './searchable-selector.js';

const route = '/persediaan/keluar';
const format = (value) => BigInt(value).toLocaleString('id-ID');
const rupiah = (value) => {
    const [whole, fraction] = value.split('.');
    return 'Rp' + format(whole) + (fraction === '00' ? '' : ',' + fraction);
};

export function setupInventoryIssue(refresh) {
    const dialog = document.getElementById('inventory-issue-dialog');
    const form = document.getElementById('inventory-issue-form');
    const fields = form.querySelector('fieldset');
    const submit = dialog.querySelector('button[type="submit"]');
    const label = submit.querySelector('[data-button-label]');
    const feedback = dialog.querySelector('[data-issue-error]');
    const state = dialog.querySelector('[data-issue-state]');
    const details = form.querySelector('[data-issue-part]');
    const preview = form.querySelector('[data-issue-estimate]');
    const quantity = form.elements.jumlah;
    const note = form.elements.keterangan;
    let part;
    let key;
    let estimate;
    let estimateRequest;
    let timer;
    let keyRequest;
    let saving = false;
    let retry;
    let reconfirm = false;

    const selector = setupSearchableSelector(form.querySelector('[data-inventory-selector]'), {
        loading: 'Memuat suku cadang…',
        more: 'Persempit pencarian untuk melihat suku cadang lainnya.',
        empty: () => 'Tidak ada suku cadang yang cocok untuk pengeluaran.',
        async load(q, signal) {
            const { parts, more } = await request(route + '/suku-cadang', 'POST', { q }, signal);
            return { items: parts, more };
        },
        describe(item) {
            return { id: item.id_sparepart, name: item.nama_sparepart, description: item.kode_sparepart + ' · ' + format(item.stok) + ' ' + item.satuan };
        },
        onSelection(item) {
            part = item;
            details.hidden = !part;
            if (part) {
                for (const node of details.querySelectorAll('[data-part-field]')) {
                    const field = node.dataset.partField;
                    node.textContent = field === 'stok' ? format(part.stok)
                        : field === 'is_active' ? (Number(part.is_active) ? 'Aktif' : 'Nonaktif') : part[field];
                }
            }
            scheduleEstimate();
        },
    });

    function updateButton() {
        submit.disabled = saving || (!retry && (!key || !estimate));
        label.textContent = retry ? 'Coba Simpan Lagi' : reconfirm ? 'Konfirmasi Stok Keluar' : 'Simpan';
    }

    function setStatus(message = '') {
        state.textContent = message;
        state.hidden = !message;
    }

    function setFeedback(message = '') {
        feedback.textContent = message;
        feedback.hidden = !message;
    }

    function fieldError(input, message = '') {
        const error = document.getElementById(input.id + '-error');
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

    function showErrors(errors = {}, focus = false) {
        const entries = [[selector.input, errors.id_sparepart], [quantity, errors.jumlah], [note, errors.keterangan]];
        for (const [input, message] of entries) fieldError(input, message);
        if (focus) entries.find(([, message]) => message)?.[0].focus();
    }

    function clearEstimate() {
        clearTimeout(timer);
        estimateRequest?.abort();
        estimateRequest = null;
        estimate = null;
        preview.hidden = true;
        updateButton();
    }

    async function loadEstimate(payload) {
        const controller = new AbortController();
        estimateRequest = controller;
        setStatus('Menghitung estimasi FIFO…');
        try {
            const data = await request(route + '/estimasi', 'POST', payload, controller.signal);
            if (estimateRequest !== controller) return;
            const lines = data.allocations.map((line) => {
                const item = document.createElement('li');
                item.textContent = `Batch #${line.id_batch} · ${format(line.jumlah)} ${data.unit} × ${rupiah(line.harga_modal)} = ${rupiah(line.subtotal_hpp)}`;
                return item;
            });
            preview.querySelector('[data-issue-lines]').replaceChildren(...lines);
            details.querySelector('[data-part-field="stok"]').textContent = format(data.stock);
            preview.querySelector('[data-issue-quantity]').textContent = format(payload.jumlah) + ' ' + data.unit;
            preview.querySelector('[data-issue-remaining]').textContent = format(data.stock_after) + ' ' + data.unit;
            preview.querySelector('[data-issue-total]').textContent = rupiah(data.cost);
            estimate = data.fingerprint;
            preview.hidden = false;
        } catch (error) {
            if (estimateRequest !== controller) return;
            if (error.fields?.jumlah) fieldError(quantity, error.fields.jumlah);
            else setFeedback(messageFor(error));
        } finally {
            if (estimateRequest === controller) {
                estimateRequest = null;
                setStatus();
                updateButton();
            }
        }
    }

    function scheduleEstimate() {
        clearEstimate();
        fieldError(quantity);
        if (!keyRequest) setStatus();
        if (!part || !quantity.value) return;
        if (!/^\d+$/.test(quantity.value) || Number(quantity.value) < 1 || Number(quantity.value) > 2147483647) {
            fieldError(quantity, 'Masukkan jumlah bilangan bulat positif hingga 2.147.483.647.');
            return;
        }
        const payload = { id_sparepart: part.id_sparepart, jumlah: quantity.value };
        timer = setTimeout(() => void loadEstimate(payload), 180);
    }

    async function loadKey() {
        key = null;
        updateButton();
        const controller = new AbortController();
        keyRequest = controller;
        setStatus('Menyiapkan formulir…');
        try {
            const { request_key: requestKey } = await request(route + '/formulir', 'POST', {}, controller.signal);
            if (keyRequest !== controller) return;
            key = requestKey;
            fields.disabled = false;
            if (dialog.querySelector('[autofocus]') === document.activeElement) selector.input.focus();
        } catch (error) {
            if (keyRequest === controller) setFeedback(messageFor(error));
        } finally {
            if (keyRequest === controller) {
                keyRequest = null;
                if (!estimateRequest) setStatus();
                updateButton();
            }
        }
    }

    form.addEventListener('input', (event) => {
        if ([selector.input, note, quantity].includes(event.target)) fieldError(event.target);
        if (event.target === quantity) scheduleEstimate();
        if (!reconfirm) setFeedback();
    });

    document.querySelector('[data-open-dialog="inventory-issue-dialog"]').addEventListener('click', () => {
        if (retry) return;
        reconfirm = false;
        form.reset();
        selector.reset();
        showErrors();
        setFeedback();
        fields.disabled = true;
        void loadKey();
    });

    dialog.addEventListener('close', () => {
        keyRequest?.abort();
        keyRequest = null;
        selector.stop();
        if (!retry) clearEstimate();
    });
    dialog.addEventListener('cancel', (event) => {
        if (saving) event.preventDefault();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || !key || (!retry && !estimate)) return;
        const payload = retry ?? { ...Object.fromEntries(new FormData(form)), request_key: key, estimasi: estimate };
        const checkingRetry = Boolean(retry);
        setFeedback();
        showErrors();
        selector.stop();
        saving = fields.disabled = true;
        updateButton();
        submit.setAttribute('aria-busy', 'true');
        label.hidden = true;
        submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = false; });
        dialog.setAttribute('data-overlay-static', '');

        let failure;
        try {
            const result = await request(route, 'POST', payload);
            retry = null;
            dialog.close();
            showToast('success', result.message);
            void refresh();
        } catch (error) {
            failure = error;
            retry = !error.status || error.status >= 500 ? payload : null;
        } finally {
            saving = false;
            fields.disabled = Boolean(retry);
            submit.removeAttribute('aria-busy');
            label.hidden = false;
            submit.querySelectorAll('[data-loading]').forEach((element) => { element.hidden = true; });
            dialog.removeAttribute('data-overlay-static');
            updateButton();
        }

        if (!failure) return;
        if (retry) {
            setFeedback('Hasil penyimpanan belum diketahui. Gunakan Coba Simpan Lagi untuk memeriksa permintaan yang sama.');
            submit.focus();
            return;
        }
        setFeedback(messageFor(failure));
        reconfirm = failure.status === 409 && Boolean(failure.fields?.estimasi);
        if (reconfirm || failure.fields?.jumlah) scheduleEstimate();
        if (reconfirm || (checkingRetry && failure.status === 422)) void loadKey();
        showErrors(failure.fields, true);
    });
}

import { showToast } from './app.js';
import { messageFor, request, setupListing } from './master-data.js';
import { discountInput, rupiah } from './transaction-money.js';
import { openLinkedDialog } from './overlays.js';

const path = '/pengeluaran';
const refreshListing = setupListing('expense-results');
const dialog = document.getElementById('expense-dialog');
const title = document.getElementById('expense-dialog-title');
const form = document.getElementById('expense-form');
const save = dialog.querySelector('button[type="submit"]');
const cancelButtons = dialog.querySelectorAll('[data-close-dialog]');
const loading = dialog.querySelector('[data-expense-loading]');
const error = dialog.querySelector('[data-expense-error]');
let context;

function feedback(message = '') {
    error.textContent = message;
    error.hidden = !message;
}

function fieldError(field, message = '') {
    const label = document.getElementById(field.id + '-error');
    label.textContent = message;
    label.hidden = !message;
    if (message) {
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', label.id);
    } else {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    }
}

function setSaving(saving) {
    save.disabled = saving;
    form.querySelector('fieldset').disabled = saving;
    dialog.toggleAttribute('data-overlay-static', saving);
    save.toggleAttribute('aria-busy', saving);
    save.querySelectorAll('[data-loading]').forEach((item) => { item.hidden = !saving; });
    save.querySelector('[data-button-label]').hidden = saving;
    cancelButtons.forEach((button) => { button.disabled = saving; });
}

document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-expense-form]');
    if (!trigger) return;
    context?.controller.abort();
    const id = trigger.dataset.expenseForm;
    const state = { id, controller: new AbortController() };
    context = state;
    title.textContent = id ? 'Edit Pengeluaran' : 'Tambah Pengeluaran';
    feedback();
    form.reset();
    form.querySelectorAll('[aria-invalid]').forEach((field) => fieldError(field));
    form.hidden = true;
    save.disabled = true;
    loading.hidden = false;
    const query = id ? '?id=' + encodeURIComponent(id) : '';
    try {
        const { record, request_key: key, today } = await request(path + '/formulir' + query, 'POST', {}, state.controller.signal);
        if (context !== state || !dialog.open) return;
        state.key = key;
        state.version = record?.version;
        form.elements.tanggal.value = record?.tanggal.slice(0, 10) ?? today;
        form.elements.tanggal.max = today;
        if (record) {
            form.elements.jumlah.value = rupiah(record.jumlah).slice(2);
            for (const name of ['nama_pengeluaran', 'kategori', 'metode', 'keterangan']) {
                form.elements[name].value = record[name] ?? '';
            }
        }
        form.hidden = false;
        save.disabled = false;
        if (document.activeElement.matches('[autofocus]')) form.elements.nama_pengeluaran.focus();
    } catch (failure) {
        if (context === state && failure.name !== 'AbortError') feedback(messageFor(failure));
    } finally {
        if (context === state) loading.hidden = true;
    }
});

openLinkedDialog(new Map([['#tambah', 'expense-dialog']]));

dialog.addEventListener('close', () => {
    if (dialog.open) return;
    context?.controller.abort();
    context = null;
});
dialog.addEventListener('cancel', (event) => {
    if (dialog.hasAttribute('data-overlay-static')) event.preventDefault();
});
form.addEventListener('input', (event) => {
    if (event.target.hasAttribute('aria-invalid')) fieldError(event.target);
});

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (save.disabled || !context?.key) return;
    const data = Object.fromEntries(new FormData(form));
    feedback();
    form.querySelectorAll('[aria-invalid]').forEach((field) => fieldError(field));
    data.jumlah = data.jumlah.trim() === '' ? null : discountInput('nominal', data.jumlah.trim());
    if (data.jumlah === null) {
        fieldError(form.elements.jumlah, 'Gunakan nominal seperti 125.000 atau 125.000,50.');
        form.elements.jumlah.focus();
        return;
    }
    const { id, key, version } = context;
    const url = id ? path + '/rekaman?id=' + encodeURIComponent(id) : path;
    data.request_key = key;
    if (id) data.version = version;
    setSaving(true);
    let reloadRequired = false;
    try {
        const result = await request(url, id ? 'PATCH' : 'POST', data);
        dialog.close();
        showToast('success', result.message);
        void refreshListing();
    } catch (failure) {
        reloadRequired = [404, 409].includes(failure.status);
        for (const [name, message] of Object.entries(failure.fields ?? {})) {
            const field = form.elements[name];
            if (field) fieldError(field, message);
        }
        feedback(messageFor(failure));
    } finally {
        setSaving(false);
        save.disabled = reloadRequired;
        if (dialog.open) {
            const focus = form.querySelector('[aria-invalid="true"]') ?? (reloadRequired ? cancelButtons[1] : save);
            focus.focus();
        }
    }
});

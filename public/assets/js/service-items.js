import { showToast } from './app.js';
import { messageFor, request, setupListing } from './master-data.js';

const path = '/jasa-servis';
const refreshListing = setupListing('service-item-results');
const form = document.getElementById('service-item-form');
const fieldset = form.querySelector('fieldset');
const confirmForm = document.getElementById('service-item-confirm-form');
const addButton = document.querySelector('.page-header [data-service-item-action="create"]');
const fieldNames = ['nama_jasa', 'harga'];
const copy = {
    create: ['Tambah Jasa Servis', 'Simpan'],
    edit: ['Edit Jasa Servis', 'Simpan Perubahan'],
    detail: ['Detail Jasa Servis'],
    deactivate: ['Nonaktifkan jasa servis?', 'Nonaktifkan', 'Jasa servis ini akan berstatus Nonaktif. Riwayat transaksi tetap tersimpan.'],
    activate: ['Aktifkan kembali jasa servis?', 'Aktifkan', 'Jasa servis ini akan berstatus Aktif.'],
    delete: ['Hapus permanen jasa servis?', 'Hapus Permanen', 'Penghapusan ini tidak dapat dibatalkan.'],
};
let current;

function feedback(dialog, message = '') {
    const alert = dialog.querySelector('[data-service-item-error]');
    alert.textContent = message;
    alert.hidden = !message;
}

function fieldError(name, message = '') {
    const input = form.elements[name];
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

function renderFieldErrors(errors) {
    fieldNames.forEach((name) => fieldError(name, errors[name]));
    const first = fieldNames.find((name) => errors[name]);
    if (first) form.elements[first].focus();
}

async function loadRecord(context, message) {
    const { dialog, action, id, submit, loading, spinner } = context;
    try {
        const item = await request(`${path}/rekaman?id=${id}`, 'GET', undefined, loading.signal);
        if (current !== context || !dialog.open) return;
        context.version = item.version;
        if (action === 'detail') {
            dialog.querySelector('[data-service-item-detail]').innerHTML = item.html;
        } else if (action === 'edit') {
            form.elements.nama_jasa.value = item.nama_jasa;
            form.elements.harga.value = item.harga.replace(/\.00$/, '').replace('.', ',');
            fieldset.disabled = false;
            form.hidden = false;
            if (document.activeElement.matches('[autofocus]')) form.elements.nama_jasa.focus();
        } else {
            if (action === 'delete' && !item.can_delete) {
                context.refresh = true;
                feedback(dialog, item.delete_reason);
                return;
            }
            if (action !== 'delete' && Boolean(Number(item.is_active)) === (action === 'activate')) {
                context.refresh = true;
                feedback(dialog, 'Status jasa servis telah berubah. Tutup dialog untuk memperbarui daftar.');
                return;
            }
            dialog.querySelector('[data-confirm-message]').textContent = `${item.nama_jasa}. ${message}`;
        }
        context.ready = true;
        if (submit) submit.disabled = false;
    } catch (error) {
        if (error.name === 'AbortError' || current !== context) return;
        context.refresh = error.status === 404;
        feedback(dialog, messageFor(error));
    } finally {
        if (current === context) spinner.hidden = true;
    }
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-service-item-action]');
    if (!trigger) return;
    const { serviceItemAction: action, serviceItemId: id, openDialog } = trigger.dataset;
    const dialog = document.getElementById(openDialog);
    const submit = dialog.querySelector('button[type="submit"]');
    const spinner = dialog.querySelector('[data-service-item-loading]');
    const [title, label, message] = copy[action];
    const creating = action === 'create';
    const context = { dialog, action, id, submit, spinner, loading: new AbortController(), ready: creating };
    current = context;
    dialog.querySelector('h2').textContent = title;
    spinner.hidden = creating;
    feedback(dialog);
    if (submit) {
        const danger = action === 'delete' || action === 'deactivate';
        submit.disabled = !creating;
        submit.querySelector('[data-button-label]').textContent = label;
        submit.classList.toggle('button--danger', danger);
        submit.classList.toggle('button--primary', !danger);
    }
    if (dialog.contains(form)) {
        form.reset();
        renderFieldErrors({});
        fieldset.disabled = !creating;
        form.hidden = !creating;
    }
    dialog.querySelector('[data-service-item-detail], [data-confirm-message]')?.replaceChildren();
    if (creating) {
        context.key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        form.elements.nama_jasa.focus();
    } else {
        void loadRecord(context, message);
    }
});

for (const dialog of document.querySelectorAll('#service-item-form-dialog, #service-item-detail-dialog, #service-item-confirmation')) {
    dialog.addEventListener('cancel', (event) => {
        if (dialog.hasAttribute('data-overlay-static')) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (current?.dialog !== dialog || dialog.open) return;
        current.loading.abort();
        if (current.refresh) {
            addButton.focus();
            void refreshListing();
        }
        current = null;
    });
}

function setSaving(context, saving) {
    const { dialog, submit } = context;
    context.saving = saving;
    dialog.toggleAttribute('data-overlay-static', saving);
    dialog.querySelectorAll('[data-close-dialog]').forEach((button) => { button.disabled = saving; });
    if (dialog.contains(form)) fieldset.disabled = saving;
    submit.disabled = saving || !context.ready;
    submit.setAttribute('aria-busy', String(saving));
    submit.querySelector('[data-button-label]').hidden = saving;
    submit.querySelectorAll('[data-loading]').forEach((part) => { part.hidden = !saving; });
}

async function save(context, url, method, data) {
    setSaving(context, true);
    feedback(context.dialog);
    let result;
    try {
        result = await request(url, method, data);
    } catch (error) {
        if (error.status === 404 || error.status === 409) {
            context.ready = false;
            context.refresh = true;
        }
        setSaving(context, false);
        if (error.fields) renderFieldErrors(error.fields);
        feedback(context.dialog, messageFor(error));
        return;
    }
    context.ready = false;
    setSaving(context, false);
    context.dialog.close();
    addButton.focus();
    showToast('success', result.message);
    void refreshListing();
}

form.addEventListener('input', (event) => {
    if (fieldNames.includes(event.target.name)) fieldError(event.target.name);
});

form.addEventListener('submit', (event) => {
    event.preventDefault();
    const context = current;
    if (!context?.ready || context.saving) return;
    const data = Object.fromEntries(new FormData(form));
    data.harga = data.harga.replace(',', '.');
    if (context.action === 'create') {
        void save(context, path, 'POST', { ...data, request_key: context.key });
    } else {
        void save(context, `${path}/rekaman?id=${context.id}`, 'PATCH', { ...data, version: context.version });
    }
});

confirmForm.addEventListener('submit', (event) => {
    event.preventDefault();
    const context = current;
    if (!context?.ready || context.saving) return;
    const { action, id, version } = context;
    if (action === 'delete') {
        void save(context, `${path}/rekaman?id=${id}`, 'DELETE', { version, confirmed: true });
    } else {
        void save(context, `${path}/status?id=${id}`, 'PATCH', { version, active: action === 'activate' });
    }
});

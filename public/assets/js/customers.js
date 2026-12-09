import { showToast } from './app.js';

const csrf = document.querySelector('meta[name="csrf-token"]').content;
const results = document.getElementById('customer-results');
const listError = document.getElementById('customer-refresh-error');
const listStatus = document.getElementById('customer-results-status');
const form = document.getElementById('customer-form');
const fieldset = form.querySelector('fieldset');
const confirmForm = document.getElementById('customer-confirm-form');
const fields = ['nama_pelanggan', 'no_whatsapp', 'alamat'];
const addButton = document.querySelector('.page-header [data-customer-action="create"]');
const text = {
    create: ['Tambah Pelanggan', 'Simpan'],
    edit: ['Edit Pelanggan', 'Simpan Perubahan'],
    detail: ['Detail Pelanggan'],
    deactivate: ['Nonaktifkan pelanggan?', 'Nonaktifkan', 'Pelanggan ini tidak dapat dipilih untuk transaksi baru. Kendaraan dan riwayatnya tetap tersimpan.'],
    activate: ['Aktifkan kembali pelanggan?', 'Aktifkan', 'Pelanggan ini dapat dipilih kembali untuk transaksi baru.'],
    delete: ['Hapus permanen pelanggan?', 'Hapus Permanen', 'Penghapusan ini tidak dapat dibatalkan.'],
};

let currentDialog;
let listRequest;
let applied = readFilters();

function oneLine(value) {
    return value.replace(/[\p{Z}\t\r\n]+/gu, ' ').replace(/^ +| +$/g, '');
}

function readFilters() {
    const filters = results.querySelector('#customer-filters');
    return {
        q: filters.elements.q.value,
        status: filters.elements.status.value,
        page: results.querySelector('[data-page-current]').textContent,
    };
}

async function request(url, method = 'GET', data, signal) {
    const headers = { Accept: 'application/json' };
    if (data !== undefined) {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-Token'] = csrf;
    }
    const response = await fetch(url, { method, headers, body: JSON.stringify(data), signal });
    const isJson = response.headers.get('content-type')?.startsWith('application/json');
    const body = isJson ? await response.json() : null;
    if (!response.ok || body === null) {
        const message = response.status === 401
            ? 'Sesi berakhir. Muat ulang halaman untuk masuk kembali.'
            : body?.message ?? 'Terjadi kesalahan saat menghubungi server. Coba lagi.';
        throw Object.assign(new Error(message), { status: response.status, fields: body?.errors });
    }
    return body;
}

function messageFor(error) {
    return error.status ? error.message : 'Koneksi ke server terputus. Coba lagi.';
}

async function updateResults(filters, focus) {
    listRequest?.abort();
    const controller = new AbortController();
    listRequest = controller;
    results.inert = true;
    results.setAttribute('aria-busy', 'true');
    listStatus.textContent = 'Memuat daftar pelanggan.';
    listError.hidden = true;
    try {
        const data = await request('/pelanggan/cari', 'POST', filters, controller.signal);
        results.innerHTML = data.html;
        applied = readFilters();
        listStatus.textContent = results.querySelector('[data-page-summary]').textContent;
    } catch (error) {
        if (error.name === 'AbortError') return;
        listStatus.textContent = '';
        listError.hidden = false;
    } finally {
        if (listRequest === controller) {
            listRequest = null;
            results.inert = false;
            results.removeAttribute('aria-busy');
            if (focus === 'filters') {
                results.querySelector('#customer-search').focus();
            } else if (focus === 'page') {
                const pager = results.querySelector('[data-page-summary]');
                pager.tabIndex = -1;
                pager.focus();
            }
        }
    }
}

results.addEventListener('submit', (event) => {
    if (event.target.id !== 'customer-filters') return;
    event.preventDefault();
    const page = event.submitter?.name === 'page' ? event.submitter.value : null;
    const data = page ? { ...applied, page } : {
        q: event.target.elements.q.value, status: event.target.elements.status.value, page: '1',
    };
    void updateResults(data, page ? 'page' : 'filters');
});

document.querySelector('[data-customer-reload]').addEventListener('click', () => window.location.assign('/pelanggan'));

function feedback(context, message = '') {
    const alert = context.dialog.querySelector('[data-customer-error]');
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
    for (const name of fields) fieldError(name, errors[name]);
    const firstInvalid = fields.find((name) => errors[name]);
    if (firstInvalid) form.elements[firstInvalid].focus();
}

function validate(data) {
    const errors = {};
    const name = oneLine(data.nama_pelanggan);
    const phone = oneLine(data.no_whatsapp);
    const digits = phone.replace(/[+ ().-]/g, '').replace(/^0/, '62');
    if (!name) {
        errors.nama_pelanggan = 'Masukkan nama pelanggan.';
    } else if (!/^[^\p{Cc}]{1,100}$/u.test(name)) {
        errors.nama_pelanggan = 'Gunakan maksimal 100 karakter tanpa karakter kontrol.';
    }
    if (!phone) {
        errors.no_whatsapp = 'Masukkan nomor WhatsApp.';
    } else if (!/^(?:\+(?=62))?[0-9 ().-]+$/.test(phone) || !/^628[1-9][0-9]{7,10}$/.test(digits)) {
        errors.no_whatsapp = 'Masukkan nomor seluler Indonesia yang valid dengan awalan 08, 62, atau +62.';
    }
    const address = data.alamat.replace(/\r\n?/g, '\n').replace(/^[ \n\t]+|[ \n\t]+$/g, '');
    if (new TextEncoder().encode(address).length > 65535 || /(?![\n\t])\p{Cc}/u.test(address)) {
        errors.alamat = 'Alamat memuat karakter yang tidak valid atau terlalu panjang.';
    }
    return errors;
}

function prepareDialog(trigger) {
    const { customerAction: action, customerId: id, openDialog } = trigger.dataset;
    const dialog = document.getElementById(openDialog);
    const submit = dialog.querySelector('button[type="submit"]');
    const [title, label, message] = text[action];
    const context = { action, id, dialog, submit, ready: false, loading: new AbortController() };
    currentDialog = context;
    dialog.querySelector('h2').textContent = title;
    feedback(context);
    const load = dialog.querySelector('[data-customer-loading]');
    load.hidden = action === 'create';
    if (submit) {
        submit.querySelector('[data-button-label]').textContent = label;
        submit.disabled = action !== 'create';
        submit.classList.toggle('button--danger', ['deactivate', 'delete'].includes(action));
        submit.classList.toggle('button--primary', !['deactivate', 'delete'].includes(action));
    }
    if (dialog.contains(form)) {
        form.reset();
        for (const name of fields) fieldError(name);
        fieldset.disabled = action === 'edit';
        form.hidden = action === 'edit';
    }
    const detail = dialog.querySelector('[data-customer-detail]');
    if (detail) detail.replaceChildren();
    const description = dialog.querySelector('[data-confirm-message]');
    if (description) description.textContent = '';
    if (action === 'create') {
        context.key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        context.ready = true;
        form.elements.nama_pelanggan.focus();
        return;
    }
    void loadCustomer(context, load, detail, description, message);
}

async function loadCustomer(context, load, detail, description, message) {
    try {
        const customer = await request('/pelanggan/rekaman?id=' + context.id, 'GET', undefined, context.loading.signal);
        if (currentDialog !== context || !context.dialog.open) return;
        context.version = customer.version;
        if (detail) {
            detail.innerHTML = customer.html;
        } else if (context.action === 'edit') {
            for (const name of fields) form.elements[name].value = customer[name] ?? '';
            form.hidden = false;
            fieldset.disabled = false;
            if (document.activeElement.matches('[autofocus]')) form.elements.nama_pelanggan.focus();
        } else {
            if (context.action === 'delete' && !customer.can_delete) {
                context.refresh = true;
                feedback(context, customer.delete_reason);
                return;
            }
            if (context.action !== 'delete' && Boolean(Number(customer.is_active)) === (context.action === 'activate')) {
                context.refresh = true;
                feedback(context, 'Status pelanggan telah berubah. Tutup dialog untuk memperbarui daftar.');
                return;
            }
            description.textContent = customer.nama_pelanggan + '. ' + message;
        }
        context.ready = true;
        if (context.submit) context.submit.disabled = false;
    } catch (error) {
        if (error.name === 'AbortError' || currentDialog !== context) return;
        context.refresh = error.status === 404;
        feedback(context, messageFor(error));
    } finally {
        if (currentDialog === context) load.hidden = true;
    }
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-customer-action]');
    if (trigger) prepareDialog(trigger);
});

for (const id of ['customer-form-dialog', 'customer-detail-dialog', 'customer-confirmation']) {
    const dialog = document.getElementById(id);
    dialog.addEventListener('cancel', (event) => {
        if (dialog.hasAttribute('data-overlay-static')) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (currentDialog?.dialog !== dialog || dialog.open) return;
        currentDialog.loading.abort();
        if (currentDialog.refresh) {
            addButton.focus();
            void updateResults(applied);
        }
        currentDialog = null;
    });
}

function setSaving(context, saving) {
    context.saving = saving;
    context.dialog.toggleAttribute('data-overlay-static', saving);
    context.dialog.querySelectorAll('[data-close-dialog]').forEach((button) => { button.disabled = saving; });
    if (context.dialog.contains(form)) fieldset.disabled = saving;
    context.submit.disabled = saving || !context.ready;
    context.submit.setAttribute('aria-busy', String(saving));
    context.submit.querySelector('[data-button-label]').hidden = saving;
    context.submit.querySelectorAll('[data-loading]').forEach((part) => { part.hidden = !saving; });
}

async function save(context, url, method, data) {
    setSaving(context, true);
    feedback(context);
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
        feedback(context, messageFor(error));
        return;
    }
    context.ready = false;
    setSaving(context, false);
    context.dialog.close();
    addButton.focus();
    showToast('success', result.message);
    void updateResults(applied);
}

form.addEventListener('input', (event) => {
    if (fields.includes(event.target.name)) fieldError(event.target.name);
});

form.addEventListener('submit', (event) => {
    event.preventDefault();
    const context = currentDialog;
    if (!context?.ready || context.saving) return;
    const data = Object.fromEntries(new FormData(form));
    const errors = validate(data);
    renderFieldErrors(errors);
    if (Object.keys(errors).length) return;
    if (context.action === 'create') {
        void save(context, '/pelanggan', 'POST', { ...data, request_key: context.key });
    } else {
        void save(context, '/pelanggan/rekaman?id=' + context.id, 'PATCH', { ...data, version: context.version });
    }
});

confirmForm.addEventListener('submit', (event) => {
    event.preventDefault();
    const context = currentDialog;
    if (!context?.ready || context.saving) return;
    const { action, id, version } = context;
    if (action === 'delete') {
        void save(context, '/pelanggan/rekaman?id=' + id, 'DELETE', { version, confirmed: true });
    } else {
        void save(context, '/pelanggan/status?id=' + id, 'PATCH', { version, active: action === 'activate' });
    }
});

import { showToast } from './app.js';
import { messageFor, request, setupListing } from './master-data.js';

const path = '/suku-cadang';
const refreshListing = setupListing('sparepart', path, 'Memuat daftar suku cadang.', ['q', 'kategori', 'stok', 'status']);
const form = document.getElementById('sparepart-form');
const fieldset = form.querySelector('fieldset');
const confirmForm = document.getElementById('sparepart-confirm-form');
const addButton = document.querySelector('.page-header [data-sparepart-action="create"]');
const identity = {
    kode_sparepart: [50, 'kode suku cadang'],
    nama_sparepart: [100, 'nama suku cadang'],
    kategori: [50, 'kategori'],
    satuan: [20, 'satuan'],
};
const fieldNames = [...Object.keys(identity), 'harga_jual'];
const copy = {
    create: ['Tambah Suku Cadang', 'Simpan'],
    edit: ['Edit Suku Cadang', 'Simpan Perubahan'],
    detail: ['Detail Suku Cadang'],
    deactivate: ['Nonaktifkan suku cadang?', 'Nonaktifkan', 'Suku cadang ini tidak dapat dipilih untuk transaksi baru. Stok dan riwayat tetap tersimpan.'],
    activate: ['Aktifkan kembali suku cadang?', 'Aktifkan', 'Suku cadang ini dapat dipilih kembali untuk transaksi baru.'],
    delete: ['Hapus permanen suku cadang?', 'Hapus Permanen', 'Penghapusan ini tidak dapat dibatalkan.'],
};
let current;

function feedback(dialog, message = '') {
    const alert = dialog.querySelector('[data-sparepart-error]');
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

function validate(data) {
    const errors = {};
    for (const [name, [limit, label]] of Object.entries(identity)) {
        const value = name === 'kode_sparepart' ? data[name].trim().toUpperCase() : data[name].trim();
        if (!value && name !== 'kategori') {
            errors[name] = `Masukkan ${label}.`;
        } else if ([...value].length > limit || /\p{Cc}/u.test(value)) {
            errors[name] = `Gunakan maksimal ${limit} karakter untuk ${label} tanpa karakter kontrol.`;
        }
    }
    if ('harga_jual' in data && !/^0*[0-9]{1,13}$/.test(data.harga_jual)) {
        errors.harga_jual = 'Masukkan harga jual awal dalam rupiah utuh antara Rp0 dan Rp9.999.999.999.999.';
    }
    return errors;
}

async function loadRecord(context, message) {
    const { dialog, action, id, submit, loading, spinner } = context;
    try {
        const part = await request(`${path}/rekaman?id=${id}`, 'GET', undefined, loading.signal);
        if (current !== context || !dialog.open) return;
        context.version = part.version;
        if (action === 'detail') {
            dialog.querySelector('[data-sparepart-detail]').innerHTML = part.html;
        } else if (action === 'edit') {
            for (const name of Object.keys(identity)) form.elements[name].value = part[name] ?? '';
            fieldset.disabled = false;
            form.hidden = false;
            if (document.activeElement.matches('[autofocus]')) form.elements.kode_sparepart.focus();
        } else {
            if (action === 'delete' && !part.can_delete) {
                context.refresh = true;
                feedback(dialog, part.delete_reason);
                return;
            }
            if (action !== 'delete' && Boolean(Number(part.is_active)) === (action === 'activate')) {
                context.refresh = true;
                feedback(dialog, 'Status suku cadang telah berubah. Tutup dialog untuk memperbarui daftar.');
                return;
            }
            dialog.querySelector('[data-confirm-message]').textContent = `${part.nama_sparepart}. ${message}`;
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
    const trigger = event.target.closest('[data-sparepart-action]');
    if (!trigger) return;
    const { sparepartAction: action, sparepartId: id, openDialog } = trigger.dataset;
    const dialog = document.getElementById(openDialog);
    const submit = dialog.querySelector('button[type="submit"]');
    const spinner = dialog.querySelector('[data-sparepart-loading]');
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
        form.querySelector('[data-sparepart-initial]').hidden = !creating;
        form.querySelector('[data-sparepart-edit-note]').hidden = creating;
        form.elements.harga_jual.disabled = !creating;
        fieldset.disabled = !creating;
        form.hidden = !creating;
    }
    dialog.querySelector('[data-sparepart-detail], [data-confirm-message]')?.replaceChildren();
    if (creating) {
        context.key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        form.elements.kode_sparepart.focus();
    } else {
        void loadRecord(context, message);
    }
});

for (const dialog of document.querySelectorAll('#sparepart-form-dialog, #sparepart-detail-dialog, #sparepart-confirmation')) {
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
    const errors = validate(data);
    renderFieldErrors(errors);
    if (Object.keys(errors).length) return;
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

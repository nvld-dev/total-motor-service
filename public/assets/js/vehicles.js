import { showToast } from './app.js';
import { setupCustomerSelector } from './customer-selector.js';
import { messageFor, request, setupListing } from './master-data.js';

const refreshListing = setupListing('vehicle', '/kendaraan', 'Memuat daftar kendaraan.');
const addButton = document.querySelector('.page-header [data-vehicle-action="create"]');
const fields = ['no_polisi', 'merek', 'model', 'tahun'];
const plateInput = document.getElementById('vehicle-no_polisi');
plateInput.addEventListener('change', () => {
    const value = plateInput.value.replace(/[\p{Z}\u0009-\u000d\u0085]+/gu, ' ').replace(/^ | $/g, '').toUpperCase();
    const common = /^(?!C[CD] ?[0-9])([A-Z]{1,2}) ?([0-9]{1,4})(?: ?([A-Z]{1,3}))?$/.exec(value);
    plateInput.value = common ? common.slice(1).filter(Boolean).join(' ') : value;
});
const actions = {
    create: { title: 'Tambah Kendaraan', label: 'Simpan', route: '/kendaraan', method: 'POST' },
    edit: { title: 'Edit Kendaraan', label: 'Simpan Perubahan', route: '/kendaraan/rekaman', method: 'PATCH' },
    detail: { title: 'Detail Kendaraan' },
    transfer: { title: 'Pindah Pemilik Kendaraan', label: 'Konfirmasi Pindah Pemilik', route: '/kendaraan/pindah-pemilik', method: 'PATCH' },
    deactivate: {
        title: 'Nonaktifkan kendaraan?', label: 'Nonaktifkan', route: '/kendaraan/status', method: 'PATCH', danger: true,
        message: 'Kendaraan ini tidak dapat dipilih untuk transaksi baru. Riwayat dan status jadwal tetap tersimpan.',
    },
    activate: {
        title: 'Aktifkan kembali kendaraan?', label: 'Aktifkan', route: '/kendaraan/status', method: 'PATCH',
        message: 'Kendaraan dapat dipilih untuk transaksi baru jika pemiliknya aktif. Jadwal yang sebelumnya dinonaktifkan tetap nonaktif.',
    },
    delete: {
        title: 'Hapus permanen kendaraan?', label: 'Hapus Permanen', route: '/kendaraan/rekaman', method: 'DELETE',
        danger: true, message: 'Penghapusan ini tidak dapat dibatalkan.',
    },
};
let current;

function feedback(context, message = '') {
    const alert = context.dialog.querySelector('[data-vehicle-error]');
    alert.textContent = message;
    alert.hidden = !message;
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

function ready(context, focus) {
    context.ready = true;
    if (context.form) context.form.hidden = false;
    if (context.submit) context.submit.disabled = false;
    if (document.activeElement.matches('[autofocus]')) focus?.focus();
}

function loadForm(context, vehicle) {
    const { action, form, selector } = context;
    if (action === 'edit') {
        for (const name of fields) form.elements[name].value = vehicle[name] ?? '';
        if (!Number(vehicle.tahun)) form.elements.tahun.value = '';
        form.querySelector('[data-owner-name]').textContent = vehicle.owner_name;
        ready(context, form.elements.no_polisi);
    } else if (action === 'transfer') {
        selector.reset(vehicle.id_pelanggan);
        form.querySelector('[data-vehicle-plate]').textContent = vehicle.no_polisi;
        form.querySelector('[data-vehicle-name]').textContent = vehicle.merek + ' ' + vehicle.model;
        form.querySelector('[data-owner-name]').textContent = vehicle.owner_name;
        ready(context, selector.input);
    }
}

async function loadVehicle(context, loading) {
    const { action, dialog, id } = context;
    try {
        const vehicle = await request('/kendaraan/rekaman?id=' + id, 'GET', undefined, context.controller.signal);
        if (current !== context || !dialog.open) return;
        context.version = vehicle.version;
        if (action === 'detail') {
            dialog.querySelector('[data-vehicle-detail]').innerHTML = vehicle.html;
        } else if (action === 'edit' || action === 'transfer') {
            loadForm(context, vehicle);
        } else if (action === 'delete' && !vehicle.can_delete) {
            context.refresh = true;
            feedback(context, vehicle.delete_reason);
        } else if (action !== 'delete' && Boolean(Number(vehicle.is_active)) === (action === 'activate')) {
            context.refresh = true;
            feedback(context, 'Status kendaraan telah berubah. Tutup dialog untuk memperbarui daftar.');
        } else {
            dialog.querySelector('[data-confirm-message]').textContent = vehicle.no_polisi + '. ' + actions[action].message;
            ready(context);
        }
    } catch (error) {
        if (current !== context || error.name === 'AbortError') return;
        context.refresh = error.status === 404;
        feedback(context, messageFor(error));
    } finally {
        if (current === context) loading.hidden = true;
    }
}

const dialogs = ['vehicle-form-dialog', 'vehicle-detail-dialog', 'vehicle-transfer-dialog', 'vehicle-confirmation'].map(
    (id) => document.getElementById(id),
);
const selectors = new Map();
for (const dialog of dialogs) {
    const root = dialog.querySelector('[data-customer-selector]');
    if (root) selectors.set(dialog, setupCustomerSelector(root));
    dialog.addEventListener('cancel', (event) => {
        if (dialog.hasAttribute('data-overlay-static')) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (current?.dialog !== dialog || dialog.open) return;
        current.controller.abort();
        current.selector?.stop();
        if (current.refresh) {
            addButton.focus();
            void refreshListing();
        }
        current = null;
    });
}

document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-vehicle-action]');
    if (!trigger) return;
    const { vehicleAction: action, vehicleId: id, openDialog } = trigger.dataset;
    const dialog = document.getElementById(openDialog);
    const form = dialog.querySelector('form');
    const submit = dialog.querySelector('button[type="submit"]');
    const selector = selectors.get(dialog);
    const config = actions[action];
    const context = { action, id, dialog, form, submit, selector, controller: new AbortController() };
    current = context;
    dialog.querySelector('h2').textContent = config.title;
    feedback(context);
    const loading = dialog.querySelector('[data-vehicle-loading]');
    loading.hidden = action === 'create';
    const detail = dialog.querySelector('[data-vehicle-detail]');
    if (detail) detail.replaceChildren();
    const description = dialog.querySelector('[data-confirm-message]');
    if (description) description.textContent = '';
    if (submit) {
        submit.disabled = true;
        submit.querySelector('[data-button-label]').textContent = config.label;
        submit.classList.toggle('button--danger', Boolean(config.danger));
        submit.classList.toggle('button--primary', !config.danger);
    }
    if (form) {
        form.reset();
        form.hidden = true;
        for (const name of fields) {
            if (form.elements[name]) fieldError(form.elements[name]);
        }
    }
    if (selector) {
        selector.reset();
        fieldError(selector.input);
    }
    if (dialog.id === 'vehicle-form-dialog') {
        const editing = action === 'edit';
        form.querySelector('[data-owner-selector-wrap]').hidden = editing;
        form.querySelector('[data-edit-owner]').hidden = !editing;
        form.elements.id_pelanggan.disabled = editing;
    }
    if (action === 'create') {
        context.key = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        ready(context, selector.input);
    } else {
        void loadVehicle(context, loading);
    }
});

function setSaving(context, saving) {
    const { dialog, form, submit, selector } = context;
    context.saving = saving;
    if (saving) selector?.stop();
    dialog.toggleAttribute('data-overlay-static', saving);
    dialog.querySelectorAll('[data-close-dialog]').forEach((button) => { button.disabled = saving; });
    const fieldset = form.querySelector('fieldset');
    if (fieldset) fieldset.disabled = saving;
    submit.disabled = saving || !context.ready;
    submit.setAttribute('aria-busy', String(saving));
    submit.querySelector('[data-button-label]').hidden = saving;
    submit.querySelectorAll('[data-loading]').forEach((part) => { part.hidden = !saving; });
}

function renderErrors(context, errors) {
    let first;
    for (const [name, message] of Object.entries(errors ?? {})) {
        const input = name === 'id_pelanggan' ? context.selector?.input : context.form.elements[name];
        if (!input) continue;
        fieldError(input, message);
        first ??= input;
    }
    first?.focus();
}

async function save(context, data) {
    const { action, id } = context;
    const config = actions[action];
    const url = id ? config.route + '?id=' + id : config.route;
    setSaving(context, true);
    feedback(context);
    let result;
    try {
        result = await request(url, config.method, data);
    } catch (error) {
        if (error.status === 404 || error.status === 409) {
            context.ready = false;
            context.refresh = true;
        }
        setSaving(context, false);
        feedback(context, messageFor(error));
        renderErrors(context, error.fields);
        return;
    }
    context.ready = false;
    setSaving(context, false);
    context.dialog.close();
    addButton.focus();
    showToast('success', result.message);
    void refreshListing();
}

for (const dialog of dialogs) {
    const form = dialog.querySelector('form');
    if (!form) continue;
    form.addEventListener('input', (event) => {
        const input = event.target;
        if (fields.includes(input.name) || input.matches('[role="combobox"]')) fieldError(input);
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        if (current?.form !== form || !current.ready || current.saving) return;
        const { action, key, version } = current;
        const data = Object.fromEntries(new FormData(form));
        const errors = {};
        if (['create', 'transfer'].includes(action) && !data.id_pelanggan) errors.id_pelanggan = 'Pilih pelanggan aktif sebagai pemilik.';
        for (const [name, label] of [['no_polisi', 'nomor polisi'], ['merek', 'merek kendaraan'], ['model', 'model kendaraan']]) {
            if (name in data && !data[name].trim()) errors[name] = 'Masukkan ' + label + '.';
        }
        if (form.elements.tahun?.validity.badInput) errors.tahun = 'Masukkan tahun dalam empat digit.';
        if (Object.keys(errors).length) {
            renderErrors(current, errors);
            return;
        }
        if (action === 'create') data.request_key = key;
        else data.version = version;
        if (action === 'delete') data.confirmed = true;
        if (action === 'activate' || action === 'deactivate') data.active = action === 'activate';
        void save(current, data);
    });
}

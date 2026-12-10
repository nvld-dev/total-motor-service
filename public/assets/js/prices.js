import { showToast } from './app.js';
import { messageFor, request, setupListing } from './master-data.js';

const path = '/pengelolaan-harga';
const refreshListing = setupListing('price-results');
const form = document.getElementById('price-form');
const editDialog = document.getElementById('price-edit-dialog');
const save = editDialog?.querySelector('button[type="submit"]');
const checkbox = form?.elements.confirmed_cost;
const warning = form?.querySelector('[data-price-warning]');
const amount = form?.elements.harga_jual;
const note = form?.elements.keterangan;
const formatter = new Intl.NumberFormat('id-ID');
const maxPrice = 9999999999999n;
let context;

function minorUnits(decimal) {
    return decimal === null ? null : BigInt(decimal.replace('.', ''));
}

function formatMoney(value) {
    if (value === null) return 'Belum tersedia';
    const absolute = value < 0n ? -value : value;
    const cents = absolute % 100n;
    return (value < 0n ? '−' : '') + 'Rp' + formatter.format(absolute / 100n)
        + (cents ? ',' + cents.toString().padStart(2, '0') : '');
}

function parsePrice(value) {
    const matched = /^(\d{1,13}|\d{1,3}(?:\.\d{3}){1,4})(?:[,.](\d{1,2}))?$/.exec(value.trim());
    if (!matched) return null;
    const whole = BigInt(matched[1].replaceAll('.', ''));
    const fraction = matched[2] ?? '';
    const rounded = whole + (fraction[0] >= '5' ? 1n : 0n);
    return rounded > maxPrice ? null : { input: whole + (fraction ? '.' + fraction : ''), rounded: rounded * 100n };
}

function feedback(dialog, message = '') {
    const alert = dialog.querySelector('[data-price-error]');
    alert.textContent = message;
    alert.hidden = !message;
}

function fieldError(field, message = '') {
    const error = document.getElementById(field.id + '-error');
    error.textContent = message;
    error.hidden = !message;
    if (message) {
        field.setAttribute('aria-invalid', 'true');
        field.setAttribute('aria-describedby', error.id);
    } else {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    }
}

function preview() {
    const old = minorUnits(context.record.harga_jual);
    const cost = minorUnits(context.record.biaya_tersedia);
    const next = parsePrice(amount.value)?.rounded;
    const values = {
        lama: formatMoney(old), baru: next === undefined ? '—' : formatMoney(next),
        perubahan: next === undefined ? '—' : formatMoney(next - old),
        estimasi: cost === null ? 'Belum tersedia' : next === undefined ? '—' : formatMoney(next - cost),
    };
    for (const [key, value] of Object.entries(values)) {
        form.querySelector(`[data-price-preview="${key}"]`).textContent = value;
    }
    const belowCost = next !== undefined && next !== old && cost !== null && next < cost;
    warning.hidden = !belowCost;
    checkbox.disabled = !belowCost;
    return belowCost;
}

function setSaving(saving) {
    save.disabled = saving;
    form.querySelector('fieldset').disabled = saving;
    editDialog.toggleAttribute('data-overlay-static', saving);
    if (saving) save.setAttribute('aria-busy', 'true');
    else save.removeAttribute('aria-busy');
    save.querySelectorAll('[data-loading]').forEach((item) => { item.hidden = !saving; });
    save.querySelector('[data-button-label]').hidden = saving;
    editDialog.querySelectorAll('[data-close-dialog]').forEach((item) => { item.disabled = saving; });
}

document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-price-action]');
    if (!trigger) return;
    const { priceAction, priceId, openDialog } = trigger.dataset;
    const dialog = document.getElementById(openDialog);
    const editing = priceAction === 'edit';
    const load = dialog.querySelector('[data-price-loading]');
    const content = dialog.querySelector('[data-price-record]');
    const state = { dialog, priceId, controller: new AbortController() };
    context = state;
    feedback(dialog);
    content.replaceChildren();
    load.hidden = false;
    if (editing) {
        form.reset();
        fieldError(amount);
        fieldError(note);
        form.hidden = true;
        save.disabled = true;
    }
    const endpoint = { edit: '/formulir', detail: '/rekaman', history: '/riwayat/rekaman' }[priceAction];
    try {
        const data = await request(path + endpoint + '?id=' + encodeURIComponent(priceId),
            editing ? 'POST' : 'GET', editing ? {} : undefined, state.controller.signal);
        if (context !== state || !dialog.open) return;
        content.innerHTML = data.html;
        if (editing) {
            state.record = data;
            form.hidden = false;
            save.disabled = false;
            preview();
            if (document.activeElement.matches('[autofocus]')) amount.focus();
        }
    } catch (error) {
        if (context === state && error.name !== 'AbortError') feedback(dialog, messageFor(error));
    } finally {
        if (context === state) load.hidden = true;
    }
});

for (const dialog of document.querySelectorAll('#price-detail-dialog, #price-edit-dialog')) {
    dialog.addEventListener('close', () => {
        if (context?.dialog !== dialog || dialog.open) return;
        context.controller.abort();
        context = null;
    });
}

editDialog?.addEventListener('cancel', (event) => {
    if (editDialog.hasAttribute('data-overlay-static')) event.preventDefault();
});

amount?.addEventListener('input', () => {
    fieldError(amount);
    checkbox.checked = false;
    feedback(editDialog);
    preview();
});

note?.addEventListener('input', () => fieldError(note));
checkbox?.addEventListener('change', () => feedback(editDialog));

form?.addEventListener('submit', async (event) => {
    event.preventDefault();
    if (save.disabled || !context?.record) return;
    const price = parsePrice(amount.value);
    const description = note.value.trim();
    const belowCost = preview();
    fieldError(amount, price ? '' : 'Masukkan harga jual yang valid hingga Rp9.999.999.999.999.');
    fieldError(note, [...description].length > 1000 ? 'Gunakan maksimal 1.000 karakter untuk keterangan.' : '');
    const invalid = form.querySelector('[aria-invalid="true"]');
    if (invalid) {
        invalid.focus();
        return;
    }
    if (belowCost && !checkbox.checked) {
        feedback(editDialog, 'Setujui harga jual di bawah harga beli terbaru untuk melanjutkan.');
        checkbox.focus();
        return;
    }
    const { version, request_key, biaya_tersedia } = context.record;
    const url = path + '/rekaman?id=' + encodeURIComponent(context.priceId);
    let reloadRequired = false;
    feedback(editDialog);
    setSaving(true);
    try {
        const result = await request(url, 'PATCH', {
            version, request_key, harga_jual: price.input, keterangan: description,
            confirmed_cost: belowCost ? biaya_tersedia : null,
        });
        editDialog.close();
        showToast(result.id === null ? 'info' : 'success', result.message);
        void refreshListing();
    } catch (error) {
        reloadRequired = error.status === 409 || Boolean(error.fields?.confirmed_cost);
        if (error.fields?.harga_jual) fieldError(amount, error.fields.harga_jual);
        if (error.fields?.keterangan) fieldError(note, error.fields.keterangan);
        feedback(editDialog, error.fields?.confirmed_cost
            ? error.fields.confirmed_cost + ' Tutup dan buka kembali formulir.' : messageFor(error));
    } finally {
        setSaving(false);
        save.disabled = reloadRequired;
        if (editDialog.open) (form.querySelector('[aria-invalid="true"]') ?? (reloadRequired
            ? editDialog.querySelector('[data-close-dialog]') : save)).focus();
    }
});

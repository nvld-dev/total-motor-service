import './app.js';
import { messageFor, request } from './master-data.js';
import { openDialog } from './overlays.js';

const api = '/api/pengingat-servis';
const listing = document.getElementById('reminder-results');
const form = document.getElementById('reminder-filters');
const search = form.elements.q;
const classification = form.elements.klasifikasi;
const content = listing.querySelector('[data-list-content]');
const initialLoading = listing.querySelector('[data-reminder-loading]');
const error = listing.querySelector('[data-list-error]');
const status = listing.querySelector('[data-list-status]');
const kpis = listing.querySelectorAll('[data-kpi-key]');
const table = content.querySelector('.table-wrap');
const cards = content.querySelector('.record-cards');
const empty = content.querySelector('[data-reminder-empty]');
const pageNumber = content.querySelector('[data-page-current]');
const pageSummary = content.querySelector('[data-page-summary]');
const pageButtons = content.querySelectorAll('[data-page-step]');
const dialog = document.getElementById('reminder-dialog');
const dialogTitle = document.getElementById('reminder-dialog-title');
const dialogContent = dialog.querySelector('[data-reminder-dialog-content]');
const number = new Intl.NumberFormat('id-ID');

let page = 1;
let requestedPage = 1;
let pendingList;
let searchTimer;
let pendingDialog;
let scheduleId;
let dialogMode;
let refreshOnClose = false;

function template(name) {
    return document.getElementById('reminder-' + name).content.cloneNode(true);
}

function date(value, includeTime = false) {
    if (!value) return '—';
    const display = value.slice(0, 10).split('-').reverse().join('/');
    return includeTime ? display + ' ' + value.slice(11, 16) + ' WIB' : display;
}

function vehicle(record) {
    return [record.merek, record.model].filter(Boolean).join(' ');
}

function fillFields(fragment, fields) {
    for (const field of fragment.querySelectorAll('[data-field]')) {
        const value = fields[field.dataset.field];
        field.replaceChildren(value || '—');
    }
}

function badge(value) {
    return value ? template('badge-' + value) : 'Tidak memenuhi syarat';
}

function renderRows(container, shape, rows, offset) {
    const records = document.createDocumentFragment();
    rows.forEach((row, index) => {
        const fragment = template(shape);
        fillFields(fragment, {
            number: number.format(offset + index + 1),
            customer: row.nama_pemilik_sekarang,
            vehicle: vehicle(row),
            plate: row.no_polisi,
            last: date(row.tanggal_servis_terakhir),
            next: date(row.tanggal_servis_berikutnya),
            classification: badge(row.klasifikasi),
            confirmation: date(row.riwayat.terakhir?.tanggal_kirim, true),
        });
        const record = fragment.firstElementChild;
        record.dataset.scheduleId = row.id_jadwal;
        const title = record.querySelector('h3');
        if (title) title.textContent = row.nama_pemilik_sekarang;
        records.append(fragment);
    });
    container.replaceChildren(records);
}

function renderList(result) {
    for (const kpi of kpis) {
        const value = number.format(result.summary[kpi.dataset.kpiKey]);
        const reading = kpi.querySelector('.kpi-reading');
        reading.style.setProperty('--kpi-value-length', value.length);
        reading.querySelector('.kpi-value').textContent = value;
    }
    const hasRows = result.rows.length > 0;
    const globalCount = Object.values(result.summary).reduce((total, value) => total + value, 0);
    table.hidden = cards.hidden = !hasRows;
    empty.hidden = hasRows;
    empty.replaceChildren(...(hasRows ? [] : [template(globalCount ? 'empty-filter' : 'empty-global')]));
    renderRows(table.querySelector('tbody'), 'table-row', result.rows, result.offset);
    renderRows(cards, 'card', result.rows, result.offset);
    requestedPage = page = result.page;
    pageNumber.textContent = number.format(page);
    pageNumber.setAttribute('aria-label', 'Halaman ' + page + ' dari ' + result.lastPage);
    for (const button of pageButtons) {
        const target = page + Number(button.dataset.pageStep);
        button.disabled = target < 1 || target > result.lastPage;
    }
    pageSummary.textContent = hasRows
        ? number.format(result.offset + 1) + '–' + number.format(result.offset + result.rows.length) + ' dari ' + number.format(result.count) + ' jadwal'
        : '0 jadwal';
    status.textContent = hasRows ? pageSummary.textContent : empty.querySelector('h3').textContent;
    content.hidden = false;
}

function setLoading(loading) {
    form.toggleAttribute('data-loading', loading);
    content.inert = loading;
    content.setAttribute('aria-busy', String(loading));
    initialLoading.hidden = !loading || !content.hidden;
    if (loading) {
        error.hidden = true;
        status.textContent = content.hidden ? '' : 'Memuat hasil.';
    }
}

function cancelList() {
    clearTimeout(searchTimer);
    pendingList?.abort();
    pendingList = null;
}

async function loadList(pageTarget = 1, focusResults = false) {
    cancelList();
    requestedPage = pageTarget;
    const controller = new AbortController();
    pendingList = controller;
    const q = search.value.trim();
    const filters = { klasifikasi: classification.value, page: pageTarget };
    setLoading(true);
    try {
        const result = q
            ? await request(form.action, 'POST', { q, ...filters }, controller.signal)
            : await request(api + '?' + new URLSearchParams(filters), 'GET', undefined, controller.signal);
        if (controller !== pendingList) return;
        renderList(result);
        if (focusResults && document.activeElement === document.body) {
            content.inert = false;
            pageSummary.tabIndex = -1;
            pageSummary.focus({ preventScroll: true });
        }
    } catch (failure) {
        if (controller !== pendingList || failure.name === 'AbortError') return;
        content.hidden = true;
        status.textContent = '';
        error.querySelector('[data-list-error-message]').textContent = messageFor(failure);
        error.hidden = false;
    } finally {
        if (controller === pendingList) {
            pendingList = null;
            setLoading(false);
        }
    }
}

function scheduleSearch() {
    cancelList();
    setLoading(true);
    searchTimer = setTimeout(loadList, 350);
}

search.addEventListener('compositionstart', () => {
    cancelList();
    setLoading(false);
    status.textContent = '';
});
search.addEventListener('compositionend', scheduleSearch);
search.addEventListener('input', (event) => { if (!event.isComposing) scheduleSearch(); });
form.addEventListener('submit', (event) => {
    event.preventDefault();
    void loadList();
});
classification.addEventListener('change', () => void loadList());
form.querySelector('[data-list-reset]').addEventListener('click', (event) => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    form.reset();
    void loadList();
});
for (const button of pageButtons) {
    button.addEventListener('click', () => void loadList(page + Number(button.dataset.pageStep), true));
}
error.querySelector('[data-list-retry]').addEventListener('click', () => {
    search.focus({ preventScroll: true });
    void loadList(requestedPage);
});

function renderDetail({ jadwal, pengingat }) {
    const fragment = template('detail');
    fillFields(fragment, {
        owner: jadwal.nama_pemilik_sekarang,
        phone: jadwal.no_whatsapp,
        vehicle: vehicle(jadwal),
        plate: jadwal.no_polisi,
        source: date(jadwal.tanggal_selesai, true),
        last: date(jadwal.tanggal_servis_terakhir, true),
        interval: number.format(jadwal.interval_bulan) + ' bulan',
        next: date(jadwal.tanggal_servis_berikutnya),
        status: badge(jadwal.status),
        classification: badge(pengingat?.klasifikasi),
        historical: jadwal.nama_pelanggan_historis,
    });
    fragment.querySelector('[data-ineligible]').hidden = pengingat !== null;
    if (pengingat === null) refreshOnClose = true;
    return fragment;
}

function renderHistory({ rows }) {
    if (!rows.length) return template('empty-history');
    const entries = document.createDocumentFragment();
    for (const row of rows) {
        const entry = template('history-entry');
        fillFields(entry, {
            confirmation: 'Dikonfirmasi ' + date(row.tanggal_kirim, true),
            admin: row.nama_admin,
            phone: row.no_whatsapp,
            message: row.pesan,
            note: row.keterangan,
        });
        entries.append(entry);
    }
    return entries;
}

async function loadDialog(mode) {
    dialogMode = mode;
    dialogTitle.textContent = mode === 'detail' ? 'Detail Pengingat' : 'Riwayat Pengingat';
    pendingDialog?.abort();
    const controller = new AbortController();
    pendingDialog = controller;
    dialogContent.setAttribute('aria-busy', 'true');
    dialogContent.replaceChildren(template('dialog-loading'));
    try {
        const endpoint = mode === 'detail' ? '/rekaman' : '/riwayat';
        const result = await request(api + endpoint + '?' + new URLSearchParams({ id_jadwal: scheduleId }),
            'GET', undefined, controller.signal);
        if (controller !== pendingDialog || !dialog.open) return;
        dialogContent.replaceChildren(mode === 'detail' ? renderDetail(result) : renderHistory(result));
    } catch (failure) {
        if (controller !== pendingDialog || !dialog.open || failure.name === 'AbortError') return;
        if (failure.status === 404) refreshOnClose = true;
        const fragment = template('dialog-error');
        fragment.querySelector('p').textContent = messageFor(failure);
        fragment.querySelector('p').setAttribute('role', 'alert');
        dialogContent.replaceChildren(fragment);
    } finally {
        if (controller === pendingDialog) {
            pendingDialog = null;
            dialogContent.removeAttribute('aria-busy');
        }
    }
}

content.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-reminder-dialog]');
    if (!trigger) return;
    scheduleId = trigger.closest('[data-schedule-id]').dataset.scheduleId;
    openDialog(dialog, trigger);
    void loadDialog(trigger.dataset.reminderDialog);
});
dialogContent.addEventListener('click', (event) => {
    if (!event.target.closest('[data-reminder-dialog], [data-reminder-retry]')) return;
    dialog.querySelector('[autofocus]').focus({ preventScroll: true });
    void loadDialog(event.target.closest('[data-reminder-dialog]')?.dataset.reminderDialog ?? dialogMode);
});
dialog.addEventListener('close', () => {
    if (dialog.open) return;
    pendingDialog?.abort();
    pendingDialog = null;
    dialogContent.replaceChildren();
    if (refreshOnClose) {
        refreshOnClose = false;
        search.focus({ preventScroll: true });
        void loadList(page);
    }
});

void loadList();
const historyId = new URLSearchParams(location.search).get('riwayat');
if (historyId && /^[1-9][0-9]{0,9}$/.test(historyId)) {
    scheduleId = historyId;
    openDialog(dialog, search);
    void loadDialog('history');
}

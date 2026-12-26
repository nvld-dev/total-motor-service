import { showToast } from './app.js';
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
const dialogBody = dialog.querySelector('.dialog-body');
const dialogContent = dialog.querySelector('[data-reminder-dialog-content]');
const number = new Intl.NumberFormat('id-ID');
const dialogFooter = dialog.querySelector('[autofocus]');
const recovery = listing.querySelector('[data-reminder-recovery]');
const recoveryMessage = recovery.querySelector('[data-reminder-recovery-message]');
const storageKey = 'tms.reminder.' + listing.dataset.administrator;

let page = 1;
let requestedPage = 1;
let pendingList;
let searchTimer;
let pendingDialog;
let scheduleId;
let dialogMode;
let refreshOnClose = false;
let preview;
let opened;
let working = false;
let pendingConfirmation = readPending();

function readPending() {
    try {
        const operation = JSON.parse(sessionStorage.getItem(storageKey));
        return operation && /^[1-9][0-9]{0,9}$/.test(operation.id) && /^[a-f0-9]{64}$/.test(operation.key)
            && /^[0-9]{10,12}\.[a-f0-9]{64}\.[a-f0-9]{64}$/.test(operation.context) ? operation : null;
    } catch {
        return null;
    }
}

function remember(operation) {
    pendingConfirmation = operation;
    try {
        if (operation) sessionStorage.setItem(storageKey, JSON.stringify(operation));
        else sessionStorage.removeItem(storageKey);
    } catch {
        // Operasi masih dapat dipulihkan selama halaman tetap terbuka.
    }
    recovery.hidden = operation === null;
    if (operation) recoveryMessage.textContent = 'Periksa apakah konfirmasi pengiriman sebelumnya sudah tersimpan.';
}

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
    fragment.querySelector('[data-reminder-dialog="whatsapp"]').hidden = pengingat === null;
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

function whatsappSummary() {
    const fragment = template('whatsapp-summary');
    const { pengingat: row, pesan } = preview;
    fillFields(fragment, { owner: row.nama_pemilik_sekarang, phone: row.no_whatsapp, vehicle: vehicle(row),
        plate: row.no_polisi, next: date(row.tanggal_servis_berikutnya), classification: badge(row.klasifikasi), message: pesan });
    return fragment;
}

function renderConfirmation(recovered = false) {
    dialogMode = 'confirmation';
    dialogTitle.textContent = 'Konfirmasi Pengiriman';
    dialogFooter.textContent = recovered ? 'Tutup' : 'Batal';
    const fragment = template('whatsapp-confirmation');
    if (preview) {
        const summary = fragment.querySelector('[data-whatsapp-summary]');
        summary.append(whatsappSummary());
        summary.hidden = false;
    }
    if (recovered) {
        fragment.querySelector('[data-whatsapp-instruction]').textContent =
            'Lanjutkan hanya jika pesan telah dikirim. Gunakan keterangan yang sama dengan percobaan sebelumnya.';
    }
    const note = fragment.querySelector('[name="keterangan"]');
    note.addEventListener('input', () => {
        note.setCustomValidity([...note.value].length > 500 ? 'Keterangan maksimal 500 karakter.' : '');
    });
    dialogContent.replaceChildren(fragment);
    dialogBody.scrollTop = 0;
    dialogContent.querySelector('[name="dikirim"]').focus();
}

async function loadDialog(mode, saved = false) {
    dialogMode = mode;
    dialogTitle.textContent = { detail: 'Detail Pengingat', history: 'Riwayat Pengingat', whatsapp: 'Preview WhatsApp' }[mode];
    dialogFooter.textContent = mode === 'whatsapp' ? 'Batal' : 'Tutup';
    preview = opened = null;
    pendingDialog?.abort();
    const controller = new AbortController();
    pendingDialog = controller;
    dialogContent.setAttribute('aria-busy', 'true');
    dialogContent.replaceChildren(template('dialog-loading'));
    dialogBody.scrollTop = 0;
    try {
        const endpoint = mode === 'detail' ? '/rekaman' : '/riwayat';
        const result = mode === 'whatsapp'
            ? await request(api + '/preview', 'POST', { id_jadwal: scheduleId }, controller.signal)
            : await request(api + endpoint + '?' + new URLSearchParams({ id_jadwal: scheduleId }),
                'GET', undefined, controller.signal);
        if (controller !== pendingDialog || !dialog.open) return;
        if (mode === 'whatsapp') {
            preview = result;
            dialogContent.replaceChildren(whatsappSummary(), template('whatsapp-open'));
        } else {
            dialogContent.replaceChildren(mode === 'detail' ? renderDetail(result) : renderHistory(result));
            if (saved) {
                const notice = document.createElement('p');
                notice.className = 'alert tone-success reminder-notice';
                notice.setAttribute('role', 'status');
                notice.textContent = 'Riwayat konfirmasi pengiriman telah disimpan.';
                dialogContent.prepend(notice);
            }
        }
    } catch (failure) {
        if (controller !== pendingDialog || !dialog.open || failure.name === 'AbortError') return;
        if ([404, 409].includes(failure.status)) refreshOnClose = true;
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

function dialogError(text) {
    dialogContent.querySelector('[data-whatsapp-error]')?.remove();
    const notice = document.createElement('p');
    notice.className = 'alert tone-danger reminder-notice';
    notice.setAttribute('role', 'alert');
    notice.dataset.whatsappError = '';
    notice.textContent = text;
    dialogContent.prepend(notice);
}

function setWorking(button, active) {
    working = active;
    button.disabled = active;
    dialog.toggleAttribute('data-overlay-static', active);
    if (active) dialogContent.setAttribute('aria-busy', 'true');
    else if (!pendingDialog) dialogContent.removeAttribute('aria-busy');
    for (const close of dialog.querySelectorAll('[data-close-dialog]')) close.disabled = active;
}

async function openWhatsApp(button) {
    if (working || !preview) return;
    // Reserve the tab during the click. Its external navigation awaits server validation.
    const tab = window.open('about:blank', '_blank');
    if (!tab) {
        dialogError('Browser memblokir tab WhatsApp. Izinkan tab baru, lalu coba lagi.');
        return;
    }
    tab.opener = null;
    setWorking(button, true);
    try {
        const result = await request(api + '/buka-whatsapp', 'POST', { id_jadwal: scheduleId, konteks: preview.konteks },
            AbortSignal.timeout(15000));
        if (tab.closed) throw new Error('Tab WhatsApp ditutup. Buka kembali untuk melanjutkan.');
        tab.location.replace(result.url);
        opened = { id: scheduleId, key: result.kunci, context: result.konteks };
        renderConfirmation();
    } catch (failure) {
        const closed = tab.closed;
        tab.close();
        dialogError(closed && !failure.status ? 'Tab WhatsApp ditutup. Buka kembali untuk melanjutkan.' : messageFor(failure));
        if (failure.status === 409) refreshOnClose = true;
    } finally {
        setWorking(button, false);
        if (button.isConnected) button.focus({ preventScroll: true });
    }
}

function finishConfirmation(result, trigger) {
    remember(null);
    scheduleId = String(result.hasil.id_jadwal);
    if (trigger) openDialog(dialog, trigger);
    dialogFooter.focus({ preventScroll: true });
    void loadDialog('history', true);
    void loadList(requestedPage);
    showToast('success', 'Riwayat konfirmasi pengiriman telah disimpan.');
}

async function confirm(form, button) {
    if (working || !opened || !form.elements.dikirim.checked) return;
    const { id, key, context } = opened;
    const input = { id_jadwal: id, konteks: context, dikirim: true, keterangan: form.elements.keterangan.value };
    const retry = pendingConfirmation?.key === key;
    remember(opened);
    setWorking(button, true);
    try {
        const result = await request(api + '/konfirmasi', 'POST', input, AbortSignal.timeout(15000), { 'Idempotency-Key': key });
        setWorking(button, false);
        finishConfirmation(result);
    } catch (failure) {
        const stale = failure.fields?.konteks === 'usang';
        if (stale || (!retry && failure.status === 422)) remember(null);
        if (stale) {
            refreshOnClose = true;
            opened = null;
            form.remove();
        }
        if (stale || pendingConfirmation) dialogFooter.textContent = 'Tutup';
        dialogError(messageFor(failure) + (pendingConfirmation ? ' Periksa konfirmasi atau ulangi dengan keterangan yang sama.' : ''));
    } finally {
        setWorking(button, false);
        if (button.isConnected) button.focus({ preventScroll: true });
        else if (dialogMode === 'confirmation') dialogFooter.focus({ preventScroll: true });
    }
}

recovery.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-recovery-action]');
    if (!button || !pendingConfirmation) return;
    const action = button.dataset.recoveryAction;
    if (action === 'retry') {
        opened = pendingConfirmation;
        scheduleId = opened.id;
        openDialog(dialog, button);
        renderConfirmation(true);
        return;
    }
    const buttons = recovery.querySelectorAll('button');
    for (const control of buttons) control.disabled = true;
    try {
        const result = await request(api + '/pemulihan', 'POST', { tutup: action === 'retire' }, AbortSignal.timeout(15000),
            { 'Idempotency-Key': pendingConfirmation.key });
        if (result.status === 'tersimpan') finishConfirmation(result, search);
        else if (result.status === 'ditutup') {
            remember(null);
            search.focus({ preventScroll: true });
            showToast('success', 'Percobaan konfirmasi telah ditutup.');
        } else {
            recoveryMessage.textContent = 'Riwayat belum tercatat. Lanjutkan konfirmasi jika pesan telah dikirim.';
        }
    } catch (failure) {
        recoveryMessage.textContent = messageFor(failure);
    } finally {
        for (const control of buttons) control.disabled = false;
        if (!recovery.hidden) button.focus({ preventScroll: true });
    }
});

function showPendingInstead() {
    if (!pendingConfirmation) return false;
    if (dialog.open) dialog.close();
    recovery.querySelector('button').focus({ preventScroll: true });
    return true;
}

content.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-reminder-dialog]');
    if (!trigger) return;
    if (trigger.dataset.reminderDialog === 'whatsapp' && showPendingInstead()) return;
    scheduleId = trigger.closest('[data-schedule-id]').dataset.scheduleId;
    openDialog(dialog, trigger);
    void loadDialog(trigger.dataset.reminderDialog);
});
dialogContent.addEventListener('click', (event) => {
    const open = event.target.closest('[data-whatsapp-open]');
    if (open) {
        void openWhatsApp(open);
        return;
    }
    const trigger = event.target.closest('[data-reminder-dialog], [data-reminder-retry]');
    if (!trigger) return;
    const mode = trigger.dataset.reminderDialog ?? dialogMode;
    if (mode === 'whatsapp' && showPendingInstead()) return;
    dialogFooter.focus({ preventScroll: true });
    void loadDialog(mode);
});
dialogContent.addEventListener('submit', (event) => {
    if (!event.target.matches('[data-whatsapp-confirmation]')) return;
    event.preventDefault();
    void confirm(event.target, event.submitter ?? event.target.querySelector('[type="submit"]'));
});
dialog.addEventListener('cancel', (event) => { if (working) event.preventDefault(); });
dialog.addEventListener('close', () => {
    if (dialog.open) return;
    pendingDialog?.abort();
    pendingDialog = null;
    dialogContent.removeAttribute('aria-busy');
    dialogContent.replaceChildren();
    preview = opened = null;
    if (refreshOnClose) {
        refreshOnClose = false;
        search.focus({ preventScroll: true });
        void loadList(page);
    } else if (document.activeElement === document.body) {
        search.focus({ preventScroll: true });
    }
});

remember(pendingConfirmation);
void loadList();
const historyId = new URLSearchParams(location.search).get('riwayat');
if (historyId && /^[1-9][0-9]{0,9}$/.test(historyId)) {
    scheduleId = historyId;
    openDialog(dialog, search);
    void loadDialog('history');
}

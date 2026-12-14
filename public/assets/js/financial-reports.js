import './app.js';
import { detailColumns, formatReportValue, reportDetails, reportPresentation } from './financial-report-data.js';

const root = document.querySelector('.financial-reports');
const form = root.querySelector('#report-period');
const dates = [form.elements.awal, form.elements.akhir];
const periodError = root.querySelector('#report-period-error');
const tabs = [...root.querySelectorAll('[role="tab"]')];
const panel = root.querySelector('#report-panel');
const state = panel.querySelector('[data-report-state]');
const content = panel.querySelector('[data-report-content]');
const kpis = content.querySelector('[data-report-kpis]');
const summaries = content.querySelector('[data-report-summary]');
const detailSection = content.querySelector('[data-report-detail]');
const detailSelect = detailSection.querySelector('select');
const detailResult = detailSection.querySelector('[data-detail-result]');
const noteFilters = detailSection.querySelector('[data-note-filters]');
const pagination = detailSection.querySelector('[data-pagination]');
const pageReadout = pagination.querySelector('[data-page-summary]');
const pageNumber = pagination.querySelector('[data-page-current]');
const previous = pagination.querySelector('[data-page-step="-1"]');
const next = pagination.querySelector('[data-page-step="1"]');
const today = form.dataset.today;
let active = tabs[0];
let currentPage = 1;
let request;
let tooltipId = 0;

function element(tag, text = '', className = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    if (className) node.className = className;
    return node;
}

function clone(selector) {
    return root.querySelector(selector).content.firstElementChild.cloneNode(true);
}

function showState(container, key) {
    const node = clone(`[data-report-state-template="${key}"]`);
    if (key.endsWith('error')) node.querySelector('h3').setAttribute('role', 'alert');
    container.replaceChildren(node);
    container.hidden = false;
}

function sign(element, amount) {
    if (typeof amount === 'string' && amount.startsWith('-')) element.classList.add('report-negative');
}

function displayValue(container, value, type, historical = false) {
    if (value === null && historical) {
        const indicator = clone('[data-report-unavailable]');
        const info = indicator.querySelector('[role="tooltip"]');
        info.id = `report-info-${++tooltipId}`;
        indicator.querySelector('button').setAttribute('aria-describedby', info.id);
        container.append(indicator);
        return;
    }
    container.textContent = formatReportValue(value, type);
    if (type === 'money') sign(container, value);
}

function metric([label, value, type, icon, tone, definition]) {
    const card = clone(`[data-metric-icon="${icon}"]`);
    const text = formatReportValue(value, type);
    const valueNode = card.querySelector('.kpi-value');
    card.querySelector('.kpi-header h3 span:last-child').textContent = label;
    card.querySelector('.kpi-indicator').dataset.tone = text.startsWith('−') ? 'danger' : tone;
    card.querySelector('.kpi-reading').style.setProperty('--kpi-value-length', text.length);
    if (text.length > 12) {
        const parts = text.match(/[^.]+\.?/g);
        parts.forEach((part, index) => {
            if (index) valueNode.append(document.createElement('wbr'));
            valueNode.append(part);
        });
    } else {
        valueNode.textContent = text;
    }
    sign(valueNode, value);
    card.querySelector('.kpi-icon').setAttribute('aria-label', `Informasi ${label}`);
    card.querySelector('.kpi-tooltip').textContent = definition;
    return card;
}

function summaryCard([title, rows, description]) {
    const section = element('section', '', 'card report-summary');
    section.append(element('h2', title));
    if (description) section.append(element('p', description, 'caption'));
    if (!rows.length) {
        section.append(element('p', 'Tidak ada pengeluaran dalam periode ini.', 'caption'));
        return section;
    }
    const list = element('dl');
    for (const [label, value, type] of rows) {
        const row = element('div');
        const metricValue = element('dd');
        displayValue(metricValue, value, type, true);
        row.append(element('dt', label), metricValue);
        list.append(row);
    }
    section.append(list);
    return section;
}

function renderSummary(report) {
    const view = reportPresentation(report);
    kpis.replaceChildren(...view.kpis.map(metric));
    kpis.hidden = view.kpis.length === 0;
    summaries.replaceChildren(...view.summaries.map(summaryCard));
    if (view.notice) summaries.append(element('p', view.notice, 'caption report-notice'));
    summaries.hidden = view.summaries.length === 0;
}

function detailValue(container, record, key, type) {
    if (key === 'anomali_ledger') {
        container.textContent = Number(record[key]) ? 'Perlu ditinjau' : '—';
        return;
    }
    displayValue(container, record[key], type, record.status_transaksi === 'proses' && type === 'money');
}

function detailRecords(label, detail, offset) {
    const columns = [['row', 'No.', 'count'], ...detailColumns[detail.jenis]];
    const wrapper = element('div', '', 'table-wrap');
    wrapper.setAttribute('role', 'region');
    wrapper.setAttribute('aria-label', label);
    wrapper.tabIndex = 0;
    const table = element('table', '', 'data-table');
    table.setAttribute('aria-label', label);
    const header = table.createTHead().insertRow();
    for (const [key, title, type] of columns) {
        const th = element('th', title, type === 'money' || type === 'count' ? 'numeric' : '');
        th.scope = 'col';
        th.dataset.column = key;
        header.append(th);
    }
    const body = table.createTBody();
    const cards = element('div', '', 'record-cards');
    for (const [index, record] of detail.rekaman.entries()) {
        const values = { ...record, row: offset + index + 1 };
        const row = body.insertRow();
        const card = element('article', '', 'record-card');
        card.append(element('h3', String(record[columns[1][0]])));
        const list = element('dl');
        for (const [key, title, type] of columns) {
            const cell = row.insertCell();
            if (type === 'money' || type === 'count') cell.className = 'numeric';
            detailValue(cell, values, key, type);
            if (key === columns[1][0]) continue;
            const field = element('div');
            const value = element('dd');
            detailValue(value, values, key, type);
            field.append(element('dt', title), value);
            list.append(field);
        }
        card.append(list);
        cards.append(card);
    }
    wrapper.append(table);
    return [wrapper, cards];
}

function renderDetail(report) {
    const detail = report.detail;
    detailSection.hidden = !detail;
    if (!detail) return;
    const { page, last_page: last, per_page: size, rekaman, jumlah_rekaman: total } = detail;
    const choices = reportDetails[report.jenis];
    const title = choices.find(([key]) => key === detail.jenis)[1];
    const offset = (page - 1) * size;
    const number = (value) => formatReportValue(value, 'count');
    currentPage = page;
    if (rekaman.length) detailResult.replaceChildren(...detailRecords(title, detail, offset));
    else showState(detailResult, 'empty');
    pageReadout.textContent = total ? `${number(offset + 1)}–${number(offset + rekaman.length)} dari ${number(total)} hasil` : '0 hasil';
    pageNumber.textContent = page;
    pageNumber.setAttribute('aria-label', `Halaman ${page} dari ${last}`);
    previous.disabled = page <= 1;
    next.disabled = page >= last;
    if (pagination.hidden) pagination.hidden = false;
}

function configureDetail(kind) {
    const choices = reportDetails[kind];
    detailSelect.replaceChildren(...choices.map(([key, label]) => new Option(label, key)));
    detailSection.querySelector('[data-detail-choice]').hidden = choices.length < 2;
    noteFilters.hidden = kind !== 'transaksi';
    detailSection.querySelector('h2').textContent = choices.length === 1 ? choices[0][1] : 'Rincian laporan';
    detailSection.querySelector('[data-detail-caption]').textContent = kind === 'transaksi'
        ? 'Nota dipilih berdasarkan tanggal pembuatan. Status dan pembayaran mengikuti posisi pada tanggal akhir.'
        : ['piutang', 'persediaan'].includes(kind) ? 'Posisi dihitung sampai tanggal akhir (WIB).' : '';
}

function validPeriod() {
    const [start, end] = dates;
    let invalid;
    let message = '';
    for (const field of dates) {
        if (!field.validity.valid) {
            invalid = field;
            if (field.validity.badInput) message = 'Masukkan tanggal yang valid.';
            else if (field.validity.rangeOverflow) message = 'Tanggal tidak boleh melewati hari ini (WIB).';
            else if (field.validity.rangeUnderflow) message = 'Gunakan tanggal dengan tahun minimal 1000.';
            else message = 'Isi tanggal mulai dan tanggal akhir.';
            break;
        }
    }
    if (!invalid && start.value > end.value) {
        invalid = end;
        message = 'Tanggal akhir harus sama dengan atau sesudah tanggal mulai.';
    }
    for (const field of dates) {
        field.setAttribute('aria-invalid', String(field === invalid));
        if (field === invalid) field.setAttribute('aria-describedby', periodError.id);
        else field.removeAttribute('aria-describedby');
    }
    periodError.textContent = message;
    periodError.hidden = !invalid;
    return !invalid;
}

async function load(page = 1, detailOnly = false, focusAfter = null) {
    request?.abort();
    const controller = new AbortController();
    request = controller;
    if (!validPeriod()) {
        state.hidden = true;
        content.hidden = true;
        return;
    }
    const kind = active.dataset.report;
    const query = new URLSearchParams({ awal: dates[0].value, akhir: dates[1].value, jenis: kind });
    if (detailSelect.value) {
        query.set('detail', detailSelect.value);
        query.set('page', page);
    }
    if (kind === 'transaksi') {
        for (const select of noteFilters.querySelectorAll('select')) {
            if (select.value) query.set(select.name, select.value);
        }
    }
    if (detailOnly) {
        showState(detailResult, 'detail-loading');
        previous.setAttribute('aria-disabled', 'true');
        next.setAttribute('aria-disabled', 'true');
    } else {
        content.hidden = true;
        showState(state, 'loading');
    }
    try {
        const response = await fetch('/api/laporan?' + query, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error(String(response.status));
        const report = await response.json();
        if (request !== controller) return;
        renderSummary(report);
        renderDetail(report);
        state.hidden = true;
        content.hidden = false;
        if (focusAfter === 'retry') panel.focus({ preventScroll: true });
        if (focusAfter instanceof HTMLElement && focusAfter.disabled && document.activeElement === document.body) {
            pageNumber.tabIndex = -1;
            pageNumber.focus({ preventScroll: true });
        }
    } catch (error) {
        if (request !== controller || controller.signal.aborted) return;
        const container = detailOnly ? detailResult : state;
        showState(container, detailOnly ? 'detail-error' : 'error');
        if (detailOnly) pagination.hidden = true;
        const retry = container.querySelector('[data-report-retry]');
        retry.addEventListener('click', () => load(page, detailOnly, 'retry'));
        if (error.message === '401') container.querySelector('p').textContent = 'Sesi berakhir. Masuk kembali untuk membuka laporan.';
        if (focusAfter) retry.focus({ preventScroll: true });
    } finally {
        if (request === controller) {
            previous.removeAttribute('aria-disabled');
            next.removeAttribute('aria-disabled');
        }
    }
}

function setRovingTab(nextTab) {
    for (const tab of tabs) tab.tabIndex = tab === nextTab ? 0 : -1;
}

for (const tab of tabs) {
    tab.addEventListener('click', () => {
        setRovingTab(tab);
        if (tab === active) return;
        active.setAttribute('aria-selected', 'false');
        active = tab;
        tab.setAttribute('aria-selected', 'true');
        panel.setAttribute('aria-labelledby', tab.id);
        configureDetail(tab.dataset.report);
        load();
    });
    tab.addEventListener('keydown', (event) => {
        const index = tabs.indexOf(tab);
        const targets = { ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length,
            Home: 0, End: tabs.length - 1 };
        if (!Object.hasOwn(targets, event.key)) return;
        event.preventDefault();
        const target = tabs[targets[event.key]];
        setRovingTab(target);
        target.focus();
    });
}

for (const field of dates) {
    field.min = '1000-01-01';
    field.max = today;
    field.addEventListener('input', () => load());
}
form.addEventListener('submit', (event) => event.preventDefault());
form.querySelector('[data-report-reset]').addEventListener('click', () => {
    form.reset();
    load();
});
detailSelect.addEventListener('change', () => load(1, true));
noteFilters.addEventListener('change', () => load(1, true));
for (const button of [previous, next]) {
    button.addEventListener('click', () => {
        if (button.getAttribute('aria-disabled') !== 'true') load(currentPage + Number(button.dataset.pageStep), true, button);
    });
}
configureDetail(active.dataset.report);
load();

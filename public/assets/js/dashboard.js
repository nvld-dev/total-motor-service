import './app.js';
import { dashboardCharts } from './dashboard-charts.js';
import { formatReportValue } from './financial-report-data.js';

const money = (value) => formatReportValue(value, 'money');
const count = (value) => formatReportValue(value, 'count');
const date = (value) => formatReportValue(value, 'date');
const countMetrics = new Set(['servis_proses', 'transaksi_selesai']);
const dayMs = 86_400_000;
const longDate = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' });

function renderMetrics(root, { kpi, definisi, periode, tanggal_acuan }) {
    const range = `${date(periode.awal)} – ${date(periode.akhir)} WIB`;
    const scope = {
        periode: `Periode ${range}.`,
        cutoff: `Posisi per ${date(periode.cutoff)} WIB.`,
        terkini: `Kondisi terkini per ${date(tanggal_acuan)} WIB.`,
    };
    for (const card of root.querySelectorAll('[data-dashboard-kpi]')) {
        const key = card.dataset.dashboardKpi;
        const display = countMetrics.has(key) ? count(kpi[key]) : money(kpi[key]);
        const value = card.querySelector('.kpi-value');
        value.textContent = display;
        if (!countMetrics.has(key)) {
            value.dataset.dashboardMoney = '';
            value.replaceChildren(...display.split(/(?<=\.)/).flatMap((part, index) =>
                index === 0 ? [part] : [document.createElement('wbr'), part]));
        }
        value.parentElement.style.setProperty('--kpi-value-length', display.length);
        value.classList.toggle('dashboard-negative', display.startsWith('−'));
        const { cakupan, keterangan } = definisi[key];
        card.querySelector('.kpi-tooltip').textContent = `${keterangan} ${scope[cakupan]}`;
    }
}

function fitDashboardMoney() {
    if (content.hidden) return;
    kpis.dataset.measuringMoney = '';
    let size = 28;
    for (const value of kpis.querySelectorAll('[data-dashboard-money]')) {
        const textWidth = value.getBoundingClientRect().width;
        const available = value.parentElement.getBoundingClientRect().width - parseFloat(getComputedStyle(value).marginLeft);
        if (textWidth > available) size = Math.min(size, Math.floor(28 * (available - 1) / textWidth));
    }
    kpis.style.setProperty('--dashboard-money-size', `${Math.max(16, size)}px`);
    delete kpis.dataset.measuringMoney;
}

function badge(root, status) {
    return root.querySelector(`[data-dashboard-badge="${status}"]`).content.cloneNode(true);
}

const operationFields = {
    servis_proses: (row) => ({
        name: row.nama_pelanggan, plate: row.no_polisi, value: money(row.total),
        status: row.status_transaksi, url: row.url,
    }),
    stok_perlu_restok: (row) => ({
        name: row.nama_sparepart, value: `${count(row.stok)} ${row.satuan}`, status: row.kondisi_stok,
    }),
    pengingat_servis: (row) => ({
        name: row.nama_pemilik_sekarang, vehicle: `${row.merek} ${row.model}`, plate: row.no_polisi,
        value: date(row.tanggal_servis_berikutnya), status: row.klasifikasi,
    }),
};

function renderOperations(root, { rincian_operasional: operations }) {
    const template = root.querySelector('[data-dashboard-operation-row]');
    for (const [key, fields] of Object.entries(operationFields)) {
        const { jumlah, baris, url } = operations[key];
        const panel = root.querySelector(`[data-dashboard-operation="${key}"]`);
        panel.querySelector('[data-operation-count]').textContent = count(jumlah);
        panel.querySelector('.dashboard-operation-link').href = url;
        const list = panel.querySelector('ul');
        list.replaceChildren(...baris.map((row) => {
            const { name, vehicle, plate, value, status, url: detail } = fields(row);
            const item = template.content.firstElementChild.cloneNode(true);
            const title = item.querySelector('.dashboard-operation-name');
            if (detail) {
                const link = document.createElement('a');
                link.href = detail;
                link.textContent = name;
                title.append(link);
            } else {
                title.textContent = name;
            }
            const vehicleLabel = item.querySelector('.dashboard-operation-vehicle');
            vehicleLabel.firstElementChild.textContent = vehicle ? `${vehicle} · ` : '';
            vehicleLabel.lastElementChild.textContent = plate ?? '';
            vehicleLabel.hidden = !vehicle && !plate;
            const meta = item.querySelector('.dashboard-operation-meta');
            meta.firstElementChild.textContent = value;
            meta.append(badge(root, status));
            return item;
        }));
        list.hidden = baris.length === 0;
        panel.querySelector('.dashboard-operation-empty').hidden = baris.length !== 0;
    }
}

function renderRecent(root, { transaksi_terbaru: recent, tautan }) {
    const table = root.querySelector('.dashboard-recent-table');
    const cards = root.querySelector('.dashboard-recent-cards');
    const render = (row, variant) => {
        const record = root.querySelector(`[data-dashboard-${variant}]`).content.firstElementChild.cloneNode(true);
        const link = record.querySelector('.dashboard-note');
        link.textContent = row.no_nota;
        link.href = row.url;
        for (const [field, value] of Object.entries({
            date: date(row.tanggal), customer: row.nama_pelanggan ?? 'Tanpa Pelanggan',
            plate: row.no_polisi ?? '—', total: money(row.total),
        })) {
            record.querySelector(`[data-field="${field}"]`).textContent = value;
        }
        for (const [field, status] of Object.entries({ kind: row.jenis, status: row.status_transaksi, payment: row.status_pembayaran })) {
            record.querySelector(`[data-field="${field}"]`).append(badge(root, status));
        }
        return record;
    };
    root.querySelector('[data-dashboard-all]').href = tautan.transaksi;
    table.querySelector('tbody').replaceChildren(...recent.map((row) => render(row, 'row')));
    cards.replaceChildren(...recent.map((row) => render(row, 'record')));
    table.hidden = cards.hidden = recent.length === 0;
    root.querySelector('[data-dashboard-recent-empty]').hidden = recent.length !== 0;
}

const root = document.querySelector('[data-dashboard]');
const mode = root.querySelector('#dashboard-period');
const dates = root.querySelector('.dashboard-dates');
const first = root.querySelector('#dashboard-awal');
const last = root.querySelector('#dashboard-akhir');
const dateError = root.querySelector('#dashboard-date-error');
const range = root.querySelector('[data-dashboard-range]');
const refresh = document.querySelector('[data-dashboard-refresh]');
const loading = root.querySelector('[data-dashboard-loading]');
const error = root.querySelector('[data-dashboard-error]');
const content = root.querySelector('[data-dashboard-content]');
const kpis = root.querySelector('.dashboard-kpis');
const chart = dashboardCharts(root);
let today;
let activeRequest;
let kpiWidth;
new ResizeObserver(([entry]) => {
    if (entry.contentRect.width === kpiWidth) return;
    kpiWidth = entry.contentRect.width;
    fitDashboardMoney();
}).observe(kpis);
document.fonts.ready.then(fitDashboardMoney);

function resetDisplay() {
    chart.clear();
    content.hidden = error.hidden = loading.hidden = dateError.hidden = true;
    range.textContent = '';
    range.parentElement.hidden = true;
    first.removeAttribute('aria-invalid');
    last.removeAttribute('aria-invalid');
    mode.removeAttribute('aria-invalid');
}

function invalidDate(message, field) {
    field.setAttribute('aria-invalid', 'true');
    dateError.textContent = message;
    dateError.hidden = false;
    return null;
}

function periodParameters() {
    const selected = mode.querySelector(':checked').value;
    const parameters = new URLSearchParams({ periode: selected });
    if (selected !== 'kustom') return parameters;
    if (!first.value || !last.value) {
        return invalidDate('Isi tanggal awal dan tanggal akhir untuk menerapkan periode.', !first.value ? first : last);
    }
    if (!first.validity.valid) return invalidDate('Tanggal awal harus valid dan paling lambat hari ini (WIB).', first);
    if (!last.validity.valid || first.value > last.value) {
        return invalidDate('Tanggal akhir harus sejak tanggal awal sampai hari ini (WIB).', last);
    }
    if ((Date.parse(last.value) - Date.parse(first.value)) / dayMs >= 366) {
        return invalidDate('Periode Dashboard maksimal 366 hari inklusif.', last);
    }
    parameters.set('awal', first.value);
    parameters.set('akhir', last.value);
    return parameters;
}

async function loadDashboard() {
    activeRequest?.abort();
    const request = new AbortController();
    activeRequest = request;
    resetDisplay();
    const parameters = periodParameters();
    refresh.disabled = !today || !parameters;
    if (!parameters) return;

    loading.hidden = false;
    try {
        const response = await fetch('/api/dashboard?' + parameters, {
            headers: { Accept: 'application/json' }, signal: request.signal, cache: 'no-store',
        });
        if (request.signal.aborted) return;
        if (response.status === 401) {
            window.location.assign('/login');
            return;
        }
        if (response.status === 422) {
            const problem = await response.json();
            if (request.signal.aborted) return;
            loading.hidden = true;
            invalidDate(problem.message, problem.errors.awal ? first : problem.errors.akhir ? last : mode);
            return;
        }
        if (!response.ok) throw new Error('Dashboard HTTP ' + response.status);
        const data = await response.json();
        if (request.signal.aborted) return;
        today = data.tanggal_acuan;
        first.max = last.max = today;
        mode.disabled = refresh.disabled = false;
        renderMetrics(root, data);
        renderOperations(root, data);
        renderRecent(root, data);
        const { awal, akhir } = data.periode;
        range.textContent = [awal, ...(awal === akhir ? [] : [akhir])].map((value) => longDate.format(new Date(value))).join(' – ');
        range.parentElement.hidden = false;
        loading.hidden = true;
        content.hidden = false;
        fitDashboardMoney();
        chart.render(data.grafik);
    } catch {
        if (request.signal.aborted) return;
        resetDisplay();
        error.hidden = false;
        error.querySelector('h3').setAttribute('role', 'alert');
    }
}

mode.addEventListener('change', (event) => {
    dates.hidden = event.target.value !== 'kustom';
    loadDashboard();
});
for (const input of [first, last]) input.addEventListener('change', loadDashboard);
refresh.addEventListener('click', loadDashboard);
root.querySelector('[data-dashboard-retry]').addEventListener('click', loadDashboard);
loadDashboard();

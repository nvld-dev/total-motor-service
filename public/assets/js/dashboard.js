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
        if (display.length > 12) {
            value.replaceChildren(...display.split(/(?<=\.)/).flatMap((part, index) =>
                index === 0 ? [part] : [document.createElement('wbr'), part]));
        }
        value.parentElement.style.setProperty('--kpi-value-length', display.length);
        value.classList.toggle('dashboard-negative', display.startsWith('−'));
        const { cakupan, keterangan } = definisi[key];
        card.querySelector('.kpi-tooltip').textContent = `${keterangan} ${scope[cakupan]}`;
    }
}

function renderAttention(root, { perhatian, definisi, periode, tanggal_acuan }) {
    root.querySelector('[data-dashboard-current]').textContent = `Kondisi terkini per ${date(tanggal_acuan)} WIB`;
    const reminders = perhatian.pengingat_servis.per_klasifikasi;
    const entries = {
        servis_proses: [perhatian.servis_proses.jumlah_transaksi, 'nota', '', 'warning'],
        stok_habis: [perhatian.stok_habis.jumlah_sku, 'SKU', '', 'danger'],
        stok_menipis: [perhatian.stok_menipis.jumlah_sku, 'SKU', '', 'warning'],
        pengingat_servis: [perhatian.pengingat_servis.jumlah_jadwal, 'jadwal',
            `${count(reminders.akan_jatuh_tempo)} H-7 s.d. H-1 · ${count(reminders.jatuh_tempo_hari_ini)} hari ini · ${count(reminders.lewat_jatuh_tempo)} lewat`, 'warning'],
        piutang: [perhatian.piutang.jumlah_transaksi, 'nota', `Posisi per ${date(periode.cutoff)} WIB`, 'warning'],
    };
    for (const [key, [quantity, unit, description, tone]] of Object.entries(entries)) {
        const link = root.querySelector(`[data-attention="${key}"] a`);
        link.href = perhatian[key].url;
        link.title = definisi[key].keterangan;
        const caption = link.querySelector('small');
        caption.textContent = description;
        caption.hidden = !description;
        const value = link.querySelector('strong');
        value.textContent = key === 'piutang'
            ? `${count(quantity)} ${unit} · ${money(perhatian.piutang.saldo)}`
            : `${count(quantity)} ${unit}`;
        value.dataset.tone = quantity > 0 ? tone : 'neutral';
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
            record.querySelector(`[data-field="${field}"]`).append(root.querySelector(`[data-dashboard-badge="${status}"]`).content.cloneNode(true));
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
const chart = dashboardCharts(root);
let today;
let activeRequest;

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
        renderAttention(root, data);
        renderRecent(root, data);
        const { awal, akhir } = data.periode;
        range.textContent = [awal, ...(awal === akhir ? [] : [akhir])].map((value) => longDate.format(new Date(value))).join(' – ');
        range.parentElement.hidden = false;
        loading.hidden = true;
        content.hidden = false;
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

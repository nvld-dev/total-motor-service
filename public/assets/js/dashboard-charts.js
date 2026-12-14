import '../vendor/chart.js/chart.umd.min.js';
import { formatReportValue } from './financial-report-data.js';

const { Chart } = globalThis;
const series = {
    pendapatan: ['Omzet', '--brand'],
    hpp_selesai: ['HPP', '--info'],
    laba_bersih: ['Laba Bersih Sederhana', '--success'],
    kas_masuk: ['Kas Masuk', '--success'],
    pengeluaran_operasional: ['Biaya Operasional', '--brand'],
    kas_keluar: ['Total Kas Keluar', '--info'],
};
const groups = {
    performance: ['pendapatan', 'hpp_selesai', 'laba_bersih'],
    cash: ['kas_masuk', 'pengeluaran_operasional', 'kas_keluar'],
};
const bucketLabel = {
    harian: new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', timeZone: 'Asia/Jakarta' }),
    bulanan: new Intl.DateTimeFormat('id-ID', { month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }),
};
const axisMoney = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });
const money = (value) => formatReportValue(value, 'money');
const count = (value) => formatReportValue(value, 'count');
const date = (value) => formatReportValue(value, 'date');
const bucketRange = ({ awal, akhir }) => awal === akhir ? date(awal) : `${date(awal)} – ${date(akhir)}`;
const themeColor = (token) => getComputedStyle(document.documentElement).getPropertyValue(token).trim();
const font = { family: 'Poppins, sans-serif', size: 11 };

function options() {
    return {
        responsive: true, maintainAspectRatio: false, animation: false, font,
        plugins: {
            tooltip: {
                backgroundColor: themeColor('--text'), titleColor: themeColor('--surface'),
                bodyColor: themeColor('--surface'), titleFont: font, bodyFont: font, displayColors: false,
            },
            legend: { labels: { color: themeColor('--text'), font, boxWidth: 10, boxHeight: 10, padding: 12 } },
        },
    };
}

function financialConfig({ bucket, granularitas }, keys, labels) {
    const settings = options();
    settings.interaction = { mode: 'index', axis: 'x', intersect: false };
    settings.scales = {
        x: { grid: { display: false }, ticks: { color: themeColor('--muted'), font, maxRotation: 0, autoSkipPadding: 12 } },
        y: {
            beginAtZero: true, grid: { color: themeColor('--border') },
            ticks: { color: themeColor('--muted'), font, maxTicksLimit: 6, callback: (value) => 'Rp' + axisMoney.format(value) },
        },
    };
    settings.plugins.tooltip.callbacks = {
        title: ([item]) => bucketRange(bucket[item.dataIndex]) + ' WIB',
        label: ({ dataset, dataIndex }) => `${dataset.label}: ${money(dataset.decimals[dataIndex])}`,
    };
    return {
        type: 'bar',
        data: {
            labels,
            datasets: keys.map((key) => {
                const [label, color] = series[key];
                const decimals = bucket.map(({ nilai }) => nilai[key]);
                return {
                    label, decimals, data: decimals.map(Number), backgroundColor: themeColor(color),
                    maxBarThickness: granularitas === 'harian' ? 18 : 24,
                };
            }),
        },
        options: settings,
    };
}

function financialDetails(panel, buckets, keys) {
    const select = panel.querySelector('select');
    const values = panel.querySelector('[data-bucket-values]');
    const update = () => {
        const { nilai } = buckets[select.selectedIndex];
        values.replaceChildren(...keys.map((key) => {
            const row = document.createElement('div');
            const label = document.createElement('dt');
            const value = document.createElement('dd');
            label.textContent = series[key][0];
            value.textContent = money(nilai[key]);
            row.append(label, value);
            return row;
        }));
    };
    select.replaceChildren(...buckets.map((bucket) => new Option(bucketRange(bucket), bucket.bucket)));
    select.onchange = update;
    update();
}

export function dashboardCharts(root) {
    let data;
    let charts = [];
    const composition = root.querySelector('#dashboard-composition');

    function clear() {
        for (const chart of charts) chart.destroy();
        charts = [];
    }

    function draw() {
        clear();
        const { keuangan, komposisi_selesai: { servis, retail } } = data;
        const labels = keuangan.bucket.map(({ bucket }) => bucketLabel[keuangan.granularitas].format(new Date(bucket)));
        for (const [group, keys] of Object.entries(groups)) {
            const canvas = root.querySelector(`[data-dashboard-financial="${group}"] canvas`);
            charts.push(new Chart(canvas, financialConfig(keuangan, keys, labels)));
        }
        const empty = servis === 0 && retail === 0;
        const settings = options();
        settings.cutout = '70%';
        settings.plugins.legend.display = false;
        settings.plugins.tooltip.enabled = !empty;
        settings.plugins.tooltip.callbacks = { label: ({ label, raw }) => `${label}: ${count(raw)} nota` };
        const total = root.querySelector('[data-composition-total]').textContent;
        const textColor = themeColor('--text');
        const ringColor = themeColor('--control-border');
        charts.push(new Chart(composition, {
            type: 'doughnut',
            data: {
                labels: ['Servis', 'Retail'],
                datasets: [{
                    data: [servis, retail], backgroundColor: [themeColor('--brand'), themeColor('--info')],
                    borderColor: themeColor('--surface'), borderWidth: 2,
                }],
            },
            options: settings,
            plugins: [{
                id: 'dashboard-composition-total',
                afterDatasetsDraw({ ctx, chartArea }) {
                    const x = (chartArea.left + chartArea.right) / 2;
                    const y = (chartArea.top + chartArea.bottom) / 2;
                    ctx.save();
                    if (empty) {
                        const radius = Math.min(chartArea.width, chartArea.height) / 2;
                        ctx.beginPath();
                        ctx.arc(x, y, radius * 0.85, 0, 2 * Math.PI);
                        ctx.lineWidth = radius * 0.3;
                        ctx.strokeStyle = ringColor;
                        ctx.stroke();
                    }
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.font = '600 24px Poppins, sans-serif';
                    ctx.fillStyle = textColor;
                    ctx.fillText(total, x, y, 94);
                    ctx.restore();
                },
            }],
        }));
    }

    const theme = new MutationObserver(() => { if (data) draw(); });
    theme.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });

    return {
        clear() {
            data = undefined;
            clear();
        },
        render(graph) {
            data = graph;
            const { bucket, granularitas } = graph.keuangan;
            for (const [group, keys] of Object.entries(groups)) {
                const panel = root.querySelector(`[data-dashboard-financial="${group}"]`);
                const allZero = bucket.every(({ nilai }) => keys.every((key) => nilai[key] === '0.00'));
                panel.querySelector('[data-bucket-caption]').textContent =
                    `Data ${granularitas} (WIB)${allZero ? ' · Semua seri bernilai Rp0' : ''}`;
                financialDetails(panel, bucket, keys);
            }
            const { servis, retail } = graph.komposisi_selesai;
            const total = BigInt(servis) + BigInt(retail);
            root.querySelector('[data-composition-total]').textContent = count(total);
            root.querySelector('[data-composition-servis]').textContent = count(servis);
            root.querySelector('[data-composition-retail]').textContent = count(retail);
            draw();
        },
    };
}

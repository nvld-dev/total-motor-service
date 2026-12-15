import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const screenshots = new URL('../storage/ui-testing/phase12-3/dashboard/', import.meta.url);
const dimensions = [[1280, 800], [1242, 800], [1920, 1080], [1440, 1024], [1366, 768], [768, 1024], [390, 844]];
const api = '**/api/dashboard?*';
const month = ['2024-02-01', '2024-02-29'];
const scope = '[data-dashboard-range]';
const expectedKpi = ['Rp331,45', 'Rp77,45', 'Rp238,70', 'Rp160,80', '4', '4'];
const longDate = new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric', timeZone: 'Asia/Jakarta' });
const rangeText = ([first, last]) => [...new Set([first, last])].map((value) => longDate.format(new Date(value))).join(' – ');
const periodInput = (page, value) => page.locator(`#dashboard-period input[value="${value}"]`);
const choosePeriod = (page, value) => periodInput(page, value).locator('..').click();
const positive = 'Rp10.239.999.999.999.989,77';
const negative = '−' + positive;
const metrics = (page) => page.locator('.dashboard-kpis .kpi-value');
const operation = (page, key) => page.locator(`[data-dashboard-operation="${key}"]`);
const operationKeys = ['servis_proses', 'stok_perlu_restok', 'pengingat_servis'];

async function waitPeriod(page, [first, last]) {
    await page.waitForFunction(([selector, expected]) =>
        document.querySelector(selector)?.textContent === expected && Object.keys(globalThis.Chart.instances).length === 3,
    [scope, rangeText([first, last])]);
}

async function setPeriod(page, first, last) {
    if (!await periodInput(page, 'kustom').isChecked()) await choosePeriod(page, 'kustom');
    // Set both inputs together, as a user completing the second date would submit the draft.
    await page.evaluate(([start, end]) => {
        document.querySelector('#dashboard-awal').value = start;
        const input = document.querySelector('#dashboard-akhir');
        input.value = end;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }, [first, last]);
}

async function composition(page, [servis, retail]) {
    assert.equal(await page.locator('[data-composition-total]').textContent(), String(servis + retail));
    assert.equal(await page.locator('[data-composition-servis]').textContent(), String(servis));
    assert.equal(await page.locator('[data-composition-retail]').textContent(), String(retail));
    const active = await page.evaluate(() => Object.keys(Chart.instances).length);
    assert.equal(active, 3);
    const canvas = page.locator('#dashboard-composition');
    assert.ok(await canvas.isVisible());
    const chart = await canvas.evaluate((el) => {
        const { chartArea, currentDevicePixelRatio: ratio, ctx, data, options } = Chart.getChart(el);
        const { left, right, top, bottom, width, height } = chartArea;
        const x = (left + right) / 2;
        const y = (top + bottom) / 2;
        const radius = Math.min(width, height) * 0.425;
        const samples = [[x - radius, y], [x + radius, y], [x, y - radius], [x, y + radius]];
        return {
            values: data.datasets[0].data, colors: data.datasets[0].backgroundColor, tooltip: options.plugins.tooltip.enabled,
            pixels: samples.map(([px, py]) => [...ctx.getImageData(Math.round(px * ratio), Math.round(py * ratio), 1, 1).data]),
        };
    });
    assert.deepEqual(chart.values, [servis, retail]);
    assert.deepEqual(chart.colors, await page.evaluate(() => ['--brand', '--info']
        .map((token) => getComputedStyle(document.documentElement).getPropertyValue(token).trim())));
    assert.equal(chart.tooltip, servis + retail > 0);
    if (servis + retail === 0) {
        assert.equal(chart.pixels[0][3], 255);
        assert.deepEqual(chart.pixels, Array(4).fill(chart.pixels[0]));
    }
}

async function layout(page, desktop) {
    await page.evaluate(() => document.fonts.ready);
    await page.waitForFunction(() => [...document.querySelectorAll('.dashboard-plot canvas')].every((canvas) => {
        const parentWidth = canvas.parentElement.getBoundingClientRect().width;
        return parentWidth > 0 && Math.abs(canvas.getBoundingClientRect().width - parentWidth) <= 1;
    }));
    const result = await page.evaluate(() => {
        const rect = (el) => el.getBoundingClientRect();
        const cards = [...document.querySelectorAll('.dashboard-kpis .kpi')];
        const filter = [...document.querySelectorAll('.dashboard-segments label > span')];
        const dateInputs = [...document.querySelectorAll('.dashboard-dates input')];
        const actions = [...document.querySelectorAll('.dashboard-quick a')];
        const work = rect(document.querySelector('.dashboard-work'));
        const panel = rect(document.querySelector('.dashboard-actions'));
        const plots = [...document.querySelectorAll('[data-dashboard-financial]')].map(rect);
        const table = document.querySelector('.dashboard-recent-table');
        const quick = rect(document.querySelector('.dashboard-quick'));
        const composition = rect(document.querySelector('[aria-labelledby="dashboard-composition-title"]'));
        const service = rect(document.querySelector('[data-dashboard-operation="servis_proses"]'));
        const restock = rect(document.querySelector('[data-dashboard-operation="stok_perlu_restok"]'));
        const reminder = rect(document.querySelector('[data-dashboard-operation="pengingat_servis"]'));
        const operationBounds = [service, restock, reminder];
        const operationContentsFit = [...document.querySelectorAll('.dashboard-operation')].every((card) =>
            rect(card.lastElementChild).bottom <= rect(card).bottom && card.scrollWidth <= card.clientWidth + 1);
        const recent = rect(document.querySelector('[aria-labelledby="dashboard-recent-title"]'));
        const close = (a, b) => Math.abs(a - b) <= 1;
        const wordFits = (label) => {
            const node = label.firstChild;
            return [...node.textContent.matchAll(/\S+/g)].every((word) => {
                const range = document.createRange();
                range.setStart(node, word.index);
                range.setEnd(node, word.index + word[0].length);
                return range.getClientRects().length === 1;
            });
        };
        return {
            cssViewport: innerWidth, dpr: devicePixelRatio, dashboardWidth: document.querySelector('.dashboard-content').clientWidth,
            page: document.documentElement.scrollWidth,
            viewport: document.documentElement.clientWidth,
            rows: new Set(cards.map((card) => rect(card).top)).size,
            heights: cards.map((card) => rect(card).height),
            indent: getComputedStyle(cards[0].querySelector('.kpi-value')).marginLeft,
            filterBottom: new Set(filter.map((control) => rect(control).bottom)).size,
            filterSize: filter.every((control) => rect(control).height === 40 && getComputedStyle(control).fontSize === '12px'
                && Math.abs(rect(control).width - rect(filter[0]).width) < 1),
            activeColor: getComputedStyle(document.querySelector('.dashboard-segments input:checked + span')).backgroundColor,
            dateWidths: dateInputs.map((input) => rect(input).width),
            canvases: [...document.querySelectorAll('.dashboard-plot:not([hidden]) canvas')].every((canvas) =>
                rect(canvas).width > 0 && rect(canvas).width <= rect(canvas.parentElement).width + 1),
            kpiFits: cards.every((card) => card.scrollWidth <= card.clientWidth + 1),
            actionRows: new Set(actions.map((action) => rect(action).top)).size,
            actionSizes: actions.every((action) => rect(action).height === 40
                && Math.abs(rect(action).width - rect(actions[0]).width) < 1),
            panelWidth: panel.width,
            panelRight: panel.left >= work.right + 15,
            gap: panel.left - work.right,
            panelFirst: panel.bottom <= work.top,
            plotWidths: plots.map((plot) => plot.width),
            plotRow: plots[0].top === plots[1].top,
            panelBeyondCash: quick.left >= plots[1].right + 15,
            quickAligned: close(quick.top, plots[0].top),
            recentBelow: recent.top >= Math.max(...plots.map((plot) => plot.bottom)) + 15
                && close(recent.left, work.left) && close(recent.right, work.right),
            rightStack: close(quick.left, composition.left) && close(composition.left, reminder.left)
                && composition.top >= quick.bottom + 15 && reminder.top >= composition.bottom + 15,
            operationsBelow: service.top >= recent.bottom + 15 && close(service.top, restock.top)
                && close(restock.left - service.right, 16) && close(restock.right, work.right),
            operationalHeightDelta: Math.abs(service.height - restock.height),
            financialHeightDelta: Math.abs(plots[0].height - plots[1].height),
            bottomDelta: Math.max(...operationBounds.map(({ bottom }) => bottom)) - Math.min(...operationBounds.map(({ bottom }) => bottom)),
            topDelta: Math.max(quick.top, ...plots.map(({ top }) => top)) - Math.min(quick.top, ...plots.map(({ top }) => top)),
            panelContentsFit: operationContentsFit,
            naturalRows: ['.dashboard-financial', '.dashboard-operations'].every((selector) =>
                getComputedStyle(document.querySelector(selector)).alignItems === 'start'),
            valuesAligned: cards.every((card) => close(rect(card.querySelector('.kpi-value')).bottom, rect(cards[0].querySelector('.kpi-value')).bottom)),
            wordsIntact: cards.every((card) => wordFits(card.querySelector('h3 span:last-child'))),
            tableFits: !table.getClientRects().length || rect(table).right <= work.right + 1,
        };
    });
    assert.equal(result.page, result.viewport, 'Tidak ada overflow dokumen');
    assert.equal(result.indent, '13px');
    assert.ok(result.heights.every((height) => height >= 89));
    if (desktop) {
        assert.equal(result.rows, 1, 'Enam KPI dalam satu baris');
    }
    assert.equal(result.filterBottom, 1, 'Empat segmen satu baris');
    assert.equal(result.activeColor, 'rgb(194, 65, 12)');
    assert.ok(Math.abs(result.dateWidths[0] - result.dateWidths[1]) < 1);
    assert.ok(result.filterSize && result.canvases && result.kpiFits, JSON.stringify(result));
    assert.ok(result.actionSizes && result.tableFits && result.panelContentsFit, JSON.stringify(result));
    assert.equal(result.actionRows, desktop ? 6 : 3);
    if (desktop) {
        assert.ok(result.panelRight && result.panelWidth >= 280 && result.panelWidth <= 312 && result.plotRow, JSON.stringify(result));
        assert.ok(Math.abs(result.plotWidths[0] - result.plotWidths[1]) < 1);
        assert.ok(result.panelBeyondCash && result.quickAligned && result.recentBelow && result.rightStack, JSON.stringify(result));
        assert.ok(result.valuesAligned && result.wordsIntact, JSON.stringify(result));
        assert.ok(result.operationsBelow && Math.abs(result.gap - 16) <= 1, JSON.stringify(result));
        assert.ok(result.topDelta <= 2 && result.bottomDelta <= 2 && result.operationalHeightDelta <= 2
            && result.financialHeightDelta <= 2, JSON.stringify(result));
    } else {
        assert.ok(result.panelFirst && result.naturalRows, JSON.stringify(result));
    }
    return result;
}

async function recentPresentation(page, desktop) {
    const table = page.locator('.dashboard-recent-table');
    const cards = page.locator('.dashboard-recent-cards');
    assert.equal(await table.isVisible(), desktop);
    assert.equal(await cards.isVisible(), !desktop);
    assert.equal(await page.locator('.dashboard-note:visible').count(), 5);
    assert.ok(await page.getByRole('link', { name: 'Lihat Semua', exact: true }).isVisible());
    if (!desktop) return;
    assert.deepEqual(await table.locator('th').allTextContents(),
        ['Nota', 'Tanggal (WIB)', 'Jenis', 'Pelanggan / No. Polisi', 'Total', 'Transaksi', 'Pembayaran']);
    const scroll = await table.evaluate((wrap) => {
        const required = wrap.scrollWidth > wrap.clientWidth + 1;
        wrap.scrollLeft = wrap.scrollWidth;
        const moved = wrap.scrollLeft > 0;
        wrap.scrollLeft = 0;
        return { required, moved, narrow: wrap.clientWidth < 720,
            pageFits: document.documentElement.scrollWidth === document.documentElement.clientWidth };
    });
    assert.ok(scroll.pageFits);
    if (scroll.narrow) assert.ok(scroll.required);
    if (scroll.required) assert.ok(scroll.moved);
}

async function chartDetailsLayout(page, desktop, screenshotName) {
    const details = page.locator('[data-dashboard-financial] details');
    const summaries = details.locator('summary');
    for (const summary of await summaries.all()) await summary.click();
    assert.equal(await page.locator('[data-dashboard-financial] details[open]').count(), 2);
    await layout(page, desktop);
    const fits = await details.evaluateAll((panels) => panels.every((panel) => {
        const box = (selector) => panel.parentElement.querySelector(selector).getBoundingClientRect();
        const card = panel.parentElement.getBoundingClientRect();
        return box('canvas').bottom <= box('summary').top && box('summary').bottom <= box('select').top
            && box('select').bottom <= box('dl').top && box('dl').bottom <= card.bottom;
    }));
    assert.ok(fits, 'Kanvas, kontrol rincian, dan nilai bucket tampil tanpa tumpang tindih');
    if (screenshotName) {
        await page.screenshot({ path: fileURLToPath(new URL(screenshotName, screenshots)), fullPage: true });
    }
    for (const summary of await summaries.all()) await summary.click();
    assert.equal(await page.locator('[data-dashboard-financial] details[open]').count(), 0);
    await layout(page, desktop);
    await page.evaluate(() => window.scrollTo(0, 0));
}

async function operationsPresentation(page, sizes, totals) {
    for (const [index, key] of operationKeys.entries()) {
        const panel = operation(page, key);
        assert.equal(await panel.locator('li').count(), sizes[index], key);
        assert.equal(await panel.locator('[data-operation-count]').textContent(), String(totals[index]), key);
        assert.equal(await panel.locator('.dashboard-operation-empty').isVisible(), sizes[index] === 0, key);
        assert.equal(await panel.locator('ul').isVisible(), sizes[index] > 0, key);
    }
    assert.equal(await page.getByRole('heading', { name: 'Perlu Perhatian' }).count(), 0);
}

async function operationStates(page, { desktop, width, theme, sidebar }) {
    const checks = [];
    for (const [state, sizes] of [['satu', [1, 1, 1]], ['sedikit', [2, 3, 2]], ['tepat', [3, 5, 3]], ['kosong', [0, 0, 0]]]) {
        await page.route(api, async (route) => {
            const response = await route.fetch();
            const data = await response.json();
            for (const [index, key] of operationKeys.entries()) {
                data.rincian_operasional[key].baris = data.rincian_operasional[key].baris.slice(0, sizes[index]);
                data.rincian_operasional[key].jumlah = sizes[index];
            }
            data.kpi.servis_proses = sizes[0];
            if (state === 'kosong') {
                data.transaksi_terbaru = [];
                data.grafik.komposisi_selesai = { servis: 0, retail: 0 };
                for (const key of Object.keys(data.kpi)) {
                    data.kpi[key] = typeof data.kpi[key] === 'number' ? 0 : '0.00';
                }
                for (const bucket of data.grafik.keuangan.bucket) {
                    for (const key of Object.keys(bucket.nilai)) bucket.nilai[key] = '0.00';
                }
            } else if (state === 'sedikit') {
                Object.assign(data.transaksi_terbaru[0], {
                    no_nota: 'TMS-20261213-12345678901234567890',
                    nama_pelanggan: 'Dummy Pelanggan Dengan Nama Panjang Untuk Memeriksa Tampilan Dashboard',
                    no_polisi: 'CD 1234567890 X', total: '9999999999999.99',
                });
            }
            await route.fulfill({ response, json: data });
        }, { times: 1 });
        const response = page.waitForResponse((reply) => reply.url().includes('/api/dashboard?'));
        await page.locator('[data-dashboard-refresh]').click();
        await response;
        await waitPeriod(page, month);
        await operationsPresentation(page, sizes, sizes);
        const { topDelta, bottomDelta, financialHeightDelta, operationalHeightDelta } = await layout(page, desktop);
        if (desktop) checks.push({ state, topDelta, bottomDelta, financialHeightDelta, operationalHeightDelta });
        if (state === 'kosong') {
            assert.ok(await page.locator('[data-dashboard-recent-empty]').isVisible());
            await composition(page, [0, 0]);
        }
        if (state === 'sedikit' && desktop) {
            await recentPresentation(page, true);
            const fits = await page.locator('.dashboard-recent-table tbody tr').first().evaluate((row) => {
                const fields = ['.dashboard-note', '[data-field="plate"]', '[data-field="total"]', '[data-field="payment"] .badge'];
                return Object.fromEntries(fields.map((selector) => {
                    const range = document.createRange();
                    const label = row.querySelector(selector).lastChild;
                    range.selectNodeContents(label);
                    return [selector, range.getClientRects().length];
                }));
            });
            assert.ok(Object.values(fits).every((lines) => lines === 1),
                'Nota, nomor polisi, nominal, dan status tidak terpotong: ' + JSON.stringify(fits));
        }
        if ([1242, 390].includes(width) && ['sedikit', 'kosong'].includes(state)) {
            await page.screenshot({ path: fileURLToPath(new URL(`${width}-${theme}-${sidebar}-${state}.png`, screenshots)), fullPage: true });
        }
    }
    await page.locator('[data-dashboard-refresh]').click();
    await waitPeriod(page, month);
    await operationsPresentation(page, [3, 5, 3], [4, 6, 6]);
    return checks;
}

async function quickActions(context, base, pointer = false) {
    const page = await context.newPage();
    page.setDefaultTimeout(12_000);
    const checks = [
        ['Servis Baru', '/transaksi/servis/baru', '[data-transaction-pos="servis"]'],
        ['Retail Baru', '/transaksi/retail/baru', '[data-transaction-pos="retail"]'],
        ['Stok Masuk', '/persediaan#stok-masuk', '#inventory-receipt-dialog[open]', '/persediaan/formulir'],
        ['Stok Keluar', '/persediaan#stok-keluar', '#inventory-issue-dialog[open]', '/persediaan/keluar/formulir'],
        ['Pengeluaran', '/pengeluaran#tambah', '#expense-dialog[open]', '/pengeluaran/formulir'],
        ['Pengingat Servis', '/pengingat-servis', '[data-reminder-summary]'],
    ];
    try {
        for (const [label, path, target, endpoint] of checks) {
            await page.goto(base + '/dashboard');
            const actions = page.locator('.dashboard-quick a');
            assert.deepEqual(await actions.allTextContents().then((labels) => labels.map((text) => text.trim())),
                checks.map(([name]) => name));
            const formResponse = endpoint && page.waitForResponse((response) => response.url() === base + endpoint
                && response.request().method() === 'POST');
            const action = page.locator('.dashboard-quick').getByRole('link', { name: label, exact: true });
            if (pointer) await action.click();
            else await action.press('Enter');
            await page.waitForURL(base + path);
            await page.locator(target).waitFor();
            if (formResponse) {
                assert.equal((await formResponse).status(), 200);
                if (label !== 'Pengeluaran') {
                    await page.locator(`${target} fieldset:enabled`).waitFor();
                    if (label === 'Stok Keluar') assert.ok(await page.locator(`${target} button[type="submit"]`).isDisabled());
                } else {
                    await page.locator('#expense-form').waitFor();
                }
                const close = page.locator(target).getByRole('button', { name: 'Tutup dialog' });
                if (pointer) await close.click();
                else await close.press('Space');
                await page.locator(target).waitFor({ state: 'detached', timeout: 5_000 });
                const dialog = target.slice(1, target.indexOf('['));
                await page.locator(`[data-open-dialog="${dialog}"]:focus`).waitFor();
                await page.goto(base + '/dashboard');
                const directForm = page.waitForResponse((response) => response.url() === base + endpoint
                    && response.request().method() === 'POST');
                await page.goto(base + path);
                assert.equal((await directForm).status(), 200);
                await page.locator(target).waitFor();
                await page.locator(target).getByRole('button', { name: 'Batal', exact: true }).click();
                await page.locator(target).waitFor({ state: 'detached' });
                await page.locator(`[data-open-dialog="${dialog}"]:focus`).waitFor();
            }
            if (pointer) console.log(`[PASS] Akses Cepat ${label}`);
        }
    } finally {
        await page.close();
    }
}

async function detailLinks(context, base) {
    const page = await context.newPage();
    try {
        for (const [selector, expected, target] of [
            ['[data-dashboard-all]', '/transaksi', '#transaction-filters'],
            ['[data-dashboard-operation="servis_proses"] .dashboard-operation-link',
                '/transaksi?jenis=servis&status_transaksi=proses', '#transaction-filters'],
            ['[data-dashboard-operation="stok_perlu_restok"] .dashboard-operation-link', '/suku-cadang', '#sparepart-filters'],
            ['[data-dashboard-operation="pengingat_servis"] .dashboard-operation-link', '/pengingat-servis', '[data-reminder-summary]'],
            ['[data-dashboard-operation="servis_proses"] .dashboard-operation-name a', /\/transaksi\/detail\?id_transaksi=\d+$/, '.page-header'],
            ['.dashboard-note:visible', /\/transaksi\/detail\?id_transaksi=\d+$/, '.page-header'],
            ['.dashboard-header a', '/transaksi/baru', '.page-header'],
        ]) {
            await page.goto(base + '/dashboard');
            const link = page.locator(selector).first();
            await link.click();
            await page.waitForURL(typeof expected === 'string' ? base + expected : expected);
            await page.locator(target).waitFor();
            if (typeof expected === 'string' && expected.includes('status_transaksi')) {
                assert.equal(await page.locator('#transaction-filters [name="jenis"]').inputValue(), 'servis');
                assert.equal(await page.locator('#transaction-filters [name="status_transaksi"]').inputValue(), 'proses');
            }
        }
    } finally {
        await page.close();
    }
}

async function tooltip(page, group, bucket) {
    const canvas = page.locator(`[data-dashboard-financial="${group}"] canvas`);
    await canvas.scrollIntoViewIfNeeded();
    const point = await canvas.evaluate((el, index) => {
        const chart = Chart.getChart(el);
        return { x: chart.scales.x.getPixelForValue(index), y: chart.chartArea.top + 12 };
    }, bucket);
    if (await page.evaluate(() => navigator.maxTouchPoints > 0)) {
        await canvas.tap({ position: point });
    } else {
        await canvas.hover({ position: point });
    }
    await page.waitForFunction(([key, index]) => {
        const chart = Chart.getChart(document.querySelector(`[data-dashboard-financial="${key}"] canvas`));
        return chart.tooltip?.dataPoints?.[0]?.dataIndex === index && chart.tooltip.opacity > 0;
    }, [group, bucket]);
    return canvas.evaluate((el) => Chart.getChart(el).tooltip.body.flatMap(({ lines }) => lines));
}

async function testPeriods(page, base, today) {
    await choosePeriod(page, 'hari_ini');
    await waitPeriod(page, [today, today]);
    const monday = new Date(today);
    monday.setUTCDate(monday.getUTCDate() - (monday.getUTCDay() + 6) % 7);
    await choosePeriod(page, 'minggu');
    await waitPeriod(page, [monday.toISOString().slice(0, 10), today]);
    await choosePeriod(page, 'bulan');
    await waitPeriod(page, [today.slice(0, 8) + '01', today]);
    assert.equal(await metrics(page).nth(3).textContent(), 'Rp40,50');
    await choosePeriod(page, 'kustom');
    await page.locator('#dashboard-akhir').fill('');
    await page.locator('#dashboard-awal').fill(month[0]);
    assert.equal(await page.locator('#dashboard-date-error').isVisible(), true);
    await page.locator('#dashboard-akhir').fill(month[1]);
    await waitPeriod(page, month);
    const cases = [
        ['2024-01-01', '2024-01-31', 'harian', 31, [0, 0]],
        ['2024-01-01', '2024-02-01', 'bulanan', 2, [0, 0]],
        ['2023-12-20', '2024-12-19', 'bulanan', 13, [1, 3]],
        ['2024-02-02', '2024-02-02', 'harian', 1, [0, 1]],
        ['2024-02-29', '2024-02-29', 'harian', 1, [1, 0]],
        ['2020-02-01', '2020-02-29', 'harian', 29, [0, 0]],
    ];
    for (const [first, last, granularity, buckets, breakdown] of cases) {
        await setPeriod(page, first, last);
        await waitPeriod(page, [first, last]);
        assert.match(await page.locator('[data-bucket-caption]').first().textContent(), new RegExp(granularity));
        assert.equal(await page.locator('#dashboard-performance-bucket option').count(), buckets);
        await composition(page, breakdown);
    }
    assert.deepEqual(await metrics(page).allTextContents(), ['Rp0', 'Rp0', 'Rp0', 'Rp0', '4', '0']);
    await operationsPresentation(page, [3, 5, 3], [4, 6, 6]);
    assert.equal(await page.locator('.dashboard-note:visible').count(), 5);

    const requests = [];
    const capture = (request) => { if (request.url().startsWith(base + '/api/dashboard?')) requests.push(request.url()); };
    page.on('request', capture);
    const tomorrow = new Date(Date.parse(today) + 86_400_000).toISOString().slice(0, 10);
    for (const [first, last, message] of [
        ['2023-12-20', '2024-12-20', /366 hari/],
        ['2024-02-02', '2024-02-01', /sejak tanggal awal/],
        [today, tomorrow, /sampai hari ini/],
    ]) {
        await setPeriod(page, first, last);
        assert.match(await page.locator('#dashboard-date-error').textContent(), message);
        assert.equal(await page.locator('[data-dashboard-content]').isVisible(), false);
        assert.equal(await page.evaluate(() => Object.keys(Chart.instances).length), 0);
    }
    assert.deepEqual(requests, []);
    page.off('request', capture);

    await setPeriod(page, '2025-01-01', '2025-02-01');
    await waitPeriod(page, ['2025-01-01', '2025-02-01']);
    assert.equal(await metrics(page).nth(1).textContent().then((value) => value.startsWith('−')), true);
    await setPeriod(page, '2025-01-01', '2025-01-01');
    await waitPeriod(page, ['2025-01-01', '2025-01-01']);
    assert.equal(await metrics(page).nth(1).textContent(), negative);
    assert.ok((await tooltip(page, 'performance', 0)).includes('Laba Bersih Sederhana: ' + negative));
    assert.ok((await tooltip(page, 'cash', 0)).includes('Biaya Operasional: ' + positive));
    await page.locator('[data-dashboard-financial="cash"] summary').click();
    assert.ok((await page.locator('[data-dashboard-financial="cash"] dl').textContent()).includes(positive));
    await page.locator('[data-dashboard-financial="cash"] summary').click();

    await setPeriod(page, ...month);
    await waitPeriod(page, month);
    const sums = await page.evaluate(() => [...document.querySelectorAll('[data-dashboard-financial] canvas')].flatMap((canvas) =>
        Chart.getChart(canvas).data.datasets.map(({ decimals }) => decimals.reduce((sum, value) =>
            sum + BigInt(value.replace('.', '')), 0n).toString())));
    assert.deepEqual(sums, ['33145', '16370', '7745', '23870', '3940', '20000']);
    const zeros = await tooltip(page, 'performance', 16);
    assert.deepEqual(zeros, ['Omzet: Rp0', 'HPP: Rp0', 'Laba Bersih Sederhana: Rp0']);
    const comparison = await page.evaluate(async () => {
        const response = await fetch('/api/laporan?awal=2024-02-01&akhir=2024-02-29', { headers: { Accept: 'application/json' } });
        const { ringkasan: r } = await response.json();
        return [r.pendapatan.total, r.laba_rugi.laba_bersih, r.arus_kas.kas_masuk, r.piutang.piutang.saldo];
    });
    assert.deepEqual(comparison, ['331.45', '77.45', '238.70', '160.80']);
}

async function requestsAndRetry(page, today, context, base) {
    let release;
    const gate = new Promise((resolve) => { release = resolve; });
    await page.route(api, async (route) => {
        if (!route.request().url().includes('periode=hari_ini')) return route.continue();
        const response = await route.fetch();
        const data = await response.json();
        data.rincian_operasional.servis_proses = { jumlah: 0, baris: [], url: '/transaksi' };
        await gate;
        await route.fulfill({ response, json: data });
    });
    // Simulate a response that arrives despite cancellation.
    await page.evaluate(() => {
        const original = window.fetch;
        window.fetch = async (url, options) => {
            if (!String(url).includes('periode=hari_ini')) return original(url, options);
            const response = await original(url, { ...options, signal: undefined });
            await response.clone().json();
            document.documentElement.dataset.deliveredPeriod = 'hari_ini';
            return response;
        };
    });
    try {
        await choosePeriod(page, 'hari_ini');
        await page.locator('[data-dashboard-loading]').waitFor();
        assert.equal(await page.locator('[data-dashboard-loading]').isVisible(), true);
        assert.equal(await page.locator('[data-dashboard-content]').isVisible(), false);
        await choosePeriod(page, 'bulan');
        const current = [today.slice(0, 8) + '01', today];
        await waitPeriod(page, current);
        release();
        await page.waitForFunction(() => document.documentElement.dataset.deliveredPeriod === 'hari_ini');
        const currentRange = await page.locator(scope).textContent();
        assert.equal(currentRange, rangeText(current));
        await operationsPresentation(page, [3, 5, 3], [4, 6, 6]);
    } finally {
        release();
        await page.unroute(api);
    }

    await setPeriod(page, ...month);
    await waitPeriod(page, month);
    await page.route(api, (route) => route.fulfill({ status: 503, body: 'Uji layanan gagal' }), { times: 1 });
    await page.locator('[data-dashboard-refresh]').click();
    await page.locator('[data-dashboard-error]').waitFor();
    assert.equal(await page.locator('[data-dashboard-content]').isVisible(), false);
    assert.equal(await page.evaluate(() => Object.keys(Chart.instances).length), 0);
    const retry = page.waitForRequest((request) => request.url().includes('awal=2024-02-01&akhir=2024-02-29'));
    await page.locator('[data-dashboard-retry]').click();
    await retry;
    await waitPeriod(page, month);
    assert.deepEqual(await metrics(page).allTextContents(), expectedKpi);
    const markup = '<b data-audit-markup>Dummy &amp; Snapshot</b>';
    await page.route(api, async (route) => {
        const response = await route.fetch();
        const data = await response.json();
        data.transaksi_terbaru[0].nama_pelanggan = markup;
        data.rincian_operasional.servis_proses.baris[0].nama_pelanggan = markup;
        data.rincian_operasional.stok_perlu_restok.baris[0].nama_sparepart = markup;
        data.rincian_operasional.pengingat_servis.baris[0].nama_pemilik_sekarang = markup;
        await route.fulfill({ response, json: data });
    }, { times: 1 });
    await page.locator('[data-dashboard-refresh]').click();
    await waitPeriod(page, month);
    assert.equal(await page.locator('[data-audit-markup]').count(), 0);
    assert.equal(await page.locator('[data-field="customer"]:visible').first().textContent(), markup);
    for (const key of operationKeys) {
        assert.equal(await operation(page, key).locator('.dashboard-operation-name').first().textContent(), markup);
    }
    await page.route(api, async (route) => {
        const response = await route.fetch();
        const data = await response.json();
        data.transaksi_terbaru = [];
        await route.fulfill({ response, json: data });
    }, { times: 1 });
    await page.locator('[data-dashboard-refresh]').click();
    await page.locator('[data-dashboard-recent-empty]').waitFor();
    assert.equal(await page.locator('.dashboard-note:visible').count(), 0);
    await waitPeriod(page, month);
    await context.clearCookies();
    await page.locator('[data-dashboard-refresh]').click();
    await page.waitForURL(base + '/login');
}

export async function dashboardBrowserTests({ base, cookie, php, root, tag, actionsOnly = false }) {
    const fixture = spawn(php, ['tests/dashboard.php', tag, '--browser'], {
        cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true,
    });
    let output = '';
    let errors = '';
    const exited = new Promise((resolve, reject) => {
        fixture.once('error', reject);
        fixture.once('close', resolve);
    });
    const ready = new Promise((resolve) => fixture.stdout.on('data', (data) => {
        output += data;
        const match = output.match(/^READY (.+)\r?\n/m);
        if (match) resolve(JSON.parse(match[1]));
    }));
    fixture.stderr.on('data', (data) => { errors += data; });
    let browser;
    try {
        const ids = await Promise.race([ready, exited.then(() => { throw new Error(errors || 'Fixture berhenti sebelum siap.'); })]);
        const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
            : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
        const { chromium } = await import(library.href);
        browser = await chromium.launch({
            executablePath: process.env.TMS_CHROME_PATH
                ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
            headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
        });
        await mkdir(screenshots, { recursive: true });
        console.log(`[Chrome] ${browser.version()}`);
        if (actionsOnly) {
            const context = await browser.newContext({ viewport: { width: 1440, height: 1024 } });
            try {
                const delimiter = cookie.indexOf('=');
                await context.addCookies([{ name: cookie.slice(0, delimiter), value: cookie.slice(delimiter + 1), url: base }]);
                await quickActions(context, base, true);
            } finally {
                await context.close();
            }
            return;
        }
        for (const [width, height] of dimensions) {
            for (const theme of ['light', 'dark']) {
                const desktop = width >= 1024;
                const context = await browser.newContext({
                    viewport: { width, height }, colorScheme: theme, isMobile: width === 390,
                    deviceScaleFactor: width === 1366 ? 1.25 : 1,
                    hasTouch: !desktop, timezoneId: 'Pacific/Honolulu',
                });
                try {
                    const delimiter = cookie.indexOf('=');
                    await context.addCookies([{ name: cookie.slice(0, delimiter), value: cookie.slice(delimiter + 1), url: base }]);
                    const page = await context.newPage();
                    page.setDefaultTimeout(12_000);
                    const failures = [];
                    page.on('pageerror', (error) => failures.push(error.message));
                    page.on('console', (message) => {
                        if (message.type() === 'error' && !/status of (?:401|503)/.test(message.text())) failures.push(message.text());
                    });
                    if (width === 1440 && theme === 'light') {
                        let release;
                        const gate = new Promise((resolve) => { release = resolve; });
                        await page.route(api, async (route) => {
                            await gate;
                            await route.continue();
                        }, { times: 1 });
                        try {
                            await page.goto(base + '/dashboard');
                            await page.locator('[data-dashboard-loading]').waitFor();
                            assert.equal(await page.locator('[data-dashboard-content]').isVisible(), false);
                        } finally {
                            release();
                        }
                    } else {
                        await page.goto(base + '/dashboard');
                    }
                    const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta', dateStyle: 'short' }).format(new Date());
                    await waitPeriod(page, [today.slice(0, 8) + '01', today]);
                    assert.equal(await periodInput(page, 'bulan').isChecked(), true);
                    assert.equal(await page.locator('.page-header').getByRole('button', { name: 'Muat Ulang' }).count(), 1);
                    assert.equal(await page.locator('#dashboard-akhir').getAttribute('max'), today);
                    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    assert.equal(await page.locator('.bottom-navigation').isVisible(), !desktop);
                    if (width === 390) {
                        await page.screenshot({ path: fileURLToPath(new URL(`390-${theme}-bulan.png`, screenshots)) });
                    }

                    await setPeriod(page, ...month);
                    await waitPeriod(page, month);
                    assert.deepEqual(await metrics(page).allTextContents(), expectedKpi);
                    await composition(page, [1, 3]);
                    if (width === 1440) {
                        const card = page.locator('[aria-labelledby="dashboard-composition-title"]');
                        await card.screenshot({ path: fileURLToPath(new URL(`${theme}-berisi.png`, screenshots)) });
                        for (const [day, expected] of [['2024-02-29', [1, 0]], ['2024-02-02', [0, 1]], ['2020-02-01', [0, 0]]]) {
                            await setPeriod(page, day, day);
                            await waitPeriod(page, [day, day]);
                            await composition(page, expected);
                        }
                        await card.screenshot({ path: fileURLToPath(new URL(`${theme}-kosong.png`, screenshots)) });
                        await setPeriod(page, ...month);
                        await waitPeriod(page, month);
                        await composition(page, [1, 3]);
                        await page.evaluate(() => window.scrollTo(0, 0));
                    }
                    const recent = page.locator('.dashboard-note:visible');
                    assert.equal(await recent.count(), 5);
                    for (const [index, id] of ids.entries()) {
                        assert.equal(await recent.nth(index).getAttribute('href'), `/transaksi/detail?id_transaksi=${id}`);
                    }
                    assert.match(await page.locator('[data-field="customer"]:visible').first().textContent(), /Dummy snapshot/);
                    assert.match(await page.locator('[data-field="plate"]:visible').first().textContent(), /BM 0 ZZ/);
                    assert.match(await page.locator('[data-field="total"]:visible').first().textContent(), /Rp20,25/);
                    assert.equal(await page.locator('[data-field="customer"]:visible').nth(1).textContent(), 'Tanpa Pelanggan');
                    assert.deepEqual((await page.locator('[data-field="status"]:visible').allTextContents()).map((v) => v.trim()),
                        ['Proses', 'Selesai', 'Batal', 'Proses', 'Proses']);
                    assert.equal((await page.locator('[data-field="payment"]:visible').first().textContent()).trim(), 'Belum Bayar');
                    await operationsPresentation(page, [3, 5, 3], [4, 6, 6]);
                    assert.match(await operation(page, 'servis_proses').locator('li').first().textContent(), /Dummy Pelanggan.*D 1234 XA.*Rp9\.999\.999\.999\.999,99.*Proses/s);
                    assert.match(await operation(page, 'stok_perlu_restok').locator('ul').textContent(), /0 unit.*Habis.*Dummy Kit Suku Cadang.*1 unit.*Menipis/s);
                    assert.deepEqual((await operation(page, 'pengingat_servis').locator('.badge').allTextContents()).map((value) => value.trim()),
                        ['Lewat Jatuh Tempo', 'Jatuh Tempo Hari Ini', 'Akan Jatuh Tempo']);
                    assert.match(await operation(page, 'pengingat_servis').locator('li').last().textContent(), /Dummy Motor Model Kendaraan Panjang · D 1234 XA/);
                    assert.equal(await operation(page, 'pengingat_servis').locator('a').count(), 1);
                    assert.equal(await page.locator('[data-dashboard-all]').getAttribute('href'), '/transaksi');
                    assert.equal(await page.locator('.page-header a').getAttribute('href'), '/transaksi/baru');
                    const alignment = [];
                    const expanded = await layout(page, desktop);
                    if (desktop) {
                        alignment.push({ sidebar: 'expanded', state: 'penuh', topDelta: expanded.topDelta, bottomDelta: expanded.bottomDelta,
                            financialHeightDelta: expanded.financialHeightDelta, operationalHeightDelta: expanded.operationalHeightDelta });
                    }
                    await recentPresentation(page, desktop);
                    await page.screenshot({ path: fileURLToPath(new URL(`${width}-${theme}-expanded.png`, screenshots)), fullPage: true });
                    await chartDetailsLayout(page, desktop, [1242, 390].includes(width) ? `${width}-${theme}-rincian.png` : undefined);
                    const expandedChecks = await operationStates(page, { desktop, width, theme, sidebar: desktop ? 'expanded' : 'mobile' });
                    alignment.push(...expandedChecks.map((check) => ({ sidebar: 'expanded', ...check })));
                    if (desktop) {
                        const documentStart = await page.evaluate(() => performance.timeOrigin);
                        await page.locator('#sidebar-toggle').click();
                        assert.equal(await page.locator('html').getAttribute('data-sidebar'), 'collapsed');
                        const collapsed = await layout(page, true);
                        alignment.push({ sidebar: 'collapsed', state: 'penuh', topDelta: collapsed.topDelta, bottomDelta: collapsed.bottomDelta,
                            financialHeightDelta: collapsed.financialHeightDelta, operationalHeightDelta: collapsed.operationalHeightDelta });
                        await recentPresentation(page, true);
                        await page.screenshot({ path: fileURLToPath(new URL(`${width}-${theme}-collapsed.png`, screenshots)), fullPage: true });
                        await chartDetailsLayout(page, true);
                        const collapsedChecks = await operationStates(page, { desktop, width, theme, sidebar: 'collapsed' });
                        alignment.push(...collapsedChecks.map((check) => ({ sidebar: 'collapsed', ...check })));
                        await page.locator('#sidebar-toggle').click();
                        assert.equal(await page.locator('html').getAttribute('data-sidebar'), 'expanded');
                        await recentPresentation(page, true);
                        await page.locator('#sidebar-toggle').click();
                        assert.equal(await page.locator('html').getAttribute('data-sidebar'), 'collapsed');
                        await recentPresentation(page, true);
                        assert.equal(await page.evaluate(() => performance.timeOrigin), documentStart);
                        await page.locator('#sidebar-toggle').click();
                        await page.getByRole('button', { name: 'Muat Ulang' }).hover();
                        assert.ok(await page.locator('.dashboard-refresh-tooltip').isVisible());
                        await periodInput(page, 'kustom').focus();
                        await page.keyboard.press('ArrowLeft');
                        assert.ok(await periodInput(page, 'bulan').isChecked());
                        await page.keyboard.press('ArrowRight');
                        await waitPeriod(page, month);
                        await page.keyboard.press('Tab');
                        assert.equal(await page.locator(':focus').getAttribute('id'), 'dashboard-awal');
                        await page.locator('#dashboard-akhir').focus();
                        for (let step = 0; step < 5; step++) {
                            await page.keyboard.press('Tab');
                            if (await page.locator('.kpi-icon:focus').count()) break;
                        }
                        assert.equal(await page.locator(':focus').getAttribute('aria-expanded'), 'true');
                        await page.keyboard.press('Escape');
                        assert.equal(await page.locator(':focus').getAttribute('aria-expanded'), 'false');
                    } else {
                        await page.evaluate(() => { document.documentElement.dataset.sidebar = 'collapsed'; });
                        await layout(page, false);
                        assert.ok(await page.locator('.bottom-navigation').isVisible());
                        await page.screenshot({ path: fileURLToPath(new URL(`${width}-${theme}-collapsed.png`, screenshots)), fullPage: true });
                        await page.evaluate(() => { document.documentElement.dataset.sidebar = 'expanded'; });
                    }
                    assert.ok((await tooltip(page, 'performance', 28)).includes('Omzet: Rp170,55'));
                    if (theme === 'light') {
                        await setPeriod(page, '2025-01-01', '2025-01-01');
                        await waitPeriod(page, ['2025-01-01', '2025-01-01']);
                        assert.equal(await metrics(page).nth(1).textContent(), negative);
                        await layout(page, desktop);
                    }
                    if (width === 1440 && theme === 'light') {
                        await setPeriod(page, ...month);
                        await waitPeriod(page, month);
                        await page.setViewportSize({ width: 1242, height: 800 });
                        await layout(page, true);
                        await page.screenshot({ path: fileURLToPath(new URL('1242-css-px-light-expanded.png', screenshots)), fullPage: true });
                        await page.setViewportSize({ width, height });
                        const doughnut = page.locator('#dashboard-composition');
                        await doughnut.scrollIntoViewIfNeeded();
                        const segment = await doughnut.evaluate((canvas) => Chart.getChart(canvas).getDatasetMeta(0).data[0].getCenterPoint());
                        await doughnut.hover({ position: segment });
                        await page.waitForFunction(() => {
                            const { tooltip } = Chart.getChart(document.querySelector('#dashboard-composition'));
                            return tooltip?.opacity > 0 && tooltip.body[0].lines.includes('Servis: 1 nota');
                        });
                        await quickActions(context, base);
                        await detailLinks(context, base);
                        await testPeriods(page, base, today);
                        for (const trigger of ['#theme-toggle', '[data-dashboard-refresh]']) {
                            await page.evaluate(() => { window.chartsBeforeUpdate = Object.values(Chart.instances); });
                            await page.locator(trigger).click();
                            await waitPeriod(page, month);
                            await page.waitForFunction(() => window.chartsBeforeUpdate.every((chart) => chart.canvas === null && chart.ctx === null));
                            await page.evaluate(() => { delete window.chartsBeforeUpdate; });
                            await composition(page, [1, 3]);
                        }
                        assert.equal(await page.locator('html').getAttribute('data-theme'), 'dark');
                        const beforeResize = await page.evaluate(() => Object.keys(Chart.instances));
                        await page.setViewportSize({ width: 1130, height: 900 });
                        await page.waitForFunction(() => {
                            const canvas = document.querySelector('[data-dashboard-financial] canvas');
                            return Math.abs(Chart.getChart(canvas).width - canvas.parentElement.clientWidth) < 2;
                        });
                        assert.deepEqual(await page.evaluate(() => Object.keys(Chart.instances)), beforeResize);
                        await composition(page, [1, 3]);
                        const detail = await page.request.get(base + await recent.first().getAttribute('href'));
                        assert.equal(detail.status(), 200);
                        await requestsAndRetry(page, today, context, base);
                    }
                    assert.deepEqual(failures, []);
                    if (desktop) console.log('[ALIGN] ' + JSON.stringify({ width, theme, samples: alignment }));
                    console.log(`[PASS] Dashboard ${width}×${height} ${theme}${desktop ? ' sidebar expanded/collapsed' : ' kartu dan navigasi mobile'}`);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        try {
            await browser?.close();
        } finally {
            fixture.stdin.end('\n');
            assert.equal(await exited, 0, errors || output);
            console.log(output.split(/\r?\n/).filter((line) => line.startsWith('[PASS]')).join('\n'));
        }
    }
}

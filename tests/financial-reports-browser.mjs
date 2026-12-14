import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const directory = new URL('../storage/ui-testing/financial-reports/', import.meta.url);
const dimensions = [[1440, 1024], [1366, 768], [768, 1024], [390, 844]];
const api = '**/api/laporan?*';
const panel = '#report-panel';
const february = ['2024-02-01', '2024-02-29'];
const money = (page) => page.locator(`${panel} .kpi-value`);
const kpiExpected = new Map([
    ['Ringkasan', ['Rp331,45', 'Rp77,45', 'Rp38,70']],
    ['Persediaan', ['6', 'Rp131,40', 'Rp50,50']],
    ['Pendapatan', ['Rp331,45', 'Rp170,55', 'Rp160,90']],
    ['Pengeluaran', ['Rp39,40', '3']],
    ['Arus Kas', ['Rp238,70', 'Rp200', 'Rp38,70']],
    ['Piutang', ['Rp160,80', '2', 'Rp45,50']],
    ['Laba Rugi', ['Rp331,45', 'Rp167,75', 'Rp77,45']],
]);

async function reportChrome() {
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    return chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
}

export async function financialReportBrowserTests({ base, cookie, php, root, tag }) {
    const fixture = spawn(php, ['tests/financial-reports.php', tag, '--browser'], {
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
        if (output.includes('READY')) resolve();
    }));
    fixture.stderr.on('data', (data) => { errors += data; });
    let browser;
    try {
        await Promise.race([ready, exited.then(() => { throw new Error(errors || 'Fixture berhenti sebelum siap.'); })]);
        browser = await reportChrome();
        await mkdir(directory, { recursive: true });
        console.log(`[Chrome] ${browser.version()}`);
        for (const [width, height] of dimensions) {
            for (const theme of ['light', 'dark']) {
                const desktop = width >= 1024;
                const context = await browser.newContext({
                    viewport: { width, height }, colorScheme: theme, isMobile: width === 390, hasTouch: !desktop,
                });
                try {
                    const [name, value] = cookie.split('=');
                    await context.addCookies([{ name, value, url: base }]);
                    const page = await context.newPage();
                    const failures = [];
                    const methods = new Set();
                    page.on('pageerror', (error) => failures.push(error.message));
                    page.on('request', (request) => {
                        if (request.url().startsWith(`${base}/api/laporan`)) methods.add(request.method());
                    });
                    await page.goto(base + '/dashboard');
                    if (!desktop) await page.getByRole('button', { name: 'Menu', exact: true }).click();
                    const navigation = page.locator(desktop ? '#desktop-sidebar' : '#mobile-drawer');
                    const link = navigation.getByRole('link', { name: 'Laporan', exact: true });
                    await link.click();
                    await page.waitForURL(base + '/laporan');
                    await waitContent(page);
                    assert.equal(await navigation.locator('a[href="/laporan"]').getAttribute('aria-current'), 'page');
                    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    const today = new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Jakarta', dateStyle: 'short' }).format(new Date());
                    assert.equal(await page.locator('#report-awal').inputValue(), today.slice(0, 8) + '01');
                    assert.equal(await page.locator('#report-akhir').inputValue(), today);
                    assert.deepEqual(await page.getByRole('tab').allTextContents().then((text) => text.map((label) => label.trim())),
                        ['Ringkasan', 'Transaksi', 'Persediaan', 'Pendapatan', 'Pengeluaran', 'Arus Kas', 'Piutang', 'Laba Rugi']);
                    await setPeriod(page, ...february);
                    for (const [tab, expected] of kpiExpected) {
                        await select(page, tab);
                        assert.deepEqual(await money(page).allTextContents(), expected, tab);
                        await layout(page, desktop);
                        if (desktop) {
                            await page.locator('#sidebar-toggle').click();
                            await layout(page, true);
                            await page.locator('#sidebar-toggle').click();
                        }
                    }
                    await select(page, 'Transaksi');
                    assert.equal(await page.locator('[data-page-summary]').textContent(), '1–7 dari 7 hasil');
                    await layout(page, desktop);
                    if (desktop) {
                        await page.locator('#sidebar-toggle').click();
                        await layout(page, true);
                        await page.locator('#sidebar-toggle').click();
                    }
                    await select(page, 'Piutang');
                    await page.locator('#report-detail-type').selectOption('proses');
                    await waitDetail(page, '1–2 dari 2 hasil');
                    const unavailable = page.locator('.report-summary').getByRole('button', { name: 'Tagihan historis tidak tersedia' }).first();
                    if (desktop) {
                        await unavailable.focus();
                        await page.keyboard.press('Tab');
                        const focused = page.locator('button:focus');
                        assert.equal(await focused.getAttribute('aria-expanded'), 'true');
                        await page.keyboard.press('Escape');
                        assert.equal(await focused.getAttribute('aria-expanded'), 'false');
                    } else {
                        await unavailable.tap();
                        assert.equal(await unavailable.getAttribute('aria-expanded'), 'true');
                        await page.locator('#report-detail-title').tap();
                        assert.equal(await unavailable.getAttribute('aria-expanded'), 'false');
                    }
                    assert.equal(await unavailable.textContent(), '—');
                    await page.screenshot({ path: fileURLToPath(new URL(`piutang-${width}-${theme}.png`, directory)) });
                    await select(page, 'Pengeluaran');
                    await setPeriod(page, '2025-01-01', '2025-01-01');
                    const total = 'Rp10.239.999.999.999.989,77';
                    assert.deepEqual(await money(page).allTextContents(), [total, '1.025']);
                    await layout(page, desktop);
                    if (desktop) {
                        await page.locator('#sidebar-toggle').click();
                        await layout(page, true);
                        await page.locator('#sidebar-toggle').click();
                    }
                    await page.screenshot({ path: fileURLToPath(new URL(`nominal-${width}-${theme}.png`, directory)) });
                    if (width === 1366 && theme === 'light') await interactions(page, today);
                    assert.deepEqual([...methods], ['GET']);
                    assert.deepEqual(failures, []);
                    console.log(`[PASS] Chrome ${width}×${height} ${theme} — delapan tab, angka fixture, layout, tooltip dan nominal besar`);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser?.close();
        fixture.stdin.end('\n');
        assert.equal(await exited, 0, output + errors);
        console.log(output.replace('READY\n', '').trim());
    }
}

export async function financialIntegrationBrowserTest({ base, cookie, period }) {
    const browser = await reportChrome();
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 1024 } });
        const [name, value] = cookie.split('=');
        await context.addCookies([{ name, value, url: base }]);
        const page = await context.newPage();
        await page.goto(base + '/laporan');
        await waitContent(page);
        await setPeriod(page, ...period);
        const amounts = [
            ['Ringkasan', ['Rp1.050.000', 'Rp600.000', 'Rp400.000']],
            ['Persediaan', ['4', 'Rp200.000', 'Rp0']],
            ['Pendapatan', ['Rp1.050.000', 'Rp750.000', 'Rp300.000']],
            ['Pengeluaran', ['Rp150.000', '1']],
            ['Arus Kas', ['Rp1.050.000', 'Rp650.000', 'Rp400.000']],
            ['Piutang', ['Rp0', '0', 'Rp0']],
            ['Laba Rugi', ['Rp1.050.000', 'Rp750.000', 'Rp600.000']],
        ];
        for (const [tab, expected] of amounts) {
            await select(page, tab);
            assert.deepEqual(await money(page).allTextContents(), expected, tab);
        }
        const cost = page.locator('.report-summary dl > div').filter({ hasText: 'Kurangi HPP FIFO transaksi selesai' });
        assert.equal(await cost.locator('dd').textContent(), 'Rp300.000');
        await select(page, 'Pengeluaran');
        await waitDetail(page, '1–1 dari 1 hasil');
        const expenses = page.locator('[data-detail-result] table tbody');
        assert.equal(await expenses.getByText('Listrik <b>Dummy</b>', { exact: true }).count(), 1);
        assert.equal(await expenses.locator('b').count(), 0);
        await select(page, 'Transaksi');
        await waitDetail(page, '1–2 dari 2 hasil');
        const notes = page.locator('[data-detail-result] table tbody');
        assert.equal(await notes.getByText('Rp750.000', { exact: true }).count(), 2);
        assert.equal(await notes.getByText('Rp300.000', { exact: true }).count(), 2);
        assert.equal(await notes.getByText(/Dummy <b>Integrasi<\/b>$/).count(), 1);
        assert.equal(await notes.locator('b').count(), 0);
        console.log('[PASS] Chrome: angka end-to-end delapan tab dan escaping teks dari endpoint bisnis');
    } finally {
        await browser.close();
    }
}

async function waitContent(page) {
    await page.locator('[data-report-content]').waitFor({ state: 'visible' });
    await page.locator('[data-report-state]').waitFor({ state: 'hidden' });
}

async function waitDetail(page, summary) {
    await page.waitForFunction((text) => {
        const element = document.querySelector('[data-page-summary]');
        return element.getClientRects().length && element.textContent === text
            && !document.querySelector('[data-detail-result] [role="status"]');
    }, summary);
}

async function select(page, tab) {
    await page.getByRole('tab', { name: tab, exact: true }).click();
    await waitContent(page);
}

async function setPeriod(page, first, last) {
    const oldEnd = await page.locator('#report-akhir').inputValue();
    const fields = first > oldEnd ? [['akhir', last], ['awal', first]] : [['awal', first], ['akhir', last]];
    for (const [key, value] of fields) await page.locator('#report-' + key).fill(value);
    await waitContent(page);
}

async function layout(page, desktop) {
    const measures = await page.evaluate(async () => {
        await document.fonts.ready;
        const top = (el) => el.getBoundingClientRect().top;
        const controls = [...document.querySelectorAll('#report-period input, #report-period button')];
        const cards = [...document.querySelectorAll('[data-report-kpis] .kpi')];
        return {
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            filters: new Set(controls.map(top)).size,
            heights: controls.map((el) => el.getBoundingClientRect().height),
            fonts: controls.map((el) => getComputedStyle(el).fontSize),
            cardRows: new Set(cards.map(top)).size,
            cardHeights: cards.map((el) => el.getBoundingClientRect().height),
            margins: cards.map((el) => getComputedStyle(el.querySelector('.kpi-value')).marginLeft),
            amountFits: cards.every((el) => el.querySelector('.kpi-value').getBoundingClientRect().right <= el.getBoundingClientRect().right),
        };
    });
    assert.equal(measures.overflow, false);
    assert.deepEqual(measures.heights, [40, 40, 40]);
    assert.deepEqual(measures.fonts, ['12px', '12px', '12px']);
    assert.ok(measures.amountFits);
    assert.ok(measures.margins.every((margin) => margin === '13px'));
    if (desktop) {
        assert.equal(measures.filters, 1);
        assert.ok(measures.cardRows <= 1);
        assert.ok(measures.cardHeights.every((height) => height >= 89 && height <= 110));
    }
}

async function interactions(page, today) {
    await select(page, 'Ringkasan');
    const summaryTab = page.getByRole('tab', { name: 'Ringkasan' });
    await summaryTab.focus();
    await page.keyboard.press('End');
    assert.equal(await page.locator(':focus').getAttribute('data-report'), 'laba_rugi');
    await page.keyboard.press('Home');
    assert.equal(await page.locator(':focus').getAttribute('data-report'), 'ringkasan');
    await page.keyboard.press('ArrowRight');
    assert.equal(await page.locator(':focus').getAttribute('data-report'), 'transaksi');
    assert.equal(await summaryTab.getAttribute('aria-selected'), 'true');
    await page.keyboard.press('Enter');
    await waitContent(page);
    assert.equal(await page.getByRole('tab', { name: 'Transaksi' }).getAttribute('aria-selected'), 'true');
    await setPeriod(page, ...february);
    await page.locator('#report-jenis_transaksi').selectOption('retail');
    await page.locator('#report-status_transaksi').selectOption('proses');
    await waitDetail(page, '1–2 dari 2 hasil');
    const table = page.getByRole('table', { name: 'Daftar Nota' });
    assert.equal(await table.getByRole('cell', { name: 'Proses', exact: true }).count(), 2);
    assert.equal(await table.getByRole('cell', { name: 'Rp10,05', exact: true }).count(), 1);
    await page.locator('#report-jenis_transaksi').selectOption('servis');
    await waitDetail(page, '0 hasil');
    await page.getByText('Tidak ada rincian', { exact: true }).waitFor();
    await page.locator('#report-status_transaksi').selectOption('selesai');
    await setPeriod(page, '2025-02-01', '2025-02-01');
    await waitDetail(page, '1–20 dari 64 hasil');
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await waitDetail(page, '21–40 dari 64 hasil');
    assert.equal(await table.locator('tbody td').first().textContent(), '21');
    await page.getByRole('button', { name: 'Halaman sebelumnya' }).click();
    await waitDetail(page, '1–20 dari 64 hasil');

    await select(page, 'Pendapatan');
    assert.equal(await money(page).first().textContent(), 'Rp639.999.999.999.999,36');
    await setPeriod(page, '2024-02-29', '2024-02-29');
    assert.equal(await money(page).first().textContent(), 'Rp170,55');
    await setPeriod(page, '2023-12-31', '2024-02-29');
    assert.equal(await money(page).first().textContent(), 'Rp331,45');
    const revenueInfo = page.getByRole('button', { name: 'Informasi Pendapatan Neto' });
    await revenueInfo.hover();
    assert.match(await page.getByRole('tooltip').textContent(), /setelah diskon transaksi Selesai/);
    await page.keyboard.press('Escape');
    assert.equal(await revenueInfo.getAttribute('aria-expanded'), 'false');
    const revenue = page.locator('[data-report-summary]');
    for (const value of ['Rp120,25', 'Rp241,20', 'Rp30']) await revenue.getByText(value, { exact: true }).waitFor();
    await setPeriod(page, ...february);
    await select(page, 'Laba Rugi');
    await revenue.getByText('Rp163,70', { exact: true }).waitFor();
    await page.locator('#report-detail-type').selectOption('pembatalan');
    await waitDetail(page, '1–3 dari 3 hasil');
    await page.getByRole('table', { name: 'Transaksi Batal' }).getByRole('cell', { name: 'Rp40,40', exact: true }).waitFor();
    await select(page, 'Arus Kas');
    await revenue.getByText('−Rp136,45', { exact: true }).waitFor();
    await select(page, 'Persediaan');
    await page.locator('#report-detail-type').selectOption('mutasi');
    await waitDetail(page, '1–7 dari 7 hasil');
    await select(page, 'Pengeluaran');
    for (const value of ['Rp3,30', 'Rp36,10', 'Rp28,25', 'Rp11,15']) await revenue.getByText(value, { exact: true }).waitFor();
    await setPeriod(page, '2023-12-31', '2024-02-29');
    await select(page, 'Piutang');
    assert.equal(await page.locator('#report-awal').inputValue(), '2023-12-31');
    assert.equal(await page.locator('#report-akhir').inputValue(), '2024-02-29');
    await page.locator('#report-detail-type').selectOption('refund');
    await waitDetail(page, '1–3 dari 3 hasil');
    assert.equal(await page.getByRole('table', { name: 'Kewajiban Refund' }).getByRole('cell', { name: 'Rp20,25', exact: true }).count(), 1);
    await select(page, 'Laba Rugi');
    await setPeriod(page, '2024-01-01', '2024-01-31');
    assert.deepEqual(await money(page).allTextContents(), ['Rp0', 'Rp0', '−Rp8,80']);
    await select(page, 'Arus Kas');
    assert.equal(await money(page).last().textContent(), '−Rp80,95');

    await page.locator('#report-awal').fill('');
    assert.match(await page.locator('#report-period-error').textContent(), /Isi tanggal/);
    await page.locator('#report-awal').fill('2024-02-01');
    assert.match(await page.locator('#report-period-error').textContent(), /sesudah/);
    await page.locator('#report-akhir').fill('2099-01-01');
    assert.match(await page.locator('#report-period-error').textContent(), /hari ini/);
    await page.locator('#report-awal').evaluate((field) => {
        field.value = '2023-02-29';
        field.dispatchEvent(new Event('input'));
    });
    assert.equal(await page.locator('#report-awal').getAttribute('aria-invalid'), 'true');
    await page.getByRole('button', { name: 'Reset' }).click();
    await waitContent(page);
    assert.equal(await page.locator('#report-awal').inputValue(), today.slice(0, 8) + '01');
    assert.equal(await page.locator('#report-akhir').inputValue(), today);
    await page.route(api, (route) => route.fulfill({ status: 503 }), { times: 1 });
    await page.getByRole('tab', { name: 'Pengeluaran' }).click();
    await page.getByText('Laporan gagal dimuat', { exact: true }).waitFor();
    await page.getByRole('button', { name: 'Coba Lagi' }).click();
    await waitContent(page);

    let unblock;
    let captured;
    const held = new Promise((resolve) => { captured = resolve; });
    const released = new Promise((resolve) => { unblock = resolve; });
    let finishStale;
    const staleReturned = new Promise((resolve) => { finishStale = resolve; });
    // Hold an obsolete response until a different tab has loaded.
    await page.route(api, async (route) => {
        captured();
        await released;
        await route.fulfill({ status: 503 }).catch(() => {});
        finishStale();
    }, { times: 1 });
    try {
        await page.getByRole('tab', { name: 'Pendapatan' }).click();
        await held;
        await page.getByText('Memuat laporan', { exact: true }).waitFor();
        await page.getByRole('tab', { name: 'Laba Rugi' }).click();
        await waitContent(page);
    } finally {
        unblock();
    }
    await staleReturned;
    assert.equal(await page.locator('[data-report-state]').isVisible(), false);
    assert.equal(await page.locator(panel).getAttribute('aria-labelledby'), 'report-tab-laba_rugi');
    console.log('[PASS] Periode, reset, tanggal invalid, keyboard, cutoff nota, pagination, error, retry dan stale response');
}

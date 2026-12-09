import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';
import { verifyFloatingActions } from './dropdown-browser.mjs';
import { checkFieldFocus } from './field-focus-browser.mjs';

const route = '/jasa-servis';

export async function serviceItemBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    try {
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({
                    viewport: { width, height }, isMobile: width === 390, hasTouch: width < 1024, colorScheme: theme,
                });
                try {
                    await review(await context.newPage(), base, credentials, width, theme);
                    console.log('[PASS] Jasa Servis ' + width + '×' + height + ' ' + theme);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(page, base, { username, password, prefix }, width, theme) {
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('response', (response) => {
        if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) errors.push(response.url());
    });

    await page.goto(base + '/login');
    await page.locator('#username').fill(username);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    const mobile = page.getByRole('button', { name: 'Menu', exact: true });
    if (width < 1024) await mobile.click();
    const nav = page.getByRole('link', { name: 'Jasa Servis', exact: true });
    await Promise.all([page.waitForURL('**' + route), nav.click()]);
    await page.getByRole('heading', { name: 'Data Jasa Servis' }).waitFor();
    assert.equal(await (width < 1024 ? mobile : nav).getAttribute('aria-current'), 'page');
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    await page.evaluate(() => document.fonts.ready);

    const listing = page.locator('.service-item-list');
    const results = listing.locator('[data-list-content]');
    const records = results.locator('[data-record]:visible');
    const table = results.getByRole('table');
    const search = listing.getByRole('searchbox');
    const status = listing.getByLabel('Status', { exact: true });
    const summary = page.locator('[data-list-summary]');
    const total = summary.locator('.kpi').filter({ hasText: 'Total Jasa Servis' }).locator('.kpi-value');
    const totalIs = (value) => total.getByText(String(value), { exact: true }).waitFor();
    const resultIs = (text) => results.getByText(text, { exact: true }).waitFor();

    await totalIs(16);
    assert.equal(await table.isVisible(), width >= 768);
    assert.equal(await results.locator('.record-cards').isVisible(), width < 768);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    if (width >= 768) {
        assert.equal(Math.round((await records.first().boundingBox()).height), 44);
        assert.equal(await listing.locator('.table-wrap').evaluate((node) => node.scrollWidth - node.clientWidth), 0);
        assert.deepEqual(await table.getByRole('columnheader').allTextContents(),
            ['No.', 'Nama Jasa Servis', 'Harga', 'Status', 'Aksi']);
    }
    assert.equal(await listing.getByRole('button', { name: 'Terapkan' }).count(), 0);

    await search.fill('Dummy Page');
    await resultIs('1–10 dari 12 jasa servis');
    await verifyFloatingActions(page, listing);
    await listing.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await resultIs('11–12 dari 12 jasa servis');
    await status.focus();
    await status.selectOption('nonaktif');
    await resultIs('Jasa servis tidak ditemukan');
    assert.equal(await listing.locator('[data-page-current]').textContent(), '1');
    assert.ok(await status.evaluate((node) => node === document.activeElement));
    await status.selectOption('aktif');
    await resultIs('1–10 dari 12 jasa servis');
    await listing.getByRole('link', { name: 'Reset Filter' }).click();
    await resultIs('1–10 dari 16 jasa servis');
    assert.equal(await search.inputValue(), '');
    assert.equal(await status.inputValue(), '');
    assert.equal(new URL(page.url()).search, '');

    if ((width === 1440 && theme === 'light') || (width === 390 && theme === 'dark')) {
        await reviewRapidSearch(page, listing, search, resultIs);
    }

    const action = async (name, label) => {
        const row = records.filter({ hasText: name });
        await row.locator('details > summary').click();
        if (label) await row.getByRole('button', { name: label, exact: true }).click();
        return row;
    };
    await search.fill('Tune Up Baru');
    await resultIs('1–1 dari 1 jasa servis');
    const referenced = await action(prefix + 'Tune Up Baru');
    assert.equal(await referenced.getByRole('button', { name: 'Hapus', exact: true }).count(), 0);
    await referenced.getByRole('button', { name: 'Detail', exact: true }).click();
    const detail = page.getByRole('dialog', { name: 'Detail Jasa Servis' });
    await detail.getByText('Penghapusan tidak tersedia').waitFor();
    await detail.getByText('Rp12.345', { exact: true }).waitFor();
    assert.equal(await detail.locator('dt:text-is("Jumlah Transaksi") + dd').textContent(), '1');
    await detail.getByRole('button', { name: 'Tutup', exact: true }).click();

    const name = prefix + 'Browser ' + width + ' ' + theme;
    await search.fill(name);
    await resultIs('Jasa servis tidak ditemukan');
    await page.getByRole('button', { name: 'Tambah Jasa Servis', exact: true }).click();
    const form = page.getByRole('dialog', { name: 'Tambah Jasa Servis' });
    const nameInput = form.getByLabel('Nama Jasa Servis');
    const priceInput = form.getByLabel('Harga Jasa (Rp)', { exact: false });

    await form.getByRole('button', { name: 'Simpan', exact: true }).click();
    await form.getByText('Masukkan nama jasa servis.', { exact: true }).waitFor();
    assert.equal(await priceInput.getAttribute('aria-invalid'), 'true');
    await nameInput.fill(name);
    await priceInput.fill('81000,50');
    await checkFieldFocus(priceInput);

    let submissions = 0;
    let ready;
    let release;
    const started = new Promise((resolve) => { ready = resolve; });
    const held = new Promise((resolve) => { release = resolve; });
    const holdSubmit = async (intercept) => {
        if (intercept.request().method() !== 'POST') return intercept.continue();
        submissions += 1;
        ready();
        await held;
        await intercept.continue();
    };
    await page.route('**/jasa-servis', holdSubmit);
    try {
        await form.getByRole('button', { name: 'Simpan', exact: true }).click();
        await started;
        assert.equal(await form.locator('[aria-busy="true"]').isDisabled(), true);
        assert.equal(await page.getByText('Jasa servis berhasil ditambahkan.', { exact: true }).count(), 0);
        await form.locator('form').evaluate((element) => element.dispatchEvent(new SubmitEvent('submit', { cancelable: true })));
        assert.equal(submissions, 1);
    } finally {
        release();
    }
    await form.waitFor({ state: 'hidden' });
    await page.unroute('**/jasa-servis', holdSubmit);
    await page.getByText('Jasa servis berhasil ditambahkan.', { exact: true }).waitFor();
    await totalIs(17);
    await records.getByText('Rp81.001', { exact: true }).waitFor();

    await action(name, 'Edit');
    const edit = page.getByRole('dialog', { name: 'Edit Jasa Servis' });
    const price = edit.getByLabel('Harga Jasa (Rp)', { exact: false });
    await price.waitFor();
    assert.equal(await price.inputValue(), '81001');
    await edit.getByLabel('Nama Jasa Servis').fill(name + ' Edit');
    await price.fill('99000');
    await edit.getByRole('button', { name: 'Simpan Perubahan' }).click();
    await edit.waitFor({ state: 'hidden' });
    await records.getByText('Rp99.000', { exact: true }).waitFor();

    for (const [label, expected] of [['Nonaktifkan', 'Nonaktif'], ['Aktifkan', 'Aktif'], ['Hapus', null]]) {
        await action(name, label);
        const dialog = page.locator('#service-item-confirmation');
        await dialog.getByRole('button', { name: expected ? label : 'Hapus Permanen', exact: true }).click();
        await dialog.waitFor({ state: 'hidden' });
        if (expected) await records.getByText(expected, { exact: true }).waitFor();
    }
    await resultIs('Jasa servis tidak ditemukan');
    await totalIs(16);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    assert.deepEqual(errors, []);
}

async function reviewRapidSearch(page, listing, search, resultIs) {
    const endpoint = '**/jasa-servis/cari';
    const bounds = await search.boundingBox();
    const submitted = [];
    let startOld;
    let releaseOld;
    let finishOld;
    const oldStarted = new Promise((resolve) => { startOld = resolve; });
    const oldHeld = new Promise((resolve) => { releaseOld = resolve; });
    const oldFinished = new Promise((resolve) => { finishOld = resolve; });
    await page.evaluate(() => {
        const original = window.fetch;
        window.fetch = (url, options) => String(url).endsWith('/jasa-servis/cari')
            ? original(url, { ...options, signal: undefined }) : original(url, options);
    });
    const delayOld = async (intercept) => {
        const { q } = intercept.request().postDataJSON();
        submitted.push(q);
        if (q !== 'Legacy Edit') return intercept.continue();
        const original = await intercept.fetch();
        startOld();
        await oldHeld;
        await intercept.fulfill({ response: original });
        finishOld();
    };
    await page.route(endpoint, delayOld);
    try {
        await search.fill('Legacy Edit');
        await oldStarted;
        assert.deepEqual(await search.boundingBox(), bounds);
        assert.equal(await listing.locator('.live-filter-spinner').isVisible(), true);
        await search.press('Control+A');
        await search.pressSequentially('Dummy Page');
        await search.press('ArrowLeft');
        await resultIs('1–10 dari 12 jasa servis');
        releaseOld();
        await oldFinished;
        await page.waitForFunction(() => !document.querySelector('#service-item-filters').hasAttribute('data-loading'));
        assert.equal(await listing.locator('[data-page-summary]').textContent(), '1–10 dari 12 jasa servis');
        assert.deepEqual(await search.evaluate((node) => [node === document.activeElement, node.selectionStart]), [true, 9]);
        assert.deepEqual(submitted, ['Legacy Edit', 'Dummy Page']);
    } finally {
        releaseOld();
        await page.unroute(endpoint, delayOld);
    }
}

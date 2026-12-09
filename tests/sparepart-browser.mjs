import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { verifyFloatingActions } from './dropdown-browser.mjs';

const route = '/suku-cadang';

export async function sparepartBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase05-3/', import.meta.url);
    try {
        await mkdir(screenshots, { recursive: true });
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({
                    viewport: { width, height }, isMobile: width === 390, hasTouch: width < 1024, colorScheme: theme,
                });
                try {
                    await review(context, base, credentials, theme, width, height, screenshots);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(context, base, { username, password, prefix }, theme, width, height, screenshots) {
    const page = await context.newPage();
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
    if (width < 1024) await page.getByRole('button', { name: 'Menu', exact: true }).click();
    await Promise.all([page.waitForURL(`**${route}`), page.getByRole('link', { name: 'Suku Cadang', exact: true }).click()]);
    await page.getByRole('heading', { name: 'Data Suku Cadang' }).waitFor();
    await page.evaluate(() => document.fonts.ready);
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    const overflow = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    await overflow();
    const links = width >= 1024 ? page.getByRole('link', { name: 'Suku Cadang', exact: true })
        : page.getByRole('button', { name: 'Menu', exact: true });
    assert.equal(await links.getAttribute('aria-current'), 'page');
    const listing = page.locator('.sparepart-list');
    const results = listing.locator('[data-list-content]');
    const records = listing.locator('[data-record]:visible');
    const table = listing.locator('.data-table');
    assert.equal(await table.isVisible(), width >= 1024);
    assert.equal(await listing.locator('.record-cards').isVisible(), width < 1024);
    assert.equal(await records.count(), 10);
    if (width < 1024) {
        const labels = records.locator('dt').filter({ hasText: /^Kode$/ });
        assert.ok(await labels.evaluateAll((elements) => elements.every((label) =>
            label.getBoundingClientRect().height <= Number.parseFloat(getComputedStyle(label).lineHeight))));
    }
    if (width >= 1024) {
        assert.equal(Math.round((await records.first().boundingBox()).height), 44);
        await verifyTableColumns(table);
        assert.equal(await listing.locator('.table-wrap').evaluate((element) => element.scrollWidth - element.clientWidth), 0);
        const sidebar = page.locator('#desktop-sidebar');
        const toggle = page.locator('.desktop-toggle');
        await toggle.click();
        await sidebar.evaluate((element) => Promise.all(element.getAnimations().map((animation) => animation.finished)));
        assert.equal((await sidebar.boundingBox()).width, 72);
        await overflow();
        await toggle.click();
        await sidebar.evaluate((element) => Promise.all(element.getAnimations().map((animation) => animation.finished)));
        if (width === 1440) await verifyNarrowDesktop(page, listing, { width, height });
    }
    const search = listing.locator('#sparepart-search');
    const category = listing.locator('#sparepart-category');
    const stock = listing.locator('#sparepart-stock');
    const status = listing.locator('#sparepart-status');
    const filtered = results.getByText('1–10 dari 12 suku cadang', { exact: true });
    const empty = listing.getByText('Suku cadang tidak ditemukan', { exact: true });
    const reset = listing.getByRole('link', { name: 'Reset Filter' });
    assert.equal(await listing.getByRole('button', { name: 'Terapkan', exact: true }).count(), 0);
    await search.fill('dummy page');
    await filtered.waitFor();
    assert.ok(await search.evaluate((element) => element === document.activeElement));
    const filterForm = await search.elementHandle();
    await category.focus();
    await category.selectOption('Kampas Dummy');
    await empty.waitFor();
    assert.ok(await category.evaluate((element) => element === document.activeElement));
    await category.selectOption('Paginasi Dummy');
    await filtered.waitFor();
    await stock.selectOption('tersedia');
    await empty.waitFor();
    await stock.selectOption('habis');
    await filtered.waitFor();
    await status.selectOption('nonaktif');
    await empty.waitFor();
    await status.selectOption('aktif');
    await filtered.waitFor();
    await verifyFloatingActions(page, listing);
    await listing.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await results.getByText('11–12 dari 12 suku cadang').waitFor();
    assert.equal(await records.count(), 2);
    assert.equal(await category.inputValue(), 'Paginasi Dummy');
    await search.fill('dummy PAGE');
    await filtered.waitFor();
    assert.equal(await listing.locator('[data-page-current]').textContent(), '1');
    await listing.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await results.getByText('11–12 dari 12 suku cadang').waitFor();
    await reset.click();
    await results.getByText('1–10 dari 22 suku cadang').waitFor();
    for (const field of [category, status, stock, search]) assert.equal(await field.inputValue(), '');
    assert.ok(await filterForm.evaluate((element) => element.isConnected));
    assert.equal(new URL(page.url()).search, '');
    if ((width === 1440 && theme === 'light') || (width === 390 && theme === 'dark')) {
        await verifyRapidFilters(page, listing, search, category, stock, status);
    }
    await page.screenshot({ path: fileURLToPath(new URL(`${width}-${theme}.png`, screenshots)) });

    await page.locator('.page-header').getByRole('button', { name: 'Tambah Suku Cadang' }).click();
    const editor = page.locator('#sparepart-form-dialog');
    const code = editor.getByLabel('Kode Suku Cadang');
    const name = editor.getByLabel('Nama Suku Cadang');
    const price = editor.getByLabel('Harga Jual Awal');
    const save = editor.locator('button[form="sparepart-form"]');
    await code.and(page.locator(':focus')).waitFor();
    await page.keyboard.press('Tab');
    await name.and(page.locator(':focus')).waitFor();
    assert.equal(await price.getAttribute('inputmode'), 'numeric');
    assert.equal((await price.locator('..').locator('.field-prefix').textContent()).trim(), 'Rp');
    assert.equal(await editor.locator('[name="stok"], [name="harga_beli"]').count(), 0);
    await save.click();
    await editor.getByText('Masukkan kode suku cadang.').waitFor();
    assert.equal(await price.getAttribute('aria-invalid'), 'true');
    const item = `Browser ${width} ${theme}`;
    await code.fill(prefix + 'PAGE00');
    await name.fill(item);
    await editor.getByLabel('Kategori').fill('Browser Dummy');
    await editor.getByLabel('Satuan').fill('pcs');
    await price.fill('-50');
    await save.click();
    await editor.getByText(/Masukkan harga jual awal dalam rupiah utuh/).waitFor();
    await price.fill('25000');
    await save.click();
    await editor.getByText('Kode suku cadang sudah digunakan.').waitFor();
    await code.fill(prefix.toLowerCase() + `b${width}${theme}`);

    const reject = (intercept) => intercept.fulfill({ status: 500, contentType: 'text/plain', body: 'Terjadi kesalahan internal.' });
    await page.route(`**${route}`, reject, { times: 1 });
    await save.click();
    await editor.getByText('Terjadi kesalahan saat menghubungi server. Coba lagi.').waitFor();
    assert.equal(await price.inputValue(), '25000');
    assert.equal(await page.locator('.toast').count(), 0);
    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    let sends = 0;
    const delayed = async (intercept) => {
        sends++;
        await hold;
        await intercept.continue();
    };
    await page.route(`**${route}`, delayed);
    try {
        await save.click();
        const spinner = save.locator('.spinner');
        await spinner.waitFor();
        assert.equal(await save.getAttribute('aria-busy'), 'true');
        assert.equal(await spinner.evaluate((element) => getComputedStyle(element).animationName), 'none');
        assert.notEqual(await spinner.locator('svg').evaluate((element) => getComputedStyle(element).animationName), 'none');
        await editor.locator('form').evaluate((element) => element.requestSubmit());
        await page.keyboard.press('Escape');
        assert.equal(await editor.isVisible(), true);
    } finally {
        release();
    }
    await editor.waitFor({ state: 'hidden' });
    assert.equal(sends, 1);
    await page.unroute(`**${route}`, delayed);
    await page.locator('.toast').getByText('Suku cadang berhasil ditambahkan.').waitFor();
    await results.getByText('1–10 dari 23 suku cadang').waitFor();
    assert.equal(await category.locator('option[value="Browser Dummy"]').count(), 1);
    const dropdown = (label) => records.locator('summary').and(page.getByLabel(`Aksi untuk ${label}`, { exact: true }));
    async function action(label, command) {
        const trigger = dropdown(label);
        await trigger.click();
        await trigger.locator('..').getByRole('button', { name: command, exact: true }).click();
    }
    await action(item, 'Detail');
    const detail = page.locator('#sparepart-detail-dialog');
    await detail.getByText('Belum ada penerimaan stok tercatat').waitFor();
    await detail.getByText('Rp25.000').waitFor();
    if (width === 390) {
        const shorter = { width, height: 480 };
        await page.setViewportSize(shorter);
        assert.ok(await detail.evaluate((element) => element.scrollHeight > element.clientHeight));
        await detail.evaluate((element) => { element.scrollTop = element.scrollHeight; });
        assert.ok(await detail.evaluate((element) => element.scrollTop > 0));
        await page.setViewportSize({ width, height });
    }
    await page.keyboard.press('Escape');
    await detail.waitFor({ state: 'hidden' });
    await dropdown(item).and(page.locator(':focus')).waitFor();

    await action(item, 'Edit');
    await editor.getByText(/Pengelolaan stok dilakukan melalui Persediaan/).waitFor();
    assert.equal(await price.isVisible(), false);
    assert.equal(await editor.locator('a').count(), 0);
    await name.fill(item + ' Edit');
    await save.click();
    await dropdown(item + ' Edit').waitFor();
    const confirm = page.locator('#sparepart-confirmation');
    for (const [command, message] of [
        ['Nonaktifkan', 'Suku cadang berhasil dinonaktifkan.'],
        ['Aktifkan', 'Suku cadang berhasil diaktifkan.'],
        ['Hapus', 'Suku cadang berhasil dihapus.'],
    ]) {
        await action(item + ' Edit', command);
        await confirm.getByRole('button', { name: command === 'Hapus' ? 'Hapus Permanen' : command, exact: true }).click();
        await page.locator('.toast').getByText(message).waitFor();
        await listing.locator('[data-list-content][aria-busy="true"]').waitFor({ state: 'detached' });
    }
    await results.getByText('1–10 dari 22 suku cadang').waitFor();
    assert.equal(await category.locator('option[value="Browser Dummy"]').count(), 0);
    await overflow();
    assert.deepEqual(errors, []);
    console.log(`[PASS] ${width}×${height} ${theme} — tabel/kartu, dropdown, filter, modal, keyboard, rupiah, toast dan CRUD`);
}

async function verifyTableColumns(table) {
    const metrics = await table.evaluate((element) => {
        const cells = [...element.tHead.rows[0].cells];
        const firstRow = [...element.tBodies[0].rows[0].cells];
        return {
            widths: Object.fromEntries(cells.map((cell) => [cell.dataset.column, cell.getBoundingClientRect().width])),
            aligned: cells.every((cell, index) => {
                const bounds = cell.getBoundingClientRect();
                const body = firstRow[index].getBoundingClientRect();
                const range = document.createRange();
                range.selectNodeContents(cell);
                const padding = getComputedStyle(cell);
                return Math.abs(bounds.left - body.left) < 1 && Math.abs(bounds.width - body.width) < 1
                    && padding.paddingLeft === '10px' && padding.paddingRight === '10px' && padding.fontSize === '13px'
                    && [...range.getClientRects()].every((line) => line.left >= bounds.left + 9 && line.right <= bounds.right - 9);
            }),
        };
    });
    assert.ok(metrics.aligned, 'Header tetap di dalam ruang kolom yang sejajar dengan isi.');
    assert.ok(metrics.widths.name >= 160 && metrics.widths.category >= 110);
    const code = table.locator('tbody tr').first().locator('td').nth(1).locator('.record-text');
    assert.equal(await code.getAttribute('title'), await code.textContent());
}

async function verifyNarrowDesktop(page, listing, size) {
    await page.setViewportSize({ width: 1100, height: 900 });
    try {
        const wrap = listing.locator('.table-wrap');
        assert.ok(await wrap.evaluate((element) => element.scrollWidth > element.clientWidth));
        const trigger = listing.locator('tbody tr').first().locator('summary');
        await trigger.scrollIntoViewIfNeeded();
        const initialX = (await trigger.boundingBox()).x;
        await wrap.focus();
        await page.keyboard.press('ArrowRight');
        await page.waitForFunction(() => document.querySelector('.sparepart-list .table-wrap').scrollLeft > 0);
        await wrap.evaluate((element) => { element.scrollLeft = element.scrollWidth; });
        assert.equal((await trigger.boundingBox()).x, initialX, 'Kolom aksi tetap terlihat saat tabel digulir.');
        const layout = () => page.evaluate(() => [window.scrollX, window.scrollY, document.documentElement.scrollWidth,
            document.querySelector('.sparepart-list .table-wrap').scrollLeft, document.querySelector('.sidebar').getBoundingClientRect().x]);
        const before = await layout();
        const panel = trigger.locator('..').locator('.dropdown-panel');
        await trigger.click();
        await panel.getByRole('button', { name: 'Detail', exact: true }).click({ trial: true });
        await page.keyboard.press('Escape');
        await panel.waitFor({ state: 'hidden' });
        assert.deepEqual(await layout(), before);
        await wrap.evaluate((element) => { element.scrollLeft = 0; });
        await page.evaluate(() => window.scrollTo(0, 0));
    } finally {
        await page.setViewportSize(size);
    }
}

async function verifyRapidFilters(page, listing, search, category, stock, status) {
    const queries = [];
    const receive = (request) => {
        if (new URL(request.url()).pathname === route + '/cari') queries.push(request.postDataJSON());
    };
    page.on('request', receive);
    const form = listing.locator('[data-live-filter]');
    const results = listing.locator('[data-list-content]');
    const reset = listing.getByRole('link', { name: 'Reset Filter' });
    const indicator = form.locator('.live-filter-spinner');
    const filtered = results.getByText('1–10 dari 12 suku cadang', { exact: true });
    const full = results.getByText('1–10 dari 22 suku cadang', { exact: true });
    const resetPosition = () => reset.evaluate((element) => {
        const bounds = element.getBoundingClientRect();
        const parent = element.closest('form').getBoundingClientRect();
        return [bounds.x - parent.x, bounds.y - parent.y, bounds.width, bounds.height];
    });
    const before = await resetPosition();
    try {
        await search.pressSequentially('dummy page', { delay: 12 });
        assert.deepEqual(queries, [], 'Pengetikan cepat menunggu debounce.');
        await indicator.waitFor();
        assert.deepEqual(await resetPosition(), before);
        assert.ok(await results.evaluate((element) => element.inert));
        assert.ok(await search.evaluate((element) => element === document.activeElement && !element.closest('[inert]')));
        assert.equal(await indicator.evaluate((element) => getComputedStyle(element).animationName), 'none');
        await search.press('Home');
        await search.press('ArrowRight');
        await filtered.waitFor();
        assert.equal(await search.evaluate((element) => element.selectionStart), 1);
        assert.ok(await search.evaluate((element) => element === document.activeElement));
        assert.deepEqual(queries.map(({ q }) => q), ['dummy page']);

        // Return one earlier response after the newest results, even if the original Fetch is aborted.
        await page.evaluate(() => {
            const nativeFetch = window.fetch;
            window.fetch = (url, options) => {
                if (JSON.parse(options.body ?? '{}').q !== 'kode-lama-tidak-ada') return nativeFetch(url, options);
                const response = nativeFetch(url, { ...options, signal: undefined });
                const gate = new Promise((resolve) => { window.releaseEarlierListing = resolve; });
                options.signal.addEventListener('abort', () => { window.earlierListingAborted = true; });
                window.earlierListing = Promise.all([response, gate]).then(([result]) => result);
                return window.earlierListing;
            };
        });
        const old = page.waitForRequest((request) => new URL(request.url()).pathname === route + '/cari'
            && request.postDataJSON().q === 'kode-lama-tidak-ada');
        await search.fill('kode-lama-tidak-ada');
        await old;
        await search.fill('dummy page');
        await category.selectOption('Paginasi Dummy');
        await stock.selectOption('tersedia');
        await status.selectOption('nonaktif');
        await stock.selectOption('habis');
        await status.selectOption('aktif');
        await listing.locator('[data-list-content][aria-busy="true"]').waitFor({ state: 'detached' });
        await filtered.waitFor();
        assert.ok(await page.evaluate(() => window.earlierListingAborted));
        await page.evaluate(async () => {
            window.releaseEarlierListing();
            await window.earlierListing;
            await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        });
        assert.ok(await filtered.isVisible());
        assert.deepEqual(queries.at(-1), { q: 'dummy page', kategori: 'Paginasi Dummy', stok: 'habis', status: 'aktif', page: '1' });

        await page.route(`**${route}/cari`, (request) => request.fulfill({ status: 503, body: 'Gangguan fixture' }), { times: 1 });
        await search.fill('kode-hilang');
        const retry = listing.getByRole('button', { name: 'Coba Lagi' });
        await retry.waitFor();
        assert.ok(await filtered.isVisible());
        assert.equal(await search.inputValue(), 'kode-hilang');
        await retry.click();
        await listing.getByText('Suku cadang tidak ditemukan', { exact: true }).waitFor();
        await reset.click();
        await full.waitFor();
    } finally {
        page.off('request', receive);
    }
}

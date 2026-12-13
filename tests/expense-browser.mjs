import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const directory = new URL('../storage/ui-testing/expenses/', import.meta.url);
const dimensions = [[1440, 1024], [1366, 768], [768, 1024], [390, 844]];
const filters = '#expense-filters';
const results = '#expense-results';

export async function expenseBrowserTests({ base, cookie, tag, markup }) {
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const [name, value] = cookie.split('=');
    await mkdir(directory, { recursive: true });
    try {
        for (const [width, height] of dimensions) {
            for (const theme of ['light', 'dark']) {
                const desktop = width >= 1024;
                const context = await browser.newContext({
                    viewport: { width, height }, colorScheme: theme, isMobile: width === 390, hasTouch: !desktop,
                });
                try {
                    await context.addCookies([{ name, value, url: base }]);
                    const page = await context.newPage();
                    const exceptions = [];
                    page.on('pageerror', (error) => exceptions.push(error.message));
                    await page.goto(base + '/dashboard');
                    if (!desktop) await page.getByRole('button', { name: 'Menu', exact: true }).click();
                    const navigation = page.locator(desktop ? '#desktop-sidebar' : '#mobile-drawer');
                    await navigation.getByRole('link', { name: 'Pengeluaran', exact: true }).click();
                    await page.waitForURL(base + '/pengeluaran');
                    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    assert.equal(await navigation.locator('a[href="/pengeluaran"]').getAttribute('aria-current'), 'page');
                    await layout(page, desktop);
                    if (desktop) {
                        const toggle = page.locator('#sidebar-toggle');
                        await toggle.click();
                        await layout(page, true);
                        await toggle.click();
                    }
                    await page.screenshot({ path: fileURLToPath(new URL(`daftar-${width}-${theme}.png`, directory)) });
                    const rows = page.locator(desktop ? '.expense-list tbody tr' : '.expense-list .record-card');
                    const longAmount = rows.getByText('Rp9.999.999.999.999', { exact: true }).first();
                    await longAmount.waitFor();
                    const action = rows.first().locator('summary');
                    assert.equal(await action.locator('use').getAttribute('href'), '/assets/icons/lucide.svg#ellipsis');
                    assert.equal(await action.locator('svg').getAttribute('width'), '19');
                    await action.focus();
                    await action.press('Enter');
                    await page.keyboard.press('Home');
                    const edit = rows.first().getByRole('button', { name: 'Edit', exact: true });
                    assert.equal(await edit.evaluate((element) => element === document.activeElement), true);
                    await edit.press('Enter');
                    const modal = page.getByRole('dialog', { name: 'Edit Pengeluaran' });
                    await modal.locator('#expense-form').waitFor();
                    const amount = modal.locator('#expense-field-jumlah');
                    assert.notEqual(await amount.inputValue(), '');
                    const bounds = await modal.boundingBox();
                    assert.ok(bounds.width <= width && bounds.height <= height);
                    await page.keyboard.press('Escape');
                    await modal.waitFor({ state: 'hidden' });
                    assert.equal(await action.evaluate((element) => element === document.activeElement), true);
                    if (width === 1366 && theme === 'light') {
                        await interactions(page, tag, markup);
                    }
                    assert.deepEqual(exceptions, []);
                    console.log(`[PASS] Chrome ${width}×${height} ${theme} — navigasi, KPI, filter, nominal panjang, modal dan fokus`);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function layout(page, desktop) {
    const measurements = await page.evaluate(async () => {
        await document.fonts.ready;
        const controls = [...document.querySelectorAll('#expense-filters :is(input:not([type="hidden"]), select, [data-list-reset])')];
        const cards = [...document.querySelectorAll('#expense-results .kpi')];
        const top = (element) => element.getBoundingClientRect().top;
        const height = (element) => element.getBoundingClientRect().height;
        const table = document.querySelector('.expense-list .table-wrap');
        return {
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            tableOverflow: table.scrollWidth > table.clientWidth,
            family: getComputedStyle(controls[0]).fontFamily,
            controlHeights: controls.map(height), controlTops: controls.map(top),
            controlFonts: controls.slice(0, -1).map((control) => getComputedStyle(control).fontSize),
            cardTops: cards.map(top), cardHeights: cards.map(height),
            margins: cards.map((card) => getComputedStyle(card.querySelector('.kpi-value')).marginLeft),
            iconCount: cards.filter((card) => {
                const href = card.querySelector('.kpi-icon use').getAttribute('href');
                return href.startsWith('/assets/icons/lucide.svg#');
            }).length,
        };
    });
    assert.equal(measurements.overflow || measurements.tableOverflow, false);
    assert.match(measurements.family, /Poppins/);
    assert.equal(measurements.iconCount, 3);
    assert.deepEqual(measurements.margins, ['13px', '13px', '13px']);
    assert.deepEqual(measurements.controlFonts, Array(5).fill('12px'));
    if (desktop) {
        assert.equal(new Set(measurements.controlTops).size, 1);
        assert.equal(new Set(measurements.cardTops).size, 1);
        assert.deepEqual(measurements.controlHeights, Array(6).fill(40));
        assert.deepEqual(measurements.cardHeights.map(Math.round), Array(3).fill(89));
    }
}

async function interactions(page, tag, markup) {
    const search = page.locator(filters + ' input[type="search"]');
    const busy = page.locator(results + ' [data-list-content]');
    const summary = page.locator(results + ' .kpi-value');
    const metrics = await summary.allTextContents();
    await search.fill(tag + ' Halaman');
    assert.equal(await busy.getAttribute('aria-busy'), 'true');
    const pagination = page.getByRole('navigation', { name: 'Paginasi pengeluaran' });
    await pagination.getByText('1–10 dari 11 hasil').waitFor();
    assert.equal(await search.evaluate((element) => element === document.activeElement), true);
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await pagination.getByText('11–11 dari 11 hasil').waitFor();
    await page.locator('#expense-filter-metode').selectOption('transfer');
    await page.getByText('Pengeluaran tidak ditemukan').waitFor();
    assert.equal(await page.locator('[data-page-current]').innerText(), '1');
    assert.deepEqual(await summary.allTextContents(), metrics);
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await page.locator('.expense-list tbody tr').first().waitFor();
    assert.equal(await search.inputValue(), '');
    await page.locator('#expense-filter-kategori').selectOption(tag + ' Transfer');
    await page.locator('.expense-list tbody').getByText(tag + ' Air_%').waitFor();
    await page.locator('#expense-filter-awal').fill('2004-03-01');
    await page.getByText('Pengeluaran tidak ditemukan').waitFor();
    await page.locator('#expense-filter-akhir').fill('2004-02-28');
    await page.getByText('Tanggal akhir harus sama dengan atau sesudah tanggal mulai.').waitFor();
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await page.locator('.expense-list tbody tr').first().waitFor();

    await page.route('**/pengeluaran/cari', (route) => route.abort(), { times: 1 });
    await search.fill(markup);
    await page.getByRole('button', { name: 'Coba Lagi' }).waitFor();
    await page.getByRole('button', { name: 'Coba Lagi' }).click();
    const found = page.locator('.expense-list tbody').getByText(markup, { exact: true });
    await found.waitFor();
    assert.equal(await page.evaluate(() => window.expenseXss), undefined);
    await page.locator('.expense-list tbody tr').filter({ hasText: markup }).locator('summary').click();
    await page.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.waitForFunction((value) => document.getElementById('expense-field-keterangan').value === value, markup);
    await page.keyboard.press('Escape');

    const delayed = Promise.withResolvers();
    const entered = Promise.withResolvers();
    await page.route('**/pengeluaran/cari', async (route) => {
        const response = await route.fetch();
        entered.resolve();
        await delayed.promise;
        await route.fulfill({ response }).catch(() => {});
    }, { times: 1 });
    await search.fill(tag + ' Halaman');
    await entered.promise;
    await search.fill('pencarian tanpa hasil');
    await page.getByText('Pengeluaran tidak ditemukan').waitFor();
    delayed.resolve();
    assert.equal(await search.evaluate((element) => element === document.activeElement), true);
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await page.locator('.expense-list tbody tr').first().waitFor();

    const add = page.getByRole('button', { name: 'Tambah Pengeluaran' });
    await add.click();
    const dialog = page.getByRole('dialog', { name: 'Tambah Pengeluaran' });
    const save = dialog.getByRole('button', { name: 'Simpan', exact: true });
    const name = dialog.locator('#expense-field-nama_pengeluaran');
    const category = dialog.locator('#expense-field-kategori');
    const amount = dialog.locator('#expense-field-jumlah');
    await name.waitFor();
    assert.equal(await name.evaluate((element) => element === document.activeElement), true);
    await name.fill(tag + ' Browser');
    await category.fill(tag + ' Browser');
    await dialog.locator('#expense-field-metode').selectOption('tunai');
    await amount.fill('0');
    await save.click();
    await dialog.getByText(/Masukkan nominal positif/).waitFor();
    assert.equal(await amount.evaluate((element) => element === document.activeElement), true);
    await amount.fill('12.500,50');
    await page.route('**/pengeluaran', (route) => route.fulfill({
        status: 500, contentType: 'text/plain', body: 'Fixture error',
    }), { times: 1 });
    await save.click();
    await dialog.getByText('Terjadi kesalahan saat menghubungi server. Coba lagi.').waitFor();
    let storedStatus;
    await page.route('**/pengeluaran', async (route) => {
        storedStatus = (await route.fetch()).status();
        await route.abort();
    }, { times: 1 });
    await save.click();
    await dialog.getByText('Koneksi ke server terputus. Coba lagi.').waitFor();
    assert.equal(storedStatus, 201);
    await save.click();
    await dialog.waitFor({ state: 'hidden' });
    const row = page.locator('.expense-list tbody tr').filter({ hasText: tag + ' Browser' });
    await row.getByText('Rp12.501').waitFor();
    assert.equal(await row.count(), 1);
    await row.locator('summary').click();
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Edit Pengeluaran' });
    await edit.locator('#expense-field-metode').selectOption('transfer');
    await edit.locator('#expense-field-jumlah').fill('13.250');
    await edit.getByRole('button', { name: 'Simpan', exact: true }).click();
    await edit.waitFor({ state: 'hidden' });
    await row.getByText('Rp13.250').waitFor();
    await row.getByText('Transfer', { exact: true }).waitFor();
}

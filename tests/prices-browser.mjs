import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

export async function priceBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase06-3/', import.meta.url);
    let price = 40000;
    try {
        await mkdir(screenshots, { recursive: true });
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({
                    viewport: { width, height }, isMobile: width === 390, hasTouch: width < 1024, colorScheme: theme,
                });
                try {
                    await review(context, base, credentials, width, height, theme, price++, screenshots);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(context, base, { username, password, prefix }, width, height, theme, price, screenshots) {
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const route = '/pengelolaan-harga';
    const desktop = width >= 1024;
    const checkOverflow = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    const filterRequest = (value, history = false) => page.waitForResponse((res) =>
        new URL(res.url()).pathname === route + (history ? '/riwayat/cari' : '/cari')
            && res.request().method() === 'POST' && value(res.request().postDataJSON()) && res.ok());
    const pageSummary = (text) => page.locator('[data-page-summary]').filter({ hasText: text });
    const screenshot = (name) => page.screenshot({ path: fileURLToPath(new URL(name + '-' + width + '-' + theme + '.png', screenshots)) });

    await page.goto(base + '/login');
    await page.locator('#username').fill(username);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    const menu = page.getByRole('button', { name: 'Menu', exact: true });
    if (!desktop) await menu.click();
    await Promise.all([page.waitForURL('**' + route), page.getByRole('link', { name: 'Pengelolaan Harga', exact: true }).click()]);
    await page.getByRole('heading', { name: 'Pengelolaan Harga', exact: true }).waitFor();
    await page.evaluate(() => document.fonts.ready);
    const current = desktop ? page.locator('.sidebar').getByRole('link', { name: 'Pengelolaan Harga', exact: true }) : menu;
    assert.equal(await current.getAttribute('aria-current'), 'page');
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    await checkOverflow();
    await checkFilterStyle(page, desktop);

    const search = page.getByRole('searchbox');
    const status = page.locator('#price-status');
    await Promise.all([filterRequest((data) => data.q === prefix), search.fill(prefix)]);
    await pageSummary('1–10 dari 15 hasil').waitFor();
    await screenshot('daftar');
    await Promise.all([filterRequest((data) => data.page === '2'), page.getByRole('button', { name: 'Berikutnya' }).click()]);
    await pageSummary('11–15 dari 15 hasil').waitFor();
    await Promise.all([filterRequest((data) => data.status === 'nonaktif'), status.selectOption('nonaktif')]);
    await pageSummary('1–2 dari 2 hasil').waitFor();
    await Promise.all([filterRequest((data) => data.q === '' && data.status === ''), page.getByRole('link', { name: 'Reset Filter' }).click()]);
    assert.equal(await status.inputValue(), '');

    await Promise.all([filterRequest((data) => data.q === prefix + 'BROWSER'), search.fill(prefix + 'BROWSER')]);
    const actions = page.locator((desktop ? '.data-table' : '.record-cards') + ' summary[aria-label="Aksi untuk Dummy BROWSER"]');
    await actions.waitFor();
    if (desktop) {
        const table = page.locator('.price-list .data-table');
        const dims = await table.evaluate((element) => ({
            headers: [...element.querySelectorAll('th')].map((th) => th.getBoundingClientRect().height),
            row: element.querySelector('tbody tr').getBoundingClientRect().height,
        }));
        assert.ok(dims.headers.every((height) => height <= 45));
        assert.ok(dims.row <= 45);
        await actions.focus();
        await page.keyboard.press('Enter');
        await page.keyboard.press('ArrowDown');
        assert.equal(await page.evaluate(() => document.activeElement.textContent.trim()), 'Ubah Harga Jual');
        await page.keyboard.press('Enter');
    } else {
        assert.equal(await page.locator('.price-list .data-table').isVisible(), false);
        await actions.click();
        await page.getByRole('button', { name: 'Ubah Harga Jual' }).click();
    }

    const dialog = page.getByRole('dialog', { name: 'Ubah Harga Jual' });
    const save = dialog.getByRole('button', { name: 'Simpan Perubahan' });
    const amount = dialog.locator('#price-harga_jual');
    await amount.waitFor().catch(async (error) => {
        await screenshot('gagal-dialog');
        const state = await page.locator('#price-edit-dialog').evaluate((element) => ({
            open: element.open, error: element.querySelector('[data-price-error]').textContent,
            input: element.querySelector('#price-harga_jual') !== null,
        }));
        throw new Error(JSON.stringify({ state, errors }), { cause: error });
    });
    const codeLabel = dialog.locator('dt').filter({ hasText: /^Kode$/ });
    assert.equal(await codeLabel.evaluate((label) => {
        const range = document.createRange();
        range.selectNodeContents(label);
        return range.getClientRects().length;
    }), 1);
    await checkOverflow();
    await save.click();
    assert.equal(await amount.getAttribute('aria-invalid'), 'true');
    await amount.fill(new Intl.NumberFormat('id-ID').format(price - 1) + ',50');
    assert.equal(await dialog.locator('[data-price-preview="baru"]').textContent(), 'Rp' + new Intl.NumberFormat('id-ID').format(price));
    await save.click();
    await dialog.getByRole('alert').filter({ hasText: 'Setujui' }).waitFor();
    await dialog.getByRole('checkbox').check();
    await dialog.getByLabel('Keterangan (opsional)').fill('Browser ' + width + ' ' + theme);
    await screenshot('ubah');
    await Promise.all([
        page.waitForResponse((res) => res.request().method() === 'PATCH' && res.ok()),
        filterRequest((data) => data.q === prefix + 'BROWSER'),
        save.click(),
    ]);
    await dialog.waitFor({ state: 'hidden' });
    await page.locator('[data-toast-message]').filter({ hasText: 'Perubahan harga jual berhasil disimpan' }).waitFor();

    await actions.click();
    await page.getByRole('button', { name: 'Detail Harga', exact: true }).click();
    const detail = page.getByRole('dialog', { name: 'Detail Harga', exact: true });
    await detail.getByText('Harga jual berada di bawah harga beli terbaru.').waitFor();
    if (desktop) {
        await page.keyboard.press('Escape');
        assert.equal(await actions.evaluate((element) => document.activeElement === element), true);
    } else {
        await detail.getByRole('button', { name: 'Tutup', exact: true }).click();
    }
    await actions.click();
    await Promise.all([
        page.waitForURL('**/riwayat?sku=*'),
        page.locator('.dropdown-panel').getByRole('link', { name: 'Riwayat Harga' }).click(),
    ]);
    await checkFilterStyle(page, desktop);
    await checkOverflow();
    const type = page.locator('#price-type');
    await Promise.all([filterRequest((data) => data.jenis === 'jual' && Boolean(data.sku), true), type.selectOption('jual')]);
    const wib = await page.evaluate(() => {
        const parts = new Intl.DateTimeFormat('en', {
            timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit', day: '2-digit',
        }).formatToParts(new Date());
        const date = Object.fromEntries(parts.map(({ type, value }) => [type, value]));
        return [date.year, date.month, date.day].join('-');
    });
    await Promise.all([filterRequest((data) => data.awal === wib, true), page.locator('#price-awal').fill(wib)]);
    const historyActions = page.locator((desktop ? '.data-table' : '.record-cards') + ' summary[aria-label="Aksi untuk Dummy BROWSER"]').first();
    await historyActions.click();
    await page.getByRole('button', { name: 'Detail', exact: true }).click();
    const change = page.getByRole('dialog', { name: 'Detail Perubahan Harga' });
    await change.getByText('Browser ' + width + ' ' + theme, { exact: true }).waitFor();
    await change.getByRole('button', { name: 'Tutup', exact: true }).click();
    await screenshot('riwayat');
    await Promise.all([filterRequest((data) => data.sku === '' && data.awal === '' && data.jenis === '', true),
        page.getByRole('link', { name: 'Reset Filter' }).click()]);
    assert.equal(await page.locator('#price-awal').inputValue(), '');
    assert.deepEqual(errors, []);
    console.log('[PASS] Chrome Harga ' + width + ' × ' + height + ' ' + theme);
}

async function checkFilterStyle(page, desktop) {
    const filter = await page.locator('[data-live-filter]').evaluate((form) => {
        const controls = [...form.querySelectorAll('input:not([type="hidden"]), select')];
        return {
            font: controls.map((control) => getComputedStyle(control).fontSize),
            color: controls.map((control) => getComputedStyle(control).color),
            placeholder: getComputedStyle(controls[0], '::placeholder').color,
            rows: new Set(controls.map((control) => control.getBoundingClientRect().top)).size,
        };
    });
    assert.ok(filter.font.every((size) => size === '12px'));
    assert.ok(filter.color.every((color) => color === filter.placeholder));
    assert.equal(filter.rows === 1, desktop);
}

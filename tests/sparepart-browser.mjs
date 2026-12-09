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
        assert.ok(await table.locator('th').evaluateAll((cells) => cells.every((cell) => cell.scrollWidth <= cell.clientWidth)));
        const sidebar = page.locator('#desktop-sidebar');
        const toggle = page.locator('.desktop-toggle');
        await toggle.click();
        await sidebar.evaluate((element) => Promise.all(element.getAnimations().map((animation) => animation.finished)));
        assert.equal((await sidebar.boundingBox()).width, 72);
        await overflow();
        await toggle.click();
        await sidebar.evaluate((element) => Promise.all(element.getAnimations().map((animation) => animation.finished)));
    }
    await listing.locator('#sparepart-search').fill('dummy page');
    await listing.locator('#sparepart-category').selectOption('Paginasi Dummy');
    await listing.locator('#sparepart-stock').selectOption('habis');
    await listing.locator('#sparepart-status').selectOption('aktif');
    await listing.getByRole('button', { name: 'Terapkan' }).click();
    await listing.getByText('1–10 dari 12 suku cadang').waitFor();
    await verifyFloatingActions(page, listing);
    await listing.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await listing.getByText('11–12 dari 12 suku cadang').waitFor();
    assert.equal(await records.count(), 2);
    assert.equal(await listing.locator('#sparepart-category').inputValue(), 'Paginasi Dummy');
    await Promise.all([page.waitForURL(`**${route}`), listing.getByRole('link', { name: 'Reset Filter' }).click()]);
    assert.equal(await listing.locator('#sparepart-category').inputValue(), '');
    assert.equal(await listing.locator('#sparepart-status').inputValue(), '');
    assert.equal(await listing.locator('#sparepart-stock').inputValue(), '');
    assert.equal(await listing.locator('#sparepart-search').inputValue(), '');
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
    await listing.getByText('1–10 dari 23 suku cadang').waitFor();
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
        await page.locator('#sparepart-results[aria-busy="true"]').waitFor({ state: 'detached' });
    }
    await listing.getByText('1–10 dari 22 suku cadang').waitFor();
    await overflow();
    assert.deepEqual(errors, []);
    console.log(`[PASS] ${width}×${height} ${theme} — tabel/kartu, dropdown, filter, modal, keyboard, rupiah, toast dan CRUD`);
}

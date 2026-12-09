import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { verifyFloatingActions } from './dropdown-browser.mjs';

export async function customerBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase05-1/', import.meta.url);
    await mkdir(screenshots, { recursive: true });
    try {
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

async function review(context, base, credentials, theme, width, height, screenshots) {
    const page = await context.newPage();
    const errors = [];
    const unexpectedStatus = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('response', (response) => {
        if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) {
            unexpectedStatus.push(response.status());
        }
    });
    await page.goto(base + '/login');
    await page.locator('#username').fill(credentials.username);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    if (width < 1024) await page.getByRole('button', { name: 'Menu', exact: true }).click();
    const moduleLink = page.getByRole('link', { name: 'Pelanggan', exact: true });
    await Promise.all([page.waitForURL('**/pelanggan'), moduleLink.click()]);
    await page.locator('h1').getByText('Data Pelanggan').waitFor();
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    const overflow = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    await overflow();
    if (width >= 1024) {
        assert.equal(await page.getByRole('link', { name: 'Pelanggan', exact: true }).getAttribute('aria-current'), 'page');
        assert.equal((await page.locator('#desktop-sidebar').boundingBox()).width, 256);
    } else {
        assert.equal(await page.getByRole('button', { name: 'Menu', exact: true }).getAttribute('aria-current'), 'page');
    }
    const table = page.locator('.customer-list .data-table');
    const cards = page.locator('.customer-list .record-cards');
    assert.equal(await table.isVisible(), width >= 768);
    assert.equal(await cards.isVisible(), width < 768);
    if (width >= 768) assert.equal(Math.round((await table.locator('tbody tr').first().boundingBox()).height), 44);
    const screenshot = fileURLToPath(new URL(width + '-' + theme + '.png', screenshots));
    await page.screenshot({ path: screenshot, animations: 'disabled' });
    await verifyFloatingActions(page, page.locator('.customer-list'));

    const search = page.getByRole('searchbox', { name: 'Cari pelanggan' });
    const filter = page.getByRole('combobox', { name: 'Status' });
    const listUpdated = () => page.locator('#customer-results [data-list-content][aria-busy="true"]').waitFor({ state: 'detached' });
    assert.equal(await page.getByRole('button', { name: 'Terapkan', exact: true }).count(), 0);
    const summary = page.locator('[data-page-summary]');
    const waitForCount = (text) => page.waitForFunction((value) => {
        return document.querySelector('[data-page-summary]').textContent === value;
    }, text);
    const searchBy = async (text) => {
        await search.fill(text);
        await listUpdated();
        assert.equal(await search.evaluate((element) => document.activeElement === element), true);
    };
    const actionBox = (name) => page.locator('details:visible').filter({ has: page.locator('summary[aria-label="Aksi untuk ' + name + '"]') });
    const openMenuAction = async (name, action) => {
        const box = actionBox(name);
        await box.locator('summary').click();
        await box.getByRole('button', { name: action, exact: true }).click();
    };
    await searchBy('Riwayat Baru');
    assert.match(await summary.textContent(), /1–1 dari 1 pelanggan/);
    const historical = credentials.prefix + 'Riwayat Baru';
    const menu = actionBox(historical).locator('summary');
    await menu.focus();
    await page.keyboard.press('Enter');
    assert.equal(await actionBox(historical).getAttribute('open'), '');
    const box = await actionBox(historical).locator('.dropdown-panel').boundingBox();
    assert.ok(box.x >= 0 && box.x + box.width <= width);
    assert.equal(await actionBox(historical).getByRole('button', { name: 'Hapus', exact: true }).count(), 0);
    await page.keyboard.press('Escape');
    assert.equal(await actionBox(historical).getAttribute('open'), null);
    assert.equal(await menu.evaluate((element) => element === document.activeElement), true);
    await openMenuAction(historical, 'Detail');
    const detail = page.getByRole('dialog', { name: 'Detail Pelanggan' });
    await detail.getByText('Kendaraan Terkait (1)').waitFor();
    assert.equal(await detail.getByText('Penghapusan tidak tersedia').isVisible(), true);
    await detail.getByRole('button', { name: 'Tutup', exact: true }).focus();
    await page.keyboard.press('Tab');
    assert.equal(await detail.evaluate((element) => element.contains(document.activeElement)), true);
    await page.keyboard.press('Escape');
    await detail.waitFor({ state: 'hidden' });
    await menu.and(page.locator(':focus')).waitFor();
    const searchElement = await search.elementHandle();
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await waitForCount('1–10 dari 12 pelanggan');
    assert.ok(await searchElement.evaluate((element) => element.isConnected));
    assert.equal(await search.inputValue(), '');
    assert.equal(await filter.inputValue(), '');
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await waitForCount('11–12 dari 12 pelanggan');
    await page.getByRole('button', { name: 'Halaman sebelumnya' }).click();
    await waitForCount('1–10 dari 12 pelanggan');

    const add = page.locator('.page-header').getByRole('button', { name: 'Tambah Pelanggan' });
    await add.click();
    const editor = page.locator('#customer-form-dialog');
    const name = editor.getByLabel('Nama Pelanggan');
    const phone = editor.getByLabel('Nomor WhatsApp');
    const address = editor.getByLabel('Alamat');
    const save = editor.locator('button[form="customer-form"]');
    assert.equal(await name.evaluate((element) => element === document.activeElement), true);
    await save.click();
    await editor.getByText('Masukkan nama pelanggan.').waitFor();
    assert.equal(await phone.getAttribute('aria-invalid'), 'true');
    const label = credentials.prefix + 'Browser ' + width + ' ' + theme;
    await name.fill(label);
    await phone.fill('08 abc');
    await save.click();
    await editor.getByText('Masukkan nomor seluler Indonesia yang valid', { exact: false }).waitFor();
    assert.equal(await name.inputValue(), label);
    await phone.fill('+62 812-3456-0200');
    const longAddress = width === 390 ? Array.from({ length: 35 }, (_, index) => 'Alamat fixture ' + index).join('\n') : 'Alamat fixture';
    await address.fill(longAddress);

    const failed = async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        await route.fulfill({ status: 500, contentType: 'text/plain', body: 'Terjadi kesalahan internal.' });
    };
    await page.route('**/pelanggan', failed);
    await save.click();
    await editor.getByRole('alert').getByText('Terjadi kesalahan saat menghubungi server. Coba lagi.').waitFor();
    assert.equal(await name.inputValue(), label);
    assert.equal(await phone.inputValue(), '+62 812-3456-0200');
    assert.equal(await page.locator('.toast').count(), 0);
    await page.unroute('**/pelanggan', failed);

    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    let sends = 0;
    const delayed = async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        sends++;
        await hold;
        await route.continue();
    };
    await page.route('**/pelanggan', delayed);
    try {
        await save.click();
        await editor.getByText('Menyimpan…').waitFor();
        assert.equal(await save.isDisabled(), true);
        assert.equal(await save.getAttribute('aria-busy'), 'true');
        const spinner = save.locator('.spinner');
        assert.equal(await spinner.evaluate((element) => getComputedStyle(element).animationName), 'none');
        assert.notEqual(await spinner.locator('svg').evaluate((element) => getComputedStyle(element).animationName), 'none');
        await page.keyboard.press('Escape');
        assert.equal(await editor.isVisible(), true);
        await editor.locator('form').evaluate((element) => element.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true })));
    } finally {
        release();
    }
    await editor.waitFor({ state: 'hidden' });
    await page.locator('.toast').getByText('Pelanggan berhasil ditambahkan.').waitFor();
    await waitForCount('1–10 dari 13 pelanggan');
    await page.unroute('**/pelanggan', delayed);
    assert.equal(sends, 1);
    await searchBy(label);
    await openMenuAction(label, 'Detail');
    await detail.getByRole('heading', { name: 'Belum ada kendaraan', exact: true }).waitFor();
    assert.equal(await detail.getByText('6281234560200').isVisible(), true);
    if (width === 390) {
        assert.ok(await detail.evaluate((element) => element.scrollHeight > element.clientHeight));
        await detail.getByRole('button', { name: 'Tutup', exact: true }).scrollIntoViewIfNeeded();
        assert.ok(await detail.evaluate((element) => element.scrollTop > 0));
    }
    await overflow();
    await detail.getByRole('button', { name: 'Tutup', exact: true }).click();

    await openMenuAction(label, 'Edit');
    await editor.getByRole('heading', { name: 'Edit Pelanggan' }).waitFor();
    await name.waitFor();
    assert.equal(await name.inputValue(), label);
    const revised = label + ' revisi';
    await name.fill(revised);
    await editor.getByRole('button', { name: 'Simpan Perubahan' }).click();
    await page.locator('.toast').getByText('Perubahan pelanggan berhasil disimpan.').waitFor();
    await actionBox(revised).waitFor();
    const confirmation = page.locator('#customer-confirmation');
    await openMenuAction(revised, 'Nonaktifkan');
    await confirmation.getByText('Pelanggan ini tidak dapat dipilih untuk transaksi baru.', { exact: false }).waitFor();
    await confirmation.getByRole('button', { name: 'Nonaktifkan', exact: true }).click();
    await page.locator('.toast').getByText('Pelanggan berhasil dinonaktifkan.').waitFor();
    await filter.selectOption('nonaktif');
    await listUpdated();
    await waitForCount('1–1 dari 1 pelanggan');
    await openMenuAction(revised, 'Aktifkan');
    await confirmation.getByText('Pelanggan ini dapat dipilih kembali', { exact: false }).waitFor();
    await confirmation.getByRole('button', { name: 'Aktifkan', exact: true }).click();
    await page.getByText('Pelanggan tidak ditemukan').waitFor();
    await filter.selectOption('aktif');
    await actionBox(revised).waitFor();
    await openMenuAction(revised, 'Hapus');
    await confirmation.getByText('Penghapusan ini tidak dapat dibatalkan.', { exact: false }).waitFor();
    await confirmation.getByRole('button', { name: 'Hapus Permanen' }).click();
    await page.locator('.toast').getByText('Pelanggan berhasil dihapus.').waitFor();
    await page.getByText('Pelanggan tidak ditemukan').waitFor();
    await overflow();
    assert.deepEqual(errors, []);
    assert.deepEqual(unexpectedStatus, []);
    console.log('[PASS] ' + width + '×' + height + ' ' + theme + ' — layout, fokus, cari/filter/paginasi, modal, loading, error, toast dan CRUD');
}

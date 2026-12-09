import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { verifyFloatingActions } from './dropdown-browser.mjs';
import { checkFieldFocus } from './field-focus-browser.mjs';

export async function vehicleBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase05-2/', import.meta.url);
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
    const issues = [];
    page.on('pageerror', (error) => issues.push(error.message));
    page.on('response', (response) => {
        if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) {
            issues.push('Aset gagal: ' + response.status());
        }
    });
    const screenshot = async (name) => page.screenshot({
        path: fileURLToPath(new URL(width + '-' + theme + '-' + name + '.png', screenshots)), animations: 'disabled',
    });
    const overflow = async () => {
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
        const dialog = page.locator('dialog[open]').last();
        if (await dialog.count()) {
            assert.ok(await dialog.evaluate((element) => element.scrollWidth <= element.clientWidth));
        }
    };
    await page.goto(base + '/login');
    await page.locator('#username').fill(credentials.username);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    const menuButton = page.getByRole('button', { name: 'Menu', exact: true });
    if (width < 1024) await menuButton.click();
    const moduleLink = page.getByRole('link', { name: 'Kendaraan', exact: true });
    await Promise.all([page.waitForURL('**/kendaraan'), moduleLink.click()]);
    await page.getByRole('heading', { name: 'Data Kendaraan', exact: true }).waitFor();
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    if (width < 1024) assert.equal(await menuButton.getAttribute('aria-current'), 'page');
    else {
        assert.equal(await moduleLink.getAttribute('aria-current'), 'page');
        assert.equal((await page.locator('#desktop-sidebar').boundingBox()).width, 256);
    }
    const table = page.locator('.vehicle-list .data-table');
    const cards = page.locator('.vehicle-list .record-cards');
    assert.equal(await table.isVisible(), width >= 768);
    assert.equal(await cards.isVisible(), width < 768);
    if (width >= 768) assert.equal(Math.round((await table.locator('tbody tr').first().boundingBox()).height), 44);
    await overflow();
    await screenshot('daftar');
    await verifyFloatingActions(page, page.locator('.vehicle-list'));

    const search = page.getByRole('searchbox', { name: 'Cari kendaraan' });
    const filter = page.getByRole('combobox', { name: 'Status', exact: true });
    const listUpdated = () => page.locator('#vehicle-results [data-list-content][aria-busy="true"]').waitFor({ state: 'detached' });
    assert.equal(await page.getByRole('button', { name: 'Terapkan', exact: true }).count(), 0);
    const searchBy = async (text) => {
        await search.fill(text);
        await listUpdated();
        assert.equal(await search.evaluate((element) => document.activeElement === element), true);
    };
    const count = (text) => page.locator('[data-page-summary]').getByText(text, { exact: true }).waitFor();
    const menu = (plate) => page.locator('details:visible').filter({ has: page.locator('summary[aria-label="Aksi untuk ' + plate + '"]') });
    const openAction = async (plate, label) => {
        await menu(plate).locator('summary').click();
        await menu(plate).getByRole('button', { name: label, exact: true }).click();
    };
    const toast = (message) => page.locator('.toast').getByText(message, { exact: true }).waitFor();
    const historical = credentials.plate + 'Y';
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await count('11–15 dari 15 kendaraan');
    await searchBy(historical);
    await count('1–1 dari 1 kendaraan');
    const historicalAction = menu(historical).locator('summary');
    await historicalAction.focus();
    await page.keyboard.press('Enter');
    const panel = await menu(historical).locator('.dropdown-panel').boundingBox();
    assert.ok(panel.x >= 0 && panel.x + panel.width <= width);
    assert.equal(await menu(historical).getByRole('button', { name: 'Hapus', exact: true }).count(), 0);
    await page.keyboard.press('Escape');
    assert.equal(await menu(historical).getAttribute('open'), null);
    await openAction(historical, 'Detail');
    const detail = page.getByRole('dialog', { name: 'Detail Kendaraan' });
    await detail.getByText('Jumlah transaksi', { exact: true }).waitFor();
    assert.ok(await detail.getByText('Gunakan status Nonaktif', { exact: false }).isVisible());
    await detail.getByRole('button', { name: 'Tutup', exact: true }).focus();
    await page.keyboard.press('Tab');
    assert.ok(await detail.evaluate((element) => element.contains(document.activeElement)));
    await page.keyboard.press('Escape');
    await detail.waitFor({ state: 'hidden' });
    await historicalAction.and(page.locator(':focus')).waitFor();
    const searchElement = await search.elementHandle();
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await count('1–10 dari 15 kendaraan');
    assert.ok(await searchElement.evaluate((element) => element.isConnected));
    assert.equal(await search.inputValue(), '');
    assert.equal(await filter.inputValue(), '');

    const add = page.locator('.page-header').getByRole('button', { name: 'Tambah Kendaraan' });
    const editor = page.locator('#vehicle-form-dialog');
    if (width === 1440 && theme === 'light') {
        await page.route('**/kendaraan/pemilik', (route) => route.fulfill({ json: { owners: [], more: false } }), { times: 1 });
        await add.click();
        const customerLink = editor.getByRole('link', { name: 'Buka Data Pelanggan' });
        await customerLink.waitFor();
        assert.equal(await customerLink.getAttribute('href'), '/pelanggan');
        await editor.getByRole('button', { name: 'Batal', exact: true }).click();
        await editor.waitFor({ state: 'hidden' });
    }
    await add.click();
    const picker = editor.getByRole('combobox', { name: 'Pemilik Kendaraan' });
    const save = editor.getByRole('button', { name: 'Simpan', exact: true });
    assert.ok(await picker.evaluate((element) => element === document.activeElement));
    await editor.getByRole('listbox').waitFor();
    await picker.press('Escape');
    await editor.getByRole('listbox').waitFor({ state: 'hidden' });
    assert.ok(await editor.isVisible());
    await save.click();
    await editor.getByText('Pilih pelanggan aktif sebagai pemilik.').waitFor();
    assert.equal(await picker.getAttribute('aria-invalid'), 'true');
    await picker.fill('Nonaktif');
    await editor.getByText('Pelanggan aktif tidak ditemukan.').waitFor();
    await picker.fill('081234567810');
    await editor.getByRole('option', { name: /Asal/ }).waitFor();
    await picker.press('ArrowDown');
    assert.ok(await picker.getAttribute('aria-activedescendant'));
    await picker.press('Enter');
    assert.equal(await picker.inputValue(), credentials.prefix + 'Asal');
    assert.equal(await picker.getAttribute('aria-invalid'), null);
    await checkFieldFocus(picker);
    const plate = 'BM ' + width + ' ' + theme[0].toUpperCase();
    const number = editor.getByLabel('Nomor Polisi');
    await number.fill(plate.replaceAll(' ', '').toLowerCase());
    await editor.getByLabel('Merek').fill('Merek Browser');
    assert.equal(await number.inputValue(), plate);
    await editor.getByLabel('Model').fill('Model Browser');
    await overflow();

    if (width === 1440 && theme === 'light') {
        await page.route('**/kendaraan', (route) => route.fulfill({ status: 500, contentType: 'text/plain', body: 'Terjadi kesalahan internal.' }), { times: 1 });
        await save.click();
        await editor.getByRole('alert').getByText('Terjadi kesalahan saat menghubungi server. Coba lagi.').waitFor();
        assert.equal(await number.inputValue(), plate);
        assert.equal(await page.locator('.toast').count(), 0);
    }
    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    let sends = 0;
    const delayed = async (route) => {
        if (route.request().method() !== 'POST') return route.continue();
        sends++;
        await hold;
        await route.continue();
    };
    await page.route('**/kendaraan', delayed);
    try {
        await save.click();
        await editor.getByText('Menyimpan…').waitFor();
        const button = editor.locator('button[form="vehicle-form"]');
        assert.equal(await button.isDisabled(), true);
        assert.equal(await button.getAttribute('aria-busy'), 'true');
        const spinner = button.locator('.spinner');
        assert.equal(await spinner.evaluate((element) => getComputedStyle(element).animationName), 'none');
        assert.notEqual(await spinner.locator('svg').evaluate((element) => getComputedStyle(element).animationName), 'none');
        await page.keyboard.press('Escape');
        assert.ok(await editor.isVisible());
        await editor.locator('form').evaluate((form) => form.requestSubmit());
    } finally {
        release();
    }
    await editor.waitFor({ state: 'hidden' });
    await toast('Kendaraan berhasil ditambahkan.');
    await listUpdated();
    await page.unroute('**/kendaraan', delayed);
    assert.equal(sends, 1);

    await searchBy(plate);
    await openAction(plate, 'Edit');
    await editor.getByText(credentials.prefix + 'Asal', { exact: true }).waitFor();
    assert.equal(await picker.isVisible(), false);
    assert.equal(await number.inputValue(), plate);
    await number.fill(plate.replaceAll(' ', '').toLowerCase());
    await editor.getByLabel('Model').fill('Model Diubah');
    assert.equal(await number.inputValue(), plate);
    await editor.getByRole('button', { name: 'Simpan Perubahan' }).click();
    await toast('Perubahan kendaraan berhasil disimpan.');
    await listUpdated();
    await openAction(plate, 'Pindah Pemilik');
    const transferDialog = page.locator('#vehicle-transfer-dialog');
    await transferDialog.getByText('Jadwal servis lama').waitFor();
    const target = transferDialog.getByRole('combobox', { name: 'Pemilik Baru' });
    await target.fill('Asal');
    await transferDialog.getByText('Pelanggan aktif tidak ditemukan.').waitFor();
    await target.fill('Tujuan');
    const targetOption = transferDialog.getByRole('option', { name: /Tujuan/ });
    await targetOption.waitFor();
    await overflow();
    await screenshot('pindah-pemilik');
    if (width < 1024) await targetOption.tap();
    else await targetOption.click();
    assert.equal(await target.inputValue(), credentials.prefix + 'Tujuan');
    if (width === 390) {
        await page.setViewportSize({ width, height: 450 });
        const confirmTransfer = transferDialog.getByRole('button', { name: 'Konfirmasi Pindah Pemilik' });
        await confirmTransfer.scrollIntoViewIfNeeded();
        assert.ok(await transferDialog.evaluate((element) => element.scrollHeight > element.clientHeight && element.scrollTop > 0));
        await overflow();
    }
    await transferDialog.getByRole('button', { name: 'Konfirmasi Pindah Pemilik' }).click();
    await toast('Pemilik kendaraan berhasil dipindahkan.');
    await listUpdated();
    if (width === 390) await page.setViewportSize({ width, height });
    await openAction(plate, 'Detail');
    await detail.getByText(credentials.prefix + 'Tujuan', { exact: true }).waitFor();
    assert.ok(await detail.getByText('Belum ada riwayat transaksi.').isVisible());
    await detail.getByRole('button', { name: 'Tutup', exact: true }).click();

    const confirmation = page.locator('#vehicle-confirmation');
    await openAction(plate, 'Nonaktifkan');
    await confirmation.getByRole('button', { name: 'Nonaktifkan', exact: true }).click();
    await toast('Kendaraan berhasil dinonaktifkan.');
    await listUpdated();
    await filter.selectOption('nonaktif');
    await listUpdated();
    await count('1–1 dari 1 kendaraan');
    await openAction(plate, 'Aktifkan');
    await confirmation.getByRole('button', { name: 'Aktifkan', exact: true }).click();
    await page.getByText('Kendaraan tidak ditemukan', { exact: true }).waitFor();
    await filter.selectOption('');
    await count('1–1 dari 1 kendaraan');
    await openAction(plate, 'Hapus');
    await confirmation.getByRole('button', { name: 'Hapus Permanen', exact: true }).click();
    await toast('Kendaraan berhasil dihapus.');
    await page.getByText('Kendaraan tidak ditemukan', { exact: true }).waitFor();
    await overflow();
    assert.deepEqual(issues, []);
    console.log('[PASS] ' + width + '×' + height + ' ' + theme + ' — tabel/kartu, selector, keyboard, dropdown, modal, toast dan CRUD');
}

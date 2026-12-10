import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { verifyFloatingActions } from './dropdown-browser.mjs';

export async function inventoryBrowserTests(base, credentials) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const screenshots = new URL('../storage/ui-testing/phase06-2/', import.meta.url);
    try {
        await mkdir(screenshots, { recursive: true });
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({
                    viewport: { width, height }, isMobile: width === 390, hasTouch: width < 1024, colorScheme: theme,
                });
                try {
                    await review(context, base, credentials, width, height, theme, screenshots);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(context, base, { username, password, prefix }, width, height, theme, screenshots) {
    const page = await context.newPage();
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('response', (response) => {
        if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) errors.push(response.url());
    });
    const mobile = width < 1024;
    const overflow = async () => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    const route = '/persediaan';
    await page.goto(base + '/login');
    await page.locator('#username').fill(username);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    if (mobile) await page.getByRole('button', { name: 'Menu', exact: true }).click();
    await Promise.all([page.waitForURL('**' + route), page.getByRole('link', { name: 'Persediaan', exact: true }).click()]);
    await page.getByRole('heading', { name: 'Persediaan', exact: true }).waitFor();
    await page.evaluate(() => document.fonts.ready);
    const current = mobile ? page.getByRole('button', { name: 'Menu', exact: true })
        : page.locator('.sidebar').getByRole('link', { name: 'Persediaan', exact: true });
    assert.equal(await current.getAttribute('aria-current'), 'page');
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    assert.equal(await page.getByRole('button', { name: 'Stok Keluar', exact: true }).isEnabled(), true);
    await overflow();

    const filter = page.locator('[data-live-filter]');
    const filterLayout = await filter.evaluate((form) => {
        const controls = [...form.querySelectorAll('input:not([type="hidden"]), select')];
        return {
            fontSizes: controls.map((control) => getComputedStyle(control).fontSize),
            colors: controls.map((control) => getComputedStyle(control).color),
            rows: new Set(controls.map((control) => control.getBoundingClientRect().top)).size,
            placeholder: getComputedStyle(controls[0], '::placeholder').fontSize,
            placeholderColor: getComputedStyle(controls[0], '::placeholder').color,
            dateColors: controls.filter((control) => control.type === 'date')
                .map((control) => getComputedStyle(control, '::-webkit-datetime-edit').color),
        };
    });
    assert.ok(filterLayout.fontSizes.every((size) => size === '12px'));
    assert.equal(filterLayout.placeholder, '12px');
    assert.ok([...filterLayout.colors, ...filterLayout.dateColors].every((color) => color === filterLayout.placeholderColor));
    assert.equal(filterLayout.rows, width >= 1024 ? 1 : width >= 600 ? 3 : 5);
    const sourceFit = await filter.locator('#inventory-source').evaluate((select) => {
        const css = getComputedStyle(select);
        const canvas = document.createElement('canvas').getContext('2d');
        canvas.font = css.fontWeight + ' ' + css.fontSize + ' ' + css.fontFamily;
        const available = select.clientWidth - parseFloat(css.paddingLeft) - parseFloat(css.paddingRight)
            - (css.appearance === 'auto' ? 16 : 0);
        return [...select.options].filter((option) => canvas.measureText(option.label).width > available).map((option) => option.label);
    });
    assert.ok(!sourceFit.includes('Semua Sumber'));
    assert.ok(!sourceFit.includes('Pengeluaran Manual'), `Label Pengeluaran Manual muat pada ${width}px (${theme})`);
    const listing = page.locator('.inventory-list');
    const results = listing.locator('[data-list-content]');
    const records = listing.locator('[data-record]:visible');
    const search = filter.getByRole('searchbox');
    const pending = page.waitForRequest((request) => request.url() === base + route + '/cari');
    const before = Date.now();
    await search.fill(prefix + 'BROWSER');
    await filter.locator('..').locator('[data-live-filter][data-loading]').waitFor();
    await pending;
    assert.ok(Date.now() - before >= 320, 'Pencarian menunggu debounce 350 ms');
    await filter.locator('#inventory-date-awal').fill('2025-03-01');
    await filter.locator('#inventory-date-akhir').fill('2025-03-01');
    await results.getByText('1–10 dari 12 mutasi', { exact: true }).waitFor();
    assert.ok(await search.evaluate((element) => parseFloat(getComputedStyle(element).borderTopWidth) === 1));
    assert.equal(await listing.locator('.data-table').isVisible(), !mobile);
    assert.equal(await listing.locator('.record-cards').isVisible(), mobile);
    if (!mobile) {
        assert.equal(Math.round((await records.first().boundingBox()).height), 44);
        assert.ok(await listing.locator('thead th').evaluateAll((columns) =>
            columns.every((column) => getComputedStyle(column).whiteSpace === 'nowrap')));
    }
    await verifyFloatingActions(page, listing);
    await listing.getByRole('button', { name: 'Halaman berikutnya' }).click();
    await results.getByText('11–12 dari 12 mutasi').waitFor();
    await filter.locator('#inventory-type').selectOption('keluar');
    await results.getByText('0 mutasi', { exact: true }).waitFor();
    await filter.locator('#inventory-type').selectOption('masuk');
    await filter.locator('#inventory-source').selectOption('stok_awal');
    await results.getByText('0 mutasi', { exact: true }).waitFor();
    await filter.locator('#inventory-source').selectOption('pembelian');
    await results.getByText('1–10 dari 12 mutasi', { exact: true }).waitFor();
    await records.first().locator('summary').click();
    await page.getByRole('button', { name: 'Detail', exact: true }).click();
    const detail = page.getByRole('dialog', { name: 'Detail Mutasi' });
    await detail.getByText('Administrator', { exact: true }).waitFor();
    await detail.getByRole('button', { name: 'Lihat Batch' }).click();
    await page.getByRole('dialog', { name: 'Detail Batch' }).getByText('Jumlah Tersisa').waitFor();
    await page.getByRole('dialog').getByRole('button', { name: 'Tutup', exact: true }).click();

    await filter.getByRole('link', { name: 'Reset Filter' }).click();
    await page.waitForFunction(() => !document.querySelector('[data-live-filter]').hasAttribute('data-loading'));
    assert.equal(await search.inputValue(), '');
    assert.equal(await filter.locator('#inventory-date-awal').inputValue(), '');
    assert.equal(await filter.locator('#inventory-date-akhir').inputValue(), '');
    await page.getByRole('link', { name: 'Batch Persediaan', exact: true }).click();
    await page.getByRole('heading', { name: 'Batch Persediaan', exact: true }).waitFor();
    await overflow();
    assert.equal(await page.getByRole('link', { name: 'Batch Persediaan', exact: true }).getAttribute('aria-current'), 'page');
    await page.getByRole('link', { name: 'Mutasi Stok', exact: true }).click();
    await page.getByRole('heading', { name: 'Mutasi Stok', exact: true }).waitFor();
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: fileURLToPath(new URL(width + '-' + theme + '.png', screenshots)) });

    const add = page.getByRole('button', { name: 'Stok Masuk', exact: true });
    const loadKey = page.waitForResponse((response) => response.url() === base + route + '/formulir');
    await add.click();
    await loadKey;
    const modal = page.getByRole('dialog', { name: 'Stok Masuk' });
    const selector = modal.getByRole('combobox', { name: 'Suku Cadang' });
    await selector.fill(prefix + 'INACTIVE');
    await modal.getByText('Suku cadang aktif tidak ditemukan.', { exact: true }).waitFor();
    await selector.fill(prefix + 'BROWSER');
    await modal.getByRole('option', { name: /Dummy BROWSER/ }).waitFor();
    await selector.press('ArrowDown');
    assert.ok(await selector.getAttribute('aria-activedescendant'));
    await selector.press('Enter');
    await modal.getByText('Harga Beli Terbaru', { exact: true }).waitFor();
    await modal.getByText('Rp80.000', { exact: true }).waitFor();
    const codeLabel = modal.locator('[data-receipt-part] dt').filter({ hasText: /^Kode$/ });
    assert.ok(await codeLabel.evaluate((label) => label.getBoundingClientRect().height <= parseFloat(getComputedStyle(label).lineHeight)));
    await modal.locator('#receipt-source').selectOption('stok_awal');
    await modal.getByText(/tidak tercatat sebagai kas keluar/i).waitFor();
    assert.equal(await modal.locator('#receipt-payment').isVisible(), false);
    await modal.locator('#receipt-source').selectOption('pembelian');
    await modal.locator('#receipt-quantity').fill('2');
    await modal.locator('#receipt-cost').fill('5000,50');
    await modal.getByText('Rp10.002', { exact: true }).waitFor();
    assert.match(await modal.locator('[data-receipt-stock]').textContent(), /^\d+ pcs$/);
    const submit = modal.getByRole('button', { name: 'Simpan', exact: true });
    await submit.click();
    await modal.getByText('Pilih Tunai atau Transfer.', { exact: true }).waitFor();
    assert.equal(await modal.locator('#receipt-payment').getAttribute('aria-invalid'), 'true');
    await modal.locator('#receipt-payment').selectOption('transfer');
    assert.equal(await modal.locator('#receipt-payment').getAttribute('aria-invalid'), null);
    await modal.locator('#receipt-date').fill('2025-04-01T09:00');
    const header = await modal.locator('.dialog-header').boundingBox();
    const box = await modal.boundingBox();
    assert.ok(header.y >= box.y && header.y + header.height <= height);
    await overflow();
    await page.screenshot({ path: fileURLToPath(new URL(width + '-' + theme + '-receipt.png', screenshots)) });
    const recover = width === 1440 && theme === 'light';
    let calls = 0;
    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    await page.route(base + route, async (request) => {
        if (request.request().method() !== 'POST') return request.continue();
        calls++;
        await hold;
        if (recover && calls === 1) {
            const response = await request.fetch();
            assert.equal(response.status(), 201);
            await request.abort();
            return;
        }
        await request.continue();
    });
    await submit.click();
    const busy = modal.locator('button[aria-busy="true"]');
    await busy.waitFor();
    assert.equal(await busy.isDisabled(), true);
    assert.equal(await page.locator('.toast').filter({ hasText: 'Stok masuk berhasil dicatat.' }).count(), 0);
    await page.keyboard.press('Escape');
    assert.equal(await modal.isVisible(), true);
    release();
    if (recover) {
        await modal.getByText(/Hasil penyimpanan belum diketahui/).waitFor();
        const replay = page.waitForResponse((response) => response.url() === base + route && response.request().method() === 'POST');
        await modal.getByRole('button', { name: 'Coba Simpan Lagi' }).click();
        assert.equal((await replay).status(), 200);
    }
    await page.locator('.toast').filter({ hasText: 'Stok masuk berhasil dicatat.' }).waitFor();
    await modal.waitFor({ state: 'hidden' });
    assert.equal(calls, recover ? 2 : 1);
    await page.unroute(base + route);
    await reviewIssue(page, base, prefix, width, theme, screenshots, overflow);
    await overflow();
    assert.deepEqual(errors, []);
    console.log('[PASS] Chrome Persediaan ' + width + ' × ' + height + ' ' + theme);
}

async function reviewIssue(page, base, prefix, width, theme, screenshots, overflow) {
    const route = base + '/persediaan/keluar';
    const code = `${prefix}OUT-${width}-${theme.toUpperCase()}`;
    const dialog = page.getByRole('dialog', { name: 'Stok Keluar' });
    const onResponse = (url) => page.waitForResponse((response) => response.url() === url && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Stok Keluar', exact: true }).click();
    const selector = dialog.getByRole('combobox', { name: 'Suku Cadang' });
    await selector.fill(code);
    await dialog.getByRole('option', { name: new RegExp(code) }).waitFor();
    await selector.press('ArrowDown');
    await selector.press('Enter');
    await dialog.locator('[data-part-field="is_active"]').filter({ hasText: theme === 'light' ? /^Aktif$/ : /^Nonaktif$/ }).waitFor();
    const quantity = dialog.getByRole('spinbutton', { name: 'Jumlah Keluar' });
    const note = dialog.getByRole('textbox', { name: 'Keterangan' });
    const submit = dialog.getByRole('button', { name: 'Simpan', exact: true });
    await quantity.fill('1.5');
    await dialog.getByText(/Masukkan jumlah bilangan bulat positif/).waitFor();
    assert.ok(await submit.isDisabled());
    await quantity.fill('8');
    await dialog.getByText('Jumlah keluar melebihi stok tersedia.').waitFor();
    await quantity.fill('3');
    await dialog.getByText('Rp160.000', { exact: true }).waitFor();
    await dialog.getByText('4 pcs', { exact: true }).waitFor();
    assert.equal(await dialog.locator('[data-issue-lines] li').count(), 2);
    await submit.click();
    await dialog.getByText('Isi keterangan pengeluaran yang valid.').waitFor();
    assert.equal(await note.getAttribute('aria-invalid'), 'true');
    await note.fill('Barang dummy rusak');
    assert.equal(await note.getAttribute('aria-invalid'), null);
    await overflow();
    await page.screenshot({ path: fileURLToPath(new URL(width + '-' + theme + '-issue.png', screenshots)) });

    const recover = width === 1440 && theme === 'light';
    if (recover) {
        const csrf = await page.locator('meta[name="csrf-token"]').getAttribute('content');
        const headers = { Accept: 'application/json', 'X-CSRF-Token': csrf };
        const formKey = await page.request.post(base + '/persediaan/formulir', { headers, data: {} });
        const { request_key } = await formKey.json();
        const receipt = await page.request.post(base + '/persediaan', { headers, data: {
            id_sparepart: await dialog.locator('input[name="id_sparepart"]').inputValue(), request_key,
            sumber_mutasi: 'pembelian', metode_pembayaran: 'tunai', jumlah: 3, harga_beli: 40000, tanggal: '2025-01-01T08:00',
        } });
        assert.equal(receipt.status(), 201);
        const conflict = onResponse(route);
        await submit.click();
        assert.equal((await conflict).status(), 409);
        await dialog.getByText(/Rincian FIFO berubah/).waitFor();
        await dialog.getByText('Rp120.000', { exact: true }).waitFor();
        assert.ok(await dialog.isVisible());
        const confirm = dialog.getByRole('button', { name: 'Konfirmasi Stok Keluar' });
        let release;
        const hold = new Promise((resolve) => { release = resolve; });
        let calls = 0;
        await page.route(route, async (intercepted) => {
            if (++calls !== 1) return intercepted.continue();
            await hold;
            assert.equal((await intercepted.fetch()).status(), 201);
            await intercepted.abort();
        });
        await confirm.click();
        await dialog.locator('button[aria-busy="true"]').waitFor();
        assert.equal(await page.getByText('Stok keluar berhasil dicatat.', { exact: true }).count(), 0);
        await page.keyboard.press('Escape');
        assert.ok(await dialog.isVisible());
        release();
        await dialog.getByText(/Hasil penyimpanan belum diketahui/).waitFor();
        const replay = onResponse(route);
        await dialog.getByRole('button', { name: 'Coba Simpan Lagi' }).click();
        assert.equal((await replay).status(), 200);
        assert.equal(calls, 2);
        await page.unroute(route);
    } else {
        const saved = onResponse(route);
        await submit.click();
        assert.equal((await saved).status(), 201);
    }
    await page.getByText('Stok keluar berhasil dicatat.', { exact: true }).waitFor();
    await dialog.waitFor({ state: 'hidden' });
    const filter = page.locator('[data-live-filter]');
    await filter.getByRole('searchbox').fill(code);
    await filter.locator('#inventory-source').selectOption('pengeluaran_manual');
    await page.locator('[data-page-summary]').filter({ hasText: /^1–1 dari 1 mutasi$/ }).waitFor();
    await page.locator('[data-record]:visible summary').click();
    await page.getByRole('button', { name: 'Detail', exact: true }).click();
    const detail = page.getByRole('dialog', { name: 'Detail Mutasi' });
    await detail.getByText('Barang dummy rusak', { exact: true }).waitFor();
    await detail.getByText(recover ? 'Rp120.000' : 'Rp160.000', { exact: true }).waitFor();
    await page.screenshot({ path: fileURLToPath(new URL(width + '-' + theme + '-issue-detail.png', screenshots)) });
    await detail.getByRole('button', { name: 'Lihat Batch' }).first().click();
    const batch = page.getByRole('dialog', { name: 'Detail Batch' });
    await batch.getByText('Riwayat Alokasi dan Pengembalian', { exact: true }).waitFor();
    await batch.getByText('Pengeluaran Manual', { exact: true }).waitFor();
    await overflow();
}

import assert from 'node:assert/strict';
import { pathToFileURL } from 'node:url';

export async function inventoryIntegrationBrowserTests(base, { username, password, code }) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    console.log('Chrome ' + browser.version());
    try {
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({ viewport: { width, height }, isMobile: width === 390,
                    hasTouch: width < 1024, colorScheme: theme });
                try {
                    const page = await context.newPage();
                    await review(page, base, { username, password, code, theme, width });
                    console.log(`[PASS] Chrome lintas modul ${width} × ${height} ${theme}`);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(page, base, { username, password, code, theme, width }) {
    page.setDefaultTimeout(10000);
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const filter = page.locator('[data-live-filter]');
    const search = filter.getByRole('searchbox');
    const records = page.locator('[data-list-content] [data-record]:visible');
    const sidebar = page.locator('#desktop-sidebar');
    const sidebarBounds = () => sidebar.evaluate((element) => {
        const bounds = element.getBoundingClientRect();
        return [bounds.x, bounds.y, bounds.width, bounds.height, element.querySelector('.module-navigation').scrollTop];
    });
    const navigate = async (label, route) => {
        const menu = page.locator(width >= 1024 ? '#desktop-sidebar' : '#mobile-drawer');
        if (width < 1024) await page.getByRole('button', { name: 'Menu', exact: true }).click();
        await Promise.all([
            page.waitForURL((url) => url.pathname === route),
            menu.getByRole('link', { name: label, exact: true }).click(),
        ]);
    };
    const expectFilter = (predicate, action) => Promise.all([
        page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.origin === base && url.pathname.endsWith('/cari') && response.request().method() === 'POST'
                && response.ok() && predicate(response.request().postDataJSON());
        }),
        action(),
    ]);
    const fieldValues = (dialog) => dialog.locator('dd');
    const actionMenu = async (record) => {
        const toggle = record.locator('summary');
        await toggle.scrollIntoViewIfNeeded();
        const before = await sidebarBounds();
        await toggle.click();
        assert.deepEqual(await sidebarBounds(), before);
        return record.locator('.dropdown-panel');
    };
    const close = (dialog) => dialog.getByRole('button', { name: 'Tutup', exact: true }).click();

    await page.goto(base + '/login');
    await page.locator('#username').fill(username);
    await page.locator('#password').fill(password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    await navigate('Suku Cadang', '/suku-cadang');
    await checkFilter(page, filter, width, theme);
    const start = performance.now();
    const requestTime = page.waitForRequest((request) => new URL(request.url()).pathname === '/suku-cadang/cari')
        .then(() => performance.now());
    const pending = expectFilter((data) => data.q === code, () => search.fill(code));
    await filter.locator('.live-filter-spinner').waitFor();
    assert.ok(await requestTime - start >= 340, 'Pencarian menunggu debounce 350 ms.');
    await pending;
    await records.getByText('4 pcs', { exact: true }).waitFor();
    await expectFilter((data) => data.stok === 'menipis', () => filter.locator('#sparepart-stock').selectOption('menipis'));
    await expectFilter((data) => data.q === '' && data.stok === '', () => filter.getByRole('link', { name: 'Reset Filter' }).click());
    assert.equal(await search.inputValue(), '');
    await expectFilter((data) => data.q === code, () => search.fill(code));
    await records.getByText('Rp60.000', { exact: true }).waitFor();
    await records.getByText('Rp90.000', { exact: true }).waitFor();
    await (await actionMenu(records)).getByRole('button', { name: 'Detail', exact: true }).click();
    const part = page.getByRole('dialog', { name: 'Detail Suku Cadang' });
    await fieldValues(part).getByText('4', { exact: true }).first().waitFor();
    await Promise.all([
        page.waitForURL('**/pengelolaan-harga?q=*'), part.getByRole('link', { name: 'Pengelolaan Harga' }).click(),
    ]);

    await checkFilter(page, filter, width, theme);
    assert.equal(await search.inputValue(), code);
    await (await actionMenu(records)).getByRole('button', { name: 'Detail Harga', exact: true }).click();
    const price = page.getByRole('dialog', { name: 'Detail Harga', exact: true });
    for (const value of ['Rp60.000', 'Rp90.000', '4 pcs']) await fieldValues(price).getByText(value, { exact: true }).waitFor();
    await close(price);
    await Promise.all([
        page.waitForURL('**/pengelolaan-harga/riwayat?sku=*'),
        (await actionMenu(records)).getByRole('link', { name: 'Riwayat Harga' }).click(),
    ]);
    await checkFilter(page, filter, width, theme);
    await expectFilter((data) => data.jenis === 'jual' && data.sku !== '', () => filter.locator('#price-type').selectOption('jual'));
    await records.getByText('Rp90.000', { exact: true }).waitFor();
    await (await actionMenu(records)).getByRole('button', { name: 'Detail', exact: true }).click();
    const history = page.getByRole('dialog', { name: 'Detail Perubahan Harga' });
    for (const value of ['Rp80.000', 'Rp90.000']) await fieldValues(history).getByText(value, { exact: true }).waitFor();
    await close(history);
    await expectFilter((data) => data.jenis === '' && data.sku === '', () => filter.getByRole('link', { name: 'Reset Filter' }).click());

    await navigate('Persediaan', '/persediaan');
    await checkFilter(page, filter, width, theme);
    await expectFilter((data) => data.q === code, () => search.fill(code));
    await expectFilter((data) => data.jenis === 'keluar', () => filter.locator('#inventory-type').selectOption('keluar'));
    await records.getByText('Pengeluaran Manual', { exact: true }).waitFor();
    await (await actionMenu(records)).getByRole('button', { name: 'Detail', exact: true }).click();
    const issue = page.getByRole('dialog', { name: 'Detail Mutasi' });
    for (const value of ['Rp90.000', 'Rp160.000']) await fieldValues(issue).getByText(value, { exact: true }).waitFor();
    await issue.getByRole('button', { name: 'Lihat Batch' }).last().click();
    const batch = page.getByRole('dialog', { name: 'Detail Batch' });
    for (const value of ['Rp90.000', 'Rp60.000', '4 pcs', 'Rp240.000']) await fieldValues(batch).getByText(value, { exact: true }).waitFor();
    await Promise.all([
        page.waitForURL('**/pengelolaan-harga?q=*'), batch.getByRole('link', { name: 'Pengelolaan Harga' }).click(),
    ]);
    assert.equal(await search.inputValue(), code);
    assert.deepEqual(errors, []);
}

async function checkFilter(page, form, width, theme) {
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), width);
    assert.equal(await form.getByRole('button', { name: 'Terapkan' }).count(), 0);
    const sizing = (root) => Array.from(root.querySelectorAll('input:not([type="hidden"]), select, [data-list-reset]'),
        (control) => [control.offsetWidth, control.offsetHeight]);
    const before = await form.evaluate(sizing);
    await form.getByRole('searchbox').focus();
    assert.deepEqual(await form.evaluate(sizing), before);
    const style = await form.evaluate((root) => {
        const controls = [...root.querySelectorAll('input:not([type="hidden"]), select')];
        const search = controls[0];
        const spinner = root.querySelector('.live-filter-spinner');
        const css = getComputedStyle(search);
        return {
            fonts: controls.map((control) => getComputedStyle(control).fontSize),
            colors: controls.map((control) => getComputedStyle(control).color),
            placeholder: getComputedStyle(search, '::placeholder').color,
            border: [css.borderTopWidth, css.borderTopColor],
            animation: [getComputedStyle(spinner).animationName, getComputedStyle(spinner.firstElementChild).animationName],
        };
    });
    assert.ok(style.fonts.every((font) => font === '12px'), style.fonts.join(', '));
    assert.ok(style.colors.every((color) => color === style.placeholder));
    assert.deepEqual(style.border, ['1px', 'rgb(234, 88, 12)']);
    assert.deepEqual(style.animation, ['none', 'spin']);
}

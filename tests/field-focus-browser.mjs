import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { fileURLToPath, pathToFileURL } from 'node:url';

export async function checkFieldFocus(field) {
    await field.evaluate((element) => element.blur());
    const appearance = (element) => {
        const style = getComputedStyle(element);
        const wrapper = getComputedStyle(element.closest('.field-control'));
        const { x, y, width, height } = element.getBoundingClientRect();
        return {
            bounds: [x, y, width, height], width: style.borderTopWidth, radius: style.borderTopLeftRadius,
            color: style.borderTopColor, outline: style.outlineStyle, shadow: style.boxShadow,
            wrapperBorder: wrapper.borderTopWidth, wrapperShadow: wrapper.boxShadow,
        };
    };
    await field.scrollIntoViewIfNeeded();
    const normal = await field.evaluate(appearance);
    await field.focus();
    assert.equal(await field.evaluate((element) => element.matches(':focus-visible')), true);
    const active = await field.evaluate(appearance);
    assert.deepEqual(active, { ...normal, outline: 'none', color: 'rgb(234, 88, 12)' });
    assert.equal(active.width, '1px');
    assert.equal(active.radius, '8px');
    assert.equal(active.shadow, 'none');
    assert.equal(active.wrapperBorder, '0px');
    assert.equal(active.wrapperShadow, 'none');
    assert.notEqual(normal.color, active.color);
}

export async function fieldFocusBrowserTests(base, { username, password }) {
    const module = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(module.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const modules = [
        '/pelanggan', '/kendaraan', '/suku-cadang', '/jasa-servis', '/persediaan',
        '/pengelolaan-harga', '/pengelolaan-harga/riwayat', '/transaksi', '/transaksi/baru',
        '/transaksi/servis/baru', '/transaksi/retail/baru', '/riwayat-servis',
        '/pengingat-servis', '/pengeluaran', '/laporan',
    ];
    try {
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const page = await browser.newPage({
                    viewport: { width, height }, colorScheme: theme, isMobile: width < 1024, hasTouch: width < 1024,
                });
                page.setDefaultTimeout(8000);
                const failures = [];
                page.on('pageerror', (error) => failures.push(error.message));
                page.on('response', (response) => {
                    if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) {
                        failures.push(response.url());
                    }
                });

                try {
                    const visit = async (route) => {
                        const response = await page.goto(base + route);
                        assert.equal(response.status(), 200, route);
                        assert.equal(new URL(page.url()).pathname, route);
                        await page.locator('main h1').waitFor();
                        assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    };
                    await visit('/login');
                    const loginName = page.locator('#username');
                    const loginPassword = page.locator('#password');
                    await checkFieldFocus(loginName);
                    await page.keyboard.press('Tab');
                    assert.ok(await loginPassword.evaluate((element) => element.matches(':focus-visible')));
                    await checkFieldFocus(loginPassword);
                    await loginName.press('Enter');
                    await checkFieldFocus(loginName);
                    assert.equal(await loginName.getAttribute('aria-invalid'), 'true');
                    assert.ok(await page.locator('#' + await loginName.getAttribute('aria-describedby')).isVisible());
                    await loginName.fill(username);
                    await loginPassword.fill(password);
                    await Promise.all([
                        page.waitForURL('**/dashboard'),
                        page.getByRole('button', { name: 'Masuk', exact: true }).click(),
                    ]);

                    await visit('/dashboard');
                    await page.locator('[data-dashboard-content]').waitFor();
                    assert.equal(await page.locator('.dashboard-kpis .kpi').count(), 6);
                    assert.equal(await page.locator('#desktop-sidebar .module-link[href]').count(), 12);
                    for (const route of modules) await visit(route);

                    await visit('/pelanggan');
                    await checkFieldFocus(page.locator('#customer-search'));
                    await checkFieldFocus(page.locator('#customer-status'));
                    await visit('/pengeluaran');
                    await page.getByRole('button', { name: 'Tambah Pengeluaran', exact: true }).click();
                    await page.locator('#expense-form').waitFor();
                    await page.keyboard.press('Tab');
                    for (const field of ['nama_pengeluaran', 'tanggal', 'jumlah', 'metode', 'keterangan']) {
                        await checkFieldFocus(page.locator('#expense-field-' + field));
                    }
                    await page.keyboard.press('Escape');
                    await page.locator('#expense-dialog').waitFor({ state: 'hidden' });
                    assert.deepEqual(failures, []);
                    console.log(`[PASS] Login, Dashboard, 15 halaman modul dan fokus formulir ${width}×${height} ${theme}`);
                } finally {
                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

if (process.argv.includes('--standalone')) {
    const runner = fileURLToPath(new URL('./authentication.mjs', import.meta.url));
    const result = spawnSync(process.execPath, [runner, '--field-focus'], { stdio: 'inherit', windowsHide: true });
    if (result.error) throw result.error;
    process.exitCode = result.status ?? 1;
}

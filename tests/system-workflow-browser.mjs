import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { launchChrome } from './reminder-browser.mjs';

const evidence = new URL('../storage/ui-testing/phase13-1/', import.meta.url);
const modules = {
    '/dashboard': 'Dashboard', '/pelanggan': 'Data Pelanggan', '/kendaraan': 'Data Kendaraan',
    '/suku-cadang': 'Data Suku Cadang', '/jasa-servis': 'Data Jasa Servis', '/persediaan': 'Persediaan',
    '/pengelolaan-harga': 'Pengelolaan Harga', '/transaksi': 'Transaksi', '/riwayat-servis': 'Riwayat Servis',
    '/pengingat-servis': 'Pengingat Servis', '/pengeluaran': 'Pengeluaran', '/laporan': 'Laporan',
};

async function capture(page, name) {
    await page.screenshot({ path: fileURLToPath(new URL(name + '.png', evidence)) });
}

async function withPage(browser, { base, cookie }, viewport, theme, test) {
    const context = await browser.newContext({
        viewport, colorScheme: theme, isMobile: viewport.width === 390, hasTouch: viewport.width < 1024,
    });
    const [name, value] = cookie.split('=');
    try {
        await context.addCookies([{ name, value, url: base }]);
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', (error) => errors.push(error.message));
        const result = await test(page);
        assert.deepEqual(errors, [], 'Unhandled JavaScript error');
        return result;
    } finally {
        await context.close();
    }
}

async function noOverflow(page) {
    const size = await page.evaluate(() => ({
        viewport: document.documentElement.clientWidth, content: document.documentElement.scrollWidth,
    }));
    assert.ok(size.content <= size.viewport + 1, page.url() + ': ' + JSON.stringify(size));
}

export async function scanFreeRetail({ base, cookie, sku }) {
    const browser = await launchChrome();
    try {
        return await withPage(browser, { base, cookie }, { width: 390, height: 844 }, 'dark', async (page) => {
            assert.equal((await page.goto(base + '/transaksi/retail/baru')).status(), 200);
            await page.locator('[data-pos-save]:enabled').waitFor();
            const input = page.locator('#pos-barcode');
            await page.evaluate(() => document.fonts.ready);
            assert.ok(await input.evaluate((field) => {
                const style = getComputedStyle(field);
                const canvas = document.createElement('canvas').getContext('2d');
                canvas.font = style.font;
                const available = field.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                return canvas.measureText(field.placeholder).width <= available;
            }), 'Petunjuk barcode muat pada kolom POS');
            await input.focus();
            await page.keyboard.type(sku);
            await page.keyboard.press('Enter');
            await page.locator('[data-quantity]').waitFor();
            assert.equal(await page.locator('[data-quantity]').inputValue(), '1');
            await page.locator('#pos-discount-type').selectOption('persen');
            await page.locator('#pos-discount-value').fill('100');
            const total = page.locator('[data-summary-total]');
            await page.waitForFunction(() => document.querySelector('[data-summary-total]').textContent === 'Rp0');
            await noOverflow(page);
            await mkdir(evidence, { recursive: true });
            await capture(page, 'retail-barcode-390-dark');
            await total.scrollIntoViewIfNeeded();
            await capture(page, 'retail-rp0-390-dark');
            await Promise.all([page.waitForURL('**/transaksi/detail?id_transaksi=*'),
                page.getByRole('button', { name: 'Simpan Transaksi', exact: true }).click()]);
            return Number(new URL(page.url()).searchParams.get('id_transaksi'));
        });
    } finally {
        await browser.close();
    }
}

export async function systemNavigationTests({ base, cookie, receiptId }) {
    const browser = await launchChrome();
    try {
        for (const [width, height] of [[1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                await withPage(browser, { base, cookie }, { width, height }, theme, async (page) => {
                    assert.equal((await page.goto(base + '/dashboard')).status(), 200);
                    const desktop = width >= 1024;
                    const drawer = page.locator('#mobile-drawer');
                    const menu = page.locator('.bottom-navigation').getByRole('button', { name: 'Menu' });
                    const nav = desktop ? page.locator('#desktop-sidebar') : drawer;
                    for (const state of desktop ? ['expanded', 'collapsed'] : ['drawer']) {
                        if (state === 'collapsed') await page.locator('#sidebar-toggle').press('Enter');
                        else if (!desktop) {
                            await menu.press('Enter');
                            await drawer.getByRole('button', { name: 'Tutup menu' }).waitFor();
                            await capture(page, 'drawer-' + width + '-' + theme);
                            await page.keyboard.press('Escape');
                            await drawer.waitFor({ state: 'hidden' });
                            assert.ok(await menu.evaluate((node) => document.activeElement === node));
                        }
                        const names = await nav.locator('nav .module-link[href]').evaluateAll((links) => links.map((link) => link.getAttribute('href')));
                        assert.deepEqual(names, Object.keys(modules));
                        for (const [path, title] of Object.entries(modules)) {
                            if (!desktop) await menu.click();
                            const link = nav.locator('a[href="' + path + '"]');
                            if (new URL(page.url()).pathname !== path) {
                                const loaded = page.waitForNavigation();
                                await link.press('Enter');
                                assert.equal((await loaded).status(), 200);
                            } else if (!desktop) {
                                await page.keyboard.press('Escape');
                            }
                            assert.equal(new URL(page.url()).pathname, path);
                            assert.equal(await link.getAttribute('aria-current'), 'page');
                            await page.getByRole('heading', { level: 1, name: title, exact: true }).waitFor();
                            assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                            if (desktop) assert.equal(await page.locator('html').getAttribute('data-sidebar'), state);
                            else {
                                const activeQuick = page.locator('.bottom-navigation [aria-current="page"]');
                                assert.equal(await activeQuick.count(), 1);
                                const quickPaths = ['/dashboard', '/transaksi', '/pengingat-servis'];
                                if (quickPaths.includes(path)) assert.equal(await activeQuick.getAttribute('href'), path);
                                else assert.equal(await activeQuick.getAttribute('aria-controls'), 'mobile-drawer');
                            }
                            await noOverflow(page);
                            if (['/persediaan', '/transaksi', '/laporan'].includes(path)) {
                                await capture(page, path.slice(1) + '-' + width + '-' + theme + '-' + state);
                            }
                        }
                        if (!desktop) {
                            const quick = page.locator('.bottom-navigation');
                            for (const path of ['/dashboard', '/transaksi', '/transaksi/baru', '/pengingat-servis']) {
                                await quick.locator('a[href="' + path + '"]').click();
                                assert.equal(new URL(page.url()).pathname, path);
                                assert.equal(await quick.locator('a[href="' + path + '"]').getAttribute('aria-current'), 'page', path);
                                assert.equal(await quick.locator('[aria-current="page"]').count(), 1);
                                if (path === '/transaksi/baru') {
                                    assert.equal(await drawer.locator('a[href="/transaksi"]').getAttribute('aria-current'), 'page');
                                    if (width === 390) await capture(page, 'transaksi-baru-390-' + theme);
                                }
                                await noOverflow(page);
                            }
                        }
                        console.log('[PASS] SYS-NAV: ' + browser.version() + ', ' + width + '×' + height + ' ' + theme + ' ' + state + ', 12 menu');
                    }
                    await page.goto(base + '/pelanggan');
                    const open = page.getByRole('button', { name: 'Tambah Pelanggan' });
                    await open.press('Enter');
                    const form = page.getByRole('dialog', { name: 'Tambah Pelanggan' });
                    await form.getByRole('button', { name: 'Simpan', exact: true }).waitFor();
                    const box = await form.boundingBox();
                    assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= width + 1 && box.y + box.height <= height + 1);
                    await page.keyboard.press('Escape');
                    await form.waitFor({ state: 'hidden' });
                    assert.ok(await open.evaluate((node) => document.activeElement === node));
                    assert.equal((await page.goto(base + '/transaksi/nota?id_transaksi=' + receiptId)).status(), 200);
                    await page.locator('.thermal-receipt').waitFor();
                    await noOverflow(page);
                    if (width === 390) await capture(page, 'nota-servis-' + width + '-' + theme);
                });
            }
        }
    } finally {
        await browser.close();
    }
}

import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { setTimeout as delay } from 'node:timers/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const listPath = '/transaksi';
const posPath = '/transaksi/servis/baru';
const api = '/api/transaksi';
const detailPath = (id) => '/transaksi/detail?id_transaksi=' + id;
const editPath = (id) => '/transaksi/servis/edit?id_transaksi=' + id;
const size = [[1440, 1024], [1366, 768], [768, 1024], [390, 844]];
const retail = process.argv.includes('--retail-pos');
const payment = process.argv.includes('--payment-ui');
const cancellation = process.argv.includes('--cancellation-ui');
const scheduling = process.argv.includes('--service-scheduling');
const evidence = new URL(scheduling ? '../storage/ui-testing/phase09-2/' : cancellation ? '../storage/ui-testing/phase08-3/' : payment ? '../storage/ui-testing/phase08-2/'
    : '../storage/ui-testing/phase08-1/' + (retail ? 'retail/' : 'servis/'), import.meta.url);

export async function servicePosTests({ base, php, root, tag, username, password }) {
    const fixture = (operation, ...args) => {
        const result = spawnSync(php, ['tests/transaction-fixture.php', operation, tag, ...args.map(String)], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    };
    const baseline = fixture('pos-counts');
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    console.log('Chrome ' + browser.version());
    await mkdir(evidence, { recursive: true });
    try {
        const data = fixture('setup');
        const canceled = fixture('pos-list');
        const prefix = 'TRX-' + tag + '-';
        const plate = 'D' + tag.slice(0, 12) + 'A';
        const identity = { jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle };
        const labor = { tipe: 'jasa', id_jasa: data.labor, qty: 1, harga_dilihat: '50000.00' };
        const oil = { tipe: 'sparepart', id_sparepart: data.oil, qty: 2, harga_dilihat: '80000.00' };
        const open = (page, url) => page.goto(base + url);
        const screenshot = async (page, name) => {
            await page.evaluate(() => document.fonts.ready);
            await page.screenshot({ path: fileURLToPath(new URL(name + '.png', evidence)), animations: 'disabled' });
        };
        const login = async (page) => {
            await open(page, '/login');
            await page.locator('#username').fill(username);
            await page.locator('#password').fill(password);
            await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
        };
        async function withPage(viewport, theme, review) {
            const context = await browser.newContext({ viewport, colorScheme: theme, isMobile: viewport.width === 390, hasTouch: viewport.width < 1024 });
            const page = await context.newPage();
            const errors = [];
            page.on('pageerror', (error) => errors.push(error.stack));
            page.on('response', (response) => {
                if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) errors.push(response.url());
            });
            page.on('dialog', (dialog) => dialog.accept());
            page.setDefaultTimeout(9000);
            try {
                await login(page);
                await review(page, context);
                assert.deepEqual(errors, []);
            } catch (error) {
                await screenshot(page, 'gagal-' + viewport.width + '-' + theme);
                if (errors.length) console.error(errors.join('\n'));
                throw error;
            } finally {
                await context.close();
            }
        }
        const send = (page, url, body, key, method = body === undefined ? 'GET' : 'POST') => page.evaluate(async (args) => {
            const headers = { Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content };
            if (args.body !== undefined) headers['Content-Type'] = 'application/json';
            if (args.key) headers['Idempotency-Key'] = args.key;
            const response = await fetch(args.url, { method: args.method, headers, body: JSON.stringify(args.body) });
            return { status: response.status, data: await response.json() };
        }, { url, body, key, method });
        const read = async (page, id) => {
            const response = await page.request.get(base + api + '/rekaman?id_transaksi=' + id, { headers: { Accept: 'application/json' } });
            assert.equal(response.status(), 200);
            return await response.json();
        };
        const create = async (page, fields) => {
            const issued = await send(page, api + '/kunci', { operasi: 'transaksi.buat' });
            assert.equal(issued.status, 201);
            const result = await send(page, api, fields, issued.data.kunci);
            assert.equal(result.status, 201, JSON.stringify(result.data));
            return result.data;
        };
        const summary = async (page, field, amount) => {
            const output = page.locator('[data-summary-' + field + ']');
            await output.getByText(amount, { exact: true }).waitFor();
        };
        const selector = (page, id) => page.locator('#' + id);
        async function choose(page, id, value, keyboard = false) {
            const input = selector(page, id);
            await input.fill(value);
            const option = page.locator('#' + id + '-options').getByRole('option').filter({ hasText: value }).first();
            await option.waitFor();
            if (keyboard) {
                await input.press('ArrowDown');
                await input.press('Enter');
            } else await option.click();
        }
        async function selectIdentity(page) {
            await choose(page, 'pos-customer', prefix + 'Pelanggan', true);
            await choose(page, 'pos-vehicle', plate, true);
        }
        async function addOil(page, quantity = 2) {
            await page.locator('#pos-item-type label').filter({ hasText: 'Suku Cadang' }).click();
            await choose(page, 'pos-item', prefix + 'OIL');
            await page.locator('[data-quantity]').last().fill(String(quantity));
        }
        async function addLabor(page, name = 'Ganti Oli') {
            await page.locator('#pos-item-type label').filter({ hasText: 'Jasa' }).click();
            await choose(page, 'pos-item', prefix + name, true);
        }
        const noOverflow = (page, width) => page.evaluate(() => ({
            viewport: document.documentElement.clientWidth, scroll: document.documentElement.scrollWidth,
        })).then((measure) => assert.deepEqual(measure, { viewport: width, scroll: width }));
        const nextDetail = (page) => page.waitForURL('**/transaksi/detail?id_transaksi=*');
        const currentId = (page) => Number(new URL(page.url()).searchParams.get('id_transaksi'));
        const savePos = (page) => page.getByRole('button', { name: 'Simpan Transaksi', exact: true });
        if (scheduling) {
            const { serviceScheduleBrowserTests } = await import('./service-scheduling-browser.mjs');
            await serviceScheduleBrowserTests({ size, identity, labor, data, withPage, open, read, send, create, noOverflow, screenshot });
            return;
        }
        if (cancellation) {
            const { cancellationUiTests } = await import('./cancellation-ui-browser.mjs');
            await cancellationUiTests({ size, data, fixture, withPage, open, read, send, create, noOverflow, screenshot });
            return;
        }
        if (payment) {
            const { paymentUiTests } = await import('./payment-ui-browser.mjs');
            await paymentUiTests({ size, data, canceled, fixture, withPage, login, open, read, send, create, noOverflow, screenshot });
            return;
        }
        if (retail) {
            const { retailPosTests } = await import('./retail-pos-browser.mjs');
            await retailPosTests({ size, data, fixture, prefix, withPage, login, open, read, choose, summary, noOverflow,
                nextDetail, currentId, savePos, screenshot });
            return;
        }
        let sample;

        for (const [width, height] of size) {
            for (const theme of ['light', 'dark']) {
                await withPage({ width, height }, theme, async (page) => {
                    if (!sample) sample = await create(page, { ...identity, items: [oil, labor] });
                    const nav = width >= 1024 ? page.locator('#desktop-sidebar') : page.locator('.bottom-navigation');
                    await Promise.all([page.waitForURL('**/transaksi'), nav.getByRole('link', { name: 'Transaksi', exact: true }).click()]);
                    const results = page.locator('[data-list-content]');
                    const records = results.locator('[data-record]:visible');
                    await results.getByText('1–10 dari 13 transaksi').waitFor();
                    assert.equal(await records.count(), 10);
                    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    assert.equal(await page.locator('[data-list-summary] .kpi').count(), 4);
                    const filters = page.locator('#transaction-filters .filter-bar');
                    assert.equal(await filters.evaluate((node) => getComputedStyle(node).gridTemplateColumns.split(' ').length),
                        width > 1100 ? 6 : width > 600 ? 3 : 2);
                    const fields = filters.locator('input, select');
                    assert.deepEqual(await fields.evaluateAll((nodes) => nodes.map((node) => {
                        const { fontSize, minHeight, color } = getComputedStyle(node);
                        return [fontSize, minHeight, color];
                    })), Array(6).fill(['12px', '40px', theme === 'light' ? 'rgb(82, 82, 91)' : 'rgb(182, 182, 191)']));
                    const measureFilters = () => filters.evaluate(async (bar) => {
                        await document.fonts.ready;
                        const bounds = (node) => node.getBoundingClientRect();
                        const labels = [...bar.querySelectorAll('label')];
                        const controls = [...bar.querySelectorAll('input, select')];
                        const reset = bounds(bar.parentElement.querySelector('[data-list-reset]'));
                        const form = bounds(bar.parentElement);
                        const row = [...controls.map(bounds), reset];
                        const canvas = document.createElement('canvas').getContext('2d');
                        return {
                            labelTops: labels.map((node) => bounds(node).top),
                            labelLineCounts: labels.map((node) => Math.round(bounds(node).height / parseFloat(getComputedStyle(node).lineHeight))),
                            row: row.map(({ left, right, top, height }) => ({ left, right, top, height })),
                            formLeft: form.left,
                            formRight: form.right,
                            clipped: controls.flatMap((node, index) => {
                                const label = labels[index];
                                const style = getComputedStyle(node);
                                const labelStyle = getComputedStyle(label);
                                canvas.font = `${labelStyle.fontWeight} ${labelStyle.fontSize} ${labelStyle.fontFamily}`;
                                if (canvas.measureText(label.textContent.trim()).width > bounds(label).width) return [label.textContent];
                                canvas.font = `${style.fontWeight} ${style.fontSize} ${style.fontFamily}`;
                                const values = node.options ? [...node.options].map((option) => option.text) :
                                    node.type === 'date' ? ['dd/mm/yyyy', '12/12/2026'] : [node.placeholder];
                                const available = bounds(node).width - parseFloat(style.borderLeftWidth) - parseFloat(style.borderRightWidth)
                                    - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
                                const indicator = node.options || node.type === 'date' ? 16 : 0;
                                return values.filter((value) => canvas.measureText(value).width + indicator > available)
                                    .map((value) => `${node.id} (${value}, ${available}px available)`);
                            }),
                        };
                    });
                    const assertOneDesktopRow = ({ labelTops, labelLineCounts, row, formLeft, formRight }) => {
                        assert.equal(row.length, 7, 'Enam kontrol dan Reset Filter harus terlihat');
                        assert.equal(new Set(labelTops).size, 1, 'Label harus mulai pada posisi vertikal yang sama');
                        assert.deepEqual(labelLineCounts, Array(6).fill(1), 'Setiap label harus satu baris');
                        const controls = row.slice(0, -1);
                        const reset = row.at(-1);
                        assert.ok(controls.every(({ top, height }) => top === controls[0].top && height === 40));
                        assert.equal(reset.top + reset.height / 2, controls[0].top + 20);
                        assert.ok(row.every(({ left, right }, index) => left >= (row[index - 1]?.right ?? formLeft)
                            && right > left && right <= formRight), 'Ketujuh elemen harus berurutan dan muat dalam satu baris');
                    };
                    const measurements = await measureFilters();
                    assert.deepEqual(measurements.clipped, []);
                    if (width > 1100) assertOneDesktopRow(measurements);
                    await noOverflow(page, width);
                    if (width >= 1024) {
                        assert.deepEqual(await records.evaluateAll((rows) => rows.map((row) => Math.round(row.getBoundingClientRect().height))),
                            Array(10).fill(44));
                        assert.equal(await page.locator('.transaction-list .table-wrap').evaluate((node) => node.scrollWidth - node.clientWidth), 0);
                    }
                    await screenshot(page, 'daftar-' + width + '-' + theme);
                    if (width > 1100) {
                        const sidebarToggle = page.locator('#sidebar-toggle');
                        await sidebarToggle.click();
                        assert.equal(await page.locator('html').getAttribute('data-sidebar'), 'collapsed');
                        const collapsed = await measureFilters();
                        assert.deepEqual(collapsed.clipped, []);
                        assertOneDesktopRow(collapsed);
                        await noOverflow(page, width);
                        await screenshot(page, 'daftar-' + width + '-' + theme + '-sidebar-ringkas');
                        await sidebarToggle.click();
                    }
                    const trigger = records.first().locator('[data-dropdown] summary');
                    await trigger.click();
                    const menu = records.first().locator('.dropdown-panel');
                    await menu.getByRole('link', { name: 'Detail', exact: true }).waitFor();
                    const box = await menu.boundingBox();
                    assert.ok(box.x >= 0 && box.x + box.width <= width && box.y + box.height <= height);
                    await page.keyboard.press('Escape');
                    assert.equal(await trigger.evaluate((node) => node === document.activeElement), true);
                    const q = page.getByRole('searchbox');
                    if (width === 1440 && theme === 'light') {
                        await page.route('**/transaksi/cari', async (route) => {
                            await delay(400);
                            await route.continue();
                        }, { times: 1 });
                        await q.fill('POS-' + tag.slice(0, 12));
                        const spinner = page.locator('#transaction-filters .live-filter-spinner');
                        await spinner.waitFor();
                        assert.equal(await results.getAttribute('aria-busy'), 'true');
                        await results.getByText('1–10 dari 12 transaksi').waitFor();
                        await spinner.waitFor({ state: 'hidden' });
                        await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
                        await results.getByText('11–12 dari 12 transaksi').waitFor();
                        await page.locator('#transaction-status').selectOption('batal');
                        await results.getByText('1–1 dari 1 transaksi').waitFor();
                        await page.locator('#transaction-payment').selectOption('belum_bayar');
                        await results.getByText('Transaksi tidak ditemukan').waitFor();
                        await page.locator('#transaction-payment').selectOption('lunas');
                        await page.locator('#transaction-kind').selectOption('servis');
                        await results.getByText('Transaksi tidak ditemukan').waitFor();
                        await page.locator('#transaction-kind').selectOption('retail');
                        await page.locator('#transaction-from').fill('2026-12-02');
                        await results.getByText('Transaksi tidak ditemukan').waitFor();
                        await page.locator('#transaction-from').fill('2026-12-01');
                        await page.locator('#transaction-until').fill('2026-12-01');
                        await results.getByText('1–1 dari 1 transaksi').waitFor();
                        await page.getByRole('link', { name: 'Reset Filter' }).click();
                        await results.getByText('1–10 dari 13 transaksi').waitFor();
                        for (const value of [sample.hasil.no_nota, prefix + 'Pelanggan', plate]) {
                            await q.fill(value);
                            await results.getByText('1–1 dari 1 transaksi').waitFor();
                            assert.match(await records.first().textContent(), new RegExp(sample.hasil.no_nota));
                        }
                        await open(page, detailPath(canceled));
                        await page.locator('[data-transaction-detail]').getByText('Batal', { exact: true }).waitFor();
                        assert.equal(await page.getByRole('link', { name: 'Edit Transaksi' }).count(), 0);
                        await open(page, listPath);
                    }
                    const createLink = width >= 1024 ? page.getByRole('link', { name: 'Transaksi Baru', exact: true }).filter({ visible: true })
                        : nav.getByRole('link', { name: 'Transaksi Baru', exact: true });
                    await Promise.all([page.waitForURL('**/transaksi/baru'), createLink.click()]);
                    await Promise.all([page.waitForURL('**' + posPath), page.getByRole('link', { name: 'Transaksi Servis' }).click()]);
                    assert.equal(new URL(page.url()).pathname, posPath);
                    assert.equal(await selector(page, 'pos-vehicle').isDisabled(), true);
                    await selectIdentity(page);
                    const segments = page.getByRole('group', { name: 'Jenis item' });
                    const laborOption = segments.getByRole('radio', { name: 'Jasa' });
                    const part = segments.getByRole('radio', { name: 'Suku Cadang' });
                    const search = selector(page, 'pos-item');
                    assert.ok(await laborOption.isChecked());
                    assert.equal(await search.getAttribute('placeholder'), 'Cari nama jasa');
                    await search.fill(prefix + 'Ganti Oli');
                    await page.locator('#pos-item-options').getByRole('option').first().waitFor();
                    await laborOption.focus();
                    await laborOption.press('ArrowRight');
                    assert.ok(await part.isChecked());
                    assert.equal(await search.inputValue(), '');
                    assert.equal(await page.locator('#pos-item-options').getByRole('option').count(), 0);
                    assert.equal(await search.getAttribute('placeholder'), 'Cari kode atau nama suku cadang');
                    await page.waitForFunction(() => getComputedStyle(document.querySelector('#pos-item-type input:checked + span')).backgroundColor === 'rgb(194, 65, 12)');
                    const [left, right] = await segments.locator('label').evaluateAll((labels) => labels.map((label) => label.getBoundingClientRect().toJSON()));
                    assert.equal(left.top, right.top);
                    assert.ok(Math.abs(left.width - right.width) < 1);
                    assert.equal(left.height, width <= 600 ? 42 : 40);
                    assert.equal(await part.evaluate((input) => getComputedStyle(input.nextElementSibling).outlineStyle), 'solid');
                    await addOil(page);
                    await addLabor(page);
                    await summary(page, 'subtotal', 'Rp210.000');
                    await page.locator('#pos-discount-type').selectOption('persen');
                    await page.locator('#pos-discount-value').fill('10');
                    await summary(page, 'total', 'Rp189.000');
                    await noOverflow(page, width);
                    assert.equal(await page.locator('.transaction-summary-column').evaluate((node) => getComputedStyle(node).position),
                        width >= 1024 ? 'sticky' : 'static');
                    if (width < 1024) {
                        await savePos(page).evaluate((node) => node.scrollIntoView({ block: 'center' }));
                        assert.ok(await savePos(page).evaluate((node) => node.getBoundingClientRect().bottom
                            <= document.querySelector('.bottom-navigation').getBoundingClientRect().top));
                    }
                    await screenshot(page, 'pos-' + width + '-' + theme);
                    await open(page, detailPath(sample.id_transaksi));
                    await page.locator('[data-transaction-detail]').getByText('Belum Bayar', { exact: true }).waitFor();
                    await noOverflow(page, width);
                    const checkCardHeaders = async () => {
                        for (const [id, labels] of [
                            ['transaction-info', ['Catat Pemakaian', 'Selesaikan Transaksi', 'Batalkan Transaksi']],
                            ['transaction-payment-summary', ['Catat Pembayaran']],
                        ]) {
                            const header = page.locator(`#${id}`).locator('..');
                            assert.deepEqual((await header.getByRole('button').allTextContents()).map((label) => label.trim()), labels);
                            const fits = await header.evaluate((element, desktop) => {
                                const bounds = element.getBoundingClientRect();
                                const title = element.querySelector('h2').getBoundingClientRect();
                                const buttons = [...element.querySelectorAll('button')].map((button) => button.getBoundingClientRect());
                                return buttons.every((button, index) => button.left >= bounds.left && button.right <= bounds.right
                                    && (!desktop || (Math.abs(button.top + button.height / 2 - title.top - title.height / 2) < 1
                                        && button.left >= (index === 0 ? title.right : buttons[index - 1].right))));
                            }, width >= 1366);
                            assert.ok(fits, `Header ${id} pada ${width} px`);
                        }
                        assert.ok(await page.getByRole('button', { name: 'Batalkan Transaksi', exact: true }).evaluate(
                            (button) => button.classList.contains('button--danger'),
                        ));
                    };
                    await checkCardHeaders();
                    await screenshot(page, 'detail-' + width + '-' + theme);
                    if (width >= 1366) {
                        await page.locator('#sidebar-toggle').click();
                        await checkCardHeaders();
                        await noOverflow(page, width);
                        await screenshot(page, 'detail-sidebar-ringkas-' + width + '-' + theme);
                        await page.locator('#sidebar-toggle').click();
                    }
                    for (const [label, id, name] of [
                        ['Catat Pemakaian', 'usage', 'pemakaian'], ['Selesaikan Transaksi', 'complete', 'selesai'],
                    ]) {
                        await page.getByRole('button', { name: label, exact: true }).click();
                        const dialog = page.locator('#transaction-' + id + '-dialog');
                        await dialog.waitFor();
                        await dialog.locator('[data-stock-loading]').waitFor({ state: 'hidden' });
                        await dialog.getByText('7', { exact: true }).waitFor();
                        const bounds = await dialog.boundingBox();
                        assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width && bounds.y + bounds.height <= height);
                        await screenshot(page, name + '-' + width + '-' + theme);
                        await page.keyboard.press('Escape');
                        await dialog.waitFor({ state: 'hidden' });
                    }
                    for (const [label, id] of [['Batalkan Transaksi', 'cancel'], ['Catat Pembayaran', 'payment']]) {
                        await page.getByRole('button', { name: label, exact: true }).click();
                        const dialog = page.locator('#transaction-' + id + '-dialog');
                        await dialog.waitFor();
                        await page.keyboard.press('Escape');
                        await dialog.waitFor({ state: 'hidden' });
                    }
                    assert.equal(fixture('stock', data.oil).stok, 7);
                });
                console.log('[PASS] Daftar, POS, selector keyboard, detail, modal, navigasi dan overflow ' + width + '×' + height + ' ' + theme);
            }
        }

        await withPage({ width: 1440, height: 1024 }, 'light', async (page, context) => {
            await open(page, posPath);
            await savePos(page).click();
            await page.locator('[data-cart-error]').getByText('Tambahkan minimal satu item.').waitFor();
            const customer = selector(page, 'pos-customer');
            await customer.fill(prefix + 'Nonaktif');
            await page.getByText('Pelanggan aktif tidak ditemukan.').waitFor();
            await choose(page, 'pos-customer', prefix + 'Pemilik Lain');
            await selector(page, 'pos-vehicle').focus();
            await page.getByText('Pelanggan ini belum memiliki kendaraan aktif.').waitFor();
            await selectIdentity(page);
            await choose(page, 'pos-customer', prefix + 'Pemilik Lain');
            assert.equal(await selector(page, 'pos-vehicle').inputValue(), '');
            await selectIdentity(page);
            await selector(page, 'pos-vehicle').fill(plate.slice(0, -1) + 'B');
            await page.getByText('Kendaraan aktif tidak ditemukan.').waitFor();
            await choose(page, 'pos-vehicle', plate);
            await selector(page, 'pos-item').fill(prefix + 'Nonaktif');
            await page.getByText('Item aktif tidak ditemukan.').waitFor();
            await addOil(page);
            await addLabor(page);
            await page.locator('[data-quantity]').first().fill('0');
            await page.getByText('Gunakan kuantitas berupa bilangan bulat positif.').waitFor();
            await page.locator('[data-quantity]').first().fill('2');
            await page.locator('[data-remove-line]').last().click();
            await summary(page, 'subtotal', 'Rp160.000');
            await addLabor(page);
            await page.locator('#pos-discount-type').selectOption('nominal');
            await page.locator('#pos-discount-value').fill('999.999');
            await page.getByText('Diskon setelah pembulatan dan nilai nominal harus berada dalam subtotal.').waitFor();
            await page.locator('#pos-discount-value').fill('10.000');
            await summary(page, 'total', 'Rp200.000');

            const before = fixture('pos-counts');
            let firstRequest;
            let savedId;
            let note;
            await page.route('**/api/transaksi', async (route) => {
                firstRequest = route.request();
                const result = await route.fetch();
                assert.equal(result.status(), 201);
                const receipt = await result.json();
                savedId = receipt.id_transaksi;
                note = receipt.hasil.no_nota;
                await route.abort('connectionreset');
            }, { times: 1 });
            await savePos(page).evaluate((button) => { button.click(); button.click(); });
            await page.getByText('Hasil operasi belum diketahui').waitFor();
            assert.equal(fixture('pos-counts').transaksi, before.transaksi + 1);
            assert.equal(fixture('pos-counts').pembayaran, before.pembayaran);
            assert.equal(fixture('stock', data.oil).stok, 7);
            assert.equal(await page.locator('[data-quantity]').count(), 2);
            const freshTab = await context.newPage();
            try {
                await open(freshTab, '/transaksi');
                await freshTab.getByRole('button', { name: 'Periksa Hasil' }).waitFor({ state: 'hidden' });
                await freshTab.getByRole('searchbox').fill(note);
                await freshTab.locator('[data-record]:visible').getByText(note, { exact: true }).waitFor();
            } finally {
                await freshTab.close();
            }
            await page.reload();
            await page.getByText('Hasil operasi belum diketahui').waitFor();
            assert.equal(await page.locator('[data-quantity]').count(), 2);
            const stored = await page.evaluate(() => Object.values(sessionStorage).find((value) => value.includes('transaksi/servis/baru')));
            for (const secret of ['620000000001', prefix, 'csrf', password]) assert.equal(stored.includes(secret), false);
            await page.getByRole('button', { name: 'Periksa Hasil' }).click();
            await nextDetail(page);
            assert.equal(currentId(page), savedId);
            assert.equal((await read(page, savedId)).transaksi.total, '200000.00');
            assert.ok((await firstRequest.allHeaders())['idempotency-key']);
            console.log('[PASS] Submit ganda, respons putus sesudah commit, tab baru hanya dapat mencari nota, reload dan Periksa Hasil di tab awal');

            await open(page, editPath(savedId));
            assert.ok(await page.getByRole('radio', { name: 'Jasa' }).isChecked());
            assert.equal(await page.locator('[data-cart] [data-quantity]').count(), 2);
            await page.locator('#pos-discount-type').selectOption('persen');
            await page.locator('#pos-discount-value').fill('10');
            await summary(page, 'total', 'Rp189.000');
            await Promise.all([nextDetail(page), savePos(page).click()]);
            const historical = await read(page, savedId);
            assert.equal(historical.transaksi.total, '189000.00');
            assert.equal(fixture('pos-plate', data.vehicle, 'BM 2000 ZZ'), 1);
            await open(page, detailPath(savedId));
            await page.getByText(plate.toUpperCase(), { exact: true }).waitFor();
            await open(page, editPath(savedId));
            await addOil(page, 1);
            assert.equal(fixture('pos-price', data.oil, '90000.00'), 1);
            const rejectedKeys = [];
            page.on('request', (req) => {
                if (req.method() === 'PATCH' && new URL(req.url()).pathname === api + '/rekaman') {
                    rejectedKeys.push(req.headers()['idempotency-key']);
                }
            });
            await savePos(page).click();
            const conflict = page.getByRole('dialog', { name: 'Harga Item Berubah' });
            await conflict.getByText(/Harga dilihat Rp80.000 · Harga terbaru Rp90.000/).waitFor();
            await screenshot(page, 'konflik-harga-1440-light');
            assert.equal(fixture('pos-counts').transaksi_detail, before.transaksi_detail + 2);
            await conflict.getByRole('button', { name: 'Gunakan Harga Terbaru' }).click();
            await summary(page, 'total', 'Rp270.000');
            await Promise.all([nextDetail(page), savePos(page).click()]);
            assert.equal(new Set(rejectedKeys).size, 2);
            const edited = await read(page, savedId);
            assert.deepEqual(edited.items.map((line) => line.harga), ['80000.00', '50000.00', '90000.00']);
            assert.deepEqual(edited.items.slice(0, 2).map((line) => line.id_detail), historical.items.map((line) => line.id_detail));
            await open(page, editPath(savedId));
            const peerKey = (await send(page, api + '/kunci', { operasi: 'transaksi.ubah' })).data.kunci;
            const changed = await send(page, api + '/rekaman', {
                id_transaksi: savedId, versi: edited.versi, items: edited.items.map(({ id_detail, qty }) => ({ id_detail, qty })),
                tipe_diskon: 'nominal', nilai_diskon: '1000',
            }, peerKey, 'PATCH');
            assert.equal(changed.status, 200);
            await savePos(page).click();
            await page.getByText('Lihat detail terbaru di tab baru').waitFor();
            assert.equal(await page.locator('[data-quantity]').count(), 3);
            console.log('[PASS] Validasi selector, keranjang, Rp200.000 dan Rp189.000, konflik harga eksplisit, snapshot lama dan konflik versi');

            await open(page, detailPath(savedId));
            await page.getByRole('button', { name: 'Catat Pemakaian' }).click();
            let dialog = page.locator('#transaction-usage-dialog');
            await dialog.locator('[data-stock-loading]').waitFor({ state: 'hidden' });
            await dialog.locator('[data-detail-id]').first().fill('3');
            await dialog.getByRole('button', { name: 'Simpan Pemakaian' }).click();
            await dialog.getByText('Isi bilangan bulat positif hingga batas sisa rencana.').waitFor();
            await dialog.locator('[data-detail-id]').first().fill('2');
            await dialog.getByRole('checkbox').check();
            await Promise.all([page.waitForResponse((response) => response.url() === base + detailPath(savedId)
                && response.request().isNavigationRequest()), dialog.getByRole('button', { name: 'Simpan Pemakaian' }).click()]);
            assert.deepEqual(fixture('stock', data.oil), { stok: 5, nilai: '300000.00', keluar: 1 });
            await page.getByText('Rp100.000', { exact: true }).waitFor();
            assert.equal(await page.getByRole('link', { name: 'Edit Transaksi' }).count(), 0);
            const direct = await open(page, editPath(savedId));
            assert.equal(direct.status(), 409);
            await page.getByText(/Edit terkunci/).waitFor();
            await open(page, detailPath(savedId));
            await page.getByRole('button', { name: 'Selesaikan Transaksi' }).click();
            dialog = page.locator('#transaction-complete-dialog');
            await dialog.locator('[data-stock-loading]').waitFor({ state: 'hidden' });
            await dialog.getByRole('checkbox').check();
            await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
            await dialog.getByText(/Jumlah aktual harus sama/).waitFor();
            await dialog.locator('[data-detail-id]').fill('1');
            await page.route('**/api/transaksi/selesai', async (route) => {
                const result = await route.fetch();
                assert.equal(result.status(), 200);
                await route.abort('connectionreset');
            }, { times: 1 });
            await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
            await page.getByText('Hasil operasi belum diketahui').waitFor();
            await page.getByRole('button', { name: 'Coba Lagi dengan Kunci Sama' }).click();
            await page.getByText('Selesai', { exact: true }).waitFor();
            const finished = await read(page, savedId);
            assert.equal(finished.transaksi.status_transaksi, 'selesai');
            assert.equal(finished.transaksi.status_pembayaran, 'belum_bayar');
            assert.equal(finished.items.filter((line) => line.tipe === 'sparepart').map((line) => line.total_hpp).join(), '100000.00,60000.00');
            assert.equal(finished.pembayaran.length, 0);
            assert.equal(fixture('pos-counts').jadwal_servis, baseline.jadwal_servis);
            assert.deepEqual(fixture('stock', data.oil), { stok: 4, nilai: '240000.00', keluar: 2 });
            console.log('[PASS] FIFO 7→5→4, HPP Rp100.000→Rp160.000, Rp240.000 tersisa, lock, konfirmasi eksplisit dan replay completion');

            await open(page, posPath);
            await choose(page, 'pos-customer', prefix + 'Pelanggan');
            await choose(page, 'pos-vehicle', 'BM 2000 ZZ');
            await addLabor(page, 'Gratis');
            await summary(page, 'total', 'Rp0');
            let timedOut;
            await page.route('**/api/transaksi', async (route) => {
                timedOut = { key: route.request().headers()['idempotency-key'], body: route.request().postData() };
                await route.abort('timedout');
            }, { times: 1 });
            await savePos(page).click();
            await page.getByText('Hasil operasi belum diketahui').waitFor();
            await page.getByRole('button', { name: 'Periksa Hasil' }).click();
            await page.getByText(/Server belum mencatat hasil/).waitFor();
            await context.clearCookies();
            await login(page);
            await open(page, posPath);
            await page.getByText('Hasil operasi belum diketahui').waitFor();
            await page.route('**/api/transaksi', async (route) => {
                assert.equal(route.request().headers()['idempotency-key'], timedOut.key);
                assert.equal(route.request().postData(), timedOut.body);
                await route.continue();
            }, { times: 1 });
            await Promise.all([nextDetail(page), page.getByRole('button', { name: 'Coba Lagi dengan Kunci Sama' }).click()]);
            const zeroId = currentId(page);
            await page.getByText('Total Rp0. Status Lunas otomatis.').waitFor();
            await page.getByRole('button', { name: 'Selesaikan Transaksi' }).click();
            dialog = page.locator('#transaction-complete-dialog');
            await dialog.getByRole('checkbox').check();
            await Promise.all([page.waitForResponse((response) => response.url() === base + detailPath(zeroId)
                && response.request().isNavigationRequest()), dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click()]);
            const zero = await read(page, zeroId);
            assert.equal(zero.transaksi.status_pembayaran, 'lunas');
            assert.equal(zero.transaksi.status_transaksi, 'selesai');
            assert.equal(zero.pembayaran.length, 0);
            assert.equal(await page.getByRole('link', { name: 'Edit Transaksi' }).count(), 0);
            console.log('[PASS] Timeout sebelum commit, pemeriksaan pending, login ulang, replay dengan payload identik dan completion jasa Rp0');

            await open(page, posPath);
            await choose(page, 'pos-customer', prefix + 'Pelanggan');
            await choose(page, 'pos-vehicle', 'BM 2000 ZZ');
            await addOil(page, 5);
            await page.locator('#pos-discount-type').selectOption('persen');
            await page.locator('#pos-discount-value').fill('100');
            await summary(page, 'total', 'Rp0');
            await Promise.all([nextDetail(page), savePos(page).click()]);
            const shortageId = currentId(page);
            const shortage = await read(page, shortageId);
            assert.equal(shortage.items.length, 1);
            assert.equal(shortage.transaksi.status_pembayaran, 'lunas');
            await page.getByRole('button', { name: 'Catat Pemakaian' }).click();
            dialog = page.locator('#transaction-usage-dialog');
            await dialog.locator('[data-stock-loading]').waitFor({ state: 'hidden' });
            await dialog.locator('[data-detail-id]').fill('5');
            await dialog.getByRole('checkbox').check();
            await page.route('**/api/transaksi/pemakaian', (route) => route.abort('timedout'), { times: 1 });
            await dialog.getByRole('button', { name: 'Simpan Pemakaian' }).click();
            await page.getByRole('button', { name: 'Coba Lagi dengan Kunci Sama' }).waitFor();
            await dialog.waitFor({ state: 'hidden' });
            await page.reload();
            await page.getByRole('button', { name: 'Periksa Hasil' }).click();
            await page.getByText(/Server belum mencatat hasil/).waitFor();
            await page.getByRole('button', { name: 'Coba Lagi dengan Kunci Sama' }).click();
            await dialog.getByText(/Jumlah keluar melebihi stok tersedia/).waitFor();
            assert.equal(await dialog.locator('[data-detail-id]').inputValue(), '5');
            assert.equal(await dialog.getByRole('checkbox').isChecked(), false);
            assert.equal(fixture('stock', data.oil).stok, 4);
            await dialog.getByRole('button', { name: 'Tutup dialog' }).click();
            fixture('pay', sample.id_transaksi, '1.00');
            await open(page, detailPath(sample.id_transaksi));
            await page.getByText(/Edit terkunci karena sudah ada catatan pembayaran/).waitFor();
            const beta = await open(page, editPath(sample.id_transaksi));
            assert.equal(beta.status(), 409);
            console.log('[PASS] Setelah timeout dan reload, konflik stok membuka kembali dialog dengan jumlah semula; stok utuh dan pembayaran mengunci edit');
        });
    } finally {
        await browser.close();
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}

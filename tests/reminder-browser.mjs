import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const route = '/pengingat-servis';
const api = '/api' + route;
const dimensions = [[1440, 1024], [1366, 768], [768, 1024], [390, 844]];
const order = ['old', ...Array.from({ length: 10 }, (_, index) => 'page' + (index + 1)), 'overdue', 'today', 'h1', 'h7'];
const screenshotDirectory = new URL('../storage/ui-testing/reminders/', import.meta.url);

async function chooseAction(row, name, keyboard = false) {
    const dropdown = row.locator('[data-dropdown]');
    const trigger = dropdown.locator('summary');
    const item = dropdown.getByRole('button', { name, exact: true });
    if (keyboard) {
        await trigger.press('Enter');
        await trigger.press('Home');
        if (name === 'Lihat Detail') await trigger.page().keyboard.press('ArrowDown');
        assert.equal(await item.evaluate((element) => element === document.activeElement), true);
        await item.press('Enter');
    } else {
        await trigger.click();
        await item.click();
    }
    await dropdown.locator('.dropdown-panel').waitFor({ state: 'hidden' });
}

async function verifyActionDropdown(page, rows) {
    const viewport = page.viewportSize();
    for (const [row, opensUp] of [[rows[0], false], [rows.at(-1), true]]) {
        const trigger = row.locator('summary');
        assert.equal(await trigger.locator('use').getAttribute('href'), '/assets/icons/lucide.svg#ellipsis');
        assert.equal(await trigger.locator('svg').getAttribute('width'), '19');
        await trigger.evaluate((element, up) => {
            const nav = document.querySelector('.bottom-navigation').getBoundingClientRect();
            const bottom = nav.height ? nav.top : innerHeight;
            const target = up ? bottom - 64 : 180;
            window.scrollBy(0, element.getBoundingClientRect().top - target);
        }, opensUp);
        const measure = () => page.evaluate(() => [
            document.scrollingElement.scrollHeight, document.scrollingElement.scrollWidth,
            document.querySelector('.reminder-list .table-wrap').scrollWidth,
        ]);
        const before = await measure();
        await trigger.click();
        const panel = row.locator('.dropdown-panel:popover-open');
        await panel.waitFor();
        assert.deepEqual(await panel.getByRole('button').allTextContents().then((labels) => labels.map((label) => label.trim())),
            ['Preview WhatsApp', 'Lihat Detail', 'Riwayat Pengingat']);
        assert.deepEqual(await measure(), before);
        const anchor = await trigger.boundingBox();
        const bounds = await panel.boundingBox();
        assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= viewport.width);
        assert.ok(bounds.y >= 0 && bounds.y + bounds.height <= viewport.height);
        assert.equal(bounds.y + bounds.height <= anchor.y, opensUp);
        assert.equal(await panel.evaluate((element) => {
            const { x, y, width, height } = element.getBoundingClientRect();
            return element.contains(document.elementFromPoint(x + width / 2, y + height / 2));
        }), true);
        if (opensUp) await page.keyboard.press('Escape');
        else await page.locator('.topbar').click({ position: { x: 85, y: 50 } });
        await panel.waitFor({ state: 'hidden' });
        if (opensUp) assert.equal(await trigger.evaluate((element) => element === document.activeElement), true);
    }
    await page.evaluate(() => window.scrollTo(0, 0));
}

export async function launchChrome() {
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    return chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
}

async function withReminderPage(browser, base, cookie, width, height, theme, run) {
    const [name, value] = cookie.split('=');
    const context = await browser.newContext({
        viewport: { width, height }, colorScheme: theme, isMobile: width === 390, hasTouch: width < 1024,
    });
    const errors = [];
    try {
        await context.addCookies([{ name, value, url: base }]);
        const page = await context.newPage();
        page.on('pageerror', (error) => errors.push(error.message));
        const outbound = [];
        await context.route('https://wa.me/**', async (request) => {
            outbound.push(request.request().url());
            await request.fulfill({ contentType: 'text/plain', body: 'Dummy WhatsApp' });
        });
        const result = await run(page, outbound);
        assert.deepEqual(errors, []);
        return result;
    } finally {
        await context.close();
    }
}

export async function confirmLifecycleReminder({ base, cookie, id, recipient, message, note, evidence }) {
    const browser = await launchChrome();
    try {
        return await withReminderPage(browser, base, cookie, 1366, 768, 'light', async (page, outbound) => {
            const internalActions = [];
            page.on('request', (request) => {
                const url = new URL(request.url());
                if (url.origin === base && url.pathname.startsWith(api + '/') && request.method() === 'POST') {
                    internalActions.push(url);
                }
            });
            await page.goto(base + route);
            const row = page.locator(`.data-table [data-schedule-id="${id}"]`);
            const action = row.getByLabel('Aksi pengingat', { exact: true });
            await action.waitFor();
            assert.equal(outbound.length, 0);
            await chooseAction(row, 'Preview WhatsApp');
            const preview = page.getByRole('dialog', { name: 'Preview WhatsApp' });
            const open = preview.getByRole('button', { name: 'Buka WhatsApp' });
            await open.waitFor();
            assert.equal(await preview.locator('[data-field="phone"]').innerText(), recipient);
            assert.equal(await preview.locator('[data-field="message"]').innerText(), message);
            if (evidence) {
                const directory = new URL('../storage/ui-testing/' + evidence + '/', import.meta.url);
                await mkdir(directory, { recursive: true });
                await page.screenshot({ path: fileURLToPath(new URL('simulasi-preview-whatsapp.png', directory)) });
            }
            assert.equal(outbound.length, 0);
            const popped = page.waitForEvent('popup');
            await open.click();
            const popup = await popped;
            await popup.waitForURL('https://wa.me/**');
            assert.equal(outbound.length, 1);
            const url = new URL(outbound[0]);
            assert.equal(url.origin, 'https://wa.me');
            assert.equal(url.pathname, '/' + recipient);
            assert.deepEqual([...url.searchParams], [['text', message]]);
            await popup.close();
            const dialog = page.getByRole('dialog', { name: 'Konfirmasi Pengiriman' });
            await dialog.getByRole('checkbox').check();
            const field = dialog.getByLabel('Keterangan (opsional)');
            await field.focus();
            await page.keyboard.insertText(note + '🚗');
            assert.equal(await field.inputValue(), note + '🚗');
            assert.equal(await field.evaluate((element) => element.checkValidity()), false);
            await field.fill(note);
            assert.equal(await field.evaluate((element) => element.checkValidity()), true);
            await dialog.getByRole('button', { name: 'Konfirmasi Pengiriman' }).click();
            const history = page.getByRole('dialog', { name: 'Riwayat Pengingat' });
            await history.getByText('Riwayat konfirmasi pengiriman telah disimpan.', { exact: true }).waitFor();
            assert.equal(await history.locator('[data-field="note"]').innerText(), note);
            assert.deepEqual(internalActions.map(({ pathname }) => pathname), ['preview', 'buka-whatsapp', 'konfirmasi'].map((path) => api + '/' + path));
            assert.ok(internalActions.every(({ search }) => search === ''));
            const confirmation = row.locator('[data-field="confirmation"]');
            await confirmation.getByText(/WIB/).waitFor();
            return confirmation.innerText();
        });
    } finally {
        await browser.close();
    }
}

export async function reminderBrowserTests({ base, client, login, php, root, tag }) {
    const agent = client(base);
    const guest = client(base);
    assert.equal((await guest.request(route)).headers.get('location'), '/login');
    assert.equal((await guest.request(route, { headers: { Accept: 'application/json' } })).status, 401);
    assert.equal((await login(agent)).status, 303);
    const head = await agent.request(route, { method: 'HEAD' });
    assert.equal(head.status, 200);
    assert.equal(head.body, '');
    assert.equal(head.headers.get('cache-control'), 'no-store');
    assert.equal((await agent.request(route, { method: 'POST', fields: {} })).status, 405);
    console.log('[PASS] Smoke halaman pengingat, autentikasi, HEAD, no-store dan metode');

    function fixture(operation, input) {
        const result = spawnSync(php, ['tests/transaction-fixture.php', 'reminder', tag, operation, JSON.stringify(input ?? {})], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr);
        return JSON.parse(result.stdout || 'null');
    }

    const browser = await launchChrome();
    const withPage = (width, height, theme, run) => withReminderPage(browser, base, agent.cookie(), width, height, theme, run);
    console.log('Chrome ' + browser.version());
    await mkdir(screenshotDirectory, { recursive: true });
    try {
        await withPage(390, 844, 'light', async (page) => {
            let release;
            const hold = new Promise((resolve) => { release = resolve; });
            await page.route('**' + api + '?*', async (intercepted) => {
                await hold;
                await intercepted.continue();
            }, { times: 1 });
            try {
                await page.goto(base + route);
                await page.getByRole('heading', { name: 'Memuat pengingat servis…', exact: true }).waitFor();
                assert.deepEqual(await kpiValues(page), ['—', '—', '—']);
            } finally {
                release();
            }
            await page.getByRole('heading', { name: 'Belum ada jadwal servis yang memerlukan pengingat.', exact: true }).waitFor();
            assert.deepEqual(await kpiValues(page), ['0', '0', '0']);
        });
        const data = fixture('setup');
        for (const [width, height] of dimensions) {
            for (const theme of ['light', 'dark']) {
                await withPage(width, height, theme, async (page, outbound) => {
                    await openFromNavigation(page, base, width);
                    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                    const rows = await expectRows(page, data, order.slice(0, 10), width);
                    assert.deepEqual(await kpiValues(page), ['2', '1', '12']);
                    await verifyLayout(page, width);
                    if (width >= 1024) {
                        for (const sidebar of ['collapsed', 'expanded']) {
                            await page.locator('#sidebar-toggle').click();
                            await page.waitForFunction((mode) => document.documentElement.dataset.sidebar === mode, sidebar);
                            await verifyLayout(page, width);
                        }
                    }
                    await page.screenshot({ path: screenshotPath('daftar', width, theme) });
                    await verifyActionDropdown(page, rows);
                    const filter = page.getByLabel('Klasifikasi', { exact: true });
                    await filter.selectOption('jatuh_tempo_hari_ini');
                    const [row] = await expectRows(page, data, ['today'], width);
                    await chooseAction(row, 'Lihat Detail', true);
                    const modal = page.getByRole('dialog', { name: 'Detail Pengingat' });
                    await modal.getByText('Servis Terakhir Kendaraan', { exact: true }).waitFor();
                    assert.match(await modal.locator('[data-field="last"]').innerText(), /12:00 WIB/);
                    assert.match(await modal.locator('[data-field="source"]').innerText(), /10:00 WIB/);
                    assert.equal(await modal.locator('[data-field="phone"]').innerText(), '6281200000001');
                    await verifyDialog(modal, width, height);
                    await page.screenshot({ path: screenshotPath('detail', width, theme) });
                    await page.keyboard.press('Escape');
                    await modal.waitFor({ state: 'hidden' });
                    await page.waitForFunction(() => document.activeElement?.getAttribute('aria-label') === 'Aksi pengingat');
                    await chooseAction(row, 'Riwayat Pengingat');
                    const history = page.getByRole('dialog', { name: 'Riwayat Pengingat' });
                    await history.getByText('Snapshot last-tie', { exact: true }).waitFor();
                    assert.equal(await history.locator('[data-field="admin"]').first().innerText(), 'Admin Dummy <TMS>');
                    assert.equal(await history.locator('[data-field="phone"]').first().innerText(), '0812 0000 0000');
                    assert.equal(await history.locator('[data-field="note"]').first().innerText(), 'Konfirmasi manual fixture');
                    await verifyDialog(history, width, height);
                    await page.screenshot({ path: screenshotPath('riwayat', width, theme) });
                    await page.keyboard.press('Escape');
                    await history.waitFor({ state: 'hidden' });
                    assert.deepEqual(await kpiValues(page), ['2', '1', '12']);
                    await whatsappLayout(page, outbound, row, width, height, theme);
                });
                console.log(`[PASS] ${width}×${height} ${theme} — layout, fokus, preview, tab WhatsApp terintersep dan pembatalan`);
            }
        }
        await withPage(1366, 768, 'dark', (page, outbound) => whatsappInteractions(page, outbound, base, fixture, data));
        await withPage(1366, 768, 'light', (page) => interactions(page, base, fixture, data));
    } finally {
        await browser.close();
        fixture('cleanup');
    }
}

async function openFromNavigation(page, base, width) {
    await page.goto(base + '/dashboard');
    if (width >= 1024) {
        await page.locator('#desktop-sidebar').getByRole('link', { name: 'Pengingat Servis', exact: true }).click();
    } else {
        await page.getByRole('navigation', { name: 'Navigasi cepat' }).getByRole('link', { name: 'Pengingat', exact: true }).click();
        await page.getByRole('button', { name: 'Menu', exact: true }).click();
        const drawer = page.locator('#mobile-drawer');
        assert.equal(await drawer.getByRole('link', { name: 'Pengingat Servis', exact: true }).getAttribute('aria-current'), 'page');
        await page.keyboard.press('Escape');
        await drawer.waitFor({ state: 'hidden' });
    }
    await page.waitForURL(base + route);
    await page.getByRole('heading', { name: 'Pengingat Servis', exact: true }).waitFor();
    const link = page.locator(width >= 1024 ? '#desktop-sidebar' : '.bottom-navigation').locator('a[href="' + route + '"]');
    assert.equal(await link.getAttribute('aria-current'), 'page');
}

function kpiValues(page) {
    return page.locator('[data-reminder-summary] .kpi-value').allTextContents();
}

async function expectRows(page, data, keys, width = 1366) {
    const locator = page.locator((width >= 1024 ? '.data-table' : '.record-cards') + ' [data-schedule-id]');
    const ids = keys.map((key) => String(data.records[key].id));
    await page.waitForFunction(({ selector, ids }) => {
        const actual = [...document.querySelectorAll(selector)].map((row) => row.dataset.scheduleId);
        return JSON.stringify(actual) === JSON.stringify(ids);
    }, { selector: (width >= 1024 ? '.reminder-list .data-table' : '.reminder-list .record-cards') + ' [data-schedule-id]', ids });
    return locator.all();
}

async function verifyLayout(page, width) {
    const layout = await page.evaluate(async (desktop) => {
        await document.fonts.ready;
        const bounds = (element) => element.getBoundingClientRect();
        const controls = [...document.querySelectorAll('#reminder-filters :is(input[type="search"], select, [data-list-reset])')];
        const cards = [...document.querySelectorAll('[data-reminder-summary] .kpi')];
        const table = document.querySelector('.reminder-list .table-wrap');
        return {
            family: getComputedStyle(controls[0]).fontFamily,
            lucide: cards.every((card) => !!card.querySelector('use[href^="/assets/icons/lucide.svg#"]')),
            overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth,
            tableOverflow: table.scrollWidth > table.clientWidth,
            paginationOverflow: bounds(document.querySelector('[data-pagination]')).right > innerWidth,
            tops: controls.map((control) => bounds(control).top),
            heights: controls.map((control) => bounds(control).height),
            fonts: controls.slice(0, 2).map((control) => getComputedStyle(control).fontSize),
            kpiTops: cards.map((card) => bounds(card).top),
            kpiHeights: cards.map((card) => bounds(card).height),
            kpiValues: desktop ? cards.map((card) => {
                const style = getComputedStyle(card.querySelector('.kpi-value'));
                return [style.fontSize, style.marginLeft];
            }) : [],
        };
    }, width >= 1024);
    assert.match(layout.family, /Poppins/);
    assert.equal(layout.lucide, true);
    assert.equal(layout.overflow || layout.tableOverflow || layout.paginationOverflow, false);
    assert.deepEqual(layout.heights, [40, 40, width >= 1024 ? 40 : 44]);
    assert.deepEqual(layout.fonts, ['12px', '12px']);
    if (width >= 1024) {
        assert.equal(new Set(layout.tops).size, 1);
        assert.equal(new Set(layout.kpiTops).size, 1);
        assert.ok(layout.kpiHeights.every((height) => height >= 86 && height <= 92));
        assert.deepEqual(layout.kpiValues, Array(3).fill(['28px', '13px']));
    }
    const info = page.getByRole('button', { name: 'Informasi Akan Jatuh Tempo' });
    await info.click();
    const tooltip = page.getByRole('tooltip', { name: /1–7 hari/ });
    const bounds = await tooltip.boundingBox();
    assert.ok(bounds && bounds.x >= 0 && bounds.x + bounds.width <= width);
    await page.keyboard.press('Escape');
    await tooltip.waitFor({ state: 'hidden' });
}

async function verifyDialog(dialog, width, height) {
    const bounds = await dialog.boundingBox();
    assert.ok(bounds.x >= 0 && bounds.y >= 0 && bounds.x + bounds.width <= width && bounds.y + bounds.height <= height);
    assert.equal(await dialog.evaluate((element) => element.scrollWidth > element.clientWidth), false);
}

function screenshotPath(name, width, theme) {
    return fileURLToPath(new URL(`${name}-${width}-${theme}.png`, screenshotDirectory));
}

async function whatsappLayout(page, outbound, row, width, height, theme) {
    assert.equal(page.context().pages().length, 1);
    const action = row.getByLabel('Aksi pengingat', { exact: true });
    await chooseAction(row, 'Preview WhatsApp', true);
    const modal = page.getByRole('dialog', { name: 'Preview WhatsApp' });
    const open = modal.getByRole('button', { name: 'Buka WhatsApp' });
    await open.waitFor();
    assert.equal(outbound.length, 0);
    assert.equal(page.context().pages().length, 1);
    const message = await modal.locator('[data-field="message"]').innerText();
    assert.match(message, /Total Motor Service 2/);
    assert.equal(await modal.locator('[data-field="phone"]').innerText(), '6281200000001');
    assert.match(await modal.locator('[data-field="classification"]').innerText(), /Jatuh Tempo Hari Ini/);
    await verifyDialog(modal, width, height);
    await page.screenshot({ path: screenshotPath('preview-whatsapp', width, theme) });
    const popped = page.waitForEvent('popup');
    await open.press('Enter');
    const popup = await popped;
    await popup.waitForURL('https://wa.me/**');
    assert.equal(await popup.evaluate(() => window.opener), null);
    const uri = new URL(outbound[0]);
    assert.equal(uri.pathname, '/6281200000001');
    assert.equal(uri.searchParams.get('text'), message);
    await popup.close();
    const confirmation = page.getByRole('dialog', { name: 'Konfirmasi Pengiriman' });
    const attestation = confirmation.getByRole('checkbox');
    await attestation.waitFor();
    assert.equal(await attestation.evaluate((element) => element === document.activeElement), true);
    assert.equal(await attestation.isChecked(), false);
    await verifyDialog(confirmation, width, height);
    const actionBounds = await confirmation.getByRole('button', { name: 'Konfirmasi Pengiriman' }).boundingBox();
    assert.ok(actionBounds && actionBounds.y + actionBounds.height < height);
    assert.equal(await confirmation.locator('[data-whatsapp-summary]').isVisible(), true);
    await page.screenshot({ path: screenshotPath('konfirmasi-whatsapp', width, theme) });
    await confirmation.getByRole('button', { name: 'Batal' }).click();
    await confirmation.waitFor({ state: 'hidden' });
    assert.equal(await action.evaluate((element) => element === document.activeElement), true);
    const id = await row.getAttribute('data-schedule-id');
    const history = await page.request.get(new URL(api + '/riwayat?id_jadwal=' + id, page.url()).href,
        { headers: { Accept: 'application/json' } });
    assert.equal((await history.json()).rows.length, 3);
}

async function whatsappInteractions(page, outbound, base, fixture, data) {
    const record = data.records.page10;
    const stale = data.records.overdue;
    const unusual = 'Nama & <img src=x onerror="window.whatsappXss=1">';
    const note = 'Catatan <svg onload="window.whatsappXss=1">\nBaris kedua';
    fixture('name', { customer: record.customer, name: unusual });
    await page.goto(base + route);
    const search = page.getByRole('searchbox', { name: 'Cari pengingat' });
    const filter = page.getByLabel('Klasifikasi', { exact: true });
    await search.fill(data.prefix);
    await filter.selectOption('lewat_jatuh_tempo');
    await expectRows(page, data, order.slice(0, 10));
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    const [row, staleRow] = await expectRows(page, data, ['page10', 'overdue']);
    const preview = page.getByRole('dialog', { name: 'Preview WhatsApp' });
    const open = preview.getByRole('button', { name: 'Buka WhatsApp' });
    await page.route('**' + api + '/preview', (request) => request.abort(), { times: 1 });
    await chooseAction(row, 'Preview WhatsApp');
    await preview.getByRole('alert').filter({ hasText: /Koneksi/ }).waitFor();
    await preview.getByRole('button', { name: 'Coba Lagi' }).click();
    await open.waitFor();
    assert.match(await preview.locator('[data-field="message"]').innerText(), /<img src=x/);
    assert.equal(await preview.locator('[data-field="message"] img').count(), 0);
    const popped = page.waitForEvent('popup');
    await open.click();
    const popup = await popped;
    await popup.waitForURL('https://wa.me/**');
    await popup.close();
    const confirmation = page.getByRole('dialog', { name: 'Konfirmasi Pengiriman' });
    const submit = confirmation.getByRole('button', { name: 'Konfirmasi Pengiriman' });
    await confirmation.getByLabel('Keterangan (opsional)').fill(note);
    await confirmation.getByRole('checkbox').check();
    await page.route('**' + api + '/konfirmasi', async (request) => {
        const response = await request.fetch();
        assert.equal(response.status(), 200);
        await request.abort();
    }, { times: 1 });
    await submit.click();
    await confirmation.getByRole('alert').filter({ hasText: /Periksa konfirmasi/ }).waitFor();
    const stored = await page.evaluate(() => Object.values(sessionStorage).join(' '));
    assert.ok(!stored.includes(note) && !stored.includes(unusual) && !stored.includes('6281200000001'));
    await confirmation.getByRole('button', { name: 'Tutup', exact: true }).click();
    await page.getByRole('button', { name: 'Periksa Konfirmasi' }).click();
    const history = page.getByRole('dialog', { name: 'Riwayat Pengingat' });
    await history.getByText('Riwayat konfirmasi pengiriman telah disimpan.', { exact: true }).waitFor();
    assert.match(await history.locator('[data-field="note"]').innerText(), /<svg onload=.*\nBaris kedua/);
    assert.equal(await history.locator('[data-field="note"] svg').count(), 0);
    assert.equal(await page.evaluate(() => window.whatsappXss), undefined);
    await history.getByRole('button', { name: 'Tutup', exact: true }).click();
    assert.equal(await search.inputValue(), data.prefix);
    assert.equal(await filter.inputValue(), 'lewat_jatuh_tempo');
    assert.equal(await page.locator('[data-page-current]').innerText(), '2');
    await row.locator('[data-field="confirmation"]').getByText(/WIB/).waitFor();

    await chooseAction(staleRow, 'Preview WhatsApp');
    await open.waitFor();
    fixture('phone', { customer: stale.customer, phone: '6281300000008' });
    await open.click();
    await preview.getByRole('alert').filter({ hasText: /Buka preview baru/ }).waitFor();
    assert.equal(outbound.length, 1);
    assert.equal(page.context().pages().length, 1);
    await preview.getByRole('button', { name: 'Batal' }).click();
    await chooseAction(staleRow, 'Preview WhatsApp');
    assert.equal(await preview.locator('[data-field="phone"]').innerText(), '6281300000008');
    const next = page.waitForEvent('popup');
    await open.click();
    const newPopup = await next;
    await newPopup.waitForURL('https://wa.me/**');
    await newPopup.close();
    fixture('phone', { customer: stale.customer, phone: '6281300000009' });
    await confirmation.getByRole('checkbox').check();
    await submit.click();
    await confirmation.getByRole('alert').filter({ hasText: /tetap ada di WhatsApp/ }).waitFor();
    assert.equal(await submit.count(), 0);
    console.log('[PASS] Browser WhatsApp: retry, popup tertahan saat konteks usang, respons hilang, XSS dan refresh dengan filter dan halaman tetap');
}

async function interactions(page, base, fixture, data) {
    await page.goto(base + route);
    await expectRows(page, data, order.slice(0, 10));
    const search = page.getByRole('searchbox', { name: 'Cari pengingat' });
    const filter = page.getByLabel('Klasifikasi', { exact: true });
    const searchFor = async (value, expected) => {
        const response = page.waitForResponse((response) => new URL(response.url()).pathname === api + '/cari'
            && response.request().postDataJSON()?.q === value);
        await search.fill(value);
        const incoming = await response;
        assert.equal(incoming.status(), 200);
        assert.equal(new URL(incoming.url()).search, '');
        assert.equal(incoming.request().method(), 'POST');
        assert.ok(incoming.request().headers()['x-csrf-token']);
        await expectRows(page, data, expected);
        assert.equal(await search.evaluate((input) => input === document.activeElement), true);
    };
    await page.getByRole('button', { name: 'Halaman berikutnya' }).click();
    const second = await expectRows(page, data, order.slice(10));
    assert.equal(await second[0].locator('[data-field="number"]').innerText(), '11');
    assert.equal(await page.locator('[data-page-summary]').innerText(), '11–15 dari 15 jadwal');
    await filter.selectOption('lewat_jatuh_tempo');
    await expectRows(page, data, order.slice(0, 10));
    assert.equal(await page.locator('[data-page-current]').innerText(), '1');
    assert.equal(await page.locator('[data-page-summary]').innerText(), '1–10 dari 12 jadwal');
    await filter.selectOption('akan_jatuh_tempo');
    const upcoming = await expectRows(page, data, ['h1', 'h7']);
    await chooseAction(upcoming[1], 'Riwayat Pengingat');
    await page.getByText('Belum ada catatan pengingat.', { exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await page.getByRole('link', { name: 'Reset Filter' }).click();
    await expectRows(page, data, order.slice(0, 10));
    assert.equal(await filter.inputValue(), '');
    await searchFor(data.prefix + 'today', ['today']);
    await searchFor('Merek Fixture Model %_!', ['today']);
    await searchFor(data.records.today.plate, ['today']);
    await searchFor(data.records.today.plate.replace(/^BM(\d+)([A-Z]+)$/, 'BM $1 $2'), ['today']);
    await searchFor('Tidak Ada Fixture', []);
    await page.getByRole('heading', { name: 'Pengingat tidak ditemukan', exact: true }).waitFor();
    assert.deepEqual(await kpiValues(page), ['2', '1', '12']);

    let release;
    const hold = new Promise((resolve) => { release = resolve; });
    let started;
    const staleStarted = new Promise((resolve) => { started = resolve; });
    let finished;
    const staleFinished = new Promise((resolve) => { finished = resolve; });
    await page.route('**' + api + '/cari', async (intercepted) => {
        if (intercepted.request().postDataJSON().q !== data.prefix + 'today') return intercepted.continue();
        const response = await intercepted.fetch();
        started();
        await hold;
        try {
            await intercepted.fulfill({ response });
        } catch (failure) {
            if (!String(failure).includes('Intercepted request has been cancelled')) throw failure;
        } finally {
            finished();
        }
    });
    try {
        await search.fill(data.prefix + 'today');
        await staleStarted;
        assert.equal(await page.locator('[data-list-content]').getAttribute('aria-busy'), 'true');
        assert.equal(await page.locator('#reminder-filters').getAttribute('data-loading'), '');
        await searchFor(data.prefix + 'h7', ['h7']);
        release();
        await staleFinished;
        await expectRows(page, data, ['h7']);
    } finally {
        release();
        await page.unroute('**' + api + '/cari');
    }

    await page.route('**' + api + '/cari', (intercepted) => intercepted.abort(), { times: 1 });
    await search.fill(data.prefix + 'today');
    await page.getByRole('alert').filter({ hasText: 'Koneksi ke server terputus' }).waitFor();
    await page.getByRole('button', { name: 'Coba Lagi' }).click();
    let [row] = await expectRows(page, data, ['today']);
    fixture('phone', { customer: data.records.today.customer, phone: '0813-0000-0007' });
    await page.route('**' + api + '/rekaman?*', (intercepted) => intercepted.abort(), { times: 1 });
    await chooseAction(row, 'Lihat Detail');
    let modal = page.getByRole('dialog', { name: 'Detail Pengingat' });
    await modal.getByRole('alert').waitFor();
    await modal.getByRole('button', { name: 'Coba Lagi' }).click();
    await modal.getByText('6281300000007', { exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await modal.waitFor({ state: 'hidden' });

    await searchFor(data.records.today.plate, ['today']);
    [row] = await expectRows(page, data, ['today']);
    fixture('transfer', { vehicle: data.records.today.vehicle, owner: data.otherOwner });
    await chooseAction(row, 'Lihat Detail');
    modal = page.getByRole('dialog', { name: 'Detail Pengingat' });
    await modal.getByText('Jadwal ini sudah tidak memenuhi syarat untuk pengingat.', { exact: true }).waitFor();
    await modal.getByText(data.prefix + 'Pemilik Baru', { exact: true }).waitFor();
    await modal.getByText('Identitas Snapshot', { exact: true }).waitFor();
    await modal.getByText('Nonaktif', { exact: true }).waitFor();
    await modal.getByRole('button', { name: 'Lihat Riwayat Pengingat' }).click();
    const history = page.getByRole('dialog', { name: 'Riwayat Pengingat' });
    await history.getByText('Snapshot last-tie', { exact: true }).waitFor();
    assert.equal(await history.locator('[data-field="phone"]').first().innerText(), '0812 0000 0000');
    await page.keyboard.press('Escape');
    await page.getByRole('heading', { name: 'Pengingat tidak ditemukan', exact: true }).waitFor();
    assert.deepEqual(await kpiValues(page), ['2', '0', '12']);
    await page.goto(base + '/riwayat-servis/detail?id_transaksi=' + data.records.today.transaction);
    await page.getByRole('link', { name: 'Riwayat Pengingat', exact: true }).click();
    await page.waitForURL(base + route + '?riwayat=' + data.records.today.id);
    await history.getByText('Snapshot last-tie', { exact: true }).waitFor();
    await page.keyboard.press('Escape');
    await history.waitFor({ state: 'hidden' });
    await expectRows(page, data, order.slice(0, 10));
    await filter.selectOption('lewat_jatuh_tempo');
    await page.locator('[data-page-summary]').filter({ hasText: '1–10 dari 12 jadwal' }).waitFor();
    for (const key of ['page8', 'page9', 'page10']) {
        fixture('transfer', { vehicle: data.records[key].vehicle, owner: data.otherOwner });
    }
    const next = page.getByRole('button', { name: 'Halaman berikutnya' });
    await next.click();
    await expectRows(page, data, [...order.slice(0, 8), 'overdue']);
    assert.equal(await page.locator('[data-page-current]').innerText(), '1');
    assert.equal(await page.locator('[data-page-summary]').innerText(), '1–9 dari 9 jadwal');
    assert.equal(await next.isDisabled(), true);
    console.log('[PASS] Paginasi, tiga filter, reset, pencarian privat, respons usang, fokus, retry, dan snapshot setelah transfer');
}

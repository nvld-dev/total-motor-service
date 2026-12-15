import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const routes = [
    ['/pelanggan', 3, 3, 1],
    ['/kendaraan', 3, 3, 1],
    ['/suku-cadang', 4, 4, 2],
    ['/jasa-servis', 3, 3, 1],
    ['/persediaan', 4, 4, 2],
    ['/persediaan?tab=batch', 4, 4, 2],
    ['/pengelolaan-harga', 4, 3, 1],
    ['/transaksi', 4, 2, 2],
    ['/riwayat-servis', 3, 3, 1],
    ['/pengingat-servis', 3, 3, 1],
    ['/pengeluaran', 3, 3, 1],
    ['/laporan', 3, 3, 1],
    ['/dev/ui', 3, 3, 1],
];
const screenshots = new URL('../storage/ui-testing/phase12-3/kpi/', import.meta.url);

export async function kpiBrowserTests({ base, client, login, server, php, root, tag, username, password }) {
    const agent = client(base);
    assert.equal((await login(agent)).status, 303);
    const initial = await agent.request('/persediaan');
    const csrf = initial.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);
    const post = (route, payload) => agent.request(route, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify(payload),
    });
    const inventoryFixture = (operation, ...values) => {
        const result = spawnSync(php, ['tests/inventory-fixture.php', operation, tag, ...values], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr);
        return result.stdout ? JSON.parse(result.stdout) : undefined;
    };

    try {
        const part = inventoryFixture('create', 'KPI');
        for (const tanggal of ['2025-04-01T08:00', '2025-04-02T08:00']) {
            const form = await post('/persediaan/formulir', {});
            assert.equal(form.status, 200);
            const receipt = await post('/persediaan', {
                id_sparepart: part, sumber_mutasi: 'pembelian', metode_pembayaran: 'tunai',
                jumlah: '1', harga_beli: '9999999999999', tanggal, request_key: JSON.parse(form.body).request_key,
            });
            assert.equal(receipt.status, 201, receipt.body);
        }
        const showcase = await server({ APP_ENV: 'local' });
        await runMatrix({ base, showcase, username, password });
    } finally {
        inventoryFixture('cleanup');
    }
}

async function runMatrix({ base, showcase, username, password }) {
    const library = process.env.TMS_PLAYWRIGHT_PATH
        ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    await mkdir(screenshots, { recursive: true });
    console.log('Chrome ' + browser.version());
    try {
        for (const [width, height] of [[1920, 1080], [1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({
                    viewport: { width, height }, colorScheme: theme, isMobile: width === 390, hasTouch: width < 1024,
                });
                try {
                    const page = await context.newPage();
                    await page.goto(base + '/login');
                    await page.locator('#username').fill(username);
                    await page.locator('#password').fill(password);
                    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
                    await page.locator('[data-dashboard-content]').waitFor();
                    assert.equal(await page.locator('.dashboard-kpis .kpi').count(), 6);
                    await dashboardCases(page, width, theme);
                    for (const [route, count, tablet, mobile] of routes) {
                        const columns = width >= 1024 ? count : width === 768 ? tablet : mobile;
                        const response = await page.goto((route === '/dev/ui' ? showcase : base) + route);
                        assert.equal(response.status(), 200, route);
                        await page.locator('.kpi-grid:visible').waitFor();
                        const sizes = await inspect(page, { route, columns, theme, width, count, sidebar: 'expanded' });
                        await checkTooltip(page, width);
                        if (width >= 1024) {
                            const toggle = page.locator('#sidebar-toggle');
                            await toggle.click();
                            await page.waitForFunction(() => document.documentElement.dataset.sidebar === 'collapsed');
                            await inspect(page, { route, columns, theme, width, count, sidebar: 'collapsed' });
                            await toggle.click();
                            await page.waitForFunction(() => document.documentElement.dataset.sidebar === 'expanded');
                        }
                        const name = route.slice(1).replace('?tab=', '-') + '-' + width + '-' + theme;
                        await page.locator('.kpi-grid:visible').screenshot({ path: fileURLToPath(new URL(name + '.png', screenshots)) });
                        if (route === '/laporan') {
                            for (const kind of ['persediaan', 'pendapatan', 'arus_kas', 'piutang', 'laba_rugi', 'pengeluaran']) {
                                const ready = page.waitForResponse((response) => response.url().includes('/api/laporan?')
                                    && new URL(response.url()).searchParams.get('jenis') === kind);
                                await page.locator(`#report-tab-${kind}`).click();
                                await ready;
                                const total = kind === 'pengeluaran' ? 2 : 3;
                                await inspect(page, { route: '/laporan:' + kind, columns: width < 600 ? 1 : total,
                                    theme, width, count: total, sidebar: 'expanded' });
                            }
                        }
                        console.log('[PASS] ' + route + ' ' + width + '×' + height + ' ' + theme + ' ' + columns + ' kolom, tinggi ' + sizes + ' px');
                    }
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function inspect(page, { route, columns, theme, width, count, sidebar }) {
    const layout = await page.locator('.kpi-grid:visible').evaluate(async (grid) => {
        await document.fonts.ready;
        const rect = (element) => element.getBoundingClientRect().toJSON();
        const textRect = (element) => {
            const range = document.createRange();
            range.selectNodeContents(element);
            return range.getBoundingClientRect().toJSON();
        };
        const wordsFit = (label) => {
            const node = label.firstChild;
            return [...node.textContent.matchAll(/\S+/g)].every((word) => {
                const range = document.createRange();
                range.setStart(node, word.index);
                range.setEnd(node, word.index + word[0].length);
                return range.getClientRects().length === 1;
            });
        };
        const root = document.documentElement;
        const cards = [...grid.querySelectorAll('.kpi')].map((card) => {
            const label = card.querySelector('h3 span:last-child');
            const value = card.querySelector('.kpi-value');
            const unit = card.querySelector('.kpi-unit');
            const icon = card.querySelector('.kpi-icon');
            const tooltip = card.querySelector('.kpi-tooltip');
            const indicator = card.querySelector('.kpi-indicator');
            return {
                rect: rect(card), label: textRect(label), value: textRect(value), valueBox: rect(value),
                tooltip: tooltip.textContent, tooltipHidden: tooltip.hidden, caption: card.querySelector('.kpi-caption') !== null,
                unit: unit?.textContent ?? null, amount: value.textContent, icon: rect(icon), svg: rect(icon.firstElementChild),
                iconRef: icon.querySelector('use').getAttribute('href'),
                iconFill: getComputedStyle(icon).backgroundColor, dot: rect(indicator),
                font: getComputedStyle(value).fontFamily, size: getComputedStyle(value).fontSize,
                marginLeft: getComputedStyle(value).marginLeft,
                numbers: getComputedStyle(value).fontVariantNumeric, uppercase: getComputedStyle(label).textTransform, wordsFit: wordsFit(label),
                background: getComputedStyle(card).backgroundColor, border: getComputedStyle(card).borderColor,
                text: getComputedStyle(value).color, tone: indicator.dataset.tone,
                indicator: getComputedStyle(indicator).backgroundColor,
            };
        });
        return { width: root.scrollWidth, sidebar: root.dataset.sidebar, theme: root.dataset.theme, cards };
    });

    assert.equal(layout.theme, theme);
    assert.equal(layout.sidebar, sidebar);
    assert.equal(layout.width, width, route + ' overflow halaman');
    assert.equal(layout.cards.length, count);
    assert.ok(layout.cards.every((card) => card.unit === null && !card.caption && card.tooltipHidden && card.tooltip.length > 0));
    const close = (first, second) => Math.abs(first - second) <= 1;
    const tallestContent = layout.cards.some((card) => card.label.height > 30 || card.value.height > 36);
    const colors = { brand: 'rgb(234, 88, 12)', success: 'rgb(22, 163, 74)', warning: 'rgb(234, 179, 8)', danger: 'rgb(220, 38, 38)' };
    for (const [index, card] of layout.cards.entries()) {
        const row = layout.cards[index - index % columns];
        const previous = layout.cards[index - 1];
        assert.ok(close(card.rect.top, row.rect.top) && close(card.rect.height, layout.cards[0].rect.height), route + ' tinggi dalam kelompok');
        assert.ok(close(card.valueBox.bottom, row.valueBox.bottom), route + ' nilai rata bawah');
        assert.ok(close(card.rect.bottom - card.valueBox.bottom, 13), route + ' padding bawah 12px dan border 1px');
        assert.ok(close(card.rect.width, row.rect.width));
        if (index % columns !== 0) assert.ok(close(card.rect.left - previous.rect.right, 16), route + ' gap kolom');
        else if (previous) assert.ok(close(card.rect.top - previous.rect.bottom, 16), route + ' gap baris');
        assert.ok(card.rect.height >= (width >= 1024 ? 89 : 80) && (card.rect.height <= 90 || tallestContent), route + ' tinggi ' + card.rect.height);
        assert.ok(card.label.right <= card.icon.left && close(card.label.left - card.dot.right, 7)
            && Math.abs(card.label.top - card.dot.top) <= 6);
        assert.equal(card.marginLeft, '13px');
        assert.ok(close(card.value.left, card.label.left), route + ' nilai sejajar dengan teks judul');
        for (const box of [card.label, card.value, card.icon, card.dot]) {
            assert.ok(box.left >= card.rect.left && box.right <= card.rect.right && box.bottom <= card.rect.bottom, route + ' konten di luar kartu');
        }
        assert.deepEqual([card.icon.width, card.icon.height, card.svg.width, card.svg.height, card.dot.width, card.dot.height], [30, 30, 16, 16, 6, 6]);
        assert.match(card.iconRef, /^\/assets\/icons\/lucide\.svg#[a-z-]+$/);
        assert.equal(card.iconFill, 'rgba(0, 0, 0, 0)');
        assert.equal(card.indicator, colors[card.tone] ?? (theme === 'dark' ? 'rgb(182, 182, 191)' : 'rgb(82, 82, 91)'));
        assert.match(card.font, /^Poppins/);
        assert.equal(card.uppercase, 'uppercase');
        assert.ok(card.wordsFit, route + ' kata pada judul KPI tetap utuh');
        assert.equal(card.numbers, 'tabular-nums');
        assert.ok(parseFloat(card.size) >= 16 && parseFloat(card.size) <= 28);
        if (card.amount.length <= 4 && (route !== '/dashboard' || index >= 4)) assert.equal(card.size, '28px');
        assert.equal(card.background, theme === 'dark' ? 'rgb(24, 24, 27)' : 'rgb(255, 255, 255)');
        assert.equal(card.border, theme === 'dark' ? 'rgb(63, 63, 70)' : 'rgb(228, 228, 231)');
        const negative = route === '/dashboard' && card.amount.startsWith('−');
        assert.equal(card.text, negative
            ? (theme === 'dark' ? 'rgb(252, 165, 165)' : 'rgb(153, 27, 27)')
            : (theme === 'dark' ? 'rgb(250, 250, 250)' : 'rgb(24, 24, 27)'));
    }
    if (route.startsWith('/persediaan')) {
        assert.equal(layout.cards[2].amount, 'Rp19.999.999.999.998');
        if (width >= 1024) assert.ok(layout.cards[2].value.height < 40, 'Nominal Rupiah panjang tetap satu baris di desktop');
    }
    return [...new Set(layout.cards.map((card) => Math.round(card.rect.height)))].join('/');
}

async function dashboardCases(page, width, theme) {
    const keys = ['pendapatan', 'laba_bersih', 'kas_masuk', 'piutang'];
    const cases = [
        ['normal', ['4300000.00', '4050000.00', '4250000.00', '200000.00'], ['Rp4.300.000', 'Rp4.050.000', 'Rp4.250.000', 'Rp200.000']],
        ['ekstrem', ['10239999999999989.77', '-10239999999999989.77', '238.70', '0.00'],
            ['Rp10.239.999.999.999.989,77', '−Rp10.239.999.999.999.989,77', 'Rp238,70', 'Rp0']],
        ['nol', Array(4).fill('0.00'), Array(4).fill('Rp0')],
    ];
    for (const [state, amounts, expected] of cases) {
        await page.route('**/api/dashboard?*', async (route) => {
            const response = await route.fetch();
            const data = await response.json();
            keys.forEach((key, index) => { data.kpi[key] = amounts[index]; });
            await route.fulfill({ response, json: data });
        }, { times: 1 });
        await page.locator('[data-dashboard-refresh]').click();
        await page.waitForFunction(({ keys, expected }) => !document.querySelector('[data-dashboard-content]').hidden
            && keys.every((key, i) => document.querySelector(`[data-dashboard-kpi="${key}"] .kpi-value`).textContent === expected[i]),
        { keys, expected });
        for (const sidebar of width >= 1024 ? ['expanded', 'collapsed'] : ['expanded']) {
            if (sidebar === 'collapsed') await page.locator('#sidebar-toggle').click();
            await inspect(page, { route: '/dashboard', columns: width >= 1200 ? 6 : width > 700 ? 3 : 2,
                theme, width, count: 6, sidebar });
            const result = await page.locator('[data-dashboard-money]').evaluateAll((values) => values.map((value) => {
                const range = document.createRange();
                range.selectNodeContents(value);
                return { amount: value.textContent, size: parseFloat(getComputedStyle(value).fontSize),
                    lines: new Set([...range.getClientRects()].filter((rect) => rect.width > 0).map((rect) => rect.top)).size };
            }));
            assert.deepEqual(result.map(({ amount }) => amount), expected);
            assert.equal(new Set(result.map(({ size }) => size)).size, 1);
            if (state !== 'ekstrem') assert.ok(result.every(({ lines }) => lines === 1), JSON.stringify(result));
            if (state === 'nol' || (state === 'normal' && width === 1920)) assert.equal(result[0].size, 28);
            await page.locator('.dashboard-kpis').screenshot({
                path: fileURLToPath(new URL(`dashboard-${width}-${theme}-${sidebar}-${state}.png`, screenshots)),
            });
            console.log('[PASS] Dashboard ' + width + ' ' + theme + ' ' + sidebar + ' ' + state + ' ' + JSON.stringify(result));
        }
        if (width >= 1024) await page.locator('#sidebar-toggle').click();
    }
}

async function checkTooltip(page, width) {
    const trigger = page.locator('button.kpi-icon').first();
    const info = page.locator('[data-kpi-info]').first();
    const tooltip = info.locator('.kpi-tooltip');
    assert.equal(await trigger.getAttribute('aria-describedby'), await tooltip.getAttribute('id'));
    if (width >= 1024) {
        await trigger.hover();
        await tooltip.waitFor();
        await page.mouse.move(0, 0);
        await tooltip.waitFor({ state: 'hidden' });
        await trigger.focus();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Shift+Tab');
        await tooltip.waitFor();
        await page.keyboard.press('Escape');
    } else {
        await trigger.tap();
        await tooltip.waitFor();
        await trigger.tap();
    }
    await tooltip.waitFor({ state: 'hidden' });
}

import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const inventoryUnits = ['SKU', 'unit', null, 'SKU'];
const routes = [
    ['/pelanggan', ['pelanggan', 'pelanggan', 'pelanggan'], 3, 1],
    ['/kendaraan', ['kendaraan', 'kendaraan', 'kendaraan'], 3, 1],
    ['/suku-cadang', ['SKU', 'SKU', 'SKU', 'SKU'], 4, 2],
    ['/jasa-servis', ['jenis jasa', 'jenis jasa', 'jenis jasa'], 3, 1],
    ['/persediaan', inventoryUnits, 4, 2],
    ['/persediaan?tab=batch', inventoryUnits, 4, 2],
    ['/pengelolaan-harga', ['SKU', 'SKU', 'SKU', 'perubahan'], 3, 1],
    ['/transaksi', ['transaksi', 'transaksi', 'transaksi', 'transaksi'], 2, 2],
    ['/riwayat-servis', ['servis', 'servis', 'kendaraan'], 3, 1],
    ['/dev/ui', ['transaksi', 'servis', null], 3, 1],
];
const screenshots = new URL('../storage/ui-testing/kpi-compact/', import.meta.url);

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
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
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
                    assert.equal(await page.locator('.kpi-grid').count(), 0);
                    for (const [route, units, tablet, mobile] of routes) {
                        const columns = width >= 1024 ? units.length : width === 768 ? tablet : mobile;
                        const response = await page.goto((route === '/dev/ui' ? showcase : base) + route);
                        assert.equal(response.status(), 200, route);
                        const sizes = await inspect(page, { route, columns, theme, width, units });
                        const name = route.slice(1).replace('?tab=', '-') + '-' + width + '-' + theme;
                        await page.locator('.kpi-grid').screenshot({ path: fileURLToPath(new URL(name + '.png', screenshots)) });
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

async function inspect(page, { route, columns, theme, width, units }) {
    const layout = await page.locator('.kpi-grid').evaluate(async (grid) => {
        await document.fonts.ready;
        const rect = (element) => element.getBoundingClientRect().toJSON();
        const textRect = (element) => {
            const range = document.createRange();
            range.selectNodeContents(element);
            return range.getBoundingClientRect().toJSON();
        };
        const root = document.documentElement;
        const cards = [...grid.querySelectorAll('.kpi')].map((card) => {
            const label = card.querySelector('h3');
            const value = card.querySelector('.kpi-value');
            const unit = card.querySelector('.kpi-unit');
            const icon = card.querySelector('.kpi-icon');
            const caption = card.querySelector('.kpi-caption span:last-child');
            const indicator = card.querySelector('.kpi-indicator');
            return {
                rect: rect(card), label: textRect(label), value: textRect(value), caption: textRect(caption),
                valueTop: rect(value.parentElement).top, captionTop: rect(caption).top,
                unit: unit?.textContent ?? null, amount: value.textContent, icon: rect(icon), svg: rect(icon.firstElementChild),
                iconRef: icon.querySelector('use').getAttribute('href'),
                iconFill: getComputedStyle(icon).backgroundColor, dot: rect(indicator),
                font: getComputedStyle(value).fontFamily, size: getComputedStyle(value).fontSize,
                numbers: getComputedStyle(value).fontVariantNumeric, uppercase: getComputedStyle(label).textTransform,
                background: getComputedStyle(card).backgroundColor, border: getComputedStyle(card).borderColor,
                text: getComputedStyle(value).color, tone: indicator.dataset.tone,
                indicator: getComputedStyle(indicator).backgroundColor,
            };
        });
        return { width: root.scrollWidth, sidebar: root.dataset.sidebar, theme: root.dataset.theme, cards };
    });

    assert.equal(layout.theme, theme);
    assert.equal(layout.sidebar, 'expanded');
    assert.equal(layout.width, width, route + ' overflow halaman');
    assert.deepEqual(layout.cards.map((card) => card.unit), units);
    const close = (first, second) => Math.abs(first - second) <= 1;
    const colors = { brand: 'rgb(234, 88, 12)', success: 'rgb(22, 163, 74)', warning: 'rgb(234, 179, 8)', danger: 'rgb(220, 38, 38)' };
    for (const [index, card] of layout.cards.entries()) {
        const row = layout.cards[index - index % columns];
        const previous = layout.cards[index - 1];
        assert.ok(close(card.rect.top, row.rect.top) && close(card.rect.height, row.rect.height), route + ' tinggi dalam baris');
        assert.ok(close(card.valueTop, row.valueTop) && close(card.captionTop, row.captionTop),
            route + ' alignment antarkartu ' + JSON.stringify([card.valueTop, row.valueTop, card.captionTop, row.captionTop]));
        assert.ok(close(card.rect.width, row.rect.width));
        if (index % columns !== 0) assert.ok(close(card.rect.left - previous.rect.right, 16), route + ' gap kolom');
        else if (previous) assert.ok(close(card.rect.top - previous.rect.bottom, 16), route + ' gap baris');
        assert.ok(card.rect.height >= 110, route + ' tinggi ' + card.rect.height);
        assert.ok(card.label.right <= card.icon.left);
        for (const box of [card.label, card.value, card.caption, card.icon, card.dot]) {
            assert.ok(box.left >= card.rect.left && box.right <= card.rect.right && box.bottom <= card.rect.bottom, route + ' konten di luar kartu');
        }
        assert.deepEqual([card.icon.width, card.icon.height, card.svg.width, card.svg.height, card.dot.width, card.dot.height], [30, 30, 16, 16, 6, 6]);
        assert.match(card.iconRef, /^\/assets\/icons\/lucide\.svg#[a-z-]+$/);
        assert.equal(card.iconFill, 'rgba(0, 0, 0, 0)');
        assert.equal(card.indicator, colors[card.tone] ?? (theme === 'dark' ? 'rgb(182, 182, 191)' : 'rgb(82, 82, 91)'));
        assert.match(card.font, /^Poppins/);
        assert.equal(card.uppercase, 'uppercase');
        assert.equal(card.numbers, 'tabular-nums');
        assert.ok(parseFloat(card.size) >= 16 && parseFloat(card.size) <= 28);
        if (card.amount.length <= 4) assert.equal(card.size, '28px');
        assert.equal(card.background, theme === 'dark' ? 'rgb(24, 24, 27)' : 'rgb(255, 255, 255)');
        assert.equal(card.border, theme === 'dark' ? 'rgb(63, 63, 70)' : 'rgb(228, 228, 231)');
        assert.equal(card.text, theme === 'dark' ? 'rgb(250, 250, 250)' : 'rgb(24, 24, 27)');
    }
    if (route.startsWith('/persediaan')) {
        assert.equal(layout.cards[2].amount, 'Rp19.999.999.999.998');
        if (width >= 1024) assert.ok(layout.cards[2].value.height < 40, 'Nominal Rupiah panjang tetap satu baris di desktop');
    }
    return [...new Set(layout.cards.map((card) => Math.round(card.rect.height)))].join('/');
}

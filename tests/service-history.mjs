import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const path = '/riwayat-servis';
const detail = (id) => path + '/detail?id_transaksi=' + id;
const vehiclePath = (id) => path + '?id_kendaraan=' + id;
const receipt = (id) => '/transaksi/nota?id_transaksi=' + id;
const transaction = (id) => '/transaksi/detail?id_transaksi=' + id;
const api = '/api/transaksi';
const note = (data, key) => data.prefix + '-' + key;
const displayPlate = (data) => data.oldPlate.replace(/^BM(\d+)KP$/, 'BM $1 KP');

export async function serviceHistoryTests({ base, client, login, php, root, tag, username, password }) {
    function fixture(operation, input) {
        const args = ['tests/service-history-fixture.php', operation, tag];
        if (input) args.push(JSON.stringify(input));
        const result = spawnSync(php, args, { cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout);
    }
    function recordKeys(html, data) {
        return [...html.matchAll(new RegExp('<tr data-record[^>]*>\\s*<td[^>]*>\\s*<strong>' + data.prefix + '-([A-Z0-9-]+)</strong>', 'g'))]
            .map((match) => match[1]);
    }

    const baseline = fixture('checksum');
    const agent = client(base);
    const guest = client(base);
    assert.equal((await guest.request(path)).headers.get('location'), '/login');
    assert.equal((await guest.request(detail(1))).headers.get('location'), '/login');
    assert.equal((await guest.request(path + '/cari', { method: 'POST', headers: { Accept: 'application/json' }, body: '{}' })).status, 401);
    assert.equal((await login(agent)).status, 303);
    const home = await agent.request(path);
    assert.equal(home.status, 200);
    assert.match(home.headers.get('cache-control'), /no-store/);
    const csrf = home.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
    assert.ok(csrf);
    const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf };
    const post = (url, input, extra = {}) => agent.request(url, { method: 'POST', headers: { ...headers, ...extra }, body: JSON.stringify(input) });
    const search = (input, extra) => post(path + '/cari', input, extra);
    const expect = async (response, status = 200) => {
        const result = await response;
        assert.equal(result.status, status, result.body.slice(0, 200));
        return result.body;
    };
    const searchHtml = async (input) => JSON.parse(await expect(search(input))).html;
    const kpiValues = (html) => [...html.matchAll(/<p class="kpi-value">([\d.]+)<\/p>/g)]
        .map((match) => Number(match[1].replaceAll('.', '')));
    const transactionsPage = '/transaksi';
    const transactionsBefore = kpiValues(await expect(agent.request(transactionsPage)));
    assert.equal(transactionsBefore.length, 4);
    await expect(search({}, { 'X-CSRF-Token': '' }), 403);
    await expect(search({}, { 'X-CSRF-Token': 'invalid' }), 403);
    await expect(agent.request(path + '/cari', { method: 'POST', headers, body: '{' }), 400);
    await expect(search({ q: 'x'.repeat(8192) }), 400);
    await expect(agent.request(path, { method: 'DELETE', headers }), 405);
    await expect(agent.request(detail('x')), 422);
    await expect(agent.request(detail(2147483647)), 404);
    await expect(agent.request(path, { method: 'HEAD' }));
    console.log('[PASS] HTTP smoke, autentikasi, CSRF, no-store, metode, batas badan JSON dan validasi ID Riwayat Servis');

    try {
        const data = fixture('setup');
        const transactionSummary = await expect(agent.request(transactionsPage));
        const transactionKpis = kpiValues(transactionSummary);
        assert.deepEqual(transactionKpis, transactionsBefore.map((count, index) => count + [0, 1, 5, 1][index]));
        assert.match(transactionSummary, /Tanggal transaksi hari ini \(WIB\)/);
        const transactionsFiltered = JSON.parse(await expect(post(transactionsPage + '/cari', {
            q: data.prefix, dari: '2025-03-01', sampai: '2025-03-01',
        }))).html;
        assert.deepEqual(kpiValues(transactionsFiltered), transactionKpis);
        console.log('[PASS] KPI Transaksi di halaman dan respons filter mempertahankan periode tanggal transaksi dan status global');
        assert.deepEqual(fixture('plate-format'), ['BM 0 NS', 'BM 12 AB', 'BM 123 AB', 'BM 1234 AB', 'BM 9012 CD',
            'B 1234 XYZ', 'BM 5678', 'CD12-34', '—', '—']);
        const beforeReads = fixture('checksum');
        const ids = data.transactions;
        const allEligible = ['FREE', 'UNPAID', 'PAID', 'PARTIAL'];
        const eligibleHtml = await searchHtml({ q: data.prefix });
        assert.deepEqual(recordKeys(eligibleHtml, data), allEligible);
        for (const [key, state] of [['FREE', 'Lunas'], ['UNPAID', 'Belum Bayar'], ['PAID', 'Lunas'], ['PARTIAL', 'Sebagian']]) {
            assert.match(await searchHtml({ q: note(data, key) }), new RegExp('>' + state + '</span>'));
        }
        for (const key of ['PROCESS', 'CANCEL', 'RETAIL']) await expect(agent.request(detail(ids[key])), 404);
        assert.match(eligibleHtml, /Jasa Snapshot &lt;KP&gt;, Suku Cadang Snapshot \+1 item/);
        assert.doesNotMatch(eligibleHtml, /<KP>/);
        assert.equal(fixture('context-ineligible'), 404);
        console.log('[PASS] Eligibility 4/7, Belum Bayar, Sebagian, Lunas dan Rp0; Proses, Batal dan Retail 404');

        assert.deepEqual(recordKeys(await searchHtml({ q: note(data, 'UNPAID') }), data), ['UNPAID']);
        assert.deepEqual(recordKeys(await searchHtml({ q: 'Pelanggan Lama <KP>', id_kendaraan: data.vehicle }), data), allEligible);
        for (const q of [data.oldPlate, displayPlate(data)]) {
            assert.deepEqual(recordKeys(await searchHtml({ q }), data), allEligible);
            assert.ok((await searchHtml({ q })).includes(displayPlate(data)));
            const options = JSON.parse(await expect(post(api + '/pilihan', { tipe: 'kendaraan', q, id_pelanggan: data.customer })));
            assert.equal(options.items[0].no_polisi, displayPlate(data));
            const transactions = JSON.parse(await expect(post('/transaksi/cari', { q })));
            assert.ok(transactions.html.includes(displayPlate(data)));
        }
        assert.ok((await expect(agent.request('/transaksi/servis/edit?id_transaksi=' + ids.PROCESS))).includes(displayPlate(data)));
        assert.deepEqual(recordKeys(await expect(agent.request(vehiclePath(data.vehicle))), data), allEligible);
        assert.deepEqual(recordKeys(await searchHtml({ id_kendaraan: data.other }), data), []);
        assert.deepEqual(recordKeys(await searchHtml({ id_kendaraan: data.vehicle, dari: '2025-03-01', sampai: '2025-03-01' }), data), ['UNPAID', 'PAID', 'PARTIAL']);
        for (const day of ['2025-02-28', '2025-03-04']) {
            assert.match(await searchHtml({ q: data.prefix, dari: day, sampai: day }), /Riwayat servis tidak ditemukan/);
        }
        assert.match(await searchHtml({ q: '%' }), /Riwayat servis tidak ditemukan/);
        for (const invalid of [{ dari: '2025-02-30' }, { dari: '2025-03-02', sampai: '2025-03-01' },
            { id_kendaraan: [data.vehicle] }, { page: 0 }, { q: 'x'.repeat(101) }]) await expect(search(invalid), 422);
        assert.deepEqual(fixture('checksum'), beforeReads);
        console.log('[PASS] Cari nota/nama/nopol snapshot, wildcard literal, filter kendaraan, batas awal dan akhir hari WIB, urutan seri dan kondisi kosong');

        const schedule = fixture('change-master');
        const changed = fixture('checksum');
        assert.deepEqual(recordKeys(await searchHtml({ q: data.oldPlate, id_kendaraan: data.vehicle }), data), allEligible);
        for (const q of [data.newPlate, data.masterName, data.ownerName]) {
            assert.deepEqual(recordKeys(await searchHtml({ q, id_kendaraan: data.vehicle }), data), []);
        }
        const record = await expect(agent.request(detail(ids.UNPAID)));
        for (const value of ['Pelanggan Lama &lt;KP&gt;', displayPlate(data), 'Merek Terkini Model Terkini 2018', 'Jasa Snapshot &lt;KP&gt;',
            'Suku Cadang Snapshot', 'Rp35.000', 'Rp70.000', 'Rp170.000', 'Rp10.000', 'Rp160.000', '28/02/2025 23:59 WIB',
            '01/03/2025 23:59 WIB', 'Administrator', 'Selesai', 'Belum Bayar', 'Qty tagihan']) assert.ok(record.includes(value), value);
        assert.match(record, /Qty tagihan<\/dt><dd>2<\/dd>/);
        assert.doesNotMatch(record, /Pemilik Baru|Nama Master Baru|Jasa Baru|Suku Cadang Baru|Catat Pembayaran|Batalkan Transaksi|Catat Pemakaian|Edit Transaksi/);
        assert.ok(record.includes(transaction(ids.UNPAID)) && record.includes(receipt(ids.UNPAID)));
        assert.ok((await expect(agent.request(transaction(ids.UNPAID)))).includes(displayPlate(data)));
        const preview = await expect(agent.request(receipt(ids.UNPAID)));
        assert.match(preview, /Preview Nota/);
        assert.match(preview, /Pelanggan Lama &lt;KP&gt;/);
        assert.ok(preview.includes(displayPlate(data)));
        const vehicle = JSON.parse(await expect(agent.request('/kendaraan/rekaman?id=' + data.vehicle, { headers })));
        assert.ok(vehicle.html.includes(vehiclePath(data.vehicle)));
        assert.deepEqual(fixture('context'), { id_transaksi: ids.UNPAID, id_pelanggan: data.customer, id_kendaraan: data.vehicle,
            tanggal_selesai: '2025-03-01 23:59:59', nama_pelanggan: data.oldName, no_polisi: data.oldPlate, kendaraan_aktif: 0,
            pelanggan_historis_aktif: 0, id_pemilik_sekarang: data.owner, nama_pemilik_sekarang: data.ownerName, pemilik_sekarang_aktif: 1,
            jadwal: [{ id_jadwal: schedule, id_transaksi: ids.UNPAID, interval_bulan: 3, tanggal_servis_berikutnya: '2025-06-01', status: 'nonaktif' }],
        });
        assert.deepEqual(fixture('checksum'), changed);
        console.log('[PASS] Snapshot setelah nama/nopol/harga berubah, transfer dan nonaktif; detail, qty, diskon, preview, konteks jadwal dan checksum sama');

        const lock = JSON.parse(await expect(post(api + '/kunci', { operasi: 'transaksi.pembayaran' }), 201)).kunci;
        await expect(post(api + '/pembayaran', { id_transaksi: ids.UNPAID, jumlah: 60000, metode: 'transfer' }, { 'Idempotency-Key': lock }), 201);
        const settled = fixture('checksum');
        const paid = await expect(agent.request(detail(ids.UNPAID)));
        assert.match(paid, /Sebagian/);
        assert.match(paid, /Total pembayaran aktual<\/dt><dd>Rp60\.000<\/dd>/);
        assert.match(paid, /Sisa tagihan<\/dt><dd>Rp100\.000<\/dd>/);
        assert.match(await searchHtml({ q: note(data, 'UNPAID') }), />Sebagian<\/span>/);
        assert.match(await expect(agent.request(receipt(ids.UNPAID))), /Rp100\.000/);
        assert.equal(settled.transaksi_detail, changed.transaksi_detail);
        assert.deepEqual(fixture('checksum'), settled);
        console.log('[PASS] Pembayaran tambahan lewat Payment Engine memperbarui status, saldo dan nota; detail tagihan dan akses baca tetap utuh');

        const initialKpis = fixture('listing', { q: data.prefix }).summary;
        fixture('pagination');
        const order = ['12', '11', '10', '09', '08', '07', '06', '05', '04', '03', '02', '01'].map((index) => 'PAGE-' + index);
        const filters = { q: note(data, 'PAGE'), id_kendaraan: data.other };
        assert.deepEqual(recordKeys(await searchHtml(filters), data), order.slice(0, 10));
        assert.deepEqual(recordKeys(await searchHtml({ ...filters, page: 2 }), data), order.slice(10));
        assert.deepEqual(recordKeys(await searchHtml({ ...filters, page: 2147483647 }), data), order.slice(10));
        const kpis = fixture('listing', filters).summary;
        assert.deepEqual(kpis, { selesai: initialKpis.selesai + 12, kendaraan: initialKpis.kendaraan + 1, bulan_ini: initialKpis.bulan_ini + 10 });
        assert.deepEqual(fixture('listing', { q: 'TidakAda' }).summary, kpis);
        const historyKpis = [kpis.selesai, kpis.bulan_ini, kpis.kendaraan];
        assert.deepEqual(kpiValues(await expect(agent.request(path))), historyKpis);
        assert.deepEqual(kpiValues(await searchHtml(filters)), historyKpis);
        console.log('[PASS] Paginasi server 10+2, clamp, urutan tie-breaker ID dan KPI global dengan batas bulan WIB');
        if (process.argv.includes('--browser')) {
            const beforeBrowser = fixture('checksum');
            await browserTests(base, { username, password }, data);
            assert.deepEqual(fixture('checksum'), beforeBrowser);
        }
    } finally {
        fixture('cleanup');
    }
    assert.deepEqual(fixture('checksum'), baseline);
    console.log('[PASS] Pembersihan fixture mengembalikan checksum skema uji');
}

async function browserTests(base, credentials, data) {
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    const evidence = new URL('../storage/ui-testing/phase09-1/', import.meta.url);
    await mkdir(evidence, { recursive: true });
    try {
        console.log('Chrome ' + browser.version());
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const theme of ['light', 'dark']) {
                const context = await browser.newContext({ viewport: { width, height }, colorScheme: theme, isMobile: width === 390, hasTouch: width < 1024 });
                try {
                    const page = await context.newPage();
                    await review(page, base, credentials, data, width, height, theme, evidence);
                    console.log(`[PASS] Chrome ${width}×${height} ${theme}: filter, paginasi, keyboard, dropdown, kartu/tabel, detail dan nota`);
                } finally {
                    await context.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function review(page, base, credentials, data, width, height, theme, evidence) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    const screenshot = (name) => page.screenshot({ path: fileURLToPath(new URL(`${name}-${width}x${height}-${theme}.png`, evidence)) });
    const noOverflow = () => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
    const id = data.transactions.UNPAID;
    await page.goto(base + '/login');
    await page.locator('#username').fill(credentials.username);
    await page.locator('#password').fill(credentials.password);
    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
    if (width < 1024) await page.getByRole('button', { name: 'Menu', exact: true }).click();
    await page.getByRole('link', { name: 'Riwayat Servis', exact: true }).click();
    await page.waitForURL('**' + path);
    const active = page.locator('a[href="/riwayat-servis"][aria-current="page"]');
    assert.ok(await active.count());
    assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
    await page.locator('#service-history-filters').waitFor();
    assert.equal(await page.locator('.service-history-list .table-wrap').isVisible(), width > 900);
    assert.equal(await page.locator('.service-history-list .record-cards').isVisible(), width <= 900);
    await checkFilterLayout(page, width);
    assert.ok(await noOverflow());
    await screenshot('daftar');

    const filter = page.locator('#service-history-filters');
    const search = filter.getByRole('searchbox');
    const summary = page.locator('[data-page-summary]');
    const apply = async (action) => {
        const response = page.waitForResponse((response) => response.url().endsWith(path + '/cari'));
        await action();
        assert.equal((await response).status(), 200);
        await page.waitForFunction(() => !document.querySelector('[data-live-filter]').hasAttribute('data-loading'));
    };
    const starting = Date.now();
    await apply(() => search.fill(note(data, 'PAGE')));
    assert.ok(Date.now() - starting >= 340);
    assert.equal(await summary.textContent(), '1–10 dari 12 servis');
    const pager = page.getByRole('button', { name: 'Halaman berikutnya' });
    await pager.focus();
    await apply(() => pager.press('Enter'));
    assert.equal(await summary.textContent(), '11–12 dari 12 servis');
    assert.equal(await summary.evaluate((element) => element === document.activeElement), true);

    await apply(() => search.fill(data.oldPlate));
    assert.equal(await summary.textContent(), '1–4 dari 4 servis');
    await apply(() => filter.getByLabel('Tanggal mulai').fill('2025-03-01'));
    await apply(() => filter.getByLabel('Tanggal akhir').fill('2025-03-01'));
    assert.equal(await summary.textContent(), '1–3 dari 3 servis');
    const menu = page.locator(`summary[aria-label="Aksi ${note(data, 'UNPAID')}"]:visible`);
    await menu.scrollIntoViewIfNeeded();
    await menu.focus();
    await menu.press('Enter');
    const detailLink = page.getByRole('link', { name: 'Detail Riwayat Servis', exact: true });
    await detailLink.waitFor();
    await menu.press('Home');
    assert.equal(await detailLink.evaluate((element) => element === document.activeElement), true);
    await page.keyboard.press('Escape');
    assert.equal(await menu.evaluate((element) => element === document.activeElement), true);
    assert.equal(await detailLink.isVisible(), false);
    await menu.press('Enter');
    await detailLink.click();
    await page.waitForURL('**' + detail(id));
    assert.ok(await page.getByRole('heading', { name: 'Ringkasan Pembayaran' }).isVisible());
    assert.ok(await noOverflow());
    await screenshot('detail');
    await page.getByRole('link', { name: 'Detail Transaksi', exact: true }).click();
    await page.waitForURL('**' + transaction(id));
    await page.goBack();
    await page.getByRole('link', { name: 'Cetak Nota', exact: true }).click();
    await page.waitForURL('**' + receipt(id));
    assert.ok(await page.getByRole('heading', { name: 'Preview Nota' }).isVisible());
    await page.emulateMedia({ media: 'print' });
    assert.ok(await page.locator('.thermal-receipt').getByText(displayPlate(data), { exact: true }).isVisible());
    await page.emulateMedia({ media: 'screen' });
    await page.goBack();
    await page.getByRole('link', { name: 'Lihat Riwayat Kendaraan', exact: true }).click();
    await page.waitForURL('**' + vehiclePath(data.vehicle));
    assert.match(await page.locator('[data-history-vehicle]').textContent(), /Merek Terkini Model Terkini \(data saat ini\)/);
    assert.equal(await summary.textContent(), '1–4 dari 4 servis');
    await apply(() => filter.getByRole('link', { name: 'Reset Filter' }).click());
    assert.equal(await page.locator('[data-history-vehicle]').count(), 0);
    assert.equal(new URL(page.url()).search, '');
    assert.equal(await search.inputValue(), '');
    assert.ok(await noOverflow());
    if (width === 1440 && theme === 'light') await reviewVehicleLink(page, base, data);
    assert.deepEqual(errors, []);
}

async function checkFilterLayout(page, width) {
    const measurement = await page.locator('#service-history-filters').evaluate((form) => {
        const inputs = [...form.querySelectorAll('.field input')];
        const labels = [...form.querySelectorAll('.field label')];
        const box = (element) => element.getBoundingClientRect().toJSON();
        return {
            inputs: inputs.map(box), labels: labels.map(box), reset: box(form.querySelector('[data-list-reset]')),
            color: getComputedStyle(inputs[0], '::placeholder').color,
            styles: inputs.map((element) => ({ color: getComputedStyle(element).color, size: getComputedStyle(element).fontSize })),
            bounds: box(form),
        };
    });
    for (const [index, input] of measurement.inputs.entries()) {
        assert.equal(input.height, 40);
        assert.equal(measurement.styles[index].size, '12px');
        assert.equal(measurement.styles[index].color, measurement.color);
        assert.ok(input.right <= measurement.bounds.right && input.left >= measurement.bounds.left);
        if (width > 1100) {
            assert.equal(input.top, measurement.inputs[0].top);
            assert.equal(measurement.labels[index].top, measurement.labels[0].top);
            assert.equal(input.left, measurement.labels[index].left);
            assert.equal(input.top + input.height / 2, measurement.reset.top + measurement.reset.height / 2);
            assert.ok(input.right < measurement.reset.left);
        }
    }
    if (width > 1100) {
        await page.getByRole('button', { name: /Ringkas sidebar/ }).click();
        const geometry = await page.locator('#service-history-filters').evaluate((form) => {
            const controls = [...form.querySelectorAll('.field input, [data-list-reset]')];
            return controls.map((el) => { const { top, height } = el.getBoundingClientRect(); return top + height / 2; });
        });
        assert.ok(geometry.every((center) => center === geometry[0]));
        await page.getByRole('button', { name: /Perluas sidebar/ }).click();
    }
}

async function reviewVehicleLink(page, base, data) {
    await page.goto(base + '/kendaraan');
    await page.getByRole('searchbox').fill(data.newPlate);
    const row = page.getByRole('row').filter({ hasText: data.newPlate });
    await row.locator('[data-dropdown] summary').click();
    await row.getByRole('button', { name: 'Detail', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Detail Kendaraan' });
    await dialog.getByRole('link', { name: 'Lihat Riwayat Servis' }).click();
    await page.waitForURL('**' + vehiclePath(data.vehicle));
    assert.equal(await page.locator('[data-page-summary]').textContent(), '1–4 dari 4 servis');
}

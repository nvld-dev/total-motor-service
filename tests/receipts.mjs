import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const api = '/api/transaksi';
const preview = (id) => '/transaksi/nota?id_transaksi=' + id;
const detail = (id) => '/transaksi/detail?id_transaksi=' + id;
const evidence = new URL('../storage/ui-testing/phase08-4/', import.meta.url);

export async function receiptTests({ base, client, login, php, root, tag, username, password }) {
    const fixture = (operation, ...args) => {
        const result = spawnSync(php, ['tests/transaction-fixture.php', operation, tag, ...args.map(String)], {
            cwd: root, env: { ...process.env, APP_ENV: 'test' }, encoding: 'utf8', windowsHide: true,
        });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return JSON.parse(result.stdout || 'null');
    };
    const baseline = fixture('pos-counts');
    const guest = client(base);
    const agent = client(base);
    try {
        const data = fixture('setup');
        assert.equal((await login(agent)).status, 303);
        const dashboard = await agent.request('/dashboard');
        const csrf = dashboard.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        async function request(path, status, input, key) {
            const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf };
            if (key) headers['Idempotency-Key'] = key;
            const response = await agent.request(api + path, {
                method: input === undefined ? 'GET' : 'POST', headers, body: JSON.stringify(input),
            });
            assert.equal(response.status, status, response.body);
            return JSON.parse(response.body);
        }
        async function write(path, operation, input, status = 201) {
            const { kunci } = await request('/kunci', 201, { operasi: 'transaksi.' + operation });
            const result = await request(path, status, input, kunci);
            return { id_transaksi: result.id_transaksi, ...result.hasil };
        }
        const record = (id) => request('/rekaman?tampilan=1&id_transaksi=' + id, 200);
        const mutate = async (id, operation, fields = {}) => write('/' + operation, operation, {
            id_transaksi: id, versi: (await record(id)).versi, konfirmasi: true, ...fields,
        }, 200);
        const payment = (id, amount, received) => write('/pembayaran', 'pembayaran', {
            id_transaksi: id, jumlah: amount, metode: received === undefined ? 'transfer' : 'tunai',
            uang_diterima: received, keterangan: 'Catatan internal pembayaran fixture',
        });
        const labor = (id = data.labor, price = '50000.00') =>
            ({ tipe: 'jasa', id_jasa: id, qty: 1, harga_dilihat: price });
        const oil = { tipe: 'sparepart', id_sparepart: data.oil, qty: 1, harga_dilihat: '80000.00' };
        const service = (items, discounts = {}) => write('', 'buat', {
            jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle, items, ...discounts,
        });
        const retail = (id, discounts = {}) => write('', 'buat', {
            jenis: 'retail', id_pelanggan: id, items: [oil], ...discounts,
        });
        const finish = async (pending) => {
            const transaction = await pending;
            await mutate(transaction.id_transaksi, 'selesai');
            return transaction;
        };
        async function read({ id_transaksi, no_nota }, ...phrases) {
            const response = await agent.request(preview(id_transaksi));
            assert.equal(response.status, 200, response.body.slice(0, 500));
            assert.equal(response.headers.get('cache-control'), 'no-store');
            const paper = response.body.match(/<article class="thermal-receipt"[\s\S]*?<\/article>/)?.[0];
            assert.ok(paper);
            for (const phrase of [no_nota, 'Total Motor Service 2', 'Pekanbaru', 'Admin Dummy &lt;TMS&gt;', ...phrases]) {
                assert.ok(paper.includes(phrase), 'Isi nota kurang: ' + phrase);
            }
            assert.doesNotMatch(paper, /HPP|Harga Modal|Harga Beli|FIFO|Laba|Catatan internal|Alasan internal|no_whatsapp/i);
            return paper;
        }

        const draft = await service([labor()]);
        const draftId = draft.id_transaksi;
        const unauthenticated = await guest.request(preview(draftId));
        assert.equal(unauthenticated.status, 302);
        assert.equal(unauthenticated.headers.get('location'), '/login');
        assert.equal((await guest.request(preview(draftId), { headers: { Accept: 'application/json' } })).status, 401);
        assert.equal((await agent.request(preview(draftId))).status, 409);
        assert.doesNotMatch((await agent.request(detail(draftId))).body, /Cetak Nota/);
        const post = await agent.request(preview(draftId), { method: 'POST' });
        assert.equal(post.status, 405);
        assert.equal(post.headers.get('allow'), 'GET, HEAD');
        for (const query of ['', '?id_transaksi[]=1', '?id_transaksi=0', '?id_transaksi=1e3', '?id_transaksi=2147483648']) {
            assert.equal((await agent.request('/transaksi/nota' + query)).status, 422);
        }
        assert.equal((await agent.request(preview(2147483647))).status, 404);

        await mutate(draftId, 'selesai');
        const laborOnly = await read(draft, 'Servis', 'No. polisi', 'Ganti Oli', 'Belum Bayar', 'WIB', 'Selesai',
            'Sisa tagihan</dt><dd>Rp50.000');
        assert.doesNotMatch(laborOnly, /Suku cadang/);
        const head = await agent.request(preview(draftId), { method: 'HEAD' });
        assert.equal(head.status, 200);
        assert.equal(head.body, '');

        const spareOnly = await finish(service([oil]));
        const spare = await read(spareOnly, 'Suku cadang · 1 ×', 'OIL', 'Sisa tagihan</dt><dd>Rp80.000');
        assert.doesNotMatch(spare, /Jasa ·|Rp50\.000/);

        const mixed = await finish(service([labor(), oil], { tipe_diskon: 'nominal', nilai_diskon: 10000 }));
        const mixedId = mixed.id_transaksi;
        await read(mixed, 'Ganti Oli', 'OIL', 'Diskon</dt><dd>Rp10.000', 'Sisa tagihan</dt><dd>Rp120.000');
        await payment(mixedId, '20000', '25000');
        const partial = await read(mixed, 'Sebagian', 'Sisa tagihan</dt><dd>Rp100.000', 'Tunai',
            'Total dibayar</dt>', '<dd>Rp20.000</dd>', 'Uang diterima</dt><dd>Rp25.000', 'Kembalian</dt><dd>Rp5.000');
        assert.doesNotMatch(partial, /Transfer/);
        await payment(mixedId, '100000');
        const paid = await read(mixed, 'Lunas', 'Sisa tagihan</dt><dd>Rp0', 'Tunai', 'Transfer', '<dd>Rp120.000</dd>');
        assert.equal((paid.match(/Kembalian<\/dt>/g) ?? []).length, 1);
        assert.equal(fixture('pos-price', data.oil, '99000.00'), 1);
        await read(mixed, 'thermal-receipt__amount">Rp80.000</span>');
        assert.equal(fixture('pos-price', data.oil, '80000.00'), 1);

        const named = await finish(retail(data.customer, { tipe_diskon: 'persen', nilai_diskon: 25 }));
        const namedPaper = await read(named, 'Retail', 'Pelanggan</dt>', 'Diskon</dt><dd>Rp20.000', 'Sisa tagihan</dt><dd>Rp60.000');
        assert.doesNotMatch(namedPaper, /No\. polisi/);
        const anonymous = await finish(retail(undefined, { tipe_diskon: 'persen', nilai_diskon: 100 }));
        const zero = await read(anonymous, 'Retail', 'Lunas', 'Total tagihan</strong></dt><dd><strong>Rp0',
            'Total dibayar</dt>', '<dd>Rp0</dd>');
        assert.doesNotMatch(zero, /Pelanggan|No\. polisi|Tunai|Transfer|Kembalian/);
        assert.equal((await record(anonymous.id_transaksi)).pembayaran.length, 0);

        const canceled = await service([labor(data.odd, '105.51')]);
        const canceledId = canceled.id_transaksi;
        fixture('pay', canceledId, '105.51');
        await mutate(canceledId, 'batal', { alasan: 'Alasan internal fixture', refund_disepakati: '105.51' });
        const agreed = await read(canceled, 'BATAL', 'Dibayar sebelum batal', 'Status bayar saat batal', 'Lunas',
            'Disepakati</dt><dd>Rp105,51', 'Sudah direalisasikan</dt><dd>Rp0', 'Sisa kewajiban refund</dt><dd>Rp105,51',
            'Belum dibayarkan');
        assert.doesNotMatch(agreed, /Sisa tagihan|Refund ·/);
        await write('/refund', 'refund', { id_transaksi: canceledId, metode: 'tunai', jumlah: '105', konfirmasi: true });
        const refunded = await read(canceled, 'Refund · Tunai', 'Sudah direalisasikan</dt><dd>Rp105',
            'Sisa kewajiban refund</dt><dd>Rp0,51', 'Dibayar sebagian');
        assert.doesNotMatch(refunded, /Sisa tagihan|Kembalian/);
        const fractional = await finish(service([labor(data.odd, '105.51')]));
        await payment(fractional.id_transaksi, '105');
        await read(fractional, 'Sebagian', 'Sisa tagihan</dt><dd>Rp0,51');

        const stress = await finish(service(fixture('receipt-stress', data.customer)));
        stress.no_nota = 'TMS-20261212-' + tag.slice(0, 17).toUpperCase();
        assert.equal(fixture('receipt-number', stress.id_transaksi, stress.no_nota), 1);
        await read(stress, '&lt;Dummy&gt;', 'Rp9.999.999.999.999,99');

        const reviewer = client(base);
        assert.equal((await login(reviewer, { username: 'auth-' + tag + '-revoke', password })).status, 303);
        assert.match((await reviewer.request(preview(draftId))).body, /<dt>Administrator<\/dt><dd>Admin Dummy &lt;TMS&gt;/);
        console.log('[PASS] Eligibility, HTTP, snapshot, servis/retail, diskon, ledger tunai/transfer, Rp0 dan saldo pembayaran/refund pecahan.');

        const before = fixture('receipt-checksum');
        await browserTests({ base, username, password, mixed, canceled, stress });
        await read(mixed, mixed.no_nota, 'Sisa tagihan</dt><dd>Rp0');
        assert.deepEqual(fixture('receipt-checksum'), before);
        console.log('[PASS] Checksum semua tabel uji identik setelah preview, pembatalan cetak simulasi, render PDF dan cetak ulang.');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}

async function browserTests({ base, username, password, mixed, canceled, stress }) {
    const library = process.env.TMS_PLAYWRIGHT_PATH ? pathToFileURL(process.env.TMS_PLAYWRIGHT_PATH)
        : new URL('../storage/ui-testing/node_modules/playwright-core/index.mjs', import.meta.url);
    const { chromium } = await import(library.href);
    await mkdir(evidence, { recursive: true });
    const browser = await chromium.launch({
        executablePath: process.env.TMS_CHROME_PATH
            ?? (process.platform === 'win32' ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : undefined),
        headless: true, args: ['--no-proxy-server', '--disable-background-networking'],
    });
    console.log('Chrome ' + browser.version());
    try {
        for (const [width, height] of [[1440, 1024], [1366, 768], [768, 1024], [390, 844]]) {
            for (const colorScheme of ['light', 'dark']) {
                const page = await browser.newPage({ viewport: { width, height }, colorScheme, isMobile: width === 390, hasTouch: width <= 768 });
                page.setDefaultTimeout(9000);
                const errors = [];
                page.on('pageerror', (error) => errors.push(error.message));
                page.on('response', (response) => {
                    if (response.status() >= 400 && new URL(response.url()).pathname.startsWith('/assets/')) errors.push(response.url());
                });
                try {
                    await page.addInitScript(() => {
                        window.printCalls = 0;
                        window.print = () => { window.printCalls++; };
                    });
                    await page.goto(base + '/login');
                    await page.locator('#username').fill(username);
                    await page.locator('#password').fill(password);
                    await Promise.all([page.waitForURL('**/dashboard'), page.getByRole('button', { name: 'Masuk', exact: true }).click()]);
                    await page.goto(base + '/transaksi');
                    await page.locator('#transaction-search').fill(mixed.no_nota);
                    await page.locator('#transaction-search').press('Enter');
                    await page.locator('[data-page-summary]').getByText('1–1 dari 1 transaksi', { exact: true }).waitFor();
                    const action = page.locator('summary[aria-label="Aksi ' + mixed.no_nota + '"]:visible');
                    await action.scrollIntoViewIfNeeded();
                    await action.press('Enter');
                    const menuPrint = page.getByRole('link', { name: 'Cetak Nota', exact: true });
                    await menuPrint.waitFor();
                    await page.keyboard.press('Home');
                    await page.keyboard.press('ArrowDown');
                    assert.equal(await menuPrint.evaluate((element) => document.activeElement === element), true);
                    await Promise.all([page.waitForURL(base + preview(mixed.id_transaksi)), page.keyboard.press('Enter')]);
                    assert.equal(await page.locator('html').getAttribute('data-theme'), colorScheme);
                    const print = page.getByRole('button', { name: 'Cetak Nota' });
                    const back = page.getByRole('link', { name: 'Kembali', exact: true });
                    assert.equal(await page.evaluate(() => window.printCalls), 0);
                    await back.focus();
                    await page.keyboard.press('Tab');
                    assert.equal(await print.evaluate((element) => document.activeElement === element), true);
                    await page.keyboard.press('Enter');
                    await print.click();
                    assert.equal(await page.evaluate(() => window.printCalls), 2);
                    assert.equal(page.url(), base + preview(mixed.id_transaksi));
                    await back.click();
                    await page.waitForURL(base + detail(mixed.id_transaksi));
                    await page.getByRole('link', { name: 'Cetak Nota', exact: true }).click();
                    await page.waitForURL(base + preview(mixed.id_transaksi));
                    assert.equal(await page.evaluate(() => window.printCalls), 0);
                    assert.equal(await page.locator('#receipt-number').textContent(), mixed.no_nota);

                    await page.goto(base + preview(stress.id_transaksi));
                    const paper = page.locator('.thermal-receipt');
                    assert.equal(await paper.locator('.thermal-receipt__entries li').count(), 25);
                    assert.equal(await page.locator('#receipt-number').textContent(), stress.no_nota);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
                    await paper.screenshot({ path: fileURLToPath(new URL(width + '-' + colorScheme + '.png', evidence)) });

                    await page.emulateMedia({ media: 'print' });
                    await page.locator('.page-header').waitFor({ state: 'hidden' });
                    await page.locator('.topbar').waitFor({ state: 'hidden' });
                    await page.locator('.sidebar').waitFor({ state: 'hidden' });
                    const metrics = await paper.evaluate((element) => {
                        const style = getComputedStyle(element);
                        const cells = [...element.querySelectorAll('dd, .thermal-receipt__line strong')];
                        const large = cells.filter((cell) => cell.textContent.startsWith('Rp9.999.999.999.'));
                        return { width: element.clientWidth, overflow: element.scrollWidth - element.clientWidth,
                            color: style.color, background: style.backgroundColor,
                            amountLines: large.map((cell) => {
                                const range = document.createRange();
                                range.selectNodeContents(cell.querySelector('strong') ?? cell);
                                return range.getClientRects().length;
                            }) };
                    });
                    assert.ok(Math.abs(metrics.width - 48 * 96 / 25.4) < 1, JSON.stringify(metrics));
                    assert.equal(metrics.overflow, 0);
                    assert.equal(metrics.color, 'rgb(0, 0, 0)');
                    assert.equal(metrics.background, 'rgb(255, 255, 255)');
                    assert.ok(metrics.amountLines.length > 0 && metrics.amountLines.every((count) => count === 1), JSON.stringify(metrics));
                    if (width === 1440) {
                        await thermalPdf(page, 'panjang-' + colorScheme, 2);
                        await page.goto(base + preview(canceled.id_transaksi));
                        await page.getByText('BATAL', { exact: true }).first().waitFor();
                        await thermalPdf(page, 'refund-' + colorScheme, 1);
                        await page.goto(base + preview(mixed.id_transaksi));
                        await paper.getByText('Kembalian', { exact: true }).waitFor();
                        await thermalPdf(page, 'pembayaran-' + colorScheme, 1);
                    }
                    assert.deepEqual(errors, []);
                    console.log('[PASS] ' + width + '×' + height + ' ' + colorScheme + ' · navigasi, keyboard dan media cetak.');
                } finally {
                    await page.close();
                }
            }
        }
    } finally {
        await browser.close();
    }
}

async function thermalPdf(page, name, minimumPages) {
    const pdf = await page.pdf({
        path: fileURLToPath(new URL(name + '.pdf', evidence)), width: '58mm', height: minimumPages === 1 ? '240mm' : '180mm',
        displayHeaderFooter: false, preferCSSPageSize: true,
    });
    const structure = pdf.toString('latin1');
    const pages = (structure.match(/\/Type\s*\/Page\b/g) ?? []).length;
    const widths = [...structure.matchAll(/\/MediaBox\s*\[0 0 ([\d.]+) [\d.]+\]/g)];
    assert.equal(widths.length, pages);
    assert.ok(widths.every((match) => Math.abs(Number(match[1]) - 58 * 72 / 25.4) < 1));
    assert.ok(minimumPages === 1 ? pages === 1 : pages >= minimumPages, name + ' · halaman PDF: ' + pages);
    console.log('[PASS] PDF 58 mm ' + name + ' · ' + pages + ' halaman.');
}

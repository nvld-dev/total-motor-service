import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdir } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

const api = '/api/transaksi';
const preview = (id) => '/transaksi/nota?id_transaksi=' + id;
const detail = (id) => '/transaksi/detail?id_transaksi=' + id;
const evidence = new URL('../storage/ui-testing/phase08-5/', import.meta.url);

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
        async function request(path, status, input, key, method = input === undefined ? 'GET' : 'POST') {
            const headers = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf };
            if (key) headers['Idempotency-Key'] = key;
            const response = await agent.request(api + path, {
                method, headers, body: JSON.stringify(input),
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
        const stock = (part) => fixture('stock', part);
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

        const mixed = await service([{ ...oil, qty: 3 }, labor()], { tipe_diskon: 'nominal', nilai_diskon: 10000 });
        const mixedId = mixed.id_transaksi;
        const beforeServiceStock = stock(data.oil);
        const serviceDraft = await record(mixedId);
        const servicePart = serviceDraft.items.find((item) => item.tipe === 'sparepart');
        assert.deepEqual([serviceDraft.transaksi.status_transaksi, serviceDraft.transaksi.subtotal,
            serviceDraft.transaksi.diskon, serviceDraft.transaksi.total], ['proses', '290000.00', '10000.00', '280000.00']);
        assert.deepEqual(beforeServiceStock, { stok: 7, nilai: '400000.00', keluar: 0 });
        await payment(mixedId, '100000');
        const deposit = await record(mixedId);
        assert.equal(deposit.transaksi.status_pembayaran, 'sebagian');
        assert.equal(deposit.informasi_pembayaran.ringkasan.sisa_tagihan, '180000.00');
        assert.deepEqual(stock(data.oil), beforeServiceStock);
        const edit = { id_transaksi: mixedId, versi: deposit.versi, items: [{ id_detail: servicePart.id_detail, qty: 2 }] };
        const { kunci: editKey } = await request('/kunci', 201, { operasi: 'transaksi.ubah' });
        await request('/rekaman', 409, edit, editKey, 'PATCH');
        await mutate(mixedId, 'pemakaian', { pemakaian: [{ id_detail: servicePart.id_detail, jumlah: 3 }] });
        await mutate(mixedId, 'selesai');
        const serviceStock = { stok: 4, nilai: '240000.00', keluar: 1 };
        assert.deepEqual(stock(data.oil), serviceStock);
        const beforePartial = fixture('receipt-checksum');
        const partial = await read(mixed, 'Ganti Oli', 'OIL', 'Diskon</dt><dd>Rp10.000', 'Sebagian',
            'Sisa tagihan</dt><dd>Rp180.000', 'Transfer', '<dd>Rp100.000</dd>');
        assert.doesNotMatch(partial, /Kembalian/);
        assert.deepEqual(fixture('receipt-checksum'), beforePartial);
        const settlement = await payment(mixedId, '180000', '200000');
        assert.deepEqual([settlement.uang_diterima, settlement.kembalian], ['200000.00', '20000.00']);
        const completed = await record(mixedId);
        assert.deepEqual([completed.transaksi.status_transaksi, completed.transaksi.status_pembayaran,
            completed.informasi_pembayaran.ringkasan.total_pembayaran, completed.informasi_pembayaran.ringkasan.sisa_tagihan],
            ['selesai', 'lunas', '280000.00', '0.00']);
        const serviceCost = completed.items.reduce((sum, line) => sum + Number(line.total_hpp), 0);
        assert.equal(serviceCost, 160000);
        assert.equal(Number(completed.transaksi.total) - serviceCost, 120000);
        assert.equal(completed.pembayaran.reduce((sum, entry) => sum
            + (entry.metode === 'tunai' ? Number(entry.uang_diterima) - Number(entry.kembalian) : Number(entry.jumlah)), 0), 280000);
        assert.deepEqual(stock(data.oil), serviceStock);
        const paid = await read(mixed, 'Lunas', 'Sisa tagihan</dt><dd>Rp0', 'Tunai', 'Transfer', '<dd>Rp280.000</dd>',
            'Uang diterima</dt><dd>Rp200.000', 'Kembalian</dt><dd>Rp20.000');
        assert.equal((paid.match(/Kembalian<\/dt>/g) ?? []).length, 1);
        assert.equal(fixture('pos-price', data.oil, '99000.00'), 1);
        await read(mixed, 'thermal-receipt__amount">Rp80.000</span>');
        assert.equal(fixture('pos-price', data.oil, '80000.00'), 1);
        console.log('[PASS] Servis Rp280.000 dengan DP Rp100.000, HPP Rp160.000, pelunasan tunai dan kembalian Rp20.000. Nota memakai saldo terbaru.');

        const spareOnly = await finish(service([oil]));
        const spare = await read(spareOnly, 'Suku cadang · 1 ×', 'OIL', 'Sisa tagihan</dt><dd>Rp80.000');
        assert.doesNotMatch(spare, /Jasa ·|Rp50\.000/);

        const named = await finish(retail(data.customer, { tipe_diskon: 'persen', nilai_diskon: 25 }));
        const namedPaper = await read(named, 'Retail', 'Pelanggan</dt>', 'Diskon</dt><dd>Rp20.000', 'Sisa tagihan</dt><dd>Rp60.000');
        assert.doesNotMatch(namedPaper, /No\. polisi/);
        const anonymous = await finish(retail(undefined, { tipe_diskon: 'persen', nilai_diskon: 100 }));
        const zero = await read(anonymous, 'Retail', 'Lunas', 'Total tagihan</strong></dt><dd><strong>Rp0',
            'Total dibayar</dt>', '<dd>Rp0</dd>');
        assert.doesNotMatch(zero, /Pelanggan|No\. polisi|Tunai|Transfer|Kembalian/);
        assert.equal((await record(anonymous.id_transaksi)).pembayaran.length, 0);

        const cancelPart = fixture('cancellation-part', 'full');
        const canceled = await service([{ ...oil, id_sparepart: cancelPart, qty: 3 }]);
        const canceledId = canceled.id_transaksi;
        await payment(canceledId, '200000');
        const cancelLine = (await record(canceledId)).items[0];
        await mutate(canceledId, 'pemakaian', { pemakaian: [{ id_detail: cancelLine.id_detail, jumlah: 3 }] });
        const used = await record(canceledId);
        const origin = used.asal_retur.find((allocation) => allocation.harga_modal === '50000.00');
        assert.ok(origin);
        assert.equal(used.items[0].total_hpp, '160000.00');
        await mutate(canceledId, 'batal', { alasan: 'Alasan internal fixture', refund_disepakati: '150000',
            alokasi_asal: [{ id_alokasi_asal: origin.id_alokasi, jumlah: 1 }] });
        const canceledStock = { stok: 5, nilai: '290000.00', keluar: 1 };
        assert.deepEqual(stock(cancelPart), canceledStock);
        const agreed = await read(canceled, 'BATAL', 'Dibayar sebelum batal', 'Status bayar saat batal', 'Sebagian',
            'Disepakati</dt><dd>Rp150.000', 'Sudah direalisasikan</dt><dd>Rp0', 'Sisa kewajiban refund</dt><dd>Rp150.000');
        assert.doesNotMatch(agreed, /Sisa tagihan|Refund ·/);
        const refund = (id, amount, method) => write('/refund', 'refund', {
            id_transaksi: id, metode: method, jumlah: amount, konfirmasi: true,
        });
        await refund(canceledId, '100000', 'tunai');
        assert.equal((await record(canceledId)).ringkasan_refund.sisa_refund, '50000.00');
        await read(canceled, 'Refund · Tunai', 'Sudah direalisasikan</dt><dd>Rp100.000', 'Sisa kewajiban refund</dt><dd>Rp50.000');
        await refund(canceledId, '50000', 'transfer');
        const finalCancel = await record(canceledId);
        const refundSummary = finalCancel.ringkasan_refund;
        assert.equal(finalCancel.transaksi.status_transaksi, 'batal');
        assert.equal(finalCancel.informasi_pembayaran.ringkasan.sisa_tagihan, null);
        assert.deepEqual([refundSummary.refund_aktual, refundSummary.sisa_refund, refundSummary.dana_ditahan, refundSummary.kas_bersih],
            ['150000.00', '0.00', '50000.00', '50000.00']);
        const cancelCost = Number(finalCancel.items[0].total_hpp);
        assert.equal(cancelCost, 110000);
        assert.equal(Number(refundSummary.dana_ditahan) - cancelCost, -60000);
        assert.deepEqual(fixture('integration-totals', data.oil, mixedId, canceledId), {
            completed: 1, sales_total: '280000.00', hpp: '160000.00', margin: '120000.00',
            cash_out: '300000.00', cash_in: '280000.00', payment_rows: 2, schedule_rows: 0,
        });
        assert.deepEqual(stock(cancelPart), canceledStock);
        assert.equal(finalCancel.alokasi.at(-1).id_alokasi_asal, origin.id_alokasi);
        const reissued = await read(canceled, 'Refund · Tunai', 'Refund · Transfer', 'Disepakati</dt><dd>Rp150.000',
            'Sudah direalisasikan</dt><dd>Rp150.000', 'Sisa kewajiban refund</dt><dd>Rp0');
        assert.doesNotMatch(reissued, /Sisa tagihan|Kembalian/);
        const audit = fixture('payment-audit-probe', mixedId, canceledId);
        assert.ok(Object.values(audit.before).every((count) => count === 0), JSON.stringify(audit.before));
        assert.deepEqual(audit.altered, { ...audit.before, payment_status_mismatches: 1, refund_without_cancellation: 1,
            payment_tender_mismatches: 1, payment_before_transaction: 1, cancellation_ledger_mismatches: 1 });
        assert.deepEqual(audit.after, audit.before);
        console.log('[PASS] Pembatalan dengan retur FIFO asal: HPP Rp110.000, dana ditahan Rp50.000, refund Rp150.000 tuntas, selisih −Rp60.000.');
        console.log('[PASS] Audit mendeteksi selisih bruto, refund di luar pembatalan, data tunai, tanggal dan ledger pembatalan. Rollback memulihkan fixture.');

        const historicalCancel = await service([labor(data.odd, '105.51')]);
        const historicalId = historicalCancel.id_transaksi;
        fixture('pay', historicalId, '105.51');
        await mutate(historicalId, 'batal', { alasan: 'Alasan internal fixture', refund_disepakati: '105.51' });
        const historicalAgreed = await read(historicalCancel, 'BATAL', 'Dibayar sebelum batal', 'Status bayar saat batal', 'Lunas',
            'Disepakati</dt><dd>Rp105,51', 'Sudah direalisasikan</dt><dd>Rp0', 'Sisa kewajiban refund</dt><dd>Rp105,51',
            'Belum dibayarkan');
        assert.doesNotMatch(historicalAgreed, /Sisa tagihan|Refund ·/);
        await refund(historicalId, '105', 'tunai');
        const refunded = await read(historicalCancel, 'Refund · Tunai', 'Sudah direalisasikan</dt><dd>Rp105',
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
        await read(canceled, canceled.no_nota, 'Sisa kewajiban refund</dt><dd>Rp0');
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

                    await page.goto(base + detail(canceled.id_transaksi));
                    await page.getByRole('link', { name: 'Cetak Nota', exact: true }).click();
                    await page.waitForURL(base + preview(canceled.id_transaksi));
                    const canceledPaper = page.locator('.thermal-receipt');
                    await canceledPaper.getByText('BATAL', { exact: true }).waitFor();
                    assert.equal(await page.locator('#receipt-number').textContent(), canceled.no_nota);
                    assert.equal(await canceledPaper.getByText('Sisa tagihan', { exact: true }).count(), 0);
                    await print.click();
                    await print.click();
                    assert.equal(await page.evaluate(() => window.printCalls), 2);
                    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);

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

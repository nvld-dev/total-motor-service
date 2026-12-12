import assert from 'node:assert/strict';
import { setTimeout as delay } from 'node:timers/promises';

const api = '/api/transaksi';
const payments = api + '/pembayaran';
const operation = 'transaksi.pembayaran';
const detail = (id) => '/transaksi/detail?id_transaksi=' + id;
const modal = '#transaction-payment-dialog';
const paymentRoute = '**' + payments;

export async function paymentUiTests({ size, data, canceled, fixture, withPage, login, open, read, send, create, noOverflow, screenshot }) {
    const service = (page, qty = 2, id = data.labor, price = '50000.00') => create(page, {
        jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle,
        items: [{ tipe: 'jasa', id_jasa: id, qty, harga_dilihat: price }],
    });
    const retail = (page, discount, customer = null) => create(page, {
        jenis: 'retail', id_pelanggan: customer,
        items: [{ tipe: 'sparepart', id_sparepart: data.oil, qty: 3, harga_dilihat: '80000.00' }],
        ...(discount ? { tipe_diskon: 'nominal', nilai_diskon: '240000.00' } : {}),
    });
    const button = (page, name) => page.getByRole('button', { name, exact: true });
    const amount = (page) => page.locator('#payment-amount');
    const received = (page) => page.locator('#payment-received');
    const note = (page) => page.locator('#payment-note');
    const method = (page) => page.locator('#payment-method');
    const history = (page) => page.locator('.payment-history li');
    const recovery = (page) => page.locator('[data-transaction-recovery]');
    const menu = (page, receipt) => page.locator('[data-record]:visible').filter({ hasText: receipt })
        .locator('summary');
    const waitForText = (page, selector, value) => page.locator(selector).getByText(value, { exact: true }).waitFor();
    const count = async (locator, expected) => assert.equal(await locator.count(), expected);
    const show = async (page) => {
        await button(page, 'Catat Pembayaran').click();
        await page.locator(modal + '[open] #payment-amount:enabled').waitFor();
    };
    const go = (page, transaction) => open(page, detail(transaction.id_transaksi));
    const bill = async (page, id) => {
        const response = await send(page, payments + '?id_transaksi=' + id);
        assert.equal(response.status, 200);
        return response.data;
    };
    const issue = async (page, operasi) => {
        const response = await send(page, api + '/kunci', { operasi });
        assert.equal(response.status, 201);
        return response.data.kunci;
    };
    const transfer = async (page, id, jumlah) => {
        const response = await send(page, payments, { id_transaksi: id, metode: 'transfer', jumlah }, await issue(page, operation));
        assert.equal(response.status, 201, JSON.stringify(response.data));
    };
    const submit = (page) => page.locator('[data-payment-submit]');
    const success = (page, control = 'Simpan Pembayaran') => Promise.all([
        page.waitForEvent('domcontentloaded'), button(page, control).click(),
    ]).then(() => page.getByText('Pembayaran berhasil dicatat.', { exact: true }).waitFor());
    const fillCash = async (page, nominal, tendered) => {
        await amount(page).fill(nominal);
        await received(page).fill(tendered);
    };
    const settle = async (page) => {
        await method(page).selectOption('transfer');
        await button(page, 'Bayar Lunas').click();
        await success(page);
    };
    const listAction = async (page, receipt, allowed) => {
        await open(page, '/transaksi');
        await page.locator('#transaction-search').fill(receipt);
        await page.locator('#transaction-search').press('Enter');
        await page.locator('[data-page-summary]').getByText(/1–1 dari 1 transaksi/).waitFor();
        await menu(page, receipt).click();
        await count(page.getByRole('link', { name: 'Catat Pembayaran', exact: true }), Number(allowed));
    };
    const cashRecord = async (page, id, paid, change) => {
        const view = await bill(page, id);
        assert.equal(view.riwayat.at(-1).jumlah, paid);
        assert.equal(view.riwayat.at(-1).kembalian, change);
        return view.ringkasan;
    };

    let sample;
    for (const [width, height] of size) {
        for (const theme of ['light', 'dark']) {
            await withPage({ width, height }, theme, async (page) => {
                sample ??= await service(page, 10);
                await listAction(page, sample.hasil.no_nota, true);
                await page.getByRole('link', { name: 'Catat Pembayaran', exact: true }).click();
                await page.locator(modal + '[open] #payment-amount:enabled').waitFor();
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                await noOverflow(page, width);
                await fillCash(page, '200.000', '250.000');
                await waitForText(page, '[data-payment-change-row]', 'Rp50.000');
                await waitForText(page, '.payment-preview', 'Rp300.000');
                await waitForText(page, '.payment-preview', 'Sebagian');
                assert.equal(await amount(page).evaluate((element) => {
                    element.focus();
                    return getComputedStyle(element).borderTopWidth;
                }), '1px');
                const dialogFits = () => page.locator(modal).evaluate((element) => {
                    const box = element.getBoundingClientRect();
                    return box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= visualViewport.height + visualViewport.offsetTop;
                });
                assert.equal(await dialogFits(), true);
                if (width === 390) {
                    await page.setViewportSize({ width, height: 430 });
                    await note(page).focus();
                    await page.waitForFunction(() => document.querySelector('#transaction-payment-dialog').getBoundingClientRect().bottom <= 430);
                    assert.equal(await submit(page).isVisible(), true);
                    await page.setViewportSize({ width, height });
                }
                const close = button(page, 'Tutup dialog');
                await close.focus();
                await page.keyboard.press('Shift+Tab');
                assert.equal(await submit(page).evaluate((element) => document.activeElement === element), true);
                await screenshot(page, 'tunai-' + width + '-' + theme);
                await method(page).selectOption('transfer');
                assert.equal(await received(page).isVisible(), false);
                assert.equal(await page.locator('[data-payment-change-row]').isVisible(), false);
                await screenshot(page, 'transfer-' + width + '-' + theme);
                await page.keyboard.press('Escape');
                assert.equal(await page.locator(modal).isVisible(), false);
                await page.locator('[data-payment-open]:focus').waitFor();
            });
        }
    }
    console.log('[PASS] Chrome 1440×1024, 1366×768, 768×1024, 390×844 Light/Dark; menu, modal, format, preview, keyboard, viewport diperkecil dan fokus');

    await withPage({ width: 1366, height: 768 }, 'light', async (page) => {
        const sale = await service(page, 10);
        const id = sale.id_transaksi;
        await go(page, sale);
        const before = await read(page, id);
        await show(page);
        for (const invalid of ['', '0', '-200', '10000000000000', '9.999.999.999.999,50', '500.001']) {
            await fillCash(page, invalid, '200.000');
            await submit(page).click();
            assert.equal(await amount(page).getAttribute('aria-invalid'), 'true');
            assert.equal(await amount(page).inputValue(), invalid);
        }
        await fillCash(page, '200.000', '199.999');
        await submit(page).click();
        assert.equal(await received(page).getAttribute('aria-invalid'), 'true');
        assert.equal(await received(page).inputValue(), '199.999');
        await method(page).selectOption('transfer');
        await method(page).selectOption('tunai');
        assert.equal(await received(page).inputValue(), '199.999');
        await fillCash(page, '200.000', '200.000');
        await note(page).fill('DP dummy');
        let posts = 0;
        await page.route(paymentRoute, async (route) => {
            posts++;
            await delay(200);
            await route.continue();
        });
        const dpPost = page.waitForResponse((response) => response.url().endsWith(payments) && response.request().method() === 'POST');
        await page.waitForFunction(() => !document.querySelector('[data-payment-submit]').disabled);
        await Promise.all([page.waitForEvent('domcontentloaded'), submit(page).evaluate((element) => { element.click(); element.click(); })]);
        assert.equal((await dpPost).status(), 201);
        await page.unroute(paymentRoute);
        assert.equal(posts, 1);
        await page.getByText('Pembayaran berhasil dicatat.', { exact: true }).waitFor();
        await history(page).getByText('DP dummy', { exact: true }).waitFor();
        await waitForText(page, '#pembayaran', 'Sebagian');
        await waitForText(page, '#pembayaran > dl', 'Rp300.000');
        assert.equal(await page.getByRole('link', { name: 'Edit Transaksi' }).count(), 0);
        assert.equal(await history(page).count(), 1);
        const partial = await read(page, id);
        assert.deepEqual(partial.transaksi, { ...before.transaksi, status_pembayaran: 'sebagian' });
        assert.deepEqual(partial.items, before.items);
        assert.deepEqual(partial.alokasi, before.alokasi);
        await show(page);
        await button(page, 'Bayar Lunas').click();
        assert.equal(await amount(page).inputValue(), '300.000');
        await received(page).fill('350.000');
        await waitForText(page, '[data-payment-change-row]', 'Rp50.000');
        await success(page);
        await count(history(page), 2);
        await history(page).last().getByText('Rp50.000', { exact: true }).waitFor();
        await waitForText(page, '#pembayaran', 'Lunas');
        await waitForText(page, '#pembayaran > dl', 'Rp0');
        await count(button(page, 'Catat Pembayaran'), 0);
        assert.equal((await cashRecord(page, id, '300000.00', '50000.00')).sisa_tagihan, '0.00');
        await screenshot(page, 'pelunasan-tunai');
        await listAction(page, sale.hasil.no_nota, false);
        await page.locator('[data-record]:visible').filter({ hasText: sale.hasil.no_nota }).getByText('Lunas', { exact: true }).waitFor();
    });
    console.log('[PASS] UI DP Rp200.000, pelunasan Rp300.000 dari Rp350.000, kembalian Rp50.000, submit ganda satu HTTP 201, status daftar/detail dan edit terkunci');

    await withPage({ width: 768, height: 1024 }, 'dark', async (page, context) => {
        const sale = await service(page);
        const id = sale.id_transaksi;
        await go(page, sale);
        await button(page, 'Selesaikan Transaksi').click();
        await page.locator('#transaction-complete-dialog input[type=checkbox]').check();
        await Promise.all([page.waitForEvent('domcontentloaded'), button(page, 'Konfirmasi Selesai').click()]);
        await show(page);
        await fillCash(page, '25.000', '30.000');
        await note(page).fill('Percobaan konflik');
        const peer = await context.newPage();
        await open(peer, detail(id));
        await transfer(peer, id, '20000.00');
        const conflict = page.waitForResponse((response) => response.url().endsWith(payments) && response.status() === 409);
        await submit(page).click();
        await conflict;
        await waitForText(page, '[data-payment-value="sisa_tagihan"]', 'Rp80.000');
        await page.getByText('Sisa tagihan telah berubah.', { exact: false }).waitFor();
        assert.equal(await amount(page).inputValue(), '25.000');
        assert.equal(await received(page).inputValue(), '30.000');
        assert.equal(await note(page).inputValue(), 'Percobaan konflik');
        const cash = await bill(page, id);
        assert.equal(cash.riwayat.length, 1);
        await success(page);
        await show(page);
        await settle(page);
        await count(history(page), 3);
        const result = await read(page, id);
        assert.equal(result.transaksi.status_transaksi, 'selesai');
        assert.equal(result.transaksi.status_pembayaran, 'lunas');
        const odd = await service(page, 1, data.odd, '105.51');
        await transfer(page, odd.id_transaksi, '105.00');
        await go(page, odd);
        await waitForText(page, '#pembayaran', 'Rp0,51');
        await waitForText(page, '#pembayaran', 'Sebagian');
        await page.getByText(/Sisa tagihan pecahan kurang dari satu rupiah/).waitFor();
        await count(button(page, 'Catat Pembayaran'), 0);
        await listAction(page, odd.hasil.no_nota, false);
        const closed = await service(page);
        await go(page, closed);
        await show(page);
        await fillCash(page, '30.000', '30.000');
        await transfer(peer, closed.id_transaksi, '100000.00');
        await submit(page).click();
        await waitForText(page, '[data-payment-value="sisa_tagihan"]', 'Rp0');
        assert.equal(await submit(page).isDisabled(), true);
        assert.equal(await amount(page).inputValue(), '30.000');
        await open(page, detail(canceled));
        await waitForText(page, '[data-transaction-detail]', 'Batal');
        await count(button(page, 'Catat Pembayaran'), 0);
    });
    console.log('[PASS] Validasi inline, pergantian metode, saldo bersaing dan pelunasan oleh request lain, transaksi Selesai dan Batal, saldo historis Rp0,51');

    await withPage({ width: 390, height: 844 }, 'dark', async (page, context) => {
        const sale = await service(page, 10);
        const id = sale.id_transaksi;
        await go(page, sale);
        await show(page);
        await fillCash(page, '200.000', '200.000');
        await note(page).fill('Keterangan pemulihan dummy');
        let original;
        let key;
        let captured;
        const arrived = new Promise((resolve) => { captured = resolve; });
        const drop = async (route) => {
            original = route.request().postDataJSON();
            key = route.request().headers()['idempotency-key'];
            const response = await route.fetch();
            assert.equal(response.status(), 201);
            await route.abort();
            captured();
        };
        await page.route(paymentRoute, drop);
        await submit(page).click();
        await arrived;
        await recovery(page).waitFor();
        await page.unroute(paymentRoute, drop);
        assert.equal(await page.evaluate(() => Object.values(sessionStorage).some((value) => value.includes('Keterangan pemulihan dummy'))), false);
        const peer = await context.newPage();
        await open(peer, detail(id));
        await transfer(peer, id, '300000.00');
        await context.clearCookies();
        const expired = page.waitForResponse((response) => response.url().endsWith('/kunci/status') && response.status() === 401);
        await button(page, 'Periksa Hasil').click();
        await expired;
        await recovery(page).getByText(/Sesi berakhir/).waitFor();
        await page.reload();
        await login(page);
        await go(page, sale);
        await recovery(page).waitFor();
        await page.locator('#recovery-payment-note').fill('Keterangan berbeda');
        await button(page, 'Coba Lagi dengan Kunci Sama').click();
        await recovery(page).getByText(/Isi kembali keterangan pembayaran yang sama/).waitFor();
        assert.equal((await bill(page, id)).riwayat.length, 2);
        await page.locator('#recovery-payment-note').fill('Keterangan pemulihan dummy');
        await page.route(paymentRoute, async (route) => {
            assert.equal(route.request().headers()['idempotency-key'], key);
            assert.deepEqual(route.request().postDataJSON(), original);
            await route.continue();
        });
        const replay = page.waitForResponse((response) => response.url().endsWith(payments) && response.request().method() === 'POST');
        await success(page, 'Coba Lagi dengan Kunci Sama');
        assert.equal((await replay).status(), 200);
        await page.unroute(paymentRoute);
        await waitForText(page, '#pembayaran', 'Lunas');
        await waitForText(page, '#pembayaran > dl', 'Rp0');
        await count(history(page), 2);
        await count(button(page, 'Catat Pembayaran'), 0);

        const slow = await service(page);
        await go(page, slow);
        await show(page);
        await fillCash(page, '25.000', '25.000');
        const held = [];
        const hold = async (route) => { held.push(route); };
        await page.route(paymentRoute, hold);
        await submit(page).click();
        await recovery(page).waitFor({ timeout: 16000 });
        assert.equal(held.length, 1);
        await held[0].abort().catch(() => {});
        await page.unroute(paymentRoute, hold);
        await button(page, 'Periksa Hasil').click();
        await recovery(page).getByText(/Server belum mencatat hasil/).waitFor();
        await screenshot(page, 'pemulihan-timeout');
        await page.route(paymentRoute, drop);
        await button(page, 'Coba Lagi dengan Kunci Sama').click();
        await page.waitForFunction(() => document.querySelector('[data-recovery-message]').textContent.includes('Koneksi'));
        await page.unroute(paymentRoute, drop);
        await page.reload();
        await success(page, 'Periksa Hasil');
        await count(history(page), 1);
        assert.equal((await bill(page, slow.id_transaksi)).ringkasan.sisa_tagihan, '75000.00');
    });
    console.log('[PASS] Timeout asli, respons putus setelah commit, reload/login ulang, Periksa Hasil, konflik isi, replay HTTP 200 dengan saldo terbaru dan tanpa baris ganda');

    await withPage({ width: 1440, height: 1024 }, 'light', async (page) => {
        const sale = await retail(page, false);
        const id = sale.id_transaksi;
        await go(page, sale);
        await count(button(page, 'Serahkan Barang'), 0);
        const stockBefore = fixture('stock', data.oil);
        const initial = await read(page, id);
        await show(page);
        await method(page).selectOption('transfer');
        await amount(page).fill('100.000');
        await success(page);
        await count(button(page, 'Serahkan Barang'), 0);
        await show(page);
        await settle(page);
        const paid = await read(page, id);
        assert.deepEqual(paid.transaksi, { ...initial.transaksi, status_pembayaran: 'lunas' });
        assert.deepEqual(paid.items, initial.items);
        assert.deepEqual(paid.alokasi, []);
        assert.deepEqual(fixture('stock', data.oil), stockBefore);
        const handover = async () => {
            await button(page, 'Serahkan Barang').click();
            const dialog = page.locator('#transaction-complete-dialog');
            await dialog.locator('input[type=checkbox]').check();
            await Promise.all([page.waitForEvent('domcontentloaded'), button(page, 'Konfirmasi Selesai').click()]);
        };
        await handover();
        const finished = await read(page, id);
        assert.equal(finished.transaksi.status_transaksi, 'selesai');
        assert.equal(finished.items[0].total_hpp, '160000.00');
        assert.deepEqual(fixture('stock', data.oil), { stok: 4, nilai: '240000.00', keluar: 1 });
        const zero = await retail(page, true);
        await go(page, zero);
        await page.getByText('Total Rp0. Status Lunas otomatis.', { exact: true }).waitFor();
        await count(button(page, 'Catat Pembayaran'), 0);
        await handover();
        assert.equal((await read(page, zero.id_transaksi)).transaksi.status_transaksi, 'selesai');
        assert.equal((await bill(page, zero.id_transaksi)).riwayat.length, 0);
        const registered = await create(page, { jenis: 'retail', id_pelanggan: data.customer,
            items: [{ tipe: 'sparepart', id_sparepart: data.oil, qty: 1, harga_dilihat: '80000.00' }] });
        await go(page, registered);
        await handover();
        assert.equal((await read(page, registered.id_transaksi)).transaksi.status_pembayaran, 'belum_bayar');
    });
    console.log('[PASS] Retail anonim Proses, DP, pelunasan, konfirmasi terpisah dan FIFO; Rp0 tanpa pembayaran; retail berpelanggan dapat selesai dengan piutang');
}

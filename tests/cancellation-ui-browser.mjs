import assert from 'node:assert/strict';

const api = '/api/transaksi';
const url = (id) => '/transaksi/detail?id_transaksi=' + id;
const cancelDialog = '#transaction-cancel-dialog';
const refundDialog = '#transaction-refund-dialog';

export async function cancellationUiTests({ size, data, fixture, withPage, open, read, send, create, noOverflow, screenshot }) {
    const button = (scope, name) => scope.getByRole('button', { name, exact: true });
    const field = (page, id) => page.locator(id);
    const cancelModal = (page) => page.locator(cancelDialog);
    const refundModal = (page) => page.locator(refundDialog);
    const text = (scope, value) => scope.getByText(value, { exact: true }).first().waitFor();
    const go = (page, record) => open(page, url(record.id_transaksi));
    const alert = (modal) => modal.locator('[data-adjustment-error]');
    const note = (modal) => modal.locator('textarea');
    const success = async (page, control, message) => {
        await Promise.all([page.waitForEvent('domcontentloaded'), control.click()]);
        await text(page, message);
    };
    async function write(page, route, operation, payload, expected) {
        const issue = await send(page, api + '/kunci', { operasi: 'transaksi.' + operation });
        assert.equal(issue.status, 201);
        const response = await send(page, api + '/' + route, payload, issue.data.kunci);
        assert.equal(response.status, expected, JSON.stringify(response.data));
        return response.data;
    }
    const charge = (page, id, jumlah) => write(page, 'pembayaran', 'pembayaran', { id_transaksi: id, metode: 'transfer', jumlah }, 201);
    const refundApi = (page, id, jumlah) => write(page, 'refund', 'refund', { id_transaksi: id, metode: 'transfer', jumlah, konfirmasi: true }, 201);
    const make = (page, items) => create(page, { jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle, items });
    const labor = { tipe: 'jasa', id_jasa: data.labor, qty: 6, harga_dilihat: 50000 };
    const fresh = async (page, sale, extra) => ({ id_transaksi: sale.id_transaksi, versi: (await read(page, sale.id_transaksi)).versi,
        konfirmasi: true, ...extra });
    const report = async (page, modal, width) => {
        await noOverflow(page, width);
        assert.equal(await modal.evaluate((dialog) => {
            const box = dialog.getBoundingClientRect();
            return box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= visualViewport.height + 1
                && dialog.querySelector('.dialog-body').scrollWidth <= dialog.querySelector('.dialog-body').clientWidth;
        }), true);
    };
    let pendingSale;
    let cancelledSale;
    for (const [width, height] of size) {
        for (const theme of ['light', 'dark']) {
            await withPage({ width, height }, theme, async (page) => {
                if (!pendingSale) {
                    pendingSale = await make(page, [{ tipe: 'sparepart', id_sparepart: data.oil, qty: 3, harga_dilihat: 80000 }]);
                    const id = pendingSale.id_transaksi;
                    const item = (await read(page, id)).items[0];
                    await write(page, 'pemakaian', 'pemakaian', await fresh(page, pendingSale, {
                        pemakaian: [{ id_detail: item.id_detail, jumlah: 3 }],
                    }), 200);
                    await charge(page, id, 200000);
                    cancelledSale = await make(page, [labor]);
                    await charge(page, cancelledSale.id_transaksi, 200000);
                    await write(page, 'batal', 'batal', await fresh(page, cancelledSale, {
                        alasan: 'Fixture ringkasan', refund_disepakati: 150000,
                    }), 200);
                    await refundApi(page, cancelledSale.id_transaksi, 100000);
                }
                await open(page, '/transaksi');
                await page.locator('#transaction-search').fill(pendingSale.hasil.no_nota);
                await page.locator('#transaction-search').press('Enter');
                await page.locator('[data-page-summary]').getByText(/1–1 dari 1 transaksi/).waitFor();
                await page.locator('[data-record]:visible summary').click();
                await page.getByRole('link', { name: 'Batalkan Transaksi', exact: true }).click();
                const modal = cancelModal(page);
                await modal.locator('fieldset:enabled').waitFor();
                assert.equal(await page.locator('html').getAttribute('data-theme'), theme);
                assert.equal(await modal.locator('[data-origin]').count(), 2);
                assert.deepEqual(await modal.locator('[data-origin]').evaluateAll((inputs) => inputs.map((input) => input.value)), ['', '']);
                await modal.locator('[data-origin]').first().fill('1');
                await field(page, '#cancel-agreement').fill('150.000');
                await text(modal, 'Rp110.000');
                await text(modal.locator('[data-adjustment-remaining]'), 'Rp150.000');
                await text(modal, 'Barang yang tetap tercatat 2 unit');
                await report(page, modal, width);
                await screenshot(page, 'pembatalan-' + width + '-' + theme);
                await page.keyboard.press('Escape');
                await modal.waitFor({ state: 'hidden' });
                await page.locator('[data-adjustment-open="cancel"]:focus').waitFor();
                await go(page, cancelledSale);
                await text(page, 'Ringkasan Refund');
                await text(page.locator('[data-refund-summary="sisa_refund"]'), 'Rp50.000');
                await text(page.locator('.payment-history'), 'Pembayaran · Transfer');
                await text(page.locator('.payment-history-refund'), 'Refund · Transfer');
                assert.equal(await button(page, 'Catat Pembayaran').count(), 0);
                assert.equal(await button(page, 'Batalkan Transaksi').count(), 0);
                await button(page, 'Catat Refund').click();
                const active = refundModal(page);
                await active.locator('fieldset:enabled').waitFor();
                await button(active, 'Isi Seluruh Sisa').click();
                assert.equal(await field(page, '#refund-amount').inputValue(), '50.000');
                await text(active.locator('[data-adjustment-remaining]'), 'Rp0');
                if (width === 390) {
                    await page.setViewportSize({ width, height: 430 });
                    await note(active).focus();
                    await page.waitForFunction(() => document.querySelector('#transaction-refund-dialog').getBoundingClientRect().bottom <= 431);
                    await page.setViewportSize({ width, height });
                }
                await report(page, active, width);
                await screenshot(page, 'refund-' + width + '-' + theme);
            });
        }
    }
    console.log('[PASS] Chrome 1440×1024, 1366×768, 768×1024 dan 390×844 Light/Dark, aksi daftar, alokasi asal, saldo, preview, riwayat dan fokus');

    await withPage({ width: 1366, height: 768 }, 'light', async (page) => {
        const part = fixture('cancellation-part', 'browser');
        const sale = await make(page, [{ tipe: 'sparepart', id_sparepart: part, qty: 3, harga_dilihat: 80000 }]);
        const item = (await read(page, sale.id_transaksi)).items[0];
        await write(page, 'pemakaian', 'pemakaian', await fresh(page, sale, { pemakaian: [{ id_detail: item.id_detail, jumlah: 2 }] }), 200);
        await go(page, sale);
        await button(page, 'Koreksi Tambah Pemakaian').click();
        const correction = page.locator('#transaction-increase-dialog');
        await correction.locator('fieldset:enabled').waitFor();
        await field(page, '#correct-quantity').fill('1');
        await note(correction).fill('Fixture koreksi browser');
        await correction.locator('[name="sesuaikan_tagihan"]').check();
        await correction.locator('[name="konfirmasi"]').check();
        await success(page, button(correction, 'Simpan Koreksi'), 'Koreksi pemakaian berhasil dicatat.');
        await text(page, 'Riwayat Koreksi Tagihan');
        assert.equal((await read(page, sale.id_transaksi)).items[0].total_hpp, '160000.00');
        await charge(page, sale.id_transaksi, 150000);
        await button(page, 'Batalkan Transaksi').click();
        const modal = cancelModal(page);
        await modal.locator('fieldset:enabled').waitFor();
        await note(modal).fill('Alasan fixture pemulihan');
        await modal.locator('[data-origin]').first().fill('1');
        await field(page, '#cancel-agreement').fill('100.000');
        await button(modal, 'Konfirmasi Pembatalan').click();
        await text(alert(modal), 'Centang konfirmasi sebelum menyimpan.');
        await charge(page, sale.id_transaksi, 50000);
        await modal.locator('[name="konfirmasi"]').check();
        await button(modal, 'Konfirmasi Pembatalan').click();
        await alert(modal).getByText(/Transaksi telah berubah/).waitFor();
        await modal.locator('fieldset:enabled').waitFor();
        assert.equal(await note(modal).inputValue(), 'Alasan fixture pemulihan');
        assert.equal(await modal.locator('[data-origin]').first().inputValue(), '1');
        assert.equal(await field(page, '#cancel-agreement').inputValue(), '100.000');
        await modal.locator('[name="konfirmasi"]').check();
        let cancellationKey;
        await page.route('**' + api + '/batal', async (route) => {
            cancellationKey = route.request().headers()['idempotency-key'];
            assert.equal((await route.fetch()).status(), 200);
            await route.abort();
        }, { times: 1 });
        await button(modal, 'Konfirmasi Pembatalan').click();
        const recovery = page.locator('[data-transaction-recovery]');
        await recovery.getByText(/Koneksi ke server terputus/).waitFor();
        assert.match(cancellationKey, /^[0-9a-f]{64}$/);
        assert.equal(await page.evaluate(() => Object.values(sessionStorage).some((value) => value.includes('Alasan fixture pemulihan'))), false);
        await page.reload();
        await success(page, button(recovery, 'Periksa Hasil'), 'Transaksi berhasil dibatalkan.');
        await text(page.locator('[data-refund-summary="sisa_refund"]'), 'Rp100.000');
        assert.equal((await read(page, sale.id_transaksi)).alokasi.filter((row) => row.jenis === 'pengembalian').length, 1);

        await page.route('**/api/transaksi/rekaman?**tampilan=1', (route) => route.abort(), { times: 1 });
        await button(page, 'Catat Refund').click();
        const active = refundModal(page);
        await text(alert(active), 'Koneksi ke server terputus. Coba lagi.');
        await button(active, 'Muat Data Terbaru').click();
        await active.locator('fieldset:enabled').waitFor();
        await field(page, '#refund-amount').fill('30.000');
        await note(active).fill('Keterangan fixture');
        await refundApi(page, sale.id_transaksi, 10000);
        await active.locator('[name="konfirmasi"]').check();
        await button(active, 'Simpan Refund').click();
        await alert(active).getByText(/Kewajiban refund telah berubah/).waitFor();
        await active.locator('fieldset:enabled').waitFor();
        assert.equal(await field(page, '#refund-amount').inputValue(), '30.000');
        assert.equal(await note(active).inputValue(), 'Keterangan fixture');
        await active.locator('[name="konfirmasi"]').check();
        let refundKey;
        await page.route('**' + api + '/refund', async (route) => {
            refundKey = route.request().headers()['idempotency-key'];
            assert.equal((await route.fetch()).status(), 201);
            await route.abort();
        }, { times: 1 });
        await button(active, 'Simpan Refund').click();
        await recovery.getByText(/Koneksi ke server terputus/).waitFor();
        await refundApi(page, sale.id_transaksi, 20000);
        await page.route('**' + api + '/refund', async (route) => {
            assert.equal(route.request().headers()['idempotency-key'], refundKey);
            await route.continue();
        }, { times: 1 });
        await success(page, button(recovery, 'Coba Lagi dengan Kunci Sama'), 'Refund berhasil dicatat.');
        await text(page.locator('[data-refund-summary="sisa_refund"]'), 'Rp40.000');
        assert.equal(await page.locator('.payment-history-refund').count(), 3);
        await screenshot(page, 'ringkasan-setelah-replay');
    });
    console.log('[PASS] Koreksi dan riwayat, konfirmasi wajib, konflik mempertahankan isian, respons terputus setelah commit, replay dengan saldo server terbaru');
}

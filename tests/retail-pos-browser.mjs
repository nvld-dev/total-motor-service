import assert from 'node:assert/strict';
import { setTimeout as delay } from 'node:timers/promises';

const pos = '/transaksi/retail/baru';
const detail = (id) => '/transaksi/detail?id_transaksi=' + id;
const edit = (id) => '/transaksi/retail/edit?id_transaksi=' + id;

export async function retailPosTests({ size, data, fixture, prefix, withPage, login, open, read, choose, summary,
    noOverflow, nextDetail, currentId, savePos, screenshot }) {
    const filterCode = fixture('retail-filter');
    const oilCode = prefix + 'OIL';
    const scan = async (page, code) => {
        const input = page.locator('#pos-barcode');
        await input.fill(code);
        await input.press('Enter');
    };
    let registered;
    for (const [width, height] of size) {
        for (const theme of ['light', 'dark']) {
            await withPage({ width, height }, theme, async (page) => {
                await open(page, '/transaksi');
                const create = width < 1024 ? page.locator('.bottom-navigation') : page.locator('main');
                await create.getByRole('link', { name: 'Transaksi Baru', exact: true }).first().click();
                await noOverflow(page, width);
                await page.getByRole('link', { name: 'Transaksi Servis' }).waitFor();
                await page.getByRole('link', { name: 'Transaksi Retail' }).click();
                await page.locator('[data-pos-save]:enabled').waitFor();
                assert.equal(new URL(page.url()).pathname, pos);
                assert.equal(await page.locator('#pos-vehicle,#pos-item-type').count(), 0);
                await choose(page, 'pos-customer', prefix + 'Pelanggan', true);
                await scan(page, ' ' + oilCode.toLowerCase() + ' ');
                await scan(page, oilCode);
                await page.locator('#pos-barcode').fill(filterCode);
                await page.locator('[data-scan]').click();
                await summary(page, 'subtotal', 'Rp200.000');
                assert.equal(await page.locator('#pos-barcode').evaluate((el) => el === document.activeElement && !el.value), true);
                await page.locator('#pos-discount-type').selectOption('nominal');
                await page.locator('#pos-discount-value').fill('10.000');
                await summary(page, 'total', 'Rp190.000');
                await page.locator('#pos-discount-type').selectOption('persen');
                await page.locator('#pos-discount-value').fill('10');
                await summary(page, 'discount', 'Rp20.000');
                await summary(page, 'total', 'Rp180.000');
                await noOverflow(page, width);
                await screenshot(page, 'retail-' + width + '-' + theme);
                fixture('pos-price', data.oil, 81000);
                await savePos(page).click();
                const conflict = page.locator('#transaction-price-conflict');
                await conflict.getByText(/Subtotal Rp200.000 → Rp202.000. Total Rp180.000 → Rp181.800/).waitFor();
                const conflictBox = await conflict.boundingBox();
                assert.ok(conflictBox.x >= 0 && conflictBox.y >= 0 && conflictBox.x + conflictBox.width <= width
                    && conflictBox.y + conflictBox.height <= height);
                await page.keyboard.press('Escape');
                assert.equal(await page.locator('[data-quantity]').first().inputValue(), '2');
                fixture('pos-price', data.oil, 80000);
                if (!registered) {
                    await page.locator('[data-remove-line]').last().click();
                    await page.locator('#pos-discount-type').selectOption('');
                    await scan(page, oilCode);
                    await summary(page, 'total', 'Rp240.000');
                    await Promise.all([nextDetail(page), savePos(page).click()]);
                    registered = currentId(page);
                    const record = await read(page, registered);
                    assert.equal(record.transaksi.id_pelanggan, data.customer);
                    assert.equal(record.transaksi.id_kendaraan, null);
                    assert.equal(record.items[0].total_hpp, '0.00');
                    assert.deepEqual(record.alokasi, []);
                } else await open(page, detail(registered));
                assert.equal(await page.getByText('Nomor polisi', { exact: true }).count(), 0);
                await page.getByRole('button', { name: 'Serahkan Barang' }).click();
                const dialog = page.locator('#transaction-complete-dialog');
                await dialog.locator('[data-stock-loading]').waitFor({ state: 'hidden' });
                await dialog.getByText('Belum Bayar', { exact: true }).waitFor();
                await dialog.getByText('Rp240.000', { exact: true }).waitFor();
                assert.equal(await dialog.locator('[data-detail-id]').inputValue(), '3');
                await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
                await dialog.getByText('Konfirmasi bahwa barang benar-benar diserahkan.').waitFor();
                const box = await dialog.boundingBox();
                assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= width && box.y + box.height <= height);
                await noOverflow(page, width);
                await screenshot(page, 'penyerahan-' + width + '-' + theme);
                assert.deepEqual(fixture('stock', data.oil), { stok: 7, nilai: '400000.00', keluar: 0 });
            });
            console.log('[PASS] Retail, navigasi, keranjang, diskon, detail dan dialog serah ' + width + '×' + height + ' ' + theme);
        }
    }

    await withPage({ width: 390, height: 844 }, 'dark', async (page, context) => {
        await open(page, pos);
        await savePos(page).click();
        await page.getByText('Tambahkan minimal satu item.').waitFor();
        for (const [invalid, message] of [[prefix + 'OI', 'tidak ditemukan'], [prefix + 'INACTIVE', 'nonaktif'],
            [filterCode.slice(2), 'tidak ditemukan'], ['<b>SKU</b>', 'tidak ditemukan']]) {
            await scan(page, invalid);
            await page.locator('[data-scan-errors]').getByText(new RegExp(message)).waitFor();
            assert.equal(await page.locator('[data-scan-errors] b,[data-quantity]').count(), 0);
        }
        const calls = [];
        let inFlight = 0;
        await page.route('**/api/transaksi/pilihan', async (route) => {
            const code = route.request().postDataJSON().kode_sparepart;
            if (code) {
                calls.push(code);
                assert.equal(++inFlight, 1);
                if (calls.length === 1) {
                    await delay(500);
                    assert.equal((await route.fetch()).status(), 200);
                }
                const response = await route.fetch();
                inFlight--;
                await route.fulfill({ response });
                return;
            }
            await route.continue();
        });
        await scan(page, oilCode);
        await scan(page, filterCode);
        await scan(page, oilCode);
        assert.ok(await savePos(page).isDisabled());
        await summary(page, 'total', 'Rp200.000');
        assert.deepEqual(calls, [oilCode, filterCode, oilCode]);
        assert.equal(await page.locator('[data-quantity]').first().inputValue(), '2');
        for (const qty of ['0', '-1', '1.5']) {
            await page.locator('[data-quantity]').first().fill(qty);
            await page.getByText('Gunakan kuantitas berupa bilangan bulat positif.').waitFor();
        }
        await page.locator('[data-quantity]').first().fill('8');
        await page.locator('[data-stock-shortage]').getByText(/Jumlah melebihi stok/).waitFor();
        await page.locator('[data-quantity]').first().fill('2');
        await choose(page, 'pos-customer', prefix + 'Pelanggan');
        await page.locator('[data-clear-customer]').click();
        const before = fixture('pos-counts');
        await page.route('**/api/transaksi', async (route) => {
            assert.equal((await route.fetch()).status(), 201);
            await route.abort('connectionreset');
        }, { times: 1 });
        await savePos(page).evaluate((el) => { el.click(); el.click(); });
        await page.getByText('Hasil operasi belum diketahui').waitFor();
        await page.reload();
        await context.clearCookies();
        await login(page);
        await open(page, pos);
        await summary(page, 'total', 'Rp200.000');
        await Promise.all([nextDetail(page), page.getByRole('button', { name: 'Periksa Hasil' }).click()]);
        const anon = currentId(page);
        const saved = await read(page, anon);
        assert.match(saved.transaksi.no_nota, /^TMS-\d{8}-\d+$/);
        assert.equal(saved.transaksi.id_pelanggan, null);
        assert.equal(saved.transaksi.status_transaksi, 'proses');
        assert.deepEqual(saved.pembayaran, []);
        assert.equal(fixture('pos-counts').transaksi, before.transaksi + 1);
        assert.equal(fixture('pos-counts').jadwal_servis, before.jadwal_servis);
        await page.getByText(/memerlukan bukti pelunasan aktual/).waitFor();
        assert.equal(await page.locator('[data-stock-operation]').count(), 0);
        await open(page, edit(anon));
        await page.locator('[data-remove-line]').last().click();
        await choose(page, 'pos-item', oilCode, true);
        await page.locator('#pos-discount-type').selectOption('persen');
        await page.locator('#pos-discount-value').fill('10');
        fixture('pos-price', data.oil, 90000);
        await savePos(page).click();
        const conflict = page.locator('#transaction-price-conflict');
        await conflict.getByText(/Subtotal Rp240.000 → Rp250.000. Total Rp216.000 → Rp225.000/).waitFor();
        await screenshot(page, 'konflik-retail-390-dark');
        await conflict.getByRole('button', { name: 'Gunakan Harga Terbaru' }).click();
        await summary(page, 'total', 'Rp225.000');
        assert.equal((await read(page, anon)).transaksi.total, '200000.00');
        await Promise.all([nextDetail(page), savePos(page).click()]);
        const changed = await read(page, anon);
        assert.equal(changed.items[0].id_detail, saved.items[0].id_detail);
        assert.deepEqual(changed.items.map((line) => line.harga), ['80000.00', '90000.00']);
        await open(page, detail(registered));
        await page.getByRole('button', { name: 'Serahkan Barang' }).click();
        const dialog = page.locator('#transaction-complete-dialog');
        await dialog.getByRole('checkbox').check();
        await page.route('**/api/transaksi/selesai', async (route) => {
            assert.equal((await route.fetch()).status(), 200);
            await route.abort('connectionreset');
        }, { times: 1 });
        await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
        await page.getByText('Hasil operasi belum diketahui').waitFor();
        await page.getByRole('button', { name: 'Coba Lagi dengan Kunci Sama' }).click();
        await page.getByText('Selesai', { exact: true }).waitFor();
        const complete = await read(page, registered);
        assert.equal(complete.items[0].total_hpp, '160000.00');
        assert.equal(complete.transaksi.status_pembayaran, 'belum_bayar');
        assert.equal(complete.transaksi.total, '240000.00');
        assert.deepEqual(fixture('stock', data.oil), { stok: 4, nilai: '240000.00', keluar: 1 });
        assert.equal((await open(page, edit(registered))).status(), 409);
        await open(page, edit(anon));
        await page.locator('#pos-discount-type').selectOption('persen');
        await page.locator('#pos-discount-value').fill('100');
        await summary(page, 'total', 'Rp0');
        await Promise.all([nextDetail(page), savePos(page).click()]);
        await page.getByRole('button', { name: 'Serahkan Barang' }).waitFor();
        assert.equal((await read(page, anon)).transaksi.status_pembayaran, 'lunas');
        assert.deepEqual((await read(page, anon)).pembayaran, []);
        await open(page, '/transaksi');
        await page.getByRole('searchbox').fill(saved.transaksi.no_nota);
        const result = page.locator('[data-record]:visible').filter({ hasText: saved.transaksi.no_nota });
        await result.getByText('Retail', { exact: true }).waitFor();
        await result.getByText('Tanpa Pelanggan', { exact: true }).waitFor();
        await result.locator('summary').click();
        await result.getByRole('link', { name: 'Periksa Penyerahan' }).click();
        await dialog.getByText('Total Rp0. Konfirmasi penyerahan tanpa pembayaran.').waitFor();
        await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
        await dialog.getByText('Konfirmasi bahwa barang benar-benar diserahkan.').waitFor();
        const box = await dialog.boundingBox();
        assert.ok(box.x >= 0 && box.y >= 0 && box.x + box.width <= 390 && box.y + box.height <= 844);
        await screenshot(page, 'penyerahan-anonim-rp0-390-dark');
        await dialog.getByRole('checkbox').check();
        await dialog.getByRole('button', { name: 'Konfirmasi Selesai' }).click();
        await page.getByText('Selesai', { exact: true }).waitFor();
        const handed = await read(page, anon);
        assert.equal(handed.transaksi.status_transaksi, 'selesai');
        assert.deepEqual(handed.pembayaran, []);
        assert.equal(handed.alokasi.length, 2);
        assert.deepEqual(fixture('stock', data.oil), { stok: 1, nilai: '60000.00', keluar: 3 });
        console.log('[PASS] Retail anonim Rp0: konfirmasi wajib, FIFO dibukukan dan riwayat pembayaran kosong');
        console.log('[PASS] Scan HID simulasi, antrean lambat, anonim, pemulihan setelah login, konflik harga, snapshot dan replay FIFO retail');
    });
}

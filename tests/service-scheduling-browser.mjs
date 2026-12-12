import assert from 'node:assert/strict';

const transactionDetail = (id) => '/transaksi/detail?id_transaksi=' + id;
const historyDetail = (id) => '/riwayat-servis/detail?id_transaksi=' + id;

export async function serviceScheduleBrowserTests({ size, identity, labor, data, withPage, open, read, send, create, noOverflow, screenshot }) {
    let historicalId;
    for (const [width, height] of size) {
        for (const theme of ['light', 'dark']) {
            await withPage({ width, height }, theme, async (page) => {
                const id = (await create(page, { ...identity, items: [labor] })).id_transaksi;
                await open(page, transactionDetail(id));
                const trigger = page.getByRole('button', { name: 'Selesaikan Transaksi', exact: true });
                const modal = page.getByRole('dialog', { name: 'Selesaikan Transaksi' });
                const interval = modal.getByRole('textbox', { name: 'Interval servis berikutnya (bulan)' });
                const preview = modal.locator('[data-schedule-preview]');
                const confirm = modal.getByRole('checkbox');
                const submit = modal.getByRole('button', { name: 'Konfirmasi Selesai' });
                await trigger.focus();
                await trigger.press('Enter');
                await modal.waitFor();
                assert.equal(await interval.inputValue(), '');
                assert.match(await preview.textContent(), /Kosongkan/);
                await page.keyboard.press('Escape');
                await modal.waitFor({ state: 'hidden' });
                assert.equal(await trigger.evaluate((element) => element === document.activeElement), true);
                await trigger.press('Enter');
                await modal.waitFor();
                await interval.focus();
                await interval.fill('0');
                await confirm.check();
                await submit.click();
                assert.equal(await interval.getAttribute('aria-invalid'), 'true');
                assert.equal(await interval.evaluate((element) => element === document.activeElement), true);
                await page.clock.setFixedTime(new Date('2028-01-30T18:00:00Z'));
                await interval.fill('1');
                assert.match(await preview.textContent(), /29\/02\/2028 \(WIB\)/);
                await modal.getByRole('alert').waitFor({ state: 'hidden' });
                await page.clock.setFixedTime(new Date());
                await interval.fill('3');
                assert.match(await preview.textContent(), /\d{2}\/\d{2}\/\d{4} \(WIB\)/);
                assert.equal(await interval.getAttribute('aria-invalid'), null);
                await noOverflow(page, width);
                const frame = await modal.boundingBox();
                assert.ok(frame.x >= 0 && frame.x + frame.width <= width && frame.y >= 0 && frame.y + frame.height <= height);
                await screenshot(page, `jadwal-modal-${width}-${theme}`);
                const completion = page.waitForResponse((response) => new URL(response.url()).pathname === '/api/transaksi/selesai');
                await submit.click();
                assert.equal((await completion).status(), 200);
                const card = page.getByRole('region', { name: 'Jadwal Servis Berikutnya' });
                await card.getByText('Aktif', { exact: true }).waitFor();
                assert.match(await card.innerText(), /3 bulan/);
                const record = await read(page, id);
                assert.equal(record.jadwal.interval_bulan, 3);
                assert.match(await card.innerText(), new RegExp(record.jadwal.tanggal_servis_berikutnya.split('-').reverse().join('/')));
                await noOverflow(page, width);
                await screenshot(page, `jadwal-transaksi-${width}-${theme}`);
                await open(page, historyDetail(id));
                await card.getByText('Aktif', { exact: true }).waitFor();
                await page.getByText('Tanggal selesai', { exact: true }).waitFor();
                await noOverflow(page, width);
                await screenshot(page, `jadwal-riwayat-${width}-${theme}`);
                if (historicalId !== undefined) {
                    await open(page, historyDetail(historicalId));
                    await card.getByText('Digantikan', { exact: true }).waitFor();
                }
                historicalId = id;
            });
            console.log(`[PASS] ${width}×${height} ${theme} — interval, preview WIB, fokus, dialog dan detail jadwal`);
        }
    }
    await withPage({ width: 390, height: 844 }, 'dark', async (page) => {
        const draft = (await create(page, { ...identity, items: [labor] })).id_transaksi;
        const vehicle = await send(page, '/kendaraan/rekaman?id=' + data.vehicle);
        assert.equal(vehicle.status, 200);
        const transfer = await send(page, '/kendaraan/pindah-pemilik?id=' + data.vehicle, {
            id_pelanggan: data.otherCustomer, version: vehicle.data.version,
        }, null, 'PATCH');
        assert.equal(transfer.status, 200);
        await open(page, transactionDetail(draft));
        await page.getByRole('button', { name: 'Selesaikan Transaksi', exact: true }).click();
        const dialog = page.getByRole('dialog', { name: 'Selesaikan Transaksi' });
        const interval = dialog.getByRole('textbox', { name: 'Interval servis berikutnya (bulan)' });
        const submit = dialog.getByRole('button', { name: 'Konfirmasi Selesai' });
        await interval.fill('2');
        await dialog.getByRole('checkbox').check();
        await submit.click();
        const alert = dialog.getByRole('alert');
        await dialog.getByText(/Pemilik kendaraan sudah berubah/).waitFor();
        assert.equal(await interval.inputValue(), '2');
        assert.equal(await interval.evaluate((element) => element === document.activeElement), true);
        await interval.clear();
        await alert.waitFor({ state: 'hidden' });
        await submit.click();
        await page.getByText('Transaksi servis ini tidak memiliki jadwal.').waitFor();
        await open(page, historyDetail(historicalId));
        await page.getByRole('region', { name: 'Jadwal Servis Berikutnya' }).getByText('Nonaktif', { exact: true }).waitFor();
    });
    console.log('[PASS] Chrome mobile — fokus kembali ke interval setelah transfer, kirim ulang tanpa interval, jadwal asal Nonaktif');
}

import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { once } from 'node:events';
import { createInterface } from 'node:readline';
import { setTimeout as wait } from 'node:timers/promises';

const stock = '/persediaan';
const prices = '/pengelolaan-harga';
const master = '/suku-cadang';

export async function inventoryIntegrationTests({ base, client, login, server, php, root, tag, username, password }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true };
    const prefix = 'INV-' + tag.toUpperCase() + '-';
    const args = (operation, ...values) => ['tests/inventory-fixture.php', operation, tag, ...values.map(String)];
    function result(execution, operation) {
        assert.equal(execution.status, 0, operation + ': ' + execution.stderr + execution.stdout);
        return execution.stdout ? JSON.parse(execution.stdout) : undefined;
    }
    const fixture = (operation, ...values) => result(spawnSync(php, args(operation, ...values), {
        ...options, encoding: 'utf8',
    }), operation);
    const audit = () => result(spawnSync(php, ['database/audit-inventory.php'], { ...options, encoding: 'utf8' }), 'audit');
    async function expect(pending, status) {
        const response = await pending;
        assert.equal(response.status, status, response.body.slice(0, 320));
        return JSON.parse(response.body);
    }
    async function session(at) {
        const agent = client(at);
        assert.equal((await login(agent)).status, 303);
        const page = await agent.request(stock);
        const csrf = page.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return (route, data, method = data === undefined ? 'GET' : 'POST') => agent.request(route, {
            method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify(data),
        });
    }

    const initial = fixture('counts');
    try {
        const first = await session(base);
        const second = await session(await server());
        const partRoute = (id) => master + '/rekaman?id=' + id;
        const priceRoute = (id) => prices + '/rekaman?id=' + id;
        const create = async (name) => (await expect(first(master, {
            kode_sparepart: prefix + name, nama_sparepart: 'Dummy ' + name, satuan: 'pcs', harga_jual: '80000',
            request_key: randomBytes(16).toString('hex'),
        }), 201)).id;
        async function receipt(id, quantity, cost, date, send = first, source = 'pembelian') {
            const key = await expect(send(stock + '/formulir', {}), 200);
            return { ...key, id_sparepart: id, jumlah: quantity, harga_beli: cost, tanggal: date,
                sumber_mutasi: source, metode_pembayaran: source === 'pembelian' ? 'tunai' : '' };
        }
        async function issue(id, quantity, send = first) {
            const data = { id_sparepart: id, jumlah: quantity };
            const plan = await expect(send(stock + '/keluar/estimasi', data), 200);
            const key = await expect(send(stock + '/keluar/formulir', {}), 200);
            return { plan, payload: { ...data, ...key, estimasi: plan.fingerprint, keterangan: 'Dummy keluar' } };
        }
        async function price(id, amount, send = first) {
            const { version, request_key } = await expect(send(prices + '/formulir?id=' + id, {}), 200);
            return { version, request_key, harga_jual: amount };
        }

        const id = await create('INTEGRATION');
        const empty = fixture('snapshot', id);
        assert.deepEqual([empty.part.stok, empty.part.harga_beli, empty.part.harga_jual, empty.prices], [0, '0.00', '80000.00', []]);
        const opening = await receipt(id, 2, 50000, '2025-04-01T08:00', first, 'stok_awal');
        const openingResult = await expect(first(stock, opening), 201);
        assert.equal(fixture('snapshot', id).cashOut, '0.00');
        const purchase = await receipt(id, 5, 60000, '2025-04-02T08:00');
        const purchaseResult = await expect(first(stock, purchase), 201);
        assert.equal((await expect(first(stock, purchase), 200)).id, purchaseResult.id);
        const received = fixture('snapshot', id);
        assert.deepEqual([received.part.stok, received.stockValue, received.cashOut], [7, '400000.00', '300000.00']);
        assert.deepEqual(received.batches.map((row) => [row.id_persediaan, row.jumlah_awal, row.jumlah_sisa, row.harga_modal]), [
            [openingResult.id, 2, 2, '50000.00'], [purchaseResult.id, 5, 5, '60000.00'],
        ]);

        const pricePayload = await price(id, '90000');
        const salePrice = await expect(first(priceRoute(id), pricePayload, 'PATCH'), 200);
        assert.deepEqual(await expect(first(priceRoute(id), pricePayload, 'PATCH'), 200), salePrice);
        const repriced = fixture('snapshot', id);
        assert.deepEqual(repriced, {
            ...received, part: { ...received.part, harga_jual: '90000.00' }, prices: [...received.prices, repriced.prices.at(-1)],
        });
        const { plan, payload } = await issue(id, 3);
        assert.deepEqual([plan.stock, plan.stock_after, plan.cost], [7, 4, '160000.00']);
        const issued = await expect(first(stock + '/keluar', payload), 201);
        assert.equal((await expect(first(stock + '/keluar', payload), 200)).id, issued.id);
        const final = fixture('snapshot', id);
        assert.deepEqual(final.allocationRows.map((row) => [row.id_persediaan, row.id_batch, row.id_alokasi_asal, row.jumlah,
            row.harga_modal, row.subtotal_hpp]), [
            [issued.id, received.batches[0].id_batch, null, 2, '50000.00', '100000.00'],
            [issued.id, received.batches[1].id_batch, null, 1, '60000.00', '60000.00'],
        ]);
        assert.deepEqual(final.batches, received.batches.map((row, index) => ({ ...row, jumlah_sisa: index === 0 ? 0 : 4 })));
        assert.deepEqual([final.part.stok, final.stockValue, final.part.harga_beli, final.part.harga_jual, final.cashOut],
            [4, '240000.00', '60000.00', '90000.00', '300000.00']);
        assert.deepEqual(final.prices.map((row) => [row.jenis, row.harga_lama, row.harga_baru, row.id_user, row.keterangan]), [
            ['beli', '0.00', '50000.00', final.user, 'Mutasi stok masuk #' + openingResult.id],
            ['beli', '50000.00', '60000.00', final.user, 'Mutasi stok masuk #' + purchaseResult.id],
            ['jual', '80000.00', '90000.00', final.user, null],
        ]);
        assert.equal(final.prices.at(-1).id_riwayat, salePrice.id);
        assert.ok(final.movements.every((row) => row.id_sparepart === id && row.id_user === final.user && row.id_detail === null));
        assert.equal(final.movements.at(-1).sumber_mutasi, 'pengeluaran_manual');
        assert.match((await expect(first(partRoute(id)), 200)).html, /Rp60\.000.*Rp90\.000.*Jumlah Stok<\/dt><dd>4/s);
        assert.match((await expect(first(priceRoute(id)), 200)).html, /Rp60\.000.*Rp90\.000.*4 pcs/s);
        assert.match((await expect(first(stock + '/mutasi?id=' + issued.id), 200)).html, /Rp90\.000.*Rp160\.000/s);
        assert.match((await expect(first(stock + '/batch?id=' + final.batches[1].id_batch), 200)).html, /Rp90\.000.*4 pcs.*Rp240\.000/s);
        assert.match((await expect(first(prices + '/riwayat/cari', { sku: id }), 200)).html, /1–3 dari 3 hasil/);
        const afterMovements = fixture('counts');
        for (const key of ['sales', 'details', 'payments', 'revenue', 'expenses']) assert.equal(afterMovements[key], initial[key]);
        console.log('[PASS] HTTP 0 → 7/Rp400.000 → 4/Rp240.000; harga Rp90.000; FIFO Rp160.000; kas keluar Rp300.000; relasi, riwayat dan keuangan');

        const service = fixture('service-flow');
        const direct = fixture('snapshot', service.id);
        assert.deepEqual([service.plan.stock, service.plan.stock_after, service.plan.cost], [7, 4, '160000.00']);
        assert.deepEqual([direct.part.harga_beli, direct.part.harga_jual, direct.part.stok, direct.stockValue, direct.cashOut],
            ['60000.00', '90000.00', 4, '240000.00', '300000.00']);
        assert.deepEqual(direct.movements.map((row) => row.id_persediaan), [service.opening.id, service.purchase.id, service.issued.id]);
        assert.equal(direct.prices.at(-1).id_riwayat, service.salePrice);
        assert.deepEqual(direct.allocationRows.map((row) => [row.id_batch, row.jumlah, row.subtotal_hpp]),
            [[direct.batches[0].id_batch, 2, '100000.00'], [direct.batches[1].id_batch, 1, '60000.00']]);
        const afterService = fixture('counts');
        for (const key of ['sales', 'details', 'payments', 'revenue', 'expenses']) assert.equal(afterService[key], initial[key]);
        console.log('[PASS] Service langsung menghasilkan stok, harga, kas keluar, HPP dan relasi yang sama dengan alur HTTP');

        const clean = audit();
        assert.equal(clean.mode, 'read-only');
        assert.equal(clean.environment, 'test');
        const drift = fixture('audit-drift', id, final.batches[1].id_batch, final.prices[0].id_riwayat);
        for (const key of ['mismatches', 'receipt_mismatches', 'allocation_mismatches', 'latest_purchase_mismatches',
            'valuation_mismatches', 'price_chain_mismatches']) assert.equal(drift[key], 1, key);
        assert.equal(drift.purchase_history_mismatches, 2, 'Satu perubahan hilang dan satu entri tidak cocok.');
        assert.deepEqual(fixture('snapshot', id), final);
        const longNote = 'é'.repeat(16385); // Melampaui batas JSON 32 KiB.
        assert.match((await expect(first(stock, { ...await receipt(id, 1, 60000, ''), keterangan: longNote }), 413)).message,
            /Data persediaan terlalu panjang/);
        assert.deepEqual(fixture('snapshot', id), final);

        const beforeCaller = fixture('counts');
        const contract = fixture('detail-contract', id);
        assert.deepEqual([Number(contract.empty.allocated), Number(contract.full.allocated), contract.full.net_cost,
            Number(contract.net.returned), contract.stored], [0, 3, '180000.00', 1, '120000.00']);
        assert.deepEqual(fixture('snapshot', id), final);
        assert.deepEqual(fixture('counts'), beforeCaller);
        console.log('[PASS] Audit mendeteksi selisih fixture; FIFO ikut atomic rollback caller dan menjaga snapshot transaksi');

        if (process.argv.includes('--browser')) {
            const { inventoryIntegrationBrowserTests } = await import('./inventory-integration-browser.mjs');
            await inventoryIntegrationBrowserTests(base, { username, password, code: prefix + 'INTEGRATION' });
        }

        const priceRace = await price(id, '91000', second);
        const issueRace = await issue(id, 1);
        await underLock(id, [
            () => expect(first(stock + '/keluar', issueRace.payload), 201),
            () => expect(second(priceRoute(id), priceRace, 'PATCH'), 200),
        ]);
        const afterIssue = fixture('snapshot', id);
        assert.deepEqual([afterIssue.part.stok, afterIssue.stockValue, afterIssue.part.harga_beli, afterIssue.part.harga_jual],
            [3, '180000.00', '60000.00', '91000.00']);

        const returnPrice = await price(id, '92000');
        const origin = final.allocationRows[0].id_alokasi;
        await underLock(id, [async () => {
            const child = spawn(php, args('return', id, origin, 1), options);
            let stdout = '';
            child.stdout.setEncoding('utf8').on('data', (chunk) => { stdout += chunk; });
            assert.equal((await once(child, 'close'))[0], 0);
            assert.equal(JSON.parse(stdout).cost, '50000.00');
        }, () => expect(first(priceRoute(id), returnPrice, 'PATCH'), 200)]);
        const afterReturn = fixture('snapshot', id);
        assert.deepEqual([afterReturn.part.stok, afterReturn.stockValue, afterReturn.part.harga_beli, afterReturn.part.harga_jual],
            [4, '230000.00', '60000.00', '92000.00']);
        assert.equal(afterReturn.allocationRows.at(-1).id_alokasi_asal, origin);

        const raced = await create('STATUS');
        const raceReceipt = await receipt(raced, 1, 60000, '', second);
        const statusVersion = (await expect(first(partRoute(raced)), 200)).version;
        const [statusChange, receiptChange] = await underLock(raced, [
            () => first(master + '/status?id=' + raced, { active: false, version: statusVersion }, 'PATCH'),
            () => second(stock, raceReceipt),
        ]);
        const afterStatus = fixture('snapshot', raced);
        if (statusChange.status === 200) {
            assert.deepEqual([receiptChange.status, afterStatus.part.is_active, afterStatus.part.stok], [422, 0, 0]);
        } else {
            assert.deepEqual([statusChange.status, receiptChange.status, afterStatus.part.is_active, afterStatus.part.stok], [409, 201, 1, 1]);
        }

        const deleting = await create('DELETE');
        const deleteReceipt = await receipt(deleting, 1, 60000, '', second);
        const deleteVersion = (await expect(first(partRoute(deleting)), 200)).version;
        const [deletion, competingReceipt] = await underLock(deleting, [
            () => first(partRoute(deleting), { confirmed: true, version: deleteVersion }, 'DELETE'),
            () => second(stock, deleteReceipt),
        ]);
        if (deletion.status === 200) {
            assert.equal(competingReceipt.status, 422);
            await expect(first(partRoute(deleting)), 404);
        } else {
            assert.deepEqual([deletion.status, competingReceipt.status, fixture('snapshot', deleting).part.stok], [409, 201, 1]);
        }

        const gap = await create('PRICE-GAP');
        const lostReceipt = await price(gap, '90000');
        const historyId = fixture('price-commit-without-receipt', gap, lostReceipt.version, lostReceipt.harga_jual);
        const stale = await expect(first(priceRoute(gap), lostReceipt, 'PATCH'), 409);
        assert.match(stale.message, /Harga jual sudah berubah/);
        const committed = fixture('snapshot', gap);
        assert.equal(committed.part.harga_jual, '90000.00');
        assert.deepEqual(committed.prices.map((row) => row.id_riwayat), [historyId]);
        const historical = await expect(first(partRoute(gap)), 200);
        assert.equal(historical.can_delete, false);
        await expect(first(partRoute(gap), { confirmed: true, version: historical.version }, 'DELETE'), 409);
        const withMovement = await expect(first(partRoute(id)), 200);
        await expect(first(partRoute(id), { confirmed: true, version: withMovement.version }, 'DELETE'), 409);
        audit();
        console.log('[PASS] Lock SKU lintas modul: harga + FIFO/kembali, penerimaan vs nonaktif/hapus; histori terlindungi; retry pascacommit harga memberi 409 tanpa duplikasi');

        const dated = await create('CHRONOLOGY');
        for (const [amount, date, source] of [
            [50000, '2025-05-04T08:00', 'stok_awal'], [60000, '2025-05-02T08:00', 'pembelian'],
            [65000, '2025-05-01T08:00', 'pembelian'], [0, '2025-05-02T08:00', 'pembelian'],
        ]) {
            await expect(first(stock, await receipt(dated, 1, amount, date, first, source)), 201);
        }
        const chronology = fixture('snapshot', dated);
        assert.equal(chronology.part.harga_beli, '0.00');
        assert.deepEqual(chronology.prices.map((row) => row.harga_baru), ['50000.00', '60000.00', '0.00']);
        audit();
        console.log('[PASS] Audit kronologi menerima pembelian lampau pertama, tanggal seri, modal Rp0 dan pembelian bersejarah tanpa perubahan harga master');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), initial);
        console.log('[PASS] Fixture integrasi dibersihkan dari skema test');
    }

    async function underLock(id, operations) {
        const holder = spawn(php, args('hold', id), options);
        const closed = once(holder, 'close');
        const input = createInterface({ input: holder.stdout });
        let pending;
        try {
            assert.deepEqual(await Promise.race([once(input, 'line'), closed, wait(5000)]), ['READY']);
            let finished = 0;
            pending = operations.map(async (operation) => {
                try { return await operation(); } finally { finished++; }
            });
            const outcomes = Promise.allSettled(pending);
            await wait(250);
            assert.equal(finished, 0, 'Penulis harus menunggu kunci baris SKU yang sama.');
            holder.stdin.end('RELEASE\n');
            assert.equal((await closed)[0], 0);
            return (await outcomes).map((entry) => {
                if (entry.status === 'rejected') throw entry.reason;
                return entry.value;
            });
        } finally {
            input.close();
            if (holder.exitCode === null) holder.kill();
            await closed;
            if (pending) await Promise.allSettled(pending);
        }
    }
}

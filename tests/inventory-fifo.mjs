import assert from 'node:assert/strict';
import { setTimeout as wait } from 'node:timers/promises';
import { createInterface } from 'node:readline';

export async function fifoTests({ fixture, child, send, sendOther, sameSession, guest, noCsrf, record, expect }) {
    const path = '/persediaan/keluar';
    const key = async (caller = send) => (await expect(caller(path + '/formulir', {}), 200)).request_key;
    const estimate = (id, jumlah, status = 200) => expect(send(path + '/estimasi', { id_sparepart: id, jumlah }), status);
    const request = async (id, jumlah, caller = send) => ({ id_sparepart: id, jumlah, keterangan: 'Dummy <b>rusak</b>',
        estimasi: (await estimate(id, jumlah)).fingerprint, request_key: await key(caller) });
    const receive = (id_sparepart, jumlah, harga_beli, tanggal = '2025-04-02T08:00', status = 201, caller = send) =>
        record({ id_sparepart, jumlah, harga_beli, tanggal, sumber_mutasi: 'pembelian', metode_pembayaran: 'tunai' }, status, caller);
    const seed = async (name, amount = 5) => {
        const id = fixture('create', name);
        await receive(id, amount, 60000);
        return id;
    };

    for (const suffix of ['', '/estimasi', '/suku-cadang', '/formulir']) {
        await expect(guest(path + suffix, {}), 401);
        await expect(noCsrf(path + suffix, {}), 403);
    }
    const sku = fixture('create', 'FIFO');
    await record({ id_sparepart: sku, jumlah: 2, harga_beli: 50000, tanggal: '2025-04-01T08:00',
        sumber_mutasi: 'stok_awal', metode_pembayaran: '' });
    await receive(sku, 5, 60000);
    const before = fixture('snapshot', sku);
    const financial = fixture('counts');
    const plan = await estimate(sku, 3);
    assert.deepEqual(plan.allocations.map((row) => [row.id_batch, row.jumlah, row.harga_modal, row.subtotal_hpp]),
        [[before.batches[0].id_batch, 2, '50000.00', '100000.00'], [before.batches[1].id_batch, 1, '60000.00', '60000.00']]);
    assert.deepEqual([plan.stock, plan.stock_after, plan.cost], [7, 4, '160000.00']);
    assert.deepEqual(fixture('snapshot', sku), before);
    for (const input of [0, '-1', 1.5, '1.5', 2147483648, 8]) assert.ok((await estimate(sku, input, 422)).errors.jumlah);
    assert.ok((await estimate(2147483647, 1, 422)).errors.id_sparepart);
    const empty = fixture('create', 'FIFO-EMPTY');
    assert.ok((await estimate(empty, 1, 422)).errors.jumlah);
    const mismatch = fixture('create', 'FIFO-MISMATCH');
    fixture('mismatch', mismatch);
    await estimate(mismatch, 1, 409);
    await expect(send(path, { id_sparepart: mismatch, jumlah: 1, keterangan: 'Dummy', estimasi: plan.fingerprint, request_key: await key() }), 409);
    fixture('deactivate', sku);
    assert.ok((await expect(send(path + '/suku-cadang', { q: before.part.kode_sparepart }), 200)).parts.some((row) => row.id_sparepart === sku));
    const payload = await request(sku, 3);
    for (const change of [{ keterangan: '  ' }, { tanggal: '2025-01-01' }, { harga_modal: '100' }, { id_user: 1 }, { estimasi: '' }]) {
        await expect(send(path, { ...payload, ...change }), 422);
    }
    await expect(send(path, { ...payload, request_key: await key(sendOther) }), 409);
    const duplicate = await Promise.all([send(path, payload), sameSession(path, payload)]);
    assert.deepEqual(duplicate.map((response) => response.status).sort(), [200, 201]);
    const movement = JSON.parse(duplicate[0].body).id;
    assert.equal(JSON.parse(duplicate[1].body).id, movement);
    assert.equal((await expect(send(path, payload), 200)).id, movement);
    await expect(send(path, { ...payload, keterangan: 'Diubah' }), 409);
    const issued = fixture('snapshot', sku);
    assert.deepEqual(issued.batches.map((row) => row.jumlah_sisa), [0, 4]);
    assert.deepEqual([issued.part.stok, issued.stockValue, issued.part.is_active], [4, '240000.00', 0]);
    assert.deepEqual(issued.prices, before.prices);
    assert.deepEqual([issued.part.harga_beli, issued.part.harga_jual, issued.cashOut], ['60000.00', '80000.00', before.cashOut]);
    const last = issued.movements.at(-1);
    assert.deepEqual([last.jenis, last.sumber_mutasi, last.id_detail, last.harga_beli, last.metode_pembayaran, last.id_user],
        ['keluar', 'pengeluaran_manual', null, null, null, issued.user]);
    assert.match(last.tanggal, /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/);
    for (const column of ['sales', 'details', 'payments', 'revenue', 'expenses']) assert.equal(fixture('counts')[column], financial[column]);
    const detail = (await expect(send('/persediaan/mutasi?id=' + movement), 200)).html;
    assert.match(detail, /Rp160\.000/);
    assert.match(detail, /Dummy &lt;b&gt;rusak&lt;\/b&gt;/);
    assert.match(detail, /Rp50\.000.*Rp100\.000/);
    assert.match((await expect(send('/persediaan/cari', { jenis: 'keluar', sumber_mutasi: 'pengeluaran_manual', q: before.part.kode_sparepart }), 200)).html, /1–1 dari 1 mutasi/);
    for (let i = 0; i < 64; i++) await key();
    await expect(send(path, payload), 409);
    console.log('[PASS] FIFO 2×50.000 + 1×60.000 = Rp160.000; sisa 4/Rp240.000; nonaktif, validasi, keamanan, batas keuangan, dan idempotensi 64 kunci');

    const origin = issued.allocationRows[0].id_alokasi;
    assert.equal(fixture('return', sku, 2147483647, 1).status, 422);
    assert.equal(fixture('return', empty, origin, 1).status, 422);
    assert.equal(fixture('return', sku, origin, 3).status, 409);
    fixture('return', sku, origin, 1, 'rollback');
    assert.deepEqual(fixture('snapshot', sku), issued);
    const returned = fixture('return', sku, origin, 1);
    assert.equal(returned.cost, '50000.00');
    const partial = fixture('snapshot', sku);
    assert.deepEqual(partial.batches.map((row) => row.jumlah_sisa), [1, 4]);
    assert.deepEqual([partial.part.stok, partial.stockValue, partial.cashOut], [5, '290000.00', before.cashOut]);
    assert.deepEqual(partial.allocationRows.slice(0, 2), issued.allocationRows);
    const returnLine = partial.allocationRows.at(-1);
    assert.deepEqual([returnLine.id_batch, returnLine.id_alokasi_asal, returnLine.harga_modal], [issued.batches[0].id_batch, origin, '50000.00']);
    assert.equal(Number(plan.cost) - Number(returned.cost), 110000);
    assert.equal(fixture('return', sku, returnLine.id_alokasi, 1).status, 422);
    assert.deepEqual(fixture('return', sku, origin, 1, 'replay', returned.id), { ...returned, created: false });
    assert.equal(fixture('return', sku, origin, 2, 'replay', returned.id).status, 409);
    assert.match((await expect(send('/persediaan/batch?id=' + issued.batches[0].id_batch), 200)).html, /Pengembalian.*Rp50\.000/s);
    const parseChild = async (process) => {
        let stdout = '';
        let stderr = '';
        process.stdout.on('data', (chunk) => { stdout += chunk; });
        process.stderr.on('data', (chunk) => { stderr += chunk; });
        const status = await new Promise((resolve, reject) => {
            process.once('error', reject);
            process.once('close', resolve);
        });
        assert.equal(status, 0, stderr);
        return JSON.parse(stdout);
    };
    const overlappingReturns = await withLockedSku(sku, async (release) => {
        let finished = 0;
        const pending = [child('return', sku, origin, 1), child('return', sku, origin, 1)].map((process) =>
            parseChild(process).then((result) => { finished++; return result; }));
        await wait(250);
        assert.equal(finished, 0);
        release();
        return Promise.all(pending);
    });
    assert.equal(overlappingReturns.filter((result) => result.created).length, 1);
    assert.equal(overlappingReturns.filter((result) => result.status === 409).length, 1);
    const full = fixture('snapshot', sku);
    assert.deepEqual(full.batches.map((row) => row.jumlah_sisa), [2, 4]);
    fixture('return', sku, issued.allocationRows[1].id_alokasi, 1);
    assert.equal(fixture('snapshot', sku).part.stok, 7);
    console.log('[PASS] Pengembalian asli Rp50.000, stok 5/Rp290.000, biaya neto Rp110.000; parsial/penuh, rollback, replay dan konkurensi');

    const tie = fixture('create', 'FIFO-TIE');
    await receive(tie, 2, 50000);
    await receive(tie, 5, 60000);
    const initial = fixture('snapshot', tie);
    assert.deepEqual((await estimate(tie, 7)).allocations.map((row) => row.id_batch), initial.batches.map((row) => row.id_batch));
    const integration = fixture('detail-contract', tie);
    assert.deepEqual([Number(integration.empty.allocated), Number(integration.full.allocated), integration.full.net_cost,
        Number(integration.net.returned), integration.stored], [0, 3, '160000.00', 1, '110000.00']);
    assert.deepEqual(fixture('snapshot', tie), initial);
    for (const stage of ['movement', 'allocation', 'allocation-second', 'batch', 'master', 'journal']) {
        const tentative = fixture('issue-fail', tie, stage);
        assert.deepEqual(fixture('snapshot', tie), initial);
        if (stage === 'journal') {
            const { result, replay } = fixture('issue-retry', tie, tentative);
            assert.notEqual(result.id, tentative);
            assert.deepEqual(replay, { id: result.id, created: false });
        }
    }
    const after = fixture('snapshot', tie);
    await receive(tie, 1, 61000, '2025-04-01T08:00', 409);
    await receive(tie, 1, 61000, '2025-02-30T08:00', 422);
    assert.deepEqual(fixture('snapshot', tie), after);
    await receive(tie, 1, 61000, '2025-04-02T08:00'); // Same timestamp, higher batch ID.
    await receive(tie, 1, 62000, '2025-04-03T08:00'); // Later than the last batch historically consumed.
    assert.deepEqual(fixture('snapshot', tie).allocationRows, after.allocationRows);
    const exact = await request(tie, 6);
    await expect(send(path, exact), 201);
    assert.equal(fixture('snapshot', tie).part.stok, 0);
    const legacy = fixture('create', 'FIFO-FRACTION');
    fixture('legacy', legacy, '12.34');
    assert.equal((await estimate(legacy, 2)).cost, '24.68');
    await expect(send(path, await request(legacy, 2)), 201);
    const overflow = fixture('create', 'FIFO-LIMIT');
    fixture('legacy', overflow, '9999999999999.99');
    assert.equal((await estimate(overflow, 1)).cost, '9999999999999.99');
    assert.ok((await estimate(overflow, 2, 422)).errors.jumlah);
    await expect(send(path, { ...await request(overflow, 1), jumlah: 2 }), 422);
    console.log('[PASS] Tie-break ID, alokasi penuh, pecahan historis dan DECIMAL, kontrak detail, kronologi penerimaan, lima tahap rollback dan retry');

    async function withLockedSku(id, run) {
        const holder = child('hold', id);
        try {
            const output = createInterface({ input: holder.stdout });
            assert.equal(await Promise.race([output[Symbol.asyncIterator]().next().then((line) => line.value), wait(4000)]), 'READY');
            return await run(() => holder.stdin.end('RELEASE\n'));
        } finally {
            if (holder.exitCode === null && !holder.stdin.writableEnded) holder.kill();
        }
    }
    const shared = await seed('FIFO-SHARED');
    const independent = await seed('FIFO-INDEPENDENT');
    const one = await request(shared, 2);
    const two = await request(shared, 2, sendOther);
    await withLockedSku(shared, async (release) => {
        let finished = 0;
        const pending = [send(path, one), sendOther(path, two)].map((task) => task.then((result) => { finished++; return result; }));
        await wait(250);
        assert.equal(finished, 0);
        release();
        await Promise.all(pending.map((task) => expect(task, 201)));
    });
    assert.equal(fixture('snapshot', shared).part.stok, 1);
    const blocked = await request(shared, 1);
    const free = await request(independent, 1, sendOther);
    await withLockedSku(shared, async (release) => {
        const pending = send(path, blocked);
        await expect(sendOther(path, free), 201);
        release();
        await expect(pending, 201);
    });
    const over = await seed('FIFO-OVER');
    const overLeft = await request(over, 3);
    const overRight = await request(over, 3, sendOther);
    assert.deepEqual((await Promise.all([send(path, overLeft), sendOther(path, overRight)])).map((value) => value.status).sort(), [201, 422]);
    assert.equal(fixture('snapshot', over).part.stok, 2);
    const mixed = await seed('FIFO-MIXED');
    const mixedIssue = await request(mixed, 2);
    await Promise.all([receive(mixed, 2, 62000, '2025-04-03T08:00', 201, sendOther), expect(send(path, mixedIssue), 201)]);
    assert.deepEqual(fixture('snapshot', mixed).batches.map((row) => row.jumlah_sisa), [3, 2]);
    const stale = await seed('FIFO-STALE');
    const staleRequest = await request(stale, 2);
    await receive(stale, 2, 50000, '2025-04-01T08:00', 201, sendOther);
    assert.ok((await expect(send(path, staleRequest), 409)).errors.estimasi);
    assert.equal(fixture('snapshot', stale).part.stok, 7);
    await expect(send(path, await request(stale, 2)), 201);
    console.log('[PASS] Dua koneksi pada SKU sama dan berbeda, batas overselling, stok masuk/keluar bersamaan, dan konflik estimasi berubah');
}

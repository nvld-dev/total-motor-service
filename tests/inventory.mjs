import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { createInterface } from 'node:readline';
import { setTimeout as wait } from 'node:timers/promises';

export async function inventoryTests({ base, client, login, server, php, root, tag, username, password }) {
    const prefix = 'INV-' + tag.toUpperCase() + '-';
    const path = '/persediaan';
    const env = { ...process.env, APP_ENV: 'test' };
    const args = (operation, ...values) => ['tests/inventory-fixture.php', operation, tag, ...values.map(String)];
    const child = (operation, ...values) => spawn(php, args(operation, ...values), { cwd: root, env, windowsHide: true });
    const fixture = (operation, ...values) => {
        const result = spawnSync(php, args(operation, ...values), { cwd: root, env, encoding: 'utf8', windowsHide: true });
        assert.equal(result.status, 0, operation + ': ' + result.stderr);
        return result.stdout ? JSON.parse(result.stdout) : undefined;
    };
    const expect = async (request, status) => {
        const response = await request;
        assert.equal(response.status, status, response.body.slice(0, 260));
        return response.headers.get('content-type').startsWith('application/json') ? JSON.parse(response.body) : response.body;
    };
    const guest = client(base);
    const main = client(base);
    const accept = { Accept: 'application/json' };
    const json = { ...accept, 'Content-Type': 'application/json' };
    const authenticated = async (agent) => {
        await expect(login(agent), 303);
        const body = await expect(agent.request(path), 200);
        const csrf = body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return { ...json, 'X-CSRF-Token': csrf };
    };
    const request = (agent, headers) => (route, data) => agent.request(route, {
        method: data === undefined ? 'GET' : 'POST', headers, body: JSON.stringify(data),
    });

    const initial = fixture('counts');
    try {
        await expect(guest.request(path), 302);
        for (const route of ['/mutasi?id=1', '/batch?id=1']) {
            await expect(guest.request(path + route, { headers: accept }), 401);
        }
        for (const route of ['', '/cari', '/suku-cadang', '/formulir', '/batch/cari']) {
            await expect(request(guest, json)(path + route, {}), 401);
        }
        const headers = await authenticated(main);
        const send = request(main, headers);
        await expect(request(main, json)(path, {}), 403);
        await expect(request(main, { ...json, 'X-CSRF-Token': '0'.repeat(64) })(path, {}), 403);
        await expect(request(main, json)(path + '/formulir', {}), 403);
        await expect(send(path + '/batch?id[]=1'), 400);
        await expect(send(path + '/mutasi?id=1%20OR%201%3D1'), 400);
        await expect(send(path + '/mutasi?id=2147483647'), 404);
        await expect(send(path + '/batch?id=2147483647'), 404);

        const part = fixture('create', 'BASE');
        const inactive = fixture('create', 'INACTIVE');
        const badStock = fixture('create', 'MISMATCH');
        fixture('mismatch', badStock);
        const browserPart = fixture('create', 'BROWSER');
        const payload = (fields = {}) => ({
            id_sparepart: part, sumber_mutasi: 'pembelian', metode_pembayaran: 'tunai',
            jumlah: '1', harga_beli: '60000', tanggal: '2025-02-01T09:00', keterangan: '', ...fields,
        });
        const key = async (caller = send) => (await expect(caller(path + '/formulir', {}), 200)).request_key;
        const record = async (data, status = 201, caller = send) => expect(caller(path, {
            ...data, request_key: await key(caller),
        }), status);

        const unusedKey = await key();
        for (const [fields, field] of [
            [{ jumlah: 0 }, 'jumlah'], [{ jumlah: '-1' }, 'jumlah'], [{ jumlah: '1.5' }, 'jumlah'],
            [{ jumlah: '2147483648' }, 'jumlah'], [{ harga_beli: '-1' }, 'harga_beli'],
            [{ harga_beli: '10000000000000' }, 'harga_beli'], [{ harga_beli: '9999999999999.50' }, 'harga_beli'],
            [{ jumlah: 2, harga_beli: '9999999999999' }, 'harga_beli'], [{ harga_beli: 5.5 }, 'harga_beli'],
            [{ id_sparepart: 0 }, 'id_sparepart'], [{ id_sparepart: 2147483647 }, 'id_sparepart'],
            [{ id_sparepart: inactive }, 'id_sparepart'], [{ metode_pembayaran: '' }, 'metode_pembayaran'],
            [{ metode_pembayaran: 'utang' }, 'metode_pembayaran'], [{ sumber_mutasi: 'transaksi' }, 'sumber_mutasi'],
            [{ sumber_mutasi: 'stok_awal' }, 'metode_pembayaran'], [{ tanggal: '2025-02-30T10:00' }, 'tanggal'],
            [{ tanggal: '2025-02-01T24:00' }, 'tanggal'], [{ tanggal: '9999-01-01T10:00' }, 'tanggal'],
            [{ keterangan: ['dummy'] }, 'keterangan'],
        ]) {
            const problem = await expect(send(path, { ...payload(fields), request_key: unusedKey }), 422);
            assert.ok(problem.errors[field], JSON.stringify(problem));
        }
        for (const extra of [{ id_user: 123 }, { harga_jual: 1 }, { total: 1 }, { stok: 99 }, { jenis: 'keluar' }]) {
            await expect(send(path, { ...payload(extra), request_key: unusedKey }), 422);
        }
        await expect(send(path, { ...payload(), request_key: randomBytes(16).toString('hex') }), 409);
        await record(payload({ id_sparepart: badStock }), 409);
        assert.equal(fixture('snapshot', badStock).part.stok, 3);
        assert.equal(fixture('snapshot', part).movements.length, 0);
        const options = await expect(send(path + '/suku-cadang', { q: prefix + 'INACTIVE' }), 200);
        assert.deepEqual(options.parts, []);
        console.log('[PASS] Akses, CSRF, input invalid, DECIMAL, status, selisih saldo, dan mass assignment');

        const opening = payload({ sumber_mutasi: 'stok_awal', metode_pembayaran: '', jumlah: 2, harga_beli: 50000,
            tanggal: '2025-01-01T08:15', keterangan: '<img src="x" onerror="alert(1)">' });
        const first = await record(opening);
        await record(opening, 409);
        const second = await record(payload({ jumlah: 5 }));
        const snapshot = fixture('snapshot', part);
        assert.equal(snapshot.part.stok, 7);
        assert.equal(snapshot.part.harga_beli, '60000.00');
        assert.equal(snapshot.part.harga_jual, '80000.00');
        assert.deepEqual(snapshot.movements.map((row) => [row.sumber_mutasi, row.metode_pembayaran, row.id_user]),
            [['stok_awal', null, snapshot.user], ['pembelian', 'tunai', snapshot.user]]);
        assert.deepEqual(snapshot.batches.map((row) => [row.jumlah_awal, row.jumlah_sisa, row.harga_modal]),
            [[2, 2, '50000.00'], [5, 5, '60000.00']]);
        assert.equal(snapshot.stockValue, '400000.00');
        assert.equal(snapshot.cashOut, '300000.00');
        assert.equal(snapshot.allocations, 0);
        assert.equal(fixture('counts').expenses, initial.expenses);
        assert.deepEqual(snapshot.prices.map((row) => [row.jenis, row.harga_lama, row.harga_baru, row.id_user]),
            [['beli', '0.00', '50000.00', snapshot.user], ['beli', '50000.00', '60000.00', snapshot.user]]);
        let detail = (await expect(send(path + '/mutasi?id=' + first.id), 200)).html;
        assert.match(detail, /&lt;img src=/);
        assert.doesNotMatch(detail, /<img/);
        assert.match(detail, /Lihat Batch/);
        detail = (await expect(send(path + '/batch?id=' + snapshot.batches[0].id_batch), 200)).html;
        assert.match(detail, /Rp100\.000/);
        const master = (await expect(send('/suku-cadang/rekaman?id=' + part), 200)).html;
        assert.match(master, /Rp60\.000/);
        assert.match(master, /Rp80\.000/);
        assert.match(master, /tersedia/i);
        assert.match(master, /Batch Stok/i);
        await expect(send(path + '/mutasi?id=' + second.id), 200);
        fixture('deactivate', part);
        let list = (await expect(send(path + '/cari', { q: prefix + 'BASE' }), 200)).html;
        assert.match(list, /Rp400\.000/);
        assert.match(list, /Dummy BASE &lt;b&gt;/);
        assert.match(list, /selisih saldo master dan sisa batch/);
        console.log('[PASS] Batch 2×50.000 + 5×60.000, stok 7, nilai Rp400.000, beli Rp60.000, jual Rp80.000, pembelian Rp300.000');

        const dates = fixture('create', 'HISTORICAL');
        await record(payload({ id_sparepart: dates, sumber_mutasi: 'stok_awal', metode_pembayaran: '', harga_beli: 150,
            tanggal: '2025-02-02T10:00' }));
        await record(payload({ id_sparepart: dates, metode_pembayaran: 'transfer', harga_beli: 200 }));
        await record(payload({ id_sparepart: dates, harga_beli: 999, tanggal: '2025-01-01T10:00' }));
        await record(payload({ id_sparepart: dates, harga_beli: 200 }));
        await record(payload({ id_sparepart: dates, harga_beli: 300 }));
        const dated = fixture('snapshot', dates);
        assert.equal(dated.part.harga_beli, '300.00');
        assert.deepEqual(dated.prices.map((row) => row.harga_baru), ['150.00', '200.00', '300.00']);
        assert.deepEqual(dated.batches.map((row) => row.harga_modal), ['150.00', '200.00', '999.00', '200.00', '300.00']);
        const ordered = (await expect(send(path + '/batch/cari', { q: prefix + 'HISTORICAL' }), 200)).html;
        let previousOffset = -1;
        for (const index of [2, 1, 3, 4, 0]) {
            const offset = ordered.indexOf('data-inventory-id="' + dated.batches[index].id_batch + '"');
            assert.ok(offset > previousOffset, 'Urutan batch tanggal lalu ID');
            previousOffset = offset;
        }

        const extreme = fixture('create', 'LIMIT');
        await record(payload({ id_sparepart: extreme, harga_beli: '9999999999999' }));
        await record(payload({ id_sparepart: extreme, harga_beli: 0, jumlah: 2147483646, tanggal: '' }));
        await record(payload({ id_sparepart: extreme, harga_beli: 0, tanggal: '' }), 422);
        await record(payload({ id_sparepart: extreme, sumber_mutasi: 'stok_awal', metode_pembayaran: '', harga_beli: 0 }), 409);
        const max = fixture('snapshot', extreme);
        assert.equal(max.part.stok, 2147483647);
        assert.equal(max.batches[1].harga_modal, '0.00');
        const rounded = fixture('create', 'ROUND');
        await record(payload({ id_sparepart: rounded, harga_beli: '10.50' }));
        assert.equal(fixture('snapshot', rounded).part.harga_beli, '11.00');
        console.log('[PASS] Tanggal historis, Transfer, tie-break ID, harga sama, Rp0, half-up, dan batas saldo MySQL');

        const rollback = fixture('create', 'ROLLBACK');
        const unchanged = fixture('snapshot', rollback);
        for (const stage of ['batch', 'master', 'history']) {
            fixture('fail', rollback, stage);
            assert.deepEqual(fixture('snapshot', rollback), unchanged);
        }
        const tentative = fixture('fail', rollback, 'journal');
        assert.deepEqual(fixture('snapshot', rollback), unchanged);
        const recovered = fixture('retry', rollback, tentative);
        assert.notEqual(recovered.result.id, tentative);
        assert.deepEqual(recovered.replay, { id: recovered.result.id, created: false });
        assert.equal(fixture('snapshot', rollback).movements.length, 1);
        console.log('[PASS] Rollback batch, master, riwayat harga dan sebelum commit; pemulihan ID tertunda');

        const otherBase = await server();
        const other = client(otherBase);
        const otherHeaders = await authenticated(other);
        const sendOther = request(other, otherHeaders);
        const concurrent = fixture('create', 'CONCURRENT');
        const both = payload({ id_sparepart: concurrent, jumlah: 2, harga_beli: 60000 });
        const left = { ...both, request_key: await key() };
        const right = { ...both, jumlah: 5, request_key: await key(sendOther) };
        const holder = spawn(php, args('hold', concurrent), { cwd: root, env, windowsHide: true });
        try {
            const output = createInterface({ input: holder.stdout });
            const [ready] = await Promise.race([output[Symbol.asyncIterator]().next().then((line) => [line.value]),
                wait(4000).then(() => [])]);
            assert.equal(ready, 'READY');
            let finished = 0;
            const incoming = [send(path, left), sendOther(path, right)].map((response) => response.then((result) => {
                finished++;
                return result;
            }));
            await wait(300);
            assert.equal(finished, 0, 'Kedua penerimaan menunggu kunci SKU');
            holder.stdin.end('RELEASE\n');
            await Promise.all(incoming.map((response) => expect(response, 201)));
        } finally {
            if (holder.exitCode === null) holder.kill();
        }
        const concurrentSnapshot = fixture('snapshot', concurrent);
        assert.equal(concurrentSnapshot.part.stok, 7);
        assert.equal(concurrentSnapshot.batches.length, 2);
        assert.equal(concurrentSnapshot.batches.reduce((sum, batch) => sum + batch.jumlah_sisa, 0), 7);
        assert.equal(concurrentSnapshot.prices.length, 1);

        const sameSession = request(client(otherBase, main.cookie()), headers);
        const double = { ...both, request_key: await key() };
        const pair = await Promise.all([send(path, double), sameSession(path, double)]);
        assert.deepEqual(pair.map(({ status }) => status).sort(), [200, 201]);
        const id = JSON.parse(pair[0].body).id;
        assert.equal(JSON.parse(pair[1].body).id, id);
        assert.equal((await expect(send(path, double), 200)).id, id);
        await expect(send(path, { ...double, jumlah: 3 }), 409);
        await expect(sendOther(path, double), 409);
        assert.equal(fixture('snapshot', concurrent).movements.length, 3);

        const oneOpeningPart = fixture('create', 'ONE-OPENING');
        const oneOpening = { ...opening, id_sparepart: oneOpeningPart };
        const openingLeft = { ...oneOpening, request_key: await key() };
        const openingRight = { ...oneOpening, request_key: await key(sendOther) };
        const openingResponses = await Promise.all([send(path, openingLeft), sendOther(path, openingRight)]);
        assert.deepEqual(openingResponses.map(({ status }) => status).sort(), [201, 409]);
        assert.equal(fixture('snapshot', oneOpeningPart).movements.length, 1);
        for (let index = 0; index < 64; index++) await key();
        await expect(send(path, double), 409);
        assert.equal(fixture('snapshot', concurrent).movements.length, 3);
        console.log('[PASS] Lock SKU, stok awal serentak, dan replay lintas proses dengan kunci aktif atau tergeser');

        for (let index = 1; index <= 12; index++) {
            await record(payload({ id_sparepart: browserPart, jumlah: 1, harga_beli: 60000,
                metode_pembayaran: index <= 6 ? 'tunai' : 'transfer', tanggal: '2025-03-01T09:00' }));
        }
        const filter = async (data, route = '/cari') => (await expect(send(path + route, data), 200)).html;
        list = await filter({ q: prefix + 'BROWSER', jenis: 'masuk', sumber_mutasi: 'pembelian', awal: '2025-03-01', akhir: '2025-03-01' });
        assert.match(list, /1–10 dari 12 mutasi/);
        assert.match(await filter({ q: prefix + 'BROWSER', page: 2 }), /11–12 dari 12 mutasi/);
        assert.match(await filter({ q: prefix + 'BROWSER', page: 77 }, '/batch/cari'), /11–12 dari 12 batch/);
        assert.match(await filter({ q: prefix + 'BROWSER', jenis: 'keluar' }), /0 mutasi/);
        assert.match(await filter({ q: prefix + 'BROWSER', awal: '2025-03-02' }), /0 mutasi/);
        assert.match(await filter({ q: "' OR 1=1 --" }), /0 mutasi/);
        assert.match(await filter({ q: '%' }), /0 mutasi/);
        await expect(send(path + '/cari', { awal: '2025-03-02', akhir: '2025-03-01' }), 422);
        const { fifoTests } = await import('./inventory-fifo.mjs');
        await fifoTests({ fixture, child, send, sendOther, sameSession, guest: request(guest, json),
            noCsrf: request(main, json), record, expect });
        if (process.argv.includes('--browser')) {
            const { inventoryBrowserTests } = await import('./inventory-browser.mjs');
            for (const width of [1440, 1366, 768, 390]) {
                for (const theme of ['LIGHT', 'DARK']) {
                    const id = fixture('create', `OUT-${width}-${theme}`);
                    await record(payload({ id_sparepart: id, sumber_mutasi: 'stok_awal', metode_pembayaran: '', jumlah: 2, harga_beli: 50000 }));
                    await record(payload({ id_sparepart: id, jumlah: 5, tanggal: '2025-02-02T09:00' }));
                    if (theme === 'DARK') fixture('deactivate', id);
                }
            }
            await inventoryBrowserTests(base, { username, password, prefix });
        }
        console.log('[PASS] Filter kode, jenis, sumber, periode, empty state, dan 10 baris per halaman');
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('counts'), initial, 'Fixture bersih dari skema uji');
    }
}

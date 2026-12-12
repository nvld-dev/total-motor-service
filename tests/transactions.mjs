import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { request } from 'node:http';
import { setTimeout as wait } from 'node:timers/promises';

const route = '/api/transaksi';

export async function transactionTests({ base, client, login, server, stopServer, php, root, tag, password }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true, encoding: 'utf8' };
    const args = (operation, ...values) => ['tests/transaction-fixture.php', operation, tag, ...values.map(String)];
    const run = (operation, ...values) => {
        const result = spawnSync(php, args(operation, ...values), options);
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return result.stdout;
    };
    const fixture = (operation, ...values) => JSON.parse(run(operation, ...values) || 'null');
    const saved = (key) => {
        const result = spawnSync(php, args('key'), { ...options, input: key + '\n' });
        assert.equal(result.status, 0, result.stderr);
        return Number(result.stdout);
    };
    function worker(operation, ...values) {
        const child = spawn(php, args(operation, ...values), options);
        let output = '';
        let errors = '';
        let signalLocked;
        const locked = new Promise((resolve) => { signalLocked = resolve; });
        child.stdout.on('data', (data) => {
            output += data;
            if (output.includes('LOCKED')) signalLocked();
        });
        child.stderr.on('data', (data) => { errors += data; });
        const done = new Promise((resolve) => child.once('close', (code) => resolve({ code, output, errors })));
        return { child, locked, done, send: (data) => child.stdin.write(data + '\n'), end: (data) => child.stdin.end(data + '\n') };
    }
    async function lock(worker) {
        const ready = await Promise.race([worker.locked.then(() => true), worker.done, wait(3000, false, { ref: false })]);
        assert.equal(ready, true, JSON.stringify(ready));
    }
    async function session(url, credentials) {
        const agent = client(url);
        assert.equal((await login(agent, credentials)).status, 303);
        const dashboard = await agent.request('/dashboard');
        assert.equal(dashboard.status, 200);
        const csrf = dashboard.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return { agent, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf } };
    }
    const send = (session, path, data, key, method = data === undefined ? 'GET' : 'POST', headers = {}) => session.agent.request(path, {
        method, headers: { ...session.headers, ...(key ? { 'Idempotency-Key': key } : {}), ...headers }, body: JSON.stringify(data),
    });
    async function expect(pending, status) {
        const response = await pending;
        assert.equal(response.status, status, response.body.slice(0, 800));
        return JSON.parse(response.body);
    }

    const baseline = fixture('pos-counts');
    try {
        process.stdout.write(run('suite'));
    } finally {
        run('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }

    const workers = [];
    const launch = (...values) => {
        const task = worker(...values);
        workers.push(task);
        return task;
    };
    try {
        const data = fixture('setup');
        const a = await session(base);
        const b = await session(await server());
        const key = async (operation, browser = a) => (await expect(send(browser, route + '/kunci', { operasi: 'transaksi.' + operation }), 201)).kunci;
        const call = (browser, suffix, data, key, method) => send(browser, route + suffix, data, key, method);
        const get = (row, browser = a) => expect(call(browser, '/rekaman?id_transaksi=' + row.id_transaksi), 200);
        const payload = (row, version, rest = {}) => ({ id_transaksi: row.id_transaksi, versi: version, ...rest });
        const create = async (input, browser = a) => expect(call(browser, '', input, await key('buat', browser)), 201);
        const saleLine = (id, qty = 1, quote = '80000.00') => ({ tipe: 'sparepart', id_sparepart: id, qty, harga_dilihat: quote });
        const laborLine = { tipe: 'jasa', id_jasa: data.labor, qty: 1, harga_dilihat: '50000.00' };
        const service = { jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle, items: [laborLine] };
        const retail = (line) => ({ jenis: 'retail', id_pelanggan: data.customer, items: [line] });

        const sharedPart = fixture('integration-part');
        for (const [source, quantity, cost, day] of [['stok_awal', 2, 50000, '01'], ['pembelian', 5, 60000, '02']]) {
            const form = await expect(send(a, '/persediaan/formulir', {}), 200);
            await expect(send(a, '/persediaan', { ...form, id_sparepart: sharedPart, jumlah: quantity, harga_beli: cost,
                tanggal: '2025-04-' + day + 'T08:00', sumber_mutasi: source, metode_pembayaran: source === 'pembelian' ? 'transfer' : '' }), 201);
        }
        const serviceSale = await create({ ...service, items: [saleLine(sharedPart, 3), laborLine],
            tipe_diskon: 'nominal', nilai_diskon: '10000' });
        assert.deepEqual([serviceSale.hasil.subtotal, serviceSale.hasil.diskon, serviceSale.hasil.total],
            ['290000.00', '10000.00', '280000.00']);
        const draftService = await get(serviceSale);
        assert.equal(draftService.transaksi.status_transaksi, 'proses');
        assert.deepEqual(fixture('stock', sharedPart), { stok: 7, nilai: '400000.00', keluar: 0 });
        const partLine = draftService.items[0].id_detail;
        const usePayload = payload(serviceSale, draftService.versi, { konfirmasi: true, pemakaian: [{ id_detail: partLine, jumlah: 2 }] });
        const useKey = await key('pemakaian');
        const uses = await Promise.all([expect(call(a, '/pemakaian', usePayload, useKey), 200),
            expect(call(b, '/pemakaian', usePayload, useKey), 200)]);
        assert.deepEqual(uses.map((entry) => entry.diulang).sort(), [false, true]);
        assert.deepEqual(uses[0].hasil, uses[1].hasil);
        await expect(call(b, '/pemakaian', { ...usePayload, pemakaian: [{ id_detail: partLine, jumlah: 1 }] }, useKey), 409);
        const afterUse = await get(serviceSale);
        assert.equal(afterUse.items[0].total_hpp, '100000.00');
        assert.equal(afterUse.edit_terkunci, true);
        assert.deepEqual(fixture('stock', sharedPart), { stok: 5, nilai: '300000.00', keluar: 1 });
        const finishService = await expect(call(a, '/selesai', payload(serviceSale, afterUse.versi, { konfirmasi: true,
            pemakaian_akhir: [{ id_detail: partLine, jumlah: 1 }] }), await key('selesai')), 200);
        const completedService = await get(serviceSale);
        assert.deepEqual(completedService.items.map((line) => line.total_hpp), ['160000.00', '0.00']);
        assert.deepEqual(fixture('stock', sharedPart), { stok: 4, nilai: '240000.00', keluar: 2 });
        assert.deepEqual(completedService.alokasi.map(({ jumlah, harga_modal }) => [jumlah, harga_modal]), [[2, '50000.00'], [1, '60000.00']]);
        assert.notEqual(completedService.alokasi[0].id_batch, completedService.alokasi[1].id_batch);
        console.log('[PASS] Skenario A HTTP: servis Rp290.000 − Rp10.000 = Rp280.000; stok 7 → 5 → 4, HPP Rp100.000 → Rp160.000, sisa Rp240.000');

        const priceForm = await expect(send(a, '/pengelolaan-harga/formulir?id=' + sharedPart, {}), 200);
        await expect(send(a, '/pengelolaan-harga/rekaman?id=' + sharedPart,
            { version: priceForm.version, request_key: priceForm.request_key, harga_jual: '90000' }, null, 'PATCH'), 200);
        assert.equal((await get(serviceSale)).items[0].harga, '80000.00');
        const retailSale = await create(retail(saleLine(sharedPart, 2, '90000.00')));
        const draftRetail = await get(retailSale);
        assert.deepEqual([draftRetail.transaksi.subtotal, draftRetail.transaksi.diskon, draftRetail.transaksi.total],
            ['180000.00', '0.00', '180000.00']);
        assert.equal(draftRetail.transaksi.status_transaksi, 'proses');
        assert.deepEqual(fixture('stock', sharedPart), { stok: 4, nilai: '240000.00', keluar: 2 });
        const finishRetail = await expect(call(a, '/selesai', payload(retailSale, draftRetail.versi, { konfirmasi: true,
            pemakaian_akhir: [{ id_detail: draftRetail.items[0].id_detail, jumlah: 2 }] }), await key('selesai')), 200);
        const completedRetail = await get(retailSale);
        assert.deepEqual(completedRetail.items.map((line) => [line.harga, line.total_hpp]), [['90000.00', '120000.00']]);
        assert.deepEqual(completedRetail.alokasi.map(({ id_batch, jumlah }) => [id_batch, jumlah]),
            [[completedService.alokasi[1].id_batch, 2]]);
        assert.deepEqual(fixture('stock', sharedPart), { stok: 2, nilai: '120000.00', keluar: 3 });
        assert.notEqual(completedService.transaksi.no_nota, completedRetail.transaksi.no_nota);
        for (const [record, receipt] of [[completedService, finishService], [completedRetail, finishRetail]]) {
            assert.equal(record.transaksi.status_transaksi, 'selesai');
            assert.equal(record.transaksi.status_pembayaran, 'belum_bayar');
            assert.match(record.transaksi.tanggal_selesai, /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/);
            assert.equal(record.transaksi.tanggal_selesai, receipt.hasil.tanggal_selesai);
            assert.ok(record.transaksi.tanggal_selesai >= record.transaksi.tanggal);
            assert.deepEqual(record.pembayaran, []);
            assert.equal(record.edit_terkunci, true);
        }
        assert.deepEqual(fixture('integration-totals', sharedPart, serviceSale.id_transaksi, retailSale.id_transaksi), {
            completed: 2, sales_total: '460000.00', hpp: '280000.00', margin: '180000.00',
            cash_out: '300000.00', cash_in: '0.00', payment_rows: 0, schedule_rows: 0,
        });
        console.log('[PASS] Skenario B HTTP: retail Rp180.000, HPP Rp120.000, stok 4 → 2 senilai Rp120.000; agregat Rp460.000/Rp280.000/Rp180.000, kas keluar Rp300.000, kas masuk Rp0');

        const audit = fixture('audit-probe', serviceSale.id_transaksi);
        assert.ok(Object.values(audit.before).every((count) => count === 0), JSON.stringify(audit.before));
        assert.deepEqual(audit.altered, { ...audit.before, identity_snapshot_mismatches: 1, billing_mismatches: 1,
            payment_status_mismatches: 1, completion_quantity_mismatches: 1, detail_mismatches: 1 });
        assert.deepEqual(audit.after, audit.before);
        console.log('[PASS] Audit fixture membaca hasil konsisten, mendeteksi lima kategori selisih dummy, dan rollback mengembalikan kondisi awal');

        await expect(call(a, '', retail(laborLine), await key('buat')), 422);
        await expect(call(a, '', { ...retail(saleLine(sharedPart, 1, '90000.00')), id_kendaraan: data.vehicle }, await key('buat')), 422);
        const anonInput = { ...retail(saleLine(sharedPart, 1, '90000.00')), id_pelanggan: null };
        const anonymous = await create(anonInput);
        const freeAnonymous = await create({ ...anonInput, tipe_diskon: 'persen', nilai_diskon: 100 });
        const oldStock = fixture('stock', sharedPart);
        const anonymousDraft = await get(anonymous);
        assert.deepEqual([anonymousDraft.transaksi.status_transaksi, anonymousDraft.transaksi.status_pembayaran], ['proses', 'belum_bayar']);
        assert.equal((await get(freeAnonymous)).transaksi.status_pembayaran, 'lunas');
        assert.deepEqual((await get(freeAnonymous)).pembayaran, []);
        for (const [sale, fakeBadge] of [[anonymous, false], [anonymous, true]]) {
            if (fakeBadge) assert.equal(fixture('paid-badge', sale.id_transaksi), 1);
            const record = await get(sale);
            const line = { id_detail: record.items[0].id_detail, jumlah: 1 };
            const forged = payload(sale, record.versi, { konfirmasi: true, id_pelanggan: data.customer,
                status_pembayaran: 'lunas', pembayaran: [{ jumlah: 90000 }] });
            for (const [operation, field] of [['pemakaian', 'pemakaian'], ['selesai', 'pemakaian_akhir']]) {
                const attempt = await key(operation);
                const body = { ...forged, [field]: [line] };
                await expect(call(a, '/' + operation, body, attempt), 409);
                await expect(call(b, '/' + operation, body, attempt), 409);
                assert.equal(saved(attempt), 0);
            }
            assert.deepEqual((await get(sale)).alokasi, []);
        }
        assert.deepEqual(fixture('stock', sharedPart), oldStock);
        fixture('pay', anonymous.id_transaksi, '90000.00');
        const paid = await get(anonymous);
        await expect(call(a, '/selesai', payload(anonymous, paid.versi, { konfirmasi: true }), await key('selesai')), 200);
        assert.equal((await get(anonymous)).transaksi.status_transaksi, 'selesai');
        assert.equal((await get(anonymous)).pembayaran[0].jumlah, '90000.00');
        const free = payload(freeAnonymous, (await get(freeAnonymous)).versi);
        await expect(call(a, '/selesai', free, await key('selesai')), 422);
        await expect(call(a, '/selesai', { ...free, konfirmasi: true }, await key('selesai')), 200);
        assert.deepEqual((await get(freeAnonymous)).pembayaran, []);
        console.log('[PASS] API retail menolak jasa/kendaraan dan penyerahan anonim lewat pemakaian, completion, payload palsu serta replay; pembayaran fixture sah mengizinkan serah');

        assert.equal((await client(base).request(route, { headers: { Accept: 'application/json' } })).status, 401);
        assert.equal((await send(a, route, service, null, 'POST', { 'X-CSRF-Token': 'invalid' })).status, 403);
        assert.equal((await call(a, '', {}, null, 'PUT')).status, 405);
        assert.equal((await call(a, '/koreksi', {})).status, 404);
        assert.equal((await call(a, '/kunci', { operasi: 'transaksi.koreksi_kembali' })).status, 201);
        assert.equal((await a.agent.request(route, { method: 'POST', headers: a.headers, body: '[1, 2]' })).status, 400);
        assert.equal((await send(a, route, service, null, 'POST', { 'Content-Type': 'text/plain' })).status, 415);
        assert.equal((await call(a, '/harga?tipe=jasa&id_jasa=' + data.labor)).status, 200);
        console.log('[PASS] Otorisasi, CSRF, HTTP method, format JSON, dan identitas operasi koreksi khusus');

        const same = await key('buat');
        const together = await Promise.all([call(a, '', service, same), call(b, '', service, same)]);
        assert.deepEqual(together.map((row) => row.status).sort(), [200, 201]);
        const original = JSON.parse(together[0].body);
        const replay = JSON.parse(together[1].body);
        assert.equal(original.id_transaksi, replay.id_transaksi);
        assert.deepEqual(original.hasil, replay.hasil);
        const createOperation = { operasi: 'transaksi.buat' };
        const another = await session(base, { username: 'auth-' + tag + '-revoke', password });
        const draft = await key('buat');
        assert.equal((await expect(call(a, '/kunci/status', createOperation, draft), 200)).status, 'belum_tercatat');
        await expect(call(another, '/kunci/status', createOperation, draft), 404);
        await expect(send(a, route + '/kunci/tutup', createOperation, draft, 'POST', { 'X-CSRF-Token': 'invalid' }), 403);
        const [retired, retiredAgain] = await Promise.all([
            expect(call(a, '/kunci/tutup', createOperation, draft), 200),
            expect(call(b, '/kunci/tutup', createOperation, draft), 200),
        ]);
        assert.equal(retired.status, 'ditutup');
        assert.deepEqual(retiredAgain, retired);
        assert.deepEqual(await expect(call(a, '/kunci/status', createOperation, draft), 200), retired);
        await expect(call(a, '', service, draft), 409);
        const receipt = await expect(call(b, '/kunci/tutup', createOperation, same), 200);
        assert.equal(receipt.status, 'tersimpan');
        assert.equal(receipt.id_transaksi, original.id_transaksi);
        assert.deepEqual(receipt.hasil, original.hasil);
        console.log('[PASS] Status dan penutupan kunci terikat administrator, idempotent, menjaga hasil commit dan menolak operasi dengan kunci tertutup');
        await expect(call(a, '', { ...service, nilai_diskon: 10, tipe_diskon: 'nominal' }, same), 409);
        await expect(call(another, '', service, same), 409);
        const revoke = spawnSync(php, ['tests/auth-fixture.php', 'revoke', tag], options);
        assert.equal(revoke.status, 0, revoke.stderr);
        await expect(call(another, '', service, same), 401);
        const parallel = await Promise.all([create(service, a), create(service, b)]);
        assert.equal(new Set(parallel.map((row) => row.hasil.no_nota)).size, 2);
        assert.ok(parallel.every((row) => row.hasil.no_nota.match(/^TMS-\d{8}-\d+$/)));
        console.log('[PASS] Dua proses PHP replay satu kunci, dua kunci membuat dua nota unik, admin lain atau dicabut tidak dapat replay');

        const droppedBase = await server({}, 'tests/transaction-http-router.php');
        const dropped = await session(droppedBase);
        const lostKey = await key('buat', dropped);
        const lost = request(new URL(route, droppedBase), {
            method: 'POST', headers: { ...dropped.headers, Cookie: dropped.agent.cookie(), 'Idempotency-Key': lostKey,
                'X-Fixture-Hold-Response': '1' },
        });
        let responded = false;
        lost.once('response', () => { responded = true; });
        lost.on('error', () => {});
        lost.end(JSON.stringify(service));
        for (let attempts = 0; saved(lostKey) === 0; attempts++) {
            assert.ok(attempts < 30, 'Commit harus teramati sebelum respons dilepas.');
            await wait(40);
        }
        assert.equal(responded, false);
        lost.destroy();
        await stopServer(droppedBase);
        const restarted = await session(await server());
        const recovered = await expect(call(restarted, '', service, lostKey), 200);
        assert.equal(recovered.diulang, true);
        assert.match(recovered.hasil.no_nota, /^TMS-/);
        console.log('[PASS] Commit terverifikasi saat respons masih ditahan, socket diputus, proses PHP dihentikan dan sesi baru dapat replay');

        const current = await get(original);
        const editing = payload(original, current.versi, { items: [{ id_detail: current.items[0].id_detail, qty: 2 }] });
        const editKeys = await Promise.all([key('ubah', a), key('ubah', b)]);
        const edits = await Promise.all([call(a, '/rekaman', editing, editKeys[0], 'PATCH'),
            call(b, '/rekaman', { ...editing, nilai_diskon: 5, tipe_diskon: 'nominal' }, editKeys[1], 'PATCH')]);
        assert.deepEqual(edits.map((row) => row.status).sort(), [200, 409]);
        const winner = edits.findIndex((row) => row.status === 200);
        const winningEdit = winner === 0 ? editing : { ...editing, nilai_diskon: 5, tipe_diskon: 'nominal' };
        const replayedEdit = await expect(call(winner === 0 ? b : a, '/rekaman', winningEdit, editKeys[winner], 'PATCH'), 200);
        assert.equal(replayedEdit.diulang, true);
        assert.deepEqual(replayedEdit.hasil, JSON.parse(edits[winner].body).hasil);
        await expect(call(b, '/rekaman', { ...winningEdit, items: [{ ...winningEdit.items[0], qty: 3 }] },
            editKeys[winner], 'PATCH'), 409);
        assert.equal((await get(original)).items[0].qty, 2);
        const edited = await get(original);
        const completion = payload(original, edited.versi, { konfirmasi: true });
        const completionKeys = await Promise.all([key('selesai', a), key('selesai', b)]);
        const finishes = await Promise.all([call(a, '/selesai', completion, completionKeys[0]), call(b, '/selesai', completion, completionKeys[1])]);
        assert.deepEqual(finishes.map((row) => row.status).sort(), [200, 409]);
        console.log('[PASS] Edit dan completion paralel dengan kunci berbeda menghasilkan satu perubahan dan satu konflik versi atau status');

        const manualFields = { id_sparepart: data.small, jumlah: 1 };
        const manualPlan = await expect(send(a, '/persediaan/keluar/estimasi', manualFields), 200);
        const manualKey = await expect(send(a, '/persediaan/keluar/formulir', {}), 200);
        const smallSale = await create(retail(saleLine(data.small, 1, '1000.00')));
        const smallDetails = await get(smallSale);
        const partIssue = payload(smallSale, smallDetails.versi, { konfirmasi: true,
            pemakaian_akhir: [{ id_detail: smallDetails.items[0].id_detail, jumlah: 1 }] });
        const stockKey = await key('selesai', b);
        const moving = await Promise.all([send(a, '/persediaan/keluar', {
            ...manualFields, ...manualKey, estimasi: manualPlan.fingerprint, keterangan: 'Fixture stok manual',
        }), call(b, '/selesai', partIssue, stockKey)]);
        assert.equal(moving.filter((row) => [200, 201].includes(row.status)).length, 1);
        assert.equal(moving.filter((row) => [409, 422].includes(row.status)).length, 1);
        assert.equal(fixture('stock', data.small).stok, 0);
        assert.equal(fixture('stock', data.small).keluar, 1);

        const competing = await Promise.all([create(retail(saleLine(data.oil, 6)), a), create({ ...service, items: [saleLine(data.oil, 6)] }, b)]);
        const details = await Promise.all(competing.map((row) => get(row)));
        const issueKeys = await Promise.all([key('selesai', a), key('pemakaian', b)]);
        const race = await Promise.all([
            call(a, '/selesai', payload(competing[0], details[0].versi, { konfirmasi: true }), issueKeys[0]),
            call(b, '/pemakaian', payload(competing[1], details[1].versi, { konfirmasi: true,
                pemakaian: [{ id_detail: details[1].items[0].id_detail, jumlah: 6 }] }), issueKeys[1]),
        ]);
        assert.deepEqual(race.map((row) => row.status).sort(), [200, 422]);
        assert.deepEqual(fixture('stock', data.oil), { stok: 1, nilai: '60000.00', keluar: 1 });
        const remaining = await create(retail(saleLine(data.oil)));
        const handover = payload(remaining, (await get(remaining)).versi, { konfirmasi: true });
        const handoverKey = await key('selesai');
        const handovers = await Promise.all([expect(call(a, '/selesai', handover, handoverKey), 200),
            expect(call(b, '/selesai', handover, handoverKey), 200)]);
        assert.deepEqual(handovers.map((row) => row.diulang).sort(), [false, true]);
        assert.deepEqual(handovers[0].hasil, handovers[1].hasil);
        await expect(call(b, '/selesai', { ...handover, pemakaian_akhir: [] }, handoverKey), 409);
        assert.equal(fixture('stock', data.oil).keluar, 2);
        console.log('[PASS] Pengeluaran manual melawan transaksi dan dua transaksi melawan SKU sama tanpa overselling');

        for (let index = 0; index < 21; index++) {
            await create(service);
        }

        async function blockedRequest(action, id, input, status) {
            const k = await key('buat');
            const held = launch('guard', action, id);
            await lock(held);
            const trying = call(a, '', input, k);
            await wait(125);
            held.end('commit');
            const guardResult = await held.done;
            assert.equal(guardResult.code, 0, guardResult.errors);
            return expect(trying, status);
        }
        const changed = await blockedRequest('price', data.oil, retail(saleLine(data.oil)), 409);
        assert.equal(changed.errors.item_berubah.harga, '81000.00');
        await blockedRequest('part', data.oil, retail(saleLine(data.oil, 1, '81000.00')), 422);
        await blockedRequest('delete-labor', data.zero, { ...service, items: [{ ...laborLine, id_jasa: data.zero, harga_dilihat: 0 }] }, 422);
        await blockedRequest('vehicle', data.vehicle, service, 422);
        await blockedRequest('customer', data.customer, retail(saleLine(data.small, 1, '1000.00')), 422);
        console.log('[PASS] Kunci master menertibkan perubahan harga, nonaktif SKU, kendaraan, pelanggan dan penghapusan jasa saat penjualan');

        const lockKey = await key('buat');
        const blocker = launch('guard', 'lock', data.small);
        await lock(blocker);
        const timeout = launch('timeout');
        timeout.end(JSON.stringify({ key: lockKey, payload: { ...retail(saleLine(data.small, 1, '1000.00')), id_pelanggan: null } }));
        const timeoutResult = await timeout.done;
        assert.equal(timeoutResult.code, 0, timeoutResult.errors);
        assert.equal(Number(timeoutResult.output), 409);
        assert.equal(saved(lockKey), 0);
        blocker.end('rollback');
        await blocker.done;
        await expect(call(a, '', { ...retail(saleLine(data.small, 1, '1000.00')), id_pelanggan: null }, lockKey), 201);

        const peer = launch('deadlock-peer');
        peer.send(JSON.stringify([data.small, data.oil, data.inactivePart]));
        await lock(peer);
        const victim = launch('deadlock-operation');
        victim.send(JSON.stringify([data.oil, data.small, original.id_transaksi]));
        await lock(victim);
        peer.end('go');
        await wait(125);
        victim.end('go');
        const deadlock = await Promise.all([peer.done, victim.done]);
        assert.ok(deadlock.every((row) => row.code === 0), JSON.stringify(deadlock));
        assert.equal(Number(deadlock[1].output.trim().split(/\r?\n/).at(-1)), 2);
        console.log('[PASS] Lock timeout menghasilkan 409 tanpa hasil persisten, retry berhasil. Deadlock InnoDB sungguhan mengulang callback tepat sekali');

        const listKey = await expect(call(a, '/cari', { q: original.hasil.no_nota, jenis: 'servis', status_transaksi: 'selesai',
            status_pembayaran: 'belum_bayar', dari: original.hasil.no_nota.slice(4, 12).replace(/(\d{4})(\d{2})(\d{2})/, '$1-$2-$3') }), 200);
        assert.equal(listKey.jumlah_hasil, 1);
        assert.equal(listKey.transaksi[0].id_transaksi, original.id_transaksi);
        await expect(call(a, '/cari', { dari: '2026-02-30' }), 422);
        const fixtureSales = await expect(call(a, '/cari', { q: 'TRX-' + tag }), 200);
        const secondPage = await expect(call(a, '/cari', { q: 'TRX-' + tag, halaman: 2 }), 200);
        assert.equal(fixtureSales.transaksi.length, 20);
        assert.equal(fixtureSales.jumlah_hasil, 20 + secondPage.transaksi.length);
        assert.ok([...fixtureSales.transaksi, ...secondPage.transaksi]
            .every((row, index, rows) => index === 0 || rows[index - 1].id_transaksi > row.id_transaksi));
        console.log('[PASS] Daftar, filter, pencarian snapshot dalam body, detail, dan urutan deterministik');
    } finally {
        for (const work of workers) {
            if (work.child.exitCode === null) work.child.kill();
        }
        await Promise.all(workers.map((work) => work.done));
        run('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}

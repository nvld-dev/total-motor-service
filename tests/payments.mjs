import assert from 'node:assert/strict';
import { spawn, spawnSync } from 'node:child_process';
import { request } from 'node:http';
import { setTimeout as wait } from 'node:timers/promises';

const transactions = '/api/transaksi';
const payments = transactions + '/pembayaran';
const operation = 'transaksi.pembayaran';

export async function paymentTests({ base, client, login, server, stopServer, php, root, tag, password }) {
    const options = { cwd: root, env: { ...process.env, APP_ENV: 'test' }, windowsHide: true, encoding: 'utf8' };
    const args = (action, ...values) => ['tests/transaction-fixture.php', action, tag, ...values.map(String)];
    function run(action, values = [], input = null) {
        const result = spawnSync(php, args(action, ...values), { ...options, input: JSON.stringify(input) + '\n' });
        assert.equal(result.status, 0, result.stderr + result.stdout);
        return result.stdout;
    }
    const fixture = (action, ...values) => JSON.parse(run(action, values) || 'null');
    const paymentFixture = (action, input) => JSON.parse(run('payment', [action], input));
    function saved(key) {
        const result = spawnSync(php, args('key'), { ...options, input: key + '\n' });
        assert.equal(result.status, 0, result.stderr);
        return Number(result.stdout);
    }
    const workers = [];
    function worker(action, ...values) {
        const process = spawn(php, args(action, ...values), options);
        let output = '';
        let errors = '';
        let signal;
        const locked = new Promise((resolve) => { signal = resolve; });
        process.stdout.on('data', (chunk) => {
            output += chunk;
            if (output.includes('LOCKED')) signal(true);
        });
        process.stderr.on('data', (chunk) => { errors += chunk; });
        const done = new Promise((resolve) => process.once('close', (code) => resolve({ code, output, errors })));
        workers.push({ process, done });
        return {
            locked: async () => assert.equal(await Promise.race([locked, done, wait(5000, false, { ref: false })]), true),
            send: (value) => process.stdin.write(JSON.stringify(value) + '\n'),
            finish: (value = '') => process.stdin.end(value + '\n'),
            result: async () => {
                const result = await done;
                assert.equal(result.code, 0, result.errors);
                const lastLine = result.output.trim().split(/\r?\n/).at(-1);
                return lastLine === 'LOCKED' ? null : JSON.parse(lastLine);
            },
        };
    }
    async function session(url, credentials) {
        const agent = client(url);
        assert.equal((await login(agent, credentials)).status, 303);
        const page = await agent.request('/dashboard');
        const csrf = page.body.match(/name="csrf-token" content="([a-f0-9]{64})"/)?.[1];
        assert.ok(csrf);
        return { agent, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf } };
    }
    function send(browser, path, data, key, method = data === undefined ? 'GET' : 'POST', headers = {}) {
        return browser.agent.request(path, { method, body: JSON.stringify(data),
            headers: { ...browser.headers, ...(key ? { 'Idempotency-Key': key } : {}), ...headers } });
    }
    async function expect(response, status) {
        const result = await response;
        assert.equal(result.status, status, result.body.slice(0, 600));
        return JSON.parse(result.body);
    }

    const baseline = fixture('pos-counts');
    try {
        process.stdout.write(run('payment', ['service']));
    } finally {
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
    try {
        const data = fixture('setup');
        const a = await session(base);
        const b = await session(await server());
        const other = await session(base, { username: 'auth-' + tag + '-revoke', password });
        const key = async (name = operation, browser = a) =>
            (await expect(send(browser, transactions + '/kunci', { operasi: name }), 201)).kunci;
        const bill = async (id) => expect(send(a, payments + '?id_transaksi=' + id), 200);
        const detail = async (id) => expect(send(a, transactions + '/rekaman?id_transaksi=' + id), 200);
        const create = async (input) => (await expect(send(a, transactions, input, await key('transaksi.buat')), 201)).id_transaksi;
        const oil = (qty = 1, part = data.oil) => ({ tipe: 'sparepart', id_sparepart: part, qty, harga_dilihat: '80000.00' });
        const service = (qty, items = [{ tipe: 'jasa', id_jasa: data.labor, qty, harga_dilihat: '50000.00' }]) =>
            create({ jenis: 'servis', id_pelanggan: data.customer, id_kendaraan: data.vehicle, items });
        const input = (id, jumlah) => ({ id_transaksi: id, jumlah, metode: 'transfer' });
        const pay = async (fields) => expect(send(a, payments, fields, await key()), 201);
        const stock = (part = data.oil) => fixture('stock', part);
        const mutate = async (id, name, extra, status) => expect(send(a,
            transactions + (name === 'ubah' ? '/rekaman' : '/' + name),
            { id_transaksi: id, versi: (await detail(id)).versi, ...extra }, await key('transaksi.' + name),
            name === 'ubah' ? 'PATCH' : 'POST'), status);
        const cash = (id) => paymentFixture('cash', { id });

        const main = await service(2, [oil(5), { tipe: 'jasa', id_jasa: data.labor, qty: 2, harga_dilihat: '50000.00' }]);
        const before = await detail(main);
        const stockBefore = stock();
        assert.equal((await bill(main)).ringkasan.sisa_tagihan, '500000.00');
        const firstKey = await key();
        const note = "<img src=x onerror=alert(1)> ' OR 1=1 --";
        const first = { ...input(main, '200000'), metode: 'tunai', uang_diterima: '200000',
            keterangan: note, id_user: data.other, status_pembayaran: 'lunas', total: '1', kembalian: '100000',
            tanggal: '1990-01-01 00:00:00', jenis: 'refund' };
        const double = await Promise.all([send(a, payments, first, firstKey), send(b, payments, first, firstKey)]);
        assert.deepEqual(double.map((row) => row.status).sort(), [200, 201]);
        const firstResult = JSON.parse(double.find((row) => row.status === 201).body);
        assert.deepEqual(JSON.parse(double.find((row) => row.status === 200).body).hasil, firstResult.hasil);
        assert.equal(firstResult.hasil.id_user, data.user);
        assert.equal(firstResult.hasil.kembalian, '0.00');
        assert.match(firstResult.hasil.tanggal, /^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/);
        assert.ok(Math.abs(Date.now() - Date.parse(firstResult.hasil.tanggal.replace(' ', 'T') + '+07:00')) < 60000);
        const partial = await bill(main);
        assert.deepEqual(partial.ringkasan, { id_transaksi: main, no_nota: before.transaksi.no_nota, total: '500000.00',
            status_transaksi: 'proses', boleh_bayar: true, total_pembayaran: '200000.00', sisa_tagihan: '300000.00',
            status_pembayaran: 'sebagian', alasan: null });
        assert.equal(partial.riwayat[0].keterangan, note);
        assert.equal(partial.riwayat[0].jenis, 'pembayaran');
        assert.ok(partial.riwayat[0].administrator);
        assert.equal((await a.agent.request('/transaksi/detail?id_transaksi=' + main)).body.includes(note), false);
        const locked = await detail(main);
        assert.equal(locked.edit_terkunci, true);
        const editItem = { id_detail: locked.items[0].id_detail, qty: 1 };
        await mutate(main, 'ubah', { items: [editItem] }, 409);
        const second = await pay({ ...input(main, 300000), metode: 'tunai', uang_diterima: 350000 });
        assert.deepEqual([second.hasil.jumlah, second.hasil.uang_diterima, second.hasil.kembalian], ['300000.00', '350000.00', '50000.00']);
        const settled = await bill(main);
        assert.deepEqual([settled.ringkasan.sisa_tagihan, settled.ringkasan.status_pembayaran, settled.ringkasan.boleh_bayar],
            ['0.00', 'lunas', false]);
        assert.deepEqual(settled.riwayat.map((row) => row.id_pembayaran), [firstResult.hasil.id_pembayaran, second.hasil.id_pembayaran]);
        assert.deepEqual(cash(main), { baris: 2, kas: '500000.00', jadwal: 0 });
        const final = await detail(main);
        assert.deepEqual(final.transaksi, { ...before.transaksi, status_pembayaran: 'lunas' });
        assert.deepEqual(final.items, before.items);
        assert.deepEqual(final.alokasi, []);
        assert.deepEqual(stock(), stockBefore);
        // The historical receipt stays stable while the balance is read from its own endpoint.
        const replay = await expect(send(b, payments, { ...first, jumlah: '199999.50' }, firstKey), 200);
        assert.deepEqual(replay, { ...firstResult, diulang: true });
        assert.deepEqual((await expect(send(b, transactions + '/kunci/status', { operasi: operation }, firstKey), 200)).hasil, replay.hasil);
        assert.deepEqual((await expect(send(b, transactions + '/kunci/tutup', { operasi: operation }, firstKey), 200)).hasil, replay.hasil);
        assert.deepEqual(await bill(main), settled);
        await expect(send(a, payments, { ...first, keterangan: 'berbeda' }, firstKey), 409);
        await expect(send(other, payments, first, firstKey), 409);
        await expect(send(other, transactions + '/kunci/status', { operasi: operation }, firstKey), 404);
        await expect(send(a, payments, input(main, 1), await key()), 409);
        console.log('[PASS] Tunai Rp500.000: DP Rp200.000, pelunasan Rp300.000 dari Rp350.000, kembalian Rp50.000, kas neto Rp500.000 dan stok/HPP tetap');
        console.log('[PASS] Submit paralel satu kunci, normalisasi payload, replay lintas sesi setelah lunas, pemilik lain ditolak dan tanda terima terpisah dari saldo');

        const valid = await service(2);
        const validKey = await key();
        const validInput = input(valid, 100000);
        for (const [amount, status] of [[undefined, 422], ['', 422], [0, 422], ['-1', 422], ['0.49', 422], [10.5, 422],
            ['9999999999999.50', 422], ['10000000000000', 422], ['100000.50', 422], ["1' OR 1=1", 422]]) {
            await expect(send(a, payments, { ...validInput, jumlah: amount }, validKey), status);
        }
        for (const invalid of [{ metode: 'kartu' }, { kembalian: '0.01' }, { uang_diterima: 100000 },
            { metode: 'tunai', uang_diterima: 99999 }, { metode: 'tunai' }, { keterangan: 'x'.repeat(501) },
            { id_transaksi: '1 OR 1=1' }, { id_transaksi: 0 }]) {
            await expect(send(a, payments, { ...validInput, ...invalid }, validKey), 422);
        }
        await expect(send(a, payments, { ...validInput, id_transaksi: 2147483647 }, validKey), 404);
        await expect(send(a, payments, validInput, 'x'), 422);
        await expect(send(a, payments, validInput, await key('transaksi.buat')), 409);
        await expect(send(a, payments, validInput, validKey, 'POST', { 'X-CSRF-Token': 'invalid' }), 403);
        await expect(send(a, payments, validInput, validKey, 'POST', { 'Content-Type': 'text/plain' }), 415);
        await expect(a.agent.request(payments, { method: 'POST', headers: a.headers, body: '[]' }), 400);
        await expect(send(a, payments, validInput, validKey, 'PATCH'), 405);
        await expect(send(a, payments, validInput, validKey, 'DELETE'), 405);
        await expect(send(a, payments + '/refund', validInput, validKey), 404);
        const guest = { agent: client(base), headers: { Accept: 'application/json', 'Content-Type': 'application/json' } };
        await expect(send(guest, payments + '?id_transaksi=' + valid), 401);
        await expect(send(guest, payments, validInput, validKey), 401);
        const head = await send(a, payments + '?id_transaksi=' + valid, undefined, null, 'HEAD');
        assert.equal(head.status, 200);
        assert.equal(head.body, '');
        assert.equal(saved(validKey), 0);
        assert.deepEqual((await bill(valid)).riwayat, []);
        const full = await expect(send(a, payments, { ...validInput, metode: 'tunai', uang_diterima: '100000.50' }, validKey), 201);
        assert.equal(full.hasil.kembalian, '1.00');
        console.log('[PASS] Validasi uang, kapasitas, manipulasi field, SQL/XSS sebagai input, ID, key, autentikasi, CSRF, JSON, dan metode HTTP');

        const mixed = await service(2);
        await mutate(mixed, 'selesai', { konfirmasi: true }, 200);
        assert.equal((await detail(mixed)).transaksi.status_pembayaran, 'belum_bayar');
        const transfer = await pay(input(mixed, 25000));
        assert.deepEqual([transfer.hasil.uang_diterima, transfer.hasil.kembalian], [null, '0.00']);
        await pay({ ...input(mixed, 25000), metode: 'tunai', uang_diterima: '30000' });
        assert.equal((await bill(mixed)).ringkasan.sisa_tagihan, '50000.00');
        await pay(input(mixed, 50000));
        assert.equal((await detail(mixed)).transaksi.status_transaksi, 'selesai');
        assert.deepEqual(cash(mixed), { baris: 3, kas: '100000.00', jadwal: 0 });
        const decimalItem = [{ tipe: 'jasa', id_jasa: data.odd, qty: 1, harga_dilihat: '105.51' }];
        const odd = await service(1, decimalItem);
        await pay(input(odd, '104.50'));
        assert.deepEqual([(await bill(odd)).ringkasan.total, (await bill(odd)).ringkasan.sisa_tagihan], ['105.51', '0.51']);
        await expect(send(a, payments, input(odd, 1), await key()), 409);
        const legacy = await service(1, decimalItem);
        fixture('pay', legacy, '5.51');
        await pay(input(legacy, 100));
        const legacyBill = await bill(legacy);
        assert.deepEqual(legacyBill.riwayat.map((row) => row.jumlah), ['5.51', '100.00']);
        assert.equal(legacyBill.ringkasan.status_pembayaran, 'lunas');
        const max = await service(1, [{ tipe: 'jasa', id_jasa: data.large, qty: 1, harga_dilihat: '9999999999999.99' }]);
        await pay(input(max, '9999999999999.49'));
        assert.equal((await bill(max)).ringkasan.sisa_tagihan, '0.99');
        const canceled = await service(1);
        paymentFixture('cancel', { id: canceled });
        assert.equal((await bill(canceled)).ringkasan.sisa_tagihan, null);
        await expect(send(a, payments, input(canceled, 1), await key()), 409);
        console.log('[PASS] Transfer DP dan pelunasan, kombinasi metode, transaksi Selesai, pecahan historis, batas DECIMAL dan blokir Batal');

        const droppedBase = await server({}, 'tests/transaction-http-router.php');
        const dropped = await session(droppedBase);
        const droppedId = await service(2);
        const droppedKey = await key(operation, dropped);
        const droppedInput = input(droppedId, 100000);
        const socket = request(new URL(payments, droppedBase), { method: 'POST', headers: { ...dropped.headers,
            Cookie: dropped.agent.cookie(), 'Idempotency-Key': droppedKey, 'X-Fixture-Hold-Response': '1' } });
        let responded = false;
        socket.once('response', () => { responded = true; });
        socket.on('error', () => {});
        socket.end(JSON.stringify(droppedInput));
        for (let tries = 0; !saved(droppedKey); tries++) {
            assert.ok(tries < 35, 'Commit belum ditemukan saat respons ditahan.');
            await wait(40);
        }
        assert.equal(responded, false);
        socket.destroy();
        await stopServer(droppedBase);
        const restored = await expect(send(b, payments, droppedInput, droppedKey), 200);
        assert.equal(restored.diulang, true);
        assert.deepEqual(cash(droppedId), { baris: 1, kas: '100000.00', jadwal: 0 });
        console.log('[PASS] Koneksi putus setelah commit: sesi lain memulihkan pembayaran dan kas tetap satu kali');

        for (const [left, right, expected, sum] of [[100000, 100000, [201, 409], '100000.00'],
            [60000, 60000, [201, 422], '60000.00'], [30000, 70000, [201, 201], '100000.00']]) {
            const id = await service(2);
            const keys = [await key(), await key(operation, b)];
            const replies = await Promise.all([send(a, payments, input(id, left), keys[0]), send(b, payments, input(id, right), keys[1])]);
            assert.deepEqual(replies.map((row) => row.status).sort(), expected);
            assert.deepEqual(cash(id), { baris: expected.filter((code) => code === 201).length, kas: sum, jadwal: 0 });
        }

        const edit = await service(2);
        const draft = await detail(edit);
        const editKey = await key('transaksi.ubah', b);
        const editPayment = await key();
        const [payment, amendment] = await Promise.all([send(a, payments, input(edit, 100000), editPayment),
            send(b, transactions + '/rekaman', { id_transaksi: edit, versi: draft.versi,
                items: [{ id_detail: draft.items[0].id_detail, qty: 1 }] }, editKey, 'PATCH')]);
        assert.ok([[201, 409], [422, 200]].some(([left, right]) => left === payment.status && right === amendment.status));
        assert.equal((await bill(edit)).ringkasan.total, amendment.status === 200 ? '50000.00' : '100000.00');

        for (const [name, field] of [['selesai', 'pemakaian_akhir'], ['pemakaian', 'pemakaian']]) {
            const id = await service(1, [oil()]);
            const beforeMove = await detail(id);
            const count = stock().stok;
            const movement = { id_transaksi: id, versi: beforeMove.versi, konfirmasi: true,
                [field]: [{ id_detail: beforeMove.items[0].id_detail, jumlah: 1 }] };
            const stockKey = await key('transaksi.' + name, b);
            const paymentKey = await key();
            const [paid, moved] = await Promise.all([send(a, payments, input(id, 80000), paymentKey),
                send(b, transactions + '/' + name, movement, stockKey)]);
            assert.equal(paid.status, 201);
            assert.ok([200, 409].includes(moved.status));
            if (moved.status === 409) {
                assert.equal(stock().stok, count);
                await expect(send(b, transactions + '/' + name, { ...movement, versi: (await detail(id)).versi }, stockKey), 200);
            }
            assert.equal(stock().stok, count - 1);
            assert.equal((await detail(id)).items[0].qty_digunakan, 1);
            assert.equal((await bill(id)).ringkasan.status_pembayaran, 'lunas');
        }
        console.log('[PASS] Race pembayaran penuh dan parsial dengan kunci berbeda, edit, completion dan pemakaian memakai header yang sama');

        const waitId = await service(2);
        const waitKey = await key();
        const blocker = worker('guard', 'transaction', waitId);
        await blocker.locked();
        const timed = worker('payment', 'timeout');
        timed.send({ key: waitKey, payload: input(waitId, 100000) });
        timed.finish();
        assert.deepEqual(await timed.result(), { status: 409, errors: { kunci: 'ulang' } });
        assert.equal(saved(waitKey), 0);
        assert.equal(cash(waitId).baris, 0);
        blocker.finish('rollback');
        await blocker.result();
        await expect(send(a, payments, input(waitId, 100000), waitKey), 201);

        const deadId = await service(2);
        const deadKey = await key();
        const peer = worker('payment', 'deadlock-peer');
        peer.send({ part: data.small, id: deadId });
        await peer.locked();
        const victim = worker('payment', 'deadlock-payment');
        victim.send({ part: data.small, key: deadKey, payload: input(deadId, 100000) });
        await victim.locked();
        peer.finish('go');
        await wait(150);
        victim.finish('go');
        const [retried] = await Promise.all([victim.result(), peer.result()]);
        assert.equal(retried.attempts, 2);
        assert.deepEqual(cash(deadId), { baris: 1, kas: '100000.00', jadwal: 0 });
        console.log('[PASS] Lock timeout menghabiskan retry dan menyisakan kunci kosong; deadlock InnoDB setelah INSERT membatalkan iterasi pertama');

        const retailPart = fixture('payment-retail-part');
        const retail = (discount = {}) => create({ jenis: 'retail', items: [oil(3, retailPart)], ...discount });
        const anon = await retail();
        assert.deepEqual(stock(retailPart), { stok: 7, nilai: '400000.00', keluar: 0 });
        const anonDraft = await detail(anon);
        assert.equal(anonDraft.transaksi.status_transaksi, 'proses');
        assert.equal(anonDraft.transaksi.total, '240000.00');
        await mutate(anon, 'selesai', { konfirmasi: true }, 409);
        await pay(input(anon, 100000));
        assert.equal((await detail(anon)).transaksi.status_pembayaran, 'sebagian');
        await mutate(anon, 'selesai', { konfirmasi: true }, 409);
        const anonLine = (await detail(anon)).items[0].id_detail;
        await mutate(anon, 'pemakaian', { konfirmasi: true, pemakaian: [{ id_detail: anonLine, jumlah: 1 }] }, 409);
        const anonKey = await key();
        await expect(send(a, payments, input(anon, 140000), anonKey), 201);
        assert.equal((await bill(anon)).ringkasan.status_pembayaran, 'lunas');
        assert.deepEqual(stock(retailPart), { stok: 7, nilai: '400000.00', keluar: 0 });
        const anonState = await detail(anon);
        const delivery = { id_transaksi: anon, versi: anonState.versi, konfirmasi: true,
            pemakaian_akhir: [{ id_detail: anonLine, jumlah: 3 }] };
        const deliveryKey = await key('transaksi.selesai');
        await expect(send(a, transactions + '/selesai', delivery, deliveryKey), 200);
        assert.equal((await expect(send(b, transactions + '/selesai', delivery, deliveryKey), 200)).diulang, true);
        assert.equal((await expect(send(b, payments, input(anon, 140000), anonKey), 200)).diulang, true);
        assert.deepEqual(stock(retailPart), { stok: 4, nilai: '240000.00', keluar: 1 });
        const delivered = await detail(anon);
        assert.equal(delivered.items[0].total_hpp, '160000.00');
        assert.equal(delivered.transaksi.status_transaksi, 'selesai');
        assert.equal(delivered.transaksi.status_pembayaran, 'lunas');
        assert.equal(delivered.transaksi.no_nota, anonDraft.transaksi.no_nota);
        assert.deepEqual(cash(anon), { baris: 2, kas: '240000.00', jadwal: 0 });
        const preview = await b.agent.request('/transaksi/nota?id_transaksi=' + anon);
        assert.equal(preview.status, 200);
        const paper = preview.body.match(/<article class="thermal-receipt"[\s\S]*?<\/article>/)?.[0];
        assert.ok(paper);
        for (const phrase of [anonDraft.transaksi.no_nota, 'Retail', 'Lunas', 'Rp240.000', 'Sisa tagihan</dt><dd>Rp0']) {
            assert.ok(paper.includes(phrase), phrase);
        }
        assert.doesNotMatch(paper, /HPP|FIFO|No\. polisi|Pelanggan/);
        assert.deepEqual(await detail(anon), delivered);

        const free = await retail({ tipe_diskon: 'persen', nilai_diskon: 100 });
        assert.equal((await bill(free)).ringkasan.status_pembayaran, 'lunas');
        await expect(send(a, payments, input(free, 1), await key()), 409);
        await mutate(free, 'selesai', {}, 422);
        await mutate(free, 'selesai', { konfirmasi: true }, 200);
        assert.equal((await detail(free)).items[0].total_hpp, '180000.00');
        assert.deepEqual(cash(free), { baris: 0, kas: '0.00', jadwal: 0 });
        assert.deepEqual(stock(retailPart), { stok: 1, nilai: '60000.00', keluar: 2 });

        const badge = await retail();
        fixture('paid-badge', badge);
        await mutate(badge, 'selesai', { konfirmasi: true }, 409);
        await pay(input(badge, 100000));
        assert.equal((await detail(badge)).transaksi.status_pembayaran, 'sebagian');
        const registered = await create({ jenis: 'retail', id_pelanggan: data.customer, items: [oil(1, retailPart)] });
        await mutate(registered, 'selesai', { konfirmasi: true }, 200);
        assert.equal((await bill(registered)).ringkasan.status_pembayaran, 'belum_bayar');
        const audit = paymentFixture('audit');
        assert.ok(Object.values(audit).every((count) => count === 0), JSON.stringify(audit));
        const historical = await service(1);
        await pay(input(historical, 10));
        paymentFixture('refund', { id: historical });
        const unsupported = await bill(historical);
        assert.deepEqual([unsupported.ringkasan.sisa_tagihan, unsupported.ringkasan.boleh_bayar, unsupported.riwayat.length], [null, false, 2]);
        const historyPage = await a.agent.request('/transaksi/detail?id_transaksi=' + historical);
        assert.equal(historyPage.status, 200);
        assert.match(historyPage.body, /Refund · Transfer/);
        assert.match(historyPage.body, /−Rp1,25/);
        assert.doesNotMatch(historyPage.body, /data-payment-open/);
        await expect(send(a, payments, input(historical, 1), await key()), 409);
        assert.deepEqual(paymentFixture('audit'), { ...audit, refund_without_cancellation: 1 });
        console.log('[PASS] Retail anonim Rp240.000: DP Rp100.000, pelunasan Rp140.000, stok 7 → 4 saat serah, HPP Rp160.000, replay dan nota');
        console.log('[PASS] Retail Rp0 dengan konfirmasi dan FIFO tanpa kas, badge palsu ditolak, retail berpelanggan belum lunas dan audit fixture konsisten');
    } finally {
        for (const worker of workers) {
            if (worker.process.exitCode === null) worker.process.kill();
        }
        await Promise.all(workers.map((worker) => worker.done));
        fixture('cleanup');
        assert.deepEqual(fixture('pos-counts'), baseline);
    }
}
